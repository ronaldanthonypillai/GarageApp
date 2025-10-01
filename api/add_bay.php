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
    
    // Validate required fields
    if (!isset($data['bay_number']) || empty($data['bay_number']) || 
        !isset($data['bay_name']) || empty($data['bay_name'])) {
        throw new Exception('Bay number and name are required');
    }

    $bay_number = trim($data['bay_number']);
    $bay_name = trim($data['bay_name']);
    $description = trim($data['description'] ?? '');
    $status = trim($data['status'] ?? 'Available');

    // Start transaction
    $conn->beginTransaction();

    // Check if bay number already exists
    $check = $conn->prepare("SELECT COUNT(*) FROM repair_bays WHERE bay_number = ?");
    $check->execute([$bay_number]);
    if ($check->fetchColumn() > 0) {
        throw new Exception('Bay number already exists');
    }

    // Insert bay
    $stmt = $conn->prepare("
        INSERT INTO repair_bays (
            bay_number, bay_name, description, status
        ) VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $bay_number,
        $bay_name,
        $description,
        $status
    ]);

    $bay_id = $conn->lastInsertId();

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'create_bay', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Created new bay: " . $bay_name . " (Bay #" . $bay_number . ")",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Bay added successfully',
        'bay_id' => $bay_id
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