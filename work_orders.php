<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Check permission for viewing work orders
requirePermission('manage_work_orders');

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Get filter parameters
$status = $_GET['status'] ?? 'active';
$search = $_GET['search'] ?? '';
$priority_filter = $_GET['priority'] ?? '';
$date_range = $_GET['date_range'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$customer_filter = $_GET['customer_filter'] ?? '';

// Base query - Retrieves work orders with vehicle, customer, and mechanic details
$base_query = "
    SELECT 
        wo.*,
        v.year, v.make, v.model, v.unit_number,
        c.name as customer_name,
        GROUP_CONCAT(DISTINCT m.name SEPARATOR ', ') as mechanic_name
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    WHERE 1=1
";

$count_query = "SELECT COUNT(DISTINCT wo.work_order_id) as total FROM work_orders wo 
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    LEFT JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    WHERE 1=1";
$params = [];
$count_params = [];

// Add status filter with smart filtering
if ($status !== 'all') {
    if ($status === 'urgent') {
        // URGENT: Only work orders with Urgent priority that are not completed or cancelled
        $base_query .= " AND wo.priority = 'Urgent' AND wo.status NOT IN ('Completed', 'Approved', 'Invoiced', 'Cancelled')";
        $count_query .= " AND wo.priority = 'Urgent' AND wo.status NOT IN ('Completed', 'Approved', 'Invoiced', 'Cancelled')";
    } elseif ($status === 'active') {
        // ACTIVE: Open, Scheduled, and In Progress (all non-completed work orders)
        $base_query .= " AND wo.status IN ('Open', 'Scheduled', 'In Progress')";
        $count_query .= " AND wo.status IN ('Open', 'Scheduled', 'In Progress')";
    } elseif ($status === 'completed') {
        // COMPLETED: Completed, Approved, and Invoiced
        $base_query .= " AND wo.status IN ('Completed', 'Approved', 'Invoiced')";
        $count_query .= " AND wo.status IN ('Completed', 'Approved', 'Invoiced')";
    } else {
        // Individual status filter (for backward compatibility)
    $status_value = str_replace('_', ' ', ucfirst($status)); // Convert in_progress to "In Progress"
    $base_query .= " AND wo.status = ?";
    $count_query .= " AND wo.status = ?";
    $params[] = $status_value;
    $count_params[] = $status_value;
    }
}

// Add customer filter (takes priority over search)
if (!empty($customer_filter)) {
    $base_query .= " AND c.name = ?";
    $count_query .= " AND c.name = ?";
    $params[] = $customer_filter;
    $count_params[] = $customer_filter;
} elseif (!empty($search)) {
    // Only apply search filter if no customer filter is set
    $search_term = "%$search%";
    $base_query .= " AND (wo.work_order_number LIKE ? OR c.name LIKE ? OR v.unit_number LIKE ? OR 
                          CONCAT(v.year, ' ', v.make, ' ', v.model) LIKE ?)";
    $count_query .= " AND (wo.work_order_number LIKE ? OR c.name LIKE ? OR v.unit_number LIKE ? OR 
                          CONCAT(v.year, ' ', v.make, ' ', v.model) LIKE ?)";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $count_params = array_merge($count_params, [$search_term, $search_term, $search_term, $search_term]);
}


// Add priority filter
if (!empty($priority_filter)) {
    $base_query .= " AND wo.priority = ?";
    $count_query .= " AND wo.priority = ?";
    $params[] = $priority_filter;
    $count_params[] = $priority_filter;
}

// Add status detail filter (from Advanced Filters) - only if not using smart filters
$status_detail = $_GET['status_detail'] ?? '';
if (!empty($status_detail) && !in_array($status, ['urgent', 'active', 'completed'])) {
    $base_query .= " AND wo.status = ?";
    $count_query .= " AND wo.status = ?";
    $params[] = $status_detail;
    $count_params[] = $status_detail;
}

// Add date range filter
if (!empty($date_range)) {
    $date_condition = "";
    
    switch ($date_range) {
        case 'today':
            $date_condition = "DATE(wo.created_at) = CURDATE()";
            break;
        case 'week':
            $date_condition = "YEARWEEK(wo.created_at, 1) = YEARWEEK(CURDATE(), 1)";
            break;
        case 'month':
            $date_condition = "YEAR(wo.created_at) = YEAR(CURDATE()) AND MONTH(wo.created_at) = MONTH(CURDATE())";
            break;
        case 'custom':
            if (!empty($date_from) && !empty($date_to)) {
                $date_condition = "DATE(wo.created_at) BETWEEN ? AND ?";
                $params[] = $date_from;
                $params[] = $date_to;
                $count_params[] = $date_from;
                $count_params[] = $date_to;
            } elseif (!empty($date_from)) {
                $date_condition = "DATE(wo.created_at) >= ?";
                $params[] = $date_from;
                $count_params[] = $date_from;
            } elseif (!empty($date_to)) {
                $date_condition = "DATE(wo.created_at) <= ?";
                $params[] = $date_to;
                $count_params[] = $date_to;
            }
            break;
    }
    
    if (!empty($date_condition)) {
        $base_query .= " AND $date_condition";
        $count_query .= " AND $date_condition";
    }
}

// Add group by to base query
$base_query .= " GROUP BY wo.work_order_id, v.year, v.make, v.model, v.unit_number, c.name";

// Calculate pagination totals using PaginationHelper
$countQueryData = $paginationHelper->buildCountQuery($count_query, $count_params);
$paginationHelper->calculatePagination($countQueryData['query'], $countQueryData['params']);

// Build data query with ORDER BY; PaginationHelper will append LIMIT/OFFSET
$data_query = $base_query;
$dataQueryData = $paginationHelper->buildDataQuery($data_query, $params, "ORDER BY wo.created_at DESC");
$work_orders = $paginationHelper->executeDataQuery($dataQueryData['query'], $dataQueryData['params']);

// Handle AJAX requests
if ($paginationHelper->isAjaxRequest()) {
	// If only status counts are requested (for badges)
	if (isset($_GET['counts']) && $_GET['counts'] === '1') {
		$status_counts_response = [];
		$customer_filter_for_counts = $_GET['customer_filter'] ?? '';
		
		// Build status query with customer filter
		$status_query_response = "
			SELECT wo.status, COUNT(*) as count 
			FROM work_orders wo
			JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
			JOIN customers c ON v.customer_id = c.customer_id
			WHERE 1=1
		";
		$status_params_response = [];
		
		// Add customer filter to status counts if customer is selected
		if (!empty($customer_filter_for_counts)) {
			$status_query_response .= " AND c.name = ?";
			$status_params_response[] = $customer_filter_for_counts;
		}
		
		$status_query_response .= " GROUP BY wo.status";
		
		$stmt_response = $conn->prepare($status_query_response);
		$stmt_response->execute($status_params_response);
		$results_response = $stmt_response->fetchAll(PDO::FETCH_ASSOC);
		foreach ($results_response as $row_response) {
			$status_counts_response[$row_response['status']] = (int)$row_response['count'];
		}
		$status_counts_response['all'] = array_sum($status_counts_response);
		
		// Calculate smart filter counts (respecting customer filter)
		$urgent_query_response = "
			SELECT COUNT(*) as count 
			FROM work_orders wo
			JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
			JOIN customers c ON v.customer_id = c.customer_id
			WHERE wo.priority = 'Urgent' AND wo.status NOT IN ('Completed', 'Approved', 'Invoiced', 'Cancelled')
		";
		$urgent_params_response = [];
		
		// Add customer filter to urgent count if customer is selected
		if (!empty($customer_filter_for_counts)) {
			$urgent_query_response .= " AND c.name = ?";
			$urgent_params_response[] = $customer_filter_for_counts;
		}
		
		$urgent_stmt_response = $conn->prepare($urgent_query_response);
		$urgent_stmt_response->execute($urgent_params_response);
		$urgent_result_response = $urgent_stmt_response->fetch(PDO::FETCH_ASSOC);
		$status_counts_response['urgent'] = $urgent_result_response['count'] ?? 0;
		$status_counts_response['active'] = ($status_counts_response['Open'] ?? 0) + ($status_counts_response['Scheduled'] ?? 0) + ($status_counts_response['In Progress'] ?? 0);
		$status_counts_response['completed'] = ($status_counts_response['Completed'] ?? 0) + ($status_counts_response['Approved'] ?? 0) + ($status_counts_response['Invoiced'] ?? 0);
		
		header('Content-Type: application/json');
		echo json_encode(['success' => true, 'status_counts' => $status_counts_response]);
		exit;
	}
	$paginationHelper->sendAjaxResponse($work_orders, 'work_orders');
}

// Get variables for JavaScript initialization
$jsVars = $paginationHelper->getJavaScriptVars();

// Get counts for each status (respecting customer filter)
$status_counts = [];
$status_query = "
    SELECT wo.status, COUNT(*) as count 
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    WHERE 1=1
";

$status_params = [];

// Add customer filter to status counts if customer is selected
if (!empty($customer_filter)) {
    $status_query .= " AND c.name = ?";
    $status_params[] = $customer_filter;
}

$status_query .= " GROUP BY wo.status";

$stmt = $conn->prepare($status_query);
$stmt->execute($status_params);
$status_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($status_results as $result) {
    $status_counts[$result['status']] = $result['count'];
}
$status_counts['all'] = array_sum($status_counts);

// Calculate smart filter counts (respecting customer filter)
$urgent_query = "
    SELECT COUNT(*) as count 
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    WHERE wo.priority = 'Urgent' AND wo.status NOT IN ('Completed', 'Approved', 'Invoiced', 'Cancelled')
";

$urgent_params = [];

// Add customer filter to urgent count if customer is selected
if (!empty($customer_filter)) {
    $urgent_query .= " AND c.name = ?";
    $urgent_params[] = $customer_filter;
}

$urgent_stmt = $conn->prepare($urgent_query);
$urgent_stmt->execute($urgent_params);
$urgent_result = $urgent_stmt->fetch(PDO::FETCH_ASSOC);
$status_counts['urgent'] = $urgent_result['count'] ?? 0;
$status_counts['active'] = ($status_counts['Open'] ?? 0) + ($status_counts['Scheduled'] ?? 0) + ($status_counts['In Progress'] ?? 0);
$status_counts['completed'] = ($status_counts['Completed'] ?? 0) + ($status_counts['Approved'] ?? 0) + ($status_counts['Invoiced'] ?? 0);
?>

<?php
// Set page title for header
$page_title = "Work Orders";
include 'includes/header.php';
?>

    <style>
        /* Smart Filter Buttons */
        .smart-filter-btn {
            border: 2px solid #e9ecef;
            background: white;
            color: #6c757d;
            font-weight: 600;
            padding: 0.5rem 1rem;
            transition: all 0.2s ease;
            position: relative;
        }
        
        .smart-filter-btn:hover {
            border-color: #dee2e6;
            background: #f8f9fa;
            color: #495057;
        }
        
        .smart-filter-btn.active {
            border-color: #0d6efd;
            background: #0d6efd;
            color: white;
            box-shadow: 0 2px 4px rgba(13, 110, 253, 0.2);
        }
        
        .smart-filter-btn.urgent.active {
            border-color: #dc3545;
            background: #dc3545;
            color: white;
            box-shadow: 0 2px 4px rgba(220, 53, 69, 0.2);
        }
        
        .smart-filter-btn.active-status.active {
            border-color: #ffc107;
            background: #ffc107;
            color: #000;
            box-shadow: 0 2px 4px rgba(255, 193, 7, 0.2);
        }
        
        .smart-filter-btn.completed.active {
            border-color: #198754;
            background: #198754;
            color: white;
            box-shadow: 0 2px 4px rgba(25, 135, 84, 0.2);
        }
        
        .smart-filter-btn .badge {
            background: rgba(255, 255, 255, 0.2) !important;
            color: inherit !important;
            font-size: 0.7rem;
            padding: 0.25em 0.5em;
        }
        
        .smart-filter-btn:not(.active) .badge {
            background: #6c757d !important;
            color: white !important;
        }
        
        
        /* Enhanced Table Styling */
        .table th {
            border-top: none;
            color: #6c757d;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table td {
            vertical-align: middle;
            font-size: 0.9rem;
        }
        
        /* Priority badge styling */
        .badge {
            font-size: 0.75rem;
            padding: 0.35em 0.65em;
            font-weight: 500;
        }
        
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .smart-filters .d-flex {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .smart-filter-btn {
                width: 100%;
            justify-content: center;
        }
            
            .ms-auto {
                margin-left: 0 !important;
                margin-top: 0.5rem;
            }
        }
        
        /* Collapse Animation */
        .collapse {
            transition: all 0.3s ease;
        }
        
        /* Card Enhancements */
        .card {
            border: 1px solid #e9ecef;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .card-body {
            padding: 1.25rem;
        }
        
        /* Form Enhancements */
        .form-label.fw-semibold {
            font-weight: 600;
            color: #495057;
            margin-bottom: 0.5rem;
        }
        
        .input-group-text {
            background: #f8f9fa;
            border-color: #ced4da;
        }
        
        /* Button Enhancements */
        .btn {
            font-weight: 500;
            transition: all 0.2s ease;
        }
        
        .btn:hover {
            transform: translateY(-1px);
        }
        
        /* Split Screen Layout Styles */
        .customer-item {
            transition: all 0.2s ease;
            cursor: pointer;
        }
        
        .customer-item:hover {
            background-color: #f8f9fa !important;
        }
        
        .customer-item.selected {
            background-color: #e9ecef !important;
            border-left: 3px solid #6c757d;
        }
        
        .customer-item.selected:hover {
            background-color: #dee2e6 !important;
        }
        
        .cursor-pointer {
            cursor: pointer;
        }
        
        .hover-bg-light:hover {
            background-color: #f8f9fa;
        }
        
        /* Customer list scrollbar */
        .customer-list::-webkit-scrollbar {
            width: 6px;
        }
        
        .customer-list::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        
        .customer-list::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }
        
        .customer-list::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        /* Mobile responsive adjustments */
        @media (max-width: 768px) {
            .col-lg-4 {
                margin-bottom: 1rem;
            }
            
            .customer-list {
                max-height: 300px !important;
            }
        }
    </style>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <h2 class="mb-0">Work Orders Dashboard</h2>
            <div>
                <a href="work_order_add.php" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> NEW WORK ORDER
                </a>
            </div>
        </div>

        <!-- Split Screen Layout -->
        <div class="row">
            <!-- Left Panel - Customers -->
            <div class="col-lg-3 col-md-12 mb-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="bi bi-people me-2"></i>Customers</h5>
                        <div class="d-flex gap-2">
                            <button class="btn btn-sm btn-outline-secondary" id="clearCustomerSelection" style="display: none;">
                                <i class="bi bi-x"></i> Clear
                            </button>
                            <a href="customer_add.php" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-plus"></i> Add
                            </a>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <!-- Customer Search -->
                        <div class="p-3 border-bottom">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" id="customerSearch" placeholder="Type customer name...">
                            </div>
                        </div>
                        
                        <!-- Customer List -->
                        <div class="customer-list" style="max-height: 600px; overflow-y: auto;">
                            <div id="customersList">
                                <!-- Customer list will be loaded here -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Panel - Work Orders -->
            <div class="col-lg-9 col-md-12">

        <!-- Combined Filter Container -->
        <div class="card mb-3">
        <!-- Smart Filter Buttons -->
            <div class="card-body py-3">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <button class="btn btn-sm smart-filter-btn <?php echo $status === 'all' ? 'active' : ''; ?>" 
                        data-filter="all" data-status="all">
                    <i class="bi bi-list-ul me-1"></i>ALL
                    <span class="badge rounded-pill ms-1"><?php echo $status_counts['all'] ?? 0; ?></span>
                </button>
                <button class="btn btn-sm smart-filter-btn urgent <?php echo $status === 'urgent' ? 'active' : ''; ?>" 
                        data-filter="urgent" data-status="urgent">
                    <i class="bi bi-exclamation-triangle me-1"></i>URGENT
                    <span class="badge rounded-pill ms-1"><?php echo $status_counts['urgent'] ?? 0; ?></span>
                </button>
                <button class="btn btn-sm smart-filter-btn active-status <?php echo $status === 'active' ? 'active' : ''; ?>" 
                        data-filter="active" data-status="active">
                    <i class="bi bi-clock me-1"></i>ACTIVE
                    <span class="badge rounded-pill ms-1"><?php echo ($status_counts['Open'] ?? 0) + ($status_counts['Scheduled'] ?? 0) + ($status_counts['In Progress'] ?? 0); ?></span>
                </button>
                <button class="btn btn-sm smart-filter-btn completed <?php echo $status === 'completed' ? 'active' : ''; ?>" 
                        data-filter="completed" data-status="completed">
                    <i class="bi bi-check-circle me-1"></i>COMPLETED
                    <span class="badge rounded-pill ms-1"><?php echo ($status_counts['Completed'] ?? 0) + ($status_counts['Approved'] ?? 0) + ($status_counts['Invoiced'] ?? 0); ?></span>
                </button>
            </div>
                
                <!-- Filter Section Header -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="mb-0">
                        <i class="bi bi-funnel me-2"></i>Filters
                    </h6>
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#filterSection" aria-expanded="false" id="filterToggle">
                        <i class="bi bi-chevron-down" id="filterToggleIcon"></i>
                    </button>
        </div>

                <!-- Collapsible Filter Content -->
                <div class="collapse" id="filterSection">
                <form id="searchFilterForm">
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                        <div class="row g-4">
                            <!-- Search Section -->
                            <div class="col-12">
                                <div class="row g-4 align-items-end">
                                    <div class="col-lg-6 col-md-12">
                            <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-clipboard-data"></i></span>
                                            <input type="text" class="form-control filter-input" id="searchInput" name="search" placeholder="WO#, vehicle..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-search"></i>
                                            </button>
                            </div>
                        </div>
                                    <div class="col-lg-3 col-md-6">
                            <select class="form-select filter-input" name="date_range">
                                <option value="">Any Date</option>
                                <option value="today" <?php echo ($_GET['date_range'] ?? '') == 'today' ? 'selected' : ''; ?>>Today</option>
                                <option value="week" <?php echo ($_GET['date_range'] ?? '') == 'week' ? 'selected' : ''; ?>>This Week</option>
                                <option value="month" <?php echo ($_GET['date_range'] ?? '') == 'month' ? 'selected' : ''; ?>>This Month</option>
                                <option value="custom" <?php echo ($_GET['date_range'] ?? '') == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                            </select>
                        </div>
                                    <div class="col-lg-3 col-md-6">
                            <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#advancedFilters" aria-expanded="false">
                                                <i class="bi bi-sliders me-1"></i>More
                                </button>
                                            <button type="button" class="btn btn-outline-danger" id="resetFilters">
                                                <i class="bi bi-x-circle"></i> Clear
                                </button>
                            </div>
                        </div>
                            </div>
                        </div>
                    </div>

                    <!-- Advanced Filters (Collapsible) -->
                    <div class="collapse mt-4" id="advancedFilters">
                        <div class="card border-0 bg-light">
                            <div class="card-body p-4">
                                <h6 class="card-title mb-4">
                                    <i class="bi bi-sliders me-2"></i>Advanced Filters
                                </h6>
                                <div class="row g-4">
                                    <div class="col-lg-4 col-md-6">
                                        <select class="form-select filter-input" name="priority">
                                            <option value="">Any Priority</option>
                                            <option value="Urgent" <?php echo ($_GET['priority'] ?? '') == 'Urgent' ? 'selected' : ''; ?>>Urgent</option>
                                            <option value="High" <?php echo ($_GET['priority'] ?? '') == 'High' ? 'selected' : ''; ?>>High</option>
                                            <option value="Medium" <?php echo ($_GET['priority'] ?? '') == 'Medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="Low" <?php echo ($_GET['priority'] ?? '') == 'Low' ? 'selected' : ''; ?>>Low</option>
                                        </select>
                                    </div>
                                    <div class="col-lg-4 col-md-6">
                                        <select class="form-select filter-input" name="status_detail">
                                            <option value="">All Statuses</option>
                                            <option value="Open" <?php echo ($_GET['status_detail'] ?? '') == 'Open' ? 'selected' : ''; ?>>Open</option>
                                            <option value="Scheduled" <?php echo ($_GET['status_detail'] ?? '') == 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                            <option value="In Progress" <?php echo ($_GET['status_detail'] ?? '') == 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                                            <option value="Completed" <?php echo ($_GET['status_detail'] ?? '') == 'Completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="Approved" <?php echo ($_GET['status_detail'] ?? '') == 'Approved' ? 'selected' : ''; ?>>Approved</option>
                                            <option value="Invoiced" <?php echo ($_GET['status_detail'] ?? '') == 'Invoiced' ? 'selected' : ''; ?>>Invoiced</option>
                                            <option value="Cancelled" <?php echo ($_GET['status_detail'] ?? '') == 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                        </div>
                                    <div class="col-lg-4 col-md-12 date-range-custom" style="display: <?php echo ($_GET['date_range'] ?? '') == 'custom' ? 'block' : 'none'; ?>">
                                        <label class="form-label fw-semibold mb-2">
                                            <i class="bi bi-calendar-range me-1"></i>Custom Date Range
                                        </label>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <input type="date" class="form-control filter-input" name="date_from" placeholder="From" value="<?php echo htmlspecialchars($_GET['date_from'] ?? ''); ?>">
                                    </div>
                                            <div class="col-6">
                                                <input type="date" class="form-control filter-input" name="date_to" placeholder="To" value="<?php echo htmlspecialchars($_GET['date_to'] ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Work Orders Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>WO #</th>
                                <th>Vehicle</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th style="padding-right: 30px; text-align: right;">Total Amount</th>
                                <th>Mechanic</th>
                                <th>Start Date</th>
                                <th>Est. Completion</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="workOrdersTableBody">
                            <!-- Table content will be loaded via JavaScript -->
                            <!-- Table content will be loaded via JavaScript -->
                        </tbody>
                    </table>
                </div>

                        <?php 
                // Include pagination component
                $paginationConfig = [
                    'tableBodyId' => 'workOrdersTableBody',
                    'rowsPerPageId' => 'rowsPerPage',
                    'paginationInfoId' => 'paginationInfo',
                    'prevPageBtnId' => 'prevPageBtn',
                    'nextPageBtnId' => 'nextPageBtn'
                ];
                include 'includes/components/pagination.php'; 
                ?>
            </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize pagination
        let pagination;

        document.addEventListener('DOMContentLoaded', function() {
            // Load customers list
            loadCustomers();
            
            pagination = new PaginationManager({
                endpoint: 'work_orders.php',
                tableBodyId: 'workOrdersTableBody',
                loadingMessage: 'Loading work orders...',
                errorMessage: 'Error loading work orders. Please try again.',
                noDataMessage: 'No work orders found',
                loadingColspan: 9,
                currentPage: <?php echo $jsVars['currentPage']; ?>,
                rowsPerPage: <?php echo $jsVars['rowsPerPage']; ?>,
                totalPages: <?php echo $jsVars['totalPages']; ?>,
                totalRecords: <?php echo $jsVars['totalRecords']; ?>,
                currentSearch: '<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>',
                searchFormId: 'searchFilterForm',
                searchInputId: 'searchInput',
                renderDataCallback: renderWorkOrdersTable
            });

        // Form submit handler
        document.getElementById('searchFilterForm').addEventListener('submit', function(e) {
            e.preventDefault();
            applyFilters();
        });

        // Smart filter button handlers
        document.querySelectorAll('.smart-filter-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                
                // Remove active class from all buttons
                document.querySelectorAll('.smart-filter-btn').forEach(b => b.classList.remove('active'));
                
                // Add active class to clicked button
                this.classList.add('active');
                
                // Get filter type and status
                const filterType = this.getAttribute('data-filter');
                const statusValue = this.getAttribute('data-status');
                
                // Update hidden status input
                const statusInput = document.querySelector('input[name="status"]');
                if (statusInput) {
                    statusInput.value = statusValue;
                }
                
                // Clear status detail filter when using smart filters
                const statusDetailSelect = document.querySelector('select[name="status_detail"]');
                if (statusDetailSelect && ['urgent', 'active', 'completed'].includes(filterType)) {
                    statusDetailSelect.value = '';
                }
                
                // Apply the filter
                applyFilters();
            });
            });

        // Apply filters automatically when inputs change
        document.querySelectorAll('.filter-input').forEach(input => {
            input.addEventListener('change', function() {
                applyFilters();
            });
        });
        

        
        // Handle date range selection
        document.querySelector('select[name="date_range"]').addEventListener('change', function() {
            const customDateFields = document.querySelectorAll('.date-range-custom');
            if (this.value === 'custom') {
                customDateFields.forEach(field => field.style.display = 'block');
            } else {
                customDateFields.forEach(field => field.style.display = 'none');
                applyFilters();
            }
        });
        
        // Reset filters
        document.getElementById('resetFilters').addEventListener('click', function() {
                // Clear all form inputs
                const form = document.getElementById('searchFilterForm');
                const searchInput = document.getElementById('searchInput');
                const prioritySelect = document.querySelector('select[name="priority"]');
                const statusDetailSelect = document.querySelector('select[name="status_detail"]');
                const dateRangeSelect = document.querySelector('select[name="date_range"]');
                const dateFromInput = document.querySelector('input[name="date_from"]');
                const dateToInput = document.querySelector('input[name="date_to"]');
                
                // Reset form fields
                if (searchInput) searchInput.value = '';
                if (prioritySelect) prioritySelect.value = '';
                if (statusDetailSelect) statusDetailSelect.value = '';
                if (dateRangeSelect) dateRangeSelect.value = '';
                if (dateFromInput) dateFromInput.value = '';
                if (dateToInput) dateToInput.value = '';
                
                // Hide custom date range fields
                const customDateFields = document.querySelectorAll('.date-range-custom');
                customDateFields.forEach(field => field.style.display = 'none');
                
                // Keep only the current status
            const currentStatus = document.querySelector('input[name="status"]').value;
                const newUrl = `?status=${currentStatus}`;
                window.history.pushState({}, '', newUrl);
                
                // Reset pagination manager
                pagination.currentSearch = '';
                pagination.currentPage = 1;
                pagination.loadData();
            });
        });

        function renderWorkOrdersTable(response, tableBody) {
            const workOrders = response.work_orders || [];
            
            if (!workOrders || workOrders.length === 0) {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="10" class="text-center py-4">
                            <i class="bi bi-clipboard fs-1 text-muted"></i>
                            <p class="mt-3">No work orders found</p>
                        </td>
                    </tr>`;
                return;
            }
            
            tableBody.innerHTML = workOrders.map(wo => {
                const priorityClass = (
                    wo.priority === 'Low' ? 'success' :
                    wo.priority === 'Medium' ? 'primary' :
                    wo.priority === 'High' ? 'warning text-dark' :
                    wo.priority === 'Urgent' ? 'danger' : 'secondary'
                );
                const statusClass = (
                    wo.status === 'Open' ? 'primary' :
                    wo.status === 'Scheduled' ? 'info text-dark' :
                    wo.status === 'In Progress' ? 'warning text-dark' :
                    wo.status === 'Completed' ? 'success' :
                    wo.status === 'Invoiced' ? 'secondary' :
                    wo.status === 'Cancelled' ? 'danger' : 'secondary'
                );
                
                
                const vehicle = `${PaginationManager.escapeHtml(wo.unit_number)} - ${PaginationManager.escapeHtml(wo.year)} ${PaginationManager.escapeHtml(wo.make)} ${PaginationManager.escapeHtml(wo.model)}`;
                const totalAmount = (Number(wo.total_parts_cost || 0) + Number(wo.total_labor_cost || 0));
                const totalText = totalAmount > 0 ? (wo.status === 'Completed' || wo.status === 'Invoiced' ?
                    `$${totalAmount.toFixed(2)}` : `~$${totalAmount.toFixed(2)}`) : 'TBD';
                const est = wo.estimated_completion ? new Date(wo.estimated_completion).toLocaleDateString('en-US', {month:'short', day:'2-digit', year:'numeric'}) : 'Not Set';
                const created = new Date(wo.created_at).toLocaleDateString('en-US', {month:'short', day:'2-digit', year:'numeric'});
                
                return `
                <tr>
                    <td><strong>${PaginationManager.escapeHtml(wo.work_order_number)}</strong></td>
                    <td>
                        <div>
                            ${vehicle}
                            <br>
                            <small class="text-muted">${PaginationManager.escapeHtml(wo.customer_name)}</small>
                        </div>
                    </td>
                    <td><span class="badge bg-${priorityClass}">${PaginationManager.escapeHtml(wo.priority)}</span></td>
                    <td><span class="badge bg-${statusClass}">${PaginationManager.escapeHtml(wo.status)}</span></td>
                    <td style="padding-right:30px;text-align:right;font-weight:500;">${totalText}</td>
                    <td>${PaginationManager.escapeHtml(wo.mechanic_name || 'Not Assigned')}</td>
                    <td>${created}</td>
                    <td>${est}</td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="work_order_view.php?id=${wo.work_order_id}" class="btn btn-outline-primary" title="View"><i class="bi bi-eye"></i></a>
                            ${wo.status !== 'Cancelled' ? `
                                ${wo.status !== 'Approved' && wo.status !== 'Invoiced' ? `<a href="work_order_edit.php?id=${wo.work_order_id}" class="btn btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>` : ''}
                                ${wo.status === 'Approved' ? `<a href="invoice_add.php?work_order_id=${wo.work_order_id}" class="btn btn-outline-success" title="Create Invoice"><i class="bi bi-receipt"></i></a>` : ''}
                                ${wo.status === 'Open' ? `<button type="button" class="btn btn-outline-danger cancel-work-order" title="Cancel Work Order" data-work-order-id="${wo.work_order_id}" data-work-order-number="${PaginationManager.escapeHtml(wo.work_order_number)}"><i class="bi bi-x-circle"></i></button>` : ''}
                            ` : ''}
                        </div>
                    </td>
                </tr>`;
            }).join('');
        }
        
        // Function to apply filters
        function applyFilters() {
            // Get form data
            const form = document.getElementById('searchFilterForm');
            const formData = new FormData(form);
            
            // Build query string
            const params = new URLSearchParams();
            for (const pair of formData.entries()) {
                if (pair[1]) { // Only add non-empty values
                    params.append(pair[0], pair[1]);
                }
            }
            
            // Update URL without reloading
            const newUrl = `?${params.toString()}`;
            window.history.pushState({}, '', newUrl);
            
            // Update pagination manager search value
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                pagination.currentSearch = searchInput.value;
            }
            
            // Reset to first page and reload data
            pagination.currentPage = 1;
            pagination.loadData();
        }



        // Handle cancel work order button clicks using event delegation
        document.addEventListener('click', function(e) {
            const button = e.target.closest('.cancel-work-order');
            if (!button) return;
            
                e.stopPropagation(); // Prevent row click event
                
                const workOrderId = button.getAttribute('data-work-order-id');
                const workOrderNumber = button.getAttribute('data-work-order-number');
                
                // Show SweetAlert2 confirmation
                Swal.fire({
                    title: 'Cancel Work Order?',
                    html: `Are you sure you want to cancel<br><strong>Work Order ${workOrderNumber}</strong>?<br><br><small class="text-muted">This action cannot be undone.</small>`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Yes, Cancel It',
                    cancelButtonText: 'Keep Work Order',
                    focusCancel: true,
                    customClass: {
                        popup: 'swal2-popup-custom'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Disable button and show loading state
                        button.disabled = true;
                        button.innerHTML = '<i class="bi bi-hourglass-split"></i>';
                        
                        // Send AJAX request to cancel the work order
                        const formData = new FormData();
                        formData.append('work_order_id', workOrderId);
                        
                        fetch('api/cancel_work_order.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                // Show success message
                                Swal.fire({
                                    title: 'Cancelled!',
                                    text: 'Work Order has been cancelled successfully.',
                                    icon: 'success',
                                    timer: 2000,
                                    timerProgressBar: true,
                                    showConfirmButton: false
                                }).then(() => {
                                pagination.loadData();
                                updateStatusBadges();
                                });
                            } else {
                                // Show error message
                                Swal.fire({
                                    title: 'Error!',
                                    text: 'Error cancelling work order: ' + data.message,
                                    icon: 'error',
                                    confirmButtonColor: '#dc3545'
                                });
                                // Restore button
                                button.disabled = false;
                                button.innerHTML = '<i class="bi bi-x-circle"></i>';
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            Swal.fire({
                                title: 'Error!',
                                text: 'An error occurred while cancelling the work order.',
                                icon: 'error',
                                confirmButtonColor: '#dc3545'
                            });
                            // Restore button
                            button.disabled = false;
                            button.innerHTML = '<i class="bi bi-x-circle"></i>';
                        });
                    }
                });
            });

        // Function to update status badge counts
        function updateStatusBadges() {
            const url = new URL(window.location);
            const customerFilter = url.searchParams.get('customer_filter') || '';
            const countsUrl = `work_orders.php?counts=1${customerFilter ? '&customer_filter=' + encodeURIComponent(customerFilter) : ''}`;
            
            fetch(countsUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.status_counts) {
                    const counts = data.status_counts;
                    
                    // Update smart filter button badges
                    document.querySelectorAll('.smart-filter-btn').forEach(btn => {
                        const filterType = btn.getAttribute('data-filter');
                        const badge = btn.querySelector('.badge');
                        if (!badge) return;
                        
                        switch(filterType) {
                            case 'all':
                                badge.textContent = counts.all || 0;
                                break;
                            case 'urgent':
                                badge.textContent = counts.urgent || 0;
                                break;
                            case 'active':
                                badge.textContent = counts.active || 0;
                                break;
                            case 'completed':
                                badge.textContent = counts.completed || 0;
                                break;
                        }
                    });
                }
            })
            .catch(err => console.error('Error updating status badges:', err));
        }

        // Customer functionality
        let selectedCustomerId = null;
        
        function loadCustomers() {
            fetch('api/get_customers.php', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderCustomersList(data.customers);
                } else {
                    document.getElementById('customersList').innerHTML = '<div class="p-3 text-center text-muted">Error loading customers</div>';
                }
            })
            .catch(error => {
                console.error('Error loading customers:', error);
                document.getElementById('customersList').innerHTML = '<div class="p-3 text-center text-muted">Error loading customers</div>';
            });
        }
        
        function renderCustomersList(customers) {
            const customersList = document.getElementById('customersList');
            
            if (!customers || customers.length === 0) {
                customersList.innerHTML = '<div class="p-3 text-center text-muted">No customers found</div>';
                return;
            }
            
            customersList.innerHTML = customers.map(customer => {
                const isSelected = selectedCustomerId === customer.customer_id;
                return `
                    <div class="customer-item p-3 border-bottom cursor-pointer ${isSelected ? 'selected' : ''}" 
                         data-customer-id="${customer.customer_id}" 
                         onclick="selectCustomer(${customer.customer_id}, '${customer.name.replace(/'/g, "\\'")}')">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="flex-grow-1">
                                <h6 class="mb-0">${customer.name}</h6>
                            </div>
                            <div class="text-end ms-2">
                                <small class="badge bg-secondary">${customer.vehicle_count || 0}</small>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }
        
        function selectCustomer(customerId, customerName) {
            selectedCustomerId = customerId;
            
            // Update visual selection
            document.querySelectorAll('.customer-item').forEach(item => {
                item.classList.remove('selected');
            });
            
            const selectedItem = document.querySelector(`[data-customer-id="${customerId}"]`);
            if (selectedItem) {
                selectedItem.classList.add('selected');
            }
            
            // Show clear button
            const clearBtn = document.getElementById('clearCustomerSelection');
            if (clearBtn) {
                clearBtn.style.display = 'inline-block';
            }
            
            // Clear work order search field
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = '';
            }
            
            // Apply customer filter without affecting search
            applyCustomerFilter(customerName);
            
            // Update status badges after customer selection
            setTimeout(() => {
                updateStatusBadges();
            }, 500);
        }
        
        function applyCustomerFilter(customerName) {
            // Get form data
            const form = document.getElementById('searchFilterForm');
            const formData = new FormData(form);
            
            // Build query string with customer filter
            const params = new URLSearchParams();
            for (const pair of formData.entries()) {
                if (pair[1]) { // Only add non-empty values
                    params.append(pair[0], pair[1]);
                }
            }
            
            // Add customer filter
            params.set('customer_filter', customerName);
            
            // Update URL without reloading
            const newUrl = `?${params.toString()}`;
            window.history.pushState({}, '', newUrl);
            
            // Reset to first page and reload data
            pagination.currentPage = 1;
            pagination.loadData();
        }
        
        function clearCustomerSelection() {
            selectedCustomerId = null;
            
            // Remove visual selection
            document.querySelectorAll('.customer-item').forEach(item => {
                item.classList.remove('selected');
            });
            
            // Hide clear button
            const clearBtn = document.getElementById('clearCustomerSelection');
            if (clearBtn) {
                clearBtn.style.display = 'none';
            }
            
            // Remove customer filter from URL
            const url = new URL(window.location);
            url.searchParams.delete('customer_filter');
            window.history.pushState({}, '', url);
            
            // Reload data without customer filter
            pagination.currentPage = 1;
            pagination.loadData();
            
            // Update status badges after clearing customer selection
            setTimeout(() => {
                updateStatusBadges();
            }, 500);
        }
        
        // Clear customer selection button
        document.getElementById('clearCustomerSelection').addEventListener('click', function() {
            clearCustomerSelection();
        });
        
        // Filter section toggle
        document.getElementById('filterToggle').addEventListener('click', function() {
            const icon = document.getElementById('filterToggleIcon');
            const filterSection = document.getElementById('filterSection');
            
            // Wait for Bootstrap collapse animation to complete
            setTimeout(() => {
                const isExpanded = filterSection.classList.contains('show');
                
                if (isExpanded) {
                    icon.classList.remove('bi-chevron-down');
                    icon.classList.add('bi-chevron-up');
                } else {
                    icon.classList.remove('bi-chevron-up');
                    icon.classList.add('bi-chevron-down');
                }
            }, 100);
        });
        
        // Customer search functionality
        document.getElementById('customerSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const customerItems = document.querySelectorAll('.customer-item');
            
            customerItems.forEach(item => {
                const customerName = item.querySelector('h6').textContent.toLowerCase();
                
                if (customerName.includes(searchTerm)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });

    </script>



<?php include 'includes/footer.php'; ?> 