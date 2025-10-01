<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    if (!isset($_GET['id'])) {
        throw new Exception('User ID is required');
    }

    $user_id = intval($_GET['id']);

    // Prevent deleting self
    if ($user_id === $_SESSION['user_id']) {
        throw new Exception('Cannot delete your own account');
    }

    // Check if user exists
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    if (!$stmt->fetch()) {
        throw new Exception('User not found');
    }

    // Instead of deleting, mark as inactive
    $stmt = $conn->prepare("
        UPDATE users 
        SET status = 'inactive', updated_at = NOW() 
        WHERE user_id = ?
    ");
    $stmt->execute([$user_id]);

    echo json_encode([
        'success' => true,
        'message' => 'User deleted successfully'
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 