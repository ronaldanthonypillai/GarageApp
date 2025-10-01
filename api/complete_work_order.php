<?php
header('Content-Type: application/json');
require_once '../config/database.php';

try {
    session_start();
    
    // Check if mechanic is logged in
    if (!isset($_SESSION['mechanic_id'])) {
        throw new Exception('No active mechanic session');
    }
    
    $mechanicId = $_SESSION['mechanic_id'];
    
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    $workOrderId = $data['work_order_id'] ?? null;
    $sessionId = $data['session_id'] ?? null;
    $notes = $data['notes'] ?? null;
    
    if (!$workOrderId) {
        throw new Exception('Work order ID is required');
    }
    
    // Begin transaction
    $conn->beginTransaction();
    
    try {
        // If session ID is provided, use that to end the specific assignment
        if ($sessionId) {
            // Get assignment details
            $stmt = $conn->prepare("
                SELECT 
                    ma.assignment_id,
                    ma.work_order_repair_item_id,
                    wori.work_order_id,
                    ma.status
                FROM mechanic_assignments ma
                JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
                WHERE ma.assignment_id = ?
                AND ma.mechanic_id = ?
            ");
            $stmt->execute([$sessionId, $mechanicId]);
            $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$assignment) {
                throw new Exception('No active session found with the provided ID');
            }
            
            // Update assignment to mark as completed
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments
                SET end_datetime = NOW(),
                    status = 'Completed',
                    notes = COALESCE(CONCAT(notes, ' - ', ?), ?)
                WHERE assignment_id = ?
            ");
            $stmt->execute([$notes, $notes, $assignment['assignment_id']]);
        }
        
        // Complete all unfinished assignments for this work order by this mechanic
        $stmt = $conn->prepare("
            UPDATE mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            SET ma.end_datetime = NOW(),
                ma.status = 'Completed'
            WHERE wori.work_order_id = ?
            AND ma.mechanic_id = ?
            AND ma.end_datetime IS NULL
        ");
        $stmt->execute([$workOrderId, $mechanicId]);
        
        // Update work order status to completed
        $stmt = $conn->prepare("
            UPDATE work_orders
            SET status = 'Completed',
                updated_at = NOW()
            WHERE work_order_id = ?
        ");
        $stmt->execute([$workOrderId]);
        
        // Commit transaction
        $conn->commit();
        
        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Work order completed successfully'
        ]);
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollBack();
        throw $e;
    }
    
} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 