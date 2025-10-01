<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    if (!isset($data['customer_id']) || !isset($data['name']) || empty($data['name'])) {
        throw new Exception('Customer ID and company name are required');
    }

    // Validate email format
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid email format');
    }
    if (!empty($data['contact_email']) && !filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid contact email format');
    }
    if (!empty($data['ar_email']) && !filter_var($data['ar_email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid AR email format');
    }

    // No phone validation - let HTML5 handle it (same as email)

    // Check if customer exists
    $stmt = $conn->prepare("SELECT customer_id FROM customers WHERE customer_id = ?");
    $stmt->execute([$data['customer_id']]);
    if (!$stmt->fetch()) {
        throw new Exception('Customer not found');
    }

    // Start transaction
    $conn->beginTransaction();

    // Update customer
    $stmt = $conn->prepare("
        UPDATE customers SET
            name = ?,
            address = ?,
            city = ?,
            state = ?,
            postal_code = ?,
            phone = ?,
            email = ?,
            contact_person = ?,
            contact_phone = ?,
            contact_email = ?,
            ar_contact = ?,
            ar_phone = ?,
            ar_email = ?,
            updated_at = NOW()
        WHERE customer_id = ?
    ");

    $stmt->execute([
        trim($data['name']),
        trim($data['address'] ?? ''),
        trim($data['city'] ?? ''),
        trim($data['state'] ?? ''),
        trim($data['postal_code'] ?? ''),
        trim($data['phone'] ?? ''),
        trim($data['email'] ?? ''),
        trim($data['contact_person'] ?? ''),
        trim($data['contact_phone'] ?? ''),
        trim($data['contact_email'] ?? ''),
        trim($data['ar_contact'] ?? ''),
        trim($data['ar_phone'] ?? ''),
        trim($data['ar_email'] ?? ''),
        $data['customer_id']
    ]);

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'update_customer', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Updated customer: " . $data['name'],
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Customer updated successfully',
        'customer_id' => $data['customer_id']
    ]);

} catch (PDOException $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Check for duplicate entry error
    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'customers.name') !== false) {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'A customer with this company name already exists. Please choose a different name.'
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 