<?php
require_once __DIR__ . '/session_config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/classes/UserManager.php';
require_once __DIR__ . '/csrf_helper.php';

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Function to check if user has specific role
function hasRole($required_role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $required_role;
}

// Function to check if user has permission
function hasPermission($required_permission) {
    if (!isset($_SESSION['permissions'])) {
        error_log("Permission check failed: permissions not set in session");
        return false;
    }
    
    $has_permission = in_array($required_permission, $_SESSION['permissions']);
    if (!$has_permission) {
        error_log("Permission check failed for: " . $required_permission);
        error_log("Available permissions: " . implode(", ", $_SESSION['permissions']));
    }
    
    return $has_permission;
}

// Main authentication check
if (!isLoggedIn()) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // AJAX request
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required']);
        exit;
    } else {
        // Regular request
        header('Location: login.php');
        exit;
    }
}

// Optional role-based access control
function requireRole($role) {
    if (!hasRole($role)) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
            exit;
        } else {
            header('Location: unauthorized.php');
            exit;
        }
    }
}

// Optional permission-based access control
function requirePermission($permission) {
    if (!hasPermission($permission)) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
            exit;
        } else {
            header('Location: unauthorized.php');
            exit;
        }
    }
}

// Verify CSRF token for POST requests only
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRFToken();
}

$userManager = new UserManager($conn);

// Update session activity
$userManager->updateSessionActivity();

// Clean up old sessions periodically (1% chance to run)
if (rand(1, 100) === 1) {
    $userManager->cleanupSessions();
}

// Get user permissions for use in templates
$_SESSION['permissions'] = $userManager->getUserPermissions($_SESSION['user_id']);

// Get current page
$current_page = basename($_SERVER['PHP_SELF']);

// Define page permissions
$page_permissions = [
    'users.php' => 'manage_users',
    'settings.php' => 'manage_settings',
    'work_orders.php' => 'manage_work_orders',
    'customers.php' => 'view_customers',
    'vehicles.php' => 'view_vehicles',
    'mechanics.php' => 'view_mechanics',
    'inventory.php' => 'manage_inventory',
    'approve_parts.php' => 'manage_inventory',
    'reports.php' => 'generate_reports',
    'schedule.php' => 'manage_mechanics',
    'bays.php' => 'manage_work_orders',
    'work_order_view.php' => 'view_mechanics',
    'defects.php' => 'manage_work_orders',
    'repair_items.php' => 'manage_work_orders',
    'workorder_approval.php' => 'manage_work_orders',
    'inventory_dashboard.php' => 'manage_inventory',
    'admin_report.php' => 'manage_users',
    'vehicle_types.php' => 'view_vehicles',
    'defect_catalog.php' => 'manage_work_orders',
];

// Special handling for dashboard access - redirect mechanics to their work area
if ($current_page === 'index.php' && $_SESSION['role'] === 'mechanic') {
    // Get mechanic_id for this user
    $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $mechanic_id = $stmt->fetchColumn();
    
    if ($mechanic_id) {
        // Redirect mechanic to their specific work dashboard
        header("Location: perform_repair.php?mechanic_id={$mechanic_id}");
        exit;
    } else {
        // If no mechanic profile, redirect to general perform_repair page
        header('Location: perform_repair.php');
        exit;
    }
}

// Special handling for perform_repair.php - allow mechanics to access their own page
if ($current_page === 'perform_repair.php') {
    // If user is a mechanic, check if they're accessing their own page
    if ($_SESSION['role'] === 'mechanic') {
        // Get the mechanic_id from the URL
        $requested_mechanic_id = isset($_GET['mechanic_id']) ? intval($_GET['mechanic_id']) : null;
        
        if ($requested_mechanic_id) {
            // Check if this mechanic_id belongs to the logged-in user
            $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE user_id = ? AND mechanic_id = ?");
            $stmt->execute([$_SESSION['user_id'], $requested_mechanic_id]);
            $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$mechanic) {
                // Mechanic trying to access another mechanic's page
                $userManager->logActivity(
                    $_SESSION['user_id'], 
                    'access_denied', 
                    "Mechanic attempted to access perform_repair.php for mechanic_id: {$requested_mechanic_id}"
                );
                header('Location: error.php?code=403');
                exit;
            }
            // Allow access - mechanic is accessing their own page
        }
    }
}

// Check if current page requires specific permission
if (isset($page_permissions[$current_page])) {
    $required_permission = $page_permissions[$current_page];
    
    if (!hasPermission($required_permission)) {
        // Log unauthorized access attempt
        $userManager->logActivity(
            $_SESSION['user_id'], 
            'access_denied', 
            "Attempted to access {$current_page} without permission"
        );
        
        // Redirect to error page
        header('Location: error.php?code=403');
        exit;
    }
}
?> 