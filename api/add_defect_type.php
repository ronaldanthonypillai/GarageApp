<?php
require_once '../config/database.php';
header('Content-Type: application/json');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!isset($input['name']) || trim($input['name']) === '') {
        throw new Exception('Defect type name is required.');
    }
    if (!isset($input['description']) || trim($input['description']) === '') {
        throw new Exception('Defect type description is required.');
    }
    if (!isset($input['vehicle_types']) || !is_array($input['vehicle_types']) || count($input['vehicle_types']) === 0) {
        throw new Exception('At least one vehicle type is required.');
    }
    $name = trim($input['name']);
    $description = trim($input['description']);
    $vehicle_types = $input['vehicle_types'];

    // Start transaction
    $conn->beginTransaction();
    // Insert defect type
    $stmt = $conn->prepare("INSERT INTO defect_types (name, description) VALUES (?, ?)");
    $stmt->execute([$name, $description]);
    $defect_type_id = $conn->lastInsertId();
    // Insert vehicle type associations
    $stmt = $conn->prepare("INSERT INTO defect_type_vehicle_types (defect_type_id, vehicle_type_id) VALUES (?, ?)");
    foreach ($vehicle_types as $vt_id) {
        $stmt->execute([$defect_type_id, $vt_id]);
    }
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Defect type added successfully.']);
} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 