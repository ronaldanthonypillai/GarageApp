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
    // Get JSON data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate bay_id
    if (!isset($data['bay_id']) || !is_numeric($data['bay_id'])) {
        throw new Exception('Invalid bay ID');
    }
    $bay_id = (int)$data['bay_id'];

    // Start transaction
    $conn->beginTransaction();

    // Check if bay exists and get its status
    $stmt = $conn->prepare("SELECT bay_id, bay_number, status FROM repair_bays WHERE bay_id = ?");
    $stmt->execute([$bay_id]);
    $bay = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$bay) {
        throw new Exception('Bay not found');
    }

    // Check if bay is already in maintenance
    if ($bay['status'] === 'Maintenance') {
        throw new Exception('Bay is already in maintenance');
    }

    // Check if bay is in use
    if ($bay['status'] === 'In Use') {
        throw new Exception('Cannot set bay to maintenance while it is in use');
    }

    // Update bay status to Maintenance
    $stmt = $conn->prepare("UPDATE repair_bays SET status = 'Maintenance' WHERE bay_id = ?");
    $result = $stmt->execute([$bay_id]);

    if (!$result) {
        throw new Exception('Failed to deactivate bay');
    }

    if ($stmt->rowCount() === 0) {
        throw new Exception('Bay could not be set to maintenance');
    }

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'maintenance_bay', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Set bay #" . $bay['bay_number'] . " (ID: " . $bay_id . ") to maintenance",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Bay has been set to maintenance successfully'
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