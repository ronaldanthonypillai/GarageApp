<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';

// If not logged in, redirect to login
if (!isset($_SESSION['user_id'])) {
    header('Location:login.php');
    exit;
}

require_once 'config/database.php';

// Get user's username and check if welcome message should be shown
$stmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$username = $stmt->fetchColumn();

// Get current hour in 24-hour format (0-23)
$currentHour = (int)date('H');

// Determine greeting based on time of day
if ($currentHour >= 5 && $currentHour < 12) {
    $greeting = 'Good morning';
} elseif ($currentHour >= 12 && $currentHour < 17) {
    $greeting = 'Good afternoon';
} elseif ($currentHour >= 17 && $currentHour < 22) {
    $greeting = 'Good evening';
} else {
    $greeting = 'Good night';
}

// For debugging - remove after confirming it works
error_log("Current Hour: " . $currentHour . " | Greeting: " . $greeting);

// Fetch quick statistics
$stats = [
    'vehicles' => $conn->query("SELECT COUNT(*) FROM vehicles")->fetchColumn(),
    'work_orders' => $conn->query("SELECT COUNT(*) FROM work_orders")->fetchColumn(),
    'invoices' => $conn->query("SELECT COUNT(*) FROM invoices")->fetchColumn(),
    'customers' => $conn->query("SELECT COUNT(*) FROM customers")->fetchColumn(),
    'parts' => $conn->query("SELECT COUNT(*) FROM inventory")->fetchColumn(),
    'defects' => $conn->query("SELECT COUNT(*) FROM defects")->fetchColumn()
];

// Fetch work order status distribution
$stmt = $conn->prepare("
    SELECT 
        status, 
        COUNT(*) as count 
    FROM work_orders 
    GROUP BY status
");
$stmt->execute();
$work_order_status_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch open defects count
$open_defects = $conn->query("SELECT COUNT(*) FROM defects WHERE status = 'Open'")->fetchColumn();

// Fetch defect status distribution
$stmt = $conn->prepare("
    SELECT 
        status, 
        COUNT(*) as count 
    FROM defects 
    GROUP BY status
");
$stmt->execute();
$defect_status_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch bay status
$stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN EXISTS (
                SELECT 1 FROM mechanic_assignments 
                WHERE bay_id = rb.bay_id 
                AND status = 'In Progress'
            ) THEN 'In Use'
            ELSE rb.status
        END as effective_status,
        COUNT(*) as count
    FROM repair_bays rb
    GROUP BY effective_status
");
$stmt->execute();
$bay_status_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch available bays count
$available_bays = isset($bay_status_counts['Available']) ? $bay_status_counts['Available'] : 0;
$total_bays = $conn->query("SELECT COUNT(*) FROM repair_bays")->fetchColumn();

// Fetch mechanic status
$stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN EXISTS (
                SELECT 1 FROM mechanic_assignments 
                WHERE mechanic_id = m.mechanic_id 
                AND status = 'In Progress'
            ) THEN 'Working'
            ELSE m.status
        END as effective_status,
        COUNT(*) as count
    FROM mechanics m
    GROUP BY effective_status
");
$stmt->execute();
$mechanic_status_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch available mechanics count
$available_mechanics = isset($mechanic_status_counts['Available']) ? $mechanic_status_counts['Available'] : 0;
$total_mechanics = $conn->query("SELECT COUNT(*) FROM mechanics")->fetchColumn();

// Fetch recent work orders
$stmt = $conn->prepare("
    SELECT 
        wo.*,
        v.make,
        v.model,
        v.year,
        v.unit_number,
        v.vin,
        c.name as customer_name,
        c.phone as customer_phone,
        (SELECT COUNT(*) FROM defects d WHERE d.work_order_id = wo.work_order_id) as defect_count,
        (SELECT COUNT(*) FROM work_order_repair_items wori WHERE wori.work_order_id = wo.work_order_id) as repair_item_count
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    ORDER BY wo.created_at DESC
    LIMIT 5
");
$stmt->execute();
$recent_work_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent invoices
$stmt = $conn->prepare("
    SELECT 
        i.*,
        v.make,
        v.model,
        v.year,
        v.unit_number,
        c.name as customer_name,
        c.phone as customer_phone,
        wo.work_order_number
    FROM invoices i
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    ORDER BY i.created_at DESC
    LIMIT 5
");
$stmt->execute();
$recent_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ------------- DASHBOARD CHARTS DATA -------------

// 1. Work Orders Trend (last 14 days)
$work_orders_trend_query = "
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m-%d') as date,
        COUNT(*) as count,
        status
    FROM work_orders
    WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 14 DAY)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d'), status
    ORDER BY date
";
$stmt = $conn->prepare($work_orders_trend_query);
$stmt->execute();
$work_orders_trend_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process data for chart
$work_orders_dates = [];
$work_orders_counts = [
    'Open' => [],
    'In Progress' => [],
    'Completed' => [],
    'total' => []
];
$date_totals = [];

// Initialize data structure
for ($i = 13; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $work_orders_dates[] = date('M d', strtotime($date));
    $date_totals[$date] = 0;
    
    $work_orders_counts['Open'][$date] = 0;
    $work_orders_counts['In Progress'][$date] = 0;
    $work_orders_counts['Completed'][$date] = 0;
}

// Fill in actual data
foreach ($work_orders_trend_data as $item) {
    $date = $item['date'];
    $status = $item['status'];
    $count = (int)$item['count'];
    
    if (isset($work_orders_counts[$status][$date])) {
        $work_orders_counts[$status][$date] = $count;
    }
    $date_totals[$date] += $count;
}

// Convert to arrays for ApexCharts
$work_orders_series = [
    ['name' => 'Open', 'data' => array_values($work_orders_counts['Open'])],
    ['name' => 'In Progress', 'data' => array_values($work_orders_counts['In Progress'])],
    ['name' => 'Completed', 'data' => array_values($work_orders_counts['Completed'])]
];

// 2. Inventory Movement Data (last 14 days)
$inventory_movement_query = "
    SELECT 
        DATE_FORMAT(transaction_date, '%Y-%m-%d') as date,
        transaction_type,
        SUM(quantity) as quantity
    FROM inventory_transactions
    WHERE transaction_date >= DATE_SUB(CURRENT_DATE, INTERVAL 14 DAY)
    GROUP BY DATE_FORMAT(transaction_date, '%Y-%m-%d'), transaction_type
    ORDER BY date
";
$stmt = $conn->prepare($inventory_movement_query);
$stmt->execute();
$inventory_movement_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process inventory data
$inventory_dates = [];
$inventory_in = [];
$inventory_out = [];

// Initialize data structure
for ($i = 13; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $inventory_dates[] = date('M d', strtotime($date));
    $inventory_in[$date] = 0;
    $inventory_out[$date] = 0;
}

// Fill in actual data
foreach ($inventory_movement_data as $item) {
    $date = $item['date'];
    $type = $item['transaction_type'];
    $quantity = (int)$item['quantity'];
    
    if ($type === 'in' && isset($inventory_in[$date])) {
        $inventory_in[$date] = $quantity;
    } elseif ($type === 'out' && isset($inventory_out[$date])) {
        $inventory_out[$date] = $quantity;
    }
}

// 3. Mechanic Utilization Data
$mechanic_utilization_query = "
    SELECT 
        m.mechanic_id,
        m.name as mechanic_name,
        COUNT(ma.assignment_id) as total_assignments,
        SUM(CASE WHEN ma.status = 'Completed' THEN 1 ELSE 0 END) as completed_assignments,
        AVG(CASE 
            WHEN ma.actual_start_datetime IS NOT NULL AND ma.actual_end_datetime IS NOT NULL 
            THEN TIMESTAMPDIFF(MINUTE, ma.actual_start_datetime, ma.actual_end_datetime) / 60.0
            ELSE NULL
        END) as avg_completion_hours
    FROM mechanics m
    LEFT JOIN mechanic_assignments ma ON m.mechanic_id = ma.mechanic_id
    GROUP BY m.mechanic_id, m.name
    ORDER BY total_assignments DESC
    LIMIT 10
";
$stmt = $conn->prepare($mechanic_utilization_query);
$stmt->execute();
$mechanic_utilization_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process mechanic utilization data
$mechanic_names = [];
$mechanic_assignment_counts = [];
$mechanic_completion_rates = [];

if (!empty($mechanic_utilization_data)) {
    foreach ($mechanic_utilization_data as $item) {
        $mechanic_names[] = substr($item['mechanic_name'], 0, 10) . (strlen($item['mechanic_name']) > 10 ? '.' : '');
        $mechanic_assignment_counts[] = (int)$item['total_assignments'];
        
        $completion_rate = $item['total_assignments'] > 0 
            ? ($item['completed_assignments'] / $item['total_assignments']) * 100 
            : 0;
        $mechanic_completion_rates[] = round($completion_rate);
    }
} else {
    // If no data, add placeholder for at least one mechanic
    $query = "SELECT name FROM mechanics LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($mechanic) {
        $mechanic_names[] = substr($mechanic['name'], 0, 10) . (strlen($mechanic['name']) > 10 ? '.' : '');
        $mechanic_assignment_counts[] = 0;
        $mechanic_completion_rates[] = 0;
    } else {
        // No mechanics at all
        $mechanic_names[] = 'No Data';
        $mechanic_assignment_counts[] = 0;
        $mechanic_completion_rates[] = 0;
    }
}

// 4. Overall Garage Performance Index
// Calculate the Garage Health Index based on multiple factors

// Factor 1: Bay Utilization Score (optimal is 70-85%)
$bay_utilization = $total_bays > 0 ? 100 - (($available_bays / $total_bays) * 100) : 0;
$bay_score = 0;
if ($bay_utilization >= 70 && $bay_utilization <= 85) {
    $bay_score = 100; // Optimal utilization
} elseif ($bay_utilization > 85 && $bay_utilization <= 95) {
    $bay_score = 80; // Slightly overutilized
} elseif ($bay_utilization >= 60 && $bay_utilization < 70) {
    $bay_score = 80; // Slightly underutilized
} elseif ($bay_utilization > 95) {
    $bay_score = 60; // Overutilized
} elseif ($bay_utilization < 60 && $bay_utilization >= 40) {
    $bay_score = 60; // Underutilized
} else {
    $bay_score = 40; // Severely underutilized
}

// Factor 2: Mechanic Utilization Score
$mechanic_utilization = $total_mechanics > 0 ? 100 - (($available_mechanics / $total_mechanics) * 100) : 0;
$mechanic_score = 0;
if ($mechanic_utilization >= 70 && $mechanic_utilization <= 90) {
    $mechanic_score = 100; // Optimal utilization
} elseif ($mechanic_utilization > 90 && $mechanic_utilization <= 95) {
    $mechanic_score = 80; // Slightly overutilized
} elseif ($mechanic_utilization >= 60 && $mechanic_utilization < 70) {
    $mechanic_score = 80; // Slightly underutilized
} elseif ($mechanic_utilization > 95) {
    $mechanic_score = 60; // Overutilized
} elseif ($mechanic_utilization < 60 && $mechanic_utilization >= 40) {
    $mechanic_score = 60; // Underutilized
} else {
    $mechanic_score = 40; // Severely underutilized
}

// Factor 3: Work Order Status Score
$wo_completion_rate = 0;
if ($total_work_orders > 0) {
    $wo_completion_rate = isset($work_order_status_counts['Completed']) 
        ? ($work_order_status_counts['Completed'] / $total_work_orders) * 100 
        : 0;
}
$wo_score = 0;
if ($wo_completion_rate >= 80) {
    $wo_score = 100; // Excellent completion rate
} elseif ($wo_completion_rate >= 70) {
    $wo_score = 90; // Very good
} elseif ($wo_completion_rate >= 60) {
    $wo_score = 80; // Good
} elseif ($wo_completion_rate >= 50) {
    $wo_score = 70; // Acceptable
} elseif ($wo_completion_rate >= 40) {
    $wo_score = 60; // Needs improvement
} elseif ($wo_completion_rate >= 30) {
    $wo_score = 50; // Concerning
} else {
    $wo_score = 40; // Poor
}

// Factor 4: Inventory Health Score
$inventory_score = 0;
$optimal_inventory_percent = $total_inventory_items > 0 
    ? ($optimal_stock_items / $total_inventory_items) * 100 
    : 0;

if ($optimal_inventory_percent >= 80) {
    $inventory_score = 100; // Excellent inventory health
} elseif ($optimal_inventory_percent >= 70) {
    $inventory_score = 90; // Very good
} elseif ($optimal_inventory_percent >= 60) {
    $inventory_score = 80; // Good
} elseif ($optimal_inventory_percent >= 50) {
    $inventory_score = 70; // Acceptable
} elseif ($optimal_inventory_percent >= 40) {
    $inventory_score = 60; // Needs improvement
} else {
    $inventory_score = 50; // Poor
}

// Factor 5: Financial Health Score - based on invoice health
$invoice_health = $total_invoices > 0 ? ($paid_invoices / $total_invoices) * 100 : 100;
$financial_score = 0;
if ($invoice_health >= 90) {
    $financial_score = 100; // Excellent financial health
} elseif ($invoice_health >= 80) {
    $financial_score = 90; // Very good
} elseif ($invoice_health >= 70) {
    $financial_score = 80; // Good
} elseif ($invoice_health >= 60) {
    $financial_score = 70; // Acceptable
} elseif ($invoice_health >= 50) {
    $financial_score = 60; // Needs improvement
} else {
    $financial_score = 50; // Poor
}

// Calculate the overall garage health index (weighted average)
$weights = [
    'bay' => 0.2,
    'mechanic' => 0.2,
    'work_order' => 0.25,
    'inventory' => 0.15,
    'financial' => 0.2
];

$garage_health_index = round(
    ($bay_score * $weights['bay']) +
    ($mechanic_score * $weights['mechanic']) +
    ($wo_score * $weights['work_order']) +
    ($inventory_score * $weights['inventory']) +
    ($financial_score * $weights['financial'])
);

// Get historical garage health data for the trend (simplified mock data)
// In a real implementation, this would come from saved historical calculations
$health_trend = [];
$current_date = date('Y-m-d');
$health_variance = [5, -3, 2, 4, -2, 1, 3, -1, 2, -4, 3, 5, -2, 1];
$trend_days = 14;

for ($i = $trend_days; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    
    // Generate a somewhat realistic trend based on current value with some variance
    $variance_idx = $i % count($health_variance);
    $historical_value = max(40, min(100, $garage_health_index + $health_variance[$variance_idx]));
    
    $health_trend[] = [
        'x' => $date,
        'y' => $historical_value
    ];
}

// Add current value
$health_trend[] = [
    'x' => $current_date,
    'y' => $garage_health_index
];

// Determine health level description and color
$health_level = "";
$health_color = "";
if ($garage_health_index >= 90) {
    $health_level = "Excellent";
    $health_color = "#0f6848"; // darker green for better contrast
} elseif ($garage_health_index >= 75) {
    $health_level = "Good";
    $health_color = "#0b5ed7"; // darker blue for better contrast
} elseif ($garage_health_index >= 60) {
    $health_level = "Satisfactory";
    $health_color = "#9B6D11"; // darker amber for better contrast
} elseif ($garage_health_index >= 40) {
    $health_level = "Needs Attention";
    $health_color = "#da6607"; // darker orange for better contrast
} else {
    $health_level = "Critical";
    $health_color = "#c42f3b"; // darker red for better contrast
}

// ------------- END DASHBOARD CHARTS DATA -------------

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diesel Garage Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/apexcharts@3.35.0/dist/apexcharts.css" rel="stylesheet">
    <link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid px-4 py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0">Dashboard Overview</h2>
            <div class="d-flex align-items-center">
                <div class="time-display px-3 py-2 bg-light rounded-pill d-flex align-items-center">
                    <i class="bi bi-geo-alt text-primary me-2"></i>
                    <div>
                        <span class="fw-semibold">Toronto</span>
                        <span class="mx-1">·</span>
                        <span>
                            <?php 
                                $toronto_time = new DateTime('now', new DateTimeZone('America/Toronto'));
                                echo $toronto_time->format('g:i A'); 
                            ?>
                        </span>
                    </div>
                </div>
                <button class="btn btn-sm btn-outline-secondary ms-2 rounded-circle" onclick="location.reload()" title="Refresh Dashboard">
                    <i class="bi bi-arrow-clockwise"></i>
                </button>
            </div>
        </div>

        <!-- Welcome Message - Only shown on first login of session -->
        <?php if (!isset($_SESSION['welcome_shown'])): ?>
        <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="bi bi-person-check fs-4 me-2"></i>
                <div>
                    <strong><span id="timeBasedGreeting"></span>, <?php echo htmlspecialchars($username); ?>!</strong>
                    <p class="mb-0">Welcome back! Here's what's happening today.</p>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" onclick="markWelcomeShown()"></button>
        </div>
        <?php 
        // Mark welcome message as shown
        $_SESSION['welcome_shown'] = true;
        endif; 
        ?>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-primary bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Customers</div>
                                <div class="stat-value"><?php echo $stats['customers']; ?></div>
                            </div>
                            <i class="bi bi-people fs-1 opacity-50"></i>
                        </div>
                        <a href="customers.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-success bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Vehicles</div>
                                <div class="stat-value"><?php echo $stats['vehicles']; ?></div>
                            </div>
                            <i class="bi bi-truck fs-1 opacity-50"></i>
                        </div>
                        <a href="vehicles.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-info bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Inventory</div>
                                <div class="stat-value"><?php echo $stats['parts']; ?></div>
                            </div>
                            <i class="bi bi-box-seam fs-1 opacity-50"></i>
                        </div>
                        <a href="inventory.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-warning bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Defects</div>
                                <div class="stat-value"><?php echo $stats['defects']; ?></div>
                            </div>
                            <i class="bi bi-exclamation-triangle fs-1 opacity-50"></i>
                        </div>
                        <a href="defects.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-danger bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Work Orders</div>
                                <div class="stat-value"><?php echo $stats['work_orders']; ?></div>
                            </div>
                            <i class="bi bi-clipboard-check fs-1 opacity-50"></i>
                        </div>
                        <a href="work_orders.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-dark bg-gradient text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <div class="stat-label">Invoices</div>
                                <div class="stat-value"><?php echo $stats['invoices']; ?></div>
                            </div>
                            <i class="bi bi-receipt fs-1 opacity-50"></i>
                        </div>
                        <a href="invoices.php" class="text-white text-decoration-none">View Details →</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Quick Actions -->
            <div class="col-md-2 quick-actions-container">
                <div class="card dashboard-card h-100">
                    <div class="card-header bg-white">
                        <h5 class="card-title mb-0">Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="customer_add.php" class="quick-action-btn btn btn-primary">
                                <i class="bi bi-person-plus"></i>
                                <span>Add Customer</span>
                            </a>
                            <a href="mechanic_add.php" class="quick-action-btn btn" style="background-color: #9c27b0; color: white;">
                                <i class="bi bi-person-badge"></i>
                                <span>Add Mechanic</span>
                            </a>
                            <a href="vehicle_type_add.php" class="quick-action-btn btn" style="background-color: #e83e8c; color: white;">
                                <i class="bi bi-truck-flatbed"></i>
                                <span>Add Vehicle Type</span>
                            </a>
                            <a href="vehicle_add.php" class="quick-action-btn btn btn-success">
                                <i class="bi bi-truck"></i>
                                <span>Add Vehicle</span>
                            </a>
                            <a href="inventory_add.php" class="quick-action-btn btn btn-info text-white">
                                <i class="bi bi-box-seam"></i>
                                <span>Add Inventory</span>
                            </a>
                            <a href="defects.php" class="quick-action-btn btn btn-warning text-white">
                                <i class="bi bi-exclamation-triangle"></i>
                                <span>Report Defect</span>
                            </a>
                            <a href="bays.php" class="quick-action-btn btn" style="background-color: #6f42c1; color: white;">
                                <i class="bi bi-tools"></i>
                                <span>Add Bays</span>
                            </a>
                            <a href="repair_item_add.php" class="quick-action-btn btn" style="background-color: #4CAF50; color: white;">
                                <i class="bi bi-wrench"></i>
                                <span>Add Repair Item</span>
                            </a>
                            <a href="work_order_add.php" class="quick-action-btn btn" style="background-color: #dc3545; color: white;">
                                <i class="bi bi-plus-circle"></i>
                                <span>New Work Order</span>
                            </a>
                            <a href="invoice_add.php" class="quick-action-btn btn" style="background-color: #212529; color: white;">
                                <i class="bi bi-file-earmark-text"></i>
                                <span>New Invoice</span>
                            </a>
                        </div>
                        
                        <!-- Important Alerts Section -->
                        <div class="mt-4">
                            <h6 class="mb-3 border-bottom pb-2" style="font-weight: 600;"><i class="bi bi-bell-fill me-2 text-danger"></i>Important Alerts</h6>
                            <div id="alertsCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5000">
                                <div class="carousel-inner">
                                    <!-- Low Inventory Alert - based on inventory table -->
                                    <div class="carousel-item active">
                                        <div class="alert alert-warning py-2 px-3 mb-0" role="alert">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                                                <small class="fw-bold">
                                                    <?php
                                                    $low_stock_query = "SELECT part_name_number, current_stock, min_reorder_point FROM inventory WHERE current_stock <= min_reorder_point AND current_stock > 0 ORDER BY (current_stock/min_reorder_point) ASC LIMIT 1";
                                                    $low_stock = $conn->query($low_stock_query)->fetch(PDO::FETCH_ASSOC);
                                                    if ($low_stock) {
                                                        echo htmlspecialchars($low_stock['part_name_number']) . " stock critical: " . $low_stock['current_stock'] . " remaining";
                                                    } else {
                                                        echo "All inventory items at adequate stock levels";
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Overdue Work Order Alert - based on work_orders table -->
                                    <div class="carousel-item">
                                        <div class="alert alert-danger py-2 px-3 mb-0" role="alert">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-clock-history me-2"></i>
                                                <small class="fw-bold">
                                                    <?php
                                                    $overdue_query = "SELECT work_order_number, DATEDIFF(CURRENT_DATE, estimated_completion) as days_overdue 
                                                                     FROM work_orders 
                                                                     WHERE status IN ('Open', 'In Progress') 
                                                                     AND estimated_completion < CURRENT_DATE 
                                                                     ORDER BY days_overdue DESC LIMIT 1";
                                                    $overdue = $conn->query($overdue_query)->fetch(PDO::FETCH_ASSOC);
                                                    if ($overdue) {
                                                        echo "Work Order #" . htmlspecialchars($overdue['work_order_number']) . " past due by " . $overdue['days_overdue'] . " days";
                                                    } else {
                                                        echo "No overdue work orders";
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Open Defects Alert - based on defects table -->
                                    <div class="carousel-item">
                                        <div class="alert alert-info py-2 px-3 mb-0" role="alert">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-exclamation-diamond me-2"></i>
                                                <small class="fw-bold">
                                                    <?php
                                                    $defects_query = "SELECT COUNT(*) as count FROM defects WHERE status = 'Open'";
                                                    $open_defects_count = $conn->query($defects_query)->fetchColumn();
                                                    if ($open_defects_count > 0) {
                                                        echo $open_defects_count . " open defect" . ($open_defects_count > 1 ? "s" : "") . " require attention";
                                                    } else {
                                                        echo "No open defects at this time";
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Mechanic Assignment Alert - based on mechanic_assignments table -->
                                    <div class="carousel-item">
                                        <div class="alert alert-primary py-2 px-3 mb-0" role="alert">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-person-badge me-2"></i>
                                                <small class="fw-bold">
                                                    <?php
                                                    $assignment_query = "SELECT m.name, COUNT(a.assignment_id) as assignments 
                                                                      FROM mechanics m 
                                                                      LEFT JOIN mechanic_assignments a ON m.mechanic_id = a.mechanic_id 
                                                                      WHERE a.status = 'Scheduled' AND a.start_datetime BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 2 HOUR)
                                                                      GROUP BY m.mechanic_id 
                                                                      ORDER BY assignments DESC LIMIT 1";
                                                    $upcoming = $conn->query($assignment_query)->fetch(PDO::FETCH_ASSOC);
                                                    if ($upcoming) {
                                                        echo htmlspecialchars($upcoming['name']) . " has " . $upcoming['assignments'] . " assignment" . ($upcoming['assignments'] > 1 ? "s" : "") . " in the next 2 hours";
                                                    } else {
                                                        echo "No mechanic assignments in next 2 hours";
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Invoices Alert - based on invoices table -->
                                    <div class="carousel-item">
                                        <div class="alert alert-danger py-2 px-3 mb-0" role="alert">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-receipt me-2"></i>
                                                <small class="fw-bold">
                                                    <?php
                                                    $invoice_query = "SELECT COUNT(*) as count, SUM(total_amount) as total FROM invoices WHERE status = 'Overdue'";
                                                    $overdue_invoices = $conn->query($invoice_query)->fetch(PDO::FETCH_ASSOC);
                                                    if ($overdue_invoices && $overdue_invoices['count'] > 0) {
                                                        echo $overdue_invoices['count'] . " overdue invoice" . ($overdue_invoices['count'] > 1 ? "s" : "") . " totaling $" . number_format($overdue_invoices['total'], 2);
                                                    } else {
                                                        echo "No overdue invoices at this time";
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="carousel-indicators position-relative mt-1 mb-0">
                                    <button type="button" data-bs-target="#alertsCarousel" data-bs-slide-to="0" class="active" aria-current="true" style="width: 6px; height: 6px; background-color: #6c757d;"></button>
                                    <button type="button" data-bs-target="#alertsCarousel" data-bs-slide-to="1" style="width: 6px; height: 6px; background-color: #6c757d;"></button>
                                    <button type="button" data-bs-target="#alertsCarousel" data-bs-slide-to="2" style="width: 6px; height: 6px; background-color: #6c757d;"></button>
                                    <button type="button" data-bs-target="#alertsCarousel" data-bs-slide-to="3" style="width: 6px; height: 6px; background-color: #6c757d;"></button>
                                    <button type="button" data-bs-target="#alertsCarousel" data-bs-slide-to="4" style="width: 6px; height: 6px; background-color: #6c757d;"></button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dashboard Charts and Stats -->
            <div class="col-md-10">
                <!-- Operations Management Row -->
                <h5 class="mt-2 mb-3">Operations Management</h5>
                <div class="row g-4 mb-4">
                    <!-- Work Order Status Summary -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-clipboard-data fs-4 me-2" style="color: #0d6efd;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Work Order Status</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                $total_work_orders = array_sum($work_order_status_counts);
                                $open_work_orders = isset($work_order_status_counts['Open']) ? $work_order_status_counts['Open'] : 0;
                                
                                // Check for work orders with scheduled status
                                $scheduled_work_orders = isset($work_order_status_counts['Scheduled']) ? $work_order_status_counts['Scheduled'] : 0;
                                
                                $in_progress_work_orders = isset($work_order_status_counts['In Progress']) ? $work_order_status_counts['In Progress'] : 0;
                                
                                // Calculate percentages for the progress bars
                                $open_percent = $total_work_orders > 0 ? ($open_work_orders / $total_work_orders) * 100 : 0;
                                $scheduled_percent = $total_work_orders > 0 ? ($scheduled_work_orders / $total_work_orders) * 100 : 0;
                                $in_progress_percent = $total_work_orders > 0 ? ($in_progress_work_orders / $total_work_orders) * 100 : 0;
                                ?>
                                
                                <!-- Total Summary -->
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <div>
                                        <h6 class="fw-bold mb-0">Total Work Orders</h6>
                                    </div>
                                    <span class="fs-2 fw-bold" style="color: #0d6efd;"><?php echo $total_work_orders; ?></span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <!-- Status Breakdown -->
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #6c757d;"></div>
                                            <span style="font-weight: 500;">Open</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $open_work_orders; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #f1f5f9;">
                                        <div class="progress-bar" style="background-color: #6c757d; width: <?php echo $open_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #fd7e14;"></div>
                                            <span style="font-weight: 500;">Scheduled</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $scheduled_work_orders; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #f1f5f9;">
                                        <div class="progress-bar" style="background-color: #fd7e14; width: <?php echo $scheduled_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #198754;"></div>
                                            <span style="font-weight: 500;">Completed</span>
                                        </div>
                                        <span class="fw-bold"><?php echo isset($work_order_status_counts['Completed']) ? $work_order_status_counts['Completed'] : 0; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #f1f5f9;">
                                        <div class="progress-bar" style="background-color: #198754; width: <?php echo isset($work_order_status_counts['Completed']) && $total_work_orders > 0 ? ($work_order_status_counts['Completed'] / $total_work_orders) * 100 : 0; ?>%"></div>
                </div>
            </div>

                                <!-- Quick Action Buttons -->
                                <div class="d-flex">
                                    <a href="work_order_add.php" class="btn btn-sm me-2 flex-grow-1" style="color: #0d6efd; border-color: #0d6efd; font-weight: 500;">
                                        <i class="bi bi-plus-circle me-1"></i> New Work Order
                                    </a>
                                    <a href="work_orders.php?status=open" class="btn btn-sm flex-grow-1" style="color: #6c757d; border-color: #6c757d; font-weight: 500;">
                                        <i class="bi bi-gear-fill me-1"></i> View Open
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <!-- Defects Summary -->
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-exclamation-diamond fs-4 me-2" style="color: #dc3545;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Defect Status</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                $total_defects = array_sum($defect_status_counts);
                                $open_defects_percent = $total_defects > 0 ? ($open_defects / $total_defects) * 100 : 0;
                                $in_progress_defects = isset($defect_status_counts['In Progress']) ? $defect_status_counts['In Progress'] : 0;
                                $in_progress_defects_percent = $total_defects > 0 ? ($in_progress_defects / $total_defects) * 100 : 0;
                                $completed_defects = isset($defect_status_counts['Completed']) ? $defect_status_counts['Completed'] : 0;
                                $completed_defects_percent = $total_defects > 0 ? ($completed_defects / $total_defects) * 100 : 0;
                                ?>
                                
                                <!-- Total Summary -->
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <div>
                                        <h6 class="fw-bold mb-0">Total Defects</h6>
                                    </div>
                                    <span class="fs-2 fw-bold" style="color: #dc3545;"><?php echo $total_defects; ?></span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <!-- Status Breakdown -->
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #dc3545;"></div>
                                            <span style="font-weight: 500;">Open</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $open_defects; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fef2f2;">
                                        <div class="progress-bar" style="background-color: #dc3545; width: <?php echo $open_defects_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #0d6efd;"></div>
                                            <span style="font-weight: 500;">In Progress</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $in_progress_defects; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fef2f2;">
                                        <div class="progress-bar" style="background-color: #0d6efd; width: <?php echo $in_progress_defects_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #198754;"></div>
                                            <span style="font-weight: 500;">Completed</span>
                                        </div>
                                        <span class="fw-bold"><?php echo isset($defect_status_counts['Completed']) ? $defect_status_counts['Completed'] : 0; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fef2f2;">
                                        <div class="progress-bar" style="background-color: #198754; width: <?php echo isset($defect_status_counts['Completed']) && $total_defects > 0 ? ($defect_status_counts['Completed'] / $total_defects) * 100 : 0; ?>%"></div>
                </div>
            </div>

                                <!-- Quick Action Buttons -->
                                <div class="d-flex">
                                    <a href="defects.php" class="btn btn-sm me-2 flex-grow-1" style="color: #dc3545; border-color: #dc3545; font-weight: 500;">
                                        <i class="bi bi-exclamation-circle me-1"></i> Report Defect
                                    </a>
                                    <a href="defects.php?status=In%20Progress" class="btn btn-sm flex-grow-1" style="color: #0d6efd; border-color: #0d6efd; font-weight: 500;">
                                        <i class="bi bi-list-check me-1"></i> View In Progress
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Inventory Status - Third card in first row (moved from second row) -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-box-seam fs-4 me-2" style="color: #da6607;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Inventory Movement</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                // Query the database for inventory statistics
                                // Count unique part_ids for total inventory
                                $total_inventory_items = $conn->query("SELECT COUNT(DISTINCT part_id) FROM inventory")->fetchColumn();
                                
                                // Count low stock items (where current_stock <= min_reorder_point but > 0)
                                $low_stock_query = "
                                    SELECT COUNT(DISTINCT t.part_id) FROM (
                                        SELECT 
                                            part_id,
                                            SUM(current_stock) as total_stock,
                                            MIN(min_reorder_point) as min_point
                                        FROM inventory
                                        GROUP BY part_id
                                        HAVING total_stock <= min_point AND total_stock > 0
                                    ) t
                                ";
                                $low_stock_items = $conn->query($low_stock_query)->fetchColumn();
                                
                                // Count out of stock items (where current_stock = 0)
                                $out_of_stock_query = "
                                    SELECT COUNT(DISTINCT t.part_id) FROM (
                                        SELECT 
                                            part_id,
                                            SUM(current_stock) as total_stock
                                        FROM inventory
                                        GROUP BY part_id
                                        HAVING total_stock = 0
                                    ) t
                                ";
                                $out_of_stock_items = $conn->query($out_of_stock_query)->fetchColumn();
                                
                                // Calculate optimal stock items
                                $optimal_stock_items = $total_inventory_items - $low_stock_items - $out_of_stock_items;
                                
                                // Calculate percentages for progress bars
                                $optimal_stock_percent = $total_inventory_items > 0 ? ($optimal_stock_items / $total_inventory_items) * 100 : 0;
                                $low_stock_percent = $total_inventory_items > 0 ? ($low_stock_items / $total_inventory_items) * 100 : 0;
                                $out_of_stock_percent = $total_inventory_items > 0 ? ($out_of_stock_items / $total_inventory_items) * 100 : 0;
                                ?>
                                
                                <!-- Total Summary -->
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <div>
                                        <h6 class="fw-bold mb-0">Total Inventory</h6>
                                    </div>
                                    <span class="fs-2 fw-bold" style="color: #da6607;"><?php echo $total_inventory_items; ?></span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <!-- Status Breakdown -->
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #198754;"></div>
                                            <span style="font-weight: 500;">Optimal Stock</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $optimal_stock_items; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fff8e1;">
                                        <div class="progress-bar" style="background-color: #198754; width: <?php echo $optimal_stock_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #ffc107;"></div>
                                            <span style="font-weight: 500;">Low Stock</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $low_stock_items; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fff8e1;">
                                        <div class="progress-bar" style="background-color: #ffc107; width: <?php echo $low_stock_percent; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="d-flex align-items-center">
                                            <div class="me-2 rounded-circle" style="width: 10px; height: 10px; background-color: #dc3545;"></div>
                                            <span style="font-weight: 500;">Out of Stock</span>
                                        </div>
                                        <span class="fw-bold"><?php echo $out_of_stock_items; ?></span>
                                    </div>
                                    <div class="progress mb-3" style="height: 8px; background-color: #fff8e1;">
                                        <div class="progress-bar" style="background-color: #dc3545; width: <?php echo $out_of_stock_percent; ?>%"></div>
                                    </div>
                                </div>
                                
                                <!-- Quick Action Buttons -->
                                <div class="d-flex">
                                    <a href="inventory.php" class="btn btn-sm me-2 flex-grow-1" style="color: #da6607; border-color: #da6607; font-weight: 500;">
                                        <i class="bi bi-box me-1"></i> Manage Inventory
                                    </a>
                                    <a href="inventory_add.php" class="btn btn-sm flex-grow-1" style="color: #6c757d; border-color: #6c757d; font-weight: 500;">
                                        <i class="bi bi-plus-circle me-1"></i> Add Items
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Resources Management Row -->
                <h5 class="mt-4 mb-3">Resources Management</h5>
                <div class="row g-4">
                    <!-- Mechanic Status -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-person-badge fs-4 me-2" style="color: #e83e8c;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Mechanic Status</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                $mechanic_utilization = $total_mechanics > 0 ? 100 - (($available_mechanics / $total_mechanics) * 100) : 0;
                                $working_mechanics = isset($mechanic_status_counts['Working']) ? $mechanic_status_counts['Working'] : 0;
                                $inactive_mechanics = isset($mechanic_status_counts['Inactive']) ? $mechanic_status_counts['Inactive'] : 0;
                                
                                // Determine alert level for mechanic utilization
                                $mechanic_utilization_class = 'success';
                                if ($mechanic_utilization > 90) {
                                    $mechanic_utilization_class = 'danger';
                                } elseif ($mechanic_utilization > 75) {
                                    $mechanic_utilization_class = 'warning';
                                } elseif ($mechanic_utilization > 50) {
                                    $mechanic_utilization_class = 'primary';
                                }
                                ?>
                                
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold mb-0">Mechanic Utilization</h6>
                                    <span class="fs-2 fw-bold" style="color: #e83e8c;"><?php echo round($mechanic_utilization); ?>%</span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <div class="mb-3">
                                    <div class="progress mb-3" style="height: 10px; background-color: #feecf4;">
                                        <div class="progress-bar" style="background-color: #e83e8c; width: <?php echo $mechanic_utilization; ?>%"></div>
                                    </div>
                                </div>
                                
                                <div class="row g-2 mb-3">
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #198754; font-weight: 500;">Available</div>
                                            <div class="fs-5 fw-bold" style="color: #198754;"><?php echo $available_mechanics; ?> / <?php echo $total_mechanics; ?></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #e83e8c; font-weight: 500;">Working</div>
                                            <div class="fs-5 fw-bold" style="color: #e83e8c;"><?php echo $working_mechanics; ?></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #6c757d; font-weight: 500;">Inactive</div>
                                            <div class="fs-5 fw-bold" style="color: #6c757d;"><?php echo $inactive_mechanics; ?></div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex">
                                    <a href="mechanics.php" class="btn btn-sm me-2 flex-grow-1" style="color: #e83e8c; border-color: #e83e8c; font-weight: 500;">
                                        <i class="bi bi-people me-1"></i> Manage Mechanics
                                    </a>
                                    <a href="mechanic_add.php" class="btn btn-sm flex-grow-1" style="color: #198754; border-color: #198754; font-weight: 500;">
                                        <i class="bi bi-person-plus me-1"></i> Add Mechanic
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Repair Bay Status -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-tools fs-4 me-2" style="color: #6f42c1;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Repair Bay Status</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                $bay_utilization = $total_bays > 0 ? 100 - (($available_bays / $total_bays) * 100) : 0;
                                $in_use_bays = isset($bay_status_counts['In Use']) ? $bay_status_counts['In Use'] : 0;
                                $maintenance_bays = (isset($bay_status_counts['Maintenance']) ? $bay_status_counts['Maintenance'] : 0) + 
                                                 (isset($bay_status_counts['Inactive']) ? $bay_status_counts['Inactive'] : 0);
                                
                                // Determine alert level for bay utilization
                                $bay_utilization_class = 'success';
                                if ($bay_utilization > 90) {
                                    $bay_utilization_class = 'danger';
                                } elseif ($bay_utilization > 75) {
                                    $bay_utilization_class = 'warning';
                                } elseif ($bay_utilization > 50) {
                                    $bay_utilization_class = 'primary';
                                }
                                ?>
                                
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold mb-0">Bay Utilization</h6>
                                    <span class="fs-2 fw-bold" style="color: #6f42c1;"><?php echo round($bay_utilization); ?>%</span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <div class="mb-3">
                                    <div class="progress mb-3" style="height: 10px; background-color: #f3f4f6;">
                                        <div class="progress-bar" style="background-color: #6f42c1; width: <?php echo $bay_utilization; ?>%"></div>
                                    </div>
                                </div>
                                
                                <div class="row g-2 mb-3">
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #198754; font-weight: 500;">Available</div>
                                            <div class="fs-5 fw-bold" style="color: #198754;"><?php echo $available_bays; ?> / <?php echo $total_bays; ?></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #6f42c1; font-weight: 500;">In Use</div>
                                            <div class="fs-5 fw-bold" style="color: #6f42c1;"><?php echo $in_use_bays; ?></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #fd7e14; font-weight: 500;">Maintenance</div>
                                            <div class="fs-5 fw-bold" style="color: #fd7e14;"><?php echo $maintenance_bays; ?></div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex">
                                    <a href="bays.php" class="btn btn-sm me-2 flex-grow-1" style="color: #6f42c1; border-color: #6f42c1; font-weight: 500;">
                                        <i class="bi bi-gear-wide-connected me-1"></i> Manage Bays
                                    </a>
                                    <a href="schedule.php" class="btn btn-sm flex-grow-1" style="color: #6c757d; border-color: #6c757d; font-weight: 500;">
                                        <i class="bi bi-calendar-check me-1"></i> View Schedule
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Financial Overview -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-receipt fs-4 me-2" style="color: #198754;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Financial Overview</h5>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php
                                // You'll need to implement the actual invoice queries
                                // For now, we'll use placeholder data
                                $total_invoices = isset($total_invoices) ? $total_invoices : 0;
                                $paid_invoices = isset($paid_invoices) ? $paid_invoices : 0;
                                $unpaid_invoices = isset($unpaid_invoices) ? $unpaid_invoices : 0;
                                $overdue_invoices = isset($overdue_invoices['count']) ? $overdue_invoices['count'] : 0;
                                
                                // Calculate percentages
                                $paid_percent = $total_invoices > 0 ? ($paid_invoices / $total_invoices) * 100 : 0;
                                $invoice_health = $total_invoices > 0 ? ($paid_invoices / $total_invoices) * 100 : 100;
                                
                                // Alert level
                                $invoice_alert_class = 'success';
                                if ($overdue_invoices > 0) {
                                    $invoice_alert_class = 'danger';
                                } elseif ($unpaid_invoices > 0) {
                                    $invoice_alert_class = 'warning';
                                }
                                ?>
                                
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold mb-0">Invoice Health</h6>
                                    <span class="fs-2 fw-bold" style="color: #198754;"><?php echo round($invoice_health); ?>%</span>
                                </div>
                                
                                <hr class="my-3">
                                
                                <div class="mb-3">
                                    <div class="progress mb-3" style="height: 10px; background-color: #f3f4f6;">
                                        <div class="progress-bar" style="background-color: #198754; width: <?php echo $invoice_health; ?>%"></div>
                                        </div>
                                    </div>
                                    
                                <div class="row g-2 mb-3">
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #198754; font-weight: 500;">Paid</div>
                                            <div class="fs-5 fw-bold" style="color: #198754;"><?php echo $paid_invoices; ?></div>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #0d6efd; font-weight: 500;">Unpaid</div>
                                            <div class="fs-5 fw-bold" style="color: #0d6efd;"><?php echo $unpaid_invoices; ?></div>
                                    </div>
                                        </div>
                                    <div class="col">
                                        <div class="border rounded p-2 text-center h-100 bg-white">
                                            <div class="small" style="color: #dc3545; font-weight: 500;">Overdue</div>
                                            <div class="fs-5 fw-bold" style="color: #dc3545;"><?php echo $overdue_invoices; ?></div>
                                    </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex">
                                    <a href="invoices.php" class="btn btn-sm me-2 flex-grow-1" style="color: #198754; border-color: #198754; font-weight: 500;">
                                        <i class="bi bi-receipt me-1"></i> View Invoices
                                    </a>
                                    <a href="invoice_add.php" class="btn btn-sm flex-grow-1" style="color: #6c757d; border-color: #6c757d; font-weight: 500;">
                                        <i class="bi bi-plus-circle me-1"></i> Create Invoice
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Analytics Dashboard -->
    <div class="container-fluid mb-4">
        <div class="row">
            <div class="col-12">
                <h5 class="mt-4 mb-3">&nbsp;&nbsp;&nbsp;Analytics Dashboard</h5>
                <div class="row g-4">
                    <!-- Work Orders Trend Chart -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 border-0">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-graph-up fs-4 me-2" style="color: #0b5ed7;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Work Orders Trend</h5>
                                </div>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light" type="button" id="woTrendDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="woTrendDropdown">
                                        <li><a class="dropdown-item" href="reports.php">View Full Report</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body p-3">
                                <div id="workOrdersChart" class="chart-container" style="min-height: 280px;"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Inventory Movement Chart -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 border-0">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-box-seam fs-4 me-2" style="color: #da6607;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Inventory Movement</h5>
                                </div>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light" type="button" id="inventoryDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="inventoryDropdown">
                                        <li><a class="dropdown-item" href="inventory.php">View All Inventory</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body p-3">
                                <div id="inventoryChart" class="chart-container" style="min-height: 280px;"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Mechanic Utilization Chart -->
                    <div class="col-md-4">
                        <div class="card dashboard-card h-100 border-0 shadow-sm">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center py-2 border-0">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-person-workspace fs-4 me-2" style="color: #d63384;"></i>
                                    <h5 class="card-title mb-0" style="font-weight: 600;">Mechanic Utilization</h5>
                                </div>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light" type="button" id="mechanicDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="mechanicDropdown">
                                        <li><a class="dropdown-item" href="mechanics.php">View All Mechanics</a></li>
                                    </ul>
                                </div>
                            </div>
                            <div class="card-body p-3">
                                <div id="mechanicChart" class="chart-container" style="min-height: 280px;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Garage Performance Index -->
    <div class="container-fluid mb-4">
        <div class="row">
            <div class="col-12">
                <div class="card dashboard-card border-0 shadow-sm">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-person-badge fs-4 me-2" style="color: <?php echo $health_color; ?>;"></i>
                            <h5 class="card-title mb-0" style="font-weight: 600;">Garage Performance Index</h5>
                        </div>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-light" type="button" id="healthDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots-vertical"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="healthDropdown">
                                <li><a class="dropdown-item" href="reports.php">View Full Report</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div id="performanceGauge" style="height: 350px;"></div>
                                <div class="mt-3">
                                    <h6 class="mb-2 text-center">Performance Status Guide</h6>
                                    <div class="d-flex justify-content-between">
                                        <div class="performance-status">
                                            <span class="badge" style="background-color: #0f6848; color: white;">90-100</span>
                                            <small class="d-block mt-1">Excellent - Operations running optimally</small>
                                        </div>
                                        <div class="performance-status">
                                            <span class="badge" style="background-color: #0b5ed7; color: white;">75-89</span>
                                            <small class="d-block mt-1">Good - Minor improvements needed</small>
                                        </div>
                                        <div class="performance-status">
                                            <span class="badge" style="background-color: #9B6D11; color: white;">60-74</span>
                                            <small class="d-block mt-1">Satisfactory - Several areas need attention</small>
                                        </div>
                                        <div class="performance-status">
                                            <span class="badge" style="background-color: #da6607; color: white;">40-59</span>
                                            <small class="d-block mt-1">Needs Attention - Significant improvements required</small>
                                        </div>
                                        <div class="performance-status">
                                            <span class="badge" style="background-color: #c42f3b; color: white;">Below 40</span>
                                            <small class="d-block mt-1">Critical - Immediate action required</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <h6 class="mb-3">Performance Breakdown</h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Factor</th>
                                                    <th class="text-end">Score</th>
                                                    <th class="text-end">Weight</th>
                                                    <th class="text-end">Contribution</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><i class="bi bi-tools me-1" style="color: #563d7c;"></i> Bay Utilization</td>
                                                    <td class="text-end"><?php echo $bay_score; ?>/100</td>
                                                    <td class="text-end"><?php echo $weights['bay'] * 100; ?>%</td>
                                                    <td class="text-end"><?php echo round($bay_score * $weights['bay'], 1); ?></td>
                                                </tr>
                                                <tr>
                                                    <td><i class="bi bi-person-badge me-1" style="color: #d63384;"></i> Mechanic Utilization</td>
                                                    <td class="text-end"><?php echo $mechanic_score; ?>/100</td>
                                                    <td class="text-end"><?php echo $weights['mechanic'] * 100; ?>%</td>
                                                    <td class="text-end"><?php echo round($mechanic_score * $weights['mechanic'], 1); ?></td>
                                                </tr>
                                                <tr>
                                                    <td><i class="bi bi-clipboard-data me-1" style="color: #0b5ed7;"></i> Work Order Completion</td>
                                                    <td class="text-end"><?php echo $wo_score; ?>/100</td>
                                                    <td class="text-end"><?php echo $weights['work_order'] * 100; ?>%</td>
                                                    <td class="text-end"><?php echo round($wo_score * $weights['work_order'], 1); ?></td>
                                                </tr>
                                                <tr>
                                                    <td><i class="bi bi-box-seam me-1" style="color: #da6607;"></i> Inventory Health</td>
                                                    <td class="text-end"><?php echo $inventory_score; ?>/100</td>
                                                    <td class="text-end"><?php echo $weights['inventory'] * 100; ?>%</td>
                                                    <td class="text-end"><?php echo round($inventory_score * $weights['inventory'], 1); ?></td>
                                                </tr>
                                                <tr>
                                                    <td><i class="bi bi-receipt me-1" style="color: #0f6848;"></i> Financial Health</td>
                                                    <td class="text-end"><?php echo $financial_score; ?>/100</td>
                                                    <td class="text-end"><?php echo $weights['financial'] * 100; ?>%</td>
                                                    <td class="text-end"><?php echo round($financial_score * $weights['financial'], 1); ?></td>
                                                </tr>
                                                <tr class="table-light fw-bold">
                                                    <td colspan="3">Overall Performance Index</td>
                                                    <td class="text-end"><?php echo $garage_health_index; ?></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div>
                                    <h6 class="mb-3">Performance Trend (14-Day)</h6>
                                    <div id="performanceTrend" style="height: 120px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Copyright Footer -->
    <footer class="text-center py-3 mt-5 text-muted small">
      &copy; 2025 Diesel Garage Management System — A division of Skyway Coach Lines. All rights reserved.
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script>
    // Chart data variables needed by dashboard.js
    const workOrdersSeries = <?php echo json_encode($work_orders_series); ?>;
    const workOrdersDates = <?php echo json_encode($work_orders_dates); ?>;
    const inventoryIn = <?php echo json_encode(array_values($inventory_in)); ?>;
    const inventoryOut = <?php echo json_encode(array_values($inventory_out)); ?>;
    const inventoryDates = <?php echo json_encode($inventory_dates); ?>;
    const mechanicNames = <?php echo json_encode($mechanic_names); ?>;
    const mechanicAssignmentCounts = <?php echo json_encode($mechanic_assignment_counts); ?>;
    const mechanicCompletionRates = <?php echo json_encode($mechanic_completion_rates); ?>;
    const garageHealthIndex = <?php echo $garage_health_index; ?>;
    const healthColor = '<?php echo $health_color; ?>';
    const healthLevel = '<?php echo $health_level; ?>';
    const healthTrendValues = <?php echo json_encode(array_column($health_trend, 'y')); ?>;
    const healthTrendDates = <?php echo json_encode(array_map(function($date) { 
                    return date('M d', strtotime($date)); 
    }, array_column($health_trend, 'x'))); ?>;
    const healthTrendOriginalDates = <?php echo json_encode(array_column($health_trend, 'x')); ?>;
    </script>
    <script src="assets/js/dashboard.js"></script>
</body>
</html> 