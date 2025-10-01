<?php
/**
 * CSRF Protection Helper Functions
 */

// Generate a new CSRF token
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Clear CSRF token (call this on logout)
function clearCSRFToken() {
    unset($_SESSION['csrf_token']);
}

// Regenerate CSRF token (call this on login)
function regenerateCSRFToken() {
    clearCSRFToken();
    return generateCSRFToken();
}

// Validate CSRF token
function validateCSRFToken($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// Get CSRF token input field
function getCSRFTokenField() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
}

// Verify CSRF token on POST requests
function verifyCSRFToken() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = null;
        
        // Check for token in POST data (form submissions)
        if (isset($_POST['csrf_token'])) {
            $token = $_POST['csrf_token'];
        }
        // Check for token in JSON data (AJAX requests)
        elseif (isset($_SERVER['CONTENT_TYPE']) && 
                strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true);
            $token = $input['csrf_token'] ?? null;
        }
        
        if (!validateCSRFToken($token)) {
            // Log the CSRF attempt if you have logging
            if (isset($_SESSION['user_id'])) {
                $userManager = new UserManager($GLOBALS['conn']);
                $userManager->logActivity(
                    $_SESSION['user_id'],
                    'security_warning',
                    'CSRF token validation failed'
                );
            }
            
            // For AJAX requests, return JSON error
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
                strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                header('Content-Type: application/json');
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Invalid security token']);
                exit;
            }
            
            // For regular requests, redirect to error page
            header('Location: error.php?code=403&message=Invalid security token');
            exit;
        }
    }
} 