<?php
header('Content-Type: application/json');
require_once '../config/database.php';

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['work_order_id'])) {
        throw new Exception('Work order ID is required');
    }
    
    if (!isset($input['rejection_reason']) || empty($input['rejection_reason'])) {
        throw new Exception('Rejection reason is required');
    }
    
    $work_order_id = (int)$input['work_order_id'];
    $rejection_reason = trim($input['rejection_reason']);
    
    // Update work order status to Cancelled and add rejection reason
    $stmt = $conn->prepare("
        UPDATE work_orders 
        SET status = 'Cancelled', 
            updated_at = CURRENT_TIMESTAMP 
        WHERE work_order_id = ?
    ");
    
    $result = $stmt->execute([$work_order_id]);
    
    if ($result && $stmt->rowCount() > 0) {
        // You could also store the rejection reason in a separate table or field
        // For now, we'll just update the status to Cancelled
        
        echo json_encode([
            'success' => true,
            'message' => 'Work order rejected successfully'
        ]);
    } else {
        throw new Exception('Work order not found or already cancelled');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
