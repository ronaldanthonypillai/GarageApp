<?php
session_start();
require_once '../config/database.php';

// Set headers
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Check if defect_id is provided
if (!isset($_GET['defect_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Defect ID is required']);
    exit;
}

try {
    // Prepare and execute query
    $stmt = $conn->prepare("
        SELECT 
            d.*,
            v.unit_number,
            v.make,
            v.model,
            v.year,
            c.name as customer_name
        FROM defects d
        LEFT JOIN vehicles v ON d.vehicle_id = v.vehicle_id
        LEFT JOIN customers c ON v.customer_id = c.customer_id
        WHERE d.defect_id = :defect_id
    ");
    
    $stmt->execute([':defect_id' => $_GET['defect_id']]);
    $defect = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$defect) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Defect not found']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Defect retrieved successfully',
        'data' => $defect
    ]);

} catch (PDOException $e) {
    error_log("Error retrieving defect: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve defect details'
    ]);
} 