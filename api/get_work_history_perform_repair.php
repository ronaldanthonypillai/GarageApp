<?php
require_once '../includes/init.php';
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }

    $assignment_id = intval($_GET['assignment_id'] ?? 0);

    if (!$assignment_id) {
        throw new Exception('Assignment ID is required');
    }

    // Get work history from the assignment notes
    $stmt = $conn->prepare("
        SELECT notes, start_datetime, end_datetime, status
        FROM mechanic_assignments
        WHERE assignment_id = ?
    ");
    $stmt->execute([$assignment_id]);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment) {
        throw new Exception('Assignment not found');
    }

    echo json_encode([
        'success' => true,
        'notes' => $assignment['notes'] ?: 'No work history available.',
        'start_datetime' => $assignment['start_datetime'],
        'end_datetime' => $assignment['end_datetime'],
        'status' => $assignment['status']
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?> 