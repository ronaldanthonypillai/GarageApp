<?php
session_start();
require_once '../config/database.php';
require_once '../includes/StatusOrchestrator.php';

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Get POST data
    $work_order_id = $_POST['work_order_id'] ?? null;
    $customer_id = $_POST['customer_id'] ?? null;
    $vehicle_id = $_POST['vehicle_id'] ?? null;
    $customer_ro_number = $_POST['customer_ro_number'] ?? '';
    $current_kms = $_POST['current_kms'] ?? 0;
    $requested_by = $_POST['requested_by'] ?? '';
    $status = $_POST['status'] ?? 'Open';
    $priority = $_POST['priority'] ?? 'Medium';
    $estimated_completion = $_POST['estimated_completion'] ?? null;
    
    // Debug: Log received data
    error_log("Received POST data - work_order_id: " . ($work_order_id ?? 'NULL') . ", vehicle_id: " . ($vehicle_id ?? 'NULL'));
    error_log("All POST keys: " . json_encode(array_keys($_POST)));

    // Validate required fields
    if (!$work_order_id || !is_numeric($work_order_id)) {
        throw new Exception('Invalid Work Order ID');
    }
    if (!$customer_id || !$vehicle_id || !$current_kms || !$requested_by) {
        throw new Exception('Missing required fields for work order');
    }
    $work_order_id = intval($work_order_id);

    // Check current work order status to prevent priority changes for completed/cancelled/approved work orders
    $stmt_check_status = $conn->prepare("SELECT status FROM work_orders WHERE work_order_id = ?");
    $stmt_check_status->execute([$work_order_id]);
    $current_status = $stmt_check_status->fetchColumn();
    
    if (in_array($current_status, ['Completed', 'Cancelled', 'Approved'])) {
        // For completed/cancelled/approved work orders, don't allow priority changes
        // Keep the original priority from the database
        $stmt_get_original_priority = $conn->prepare("SELECT priority FROM work_orders WHERE work_order_id = ?");
        $stmt_get_original_priority->execute([$work_order_id]);
        $priority = $stmt_get_original_priority->fetchColumn();
    }

    // Start transaction
    $conn->beginTransaction();

    // Update work order details
    $stmt = $conn->prepare("
        UPDATE work_orders 
        SET customer_id = ?, vehicle_id = ?, customer_ro_number = ?, 
            requested_by = ?, current_kms = ?, status = ?, priority = ?, 
            estimated_completion = ?, updated_at = NOW()
        WHERE work_order_id = ?
    ");
    $stmt->execute([
        $customer_id, $vehicle_id, $customer_ro_number,
        $requested_by, $current_kms, $status, $priority,
        $estimated_completion, $work_order_id
    ]);

    // --- Manage Defects ---
    $posted_defects_keys = [];
    if (isset($_POST['defects']) && is_array($_POST['defects'])) {
        // Debug: Log the defects data received
        error_log("Defects data received: " . json_encode($_POST['defects']));
        error_log("Work Order ID for defect processing: " . $work_order_id);
        error_log("Vehicle ID for defect processing: " . $vehicle_id);
        
        foreach ($_POST['defects'] as $key => $defect_data) {
            $posted_defects_keys[] = $key; // Store the key (defect_id or new_timestamp)
            $defect_id_from_post = $defect_data['defect_id'] ?? null; // Real ID if existing
            
            // Debug: Log each defect being processed
            error_log("Processing defect key: {$key}, data: " . json_encode($defect_data));
            error_log("Defect ID from post: " . ($defect_id_from_post ?? 'NULL'));
            error_log("Is new defect (starts with 'new_'): " . (strpos($key, 'new_') === 0 ? 'YES' : 'NO'));

            if (strpos($key, 'new_') === 0) { // It's a new defect
                if (!empty($defect_data['name'])) {
                    // Check if this defect is from catalog
                    $is_from_catalog = isset($defect_data['from_catalog']) && $defect_data['from_catalog'] == '1';
                    $defect_type_id = isset($defect_data['defect_type_id']) ? $defect_data['defect_type_id'] : null;
                    
                    error_log("Processing new defect: Name={$defect_data['name']}, WorkOrderID={$work_order_id}, VehicleID={$vehicle_id}, FromCatalog=" . ($is_from_catalog ? 'Yes' : 'No'));
                    
                    $stmt = $conn->prepare("
                        INSERT INTO defects (work_order_id, vehicle_id, name, description, status, created_at, updated_at)
                        VALUES (?, ?, ?, ?, 'Pending', NOW(), NOW())
                    ");
                    $stmt->execute([$work_order_id, $vehicle_id, $defect_data['name'], $defect_data['description']]);
                    $current_defect_id = $conn->lastInsertId();
                    
                    // Log the defect creation for debugging
                    error_log("Created new defect: ID={$current_defect_id}, Name={$defect_data['name']}, WorkOrderID={$work_order_id}, FromCatalog=" . ($is_from_catalog ? 'Yes' : 'No'));
                    
                    // Verify the defect was created with correct work order ID
                    $stmt_verify = $conn->prepare("SELECT work_order_id, vehicle_id FROM defects WHERE defect_id = ?");
                    $stmt_verify->execute([$current_defect_id]);
                    $verification = $stmt_verify->fetch(PDO::FETCH_ASSOC);
                    error_log("Verification - Defect ID {$current_defect_id}: WorkOrderID={$verification['work_order_id']}, VehicleID={$verification['vehicle_id']}");
                    
                    // Associate repair items for this new defect
                    if (isset($_POST['defect_repair_items'][$key]) && is_array($_POST['defect_repair_items'][$key])){
                        foreach($_POST['defect_repair_items'][$key] as $repairItemId){
                            $stmt_dri = $conn->prepare("INSERT INTO defect_repair_items (defect_id, repair_item_id) VALUES (?,?)");
                            $stmt_dri->execute([$current_defect_id, $repairItemId]);
                        }
                    }
                } else {
                    error_log("Skipping new defect with empty name: " . json_encode($defect_data));
                }
            } elseif ($defect_id_from_post) { // It's an existing defect, potentially being updated or re-linked
                $current_defect_id = $defect_id_from_post;
                // Update defect if necessary (name/description might be readonly, but status can change)
                // For simplicity, we'll assume name/description of existing defects aren't editable here, just their linkage and repair items
                // If it was an unassigned defect now being assigned:
                $stmt_check_defect = $conn->prepare("SELECT work_order_id FROM defects WHERE defect_id = ?");
                $stmt_check_defect->execute([$current_defect_id]);
                $existing_defect_wo = $stmt_check_defect->fetchColumn();
                if ($existing_defect_wo === null || $existing_defect_wo != $work_order_id) {
                     $stmt_update_defect = $conn->prepare("UPDATE defects SET work_order_id = ?, status = 'Pending', updated_at = NOW() WHERE defect_id = ?");
                     $stmt_update_defect->execute([$work_order_id, $current_defect_id]);
                }

                // Manage repair items for this existing defect
                // First, remove old defect_repair_items for this defect
                $stmt_delete_dri = $conn->prepare("DELETE FROM defect_repair_items WHERE defect_id = ?");
                $stmt_delete_dri->execute([$current_defect_id]);
                // Then, add current ones
                if (isset($_POST['defect_repair_items'][$key]) && is_array($_POST['defect_repair_items'][$key])){
                    foreach($_POST['defect_repair_items'][$key] as $repairItemId){
                        $stmt_dri = $conn->prepare("INSERT INTO defect_repair_items (defect_id, repair_item_id) VALUES (?,?)");
                        $stmt_dri->execute([$current_defect_id, $repairItemId]);
                    }
                }
            }
        }
    }
    // Remove defects that were on the WO but are no longer in the form submission (unassign them)
    $stmt_get_old_defects = $conn->prepare("SELECT defect_id FROM defects WHERE work_order_id = ?");
    $stmt_get_old_defects->execute([$work_order_id]);
    $old_defect_ids = $stmt_get_old_defects->fetchAll(PDO::FETCH_COLUMN);

    $submitted_defect_ids = [];
    foreach($posted_defects_keys as $d_key){
        if(is_numeric($d_key) && !str_starts_with($d_key, 'new_')){
            $submitted_defect_ids[] = intval($d_key);
        }
    }

    foreach ($old_defect_ids as $old_defect_id) {
        if (!in_array($old_defect_id, $submitted_defect_ids)) {
            // Instead of deleting, unassign from work order and set to Open if no other WO uses it
            $stmt_unassign = $conn->prepare("UPDATE defects SET work_order_id = NULL, status = 'Open', updated_at = NOW() WHERE defect_id = ?");
            $stmt_unassign->execute([$old_defect_id]);
            // Also remove its defect_repair_items links
            $stmt_delete_dri = $conn->prepare("DELETE FROM defect_repair_items WHERE defect_id = ?");
            $stmt_delete_dri->execute([$old_defect_id]);
        }
    }

    // --- Manage Work Order Repair Items (based on defect-repair combinations) ---
    $defect_repair_combinations = []; // Track defect-repair combinations
    
    if (isset($_POST['defect_repair_items']) && is_array($_POST['defect_repair_items'])) {
        foreach ($_POST['defect_repair_items'] as $defect_key => $repair_item_ids_for_defect) {
            if (is_array($repair_item_ids_for_defect)) {
                // Get defect_id for this defect_key
                $defectId = null;
                if (strpos($defect_key, 'new_') === 0) {
                    // This is a new defect, find its ID from the defects we just created
                    $stmt = $conn->prepare("SELECT defect_id FROM defects WHERE work_order_id = ? ORDER BY created_at DESC LIMIT 1");
                    $stmt->execute([$work_order_id]);
                    $defectId = $stmt->fetchColumn();
                } else {
                    $defectId = $defect_key;
                }
                
                foreach ($repair_item_ids_for_defect as $repair_item_id) {
                    // Check if this defect-repair combination already exists
                    $stmt_check = $conn->prepare("
                        SELECT work_order_repair_item_id FROM work_order_repair_items 
                        WHERE work_order_id = ? AND defect_id = ? AND repair_item_id = ?
                    ");
                    $stmt_check->execute([$work_order_id, $defectId, $repair_item_id]);
                    $existing_wori_id = $stmt_check->fetchColumn();
                    
                    if (!$existing_wori_id) {
                        // Create new work_order_repair_items record for this defect-repair combination
                        $stmt_add_wori = $conn->prepare("
                            INSERT INTO work_order_repair_items (work_order_id, repair_item_id, defect_id) 
                            VALUES (?, ?, ?)
                        ");
                        $stmt_add_wori->execute([$work_order_id, $repair_item_id, $defectId]);
                        $work_order_repair_item_id = $conn->lastInsertId();
                    } else {
                        $work_order_repair_item_id = $existing_wori_id;
                    }
                    
                    // Store the combination for assignment processing
                    $defect_repair_combinations[] = [
                        'defect_id' => $defectId,
                        'repair_item_id' => $repair_item_id,
                        'work_order_repair_item_id' => $work_order_repair_item_id
                    ];
                }
            }
        }
    }

    // --- Manage Work Order Repair Items (INCREMENTAL APPROACH) ---
    // Get existing work_order_repair_items
    $stmt_get_existing_wori = $conn->prepare("
        SELECT work_order_repair_item_id, defect_id, repair_item_id 
        FROM work_order_repair_items 
        WHERE work_order_id = ?
    ");
    $stmt_get_existing_wori->execute([$work_order_id]);
    $existing_wori = $stmt_get_existing_wori->fetchAll(PDO::FETCH_ASSOC);

    $wori_ids_to_keep = [];

    // Process new combinations
        foreach ($defect_repair_combinations as $combination) {
        $defectId = $combination['defect_id'];
        $repairItemId = $combination['repair_item_id'];
        
        // Check if this combination already exists
        $existing_wori_id = null;
        foreach ($existing_wori as $existing) {
            if ($existing['defect_id'] == $defectId && $existing['repair_item_id'] == $repairItemId) {
                $existing_wori_id = $existing['work_order_repair_item_id'];
                break;
            }
        }
        
        if ($existing_wori_id) {
            // Keep existing record
            $wori_ids_to_keep[] = $existing_wori_id;
        } else {
            // Create new record
            $stmt_add_wori = $conn->prepare("
                INSERT INTO work_order_repair_items (work_order_id, repair_item_id, defect_id) 
                VALUES (?, ?, ?)
            ");
            $stmt_add_wori->execute([$work_order_id, $repairItemId, $defectId]);
            $new_wori_id = $conn->lastInsertId();
            $wori_ids_to_keep[] = $new_wori_id;
            
            // REAL-TIME: Trigger status update for new repair item
            $statusOrchestrator = new StatusOrchestrator($conn);
            $statusOrchestrator->updateWorkOrderStatus($work_order_id);
        }
    }

    // Delete work_order_repair_items that are no longer needed
    foreach ($existing_wori as $existing) {
        if (!in_array($existing['work_order_repair_item_id'], $wori_ids_to_keep)) {
            // Delete assignments first (foreign key constraint)
            $stmt_delete_ma_orphaned = $conn->prepare("DELETE FROM mechanic_assignments WHERE work_order_repair_item_id = ?");
            $stmt_delete_ma_orphaned->execute([$existing['work_order_repair_item_id']]);
            
            // Then delete the work_order_repair_item
            $stmt_delete_wori = $conn->prepare("DELETE FROM work_order_repair_items WHERE work_order_repair_item_id = ?");
            $stmt_delete_wori->execute([$existing['work_order_repair_item_id']]);
            
            // REAL-TIME: Trigger status update after repair item deletion
            $statusOrchestrator = new StatusOrchestrator($conn);
            $statusOrchestrator->updateWorkOrderStatus($work_order_id);
        }
    }
    
    // --- Manage Mechanic Assignments (INCREMENTAL APPROACH) ---
    // Get existing assignments for comparison
    $stmt_get_existing_assignments = $conn->prepare("
        SELECT ma.assignment_id, ma.work_order_repair_item_id, ma.defect_id, 
               ma.mechanic_id, ma.bay_id, ma.start_datetime, ma.end_datetime, ma.status
        FROM mechanic_assignments ma
        JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        WHERE wori.work_order_id = ?
    ");
    $stmt_get_existing_assignments->execute([$work_order_id]);
    $existing_assignments = $stmt_get_existing_assignments->fetchAll(PDO::FETCH_ASSOC);

    // Track which assignments are being submitted
    $assignment_ids_to_keep = [];

    // Process new assignments
    foreach ($defect_repair_combinations as $combination) {
        $defectId = $combination['defect_id'];
        $repairItemId = $combination['repair_item_id'];
        $workOrderRepairItemId = $combination['work_order_repair_item_id'];
        
        $assignmentKey = $defectId . '_' . $repairItemId;
        if (isset($_POST['assignments'][$assignmentKey]['mechanics']) && 
            is_array($_POST['assignments'][$assignmentKey]['mechanics'])) {
            
            foreach ($_POST['assignments'][$assignmentKey]['mechanics'] as $mechanic_assignment) {
                if (!empty($mechanic_assignment['mechanic_id']) || !empty($mechanic_assignment['bay_id'])) {
                    
                    // Validate bay availability if bay and times are specified
                    if (!empty($mechanic_assignment['bay_id']) && 
                        !empty($mechanic_assignment['start_datetime']) && 
                        !empty($mechanic_assignment['end_datetime'])) {
                        
                        $statusOrchestrator = new StatusOrchestrator($conn);
                        $validation = $statusOrchestrator->validateBayAvailability(
                            $mechanic_assignment['bay_id'],
                            $mechanic_assignment['start_datetime'],
                            $mechanic_assignment['end_datetime'],
                            $vehicle_id
                        );
                        
                        if (!$validation['valid']) {
                            throw new Exception("Bay assignment conflict: " . $validation['conflict_info']);
                        }
                    }
                    
                    // Check if this assignment already exists
                    $existing_assignment = null;
                    foreach ($existing_assignments as $existing) {
                        if ($existing['work_order_repair_item_id'] == $workOrderRepairItemId &&
                            $existing['defect_id'] == $defectId &&
                            $existing['mechanic_id'] == $mechanic_assignment['mechanic_id'] &&
                            $existing['bay_id'] == $mechanic_assignment['bay_id']) {
                            $existing_assignment = $existing;
                            break;
                        }
                    }
                    
                    if ($existing_assignment) {
                        // UPDATE existing assignment
                        $assignment_ids_to_keep[] = $existing_assignment['assignment_id'];
                        
                        // Check if any values actually changed
                        $needs_update = false;
                        $update_fields = [];
                        $update_values = [];
                        
                        if ($existing_assignment['start_datetime'] != $mechanic_assignment['start_datetime']) {
                            $needs_update = true;
                            $update_fields[] = 'start_datetime = ?';
                            $update_values[] = $mechanic_assignment['start_datetime'];
                        }
                        if ($existing_assignment['end_datetime'] != $mechanic_assignment['end_datetime']) {
                            $needs_update = true;
                            $update_fields[] = 'end_datetime = ?';
                            $update_values[] = $mechanic_assignment['end_datetime'];
                        }
                        
                        // Only update status if it's not already "In Progress" or "Completed"
                        // Preserve existing status for active assignments
                        if (!in_array($existing_assignment['status'], ['In Progress', 'Completed'])) {
                            $new_status = (!empty($mechanic_assignment['start_datetime']) && !empty($mechanic_assignment['end_datetime'])) 
                                ? 'Scheduled' : NULL;
                            if ($existing_assignment['status'] != $new_status) {
                                $needs_update = true;
                                $update_fields[] = 'status = ?';
                                $update_values[] = $new_status;
                            }
                        }
                        
                        if ($needs_update) {
                            $update_values[] = $existing_assignment['assignment_id'];
                            $stmt_update_ma = $conn->prepare("
                                UPDATE mechanic_assignments 
                                SET " . implode(', ', $update_fields) . ", updated_at = NOW()
                                WHERE assignment_id = ?
                            ");
                            $stmt_update_ma->execute($update_values);
                            
                            // REAL-TIME: Update assignment status after changes
                            $statusOrchestrator = new StatusOrchestrator($conn);
                            $statusOrchestrator->updateWorkOrderStatus($work_order_id);
                        }
                    } else {
                        // INSERT new assignment
                    $status = (!empty($mechanic_assignment['start_datetime']) && !empty($mechanic_assignment['end_datetime'])) 
                            ? 'Scheduled' : NULL;
                    
                    $stmt_add_ma = $conn->prepare("
                        INSERT INTO mechanic_assignments 
                            (work_order_repair_item_id, defect_id, mechanic_id, bay_id, start_datetime, end_datetime, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                        $stmt_add_ma->execute([
                            $workOrderRepairItemId,
                            $defectId,
                            !empty($mechanic_assignment['mechanic_id']) ? $mechanic_assignment['mechanic_id'] : NULL,
                            !empty($mechanic_assignment['bay_id']) ? $mechanic_assignment['bay_id'] : NULL,
                            !empty($mechanic_assignment['start_datetime']) ? $mechanic_assignment['start_datetime'] : NULL,
                            !empty($mechanic_assignment['end_datetime']) ? $mechanic_assignment['end_datetime'] : NULL,
                            $status
                        ]);
                        $new_assignment_id = $conn->lastInsertId();
                        $assignment_ids_to_keep[] = $new_assignment_id;
                        
                        // REAL-TIME: Update assignment status based on times
                        $statusOrchestrator = new StatusOrchestrator($conn);
                        $statusOrchestrator->updateWorkOrderStatus($work_order_id);
                    }
                }
            }
        }
    }

    // DELETE assignments that are no longer in the form
    foreach ($existing_assignments as $existing) {
        if (!in_array($existing['assignment_id'], $assignment_ids_to_keep)) {
            $stmt_delete_ma = $conn->prepare("DELETE FROM mechanic_assignments WHERE assignment_id = ?");
            $stmt_delete_ma->execute([$existing['assignment_id']]);
            
            // REAL-TIME: Trigger status update after assignment deletion
            $statusOrchestrator = new StatusOrchestrator($conn);
            $statusOrchestrator->updateWorkOrderStatus($work_order_id);
        }
    }

    // Commit transaction
    $conn->commit();

    // REAL-TIME STATUS ORCHESTRATION
    // Always run StatusOrchestrator after any changes to ensure real-time status updates
    // This handles: repair item changes, assignment changes, defect changes, etc.
    $statusOrchestrator = new StatusOrchestrator($conn);
    $statusOrchestrator->updateWorkOrderStatus($work_order_id);
    
    // Only run additional status orchestration if status was actually changed in the form
    if (isset($_POST['status']) && $_POST['status'] !== $current_status) {
        $statusOrchestrator->updateStatusesForWorkOrder($work_order_id);
    }

    // Fetch updated work order number (in case it's part of the update logic, though not in this example)
    $stmt_get_wo_num = $conn->prepare("SELECT work_order_number FROM work_orders WHERE work_order_id = ?");
    $stmt_get_wo_num->execute([$work_order_id]);
    $updated_work_order_number = $stmt_get_wo_num->fetchColumn();

    echo json_encode([
        'success' => true,
        'work_order_id' => $work_order_id,
        'work_order_number' => $updated_work_order_number,
        'message' => 'Work order updated successfully'
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error updating work order: " . $e->getMessage() . "\nStack Trace:\n" . $e->getTraceAsString());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
