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
    $customer_id = $_POST['customer_id'] ?? null;
    $vehicle_id = $_POST['vehicle_id'] ?? null;
    $customer_ro_number = $_POST['customer_ro_number'] ?? '';
    $current_kms = $_POST['current_kms'] ?? 0;
    $requested_by = $_POST['requested_by'] ?? '';
    $status = $_POST['status'] ?? 'Open';
    $estimated_completion = $_POST['estimated_completion'] ?? null;
    
    // Validate required fields
    if (!$customer_id || !$vehicle_id || !$current_kms || !$requested_by) {
        throw new Exception('Missing required fields');
    }

    // Generate work order number
    $stmt = $conn->prepare("
        SELECT MAX(CAST(SUBSTRING(work_order_number, 4) AS UNSIGNED)) as max_number 
        FROM work_orders 
        WHERE work_order_number LIKE 'WO-%'
    ");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $next_number = ($result['max_number'] ?? 0) + 1;
    $work_order_number = 'WO-' . str_pad($next_number, 6, '0', STR_PAD_LEFT);

    // Start transaction
    $conn->beginTransaction();

    // Insert work order
    $stmt = $conn->prepare("
        INSERT INTO work_orders (
            work_order_number, customer_id, vehicle_id, 
            customer_ro_number, requested_by, current_kms,
            status, estimated_completion
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $work_order_number,
        $customer_id,
        $vehicle_id,
        $customer_ro_number,
        $requested_by,
        $current_kms,
        $status,
        $estimated_completion
    ]);
    
    $work_order_id = $conn->lastInsertId();

    // Handle defects and their repair items
    $defect_repair_combinations = []; // Track defect-repair combinations
    $defect_key_mapping = []; // Map old keys to new defect IDs
    
    if (isset($_POST['defects']) && is_array($_POST['defects'])) {
        foreach ($_POST['defects'] as $key => $defect) {
            $defectId = null;
            
            if (strpos($key, 'new_') === 0) {
                // Insert new defect
                $stmt = $conn->prepare("
                    INSERT INTO defects (
                        work_order_id, vehicle_id, name, description,
                        status, created_at, updated_at
                    ) VALUES (
                        ?, ?, ?, ?, 'Open', NOW(), NOW()
                    )
                ");
                $stmt->execute([
                    $work_order_id, 
                    $vehicle_id,
                    $defect['name'],
                    $defect['description']
                ]);
                $defectId = $conn->lastInsertId();
                $defect_key_mapping[$key] = $defectId; // Store mapping
            } else {
                // Update existing defect
                $defectId = $defect['defect_id'];
                $defect_key_mapping[$key] = $defectId; // Store mapping
                $stmt = $conn->prepare("
                    UPDATE defects 
                    SET work_order_id = ?,
                        status = 'Pending',
                        updated_at = NOW()
                    WHERE defect_id = ?
                ");
                $stmt->execute([$work_order_id, $defectId]);
            }

            // Handle repair items for this defect
            if ($defectId && isset($_POST['defect_repair_items'][$key]) && is_array($_POST['defect_repair_items'][$key])) {
                foreach ($_POST['defect_repair_items'][$key] as $repairItemId) {
                    // Create the link in defect_repair_items
                    $stmt = $conn->prepare("
                        INSERT INTO defect_repair_items (
                            defect_id, repair_item_id, created_at
                        ) VALUES (?, ?, NOW())
                    ");
                    $stmt->execute([$defectId, $repairItemId]);
                    
                    // Create work_order_repair_items for each defect-repair combination
                    $stmt = $conn->prepare("
                        INSERT INTO work_order_repair_items (
                            work_order_id, repair_item_id, defect_id,
                            created_at, updated_at
                        ) VALUES (
                            ?, ?, ?, NOW(), NOW()
                        )
                    ");
                    $stmt->execute([$work_order_id, $repairItemId, $defectId]);
                    $work_order_repair_item_id = $conn->lastInsertId();
                    
                    // Store the combination for assignment processing
                    $defect_repair_combinations[] = [
                        'defect_id' => $defectId,
                        'repair_item_id' => $repairItemId,
                        'work_order_repair_item_id' => $work_order_repair_item_id
                    ];
                }
            }
        }
    }

    // Create mechanic assignments for each defect-repair combination
    foreach ($defect_repair_combinations as $combination) {
        $defectId = $combination['defect_id'];
        $repairItemId = $combination['repair_item_id'];
        $workOrderRepairItemId = $combination['work_order_repair_item_id'];
        
        // Check if there are assignments for this specific defect-repair combination
        // First try with actual defect ID, then try with original key mapping
        $assignmentKey = $defectId . '_' . $repairItemId;
        $assignmentData = null;
        
        if (isset($_POST['assignments'][$assignmentKey]['mechanics'])) {
            $assignmentData = $_POST['assignments'][$assignmentKey]['mechanics'];
        } else {
            // Try to find the original key for this defect ID
            foreach ($defect_key_mapping as $originalKey => $mappedDefectId) {
                if ($mappedDefectId == $defectId) {
                    $originalAssignmentKey = $originalKey . '_' . $repairItemId;
                    if (isset($_POST['assignments'][$originalAssignmentKey]['mechanics'])) {
                        $assignmentData = $_POST['assignments'][$originalAssignmentKey]['mechanics'];
                        break;
                    }
                }
            }
        }
        
        if ($assignmentData && is_array($assignmentData)) {
            foreach ($assignmentData as $mechanicAssignment) {
                // Allow mechanic and/or bay assignment without requiring start/end times
                if (!empty($mechanicAssignment['mechanic_id']) || !empty($mechanicAssignment['bay_id'])) {
                    // Validate bay availability if bay and times are specified
                    if (!empty($mechanicAssignment['bay_id']) && 
                        !empty($mechanicAssignment['start_datetime']) && 
                        !empty($mechanicAssignment['end_datetime'])) {
                        
                        $statusOrchestrator = new StatusOrchestrator($conn);
                        $validation = $statusOrchestrator->validateBayAvailability(
                            $mechanicAssignment['bay_id'],
                            $mechanicAssignment['start_datetime'],
                            $mechanicAssignment['end_datetime'],
                            $vehicle_id
                        );
                        
                        if (!$validation['valid']) {
                            throw new Exception("Bay assignment conflict: " . $validation['conflict_info']);
                        }
                    }
                    
                    // Determine status based on whether times are set
                    $status = (!empty($mechanicAssignment['start_datetime']) && !empty($mechanicAssignment['end_datetime'])) 
                        ? 'Scheduled' 
                        : NULL;
                    
                    $stmt = $conn->prepare("
                        INSERT INTO mechanic_assignments (
                            work_order_repair_item_id, defect_id, mechanic_id, 
                            bay_id, start_datetime, end_datetime,
                            status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $workOrderRepairItemId,
                        $defectId,
                        !empty($mechanicAssignment['mechanic_id']) ? $mechanicAssignment['mechanic_id'] : NULL,
                        !empty($mechanicAssignment['bay_id']) ? $mechanicAssignment['bay_id'] : NULL,
                        !empty($mechanicAssignment['start_datetime']) ? $mechanicAssignment['start_datetime'] : NULL,
                        !empty($mechanicAssignment['end_datetime']) ? $mechanicAssignment['end_datetime'] : NULL,
                        $status
                    ]);
                }
            }
        }
    }

    // Commit transaction
    $conn->commit();

    // Update work order status based on assignments using StatusOrchestrator
    $statusOrchestrator = new StatusOrchestrator($conn);
    $statusOrchestrator->updateStatusesForWorkOrder($work_order_id);

    // Return success response
    echo json_encode([
        'success' => true,
        'work_order_id' => $work_order_id,
        'work_order_number' => $work_order_number,
        'message' => 'Work order created successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($conn)) {
        $conn->rollBack();
    }
    
    error_log("Error creating work order: " . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 