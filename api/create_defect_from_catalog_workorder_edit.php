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
    $defect_type_id = $_POST['defect_type_id'] ?? null;
    $status = $_POST['status'] ?? 'Open';

    // Validate required fields
    if (!$work_order_id || !is_numeric($work_order_id)) {
        throw new Exception('Invalid Work Order ID');
    }
    if (!$vehicle_id || !is_numeric($vehicle_id)) {
        throw new Exception('Invalid Vehicle ID');
    }
    if (!$defect_type_id || !is_numeric($defect_type_id)) {
        throw new Exception('Invalid Defect Type ID');
    }

    $work_order_id = intval($work_order_id);
    $vehicle_id = intval($vehicle_id);
    $defect_type_id = intval($defect_type_id);

    // Start transaction
    $conn->beginTransaction();

    // Get defect type information
    $stmt = $conn->prepare("SELECT name, description FROM defect_types WHERE defect_type_id = ?");
    $stmt->execute([$defect_type_id]);
    $defect_type = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$defect_type) {
        throw new Exception('Defect type not found');
    }

    // Create the defect from catalog with work order ID
    $stmt = $conn->prepare("
        INSERT INTO defects (work_order_id, vehicle_id, name, description, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())
    ");
    $stmt->execute([$work_order_id, $vehicle_id, $defect_type['name'], $defect_type['description'], $status]);
    $defect_id = $conn->lastInsertId();

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'create_defect_from_catalog', ?, ?, ?)
    ");

    // Get username for the log
    $userStmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
    $userStmt->execute([$_SESSION['user_id']]);
    $username = $userStmt->fetchColumn();

    $stmt->execute([
        $_SESSION['user_id'],
        "Defect created from catalog by " . $username . " for Work Order #{$work_order_id}: " . $defect_type['name'],
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Defect created from catalog successfully',
        'data' => [
            'defect_id' => $defect_id,
            'work_order_id' => $work_order_id,
            'vehicle_id' => $vehicle_id,
            'defect_type_id' => $defect_type_id,
            'name' => $defect_type['name'],
            'description' => $defect_type['description'],
            'status' => $status,
            'created_by' => $username,
            'created_at' => date('Y-m-d H:i:s')
        ]
    ]);

} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error creating defect from catalog: " . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
