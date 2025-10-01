<?php
header('Content-Type: application/json');
require_once '../config/database.php';

try {
    $workOrderId = $_GET['work_order_id'] ?? null;

    if (!$workOrderId) {
        throw new Exception('Work order ID is required');
    }

    // Get work order details with vehicle and customer information
    $stmt = $conn->prepare("
        SELECT 
            wo.work_order_id,
            wo.work_order_number,
            wo.status as work_order_status,
            wo.customer_ro_number,
            wo.requested_by,
            wo.current_kms,
            wo.estimated_completion,
            v.year as vehicle_year,
            v.make as vehicle_make,
            v.model as vehicle_model,
            v.unit_number,
            v.vin,
            c.name as customer_name,
            c.contact_person,
            c.phone as customer_phone,
            COALESCE(rb.bay_name, 'Not Assigned') as bay_name,
            rb.bay_id
        FROM work_orders wo
        JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
        JOIN customers c ON wo.customer_id = c.customer_id
        LEFT JOIN repair_bays rb ON rb.bay_id = (
            SELECT bay_id 
            FROM mechanic_assignments 
            WHERE work_order_repair_item_id IN (
                SELECT work_order_repair_item_id 
                FROM work_order_repair_items 
                WHERE work_order_id = wo.work_order_id
            )
            AND end_datetime IS NULL
            LIMIT 1
        )
        WHERE wo.work_order_id = ?
    ");

    $stmt->execute([$workOrderId]);
    $workOrder = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$workOrder) {
        throw new Exception('Work order not found');
    }

    // Get repair items with their current status and assignments
    $stmt = $conn->prepare("
        SELECT 
            wori.work_order_repair_item_id,
            ri.repair_item_id,
            ri.name,
            ri.description,
            ri.estimated_hours,
            ri.labor_cost,
            ri.has_parts,
            COALESCE(ma.status, 'Not Started') as status,
            ma.start_datetime,
            ma.end_datetime,
            m.name as assigned_mechanic,
            m.employee_id as mechanic_employee_id,
            rb.bay_name,
            (
                SELECT SUM(quantity * unit_price)
                FROM work_order_parts_used
                WHERE work_order_id = wori.work_order_id
            ) as parts_cost
        FROM work_order_repair_items wori
        JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
        LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
        LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
        WHERE wori.work_order_id = ?
        ORDER BY ma.start_datetime DESC
    ");

    $stmt->execute([$workOrderId]);
    $workOrder['repair_items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get parts used for this work order
    $stmt = $conn->prepare("
        SELECT 
            wopu.work_order_parts_used_id,
            wopu.quantity,
            wopu.unit_price,
            wopu.total_price,
            i.part_name_number,
            i.description,
            i.current_stock
        FROM work_order_parts_used wopu
        JOIN inventory i ON wopu.inventory_id = i.inventory_id
        WHERE wopu.work_order_id = ?
    ");

    $stmt->execute([$workOrderId]);
    $workOrder['parts_used'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate totals
    $workOrder['total_labor_cost'] = 0;
    $workOrder['total_parts_cost'] = 0;
    $workOrder['total_hours'] = 0;

    foreach ($workOrder['repair_items'] as $item) {
        $workOrder['total_labor_cost'] += $item['labor_cost'];
        $workOrder['total_hours'] += $item['estimated_hours'];
        if ($item['parts_cost']) {
            $workOrder['total_parts_cost'] += $item['parts_cost'];
        }
    }

    $workOrder['total_cost'] = $workOrder['total_labor_cost'] + $workOrder['total_parts_cost'];

    echo json_encode([
        'success' => true,
        'work_order' => $workOrder
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 