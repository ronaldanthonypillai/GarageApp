<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (empty($data['mechanic_id']) || !is_numeric($data['mechanic_id'])) {
        throw new Exception('Valid mechanic ID is required');
    }

    $mechanic_id = intval($data['mechanic_id']);

    // Check if mechanic exists
    $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE mechanic_id = ?");
    $stmt->execute([$mechanic_id]);
    if (!$stmt->fetch()) {
        throw new Exception('Mechanic not found');
    }

    // Check if mechanic has active assignments
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM mechanic_assignments 
        WHERE mechanic_id = ? 
        AND status NOT IN ('Completed')
    ");
    $stmt->execute([$mechanic_id]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Cannot deactivate mechanic: Has active or scheduled assignments');
    }

    // Set mechanic status to Inactive
    $stmt = $conn->prepare("
        UPDATE mechanics 
        SET status = 'Inactive',
            updated_at = NOW() 
        WHERE mechanic_id = ?
    ");
    $stmt->execute([$mechanic_id]);

    if ($stmt->rowCount() === 0) {
        throw new Exception('Failed to update mechanic status');
    }

    echo json_encode([
        'success' => true,
        'message' => 'Mechanic has been marked as inactive'
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 