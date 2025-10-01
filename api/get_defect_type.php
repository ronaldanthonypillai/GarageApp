<?php
require_once '../config/database.php';
header('Content-Type: application/json');

try {
    if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
        throw new Exception('Defect type ID is required.');
    }
    $id = intval($_GET['id']);
    $stmt = $conn->prepare('SELECT * FROM defect_types WHERE defect_type_id = ?');
    $stmt->execute([$id]);
    $defect = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$defect) {
        throw new Exception('Defect type not found.');
    }
    
    // Get associated vehicle type IDs and names
    $stmt = $conn->prepare('
        SELECT vt.vehicle_type_id, vt.name 
        FROM defect_type_vehicle_types dtvt 
        JOIN vehicle_types vt ON dtvt.vehicle_type_id = vt.vehicle_type_id 
        WHERE dtvt.defect_type_id = ?
    ');
    $stmt->execute([$id]);
    $vehicle_types = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $defect['vehicle_type_ids'] = array_map('strval', array_column($vehicle_types, 'vehicle_type_id'));
    $defect['vehicle_type_names'] = array_column($vehicle_types, 'name');
    
    echo json_encode(['success' => true, 'data' => $defect]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 