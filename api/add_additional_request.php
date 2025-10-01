<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

// Validate required fields
$required_fields = ['work_order_id', 'request_type', 'description'];
foreach ($required_fields as $field) {
    if (!isset($_POST[$field]) || empty($_POST[$field])) {
        echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
        exit;
    }
}

try {
    $conn->beginTransaction();

    // Add additional request
    $stmt = $conn->prepare("
        INSERT INTO work_order_additional_requests 
        (work_order_id, request_type, description, status, created_by)
        VALUES (?, ?, ?, 'Pending', ?)
    ");
    $stmt->execute([
        $_POST['work_order_id'],
        $_POST['request_type'],
        $_POST['description'],
        $_SESSION['user_id']
    ]);

    $conn->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 