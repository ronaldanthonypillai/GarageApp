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

// Get and validate user_id
$user_id = $_POST['user_id'] ?? null;

if (!$user_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing user_id parameter']);
    exit;
}

try {
    // Check if user exists and prevent terminating admin sessions by non-admins
    $stmt = $conn->prepare("SELECT role FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }

    // Prevent non-admin users from terminating admin sessions
    if ($user['role'] === 'admin' && $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Cannot terminate admin sessions']);
        exit;
    }

    // Delete all sessions except current one
    $stmt = $conn->prepare("
        DELETE FROM user_sessions 
        WHERE user_id = ? 
        AND session_id != ?
    ");
    $stmt->execute([$user_id, session_id()]);

    // Log the activity
    $userManager->logActivity(
        $_SESSION['user_id'],
        'terminate_sessions',
        "Terminated all sessions for user #$user_id"
    );

    echo json_encode(['success' => true, 'message' => 'All sessions terminated successfully']);
} catch (PDOException $e) {
    error_log("Error terminating sessions: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An error occurred while terminating sessions']);
}
?> 