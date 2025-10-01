<?php
require_once '../includes/auth_check.php';
require_once '../includes/classes/UserManager.php';

header('Content-Type: application/json');

// Check if user has permission to manage users
if (!$userManager->hasPermission($_SESSION['user_id'], 'manage_users')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit;
}

// Validate request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get and validate parameters
$user_id = $_POST['user_id'] ?? null;
$status = $_POST['status'] ?? null;

if (!$user_id || !$status) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit;
}

// Validate status
$valid_statuses = ['active', 'suspended', 'inactive'];
if (!in_array($status, $valid_statuses)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit;
}

try {
    // Check if user exists and prevent self-modification
    $stmt = $conn->prepare("SELECT role FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }

    // Prevent non-admin users from modifying admin users
    if ($user['role'] === 'admin' && $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Cannot modify admin user']);
        exit;
    }

    // Update user status
    $stmt = $conn->prepare("UPDATE users SET status = ? WHERE user_id = ?");
    $stmt->execute([$status, $user_id]);

    // Log the activity
    $userManager->logActivity(
        $_SESSION['user_id'],
        'update_user_status',
        "Updated user #$user_id status to $status"
    );

    // If user is suspended or inactive, terminate all their sessions except current
    if ($status === 'suspended' || $status === 'inactive') {
        $stmt = $conn->prepare("
            DELETE FROM user_sessions 
            WHERE user_id = ? 
            AND session_id != ?
        ");
        $stmt->execute([$user_id, session_id()]);
    }

    echo json_encode(['success' => true, 'message' => 'User status updated successfully']);
} catch (PDOException $e) {
    error_log("Error updating user status: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An error occurred while updating user status']);
}
?> 