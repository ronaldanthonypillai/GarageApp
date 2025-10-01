<?php
require_once '../includes/init.php';
require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Get filter parameters
$mechanicId = isset($_GET['mechanic_id']) ? $_GET['mechanic_id'] : null;
$bayId = isset($_GET['bay_id']) ? $_GET['bay_id'] : null;
$priority = isset($_GET['priority']) ? $_GET['priority'] : null;
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : null;
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : null;

// Build the query
$query = "
    SELECT 
        wo.work_order_id,
        wo.work_order_number,
        wo.status as work_order_status,
        wo.priority,
        c.name as customer_name,
        v.make, v.model, v.year, v.unit_number,
        wori.work_order_repair_item_id,
        ri.name as repair_item_name,
        ri.estimated_hours,
        GROUP_CONCAT(DISTINCT d.defect_id) as defect_id,
        GROUP_CONCAT(DISTINCT d.name) as defect_name,
        GROUP_CONCAT(DISTINCT d.description) as defect_description,
        GROUP_CONCAT(DISTINCT ma.mechanic_id) as mechanic_id,
        GROUP_CONCAT(DISTINCT m.name SEPARATOR ', ') as mechanic_name,
        ma.bay_id,
        rb.bay_number,
        ma.start_datetime,
        ma.end_datetime,
        COALESCE(ma.status, 'Scheduled') as assignment_status
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN defect_repair_items dri ON ri.repair_item_id = dri.repair_item_id
    LEFT JOIN defects d ON dri.defect_id = d.defect_id AND d.work_order_id = wo.work_order_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
    WHERE wo.status != 'Cancelled'
AND (
    wo.status != 'Completed' 
    OR 
    (wo.status = 'Completed' AND ma.end_datetime >= DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY))
)
";

$params = [];

// Add filter conditions
if ($mechanicId) {
    $query .= " AND ma.mechanic_id = ?";
    $params[] = $mechanicId;
}

if ($bayId) {
    $query .= " AND ma.bay_id = ?";
    $params[] = $bayId;
}

if ($priority) {
    $query .= " AND wo.priority = ?";
    $params[] = $priority;
}

if ($startDate && $endDate) {
    $query .= " AND (
        (ma.start_datetime BETWEEN ? AND ?) OR
        (ma.end_datetime BETWEEN ? AND ?) OR
        (ma.start_datetime <= ? AND ma.end_datetime >= ?)
    )";
    $params[] = $startDate;
    $params[] = $endDate;
    $params[] = $startDate;
    $params[] = $endDate;
    $params[] = $startDate;
    $params[] = $endDate;
}

$query .= " GROUP BY 
    wo.work_order_id,
    wo.work_order_number,
    wo.status,
    wo.priority,
    c.name,
    v.make, v.model, v.year, v.unit_number,
    wori.work_order_repair_item_id,
    ri.name,
    ri.estimated_hours,
    ma.bay_id,
    rb.bay_number,
    ma.start_datetime,
    ma.end_datetime,
    ma.status
ORDER BY 
    CASE 
        WHEN wo.status = 'In Progress' THEN 1
        WHEN wo.status = 'Scheduled' THEN 2
        ELSE 3 
    END,
    wo.priority DESC,
    wo.work_order_number";

try {
    $stmt = $conn->prepare($query);
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format events for FullCalendar
    $calendarEvents = array_map(function($item) {
        $torontoTz = new DateTimeZone('America/Toronto');
        $start = null;
        $end = null;
        
        if (!empty($item['start_datetime'])) {
            try {
                $start = new DateTime($item['start_datetime'], $torontoTz);
            } catch (Exception $e) {
                error_log("Error parsing start date: " . $e->getMessage());
            }
        }
        
        if (!empty($item['end_datetime'])) {
            try {
                $end = new DateTime($item['end_datetime'], $torontoTz);
            } catch (Exception $e) {
                error_log("Error parsing end date: " . $e->getMessage());
            }
        }
        
        $startFormatted = $start ? $start->format('c') : null;
        $endFormatted = $end ? $end->format('c') : null;

        return [
            'id' => $item['work_order_repair_item_id'],
            'title' => $item['work_order_number'] . ' - ' . $item['repair_item_name'],
            'start' => $startFormatted,
            'end' => $endFormatted,
            'backgroundColor' => getStatusColor($item['assignment_status'], $item['start_datetime'], $item['end_datetime']),
            'borderColor' => getStatusColor($item['assignment_status'], $item['start_datetime'], $item['end_datetime']),
            'extendedProps' => array_merge($item, [
                'start_datetime' => $item['start_datetime'],
                'end_datetime' => $item['end_datetime']
            ])
        ];
    }, $events);

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'events' => $calendarEvents
    ]);
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching schedule data: ' . $e->getMessage()
    ]);
}

// Helper function to get status color (copied from schedule.php)
function getStatusColor($status, $start_datetime = null, $end_datetime = null) {
    if ($status === 'Scheduled' && $end_datetime) {
        $end = new DateTime($end_datetime);
        $now = new DateTime();
        if ($end < $now) {
            return '#DC2626';
        }
    }
    
    switch ($status) {
        case 'Scheduled':
            return '#4F46E5';
        case 'In Progress':
            return '#F97316';
        case 'Completed':
            return '#059669';
        default:
            return '#6B7280';
    }
} 