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

// Validate required fields
if (!isset($input['defect_id']) || !isset($input['vehicle_id']) || !isset($input['name']) || !isset($input['description'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // Start transaction
    $conn->beginTransaction();

    // Update defect
    $stmt = $conn->prepare("
        UPDATE defects 
        SET vehicle_id = :vehicle_id,
            name = :name,
            description = :description,
            updated_at = NOW()
        WHERE defect_id = :defect_id
    ");
    
    $stmt->execute([
        ':defect_id' => $input['defect_id'],
        ':vehicle_id' => $input['vehicle_id'],
        ':name' => trim($input['name']),
        ':description' => trim($input['description'])
    ]);

    // Auto-update defect status using StatusOrchestrator
    require_once '../includes/StatusOrchestrator.php';
    $statusOrchestrator = new StatusOrchestrator($conn);
    $statusOrchestrator->updateStatusesForDefect($input['defect_id']);

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (:user_id, 'update_defect', :description, :ip_address, :user_agent)
    ");

    // Get username for the log
    $userStmt = $conn->prepare("SELECT username FROM users WHERE user_id = :user_id");
    $userStmt->execute([':user_id' => $_SESSION['user_id']]);
    $username = $userStmt->fetchColumn();

    $stmt->execute([
        ':user_id' => $_SESSION['user_id'],
        ':description' => "Defect updated by " . $username . ": " . trim($input['name']),
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Defect updated successfully',
        'data' => [
            'defect_id' => $input['defect_id']
        ]
    ]);

} catch (PDOException $e) {
    // Rollback transaction on error
    $conn->rollBack();
    error_log("Error updating defect: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update defect. Error: ' . $e->getMessage()
    ]);
} 