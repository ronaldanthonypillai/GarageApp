<?php
session_start();
require_once '../config/database.php';
require_once '../vendor/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    // Validate required fields
    $required_fields = ['name', 'employee_id'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || empty($_POST[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }

    $conn->beginTransaction();

    // Check if employee_id is unique
    $stmt = $conn->prepare("SELECT COUNT(*) FROM mechanics WHERE employee_id = ?");
    $stmt->execute([$_POST['employee_id']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception("Employee ID already exists");
    }

    // Insert mechanic
    $stmt = $conn->prepare("
        INSERT INTO mechanics 
        (name, employee_id, contact_number, status, efficiency_rating, created_at, updated_at)
        VALUES (?, ?, ?, ?, 100, NOW(), NOW())
    ");
    $stmt->execute([
        $_POST['name'],
        $_POST['employee_id'],
        $_POST['contact_number'] ?? null,
        $_POST['status'] ?? 'Available'
    ]);

    $mechanic_id = $conn->lastInsertId();

    // Generate QR Code with MECHANIC- prefix
    $qrData = 'MECHANIC-' . $_POST['employee_id'];

    $options = new QROptions([
        'outputType' => QRCode::OUTPUT_IMAGE_PNG,
        'eccLevel' => QRCode::ECC_L,
        'scale' => 5,
        'imageBase64' => false,
    ]);

    $qrCode = new QRCode($options);
    $qrFileName = 'mechanic_' . $mechanic_id . '.png';
    $qrFilePath = '../uploads/mechanic/' . $qrFileName;
    
    // Save QR code image
    $qrCode->render($qrData, $qrFilePath);

    // Update mechanic record with QR code path
    $stmt = $conn->prepare("UPDATE mechanics SET qr_code_path = ? WHERE mechanic_id = ?");
    $stmt->execute(['uploads/mechanic/' . $qrFileName, $mechanic_id]);

    // Insert specialties if provided
    if (isset($_POST['specialties']) && is_array($_POST['specialties'])) {
        $stmt = $conn->prepare("
            INSERT INTO mechanic_specialties 
            (mechanic_id, specialty, created_at)
            VALUES (?, ?, NOW())
        ");

        foreach ($_POST['specialties'] as $specialty) {
            if (!empty($specialty)) {
                $stmt->execute([$mechanic_id, $specialty]);
            }
        }
    }

    $conn->commit();
    echo json_encode([
        'success' => true,
        'message' => 'Mechanic added successfully',
        'mechanic_id' => $mechanic_id
    ]);

} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Check for duplicate entry error
    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'employee_id') !== false) {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'Employee ID already exists. Please choose a different Employee ID.'
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Handle our custom duplicate check error
    if ($e->getMessage() === 'Employee ID already exists') {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'Employee ID already exists. Please choose a different Employee ID.'
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} 