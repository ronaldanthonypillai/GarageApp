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
if (!isset($input['vehicle_id']) || !isset($input['name']) || !isset($input['description'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    // Start transaction
    $conn->beginTransaction();

    // Create defect
    $stmt = $conn->prepare("
        INSERT INTO defects (vehicle_id, name, description, status) 
        VALUES (:vehicle_id, :name, :description, :status)
    ");
    $stmt->execute([
        ':vehicle_id' => $input['vehicle_id'],
        ':name' => trim($input['name']),
        ':description' => trim($input['description']),
        ':status' => $input['status'] ?? 'Open'
    ]);
    $defectId = $conn->lastInsertId();

    // Auto-update defect status using StatusOrchestrator (should set to 'Open' for new defects)
    require_once '../includes/StatusOrchestrator.php';
    $statusOrchestrator = new StatusOrchestrator($conn);
    $statusOrchestrator->updateStatusesForDefect($defectId);

    // Log the activity with user details
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (:user_id, 'create_defect', :description, :ip_address, :user_agent)
    ");

    // Get username for the log
    $userStmt = $conn->prepare("SELECT username FROM users WHERE user_id = :user_id");
    $userStmt->execute([':user_id' => $_SESSION['user_id']]);
    $username = $userStmt->fetchColumn();

    $stmt->execute([
        ':user_id' => $_SESSION['user_id'],
        ':description' => "Defect created by " . $username . ": " . trim($input['name']),
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Defect created successfully',
        'data' => [
            'defect_id' => $defectId,
            'created_by' => $username,
            'created_at' => date('Y-m-d H:i:s')
        ]
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollBack();
    error_log("Error creating defect: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create defect. Error: ' . $e->getMessage()
    ]);
} 