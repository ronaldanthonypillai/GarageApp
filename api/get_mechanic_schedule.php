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
    if (!isset($_GET['id'])) {
        throw new Exception('Mechanic ID is required');
    }

    $mechanic_id = intval($_GET['id']);

    // Get filter parameters
    $date_range = $_GET['date_range'] ?? 'today';
    $customer_filter = $_GET['customer'] ?? '';
    $bay_filter = $_GET['bay'] ?? '';
    $sort_by = $_GET['sort'] ?? 'date_desc';

    // Build date condition
    $date_condition = match($date_range) {
        'week' => "AND ma.start_datetime >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
        'month' => "AND ma.start_datetime >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)",
        'custom' => isset($_GET['start_date']) ? 
            "AND DATE(ma.start_datetime) BETWEEN :start_date AND :end_date" : "",
        default => "AND DATE(ma.start_datetime) = CURDATE()"
    };

    // Build customer condition
    $customer_condition = $customer_filter ? "AND c.name LIKE :customer" : "";

    // Build bay condition
    $bay_condition = $bay_filter ? "AND rb.bay_number = :bay" : "";

    // Build sort condition
    $sort_condition = match($sort_by) {
        'date_asc' => "ma.start_datetime ASC",
        'hours' => "ri.estimated_hours DESC",
        'priority' => "wo.priority DESC, ma.start_datetime ASC",
        default => "ma.start_datetime DESC"
    };

    // Fetch mechanic details
    $stmt = $conn->prepare("
        SELECT m.*, 
               GROUP_CONCAT(DISTINCT ms.specialty) as specialties
        FROM mechanics m
        LEFT JOIN mechanic_specialties ms ON m.mechanic_id = ms.mechanic_id
        WHERE m.mechanic_id = ?
        GROUP BY m.mechanic_id
    ");
    $stmt->execute([$mechanic_id]);
    $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$mechanic) {
        throw new Exception('Mechanic not found');
    }

    // Parse specialties
    $mechanic['specialty_list'] = $mechanic['specialties'] ? explode(',', $mechanic['specialties']) : [];

    // Fetch assignments with filters
    $stmt = $conn->prepare("
        SELECT 
            wo.work_order_id,
            wo.work_order_number,
            wo.status as wo_status,
            wo.created_at,
            c.name as customer_name,
            v.year, v.make, v.model, v.unit_number,
            wori.status as repair_status,
            ri.name as repair_name,
            ri.estimated_hours,
            ma.start_datetime,
            ma.end_datetime,
            ma.status as assignment_status,
            rb.bay_number
        FROM mechanic_assignments ma
        JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
        JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        JOIN customers c ON wo.customer_id = c.customer_id
        JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
        LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
        WHERE ma.mechanic_id = :mechanic_id
        $date_condition
        $customer_condition
        $bay_condition
        ORDER BY 
            CASE ma.status 
                WHEN 'In Progress' THEN 1 
                WHEN 'Pending' THEN 2 
                WHEN 'Completed' THEN 3 
            END,
            $sort_condition
    ");

    $params = ['mechanic_id' => $mechanic_id];
    if ($customer_filter) $params['customer'] = "%$customer_filter%";
    if ($bay_filter) $params['bay'] = $bay_filter;
    if ($date_range === 'custom' && isset($_GET['start_date'])) {
        $params['start_date'] = $_GET['start_date'];
        $params['end_date'] = $_GET['end_date'] ?? $_GET['start_date'];
    }

    $stmt->execute($params);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group assignments by status
    $grouped_assignments = [
        'In Progress' => [],
        'Pending' => [],
        'Completed' => []
    ];

    foreach ($assignments as $assignment) {
        $grouped_assignments[$assignment['assignment_status']][] = $assignment;
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'mechanic' => $mechanic,
            'assignments' => $grouped_assignments
        ]
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 