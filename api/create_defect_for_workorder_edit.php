<?php
session_start();
require_once '../config/database.php';
require_once '../includes/StatusOrchestrator.php';

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Get POST data
    $work_order_id = $_POST['work_order_id'] ?? null;
    $vehicle_id = $_POST['vehicle_id'] ?? null;
    $name = $_POST['name'] ?? '';
    $description = $_POST['description'] ?? '';
    $status = $_POST['status'] ?? 'Open';

    // Validate required fields
    if (!$work_order_id || !is_numeric($work_order_id)) {
        throw new Exception('Invalid Work Order ID');
    }
    if (!$vehicle_id || !is_numeric($vehicle_id)) {
        throw new Exception('Invalid Vehicle ID');
    }
    if (empty(trim($name))) {
        throw new Exception('Defect name is required');
    }
    if (empty(trim($description))) {
        throw new Exception('Defect description is required');
    }

    $work_order_id = intval($work_order_id);
    $vehicle_id = intval($vehicle_id);
    $name = trim($name);
    $description = trim($description);

    // Start transaction
    $conn->beginTransaction();

    // Create the defect with work order ID
    $stmt = $conn->prepare("
        INSERT INTO defects (work_order_id, vehicle_id, name, description, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([$work_order_id, $vehicle_id, $name, $description, $status]);
    $defect_id = $conn->lastInsertId();

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'create_defect', ?, ?, ?)
    ");

    // Get username for the log
    $userStmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
    $userStmt->execute([$_SESSION['user_id']]);
    $username = $userStmt->fetchColumn();

    $stmt->execute([
        $_SESSION['user_id'],
        "Defect created by " . $username . " for Work Order #{$work_order_id}: " . $name,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Defect created successfully',
        'data' => [
            'defect_id' => $defect_id,
            'work_order_id' => $work_order_id,
            'vehicle_id' => $vehicle_id,
            'name' => $name,
            'description' => $description,
            'status' => $status,
            'created_by' => $username,
            'created_at' => date('Y-m-d H:i:s')
        ]
    ]);

} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error creating defect for work order: " . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
