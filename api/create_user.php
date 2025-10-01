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
    // Validate required fields
    $required_fields = ['username', 'email', 'password', 'role'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || trim($_POST[$field]) === '') {
            throw new Exception("Missing required field: $field");
        }
    }

    // Validate email
    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid email format');
    }

    // Validate password strength
    if (strlen($_POST['password']) < 8 || 
        !preg_match('/[A-Z]/', $_POST['password']) || 
        !preg_match('/[a-z]/', $_POST['password']) || 
        !preg_match('/[0-9]/', $_POST['password'])) {
        throw new Exception('Password must be at least 8 characters and contain uppercase, lowercase, and numbers');
    }

    // Check if username exists
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
    $stmt->execute([$_POST['username']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Username already exists');
    }

    // Check if email exists
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
    $stmt->execute([$_POST['email']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Email already exists');
    }

    // Hash password
    $password_hash = password_hash($_POST['password'], PASSWORD_DEFAULT);

    // Start transaction
    $conn->beginTransaction();

    try {
        // Insert user
        $stmt = $conn->prepare("
            INSERT INTO users (
                username,
                password,
                email,
                role,
                status,
                force_password_change,
                created_at,
                updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");

        $stmt->execute([
            $_POST['username'],
            $password_hash,
            $_POST['email'],
            $_POST['role'],
            $_POST['status'] ?? 'active',
            isset($_POST['force_password_change']) ? 1 : 0
        ]);

        $user_id = $conn->lastInsertId();

        // Handle mechanic profile creation/linking
        if ($_POST['role'] === 'mechanic') {
            if (isset($_POST['mechanic_option'])) {
                if ($_POST['mechanic_option'] === 'existing' && !empty($_POST['existing_mechanic_id'])) {
                    // Link to existing mechanic
                    $mechanic_id = intval($_POST['existing_mechanic_id']);
                    
                    // Check if mechanic is already linked to another user
                    $stmt = $conn->prepare("SELECT user_id FROM mechanics WHERE mechanic_id = ?");
                    $stmt->execute([$mechanic_id]);
                    $existing_user_id = $stmt->fetchColumn();
                    
                    if ($existing_user_id) {
                        throw new Exception('This mechanic is already linked to another user account');
                    }
                    
                    // Link mechanic to user
                    $stmt = $conn->prepare("UPDATE mechanics SET user_id = ? WHERE mechanic_id = ?");
                    $stmt->execute([$user_id, $mechanic_id]);
                    
                } elseif ($_POST['mechanic_option'] === 'new') {
                    // Create new mechanic profile
                    if (empty($_POST['mechanic_name']) || empty($_POST['employee_id'])) {
                        throw new Exception('Mechanic name and employee ID are required for new mechanic profile');
                    }
                    
                    // Check if employee_id already exists
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM mechanics WHERE employee_id = ?");
                    $stmt->execute([$_POST['employee_id']]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception('Employee ID already exists');
                    }
                    
                    // Create new mechanic
                    $stmt = $conn->prepare("
                        INSERT INTO mechanics (name, employee_id, user_id, status) 
                        VALUES (?, ?, ?, 'Available')
                    ");
                    $stmt->execute([
                        $_POST['mechanic_name'],
                        $_POST['employee_id'],
                        $user_id
                    ]);
                }
            }
        }

        // Commit transaction
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'User created successfully',
            'user_id' => $user_id
        ]);

    } catch (Exception $e) {
        // Rollback transaction
        $conn->rollBack();
        throw $e;
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 