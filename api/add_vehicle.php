<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    $required_fields = [
        'customer_id',
        'vehicle_type_id',
        'year',
        'make',
        'model',
        'status',
        'vin',
        'unit_number'
    ];
    
    foreach ($required_fields as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }
    
    // Validate status
    $valid_statuses = ['Drivable', 'In Service', 'Out of Service', 'Scrapped', 'Ordered'];
    if (!in_array($data['status'], $valid_statuses)) {
        throw new Exception('Invalid vehicle status');
    }
    
    // Check for duplicate VIN
    $stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE vin = ?");
    $stmt->execute([$data['vin']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('A vehicle with this VIN already exists');
    }
    
    // Check for duplicate unit number
    $stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE unit_number = ?");
    $stmt->execute([$data['unit_number']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('A vehicle with this unit number already exists');
    }
    
    // Start transaction
    $conn->beginTransaction();
    
    // Insert vehicle
    $stmt = $conn->prepare("
        INSERT INTO vehicles (
            customer_id,
            vehicle_type_id,
            year,
            make,
            model,
            trim,
            status,
            vin,
            unit_number
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $data['customer_id'],
        $data['vehicle_type_id'],
        $data['year'],
        $data['make'],
        $data['model'],
        $data['trim'] ?? null,
        $data['status'],
        $data['vin'],
        $data['unit_number']
    ]);
    
    $vehicle_id = $conn->lastInsertId();
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Vehicle added successfully',
        'vehicle_id' => $vehicle_id
    ]);
    
} catch (PDOException $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Check for duplicate entry error
    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
        if (strpos($e->getMessage(), 'vin') !== false) {
            http_response_code(409); // Conflict
            echo json_encode([
                'success' => false,
                'message' => 'A vehicle with this VIN already exists. Please check the VIN and try again.'
            ]);
        } elseif (strpos($e->getMessage(), 'unit_number') !== false) {
            http_response_code(409); // Conflict
            echo json_encode([
                'success' => false,
                'message' => 'A vehicle with this unit number already exists. Please check the unit number and try again.'
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Handle our custom duplicate check error
    if ($e->getMessage() === 'A vehicle with this VIN already exists') {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'A vehicle with this VIN already exists. Please check the VIN and try again.'
        ]);
    } elseif ($e->getMessage() === 'A vehicle with this unit number already exists') {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'A vehicle with this unit number already exists. Please check the unit number and try again.'
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} 