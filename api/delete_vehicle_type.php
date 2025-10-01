<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate required fields
    if (!isset($_POST['vehicle_type_id']) || empty($_POST['vehicle_type_id'])) {
        throw new Exception('Vehicle type ID is required');
    }

    // Log the received ID and connection details
    error_log("Attempting to delete vehicle_type_id: " . $_POST['vehicle_type_id']);
    error_log("Database name: " . DB_NAME);
    
    // Start transaction
    $conn->beginTransaction();

    // Check if vehicle type has associated vehicles
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM vehicles WHERE vehicle_type_id = ?");
    $stmt->execute([$_POST['vehicle_type_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    error_log("Associated vehicles count: " . $row['count']);

    if ($row['count'] > 0) {
        throw new Exception('Cannot delete vehicle type with associated vehicles');
    }

    // Delete vehicle type
    try {
        $stmt = $conn->prepare("DELETE FROM vehicle_types WHERE vehicle_type_id = ?");
        $stmt->execute([$_POST['vehicle_type_id']]);
        error_log("Delete query executed. Rows affected: " . $stmt->rowCount());
    } catch (PDOException $e) {
        error_log("SQL Error: " . $e->getMessage());
        throw $e;
    }

    // Check if any rows were affected
    if ($stmt->rowCount() === 0) {
        throw new Exception('Vehicle type not found');
    }

    // Commit transaction
    $conn->commit();

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Vehicle type deleted successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("Error in delete_vehicle_type.php: " . $e->getMessage());

    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 