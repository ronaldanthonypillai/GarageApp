<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get pagination parameters
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 10;
$offset = ($page - 1) * $per_page;

// Check if viewing a specific mechanic's schedule
$show_specific_mechanic = isset($_GET['mechanic_id']);
$mechanic_id = $show_specific_mechanic ? intval($_GET['mechanic_id']) : null;

// Get mechanic details if viewing specific mechanic
$mechanic = null;
if ($show_specific_mechanic) {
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
        header('Location: mechanics.php');
        exit;
    }

    // Parse specialties
    $mechanic['specialty_list'] = $mechanic['specialties'] ? explode(',', $mechanic['specialties']) : [];
}

// Get total count for overview tab
$total_all = 0;
$total_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT ma.assignment_id) as count
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    WHERE wo.status != 'Cancelled'
    " . ($show_specific_mechanic ? "AND ma.mechanic_id = ?" : "")
);
$total_stmt->execute($show_specific_mechanic ? [$mechanic_id] : []);
$total_all = $total_stmt->fetchColumn();

// Add at the top after pagination and mechanic logic
$status = isset($_GET['status']) ? $_GET['status'] : 'today';

// Calculate date ranges for time-based filtering
$today = date('Y-m-d');
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));

// Get counts for each time period
$today_count = 0;
$this_week_count = 0;
$history_count = 0;

// Today's count query - includes overdue, in-progress, and recently completed tasks (last 24 hours)
$today_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT ma.assignment_id) as count
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    WHERE wo.status != 'Cancelled'
    AND ma.start_datetime IS NOT NULL 
    AND (
        DATE(ma.start_datetime) = ? 
        OR (ma.status = 'Scheduled' AND DATE(ma.start_datetime) < ?)
        OR ma.status = 'In Progress'
        OR (ma.status = 'Completed' AND ma.actual_end_datetime >= DATE_SUB(NOW(), INTERVAL 24 HOUR))
    )
    " . ($show_specific_mechanic ? "AND ma.mechanic_id = ?" : "")
);
$today_params = [$today, $today];
if ($show_specific_mechanic) $today_params[] = $mechanic_id;
$today_stmt->execute($today_params);
$today_count = $today_stmt->fetchColumn();

// This week's count query - includes all tasks from this week, including completed ones
$week_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT ma.assignment_id) as count
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    WHERE wo.status != 'Cancelled'
    AND DATE(ma.start_datetime) BETWEEN ? AND ?
    " . ($show_specific_mechanic ? "AND ma.mechanic_id = ?" : "")
);
$week_params = [$week_start, $week_end];
if ($show_specific_mechanic) $week_params[] = $mechanic_id;
$week_stmt->execute($week_params);
$this_week_count = $week_stmt->fetchColumn();

// History count (older than this week, excluding recently completed tasks from today)
$history_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT ma.assignment_id) as count
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    WHERE wo.status != 'Cancelled'
    AND DATE(ma.start_datetime) < ?
    AND NOT (ma.status = 'Completed' AND ma.actual_end_datetime >= DATE_SUB(NOW(), INTERVAL 24 HOUR))
    " . ($show_specific_mechanic ? "AND ma.mechanic_id = ?" : "")
);
$history_params = [$week_start];
if ($show_specific_mechanic) $history_params[] = $mechanic_id;
$history_stmt->execute($history_params);
$history_count = $history_stmt->fetchColumn();

// Build time-based filter condition
$status_condition = "";
$status_params = [];
if ($status === 'today') {
    $status_condition = " AND ma.start_datetime IS NOT NULL AND (
        DATE(ma.start_datetime) = ? 
        OR (ma.status = 'Scheduled' AND DATE(ma.start_datetime) < ?)
        OR ma.status = 'In Progress'
        OR (ma.status = 'Completed' AND ma.actual_end_datetime >= DATE_SUB(NOW(), INTERVAL 24 HOUR))
    )";
    $status_params[] = $today;
    $status_params[] = $today;
} elseif ($status === 'this_week') {
    $status_condition = " AND ma.start_datetime IS NOT NULL AND DATE(ma.start_datetime) BETWEEN ? AND ?";
    $status_params[] = $week_start;
    $status_params[] = $week_end;
} elseif ($status === 'history') {
    $status_condition = " AND ma.start_datetime IS NOT NULL AND DATE(ma.start_datetime) < ? AND NOT (ma.status = 'Completed' AND ma.actual_end_datetime >= DATE_SUB(NOW(), INTERVAL 24 HOUR))";
    $status_params[] = $week_start;
}
// For 'overview', no date filter is applied

// We no longer need overview data
$overview_data = [];
$today_detailed_assignments = [];
    

// Build count query for pagination
$count_query = "
    SELECT COUNT(DISTINCT ma.assignment_id) as total
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    JOIN customers c ON wo.customer_id = c.customer_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
    WHERE wo.status != 'Cancelled'"
    . ($show_specific_mechanic ? " AND ma.mechanic_id = ?" : "")
    . $status_condition;

// Execute count query
$count_params = [];
if ($show_specific_mechanic) {
    $count_params[] = $mechanic_id;
}
$count_params = array_merge($count_params, $status_params);

$count_stmt = $conn->prepare($count_query);
$count_stmt->execute($count_params);
$total_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_count / $per_page);

// Fetch mechanic assignments with comprehensive data
$stmt = $conn->prepare("
    SELECT 
        wo.work_order_id,
        wo.work_order_number,
        wo.status as wo_status,
        COALESCE(wo.priority, 'Medium') as priority,
        wo.created_at,
        wo.updated_at,
        c.name as customer_name,
        v.year, v.make, v.model, v.unit_number,
        ma.status as repair_status,
        ri.name as repair_name,
        ri.estimated_hours,
        ma.start_datetime,
        ma.end_datetime,
        ma.actual_start_datetime,
        ma.actual_end_datetime,
        ma.status as assignment_status,
        ma.assignment_id,
        COALESCE(ma.notes, '') as notes,
        ma.updated_at as last_updated,
        rb.bay_number,
        COALESCE(m.name, 'Not Assigned') as mechanic_name,
        m.mechanic_id,
        CASE 
            WHEN ma.actual_start_datetime IS NOT NULL AND ma.actual_end_datetime IS NOT NULL THEN
                TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, ma.actual_end_datetime) / 60.0
            WHEN ma.actual_start_datetime IS NOT NULL AND ma.status = 'In Progress' THEN
                TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0
            ELSE 0
        END as actual_hours,
        CASE 
            WHEN ma.status = 'Completed' THEN 100
            WHEN ma.status = 'In Progress' AND ma.actual_start_datetime IS NOT NULL AND ri.estimated_hours > 0 THEN
                LEAST(100, GREATEST(10, 
                    (TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0 / ri.estimated_hours) * 100
                ))
            ELSE 0
        END as progress_percentage,
        -- Parts status information - filtered by specific repair item
        (SELECT COUNT(*) FROM work_order_parts_used wopu 
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Pending Approval') as pending_parts_count,
        (SELECT COUNT(*) FROM work_order_parts_used wopu 
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Approved') as approved_parts_count,
        (SELECT COUNT(*) FROM work_order_parts_used wopu 
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Rejected') as rejected_parts_count,
        -- Predefined parts count from repair item definition
        (SELECT COUNT(*) FROM repair_item_parts rip
         WHERE rip.repair_item_id = ri.repair_item_id) as predefined_parts_count,
        -- Parts details for hover - filtered by specific repair item
        (SELECT GROUP_CONCAT(
            CONCAT(i.part_name_number, ' (Qty: ', wopu.quantity, ')')
            SEPARATOR '|'
         ) FROM work_order_parts_used wopu 
         JOIN inventory i ON wopu.inventory_id = i.inventory_id
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Pending Approval') as pending_parts_details,
        (SELECT GROUP_CONCAT(
            CONCAT(i.part_name_number, ' (Qty: ', wopu.quantity, ')')
            SEPARATOR '|'
         ) FROM work_order_parts_used wopu 
         JOIN inventory i ON wopu.inventory_id = i.inventory_id
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Approved') as approved_parts_details,
        (SELECT GROUP_CONCAT(
            CONCAT(i.part_name_number, ' (Qty: ', wopu.quantity, ')')
            SEPARATOR '|'
         ) FROM work_order_parts_used wopu 
         JOIN inventory i ON wopu.inventory_id = i.inventory_id
         WHERE wopu.work_order_repair_item_id = wori.work_order_repair_item_id
         AND wopu.requested_by IS NOT NULL 
         AND wopu.status = 'Rejected') as rejected_parts_details,
        -- Predefined parts details from repair item definition
        (SELECT GROUP_CONCAT(
            CONCAT(i.part_name_number, ' (Qty: ', rip.quantity, ', Stock: ', i.current_stock, ')')
            SEPARATOR '|'
         ) FROM repair_item_parts rip
         JOIN inventory i ON rip.inventory_id = i.inventory_id
         WHERE rip.repair_item_id = ri.repair_item_id) as predefined_parts_details
    FROM mechanic_assignments ma
    JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
    JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    JOIN customers c ON wo.customer_id = c.customer_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
    WHERE wo.status != 'Cancelled'"
    . ($show_specific_mechanic ? " AND ma.mechanic_id = ?" : "")
    . $status_condition . "
    ORDER BY 
        CASE 
            WHEN ma.status = 'Scheduled' AND ma.start_datetime > NOW() THEN 1
            WHEN ma.status = 'In Progress' THEN 2
            WHEN ma.status = 'Scheduled' AND ma.start_datetime <= NOW() THEN 3
            WHEN ma.status = 'Completed' THEN 4
        END,
        ABS(TIMESTAMPDIFF(MINUTE, NOW(), ma.start_datetime)),
        ma.start_datetime ASC
    LIMIT ? OFFSET ?
");

try {
    $data_params = [];
    if ($show_specific_mechanic) {
        $data_params[] = $mechanic_id;
    }
    $data_params = array_merge($data_params, $status_params);
    $data_params[] = $per_page;
    $data_params[] = $offset;
    
    $stmt->execute($data_params);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Database error in perform_repair.php: " . $e->getMessage());
    die(json_encode(["success" => false, "error" => "Database error: " . $e->getMessage()]));
}

// No need to group assignments by status anymore - time-based filtering handles this
// Just ensure Scheduled status is displayed as Pending for consistency
foreach ($assignments as &$assignment) {
    if ($assignment['assignment_status'] === 'Scheduled') {
        $assignment['assignment_status'] = 'Pending';
    }
    }
unset($assignment); // Break the reference

// Dynamic Task Dashboard Data - Only for specific mechanic view
$task_dashboard_data = null;
if ($show_specific_mechanic) {
    try {
        // Get current tasks (In Progress or Paused) - Multiple simultaneous assignments supported
        $current_tasks_stmt = $conn->prepare("
            SELECT 
                ma.assignment_id,
                ma.status,
                ma.actual_start_datetime,
                ma.start_datetime,
                ma.end_datetime,
                ri.name as repair_name,
                wo.work_order_number,
                wo.work_order_id,
                c.name as customer_name,
                v.unit_number,
                v.make,
                v.model,
                v.year,
                ri.estimated_hours,
                CASE 
                    WHEN ma.status = 'Completed' THEN 100
                    WHEN ma.status IN ('In Progress', 'Paused') AND ma.actual_start_datetime IS NOT NULL AND ri.estimated_hours > 0 THEN
                        LEAST(100, GREATEST(10, 
                            (TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, NOW()) / 60.0 / ri.estimated_hours) * 100
                        ))
                    ELSE 0
                END as progress_percentage,
                CASE 
                    WHEN ma.status IN ('In Progress', 'Paused') AND ma.actual_start_datetime IS NOT NULL AND ri.estimated_hours > 0 THEN
                        DATE_ADD(ma.actual_start_datetime, INTERVAL ri.estimated_hours HOUR)
                    ELSE NULL
                END as estimated_completion
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
            JOIN customers c ON wo.customer_id = c.customer_id
            JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
            WHERE ma.mechanic_id = ? 
            AND ma.status IN ('In Progress', 'Paused')
            ORDER BY ma.actual_start_datetime DESC
        ");
        $current_tasks_stmt->execute([$mechanic_id]);
        $current_tasks = $current_tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get up next tasks (Scheduled for today)
        $up_next_stmt = $conn->prepare("
            SELECT 
                ma.assignment_id,
                ma.start_datetime,
                ma.end_datetime,
                ri.name as repair_name,
                wo.work_order_number,
                c.name as customer_name,
                v.unit_number,
                v.make,
                v.model,
                v.year,
                ri.estimated_hours
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
            JOIN customers c ON wo.customer_id = c.customer_id
            JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
            WHERE ma.mechanic_id = ? 
            AND ma.status = 'Scheduled'
            AND DATE(ma.start_datetime) = CURDATE()
            ORDER BY ma.start_datetime ASC
            LIMIT 3
        ");
        $up_next_stmt->execute([$mechanic_id]);
        $up_next_tasks = $up_next_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get today's summary statistics
        $summary_stmt = $conn->prepare("
            SELECT 
                COUNT(CASE WHEN ma.status = 'Completed' AND DATE(ma.actual_end_datetime) = CURDATE() THEN 1 END) as completed_today,
                COUNT(CASE WHEN ma.status IN ('Scheduled', 'In Progress', 'Paused') AND DATE(ma.start_datetime) = CURDATE() THEN 1 END) as remaining_today,
                COALESCE(SUM(CASE WHEN DATE(ma.start_datetime) = CURDATE() THEN ri.estimated_hours END), 0) as hours_booked_today
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
            WHERE ma.mechanic_id = ? 
            AND (DATE(ma.start_datetime) = CURDATE() OR (ma.status = 'Completed' AND DATE(ma.actual_end_datetime) = CURDATE()))
        ");
        $summary_stmt->execute([$mechanic_id]);
        $summary_stats = $summary_stmt->fetch(PDO::FETCH_ASSOC);

        // Get notification badge count (pending + in progress tasks)
        $badge_stmt = $conn->prepare("
            SELECT COUNT(*) as badge_count
            FROM mechanic_assignments ma
            WHERE ma.mechanic_id = ? 
            AND ma.status IN ('Scheduled', 'In Progress', 'Paused')
            AND DATE(ma.start_datetime) = CURDATE()
        ");
        $badge_stmt->execute([$mechanic_id]);
        $badge_count = $badge_stmt->fetchColumn();

        $task_dashboard_data = [
            'current_tasks' => $current_tasks,
            'up_next_tasks' => $up_next_tasks,
            'summary_stats' => $summary_stats,
            'badge_count' => $badge_count
        ];

    } catch (PDOException $e) {
        error_log("Error fetching task dashboard data: " . $e->getMessage());
        $task_dashboard_data = [
            'current_tasks' => [],
            'up_next_tasks' => [],
            'summary_stats' => ['completed_today' => 0, 'remaining_today' => 0, 'hours_booked_today' => 0],
            'badge_count' => 0
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $show_specific_mechanic ? htmlspecialchars($mechanic['name']) . "'s Schedule" : "Perform Repairs"; ?> - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/perform_repair.css" rel="stylesheet">
</head>
<body class="bg-light">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid mt-4" style="max-width: 98%; margin: 0 auto;">
        <?php if ($show_specific_mechanic): ?>
        <!-- Mechanic Header -->
        <div class="mechanic-header position-relative">
            <a href="mechanics.php" class="btn btn-light back-button" aria-label="Back to mechanics list">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Mechanics
            </a>
            <h2 class="mb-2"><?php echo htmlspecialchars($mechanic['name']); ?>'s Schedule</h2>
            <div class="mb-2">
                <strong>ID:</strong> <?php echo htmlspecialchars($mechanic['employee_id']); ?>
                <?php if ($mechanic['contact_number']): ?>
                    <span class="ms-3">
                        <i class="bi bi-telephone" aria-hidden="true"></i> <?php echo htmlspecialchars($mechanic['contact_number']); ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="mt-3">
                <?php foreach ($mechanic['specialty_list'] as $specialty): ?>
                    <span class="specialty-badge">
                        <i class="bi bi-tools me-1" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($specialty); ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Perform Repairs</h2>
            <div class="text-dark small" style="font-weight: 500;">
                <i class="bi bi-info-circle me-1"></i>
                Completed tasks stay visible for 24 hours
            </div>
        </div>
        <?php endif; ?>

        <!-- Compact Time-based Tabs -->
        <div class="compact-tabs-container mb-2">
            <ul class="nav compact-tabs">
                <li class="nav-item">
                    <a class="compact-tab<?php echo $status === 'today' ? ' active' : ''; ?>" href="?<?php echo $show_specific_mechanic ? 'mechanic_id=' . $mechanic_id . '&' : ''; ?>status=today">
                        <i class="bi bi-calendar-day"></i>
                        <span class="tab-text">TODAY</span>
                        <span class="badge rounded-pill bg-primary"><?php echo $today_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="compact-tab<?php echo $status === 'this_week' ? ' active' : ''; ?>" href="?<?php echo $show_specific_mechanic ? 'mechanic_id=' . $mechanic_id . '&' : ''; ?>status=this_week">
                        <i class="bi bi-calendar-week"></i>
                        <span class="tab-text">THIS WEEK</span>
                        <span class="badge rounded-pill bg-info"><?php echo $this_week_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="compact-tab<?php echo $status === 'history' ? ' active' : ''; ?>" href="?<?php echo $show_specific_mechanic ? 'mechanic_id=' . $mechanic_id . '&' : ''; ?>status=history">
                        <i class="bi bi-clock-history"></i>
                        <span class="tab-text">HISTORY</span>
                        <span class="badge rounded-pill bg-dark"><?php echo $history_count; ?></span>
                    </a>
                </li>
            </ul>
        </div>

                <?php if ($status !== 'overview'): ?>
        <!-- Collapsible Filters -->
        <div class="filter-container mb-3">
            <div class="d-flex justify-content-between align-items-center filter-header" id="filterToggle">
                <div>
                    <i class="bi bi-funnel me-2"></i>
                    <span class="fw-bold">Filters</span>
                </div>
                <button class="btn btn-sm btn-outline-secondary" type="button" aria-expanded="false" aria-controls="filterContent">
                    <i class="bi bi-chevron-down filter-icon"></i>
                </button>
            </div>
            
            <div class="filter-content collapse" id="filterContent">
                <div class="row mt-2">
            <div class="col-md-3">
                <label for="searchInput" class="form-label fw-bold text-muted mb-1">Search</label>
                <input type="text" id="searchInput" class="form-control" placeholder="Search...">
            </div>
            <div class="col-md-3">
                <label for="mechanicFilter" class="form-label fw-bold text-muted mb-1">Mechanic</label>
                <select id="mechanicFilter" class="form-select">
                    <option value="">All Mechanics</option>
                    <?php
                    // Fetch mechanics for dropdown
                    $mechanics_query = "SELECT mechanic_id, name FROM mechanics ORDER BY name";
                    $mechanics_stmt = $conn->query($mechanics_query);
                    while ($mech = $mechanics_stmt->fetch(PDO::FETCH_ASSOC)) {
                        echo "<option value=\"{$mech['mechanic_id']}\">" . htmlspecialchars($mech['name']) . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="priorityFilter" class="form-label fw-bold text-muted mb-1">Priority</label>
                <select id="priorityFilter" class="form-select">
                    <option value="">All Priorities</option>
                    <option value="Urgent">Urgent</option>
                    <option value="High">High</option>
                    <option value="Medium">Medium</option>
                    <option value="Low">Low</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted mb-1">&nbsp;</label>
                <button type="button" class="btn btn-primary w-100" id="searchBtn">
                    <i class="bi bi-search"></i> Search
                </button>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold text-muted mb-1">&nbsp;</label>
                <button type="button" class="btn btn-outline-secondary w-100" id="resetFilters">
                    <i class="bi bi-x-circle"></i> Reset
                </button>
                    </div>
                </div>
            </div>
                </div>
        <?php endif; ?>

        <!-- Repairs Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive table-container">
                    <table class="table table-hover align-middle" id="repairsTable">
                        <thead class="enterprise-table-header sticky-header">
                            <tr>
                                <th class="time-column">
                                    <div class="header-content">
                                        <i class="bi bi-clock-history me-2"></i>
                                        <span>Time & Duration</span>
                                    </div>
                                </th>
                                <th class="schedule-column">
                                    <div class="header-content">
                                        <i class="bi bi-calendar-check me-2"></i>
                                        <span>Schedule & Actual</span>
                                    </div>
                                </th>
                                <th class="job-details-column">
                                    <div class="header-content">
                                        <i class="bi bi-clipboard-data me-2"></i>
                                        <span>Job Details</span>
                                    </div>
                                </th>
                                <th class="assignment-column">
                                    <div class="header-content">
                                        <i class="bi bi-person-gear me-2"></i>
                                        <span>Assignment</span>
                                    </div>
                                </th>
                                <th class="parts-column">
                                    <div class="header-content">
                                        <i class="bi bi-gear me-2"></i>
                                        <span>Parts Status</span>
                                    </div>
                                </th>
                                <th class="actions-column">
                                    <div class="header-content">
                                        <i class="bi bi-tools me-2"></i>
                                        <span>Actions</span>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Group assignments by status for sectioned display
                            if (empty($assignments)): ?>
                                <tr class="empty-state">
                                    <td colspan="6" class="text-center py-5">
                                        <div class="empty-state-content">
                                            <i class="bi bi-calendar-x display-1 text-muted mb-3"></i>
                                            <h5 class="text-muted">No Tasks Available</h5>
                                            <p class="text-muted small">No work assignments found for the selected time period.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else:
                            // Group assignments by status
                            $grouped_assignments = [
                                'In Progress' => [],
                                'Scheduled' => [],
                                'Completed' => []
                            ];
        
        foreach ($assignments as $assignment) {
                                $current_time = time();
                                $scheduled_start = strtotime($assignment['start_datetime']);
                                $is_overdue = ($assignment['assignment_status'] === 'Pending' && $current_time > $scheduled_start);
                                
            if ($assignment['assignment_status'] === 'In Progress') {
                                    $grouped_assignments['In Progress'][] = $assignment;
                                } elseif ($assignment['assignment_status'] === 'Completed') {
                                    $grouped_assignments['Completed'][] = $assignment;
                                } else {
                                    // Scheduled, Pending, or Overdue
                                    $grouped_assignments['Scheduled'][] = $assignment;
                                }
                            }
                            
                            // Display sections in order: In Progress, Scheduled, Completed
                            $section_order = ['In Progress', 'Scheduled', 'Completed'];
                            $section_colors = [
                                'In Progress' => 'danger',
                                'Scheduled' => 'warning', 
                                'Completed' => 'success'
                            ];
                            $section_icons = [
                                'In Progress' => 'bi-play-circle-fill',
                                'Scheduled' => 'bi-calendar-event',
                                'Completed' => 'bi-check-circle-fill'
                            ];
                            
                            foreach ($section_order as $section_status):
                                $section_assignments = $grouped_assignments[$section_status];
                                if (empty($section_assignments)) continue;
                                
                                $section_id = strtolower(str_replace(' ', '_', $section_status));
                                $section_count = count($section_assignments);
                                $section_color = $section_colors[$section_status];
                                $section_icon = $section_icons[$section_status];
                            ?>
                                <!-- Section Header -->
                                <tr class="section-header bg-<?php echo $section_color; ?> text-white">
                                    <td colspan="6" class="p-0">
                                        <div class="d-flex justify-content-between align-items-center p-3" 
                                             data-bs-toggle="collapse" 
                                             data-bs-target="#<?php echo $section_id; ?>_section" 
                                             aria-expanded="true" 
                                             aria-controls="<?php echo $section_id; ?>_section"
                                             style="cursor: pointer;">
                                            <div class="d-flex align-items-center">
                                                <i class="<?php echo $section_icon; ?> me-2"></i>
                                                <h6 class="mb-0 fw-bold">
                                                    <?php echo $section_status; ?> (<?php echo $section_count; ?>)
                                                </h6>
                                        </div>
                                            <i class="bi bi-chevron-down section-toggle"></i>
                                        </div>
                                    </td>
                            </tr>
                                
                                <!-- Section Content -->
                                <tr class="section-content">
                                    <td colspan="6" class="p-0">
                                        <div class="collapse show" id="<?php echo $section_id; ?>_section">
                                            <?php foreach ($section_assignments as $assignment):
                                // Calculate time-based status
                                $current_time = time();
                                $scheduled_start = strtotime($assignment['start_datetime']);
                                $scheduled_end = strtotime($assignment['end_datetime']);
                                $is_overdue = ($assignment['assignment_status'] === 'Pending' && $current_time > $scheduled_start);
                                $is_current = ($current_time >= $scheduled_start && $current_time <= $scheduled_end);
                                $overdue_minutes = $is_overdue ? round(($current_time - $scheduled_start) / 60) : 0;
                                // Format overdue time as hours and minutes
                                $overdue_hours = floor($overdue_minutes / 60);
                                $overdue_remaining_minutes = $overdue_minutes % 60;
                                $overdue_display = $overdue_hours > 0 ? $overdue_hours . 'h' . ($overdue_remaining_minutes > 0 ? ' ' . $overdue_remaining_minutes . 'min' : '') : $overdue_minutes . 'min';
                                
                                // Determine row class for visual hierarchy
                                $row_class = 'enterprise-row';
                                $is_recently_completed = false;
                                
                                if ($is_overdue) {
                                    $row_class .= ' overdue-row';
                                } elseif ($is_current) {
                                    $row_class .= ' current-row';
                                } elseif ($assignment['assignment_status'] === 'In Progress') {
                                    $row_class .= ' in-progress-row';
                                } elseif ($assignment['assignment_status'] === 'Completed') {
                                    $row_class .= ' completed-row';
                                    // Check if recently completed (within 24 hours)
                                    if ($assignment['actual_end_datetime']) {
                                        $end_time = strtotime($assignment['actual_end_datetime']);
                                        $is_recently_completed = ($end_time >= strtotime('-24 hours'));
                                        if ($is_recently_completed) {
                                            $row_class .= ' recently-completed';
                                        }
                                    }
                                }
                            ?>
                                <tr class="<?php echo $row_class; ?>" 
                                    data-status="<?php echo $assignment['assignment_status']; ?>"
                                    data-priority="<?php echo $assignment['priority']; ?>"
                                    data-mechanic-id="<?php echo $assignment['mechanic_id']; ?>"
                                    data-assignment-id="<?php echo $assignment['assignment_id']; ?>">
                                    
                                    <!-- Time & Duration Column -->
                                    <td class="time-cell">
                                        <div class="time-content">
                                            <!-- Primary Status Badge -->
                                            <div class="status-badge-line mb-2">
                                                <?php
                                                $status_display = $assignment['assignment_status'] === 'Pending' ? 'SCHEDULED' : strtoupper($assignment['assignment_status']);
                                                $status_class = match($assignment['assignment_status']) {
                                                    'Pending' => 'status-scheduled',
                                                    'In Progress' => 'status-progress',
                                                    'Completed' => 'status-completed',
                                                    default => 'status-scheduled'
                                                };
                                                ?>
                                                <span class="status-badge <?php echo $status_class; ?>">
                                                    <?php echo htmlspecialchars($status_display); ?>
                                                </span>
                                                    </div>

                                            <!-- Real-time Time Information -->
                                            <?php if ($assignment['assignment_status'] === 'In Progress'): ?>
                                                <?php if ($assignment['actual_start_datetime']): ?>
                                                    <div class="time-primary">
                                                        <i class="bi bi-play-circle-fill text-primary me-1"></i>
                                                        Elapsed: <?php echo round($assignment['actual_hours'], 1); ?>h
                                                    </div>
                                                    <div class="time-secondary">
                                                        <i class="bi bi-graph-up me-1"></i>
                                                        <?php echo round($assignment['progress_percentage']); ?>% complete
                                                    </div>
                                                    <div class="time-tertiary">
                                                        <i class="bi bi-clock me-1"></i>
                                                        Est. <?php echo $assignment['estimated_hours']; ?>h total
                                                    </div>
                                        <?php endif; ?>
                                            <?php elseif ($is_overdue): ?>
                                                <div class="time-primary overdue">
                                                    <i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>
                                                    Overdue by <?php echo $overdue_display; ?>
                                                </div>
                                                <div class="time-secondary">
                                                    <i class="bi bi-alarm me-1"></i>
                                                    Critical
                                                </div>
                                            <?php elseif ($is_current): ?>
                                                <div class="time-primary current">
                                                    <i class="bi bi-lightning-charge-fill text-warning me-1"></i>
                                                    Starts in <?php 
                                                    $minutes_until_start = max(0, round(($scheduled_start - $current_time) / 60));
                                                    if ($minutes_until_start >= 60) {
                                                        $hours = floor($minutes_until_start / 60);
                                                        $remaining_minutes = $minutes_until_start % 60;
                                                        echo $hours . 'h' . ($remaining_minutes > 0 ? ' ' . $remaining_minutes . 'm' : '');
                                                    } else {
                                                        echo $minutes_until_start . 'min';
                                                    }
                                                    ?>
                                                </div>
                                                <div class="time-secondary">
                                                    <i class="bi bi-stopwatch me-1"></i>
                                                    <?php echo $assignment['estimated_hours']; ?>h scheduled
                                                </div>
                                            <?php elseif ($assignment['assignment_status'] === 'Completed'): ?>
                                                <div class="time-primary completed">
                                                    <i class="bi bi-check-circle-fill text-success me-1"></i>
                                                    Completed
                                                    <?php if ($is_recently_completed): ?>
                                                        <span class="badge bg-success ms-2" style="font-size: 0.6rem;">Recent</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="time-secondary">
                                                    <?php
                                                    // Calculate performance vs estimate
                                                    $efficiency_ratio = $assignment['actual_hours'] / $assignment['estimated_hours'];
                                                    if ($efficiency_ratio < 0.8) {
                                                        echo '<i class="bi bi-speedometer2 text-success me-1"></i>Fast (' . round($efficiency_ratio * 100) . '%)';
                                                    } elseif ($efficiency_ratio > 1.2) {
                                                        echo '<i class="bi bi-hourglass-split text-warning me-1"></i>Delayed (' . round($efficiency_ratio * 100) . '%)';
                                                    } else {
                                                        echo '<i class="bi bi-check-circle text-primary me-1"></i>On Time';
                                                    }
                                                    ?>
                                                </div>
                                                <div class="time-tertiary">
                                                    <i class="bi bi-clock me-1"></i>
                                                    <?php echo round($assignment['actual_hours'], 1); ?>h actual
                                                </div>
                                        <?php else: ?>
                                                <div class="time-primary">
                                                    <i class="bi bi-calendar-event me-1"></i>
                                                    Starts in <?php 
                                                    $minutes_until_start = max(0, round(($scheduled_start - $current_time) / 60));
                                                    if ($minutes_until_start >= 60) {
                                                        $hours = floor($minutes_until_start / 60);
                                                        $remaining_minutes = $minutes_until_start % 60;
                                                        echo $hours . 'h' . ($remaining_minutes > 0 ? ' ' . $remaining_minutes . 'm' : '');
                                                    } else {
                                                        echo $minutes_until_start . 'min';
                                                    }
                                                    ?>
                                                </div>
                                                <div class="time-secondary">
                                                    <i class="bi bi-hourglass me-1"></i>
                                                    <?php echo $assignment['estimated_hours']; ?>h estimated
                                                </div>
                                        <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Schedule & Actual Column -->
                                    <td class="schedule-cell">
                                        <div class="schedule-content">
                                            <div class="schedule-line">
                                                <strong>Scheduled:</strong> <?php echo date('M j, H:i', strtotime($assignment['start_datetime'])); ?> - <?php echo date('M j, H:i', strtotime($assignment['end_datetime'])); ?> (<?php echo $assignment['estimated_hours']; ?>h)
                                            </div>
                                            <?php if ($assignment['actual_start_datetime'] && $assignment['actual_end_datetime']): ?>
                                                <div class="actual-line">
                                                    <strong>Actual:</strong> <?php echo date('M j, H:i', strtotime($assignment['actual_start_datetime'])); ?> - <?php echo date('M j, H:i', strtotime($assignment['actual_end_datetime'])); ?> (<?php echo round($assignment['actual_hours'], 1); ?>h)
                                        </div>
                                            <?php elseif ($assignment['actual_start_datetime']): ?>
                                                <div class="actual-line">
                                                    <strong>Actual:</strong> <?php echo date('M j, H:i', strtotime($assignment['actual_start_datetime'])); ?> - <span class="text-muted">In Progress</span>
                                            </div>
                                            <?php else: ?>
                                                <div class="actual-line text-muted">
                                                    <strong>Actual:</strong> Not started
                                            </div>
                                        <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Job Details Column -->
                                    <td class="job-details-cell">
                                        <div class="job-content">
                                            <div class="job-primary">
                                                <strong class="work-order-number">
                                                    <?php echo htmlspecialchars($assignment['work_order_number']); ?>
                                                </strong>
                                                <span class="customer-name">
                                                    • <?php echo htmlspecialchars($assignment['customer_name']); ?>
                                                </span>
                                                <?php
                                                $priority_class = match($assignment['priority']) {
                                                    'Urgent' => 'priority-urgent',
                                                    'High' => 'priority-high',
                                                    'Medium' => 'priority-medium',
                                                    'Low' => 'priority-low',
                                                    default => 'priority-medium'
                                                };
                                                ?>
                                                <span class="priority-badge-inline <?php echo $priority_class; ?>">
                                                    <?php echo htmlspecialchars($assignment['priority']); ?>
                                                </span>
                                            </div>
                                            <div class="job-secondary">
                                                <div class="vehicle-info">
                                                    <i class="bi bi-truck me-1"></i>
                                                    <?php echo htmlspecialchars($assignment['unit_number'] . ' - ' . $assignment['year'] . ' ' . $assignment['make'] . ' ' . $assignment['model']); ?>
                                                </div>
                                                <div class="repair-type">
                                                    <i class="bi bi-wrench me-1"></i>
                                                    <?php echo htmlspecialchars($assignment['repair_name']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Assignment Column -->
                                    <td class="assignment-cell">
                                        <div class="assignment-content">
                                            <div class="mechanic-name">
                                                <i class="bi bi-person-badge me-1"></i>
                                                <?php echo htmlspecialchars($assignment['mechanic_name']); ?>
                                            </div>
                                            <div class="bay-assignment">
                                        <?php if ($assignment['bay_number']): ?>
                                                    <i class="bi bi-geo-alt me-1"></i>
                                            Bay <?php echo htmlspecialchars($assignment['bay_number']); ?>
                                        <?php else: ?>
                                                    <i class="bi bi-question-circle me-1"></i>
                                                    <span class="text-muted">No Bay Assigned</span>
                                        <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Parts Status Column -->
                                    <td class="parts-cell">
                                        <div class="parts-content">
                                            <?php 
                                            $total_requested_parts = $assignment['pending_parts_count'] + $assignment['approved_parts_count'] + $assignment['rejected_parts_count'];
                                            $has_predefined_parts = $assignment['predefined_parts_count'] > 0;
                                            
                                            // Start with predefined parts if they exist
                                            if ($has_predefined_parts): 
                                            ?>
                                                <div class="parts-status-list">
                                                    <div class="parts-status-item mb-1">
                                                        <span class="badge bg-info parts-hover-badge" 
                                                              data-bs-toggle="tooltip" 
                                                              data-bs-placement="top" 
                                                              data-bs-html="true"
                                                              title="<?php 
                                                                if ($assignment['predefined_parts_details']) {
                                                                    $parts = explode('|', $assignment['predefined_parts_details']);
                                                                    echo '<strong>Standard Parts Required:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                }
                                                              ?>">
                                                            <i class="bi bi-tools me-1"></i>
                                                            <strong><?php echo $assignment['predefined_parts_count']; ?></strong> Standard Parts
                                                        </span>
                                                    </div>
                                                
                                                    <?php // Then show requested parts if any
                                                    if ($assignment['pending_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-warning text-dark parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['pending_parts_details']) {
                                                                        $parts = explode('|', $assignment['pending_parts_details']);
                                                                        echo '<strong>Additional Parts Pending:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-hourglass-split me-1"></i>
                                                                <strong><?php echo $assignment['pending_parts_count']; ?></strong> Pending
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if ($assignment['approved_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-success parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['approved_parts_details']) {
                                                                        $parts = explode('|', $assignment['approved_parts_details']);
                                                                        echo '<strong>Additional Parts Ready:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-check-circle-fill me-1"></i>
                                                                <strong><?php echo $assignment['approved_parts_count']; ?></strong> Ready
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($assignment['rejected_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-danger parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['rejected_parts_details']) {
                                                                        $parts = explode('|', $assignment['rejected_parts_details']);
                                                                        echo '<strong>Additional Parts Denied:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-x-octagon me-1"></i>
                                                                <strong><?php echo $assignment['rejected_parts_count']; ?></strong> Denied
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            
                                            <?php elseif ($total_requested_parts > 0): // No predefined parts, but has requested parts ?>
                                                <div class="parts-status-list">
                                                    <?php if ($assignment['pending_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-warning text-dark parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['pending_parts_details']) {
                                                                        $parts = explode('|', $assignment['pending_parts_details']);
                                                                        echo '<strong>Pending Parts:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-hourglass-split me-1"></i>
                                                                <strong><?php echo $assignment['pending_parts_count']; ?></strong> Pending
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($assignment['approved_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-success parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['approved_parts_details']) {
                                                                        $parts = explode('|', $assignment['approved_parts_details']);
                                                                        echo '<strong>Ready Parts:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-check-circle-fill me-1"></i>
                                                                <strong><?php echo $assignment['approved_parts_count']; ?></strong> Ready
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($assignment['rejected_parts_count'] > 0): ?>
                                                        <div class="parts-status-item mb-1">
                                                            <span class="badge bg-danger parts-hover-badge" 
                                                                  data-bs-toggle="tooltip" 
                                                                  data-bs-placement="top" 
                                                                  data-bs-html="true"
                                                                  title="<?php 
                                                                    if ($assignment['rejected_parts_details']) {
                                                                        $parts = explode('|', $assignment['rejected_parts_details']);
                                                                        echo '<strong>Denied Parts:</strong><br/>' . implode('<br/>', array_map('htmlspecialchars', $parts));
                                                                    }
                                                                  ?>">
                                                                <i class="bi bi-x-octagon me-1"></i>
                                                                <strong><?php echo $assignment['rejected_parts_count']; ?></strong> Denied
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: // No predefined parts and no requested parts ?>
                                                <div class="no-parts-requested">
                                                    <span class="text-muted">
                                                        <i class="bi bi-dash-circle me-1"></i>
                                                        No Parts Required
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <!-- Actions Column -->
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <?php if (in_array($_SESSION['role'], ['admin', 'manager'])): ?>
                                                <a href="work_order_view.php?id=<?php echo $assignment['work_order_id']; ?>" 
                                                   class="btn btn-enterprise btn-view" 
                                                   title="View Work Order (Full Access)" 
                                                   target="_blank">
                                            <?php else: ?>
                                            <a href="work_order_view.php?id=<?php echo $assignment['work_order_id']; ?>&source=perform_repair" 
                                               class="btn btn-enterprise btn-view" 
                                                   title="View Work Order (Read-Only)" 
                                               target="_blank">
                                            <?php endif; ?>
                                                <i class="bi bi-eye"></i>
                                                <span class="btn-text">View</span>
                                            </a>
                                            <?php if ($assignment['assignment_status'] === 'Pending'): ?>
                                                <button type="button" 
                                                        class="btn btn-enterprise btn-start <?php echo $is_overdue ? 'btn-urgent' : ($is_current ? 'btn-current' : ''); ?>"
                                                        onclick="startWork(<?php echo $assignment['assignment_id']; ?>)"
                                                        title="<?php echo $is_overdue ? 'Start Overdue Task' : ($is_current ? 'Start Current Task' : 'Start Work'); ?>">
                                                    <i class="bi bi-play-fill"></i>
                                                    <span class="btn-text"><?php echo $is_overdue ? 'START' : ($is_current ? 'START' : 'Start'); ?></span>
                                                </button>
                                            <?php elseif ($assignment['assignment_status'] === 'In Progress'): ?>
                                                <button type="button" 
                                                        class="btn btn-enterprise btn-work"
                                                        onclick="showWorkModal(<?php echo $assignment['assignment_id']; ?>, '<?php echo htmlspecialchars($assignment['repair_name']); ?>', '<?php echo htmlspecialchars($assignment['work_order_number']); ?>', 'In Progress')"
                                                        title="Work Actions">
                                                    <i class="bi bi-tools"></i>
                                                    <span class="btn-text">Work</span>
                                                </button>
                                            <?php elseif ($assignment['assignment_status'] === 'Paused'): ?>
                                                <button type="button" 
                                                        class="btn btn-warning btn-work"
                                                        onclick="showWorkModal(<?php echo $assignment['assignment_id']; ?>, '<?php echo htmlspecialchars($assignment['repair_name']); ?>', '<?php echo htmlspecialchars($assignment['work_order_number']); ?>', 'Paused')"
                                                        title="Work Actions - Paused">
                                                    <i class="bi bi-pause-circle"></i>
                                                    <span class="btn-text">Paused</span>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div>
                        Rows per page: 
                        <select class="form-select form-select-sm d-inline-block w-auto" id="perPage" onchange="window.location.href='?page=1&per_page=' + this.value<?php echo $show_specific_mechanic ? '&mechanic_id=' . $mechanic_id : ''; ?><?php echo $status !== 'Pending' ? '&status=' . urlencode($status) : ''; ?>">
                            <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10</option>
                            <option value="25" <?php echo $per_page == 25 ? 'selected' : ''; ?>>25</option>
                            <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50</option>
                            <option value="100" <?php echo $per_page == 100 ? 'selected' : ''; ?>>100</option>
                        </select>
                                                    </div>
                    <div>
                        <?php 
                        $start = ($page - 1) * $per_page + 1;
                        $end = min($start + $per_page - 1, $total_count);
                        echo "$start-$end of $total_count";
                        
                        // Build query parameters for pagination links
                        $query_params = $_GET;
                        
                        // Function to build URL with all current parameters
                        function buildPaginationUrl($page_num, $query_params) {
                            $query_params['page'] = $page_num;
                            return '?' . http_build_query($query_params);
                        }
                        ?>
                        <button class="btn btn-sm btn-outline-secondary ms-2" 
                                <?php echo $page <= 1 ? 'disabled' : ''; ?>
                                onclick="window.location.href='<?php echo buildPaginationUrl($page - 1, $query_params); ?>'">
                            <i class="bi bi-chevron-left"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-secondary"
                                <?php echo $page >= $total_pages ? 'disabled' : ''; ?>
                                onclick="window.location.href='<?php echo buildPaginationUrl($page + 1, $query_params); ?>'">
                            <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>
                </div>
                <!-- End Pagination -->
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="assets/js/perform_repair.js"></script>
    
    <!-- Mechanic Notification Center - Floating button -->
    <?php if (isset($mechanic_id)): ?>
    <div class="mechanic-notification-center">
        <button class="btn-notification-toggle" id="notificationToggle" title="Mechanic Tasks">
            <i class="bi bi-bell"></i>
            <?php if ($task_dashboard_data && $task_dashboard_data['badge_count'] > 0): ?>
                <span class="notification-badge"><?php echo $task_dashboard_data['badge_count']; ?></span>
            <?php endif; ?>
        </button>
        <div class="notification-panel" id="notificationPanel">
            <div class="notification-header">
                <h5>Task Dashboard: <?php echo htmlspecialchars($mechanic['name'] ?? 'Mechanic'); ?></h5>
                <button class="btn-close-notification" id="closeNotification">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <div class="notification-body">
                <div class="notification-section">
                    <h6><i class="bi bi-play-circle-fill text-primary me-1"></i> Current Tasks</h6>
                    <?php if ($task_dashboard_data && !empty($task_dashboard_data['current_tasks'])): ?>
                        <?php foreach ($task_dashboard_data['current_tasks'] as $current): ?>
                            <div class="notification-card current-task">
                                <div class="notification-title"><?php echo htmlspecialchars($current['repair_name']); ?> - <?php echo htmlspecialchars($current['work_order_number']); ?></div>
                                <div class="notification-details">
                                    <span class="notification-info">Started at <?php echo $current['actual_start_datetime'] ? date('g:i A', strtotime($current['actual_start_datetime'])) : 'Not started'; ?></span>
                                    <span class="notification-progress"><?php echo round($current['progress_percentage']); ?>% Complete</span>
                                </div>
                                <div class="notification-progress-bar">
                                    <div class="progress-bar-inner" style="width: <?php echo round($current['progress_percentage']); ?>%;"></div>
                                </div>
                                <?php if ($current['estimated_completion']): ?>
                                    <div class="notification-time">Est. completion: <?php echo date('g:i A', strtotime($current['estimated_completion'])); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="notification-card current-task">
                            <div class="notification-title">No Current Tasks</div>
                            <div class="notification-details">
                                <span class="notification-info">No work in progress</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="notification-section">
                    <h6><i class="bi bi-calendar-check text-success me-1"></i> Up Next</h6>
                    <?php if ($task_dashboard_data && !empty($task_dashboard_data['up_next_tasks'])): ?>
                        <?php foreach ($task_dashboard_data['up_next_tasks'] as $up_next): ?>
                            <div class="notification-card">
                                <div class="notification-title"><?php echo htmlspecialchars($up_next['repair_name']); ?> - <?php echo htmlspecialchars($up_next['work_order_number']); ?></div>
                                <div class="notification-details">
                                    <span class="notification-info">Scheduled for <?php echo date('g:i A', strtotime($up_next['start_datetime'])); ?></span>
                                    <span class="notification-duration">Est. <?php echo $up_next['estimated_hours']; ?>h</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="notification-card">
                            <div class="notification-title">No Upcoming Tasks</div>
                            <div class="notification-details">
                                <span class="notification-info">No tasks scheduled for today</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="notification-section">
                    <h6><i class="bi bi-clipboard-check text-info me-1"></i> Today's Summary</h6>
                    <div class="notification-summary">
                        <div class="summary-item">
                            <span class="summary-label">Tasks Completed:</span>
                            <span class="summary-value"><?php echo $task_dashboard_data ? $task_dashboard_data['summary_stats']['completed_today'] : 0; ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Tasks Remaining:</span>
                            <span class="summary-value"><?php echo $task_dashboard_data ? $task_dashboard_data['summary_stats']['remaining_today'] : 0; ?></span>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Hours Booked:</span>
                            <span class="summary-value"><?php echo $task_dashboard_data ? number_format($task_dashboard_data['summary_stats']['hours_booked_today'], 1) . 'h' : '0h'; ?></span>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Removed footer with Full Schedule link -->
        </div>
    </div>
    <?php endif; ?>
    
    <script>
        // Initialize Bootstrap tooltips for parts hover
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl, {
                    html: true,
                    delay: { show: 100, hide: 50 },
                    placement: 'top',
                    trigger: 'hover focus'
                });
            });
            
            // Initialize filter toggle
            const filterToggle = document.getElementById('filterToggle');
            const filterContent = document.getElementById('filterContent');
            const filterIcon = document.querySelector('.filter-icon');
            
            if (filterToggle && filterContent) {
                filterToggle.addEventListener('click', function() {
                    const isCollapsed = filterContent.classList.contains('show');
                    
                    if (isCollapsed) {
                        filterContent.classList.remove('show');
                        filterIcon.classList.remove('bi-chevron-up');
                        filterIcon.classList.add('bi-chevron-down');
                    } else {
                        filterContent.classList.add('show');
                        filterIcon.classList.remove('bi-chevron-down');
                        filterIcon.classList.add('bi-chevron-up');
                    }
                });
            }
            
            // Initialize mechanic notification center
            const notificationToggle = document.getElementById('notificationToggle');
            const notificationPanel = document.getElementById('notificationPanel');
            const closeNotification = document.getElementById('closeNotification');
            
            if (notificationToggle && notificationPanel) {
                // Prevent event bubbling issues
                let isClickingToggle = false;
                
                notificationToggle.addEventListener('click', function(event) {
                    event.stopPropagation();
                    isClickingToggle = true;
                    notificationPanel.classList.toggle('show');
                    notificationToggle.classList.toggle('active');
                    
                    // Reset flag after a short delay
                    setTimeout(() => {
                        isClickingToggle = false;
                    }, 100);
                });
                
                if (closeNotification) {
                    closeNotification.addEventListener('click', function(event) {
                        event.stopPropagation();
                        notificationPanel.classList.remove('show');
                        notificationToggle.classList.remove('active');
                    });
                }
                
                // Close notification panel when clicking outside
                document.addEventListener('click', function(event) {
                    // Don't close if we just clicked the toggle button
                    if (isClickingToggle) return;
                    
                    if (!notificationPanel.contains(event.target) && event.target !== notificationToggle) {
                        notificationPanel.classList.remove('show');
                        notificationToggle.classList.remove('active');
                    }
                });
            }
        });
    </script>

    <!-- Work Actions Modal -->
    <div class="modal fade" id="workActionsModal" tabindex="-1" aria-labelledby="workActionsModalLabel" aria-describedby="workActionsModalDescription">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="workActionsModalLabel">Work Actions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="workActionsModalDescription">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Repair Information</h6>
                            <p id="repairInfo"></p>
                        </div>
                        <div class="col-md-6">
                            <h6>Work Order</h6>
                            <p id="workOrderInfo"></p>
                        </div>
                    </div>
                    
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <button class="btn btn-primary w-100 mb-2" onclick="addRepairPerformed()" aria-label="Add repair performed details">
                                <i class="bi bi-tools" aria-hidden="true"></i> Add Repair Performed
                            </button>
                            <button class="btn btn-success w-100 mb-2" onclick="addPartsUsed()" aria-label="Add parts used to this repair">
                                <i class="bi bi-gear" aria-hidden="true"></i> Add Parts Used
                            </button>
                        </div>
                        <div class="col-md-6">
                            <button class="btn btn-warning w-100 mb-2" onclick="requestAdditionalParts()" aria-label="Request additional parts not in inventory list">
                                <i class="bi bi-plus-circle" aria-hidden="true"></i> Req. Additional Parts Not in Inventory List
                            </button>
                            <button class="btn btn-info w-100 mb-2" onclick="requestAdditionalRepair()" aria-label="Add note about additional repair item needed">
                                <i class="bi bi-tools" aria-hidden="true"></i> Additional Repair Item Needed
                            </button>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <button class="btn btn-danger w-100 mb-2" onclick="addSpecialNotes()" aria-label="Add special attention notes">
                                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Special Attention Notes
                            </button>
                        </div>
                    </div>
                    
                    <!-- Work Control Section -->
                    <div class="row mt-3">
                        <div class="col-12">
                            <h6 class="text-muted mb-3">Work Control</h6>
                        </div>
                    </div>
                    <div class="row">
                        <!-- Smart Switch Button (Left Side) -->
                        <div class="col-md-6">
                            <button class="btn btn-warning w-100 mb-2" onclick="pauseWork(currentAssignmentId)" aria-label="Pause current work" id="pauseWorkBtn">
                                <i class="bi bi-pause-circle" aria-hidden="true"></i> Pause Work
                            </button>
                            <button class="btn btn-success w-100 mb-2" onclick="resumeWork(currentAssignmentId)" aria-label="Resume paused work" id="resumeWorkBtn">
                                <i class="bi bi-play-circle" aria-hidden="true"></i> Resume Work
                            </button>
                        </div>
                        <!-- Complete Work Button (Right Side) -->
                        <div class="col-md-6">
                            <button class="btn btn-dark w-100 mb-2" onclick="endWork(currentAssignmentId)" aria-label="Mark work as complete">
                                <i class="bi bi-check-circle" aria-hidden="true"></i> Complete Work
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Parts Used Modal -->
    <div class="modal fade" id="partsUsedModal" tabindex="-1" aria-labelledby="partsUsedModalLabel" aria-describedby="partsUsedModalDescription">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="partsUsedModalLabel">Manage Parts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="partsUsedModalDescription">
                    <form id="partsUsedForm">
                        <input type="hidden" id="partsAssignmentId" name="assignment_id">
                        
                        <!-- Required Parts Section -->
                        <div class="mb-4">
                            <h6 class="border-bottom pb-2">Required Parts</h6>
                            <div id="requiredPartsList" class="mb-3">
                                <!-- Required parts will be loaded here -->
                                <div class="text-center py-3 text-muted">
                                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Loading required parts...
                                </div>
                            </div>
                        </div>

                        <!-- Additional Parts Section -->
                        <div class="mb-4">
                            <h6 class="border-bottom pb-2">Additional Parts</h6>
                            <div class="mb-3">
                                <div class="d-flex align-items-center mb-2">
                                    <input type="text" class="form-control me-2" id="partSearch" placeholder="Search by part name or number">
                                    <input type="number" class="form-control me-2" id="partQuantity" name="quantity" min="1" placeholder="Qty" style="max-width: 80px;">
                                    <button type="button" class="btn btn-primary text-white" style="width: 100px; font-size: 14px; padding: 6px 12px;" onclick="submitPartsUsed()" aria-label="Request part">Request</button>
                                </div>
                                <div id="partsList" class="mt-2" style="max-height: 200px; overflow-y: auto;"></div>
                            </div>
                            <div class="mb-3">
                                <input type="text" class="form-control" id="selectedPartName" readonly placeholder="Selected part will appear here">
                                <input type="hidden" id="selectedInventoryId" name="inventory_id">
                                <input type="hidden" id="unitPrice" name="unit_price">
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Part</th>
                                            <th>Quantity</th>
                                            <th>Stock</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="requestedPartsList">
                                        <!-- Requested parts will be added here dynamically -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" onclick="finishPartsSelection()" aria-label="Finish parts selection">Done</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Additional Parts Request Modal -->
    <div class="modal fade" id="additionalPartsModal" tabindex="-1" aria-labelledby="additionalPartsModalLabel" aria-describedby="additionalPartsModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="additionalPartsModalLabel">Request Additional Parts Not in Inventory List</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="additionalPartsModalDescription">
                    <form id="additionalPartsForm">
                        <input type="hidden" id="additionalAssignmentId" name="assignment_id">
                        <div class="mb-3">
                            <label for="partDescription" class="form-label">Part Description</label>
                            <input type="text" class="form-control" id="partDescription" name="part_description" required>
                        </div>
                        <div class="mb-3">
                            <label for="quantityNeeded" class="form-label">Quantity Needed</label>
                            <input type="number" class="form-control" id="quantityNeeded" name="quantity_needed" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label for="partJustification" class="form-label">Justification</label>
                            <textarea class="form-control" id="partJustification" name="justification" rows="3" required placeholder="Explain why this additional part is needed"></textarea>
                        </div>
                        <div class="alert alert-info" role="alert">
                            <i class="bi bi-info-circle" aria-hidden="true"></i> Non-stock part requests require manager approval before ordering. You'll be notified when parts arrive in inventory.
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" onclick="submitAdditionalPartsRequest()" aria-label="Submit parts request">Submit Request</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Additional Repair Item Modal -->
    <div class="modal fade" id="additionalRepairModal" tabindex="-1" aria-labelledby="additionalRepairModalLabel" aria-describedby="additionalRepairModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="additionalRepairModalLabel">Additional Repair Item Needed</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="additionalRepairModalDescription">
                    <form id="additionalRepairForm">
                        <input type="hidden" id="additionalRepairAssignmentId" name="assignment_id">
                        <div class="mb-3">
                            <label for="repairDescription" class="form-label">Additional Repair Notes</label>
                            <textarea class="form-control" id="repairDescription" name="repair_description" rows="4" required placeholder="Describe the additional repair item that is needed"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-info" onclick="submitAdditionalRepairRequest()" aria-label="Add repair note">Add Note</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Special Notes Modal -->
    <div class="modal fade" id="specialNotesModal" tabindex="-1" aria-labelledby="specialNotesModalLabel" aria-describedby="specialNotesModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="specialNotesModalLabel">Add Special Attention Notes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="specialNotesModalDescription">
                    <form id="specialNotesForm">
                        <input type="hidden" id="specialAssignmentId" name="assignment_id">
                        <div class="mb-3">
                            <label for="specialNotes" class="form-label">Special Attention Notes</label>
                            <textarea class="form-control" id="specialNotes" name="special_notes" rows="4" required placeholder="Enter any special attention notes or observations"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="submitSpecialNotes()" aria-label="Save special notes">Add Notes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Pause Work Modal -->
    <div class="modal fade" id="pauseWorkModal" tabindex="-1" aria-labelledby="pauseWorkModalLabel" aria-describedby="pauseWorkModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="pauseWorkModalLabel">Pause Work</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="pauseWorkModalDescription">
                    <form id="pauseWorkForm">
                        <input type="hidden" id="pauseAssignmentId" name="assignment_id">
                        <div class="mb-3">
                            <label for="pauseNotes" class="form-label">Reason for Pause (Optional)</label>
                            <textarea class="form-control" id="pauseNotes" name="pause_notes" rows="3" placeholder="Enter reason for pausing work (e.g., waiting for parts, lunch break, etc.)"></textarea>
                            <div class="form-text">Common reasons: Waiting for parts, lunch break, equipment issue, customer consultation</div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" onclick="submitPauseWork()" aria-label="Pause work">Pause Work</button>
                </div>
            </div>
        </div>
    </div>

    <!-- End Work Modal -->
    <div class="modal fade" id="endWorkModal" tabindex="-1" aria-labelledby="endWorkModalLabel" aria-describedby="endWorkModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="endWorkModalLabel">Complete Work</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="endWorkModalDescription">
                    <form id="endWorkForm">
                        <input type="hidden" id="endWorkAssignmentId" name="assignment_id">
                        <div class="alert alert-info">
                            <i class="bi bi-question-circle me-2"></i>
                            Are you sure you want to complete this repair item?
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-dark" onclick="submitEndWork()" aria-label="Complete this work item">Complete Work</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Repair Performed Modal -->
    <div class="modal fade" id="repairPerformedModal" tabindex="-1" aria-labelledby="repairPerformedModalLabel" aria-describedby="repairPerformedModalDescription">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="repairPerformedModalLabel">Add Repair Performed</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="repairPerformedModalDescription">
                    <form id="repairPerformedForm">
                        <input type="hidden" id="repairAssignmentId" name="assignment_id">
                        <div class="mb-3">
                            <label for="repairDescription" class="form-label">Repair Description</label>
                            <textarea class="form-control" id="repairDescription" name="repair_description" rows="4" required placeholder="Describe the repair work performed"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitRepairPerformed()" aria-label="Save repair details">Save Repair</button>
                </div>
            </div>
        </div>
    </div>

</body>
</html>