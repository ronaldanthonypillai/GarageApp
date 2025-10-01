<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    if (!isset($_POST['mechanic_id'])) {
        throw new Exception('Mechanic ID is required');
    }

    // Check if mechanic exists
    $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE mechanic_id = ?");
    $stmt->execute([$_POST['mechanic_id']]);
    if (!$stmt->fetch()) {
        throw new Exception('Mechanic not found');
    }

    // Check if employee_id is unique when changed
    if (isset($_POST['employee_id'])) {
        $stmt = $conn->prepare("
            SELECT COUNT(*) 
            FROM mechanics 
            WHERE employee_id = ? 
            AND mechanic_id != ?
        ");
        $stmt->execute([$_POST['employee_id'], $_POST['mechanic_id']]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception('Employee ID already exists');
        }
    }

    $conn->beginTransaction();

    // Update mechanic details
    $updateFields = [];
    $params = [];
    $allowedFields = ['name', 'employee_id', 'contact_number', 'status'];

    foreach ($allowedFields as $field) {
        if (isset($_POST[$field]) && $_POST[$field] !== '') {
            $updateFields[] = "$field = ?";
            $params[] = $_POST[$field];
        }
    }

    if (!empty($updateFields)) {
        $updateFields[] = "updated_at = NOW()";
        $params[] = $_POST['mechanic_id'];

        $sql = "UPDATE mechanics SET " . implode(', ', $updateFields) . " WHERE mechanic_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
    }

    // Update specialties if provided
    if (isset($_POST['specialties'])) {
        $stmt = $conn->prepare("DELETE FROM mechanic_specialties WHERE mechanic_id = ?");
        $stmt->execute([$_POST['mechanic_id']]);

        if (is_array($_POST['specialties']) && !empty($_POST['specialties'])) {
            $stmt = $conn->prepare("
                INSERT INTO mechanic_specialties 
                (mechanic_id, specialty, created_at)
                VALUES (?, ?, NOW())
            ");

            foreach ($_POST['specialties'] as $specialty) {
                if (!empty($specialty)) {
                    $stmt->execute([$_POST['mechanic_id'], $specialty]);
                }
            }
        }
    }

    $conn->commit();
    echo json_encode([
        'success' => true,
        'message' => 'Mechanic updated successfully'
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 