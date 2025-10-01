<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate required fields
    if (!isset($_POST['vehicle_type_id']) || empty($_POST['vehicle_type_id'])) {
        throw new Exception('Vehicle type ID is required');
    }
    if (!isset($_POST['name']) || empty($_POST['name'])) {
        throw new Exception('Name is required');
    }

    // First check if vehicle type exists
    $checkStmt = $conn->prepare("SELECT vehicle_type_id FROM vehicle_types WHERE vehicle_type_id = ?");
    $checkStmt->execute([$_POST['vehicle_type_id']]);
    if (!$checkStmt->fetch()) {
        throw new Exception('Vehicle type not found');
    }

    // Start transaction
    $conn->beginTransaction();

    // Prepare and execute update statement
    $stmt = $conn->prepare("UPDATE vehicle_types SET name = ?, description = ? WHERE vehicle_type_id = ?");
    $stmt->execute([$_POST['name'], $_POST['description'], $_POST['vehicle_type_id']]);

    // Commit transaction
    $conn->commit();

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Vehicle type updated successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Handle unique constraint violation specifically
    if (strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'unique_vehicle_type_name') !== false) {
        $message = 'A vehicle type with this name already exists. Please choose a different name.';
    } else {
        $message = $e->getMessage();
    }

    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $message
    ]);
} 