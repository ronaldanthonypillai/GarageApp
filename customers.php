<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Set page title for header
$page_title = "Customers";

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Get search and sort parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'name';

// Build base query with search
$baseWhereClause = "1=1";
$params = [];

if (!empty($search)) {
    $searchConditions = [
        'c.name LIKE ?',
        'c.contact_person LIKE ?', 
        'c.phone LIKE ?',
        'c.email LIKE ?',
        'c.address LIKE ?',
        'c.city LIKE ?',
        'c.state LIKE ?',
        'c.postal_code LIKE ?'
    ];
    $baseWhereClause .= " AND (" . implode(" OR ", $searchConditions) . ")";
    
    // Add search parameter multiple times for each condition
    $searchParam = "%{$search}%";
    for ($i = 0; $i < count($searchConditions); $i++) {
        $params[] = $searchParam;
    }
}

// Build count query
$countQuery = "SELECT COUNT(DISTINCT c.customer_id) as total FROM customers c WHERE {$baseWhereClause}";
$countQueryData = $paginationHelper->buildCountQuery($countQuery, $params);

// Calculate pagination
$paginationHelper->calculatePagination($countQueryData['query'], $countQueryData['params']);

// Build main data query
$dataQuery = "SELECT c.*, 
        (SELECT COUNT(*) FROM vehicles v WHERE v.customer_id = c.customer_id) as vehicle_count,
        (SELECT COUNT(*) FROM work_orders wo WHERE wo.customer_id = c.customer_id) as work_order_count
 FROM customers c WHERE {$baseWhereClause}";

// Build ORDER BY clause based on sort parameter
$orderBy = "ORDER BY ";
switch ($sort) {
    case 'vehicle_count':
        $orderBy .= "vehicle_count DESC, c.name ASC";
        break;
    case 'work_order_count':
        $orderBy .= "work_order_count DESC, c.name ASC";
        break;
    default:
        $orderBy .= "c.name ASC";
        break;
}

$dataQueryData = $paginationHelper->buildDataQuery($dataQuery, $params, $orderBy);

// Execute data query
$customers = $paginationHelper->executeDataQuery($dataQueryData['query'], $dataQueryData['params']);

// If AJAX request, return JSON
if ($paginationHelper->isAjaxRequest()) {
    $paginationHelper->sendAjaxResponse($customers, 'customers');
}

// Get variables for JavaScript initialization
$jsVars = $paginationHelper->getJavaScriptVars();

// Include header
include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 px-3">
    <div>
        <h2 class="mb-0">
            <i class="bi bi-people me-2"></i>Customers
        </h2>
        <p class="text-muted mb-0">Manage your customer database</p>
    </div>
    <a href="customer_add.php" class="btn btn-primary">
        <i class="bi bi-plus-circle"></i> Add Customer
    </a>
</div>

        <!-- Message Container -->
<div id="messageContainer" class="alert d-none mb-4 mx-3">
        </div>

        <!-- Search and Sort -->
<div class="card mb-4 mx-3">
            <div class="card-body">
                <form id="searchForm" class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label">Search Customers</label>
                        <input type="text" class="form-control" name="search" id="searchInput"
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search by name, contact person, phone, email, or address">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sort By</label>
                        <select class="form-select" name="sort" id="sortFilter">
                            <option value="name" <?php echo ($sort ?? 'name') === 'name' ? 'selected' : ''; ?>>Name (A-Z)</option>
                            <option value="vehicle_count" <?php echo ($sort ?? '') === 'vehicle_count' ? 'selected' : ''; ?>>Most Vehicles</option>
                            <option value="work_order_count" <?php echo ($sort ?? '') === 'work_order_count' ? 'selected' : ''; ?>>Most Work Orders</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="bi bi-search"></i> Search
                        </button>
                        <button type="button" id="clearSearch" class="btn btn-outline-secondary flex-fill">
                            <i class="bi bi-x-circle"></i> Clear
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Customers Table -->
<div class="card mx-3">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="bi bi-table me-2"></i>Customer Directory
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th><i class="bi bi-building me-1"></i>Company</th>
                                <th><i class="bi bi-person me-1"></i>Contact</th>
                                <th><i class="bi bi-envelope me-1"></i>Email</th>
                                <th><i class="bi bi-telephone me-1"></i>Phone</th>
                                <th><i class="bi bi-geo-alt me-1"></i>Location</th>
                                <th><i class="bi bi-graph-up me-1"></i>Stats</th>
                                <th><i class="bi bi-gear me-1"></i>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="customersTableBody">
                            <!-- Table content will be loaded via JavaScript -->
                            <tr id="loadingRow">
                                <td colspan="7" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2">Loading customers...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php 
                // Include pagination component
                $paginationConfig = [
                    'tableBodyId' => 'customersTableBody',
                    'rowsPerPageId' => 'rowsPerPage',
                    'paginationInfoId' => 'paginationInfo',
                    'prevPageBtnId' => 'prevPageBtn',
                    'nextPageBtnId' => 'nextPageBtn'
                ];
                include 'includes/components/pagination.php'; 
                ?>

        </div>
    </div>


    
    <script>
    let deleteCustomerId = null;
    let deleteCustomerName = null;
let pagination = null;

    document.addEventListener('DOMContentLoaded', function() {
        
    // Initialize pagination with new component
    pagination = new PaginationManager({
        endpoint: 'customers.php',
        tableBodyId: 'customersTableBody',
        searchFormId: 'searchForm',
        searchInputId: 'searchInput',
        clearSearchBtnId: 'clearSearch',
        loadingMessage: 'Loading customers...',
        errorMessage: 'Error loading customers. Please try again.',
        noDataMessage: 'No customers found',
        loadingColspan: 7,
        currentPage: <?php echo $jsVars['currentPage']; ?>,
        rowsPerPage: <?php echo $jsVars['rowsPerPage']; ?>,
        totalPages: <?php echo $jsVars['totalPages']; ?>,
        totalRecords: <?php echo $jsVars['totalRecords']; ?>,
        renderDataCallback: renderCustomersTable
    });

    // Sort filter change handler
    document.getElementById('sortFilter').addEventListener('change', function() {
        // Update URL with sort parameter
        const url = new URL(window.location);
        if (this.value && this.value !== 'name') {
            url.searchParams.set('sort', this.value);
        } else {
            url.searchParams.delete('sort');
        }
        window.history.replaceState({}, '', url);
        
        pagination.currentPage = 1;
        pagination.loadData();
    });

    // Enhanced clear button functionality
    document.getElementById('clearSearch').addEventListener('click', function() {
        document.getElementById('searchInput').value = '';
        document.getElementById('sortFilter').value = 'name';
        
        // Clear URL parameters
        const url = new URL(window.location);
        url.searchParams.delete('search');
        url.searchParams.delete('sort');
        window.history.replaceState({}, '', url);
        
        pagination.currentSearch = '';
        pagination.currentPage = 1;
        pagination.loadData();
    });
});

function renderCustomersTable(data, tableBody) {
    const customers = data.customers || [];
        tableBody.innerHTML = '';

        if (customers.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center py-4">
                        <i class="bi bi-people fs-1 text-muted"></i>
                        <p class="mt-3">No customers found</p>
                    </td>
                </tr>`;
            return;
        }

        customers.forEach(customer => {
            const location = [customer.city, customer.state].filter(Boolean).join(', ');
            const row = document.createElement('tr');
            row.innerHTML = `
            <td>${PaginationManager.escapeHtml(customer.name)}</td>
            <td>${PaginationManager.escapeHtml(customer.contact_person || 'N/A')}</td>
            <td>${PaginationManager.escapeHtml(customer.email || 'N/A')}</td>
            <td>${PaginationManager.escapeHtml(customer.phone || 'N/A')}</td>
            <td>${PaginationManager.escapeHtml(location || 'N/A')}</td>
                <td>
                    <span class="badge bg-success me-2" title="Vehicles">
                        <i class="bi bi-truck"></i> ${customer.vehicle_count}
                    </span>
                    <span class="badge bg-dark" title="Work Orders">
                        <i class="bi bi-tools"></i> ${customer.work_order_count}
                    </span>
                </td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <a href="customer_view.php?id=${customer.customer_id}" 
                           class="btn btn-outline-primary" title="View">
                            <i class="bi bi-eye"></i>
                        </a>
                        <a href="customer_edit.php?id=${customer.customer_id}" 
                           class="btn btn-outline-secondary" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <button type="button" 
                                class="btn btn-outline-danger"
                            onclick="deleteCustomer(${customer.customer_id}, '${PaginationManager.escapeHtml(customer.name)}')"
                                title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>`;
            tableBody.appendChild(row);
        });
    }

    function deleteCustomer(customerId, customerName) {
        Swal.fire({
            title: 'Confirm Delete',
            text: `Are you sure you want to delete the customer "${customerName}"?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, delete!',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
        deleteCustomerId = customerId;
        deleteCustomerName = customerName;
                performDelete();
            }
        });
    }

    function performDelete() {
        fetch('api/delete_customer.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ customer_id: deleteCustomerId })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: `Customer "${deleteCustomerName}" has been deleted successfully.`,
                    timer: 2000,
                    showConfirmButton: false
                }).then(() => {
                pagination.refresh();
                });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Delete Failed',
                    text: data.message || 'Error deleting customer. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: 'An error occurred while deleting the customer. Please try again.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#d33'
            });
        });
    }
    </script>

<?php include 'includes/footer.php'; ?> 