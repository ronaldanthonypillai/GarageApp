<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Fetch all vehicles with their customer info
    $stmt = $conn->prepare("
        SELECT 
            v.vehicle_id,
            v.unit_number,
            v.year,
            v.make,
            v.model,
            v.vin,
            c.name as customer_name
        FROM vehicles v
        JOIN customers c ON v.customer_id = c.customer_id
        ORDER BY v.unit_number
    ");
    $stmt->execute();
    $vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'vehicles' => $vehicles
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 