<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'config/database.php';
require_once 'includes/classes/UserManager.php';
require_once 'includes/csrf_helper.php';

// Get user ID before destroying session
$user_id = $_SESSION['user_id'] ?? null;

// Create UserManager instance
$userManager = new UserManager($conn);

// Log logout activity if user was logged in
if ($user_id) {
    $userManager->logActivity(
        $user_id,
        'logout',
        'User logged out successfully'
    );
}

// Clear CSRF token before destroying session
clearCSRFToken();

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Redirect to login page
header('Location: login.php');
exit;
?> 