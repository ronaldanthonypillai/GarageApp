<?php

class StatusOrchestrator {
    private $conn;

    public function __construct(PDO $conn) {
        $this->conn = $conn;
    }

    /**
     * Updates the overall status of a Work Order based on its constituent mechanic assignments.
     *
     * @param int $work_order_id The ID of the Work Order to update.
     * @return bool True if status was changed, false otherwise.
     */
    public function updateWorkOrderStatus($work_order_id) {
        if (empty($work_order_id)) {
            return false;
        }

        // Get current Work Order status
        $stmt = $this->conn->prepare("SELECT status FROM work_orders WHERE work_order_id = ?");
        $stmt->execute([$work_order_id]);
        $current_wo_details = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$current_wo_details) {
            error_log("StatusOrchestrator: Work Order ID {$work_order_id} not found.");
            return false;
        }
        $current_wo_status = $current_wo_details['status'];

        // If WO is in a terminal state not managed by assignments (e.g., Cancelled, Invoiced, Closed), don't override.
        if (in_array($current_wo_status, ['Cancelled', 'Invoiced', 'Closed'])) {
            return false; // No change made by this logic
        }

        // Get total repair items for this work order
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as total_repair_items
            FROM work_order_repair_items wori
            WHERE wori.work_order_id = ?
        ");
        $stmt->execute([$work_order_id]);
        $total_repair_items = $stmt->fetchColumn();

        // Fetch all mechanic assignments for this work order
        $stmt = $this->conn->prepare("
            SELECT ma.status
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            WHERE wori.work_order_id = ?
        ");
        $stmt->execute([$work_order_id]);
        $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $total_assignments = count($assignments);
        $in_progress_assignments = 0;
        $completed_assignments = 0;
        $scheduled_assignments = 0;

        // Count assignments by status
        foreach ($assignments as $assignment) {
            if ($assignment['status'] === 'In Progress') {
                $in_progress_assignments++;
            } elseif ($assignment['status'] === 'Completed') {
                $completed_assignments++;
            } elseif ($assignment['status'] === 'Scheduled') {
                $scheduled_assignments++;
            }
        }

        // Determine new status based on assignment states
        if ($total_assignments === 0) {
            // No assignments yet, typically means 'Open'
            $new_status = 'Open';
        } elseif ($in_progress_assignments > 0) {
            // If any repair item is in progress, work order is in progress
            $new_status = 'In Progress';
        } elseif ($completed_assignments === $total_assignments && $total_assignments === $total_repair_items) {
            // All repair items have completed assignments
            $new_status = 'Completed';
        } elseif ($scheduled_assignments > 0 && ($scheduled_assignments + $completed_assignments) === $total_repair_items) {
            // All repair items are either scheduled or completed (but not all completed)
            $new_status = 'Scheduled';
        } else {
            // Mixed state or some repair items not assigned yet
            $new_status = 'Open';
        }

        if ($new_status !== $current_wo_status) {
            $update_stmt = $this->conn->prepare("UPDATE work_orders SET status = ?, updated_at = NOW() WHERE work_order_id = ?");
            $update_stmt->execute([$new_status, $work_order_id]);
            error_log("StatusOrchestrator: Work Order ID {$work_order_id} status changed from {$current_wo_status} to {$new_status}.");
            return true;
        }
        return false;
    }

    /**
     * Updates the status of a Defect based on its associated repair items and their mechanic assignments.
     *
     * @param int $defect_id The ID of the Defect to update.
     * @return bool True if status was changed, false otherwise.
     */
    public function updateDefectStatus($defect_id) {
        if (empty($defect_id)) {
            return false;
        }

        // Get current defect details
        $stmt = $this->conn->prepare("
            SELECT d.status as current_defect_status, d.work_order_id, wo.status as work_order_status
            FROM defects d
            LEFT JOIN work_orders wo ON d.work_order_id = wo.work_order_id
            WHERE d.defect_id = ?
        ");
        $stmt->execute([$defect_id]);
        $defect_details = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$defect_details) {
            error_log("StatusOrchestrator: Defect ID {$defect_id} not found.");
            return false;
        }

        $current_defect_status = $defect_details['current_defect_status'];
        $defect_work_order_id = $defect_details['work_order_id'];
        $work_order_status = $defect_details['work_order_status'];
        
        $new_status = $current_defect_status; // Default to no change

        if (is_null($defect_work_order_id) || in_array($work_order_status, ['Cancelled', 'Closed', 'Invoiced'])) {
            // If not on an active WO, or WO is in a terminal state, defect should be 'Open'
            $new_status = 'Open';
        } elseif ($current_defect_status === 'Approved') {
            // If defect is already approved, don't change its status
            $new_status = 'Approved';
        } else {
            // Defect is on an active Work Order. Check its repair items' assignments.
            $stmt = $this->conn->prepare("
                SELECT ma.status
                FROM mechanic_assignments ma
                JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
                JOIN defect_repair_items dri ON wori.repair_item_id = dri.repair_item_id
                WHERE dri.defect_id = ? AND wori.work_order_id = ?
            ");
            $stmt->execute([$defect_id, $defect_work_order_id]);
            $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $total_assignments = count($assignments);
            $in_progress_assignments = 0;
            $completed_assignments = 0;

            if ($total_assignments === 0) {
                // On an active WO, but no specific assignments for its repair items yet.
                $new_status = 'Pending'; 
            } else {
                foreach ($assignments as $assignment) {
                    if ($assignment['status'] === 'In Progress') {
                        $in_progress_assignments++;
                    } elseif ($assignment['status'] === 'Completed') {
                        $completed_assignments++;
                    }
                }

                if ($in_progress_assignments > 0) {
                    $new_status = 'In Progress';
                } elseif ($completed_assignments === $total_assignments) {
                    $new_status = 'Completed';
                } else {
                    // Mix of 'Scheduled', or some completed but not all, and none in progress for this defect's items.
                    $new_status = 'Pending'; 
                }
            }
        }

        if ($new_status !== $current_defect_status) {
            $update_stmt = $this->conn->prepare("UPDATE defects SET status = ?, updated_at = NOW() WHERE defect_id = ?");
            $update_stmt->execute([$new_status, $defect_id]);
            error_log("StatusOrchestrator: Defect ID {$defect_id} status changed from {$current_defect_status} to {$new_status}.");
            return true;
        }
        return false;
    }

    /**
     * Updates all relevant statuses for a given Work Order (the WO itself and its associated defects).
     *
     * @param int $work_order_id The ID of the Work Order.
     */
    public function updateStatusesForWorkOrder($work_order_id) {
        if (empty($work_order_id)) {
            return;
        }
        
        $this->updateWorkOrderStatus($work_order_id);

        // Get all defects associated with this work order
        $stmt = $this->conn->prepare("SELECT defect_id FROM defects WHERE work_order_id = ?");
        $stmt->execute([$work_order_id]);
        $defects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($defects as $defect) {
            $this->updateDefectStatus($defect['defect_id']);
        }
    }
     /**
     * Updates statuses for a defect and its parent Work Order if applicable.
     * Useful when a defect is modified independently or its linkage changes.
     *
     * @param int $defect_id The ID of the Defect.
     */
    public function updateStatusesForDefect($defect_id) {
        if (empty($defect_id)) {
            return;
        }

        // Get the defect's current work_order_id to also update the WO
        $stmt = $this->conn->prepare("SELECT work_order_id FROM defects WHERE defect_id = ?");
        $stmt->execute([$defect_id]);
        $defect_info = $stmt->fetch(PDO::FETCH_ASSOC);

        // Update the defect's status first
        $this->updateDefectStatus($defect_id);

        // If the defect is linked to a work order, update that work order's status as well
        if ($defect_info && !empty($defect_info['work_order_id'])) {
            $this->updateWorkOrderStatus($defect_info['work_order_id']);
        }
    }

    /**
     * Validates bay availability for a specific vehicle and time slot.
     * Same bus (vehicle) can have multiple repair items in the same bay at the same time.
     * Different buses cannot be in the same bay at the same time.
     * Same vehicle cannot be in different bays at the same time.
     *
     * @param int $bay_id The bay ID to check
     * @param string $start_datetime Start datetime (Y-m-d H:i:s)
     * @param string $end_datetime End datetime (Y-m-d H:i:s)
     * @param int $vehicle_id The vehicle ID for this assignment
     * @param int $exclude_assignment_id Assignment ID to exclude from conflict check (for updates)
     * @return array ['valid' => bool, 'conflict_info' => string|null]
     */
    public function validateBayAvailability($bay_id, $start_datetime, $end_datetime, $vehicle_id, $exclude_assignment_id = null) {
        if (empty($bay_id) || empty($start_datetime) || empty($end_datetime) || empty($vehicle_id)) {
            return ['valid' => false, 'conflict_info' => 'Missing required parameters'];
        }

        // Check 1: Conflicts with different vehicles in the same bay at overlapping times
        $sql1 = "
            SELECT 
                ma.assignment_id,
                wo.work_order_number,
                v.unit_number,
                ma.start_datetime,
                ma.end_datetime,
                rb.bay_number
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
            JOIN repair_bays rb ON ma.bay_id = rb.bay_id
            WHERE ma.bay_id = ?
            AND v.vehicle_id != ?
            AND ma.start_datetime IS NOT NULL 
            AND ma.end_datetime IS NOT NULL
            AND (
                (ma.start_datetime <= ? AND ma.end_datetime >= ?)
                OR (ma.start_datetime <= ? AND ma.end_datetime >= ?)
                OR (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        ";

        $params1 = [
            $bay_id,
            $vehicle_id,
            $end_datetime, $start_datetime,    // Overlap check 1
            $start_datetime, $end_datetime,    // Overlap check 2  
            $start_datetime, $end_datetime     // Overlap check 3
        ];

        // Exclude current assignment if updating
        if (!empty($exclude_assignment_id)) {
            $sql1 .= " AND ma.assignment_id != ?";
            $params1[] = $exclude_assignment_id;
        }

        $stmt1 = $this->conn->prepare($sql1);
        $stmt1->execute($params1);
        $bay_conflicts = $stmt1->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($bay_conflicts)) {
            $conflict_info = "Bay conflict detected: ";
            foreach ($bay_conflicts as $conflict) {
                $conflict_info .= "Vehicle {$conflict['unit_number']} (WO: {$conflict['work_order_number']}) already in Bay {$conflict['bay_number']} from {$conflict['start_datetime']} to {$conflict['end_datetime']}; ";
            }
            return ['valid' => false, 'conflict_info' => trim($conflict_info, '; ')];
        }

        // Check 2: Same vehicle already assigned to different bays at overlapping times
        $sql2 = "
            SELECT 
                ma.assignment_id,
                wo.work_order_number,
                v.unit_number,
                ma.start_datetime,
                ma.end_datetime,
                rb.bay_number
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
            JOIN repair_bays rb ON ma.bay_id = rb.bay_id
            WHERE v.vehicle_id = ?
            AND ma.bay_id != ?
            AND ma.start_datetime IS NOT NULL 
            AND ma.end_datetime IS NOT NULL
            AND (
                (ma.start_datetime <= ? AND ma.end_datetime >= ?)
                OR (ma.start_datetime <= ? AND ma.end_datetime >= ?)
                OR (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        ";

        $params2 = [
            $vehicle_id,
            $bay_id,
            $end_datetime, $start_datetime,    // Overlap check 1
            $start_datetime, $end_datetime,    // Overlap check 2  
            $start_datetime, $end_datetime     // Overlap check 3
        ];

        // Exclude current assignment if updating
        if (!empty($exclude_assignment_id)) {
            $sql2 .= " AND ma.assignment_id != ?";
            $params2[] = $exclude_assignment_id;
        }

        $stmt2 = $this->conn->prepare($sql2);
        $stmt2->execute($params2);
        $vehicle_conflicts = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($vehicle_conflicts)) {
            $conflict_info = "Vehicle conflict detected: ";
            foreach ($vehicle_conflicts as $conflict) {
                $conflict_info .= "Vehicle {$conflict['unit_number']} (WO: {$conflict['work_order_number']}) already assigned to Bay {$conflict['bay_number']} from {$conflict['start_datetime']} to {$conflict['end_datetime']}; ";
            }
            return ['valid' => false, 'conflict_info' => trim($conflict_info, '; ')];
        }

        return ['valid' => true, 'conflict_info' => null];
    }

    /**
     * Validates bay availability for multiple assignments at once.
     * Useful for bulk assignment operations.
     *
     * @param array $assignments Array of assignment data with keys: bay_id, start_datetime, end_datetime, vehicle_id, assignment_id (optional)
     * @return array ['valid' => bool, 'conflicts' => array]
     */
    public function validateMultipleBayAssignments($assignments) {
        $conflicts = [];
        $valid = true;

        foreach ($assignments as $index => $assignment) {
            $result = $this->validateBayAvailability(
                $assignment['bay_id'],
                $assignment['start_datetime'],
                $assignment['end_datetime'],
                $assignment['vehicle_id'],
                $assignment['assignment_id'] ?? null
            );

            if (!$result['valid']) {
                $valid = false;
                $conflicts[] = [
                    'index' => $index,
                    'assignment' => $assignment,
                    'conflict_info' => $result['conflict_info']
                ];
            }
        }

        return ['valid' => $valid, 'conflicts' => $conflicts];
    }
} 