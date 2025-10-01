<?php
require_once '../config/database.php';
header('Content-Type: application/json');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!isset($input['defect_type_id']) || !is_numeric($input['defect_type_id'])) {
        throw new Exception('Defect type ID is required.');
    }
    if (!isset($input['name']) || trim($input['name']) === '') {
        throw new Exception('Defect type name is required.');
    }
    if (!isset($input['description']) || trim($input['description']) === '') {
        throw new Exception('Defect type description is required.');
    }
    if (!isset($input['vehicle_types']) || !is_array($input['vehicle_types']) || count($input['vehicle_types']) === 0) {
        throw new Exception('At least one vehicle type is required.');
    }
    $defect_type_id = intval($input['defect_type_id']);
    $name = trim($input['name']);
    $description = trim($input['description']);
    $vehicle_types = $input['vehicle_types'];

    $conn->beginTransaction();
    // Update defect type
    $stmt = $conn->prepare('UPDATE defect_types SET name = ?, description = ?, updated_at = NOW() WHERE defect_type_id = ?');
    $stmt->execute([$name, $description, $defect_type_id]);
    // Remove old associations
    $stmt = $conn->prepare('DELETE FROM defect_type_vehicle_types WHERE defect_type_id = ?');
    $stmt->execute([$defect_type_id]);
    // Insert new associations
    $stmt = $conn->prepare('INSERT INTO defect_type_vehicle_types (defect_type_id, vehicle_type_id) VALUES (?, ?)');
    foreach ($vehicle_types as $vt_id) {
        $stmt->execute([$defect_type_id, $vt_id]);
    }
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Defect type updated successfully.']);
} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 