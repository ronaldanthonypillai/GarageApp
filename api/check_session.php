<?php
header('Content-Type: application/json');
session_start();

// Check if mechanic is logged in
$is_logged_in = isset($_SESSION['mechanic_id']);

echo json_encode([
    'success' => true,
    'is_logged_in' => $is_logged_in,
    'mechanic' => $is_logged_in ? [
        'id' => $_SESSION['mechanic_id'],
        'name' => $_SESSION['mechanic_name'],
        'status' => $_SESSION['mechanic_status']
    ] : null
]); 