<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Enable PDO error mode
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Validate required fields
    if (!isset($_POST['work_order_id']) || empty($_POST['work_order_id'])) {
        throw new Exception("Missing work order ID");
    }

    // Check if invoice already exists
    $stmt = $conn->prepare("SELECT invoice_id FROM invoices WHERE work_order_id = ?");
    $stmt->execute([$_POST['work_order_id']]);
    if ($stmt->fetch()) {
        throw new Exception("Invoice already exists for this work order");
    }

    // Start transaction
    $conn->beginTransaction();

    // Get work order details
    $stmt = $conn->prepare("
        SELECT 
            wo.*,
            c.customer_id,
            c.name as customer_name,
            v.vehicle_id,
            v.make,
            v.model,
            v.year,
            v.unit_number
        FROM work_orders wo
        JOIN customers c ON wo.customer_id = c.customer_id
        JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
        WHERE wo.work_order_id = ?
    ");
    $stmt->execute([$_POST['work_order_id']]);
    $work_order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$work_order) {
        throw new Exception("Work order not found");
    }

    // Get repair items and calculate labor cost
    $stmt = $conn->prepare("
        SELECT 
            wori.*,
            ri.name as repair_item_name,
            ri.description as repair_item_description,
            ri.estimated_hours as estimated_labor
        FROM work_order_repair_items wori
        JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        WHERE wori.work_order_id = ?
    ");
    $stmt->execute([$_POST['work_order_id']]);
    $repair_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($repair_items)) {
        throw new Exception("No repair items found for this work order");
    }

    $labor_rate = 150; // Default labor rate per hour
    $total_labor = 0;
    foreach ($repair_items as $item) {
        $total_labor += floatval($item['estimated_labor']) * $labor_rate;
    }

    // Get parts used and calculate parts cost
    $stmt = $conn->prepare("
        SELECT 
            wopu.*,
            p.name as part_name,
            p.description
        FROM work_order_parts_used wopu
        JOIN parts p ON wopu.part_id = p.part_id
        WHERE wopu.work_order_id = ?
    ");
    $stmt->execute([$_POST['work_order_id']]);
    $parts_used = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_parts = 0;
    foreach ($parts_used as $part) {
        $total_parts += floatval($part['quantity']) * floatval($part['unit_price']);
    }

    // Calculate totals
    $subtotal = $total_labor + $total_parts;
    $tax_rate = 0.10; // 10% tax rate
    $tax = $subtotal * $tax_rate;
    $total = $subtotal + $tax;

    // Insert invoice
    $stmt = $conn->prepare("
        INSERT INTO invoices (
            work_order_id,
            invoice_number,
            subtotal,
            tax_rate,
            tax_amount,
            total_amount,
            status,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, 'Pending', CURRENT_TIMESTAMP)
    ");

    // Generate invoice number (INV-YYYY-XXXXX) before insert
    $stmt2 = $conn->prepare("SELECT COALESCE(MAX(invoice_id), 0) + 1 as next_id FROM invoices");
    $stmt2->execute();
    $next_id = $stmt2->fetch(PDO::FETCH_ASSOC)['next_id'];
    $invoice_number = 'INV-' . date('Y') . '-' . str_pad($next_id, 5, '0', STR_PAD_LEFT);

    $stmt->execute([
        $_POST['work_order_id'],
        $invoice_number,
        $subtotal,
        $tax_rate,
        $tax,
        $total
    ]);

    $invoice_id = $conn->lastInsertId();

    // Insert invoice items (repair items)
    $stmt = $conn->prepare("
        INSERT INTO invoice_items (
            invoice_id,
            item_type,
            description,
            quantity,
            unit_price,
            total_amount
        ) VALUES (?, ?, ?, ?, ?, ?)
    ");

    foreach ($repair_items as $item) {
        $labor_cost = floatval($item['estimated_labor']) * $labor_rate;
        $stmt->execute([
            $invoice_id,
            'Labor',
            $item['repair_item_name'] . ' - ' . $item['repair_item_description'],
            $item['estimated_labor'],
            $labor_rate,
            $labor_cost
        ]);
    }

    // Insert invoice items (parts)
    foreach ($parts_used as $part) {
        $total_cost = floatval($part['quantity']) * floatval($part['unit_price']);
        $stmt->execute([
            $invoice_id,
            'Parts',
            $part['part_name'] . ' - ' . $part['description'],
            $part['quantity'],
            $part['unit_price'],
            $total_cost
        ]);
    }

    // Update work order status and invoice status
    $stmt = $conn->prepare("
        UPDATE work_orders 
        SET status = 'Completed',
            invoice_status = 'Invoiced'
        WHERE work_order_id = ?
    ");
    $stmt->execute([$_POST['work_order_id']]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Invoice generated successfully',
        'invoice_id' => $invoice_id
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Log the error
    error_log('Invoice Generation Error: ' . $e->getMessage());

    echo json_encode([
        'success' => false,
        'message' => 'Error generating invoice: ' . $e->getMessage()
    ]);
} 