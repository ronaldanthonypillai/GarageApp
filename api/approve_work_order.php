<?php
header('Content-Type: application/json');
require_once '../config/database.php';

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['work_order_id'])) {
        throw new Exception('Work order ID is required');
    }
    
    $work_order_id = (int)$input['work_order_id'];
    
    // Update work order status to Approved
    $stmt = $conn->prepare("
        UPDATE work_orders 
        SET status = 'Approved', 
            updated_at = CURRENT_TIMESTAMP 
        WHERE work_order_id = ?
    ");
    
    $result = $stmt->execute([$work_order_id]);
    
    if ($result && $stmt->rowCount() > 0) {
    echo json_encode([
        'success' => true, 
            'message' => 'Work order approved successfully'
    ]);
    } else {
        throw new Exception('Work order not found or already approved');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
