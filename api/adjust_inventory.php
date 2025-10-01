<?php
/**
 * Adjust Inventory API
 * 
 * This API handles adjustments to inventory, specifically for marking items as defective or returns.
 * Creates a transaction record and updates current stock.
 */

require_once '../includes/init.php';
require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Set appropriate headers
header('Content-Type: application/json');

// Verify request method
if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Only POST requests are accepted.'
    ]);
    exit;
}

// Verify CSRF token for security
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'CSRF token validation failed.'
    ]);
    exit;
}

// Get form inputs
$inventory_id = filter_input(INPUT_POST, 'inventory_id', FILTER_VALIDATE_INT);
$part_id = filter_input(INPUT_POST, 'part_id', FILTER_SANITIZE_STRING);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
$adjustment_type = filter_input(INPUT_POST, 'adjustment_type', FILTER_SANITIZE_STRING);
$adjustment_action = filter_input(INPUT_POST, 'adjustment_action', FILTER_SANITIZE_STRING);
$notes = filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_STRING);

// Validate required fields
if (!$inventory_id) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid inventory ID'
    ]);
    exit;
}

if (!$quantity || $quantity <= 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Quantity must be a positive number'
    ]);
    exit;
}

// Validate the adjustment type
$valid_adjustment_types = ['Stock Adjustment', 'Return'];
if (!in_array($adjustment_type, $valid_adjustment_types)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid adjustment type'
    ]);
    exit;
}

// Validate adjustment action
$valid_adjustment_actions = ['mark_defective', 'reverse_defective'];
if (!in_array($adjustment_action, $valid_adjustment_actions)) {
    $adjustment_action = 'mark_defective'; // Default to mark_defective for backward compatibility
}

try {
    // Start transaction
    $conn->beginTransaction();
    
    // Check if inventory exists and has enough stock
    $check_sql = "SELECT part_id, current_stock, lot_number FROM inventory WHERE inventory_id = :inventory_id";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bindParam(':inventory_id', $inventory_id, PDO::PARAM_INT);
    $check_stmt->execute();
    
    $inventory_data = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$inventory_data) {
        throw new Exception('Inventory item not found');
    }
    
    if ($inventory_data['current_stock'] < $quantity) {
        throw new Exception('Insufficient stock available');
    }
    
    // If part_id wasn't provided, use the one from the database
    if (empty($part_id)) {
        $part_id = $inventory_data['part_id'];
    }
    
    // Handle notes based on adjustment action
    $enhanced_notes = "Lot#: " . $inventory_data['lot_number'];
    if (!empty($notes)) {
        if ($adjustment_action === 'reverse_defective') {
            $enhanced_notes .= " | REVERSED: " . $notes;
        } else {
        $enhanced_notes .= " | " . $notes;
        }
    } else {
        if ($adjustment_action === 'reverse_defective') {
            $enhanced_notes .= " | REVERSED: Transaction reversal";
        }
    }
    
    // For reversal, we set stock to zero instead of adding back
    if ($adjustment_action === 'reverse_defective') {
        $transaction_type = 'out';
        $stock_change = -$inventory_data['current_stock']; // Remove all remaining stock to make it zero
        $quantity_to_record = $inventory_data['current_stock']; // Record the actual quantity removed
    } else {
        $transaction_type = 'out';
        $stock_change = -$quantity; // Normal defective marking
        $quantity_to_record = $quantity;
    }
    
    // Create the transaction record
    $transaction_sql = "
        INSERT INTO inventory_transactions (
            inventory_id, 
            part_id,
            transaction_type, 
            quantity, 
            reference, 
            notes, 
            document_type, 
            transaction_date,
            created_by
        ) VALUES (
            :inventory_id,
            :part_id,
            :transaction_type,
            :quantity,
            :reference,
            :notes,
            :document_type,
            CURRENT_DATE(),
            :created_by
        )
    ";
    
    $transaction_stmt = $conn->prepare($transaction_sql);
    $transaction_stmt->bindParam(':inventory_id', $inventory_id, PDO::PARAM_INT);
    $transaction_stmt->bindParam(':part_id', $part_id, PDO::PARAM_STR);
    $transaction_stmt->bindParam(':transaction_type', $transaction_type, PDO::PARAM_STR);
    $transaction_stmt->bindParam(':quantity', $quantity_to_record, PDO::PARAM_INT);
    
    // Generate a reference number
    $reference = 'ADJ-' . date('YmdHis') . '-' . mt_rand(1000, 9999);
    $transaction_stmt->bindParam(':reference', $reference, PDO::PARAM_STR);
    
    $transaction_stmt->bindParam(':notes', $enhanced_notes, PDO::PARAM_STR);
    $transaction_stmt->bindParam(':document_type', $adjustment_type, PDO::PARAM_STR);
    $transaction_stmt->bindParam(':created_by', $_SESSION['user_id'], PDO::PARAM_INT);
    
    $transaction_stmt->execute();
    
    // Update inventory stock
    $update_sql = "
        UPDATE inventory 
        SET current_stock = current_stock + :stock_change,
            updated_at = CURRENT_TIMESTAMP
        WHERE inventory_id = :inventory_id
    ";
    
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bindParam(':stock_change', $stock_change, PDO::PARAM_INT);
    $update_stmt->bindParam(':inventory_id', $inventory_id, PDO::PARAM_INT);
    $update_stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    // Determine success message based on action
    $success_message = ($adjustment_action === 'reverse_defective') 
        ? 'Defective transaction reversed successfully' 
        : 'Stock adjustment completed successfully';
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => $success_message,
        'data' => [
            'inventory_id' => $inventory_id,
            'part_id' => $part_id,
            'quantity' => $quantity,
            'adjustment_type' => $adjustment_type,
            'adjustment_action' => $adjustment_action,
            'reference' => $reference,
            'lot_number' => $inventory_data['lot_number'],
            'new_stock' => $inventory_data['current_stock'] + $stock_change
        ]
    ]);
    
} catch (Exception $e) {
    // Roll back transaction on error
    $conn->rollBack();
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?> 