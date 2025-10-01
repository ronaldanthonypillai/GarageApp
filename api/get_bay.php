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
    $bay_id = filter_var($_GET['bay_id'], FILTER_VALIDATE_INT);

    if (!$bay_id) {
        throw new Exception('Invalid bay ID');
    }

    $stmt = $conn->prepare("
        SELECT 
            rb.bay_id, 
            rb.bay_number, 
            rb.bay_name, 
            rb.description, 
            CASE 
                WHEN EXISTS (
                    SELECT 1 FROM mechanic_assignments ma 
                    WHERE ma.bay_id = rb.bay_id 
                    AND ma.status = 'In Progress'
                ) THEN 'In Use'
                ELSE rb.status
            END as status,
            CASE 
                WHEN EXISTS (
                    SELECT 1 FROM mechanic_assignments ma 
                    WHERE ma.bay_id = rb.bay_id 
                    AND ma.status = 'In Progress'
                ) THEN 1
                ELSE 0
            END as is_in_use
        FROM repair_bays rb
        WHERE rb.bay_id = ?
    ");
    $stmt->execute([$bay_id]);
    
    if ($bay = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo json_encode([
            'success' => true,
            'data' => $bay
        ]);
    } else {
        throw new Exception('Bay not found');
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 