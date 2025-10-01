<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);

    // Validate required fields
    if (!isset($input['invoice_id']) || empty($input['invoice_id'])) {
        throw new Exception("Missing invoice ID");
    }

    if (!isset($input['status']) || empty($input['status'])) {
        throw new Exception("Missing status");
    }

    // Validate status value
    $valid_statuses = ['Pending', 'Paid', 'Overdue', 'Cancelled'];
    if (!in_array($input['status'], $valid_statuses)) {
        throw new Exception("Invalid status value");
    }

    // Start transaction
    $conn->beginTransaction();

    // Update invoice status
    if ($input['status'] === 'Paid') {
        $stmt = $conn->prepare("
            UPDATE invoices 
            SET status = ?,
                payment_date = CURRENT_DATE,
                updated_at = CURRENT_TIMESTAMP
            WHERE invoice_id = ?
        ");
    } else {
        $stmt = $conn->prepare("
            UPDATE invoices 
            SET status = ?,
                payment_date = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE invoice_id = ?
        ");
    }
    $stmt->execute([$input['status'], $input['invoice_id']]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Invoice status updated successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    echo json_encode([
        'success' => false,
        'message' => 'Error updating invoice status: ' . $e->getMessage()
    ]);
} 