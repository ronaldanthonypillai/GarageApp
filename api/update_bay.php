<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    // Get JSON data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // First check if this is a status-only update
    if (isset($data['bay_id']) && isset($data['status']) && count($data) === 2) {
        $bay_id = filter_var($data['bay_id'], FILTER_VALIDATE_INT);
        $status = trim($data['status']);

        if (!$bay_id) {
            throw new Exception('Invalid bay ID');
        }

        // Check if bay exists
        $stmt = $conn->prepare("SELECT bay_id, status FROM repair_bays WHERE bay_id = ?");
        $stmt->execute([$bay_id]);
        $bay = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$bay) {
            throw new Exception('Bay not found');
        }

        // If marking as Available or Inactive, check if it's allowed
        if ($status === 'Available') {
            // Check if bay has any active repair items
            $stmt = $conn->prepare("
                SELECT COUNT(*) 
                FROM mechanic_assignments 
                WHERE bay_id = ? 
                AND status != 'Completed'
            ");
            $stmt->execute([$bay_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception('Cannot mark bay as Available when it has active assignments');
            }
        } else if ($status === 'Inactive') {
            // Check if bay has any active assignments
            $stmt = $conn->prepare("
                SELECT COUNT(*) 
                FROM mechanic_assignments 
                WHERE bay_id = ? 
                AND status != 'Completed'
            ");
            $stmt->execute([$bay_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception('Cannot deactivate bay when it has active assignments');
            }
        }

        // Start transaction
        $conn->beginTransaction();

        // Update only the status
        $stmt = $conn->prepare("UPDATE repair_bays SET status = ? WHERE bay_id = ?");
        $stmt->execute([$status, $bay_id]);

        // Log the activity
        $stmt = $conn->prepare("
            INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
            VALUES (?, 'update_bay_status', ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            "Updated bay status to: " . $status . " (Bay ID: " . $bay_id . ")",
            $_SERVER['REMOTE_ADDR'],
            $_SERVER['HTTP_USER_AGENT']
        ]);

        // Commit transaction
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Bay status updated successfully'
        ]);
        exit;
    }

    // If not a status update, validate all required fields
    if (!isset($data['bay_id']) || empty($data['bay_id'])) {
        throw new Exception('Invalid bay ID');
    }
    if (!isset($data['bay_number']) || empty($data['bay_number']) || 
        !isset($data['bay_name']) || empty($data['bay_name'])) {
        throw new Exception('Bay number and name are required');
    }

    $bay_id = filter_var($data['bay_id'], FILTER_VALIDATE_INT);
    $bay_number = trim($data['bay_number']);
    $bay_name = trim($data['bay_name']);
    $description = trim($data['description'] ?? '');
    $status = trim($data['status'] ?? 'Available');

    if (!$bay_id) {
        throw new Exception('Invalid bay ID format');
    }

    // Start transaction
    $conn->beginTransaction();

    // Check if bay exists
    $stmt = $conn->prepare("SELECT bay_id FROM repair_bays WHERE bay_id = ?");
    $stmt->execute([$bay_id]);
    if (!$stmt->fetch()) {
        throw new Exception('Bay not found');
    }

    // Check if bay number already exists for other bays
    $check = $conn->prepare("SELECT COUNT(*) FROM repair_bays WHERE bay_number = ? AND bay_id != ?");
    $check->execute([$bay_number, $bay_id]);
    if ($check->fetchColumn() > 0) {
        throw new Exception('Bay number already exists');
    }

    // Update bay
    $stmt = $conn->prepare("
        UPDATE repair_bays SET 
            bay_number = ?,
            bay_name = ?,
            description = ?,
            status = ?
        WHERE bay_id = ?
    ");

    $stmt->execute([
        $bay_number,
        $bay_name,
        $description,
        $status,
        $bay_id
    ]);

    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'update_bay', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Updated bay: " . $bay_name . " (Bay #" . $bay_number . ")",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Bay updated successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 