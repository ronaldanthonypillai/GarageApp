<?php
session_start();
require_once '../config/database.php';

// Set headers
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Validate defect_id
if (!isset($input['defect_id']) || !is_numeric($input['defect_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid defect ID']);
    exit;
}

try {
    // Start transaction
    $conn->beginTransaction();

    // Check if defect exists and get its name for logging
    $stmt = $conn->prepare("SELECT name FROM defects WHERE defect_id = ?");
    $stmt->execute([$input['defect_id']]);
    $defectName = $stmt->fetchColumn();

    if (!$defectName) {
        throw new Exception('Defect not found');
    }

    // Delete associated repair items first
    $stmt = $conn->prepare("DELETE FROM defect_repair_items WHERE defect_id = ?");
    $stmt->execute([$input['defect_id']]);

    // Delete the defect
    $stmt = $conn->prepare("DELETE FROM defects WHERE defect_id = ?");
    $stmt->execute([$input['defect_id']]);

    // Get username for the log
    $userStmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
    $userStmt->execute([$_SESSION['user_id']]);
    $username = $userStmt->fetchColumn();

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (:user_id, 'delete_defect', :description, :ip_address, :user_agent)
    ");
    
    $stmt->execute([
        ':user_id' => $_SESSION['user_id'],
        ':description' => "Defect deleted by {$username}: {$defectName}",
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Defect deleted successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollBack();
    error_log("Error deleting defect: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to delete defect. ' . $e->getMessage()
    ]);
} 