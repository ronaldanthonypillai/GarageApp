<?php
// Set session parameters before starting session
ini_set('session.gc_maxlifetime', 14400); // 4 hours (240 minutes)
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // 0 for local development (http)
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 100);

// Set cookie parameters
session_set_cookie_params([
    'lifetime' => 14400, // 4 hours (240 minutes)
    'path' => '/',
    'domain' => '',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Cache control to prevent caching (important for Edge)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check session timeout
if (isset($_SESSION['LAST_ACTIVITY'])) {
    $inactive_time = time() - $_SESSION['LAST_ACTIVITY'];

    error_log("Session check - Inactive time: $inactive_time seconds");

    if ($inactive_time > 14400) { // 4 hours (240 minutes)
        error_log("Session timeout for user " . ($_SESSION['user_id'] ?? 'unknown'));
        session_unset();
        session_destroy();
        header('Location: login.php?timeout=1');
        exit;
    }
}

// Update activity time AFTER check
$_SESSION['LAST_ACTIVITY'] = time();
?>