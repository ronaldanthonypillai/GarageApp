<?php
require_once '../config/database.php';
header('Content-Type: application/json');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!isset($input['defect_type_id']) || !is_numeric($input['defect_type_id'])) {
        throw new Exception('Defect type ID is required.');
    }
    $defect_type_id = intval($input['defect_type_id']);
    $conn->beginTransaction();
    // Delete associations first
    $stmt = $conn->prepare('DELETE FROM defect_type_vehicle_types WHERE defect_type_id = ?');
    $stmt->execute([$defect_type_id]);
    // Delete the defect type
    $stmt = $conn->prepare('DELETE FROM defect_types WHERE defect_type_id = ?');
    $stmt->execute([$defect_type_id]);
    if ($stmt->rowCount() === 0) {
        throw new Exception('Defect type not found or already deleted.');
    }
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Defect type deleted successfully.']);
} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 