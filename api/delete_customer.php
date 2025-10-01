<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['customer_id'])) {
        throw new Exception('Customer ID is required');
    }

    $customer_id = $data['customer_id'];

    // Check if customer exists and get name for logging
    $stmt = $conn->prepare("SELECT name FROM customers WHERE customer_id = ?");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$customer) {
        throw new Exception('Customer not found');
    }

    // Start transaction
    $conn->beginTransaction();

    // Check for associated vehicles
    $stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE customer_id = ?");
    $stmt->execute([$customer_id]);
    $vehicle_count = $stmt->fetchColumn();

    if ($vehicle_count > 0) {
        throw new Exception('Cannot delete customer with associated vehicles. Please delete or reassign vehicles first.');
    }

    // Check for associated work orders
    $stmt = $conn->prepare("SELECT COUNT(*) FROM work_orders WHERE customer_id = ?");
    $stmt->execute([$customer_id]);
    $work_order_count = $stmt->fetchColumn();

    if ($work_order_count > 0) {
        throw new Exception('Cannot delete customer with associated work orders. Please delete or reassign work orders first.');
    }

    // Check for associated invoices through work orders
    $stmt = $conn->prepare("
        SELECT COUNT(*) FROM invoices i 
        INNER JOIN work_orders wo ON i.work_order_id = wo.work_order_id 
        WHERE wo.customer_id = ?
    ");
    $stmt->execute([$customer_id]);
    $invoice_count = $stmt->fetchColumn();

    if ($invoice_count > 0) {
        throw new Exception('Cannot delete customer with associated invoices. Please delete or reassign invoices first.');
    }

    // Delete customer
    $stmt = $conn->prepare("DELETE FROM customers WHERE customer_id = ?");
    $stmt->execute([$customer_id]);

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'delete_customer', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Deleted customer: " . $customer['name'],
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Customer deleted successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 