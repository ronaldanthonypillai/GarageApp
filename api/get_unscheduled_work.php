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
    // Get filter parameters
    $customer_filter = $_GET['customer'] ?? '';
    $priority_filter = $_GET['priority'] ?? '';
    $status_filter = $_GET['status'] ?? '';

    // Build filter conditions
    $customer_condition = $customer_filter ? "AND c.customer_id = :customer_id" : "";
    $priority_condition = $priority_filter ? "AND wo.priority = :priority" : "";
    $status_condition = $status_filter ? "AND wo.status = :status" : "AND wo.status IN ('Open', 'In Progress')";

    // Fetch unscheduled work order repair items AND work orders without repair items
    $stmt = $conn->prepare("
        SELECT 
            COALESCE(wori.work_order_repair_item_id, CONCAT('wo_', wo.work_order_id)) as work_order_repair_item_id,
            wo.work_order_id,
            wo.work_order_number,
            wo.status as work_order_status,
            wo.priority,
            wo.customer_ro_number,
            wo.requested_by,
            wo.current_kms,
            wo.estimated_completion,
            wo.created_at as work_order_created,
            c.customer_id,
            c.name as customer_name,
            c.contact_person,
            c.phone as customer_phone,
            v.vehicle_id,
            v.year,
            v.make,
            v.model,
            v.trim,
            v.unit_number,
            v.vin,
            vt.name as vehicle_type,
            COALESCE(ri.repair_item_id, 0) as repair_item_id,
            COALESCE(ri.name, 'Work Order - No Repair Items Defined') as repair_item_name,
            COALESCE(ri.description, 'This work order needs repair items to be defined') as repair_description,
            COALESCE(ri.estimated_hours, 0) as estimated_hours,
            COALESCE(ri.labor_cost, 0) as labor_cost,
            COALESCE(ri.has_parts, 0) as has_parts,
            COALESCE(ri.work_description, 'Please add repair items to this work order') as work_description,
            COALESCE(ri.total_estimated_cost, 0) as total_estimated_cost,
            GROUP_CONCAT(DISTINCT d.defect_id) as defect_ids,
            GROUP_CONCAT(DISTINCT d.name) as defect_names,
            GROUP_CONCAT(DISTINCT d.description) as defect_descriptions,
            -- Check if already scheduled
            CASE 
                WHEN ma.assignment_id IS NOT NULL THEN 'scheduled'
                ELSE 'unscheduled'
            END as scheduling_status
        FROM work_orders wo
        JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
        JOIN customers c ON v.customer_id = c.customer_id
        JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
        LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
        LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        LEFT JOIN defect_repair_items dri ON ri.repair_item_id = dri.repair_item_id
        LEFT JOIN defects d ON dri.defect_id = d.defect_id AND d.work_order_id = wo.work_order_id
        LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
        WHERE wo.status = 'Open'
        $customer_condition
        $priority_condition
        $status_condition
        GROUP BY 
            wo.work_order_id,
            wori.work_order_repair_item_id,
            wo.work_order_number,
            wo.status,
            wo.priority,
            wo.customer_ro_number,
            wo.requested_by,
            wo.current_kms,
            wo.estimated_completion,
            wo.created_at,
            c.customer_id,
            c.name,
            c.contact_person,
            c.phone,
            v.vehicle_id,
            v.year, v.make, v.model, v.trim, v.unit_number, v.vin,
            vt.name,
            ri.repair_item_id,
            ri.name,
            ri.description,
            ri.estimated_hours,
            ri.labor_cost,
            ri.has_parts,
            ri.work_description,
            ri.total_estimated_cost
        ORDER BY 
            CASE wo.priority 
                WHEN 'Urgent' THEN 1 
                WHEN 'High' THEN 2 
                WHEN 'Medium' THEN 3 
                WHEN 'Low' THEN 4 
            END ASC,
            wo.created_at ASC
    ");

    // Bind parameters
    $params = [];
    if ($customer_filter) $params['customer_id'] = $customer_filter;
    if ($priority_filter) $params['priority'] = $priority_filter;
    if ($status_filter) $params['status'] = $status_filter;

    $stmt->execute($params);
    $unscheduledWork = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get unique customers for filter dropdown
    $customer_stmt = $conn->prepare("
        SELECT DISTINCT c.customer_id, c.name
        FROM customers c
        JOIN vehicles v ON c.customer_id = v.customer_id
        JOIN work_orders wo ON v.vehicle_id = wo.vehicle_id
        LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
        LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
        WHERE wo.status = 'Open'
        ORDER BY c.name
    ");
    $customer_stmt->execute();
    $customers = $customer_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group work items by priority and status
    $groupedWork = [
        'urgent' => [],
        'high' => [],
        'medium' => [],
        'low' => []
    ];

    foreach ($unscheduledWork as $item) {
        $priority = strtolower($item['priority'] ?? 'medium');
        if (!isset($groupedWork[$priority])) {
            $groupedWork[$priority] = [];
        }
        
        // Calculate urgency score for better sorting
        $urgencyScore = 0;
        
        // Priority scoring
        switch ($priority) {
            case 'urgent': $urgencyScore += 100; break;
            case 'high': $urgencyScore += 75; break;
            case 'medium': $urgencyScore += 50; break;
            case 'low': $urgencyScore += 25; break;
        }
        
        // Age scoring (older work orders get higher priority)
        $createdDate = new DateTime($item['work_order_created']);
        $now = new DateTime();
        $daysDiff = $now->diff($createdDate)->days;
        $urgencyScore += min($daysDiff * 2, 50); // Max 50 points for age
        
        // Estimated completion scoring
        if ($item['estimated_completion']) {
            $estimatedDate = new DateTime($item['estimated_completion']);
            if ($estimatedDate < $now) {
                $urgencyScore += 30; // Overdue items get extra priority
            } elseif ($estimatedDate <= $now->modify('+3 days')) {
                $urgencyScore += 15; // Due soon items get some priority
            }
        }
        
        $item['urgency_score'] = $urgencyScore;
        $groupedWork[$priority][] = $item;
    }

    // Sort each priority group by urgency score
    foreach ($groupedWork as &$group) {
        usort($group, function($a, $b) {
            return $b['urgency_score'] - $a['urgency_score'];
        });
    }

    // Prepare response
    $response = [
        'success' => true,
        'data' => [
            'unscheduled_work' => $unscheduledWork,
            'grouped_work' => $groupedWork,
            'customers' => $customers,
            'summary' => [
                'total_items' => count($unscheduledWork),
                'urgent_count' => count($groupedWork['urgent']),
                'high_count' => count($groupedWork['high']),
                'medium_count' => count($groupedWork['medium']),
                'low_count' => count($groupedWork['low']),
                'total_estimated_hours' => array_sum(array_column($unscheduledWork, 'estimated_hours'))
            ]
        ]
    ];

    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?> 