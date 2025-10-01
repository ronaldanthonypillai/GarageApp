<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate required fields
    if (!isset($_POST['name']) || empty($_POST['name'])) {
        throw new Exception('Name is required');
    }

    // Start transaction
    $conn->beginTransaction();

    // Prepare and execute insert statement
    $stmt = $conn->prepare("INSERT INTO vehicle_types (name, description) VALUES (?, ?)");
    $stmt->execute([$_POST['name'], $_POST['description']]);

    // Get the new vehicle type ID
    $vehicle_type_id = $conn->lastInsertId();

    // Commit transaction
    $conn->commit();

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Vehicle type created successfully',
        'vehicle_type_id' => $vehicle_type_id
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