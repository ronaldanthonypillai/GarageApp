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
    
    $defect_id = intval($input['defect_id']);
    
    // First, check if the defect exists and get its current status
    $check_stmt = $conn->prepare("
        SELECT defect_id, status, work_order_id 
        FROM defects 
        WHERE defect_id = ?
    ");
    $check_stmt->execute([$defect_id]);
    $defect = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$defect) {
        throw new Exception('Defect not found with ID: ' . $defect_id);
    }
    
    if ($defect['status'] === 'Approved') {
        throw new Exception('Defect is already approved');
    }
    
    // Update defect status to Approved
    $stmt = $conn->prepare("
        UPDATE defects 
        SET status = 'Approved', 
            updated_at = CURRENT_TIMESTAMP 
        WHERE defect_id = ?
    ");
    
    $result = $stmt->execute([$defect_id]);
    
    if (!$result) {
        $errorInfo = $stmt->errorInfo();
        throw new Exception('Failed to update defect status: ' . ($errorInfo[2] ?? 'Unknown error'));
    }
    
    if ($stmt->rowCount() === 0) {
        throw new Exception('No rows were updated. Defect may already be approved.');
    }
    
    // Note: Work order approval is now manual and requires explicit user action
    // Auto-approval has been removed to maintain proper approval workflow
    
    echo json_encode([
        'success' => true,
        'message' => 'Defect approved successfully'
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
