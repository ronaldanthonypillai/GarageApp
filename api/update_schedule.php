<?php
require_once '../includes/init.php';
session_start();
require_once '../config/database.php';
require_once '../includes/StatusOrchestrator.php';

header('Content-Type: application/json');

$statusOrchestrator = new StatusOrchestrator($conn);

try {
    // Validate input
    if (!isset($_POST['work_order_repair_item_id'])) {
        throw new Exception('Missing work order repair item ID');
    }

    $work_order_repair_item_id = intval($_POST['work_order_repair_item_id']);
    // Default to 'standard' if update_type not provided - simpler naming for FullCalendar v6
    $update_type = $_POST['update_type'] ?? 'standard';

    // Start transaction
    $conn->beginTransaction();

    // Get work_order_id for the given work_order_repair_item_id for later use
    $wori_stmt = $conn->prepare("SELECT work_order_id FROM work_order_repair_items WHERE work_order_repair_item_id = ?");
    $wori_stmt->execute([$work_order_repair_item_id]);
    $wori_details = $wori_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$wori_details) {
        throw new Exception('Invalid work order repair item ID or not found.');
    }
    $current_work_order_id = $wori_details['work_order_id'];

    switch ($update_type) {
        case 'status_only':
            if (!isset($_POST['status'])) {
                throw new Exception('Missing status');
            }
            $status = $_POST['status'];
            
            // Validate status
            $valid_statuses = ['Scheduled', 'In Progress', 'Completed'];
            if (!in_array($status, $valid_statuses)) {
                throw new Exception('Invalid status value');
            }

            // Update mechanic assignments status
            $update_ma_stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET status = ?,
                    updated_at = NOW()
                WHERE work_order_repair_item_id = ?
            ");
            $update_ma_stmt->execute([$status, $work_order_repair_item_id]);

            // If no assignment exists, create one
            if ($update_ma_stmt->rowCount() === 0) {
                $insert_ma_stmt = $conn->prepare("
                    INSERT INTO mechanic_assignments 
                    (work_order_repair_item_id, status, created_at, updated_at)
                    VALUES (?, ?, NOW(), NOW())
                ");
                $insert_ma_stmt->execute([$work_order_repair_item_id, $status]);
            }
            break;

        case 'dates_only':
            if (!isset($_POST['start_datetime']) || !isset($_POST['end_datetime'])) {
                throw new Exception('Missing datetime values');
            }

            $start_datetime_str = $_POST['start_datetime'];
            $end_datetime_str = $_POST['end_datetime'];

            $start = new DateTime($start_datetime_str);
            $end = new DateTime($end_datetime_str);
            
            if ($end <= $start) {
                throw new Exception('End date must be after start date');
            }

            $start_datetime_formatted = $start->format('Y-m-d H:i:s');
            $end_datetime_formatted = $end->format('Y-m-d H:i:s');

            // Update dates in mechanic_assignments
            $update_ma_stmt = $conn->prepare("
                UPDATE mechanic_assignments 
                SET start_datetime = ?,
                    end_datetime = ?,
                    updated_at = NOW()
                WHERE work_order_repair_item_id = ?
            ");
            $update_ma_stmt->execute([$start_datetime_formatted, $end_datetime_formatted, $work_order_repair_item_id]);

            // If no assignment exists, create one with default 'Scheduled' status
            if ($update_ma_stmt->rowCount() === 0) {
                $insert_ma_stmt = $conn->prepare("
                    INSERT INTO mechanic_assignments 
                    (work_order_repair_item_id, start_datetime, end_datetime, status, created_at, updated_at)
                    VALUES (?, ?, ?, 'Scheduled', NOW(), NOW())
                ");
                $insert_ma_stmt->execute([$work_order_repair_item_id, $start_datetime_formatted, $end_datetime_formatted]);
            }
            break;
            
        // Add a standard case for FullCalendar v6 which handles both drag/drop and manual edits
        case 'standard':
            if (!isset($_POST['start_datetime']) || !isset($_POST['end_datetime'])) {
                throw new Exception('Missing datetime values');
            }

            $start_datetime_str = $_POST['start_datetime'];
            $end_datetime_str = $_POST['end_datetime'];
            $mechanic_id = isset($_POST['mechanic_id']) ? intval($_POST['mechanic_id']) : null;
            $bay_id = isset($_POST['bay_id']) ? intval($_POST['bay_id']) : null;
            $status = isset($_POST['status']) ? $_POST['status'] : 'Scheduled';

            // Validate dates
            $start = new DateTime($start_datetime_str);
            $end = new DateTime($end_datetime_str);
            if ($end <= $start) {
                throw new Exception('End date must be after start date');
            }

            // Validate status
            $valid_statuses = ['Scheduled', 'In Progress', 'Completed'];
            if (!in_array($status, $valid_statuses)) {
                throw new Exception('Invalid status value');
            }

            // Format for database
            $start_datetime_formatted = $start->format('Y-m-d H:i:s');
            $end_datetime_formatted = $end->format('Y-m-d H:i:s');

            // Check for existing assignment
            $check_stmt = $conn->prepare("
                SELECT assignment_id, mechanic_id, bay_id, status 
                FROM mechanic_assignments
                WHERE work_order_repair_item_id = ?
                LIMIT 1
            ");
            $check_stmt->execute([$work_order_repair_item_id]);
            $existing = $check_stmt->fetch(PDO::FETCH_ASSOC);

            // Validate bay availability if bay is specified
            if (!empty($bay_id)) {
                // Get vehicle_id for this work order repair item
                $vehicle_stmt = $conn->prepare("
                    SELECT wo.vehicle_id 
                    FROM work_orders wo
                    JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
                    WHERE wori.work_order_repair_item_id = ?
                ");
                $vehicle_stmt->execute([$work_order_repair_item_id]);
                $vehicle_id = $vehicle_stmt->fetchColumn();
                
                if ($vehicle_id) {
                    $validation = $statusOrchestrator->validateBayAvailability(
                        $bay_id,
                        $start_datetime_formatted,
                        $end_datetime_formatted,
                        $vehicle_id,
                        $existing['assignment_id'] ?? null
                    );
                    
                    if (!$validation['valid']) {
                        throw new Exception("Bay assignment conflict: " . $validation['conflict_info']);
                    }
                }
            }

            if ($existing) {
                // Update existing assignment
                $update_stmt = $conn->prepare("
                    UPDATE mechanic_assignments
                    SET start_datetime = ?,
                        end_datetime = ?,
                        mechanic_id = ?,
                        bay_id = ?,
                        status = ?,
                        updated_at = NOW()
                    WHERE work_order_repair_item_id = ?
                ");
                $update_stmt->execute([
                    $start_datetime_formatted,
                    $end_datetime_formatted,
                    $mechanic_id ?: null,
                    $bay_id ?: null,
                    $status,
                    $work_order_repair_item_id
                ]);
            } else {
                // Create new assignment
                $insert_stmt = $conn->prepare("
                    INSERT INTO mechanic_assignments
                    (work_order_repair_item_id, mechanic_id, bay_id, start_datetime, end_datetime, status, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $insert_stmt->execute([
                    $work_order_repair_item_id,
                    $mechanic_id ?: null,
                    $bay_id ?: null,
                    $start_datetime_formatted,
                    $end_datetime_formatted,
                    $status
                ]);
            }
            break;

        case 'full':
            // Validate full update input
            if (!isset($_POST['start_datetime']) || 
                !isset($_POST['end_datetime']) ||
                !isset($_POST['status'])) {
                throw new Exception('Missing required fields');
            }

            // Handle both single mechanic_id and mechanics array for backward compatibility
            if (isset($_POST['mechanic_id']) && !empty($_POST['mechanic_id'])) {
                $mechanics = [intval($_POST['mechanic_id'])];
            } else if (isset($_POST['mechanics'])) {
                $mechanics_posted = (array)$_POST['mechanics']; // Ensure it's an array
                $mechanics = array_filter(array_map('intval', $mechanics_posted)); // Filter out empty/zero values
            } else {
                $mechanics = [];
            }
            
            $bay_id = isset($_POST['bay_id']) ? intval($_POST['bay_id']) : null;
            $start_datetime = $_POST['start_datetime'];
            $end_datetime = $_POST['end_datetime'];
            $status = $_POST['status'];

            $start = new DateTime($start_datetime);
            $end = new DateTime($end_datetime);

            if ($end <= $start) {
                throw new Exception('End date must be after start date');
            }

            // Validate status
            $valid_statuses = ['Scheduled', 'In Progress', 'Completed'];
            if (!in_array($status, $valid_statuses)) {
                throw new Exception('Invalid status value');
            }

            // Validate bay availability if bay is specified
            if (!empty($bay_id)) {
                // Get vehicle_id for this work order repair item
                $vehicle_stmt = $conn->prepare("
                    SELECT wo.vehicle_id 
                    FROM work_orders wo
                    JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
                    WHERE wori.work_order_repair_item_id = ?
                ");
                $vehicle_stmt->execute([$work_order_repair_item_id]);
                $vehicle_id = $vehicle_stmt->fetchColumn();
                
                if ($vehicle_id) {
                    $validation = $statusOrchestrator->validateBayAvailability(
                        $bay_id,
                        $start_datetime,
                        $end_datetime,
                        $vehicle_id
                    );
                    
                    if (!$validation['valid']) {
                        throw new Exception("Bay assignment conflict: " . $validation['conflict_info']);
                    }
                }
            }

            // Check mechanic availability
            if (!empty($mechanics)) {
                foreach ($mechanics as $mechanic_id) {
                    if (empty($mechanic_id)) continue; // Skip if a mechanic_id is empty after filtering
                    $mech_check_stmt = $conn->prepare("
                        SELECT COUNT(*) 
                        FROM mechanic_assignments ma
                        WHERE ma.mechanic_id = ? 
                        AND ma.work_order_repair_item_id != ?
                        AND (
                            (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                            (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                            (ma.start_datetime >= ? AND ma.end_datetime <= ?)
                        )
                    ");
                    $mech_check_stmt->execute([
                        $mechanic_id, 
                        $work_order_repair_item_id, 
                        $end_datetime, $start_datetime,
                        $end_datetime, $start_datetime,
                        $start_datetime, $end_datetime
                    ]);
                    if ($mech_check_stmt->fetchColumn() > 0) {
                        throw new Exception('One or more mechanics are already scheduled for this time period by another assignment.');
                    }
                }
            }

            // Delete existing assignments for this work_order_repair_item_id
            $delete_ma_stmt = $conn->prepare("
                DELETE FROM mechanic_assignments 
                WHERE work_order_repair_item_id = ?
            ");
            $delete_ma_stmt->execute([$work_order_repair_item_id]);

            // Insert new assignments for each mechanic
            $insert_ma_stmt = $conn->prepare("
                INSERT INTO mechanic_assignments (
                    work_order_repair_item_id,
                    mechanic_id,
                    bay_id,
                    start_datetime,
                    end_datetime,
                    status,
                    created_at,
                    updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, NOW(), NOW()
                )
            ");

            if (!empty($mechanics)) {
                foreach ($mechanics as $mechanic_id) {
                    if (empty($mechanic_id)) continue; // Should be filtered already, but as a safeguard
                    $insert_ma_stmt->execute([
                        $work_order_repair_item_id,
                        $mechanic_id,
                        $bay_id ?: null, // Ensure NULL if bay_id is 0 or empty
                        $start_datetime,
                        $end_datetime,
                        $status
                    ]);
                }
            } else {
                // If no mechanics were assigned, create a basic assignment without a mechanic_id
                $insert_ma_stmt->execute([
                    $work_order_repair_item_id,
                    null,
                    $bay_id ?: null,
                    $start_datetime,
                    $end_datetime,
                    $status
                ]);
            }
            break;

        default:
            throw new Exception('Invalid update type');
    }

    // Call StatusOrchestrator to update Work Order and related Defect statuses
    if ($current_work_order_id) {
        $statusOrchestrator->updateStatusesForWorkOrder($current_work_order_id);
    }

    // Commit transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Schedule updated successfully.']);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?> 