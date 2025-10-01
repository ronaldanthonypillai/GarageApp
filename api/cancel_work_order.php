<?php
require_once '../config/database.php';
require_once '../includes/session_config.php'; // If you need session/auth checks
require_once '../includes/StatusOrchestrator.php'; // Added StatusOrchestrator
// require_once '../includes/auth_check.php'; // Uncomment if auth is needed

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$work_order_id = $_POST['work_order_id'] ?? null;

if (empty($work_order_id) || !is_numeric($work_order_id)) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'Invalid Work Order ID provided.']);
    exit;
}

$work_order_id = intval($work_order_id);

try {
    $conn->beginTransaction();

    // Check current status to prevent cancelling already invoiced orders if necessary
    $stmt_check = $conn->prepare("SELECT status FROM work_orders WHERE work_order_id = ?");
    $stmt_check->execute([$work_order_id]);
    $current_status = $stmt_check->fetchColumn();

    if (!$current_status) {
        throw new Exception('Work Order not found.');
    }

    if ($current_status === 'Invoiced') {
        throw new Exception('Cannot cancel an Invoiced Work Order.');
    }
    
    if ($current_status === 'Cancelled') {
        // Optionally, treat as success if already cancelled, or throw specific message
        // For now, we prevent re-cancelling an already cancelled one as an error to avoid multiple updates.
        throw new Exception('Work Order is already cancelled.');
    }

    $stmt = $conn->prepare("UPDATE work_orders SET status = 'Cancelled', updated_at = NOW() WHERE work_order_id = ?");
    $stmt->execute([$work_order_id]);

    if ($stmt->rowCount() > 0) {
        // Create StatusOrchestrator instance and update defects
        $statusOrchestrator = new StatusOrchestrator($conn);
        
        // Get all defects associated with this work order
        $stmt = $conn->prepare("SELECT defect_id FROM defects WHERE work_order_id = ?");
        $stmt->execute([$work_order_id]);
        $defects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Update each defect's status
        foreach ($defects as $defect) {
            $statusOrchestrator->updateDefectStatus($defect['defect_id']);
        }
        
        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Work Order cancelled successfully.']);
    } else {
        // This might happen if the work order ID was valid but didn't match any row, 
        // or if the status was already 'Cancelled' and no update occurred.
        // The check above for !$current_status should catch non-existent WO_ID.
        // If status was already Cancelled, the other check catches it.
        // So this specific else might be redundant if above checks are thorough.
        throw new Exception('Failed to update work order status. It might have been already cancelled or does not exist.');
    }

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(400); // Bad Request or other error
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?> 