<?php
require_once '../includes/init.php';
require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['defect_id']) || !is_numeric($input['defect_id'])) {
        throw new Exception('Invalid defect ID provided');
    }
    
    if (!isset($input['rejection_reason']) || empty(trim($input['rejection_reason']))) {
        throw new Exception('Rejection reason is required');
    }
    
    $defect_id = intval($input['defect_id']);
    $rejection_reason = trim($input['rejection_reason']);
    
    // Update defect status to Open (so it can be reworked and resubmitted)
    $stmt = $conn->prepare("
        UPDATE defects 
        SET status = 'Open', 
            updated_at = CURRENT_TIMESTAMP 
        WHERE defect_id = ?
    ");
    
    $result = $stmt->execute([$defect_id]);
    
    if (!$result) {
        throw new Exception('Failed to update defect status');
    }
    
    if ($stmt->rowCount() === 0) {
        throw new Exception('Defect not found or already rejected');
    }
    
    // Store rejection reason (you might want to add a rejection_reason column to defects table)
    // For now, we'll just update the status
    
    echo json_encode([
        'success' => true,
        'message' => 'Defect rejected and returned to Open status for rework'
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
