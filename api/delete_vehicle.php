<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['vehicle_id']) || !is_numeric($input['vehicle_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid vehicle ID']);
    exit;
}

$vehicle_id = (int)$input['vehicle_id'];

try {
    // Start transaction
    $conn->beginTransaction();

    // Check if vehicle exists and get its details
    $stmt = $conn->prepare("SELECT customer_id FROM vehicles WHERE vehicle_id = ?");
    $stmt->execute([$vehicle_id]);
    $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$vehicle) {
        throw new Exception('Vehicle not found');
    }

    // Check if vehicle has any work orders
    $stmt = $conn->prepare("SELECT COUNT(*) FROM work_orders WHERE vehicle_id = ?");
    $stmt->execute([$vehicle_id]);
    $workOrderCount = $stmt->fetchColumn();

    if ($workOrderCount > 0) {
        throw new Exception('Cannot delete vehicle with existing work orders');
    }

    // Delete vehicle
    $stmt = $conn->prepare("DELETE FROM vehicles WHERE vehicle_id = ?");
    $stmt->execute([$vehicle_id]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Vehicle deleted successfully'
    ]);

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