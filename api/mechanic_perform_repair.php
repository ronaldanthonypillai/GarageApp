<?php
require_once '../includes/init.php';
session_start();
require_once '../config/database.php';
require_once '../includes/StatusOrchestrator.php';

header('Content-Type: application/json');

try {
    // Validate session and user
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }

    $action = $_POST['action'] ?? '';
    $assignment_id = intval($_POST['assignment_id'] ?? 0);
    $user_id = $_SESSION['user_id'];

    if (!$assignment_id) {
        throw new Exception('Assignment ID is required');
    }

    // Get assignment details
    $stmt = $conn->prepare("
        SELECT ma.*, wori.work_order_id, ri.name as repair_name
        FROM mechanic_assignments ma
        JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        WHERE ma.assignment_id = ?
    ");
    $stmt->execute([$assignment_id]);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment) {
        throw new Exception('Assignment not found');
    }

    $conn->beginTransaction();
    
    // Create StatusOrchestrator instance
    $statusOrchestrator = new StatusOrchestrator($conn);

    switch ($action) {
        case 'start_work':
            // Update assignment status to In Progress and set actual start time
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET status = 'In Progress', 
                    actual_start_datetime = NOW(),
                    updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);

            // Update work order status using StatusOrchestrator
            $statusOrchestrator->updateStatusesForWorkOrder($assignment['work_order_id']);

            // Log the activity
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'work_start', ?, ?, ?)
            ");
            $description = "Started work on repair: " . $assignment['repair_name'] . " (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Work started successfully'];
            break;

        case 'end_work':
            // Update assignment status to Completed and set actual end time
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET status = 'Completed', 
                    actual_end_datetime = NOW(),
                    updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);
            
            // Update work order status using StatusOrchestrator
            $statusOrchestrator->updateStatusesForWorkOrder($assignment['work_order_id']);

            // Log the activity
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'work_complete', ?, ?, ?)
            ");
            $description = "Completed work on repair: " . $assignment['repair_name'] . " (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Work completed successfully'];
            break;

        case 'pause_work':
            // Check if assignment is currently in progress
            if ($assignment['status'] !== 'In Progress') {
                throw new Exception('Can only pause work that is currently in progress');
            }

            $pause_notes = $_POST['pause_notes'] ?? '';

            // Update assignment status to Paused
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET status = 'Paused', 
                    updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);

            // Create pause session record
            $stmt = $conn->prepare("
                INSERT INTO mechanic_pause_sessions 
                (assignment_id, pause_start_datetime, pause_notes)
                VALUES (?, NOW(), ?)
            ");
            $stmt->execute([$assignment_id, $pause_notes]);

            // Log the activity
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'work_pause', ?, ?, ?)
            ");
            $description = "Paused work on repair: " . $assignment['repair_name'] . " (Assignment ID: $assignment_id)";
            if ($pause_notes) {
                $description .= " - Reason: " . $pause_notes;
            }
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Work paused successfully'];
            break;

        case 'resume_work':
            // Check if assignment is currently paused
            if ($assignment['status'] !== 'Paused') {
                throw new Exception('Can only resume work that is currently paused');
            }

            // Update assignment status to In Progress
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET status = 'In Progress', 
                    updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);

            // Update the most recent pause session with end time and calculate duration
            $stmt = $conn->prepare("
                UPDATE mechanic_pause_sessions 
                SET pause_end_datetime = NOW(),
                    duration_minutes = TIMESTAMPDIFF(MINUTE, pause_start_datetime, NOW()),
                    updated_at = NOW()
                WHERE assignment_id = ? 
                AND pause_end_datetime IS NULL
                ORDER BY pause_start_datetime DESC 
                LIMIT 1
            ");
            $stmt->execute([$assignment_id]);

            // Log the activity
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'work_resume', ?, ?, ?)
            ");
            $description = "Resumed work on repair: " . $assignment['repair_name'] . " (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Work resumed successfully'];
            break;

        case 'add_repair_performed':
            $repair_description = $_POST['repair_description'] ?? '';
            
            if (empty($repair_description)) {
                throw new Exception('Repair description is required');
            }

            // Add repair performed note to assignment
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET notes = CONCAT(
                    COALESCE(notes, ''), 
                    'REPAIR PERFORMED (', NOW(), '):\n',
                    'Description: ', ?, '\n',
                    'Performed by: User ID ', ?, '\n\n'
                ),
                updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$repair_description, $user_id, $assignment_id]);

            $response = ['success' => true, 'message' => 'Repair performed record added successfully'];
            break;

        case 'add_parts_used':
            $inventory_id = intval($_POST['inventory_id'] ?? 0);
            $quantity = intval($_POST['quantity'] ?? 0);
            $unit_price = floatval($_POST['unit_price'] ?? 0);
            
            if (!$inventory_id || !$quantity) {
                throw new Exception('Inventory ID and quantity are required');
            }

            // Get inventory details
            $stmt = $conn->prepare("
                SELECT part_name_number, current_stock, unit_cost, sale_price 
                FROM inventory 
                WHERE inventory_id = ?
            ");
            $stmt->execute([$inventory_id]);
            $inventory = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$inventory) {
                throw new Exception('Part not found in inventory');
            }

            // Check if enough stock available
            if ($inventory['current_stock'] < $quantity) {
                throw new Exception('Insufficient stock available. Current stock: ' . $inventory['current_stock']);
            }

            // Use sale price if unit_price not provided
            if ($unit_price == 0) {
                $unit_price = $inventory['sale_price'] ?: $inventory['unit_cost'];
            }

            $total_price = $quantity * $unit_price;

            // Get the work_order_repair_item_id for this assignment
            $stmt = $conn->prepare("
                SELECT work_order_repair_item_id 
                FROM mechanic_assignments 
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);
            $work_order_repair_item = $stmt->fetch(PDO::FETCH_ASSOC);
            $work_order_repair_item_id = $work_order_repair_item ? $work_order_repair_item['work_order_repair_item_id'] : null;

            // Add parts used record with status 'Accepted'
            $stmt = $conn->prepare("
                INSERT INTO work_order_parts_used 
                (work_order_id, work_order_repair_item_id, inventory_id, quantity, unit_price, total_price, status, notes)
                VALUES (?, ?, ?, ?, ?, ?, 'Accepted', ?)
            ");
            $notes = "Added by mechanic ID: $user_id on " . date('Y-m-d H:i:s');
            $stmt->execute([
                $assignment['work_order_id'], 
                $work_order_repair_item_id, 
                $inventory_id, 
                $quantity, 
                $unit_price, 
                $total_price,
                $notes
            ]);

            // Update inventory stock
            $stmt = $conn->prepare("
                UPDATE inventory 
                SET current_stock = current_stock - ?
                WHERE inventory_id = ?
            ");
            $stmt->execute([$quantity, $inventory_id]);

            // Create inventory transaction
            $stmt = $conn->prepare("
                INSERT INTO inventory_transactions 
                (inventory_id, part_id, transaction_type, quantity, unit_price, total_amount, 
                 transaction_date, document_type, reference, notes, created_by)
                VALUES (?, ?, 'out', ?, ?, ?, CURDATE(), 'Sales Order', ?, ?, ?)
            ");
            $part_id = $inventory['part_name_number'];
            $reference = "WO-" . $assignment['work_order_id'];
            $notes = "Parts used in work order (Assignment ID: $assignment_id)";
            $stmt->execute([$inventory_id, $part_id, $quantity, $unit_price, $total_price, $reference, $notes, $user_id]);


            $response = ['success' => true, 'message' => 'Parts usage recorded successfully'];
            break;

        case 'request_inventory_parts':
            $inventory_id = intval($_POST['inventory_id'] ?? 0);
            $quantity = intval($_POST['quantity'] ?? 0);
            $unit_price = floatval($_POST['unit_price'] ?? 0);
            
            if (!$inventory_id || !$quantity) {
                throw new Exception('Inventory ID and quantity are required');
            }

            // Get inventory details
            $stmt = $conn->prepare("
                SELECT part_name_number, current_stock, unit_cost, sale_price 
                FROM inventory 
                WHERE inventory_id = ?
            ");
            $stmt->execute([$inventory_id]);
            $inventory = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$inventory) {
                throw new Exception('Part not found in inventory');
            }

            // Check if enough stock available
            if ($inventory['current_stock'] < $quantity) {
                throw new Exception('Insufficient stock available. Current stock: ' . $inventory['current_stock']);
            }

            // Use sale price if unit_price not provided
            if ($unit_price == 0) {
                $unit_price = $inventory['sale_price'] ?: $inventory['unit_cost'];
            }

            $total_price = $quantity * $unit_price;

            // Get the work_order_repair_item_id for this assignment
            $stmt = $conn->prepare("
                SELECT work_order_repair_item_id 
                FROM mechanic_assignments 
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);
            $work_order_repair_item = $stmt->fetch(PDO::FETCH_ASSOC);
            $work_order_repair_item_id = $work_order_repair_item ? $work_order_repair_item['work_order_repair_item_id'] : null;

            // All parts requests require approval
            $status = 'Pending Approval';
            
            // Add parts request record
            $stmt = $conn->prepare("
                INSERT INTO work_order_parts_used 
                (work_order_id, work_order_repair_item_id, inventory_id, quantity, unit_price, total_price, status, notes, requested_by, approved_by, approved_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $notes = "Additional part requested by mechanic ID: $user_id on " . date('Y-m-d H:i:s');
            $approved_by = null;
            $approved_at = null;
            
            $stmt->execute([
                $assignment['work_order_id'], 
                $work_order_repair_item_id, 
                $inventory_id, 
                $quantity, 
                $unit_price, 
                $total_price,
                $status,
                $notes,
                $user_id,
                $approved_by,
                $approved_at
            ]);
            
            // Inventory will be updated when the part request is approved by a manager


            // Log this as a special activity requiring manager attention
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'inventory_parts_request', ?, ?, ?)
            ");
            $description = "Requested inventory part for repair: " . $assignment['repair_name'] . 
                          " - Part: " . $inventory['part_name_number'] . ", Qty: $quantity (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $message = 'Part request submitted for manager approval';
            $response = ['success' => true, 'message' => $message];
            break;

        case 'request_additional_parts':
            $part_description = $_POST['part_description'] ?? '';
            $quantity_needed = intval($_POST['quantity_needed'] ?? 0);
            $justification = $_POST['justification'] ?? '';
            
            if (empty($part_description) || !$quantity_needed) {
                throw new Exception('Part description and quantity are required');
            }


            // Add note to assignment about the additional parts request
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET notes = CONCAT(
                    COALESCE(notes, ''), 
                    'ADDITIONAL PARTS REQUEST - NOT IN INVENTORY (', NOW(), '):\n',
                    'Part Description: ', ?, '\n',
                    'Quantity Needed: ', ?, '\n',
                    'Justification: ', ?, '\n',
                    'Status: REQUEST SUBMITTED - NOT IN INVENTORY\n\n'
                ),
                updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$part_description, $quantity_needed, $justification, $assignment_id]);

            // Log this as a special activity requiring manager attention
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'parts_request', ?, ?, ?)
            ");
            $description = "Requested additional parts for repair: " . $assignment['repair_name'] . 
                          " - Part: $part_description, Qty: $quantity_needed (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Additional parts request submitted for manager approval'];
            break;

        case 'add_special_notes':
            $special_notes = $_POST['special_notes'] ?? '';
            
            if (empty($special_notes)) {
                throw new Exception('Special notes cannot be empty');
            }

            // Add special notes to assignment
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET notes = CONCAT(
                    COALESCE(notes, ''), 
                    '[SPECIAL ATTENTION] (', NOW(), '):\n',
                    ?, '\n\n'
                ),
                updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$special_notes, $assignment_id]);

            $response = ['success' => true, 'message' => 'Special notes added successfully'];
            break;

        case 'add_additional_repair':
            $repair_description = $_POST['repair_description'] ?? '';
            
            if (empty($repair_description)) {
                throw new Exception('Repair description cannot be empty');
            }

            // Add additional repair item needed to assignment
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET notes = CONCAT(
                    COALESCE(notes, ''), 
                    '[ADDITIONAL REPAIR ITEM NEEDED] (', NOW(), '):\n',
                    ?, '\n\n'
                ),
                updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$repair_description, $assignment_id]);

            // Log the activity
            $stmt = $conn->prepare("
                INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
                VALUES (?, 'additional_repair_note', ?, ?, ?)
            ");
            $description = "Added note about additional repair needed for: " . $assignment['repair_name'] . 
                          " (Assignment ID: $assignment_id)";
            $stmt->execute([$user_id, $description, $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);

            $response = ['success' => true, 'message' => 'Additional repair note added successfully'];
            break;

        case 'reject_part':
            $inventory_id = intval($_POST['inventory_id'] ?? 0);
            
            if (!$inventory_id) {
                throw new Exception('Inventory ID is required');
            }

            // Get inventory details
            $stmt = $conn->prepare("
                SELECT part_name_number 
                FROM inventory 
                WHERE inventory_id = ?
            ");
            $stmt->execute([$inventory_id]);
            $inventory = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$inventory) {
                throw new Exception('Part not found in inventory');
            }

            // Get the work_order_repair_item_id for this assignment
            $stmt = $conn->prepare("
                SELECT work_order_repair_item_id 
                FROM mechanic_assignments 
                WHERE assignment_id = ?
            ");
            $stmt->execute([$assignment_id]);
            $work_order_repair_item = $stmt->fetch(PDO::FETCH_ASSOC);
            $work_order_repair_item_id = $work_order_repair_item ? $work_order_repair_item['work_order_repair_item_id'] : null;

            if (!$work_order_repair_item_id) {
                throw new Exception('Could not find repair item for this assignment');
            }

            // Check if there's already a record for this part in work_order_parts_used
            $stmt = $conn->prepare("
                SELECT work_order_parts_used_id 
                FROM work_order_parts_used 
                WHERE work_order_id = ? AND inventory_id = ? AND work_order_repair_item_id = ?
            ");
            $stmt->execute([$assignment['work_order_id'], $inventory_id, $work_order_repair_item_id]);
            $existing_part = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing_part) {
                // Update existing record to 'Not Required'
                $stmt = $conn->prepare("
                    UPDATE work_order_parts_used 
                    SET status = 'Not Required', 
                        notes = CONCAT(COALESCE(notes, ''), '\nMarked as Not Required by mechanic ID: ', ?, ' on ', NOW())
                    WHERE work_order_parts_used_id = ?
                ");
                $stmt->execute([$user_id, $existing_part['work_order_parts_used_id']]);
            } else {
                // Insert new record with 'Not Required' status and zero quantity
                $stmt = $conn->prepare("
                    INSERT INTO work_order_parts_used 
                    (work_order_id, work_order_repair_item_id, inventory_id, quantity, unit_price, total_price, status, notes)
                    VALUES (?, ?, ?, 0, 0, 0, 'Not Required', ?)
                ");
                $notes = "Marked as Not Required by mechanic ID: $user_id on " . date('Y-m-d H:i:s');
                $stmt->execute([$assignment['work_order_id'], $work_order_repair_item_id, $inventory_id, $notes]);
            }

            // Add note to assignment about part rejection
            $stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET notes = CONCAT(
                    COALESCE(notes, ''), 
                    'PART MARKED NOT REQUIRED (', NOW(), '):\n',
                    'Part: ', ?, '\n',
                    'Reason: Part determined not required for this repair\n',
                    'Decision is permanent - if part is needed later, add as additional repair\n\n'
                ),
                updated_at = NOW()
                WHERE assignment_id = ?
            ");
            $stmt->execute([$inventory['part_name_number'], $assignment_id]);

            // Mark the part as not required in repair_item_parts
            $stmt = $conn->prepare("
                UPDATE repair_item_parts rip
                JOIN work_order_repair_items wori ON wori.repair_item_id = rip.repair_item_id
                JOIN mechanic_assignments ma ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
                SET rip.is_required = 0
                WHERE ma.assignment_id = ? AND rip.inventory_id = ?
            ");
            $stmt->execute([$assignment_id, $inventory_id]);

            $response = ['success' => true, 'message' => 'Part permanently marked as not required for this repair'];
            break;

        default:
            throw new Exception('Invalid action');
    }

    $conn->commit();
    echo json_encode($response);

} catch (Exception $e) {
    if (isset($conn)) {
        $conn->rollBack();
    }
    error_log("Error in mechanic_perform_repair.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?> 