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
    if (isset($_GET['id'])) {
        // Fetch single mechanic with details
        $stmt = $conn->prepare("
            SELECT 
                m.*,
                GROUP_CONCAT(ms.specialty) as specialties,
                m.qr_code_path
            FROM mechanics m
            LEFT JOIN mechanic_specialties ms ON m.mechanic_id = ms.mechanic_id
            WHERE m.mechanic_id = ?
            GROUP BY m.mechanic_id
        ");
        $stmt->execute([$_GET['id']]);
        $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$mechanic) {
            throw new Exception('Mechanic not found');
        }

        // Format specialties as array
        $mechanic['specialties'] = $mechanic['specialties'] ? explode(',', $mechanic['specialties']) : [];
        
        // Fix QR code path - remove leading slash
        if ($mechanic['qr_code_path']) {
            $mechanic['qr_code_path'] = 'uploads/mechanic/' . basename($mechanic['qr_code_path']);
        }

        echo json_encode(['success' => true, 'data' => $mechanic]);
    } else {
        // Fetch all mechanics with basic info
        $stmt = $conn->prepare("
            SELECT 
                m.*,
                GROUP_CONCAT(DISTINCT msp.specialty) as specialties
            FROM mechanics m
            LEFT JOIN mechanic_specialties msp ON m.mechanic_id = msp.mechanic_id
            GROUP BY m.mechanic_id
            ORDER BY m.name
        ");
        $stmt->execute();
        $mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'data' => $mechanics]);
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 