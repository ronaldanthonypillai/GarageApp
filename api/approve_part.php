<?php
require_once '../includes/init.php';
require_once '../includes/session_config.php';
require_once '../config/database.php';
require_once '../includes/csrf_helper.php';

// Don't include auth_check.php here as it has automatic redirects
// We'll handle authentication manually

header('Content-Type: application/json');

try {
    // Start session if not already started
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Validate CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        throw new Exception('Invalid security token');
    }

    // Validate session and permissions
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }

    // Load user manager to check permissions
    require_once '../includes/classes/UserManager.php';
    $userManager = new UserManager($conn);
    $permissions = $userManager->getUserPermissions($_SESSION['user_id']);
    
    if (!in_array('manage_inventory', $permissions)) {
        throw new Exception('You do not have permission to approve parts');
    }

    // Validate input
    $part_id = intval($_POST['part_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $rejection_reason = $_POST['rejection_reason'] ?? '';

    if (!$part_id || !in_array($action, ['approve', 'reject'])) {
        throw new Exception('Invalid request parameters');
    }

    if ($action === 'reject' && empty($rejection_reason)) {
        throw new Exception('Rejection reason is required');
    }

    $conn->beginTransaction();

    // Get the part request details
    $stmt = $conn->prepare("
        SELECT wopu.*, i.current_stock, i.part_name_number
        FROM work_order_parts_used wopu
        JOIN inventory i ON wopu.inventory_id = i.inventory_id
        WHERE wopu.work_order_parts_used_id = ? AND wopu.status = 'Pending Approval'
        FOR UPDATE
    ");
    $stmt->execute([$part_id]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        throw new Exception('Part request not found or already processed');
    }

    if ($action === 'approve') {
        // Check if sufficient stock is available
        if ($request['current_stock'] < $request['quantity']) {
            throw new Exception('Insufficient stock available');
        }

        // Update the request status
        $stmt = $conn->prepare("
            UPDATE work_order_parts_used 
            SET status = 'Approved',
                approved_by = ?,
                approved_at = NOW()
            WHERE work_order_parts_used_id = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $part_id]);

        // Update inventory stock
        $stmt = $conn->prepare("
            UPDATE inventory 
            SET current_stock = current_stock - ?
            WHERE inventory_id = ?
        ");
        $stmt->execute([$request['quantity'], $request['inventory_id']]);

        // Create inventory transaction
        $stmt = $conn->prepare("
            INSERT INTO inventory_transactions 
            (inventory_id, part_id, transaction_type, quantity, unit_price, total_amount, 
             transaction_date, document_type, reference, notes, created_by)
            VALUES (?, ?, 'out', ?, ?, ?, CURDATE(), 'Sales Order', ?, ?, ?)
        ");
        $reference = "WO-" . $request['work_order_id'];
        $notes = "Approved additional part request";
        $stmt->execute([
            $request['inventory_id'],
            $request['part_name_number'],
            $request['quantity'],
            $request['unit_price'],
            $request['total_price'],
            $reference,
            $notes,
            $_SESSION['user_id']
        ]);

        $message = 'Part request approved successfully';
    } else {
        // Reject the request
        $stmt = $conn->prepare("
            UPDATE work_order_parts_used 
            SET status = 'Rejected',
                approved_by = ?,
                approved_at = NOW(),
                rejection_reason = ?
            WHERE work_order_parts_used_id = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $rejection_reason, $part_id]);

        $message = 'Part request rejected successfully';
    }

    // Log the action
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?)
    ");
    $action_type = $action === 'approve' ? 'approve_part' : 'reject_part';
    $description = ($action === 'approve' ? 'Approved' : 'Rejected') . 
                  " part request for Work Order #" . $request['work_order_id'] . 
                  " - Part: " . $request['part_name_number'];
    $stmt->execute([
        $_SESSION['user_id'],
        $action_type,
        $description,
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => $message
    ]);

} catch (Exception $e) {
    if (isset($conn)) {
        $conn->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?> 