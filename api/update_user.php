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
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['user_id'])) {
        throw new Exception('User ID is required');
    }

    // Check if user exists
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ?");
    $stmt->execute([$data['user_id']]);
    if (!$stmt->fetch()) {
        throw new Exception('User not found');
    }

    // Validate username if provided
    if (isset($data['username'])) {
        // Check if username is taken by another user
        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND user_id != ?");
        $stmt->execute([$data['username'], $data['user_id']]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception('Username already exists');
        }
    }

    // Validate email if provided
    if (isset($data['email'])) {
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email format');
        }

        // Check if email is taken by another user
        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND user_id != ?");
        $stmt->execute([$data['email'], $data['user_id']]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception('Email already exists');
        }
    }

    // Validate password if provided
    if (isset($data['password']) && $data['password'] !== '') {
        if (strlen($data['password']) < 8 || 
            !preg_match('/[A-Z]/', $data['password']) || 
            !preg_match('/[a-z]/', $data['password']) || 
            !preg_match('/[0-9]/', $data['password'])) {
            throw new Exception('Password must be at least 8 characters and contain uppercase, lowercase, and numbers');
        }
        $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
    }

    // Build update query
    $updateFields = [];
    $params = [];
    $allowedFields = [
        'username', 'email', 'password', 'role', 'status', 
        'force_password_change'
    ];

    foreach ($allowedFields as $field) {
        if (isset($data[$field])) {
            if ($field === 'force_password_change') {
                $updateFields[] = "$field = ?";
                $params[] = $data[$field] ? 1 : 0;
            } else {
                $updateFields[] = "$field = ?";
                $params[] = $data[$field];
            }
        }
    }

    if (!empty($updateFields)) {
        $updateFields[] = "updated_at = NOW()";
        $params[] = $data['user_id'];

        $sql = "UPDATE users SET " . implode(', ', $updateFields) . " WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
    }

    echo json_encode([
        'success' => true,
        'message' => 'User updated successfully'
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 