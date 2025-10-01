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

// Fetch recent work orders
$stmt = $conn->prepare("
    SELECT 
        wo.*,
        v.make,
        v.model,
        v.year,
        v.unit_number,
        c.name as customer_name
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
        c.name as customer_name
    FROM invoices i
    JOIN work_orders wo ON i.work_order_id = wo.work_order_id
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    ORDER BY i.created_at DESC
    LIMIT 5
");
$stmt->execute();
$recent_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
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
    <style>
        :root {
            --primary-bg: #f8f9fa;
            --card-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --border-radius: 0.5rem;
        }
        
        body {
            background-color: var(--primary-bg);
        }
        
        .dashboard-card {
            border-radius: var(--border-radius);
            box-shadow: var(--card-shadow);
            border: none;
            transition: transform 0.2s;
        }
        
        .dashboard-card:hover {
            transform: translateY(-2px);
        }
        
        .stat-card {
            height: 100%;
            min-height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        
        .stat-card .card-body {
            padding: 1.25rem;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 600;
            margin: 0.5rem 0;
        }
        
        .stat-label {
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .quick-action-btn {
            padding: 0.75rem 1rem;
            font-size: 0.9rem;
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .quick-action-btn i {
            font-size: 1.1rem;
        }
        
        .table-container {
            border-radius: var(--border-radius);
            overflow: hidden;
        }
        
        .status-badge {
            padding: 0.5em 0.75em;
            border-radius: 2rem;
        }
        
        .chart-container {
            height: 300px;
            margin-top: 1rem;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid px-4 py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0">Dashboard Overview</h2>
            <div class="btn-group">
                <button class="btn btn-outline-secondary btn-sm">Today</button>
                <button class="btn btn-outline-secondary btn-sm">Week</button>
                <button class="btn btn-outline-secondary btn-sm">Month</button>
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
                <div class="card dashboard-card stat-card bg-success bg-gradient text-white">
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
                <div class="card dashboard-card stat-card bg-info bg-gradient text-white">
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
            <div class="col-md-2 col-sm-6">
                <div class="card dashboard-card stat-card bg-warning bg-gradient text-white">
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
                <div class="card dashboard-card stat-card bg-danger bg-gradient text-white">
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
                <div class="card dashboard-card stat-card bg-dark bg-gradient text-white">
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
        </div>

        <div class="row g-4">
            <!-- Quick Actions -->
            <div class="col-md-3">
                <div class="card dashboard-card h-100">
                    <div class="card-header bg-white">
                        <h5 class="card-title mb-0">Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-3">
                            <a href="work_order_add.php" class="quick-action-btn btn btn-primary">
                                <i class="bi bi-plus-circle"></i>
                                <span>New Work Order</span>
                            </a>
                            <a href="invoice_add.php" class="quick-action-btn btn btn-success">
                                <i class="bi bi-file-earmark-text"></i>
                                <span>New Invoice</span>
                            </a>
                            <a href="vehicle_add.php" class="quick-action-btn btn btn-info text-white">
                                <i class="bi bi-truck"></i>
                                <span>Add Vehicle</span>
                            </a>
                            <a href="customer_add.php" class="quick-action-btn btn btn-warning text-white">
                                <i class="bi bi-person-plus"></i>
                                <span>Add Customer</span>
                            </a>
                            <a href="inventory_add.php" class="quick-action-btn btn btn-danger">
                                <i class="bi bi-box-seam"></i>
                                <span>Add Inventory</span>
                            </a>
                            <a href="bays.php" class="quick-action-btn btn btn-secondary">
                                <i class="bi bi-tools"></i>
                                <span>Manage Bays</span>
                            </a>
                            <a href="defects.php" class="quick-action-btn btn btn-dark">
                                <i class="bi bi-exclamation-triangle"></i>
                                <span>Report Defect</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Work Orders -->
            <div class="col-md-9">
                <div class="card dashboard-card">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Work Orders</h5>
                        <a href="work_orders.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (!empty($recent_work_orders)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Work Order ID</th>
                                            <th>Vehicle</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Status</th>
                                            <th class="text-end pe-3">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_work_orders as $wo): ?>
                                            <tr>
                                                <td class="ps-3">WO-<?php echo str_pad($wo['work_order_id'], 6, '0', STR_PAD_LEFT); ?></td>
                                                <td>
                                                    <div><?php echo htmlspecialchars($wo['year'] . ' ' . $wo['make'] . ' ' . $wo['model']); ?></div>
                                                    <?php if ($wo['unit_number']): ?>
                                                        <small class="text-muted">Unit #<?php echo htmlspecialchars($wo['unit_number']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($wo['customer_name']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($wo['created_at'])); ?></td>
                                                <td>
                                                    <span class="status-badge badge bg-<?php 
                                                        echo $wo['status'] === 'Completed' ? 'success' : 
                                                            ($wo['status'] === 'In Progress' ? 'warning' : 'secondary'); 
                                                    ?>">
                                                        <?php echo htmlspecialchars($wo['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="text-end pe-3">
                                                    <a href="work_order_view.php?id=<?php echo $wo['work_order_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary">
                                                        View Details
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-center py-4 mb-0">No recent work orders found.</p>
                        <?php endif; ?>
                </div>
            </div>

            <!-- Recent Invoices -->
                <div class="card dashboard-card mt-4">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Recent Invoices</h5>
                        <a href="invoices.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (!empty($recent_invoices)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Invoice #</th>
                                            <th>Vehicle</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Status</th>
                                            <th>Amount</th>
                                            <th class="text-end pe-3">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_invoices as $invoice): ?>
                                            <tr>
                                                <td class="ps-3"><?php echo $invoice['invoice_number']; ?></td>
                                                <td><?php echo htmlspecialchars($invoice['year'] . ' ' . $invoice['make'] . ' ' . $invoice['model']); ?></td>
                                                <td><?php echo htmlspecialchars($invoice['customer_name']); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($invoice['created_at'])); ?></td>
                                                <td>
                                                    <span class="status-badge badge bg-<?php 
                                                        echo $invoice['status'] === 'Paid' ? 'success' : 
                                                            ($invoice['status'] === 'Pending' ? 'warning' : 'danger'); 
                                                    ?>">
                                                        <?php echo htmlspecialchars($invoice['status']); ?>
                                                    </span>
                                                </td>
                                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                                <td class="text-end pe-3">
                                                    <a href="invoice_view.php?id=<?php echo $invoice['invoice_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary">
                                                        View Details
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-center py-4 mb-0">No recent invoices found.</p>
                        <?php endif; ?>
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
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.35.0/dist/apexcharts.min.js"></script>
    <script>
    // Get time-based greeting based on user's local time
    function getTimeBasedGreeting() {
        const hour = new Date().getHours();
        if (hour >= 5 && hour < 12) {
            return 'Good morning';
        } else if (hour >= 12 && hour < 17) {
            return 'Good afternoon';
        } else if (hour >= 17 && hour < 22) {
            return 'Good evening';
        } else {
            return 'Good evening';
        }
    }

    // Set the greeting when the page loads
    document.addEventListener('DOMContentLoaded', function() {
        const greetingElement = document.getElementById('timeBasedGreeting');
        if (greetingElement) {
            greetingElement.textContent = getTimeBasedGreeting();
        }
    });

    function markWelcomeShown() {
        // The session variable is already set in PHP, this is just for the dismissal animation
        document.querySelector('.alert').addEventListener('closed.bs.alert', function () {
            // You can add any additional client-side logic here if needed
        });
    }
    </script>
</body>
</html> 