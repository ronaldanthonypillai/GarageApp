<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Get filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$type = isset($_GET['type']) ? $_GET['type'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Initialize PaginationHelper
$paginationHelper = new PaginationHelper($conn);

// Get vehicle types for filter
$stmt = $conn->prepare("SELECT vehicle_type_id, name FROM vehicle_types ORDER BY name");
$stmt->execute();
$vehicle_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build WHERE conditions for search and filter
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $searchParam = '%' . $search . '%';
    $where_conditions[] = "(v.make LIKE ? OR v.model LIKE ? OR v.vin LIKE ? OR v.unit_number LIKE ? OR c.name LIKE ?)";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
}

if (!empty($type)) {
    $where_conditions[] = "v.vehicle_type_id = ?";
    $params[] = $type;
}

if (!empty($status)) {
    $where_conditions[] = "v.status = ?";
    $params[] = $status;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Build base queries
$countQuery = "
    SELECT COUNT(v.vehicle_id) as total
    FROM vehicles v
    JOIN customers c ON v.customer_id = c.customer_id
    JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    {$where_clause}
";

$dataQuery = "
    SELECT 
        v.vehicle_id,
        v.year,
        v.make,
        v.model,
        v.trim,
        v.vin,
        v.unit_number,
        COALESCE(v.status, 'Unknown') as status,
        c.name as customer_name,
        vt.name as vehicle_type
    FROM vehicles v
    JOIN customers c ON v.customer_id = c.customer_id
    JOIN vehicle_types vt ON v.vehicle_type_id = vt.vehicle_type_id
    {$where_clause}
";

// Calculate pagination
$paginationHelper->calculatePagination($countQuery, $params);

// Check if this is an AJAX request
if ($paginationHelper->isAjaxRequest()) {
    // Get data with pagination
    $dataQueryResult = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY v.created_at DESC");
    $vehicles = $paginationHelper->executeDataQuery($dataQueryResult['query'], $dataQueryResult['params']);
    
    // Send AJAX response
    $paginationHelper->sendAjaxResponse($vehicles, 'vehicles');
}

// Set page title for header
$page_title = "Vehicles";
?>

<?php include 'includes/header.php'; ?>

<style>
        .search-buttons .btn {
            height: 38px;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.375rem 0.75rem;
            font-weight: 500;
            font-size: 1rem;
            line-height: 1.5;
        }
        .search-buttons {
            display: flex;
            gap: 0.5rem;
        }
        .search-buttons .btn-primary,
        .search-buttons .btn-secondary {
            flex: 1;
            min-width: auto;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .search-buttons .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .btn-primary, .btn-secondary {
            border-radius: 0.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .btn-primary:hover, .btn-secondary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
</style>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <h2 class="mb-0">Vehicles</h2>
            <a href="vehicle_add.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Add Vehicle
            </a>
        </div>

        <!-- Message Container -->
        <div id="messageContainer" class="alert d-none mb-4">
        </div>

        <!-- Search and Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form id="searchForm" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" id="searchInput" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search by make, model, VIN, unit number, or customer">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Vehicle Type</label>
                        <select class="form-select" id="typeFilter" name="type">
                            <option value="">All Vehicle Types</option>
                            <?php foreach ($vehicle_types as $vtype): ?>
                                <option value="<?php echo $vtype['vehicle_type_id']; ?>"
                                        <?php echo ($type == $vtype['vehicle_type_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($vtype['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="statusFilter" name="status">
                            <option value="">All Statuses</option>
                            <option value="Drivable" <?php echo ($status === 'Drivable') ? 'selected' : ''; ?>>Drivable</option>
                            <option value="In Service" <?php echo ($status === 'In Service') ? 'selected' : ''; ?>>In Service</option>
                            <option value="Out of Service" <?php echo ($status === 'Out of Service') ? 'selected' : ''; ?>>Out of Service</option>
                            <option value="Scrapped" <?php echo ($status === 'Scrapped') ? 'selected' : ''; ?>>Scrapped</option>
                        </select>
                    </div>
                    <div class="col-md-2 search-buttons">
                        <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search"></i> Search
                            </button>
                        <button type="button" id="clearSearch" class="btn btn-secondary">
                                <i class="bi bi-x-circle"></i> Clear
                            </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Vehicles Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Vehicle</th>
                                <th>Customer</th>
                                <th>Type</th>
                                <th>VIN</th>
                                <th>Unit #</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="vehiclesTableBody">
                            <!-- Table content will be loaded via JavaScript -->
                            <tr id="loadingRow">
                                    <td colspan="7" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                            </div>
                                    <p class="mt-2">Loading vehicles...</p>
                                        </td>
                                    </tr>
                        </tbody>
                    </table>
                </div>

                <?php
                // Configure pagination component
                $paginationConfig = [
                    'tableBodyId' => 'vehiclesTableBody',
                    'rowsPerPageId' => 'rowsPerPage',
                    'paginationInfoId' => 'paginationInfo',
                    'prevPageBtnId' => 'prevPageBtn',
                    'nextPageBtnId' => 'nextPageBtn',
                    'pageSizeOptions' => [10, 25, 50, 100]
                ];
                include 'includes/components/pagination.php';
                ?>

            </div>
        </div>
    </div>



    <script>
        let vehicleIdToDelete = null;
        let vehicleNameToDelete = null;
        let pagination = null;

        document.addEventListener('DOMContentLoaded', function() {
            
            // Initialize pagination with new component
            pagination = new PaginationManager({
                endpoint: 'vehicles.php',
                tableBodyId: 'vehiclesTableBody',
                searchFormId: 'searchForm',
                searchInputId: 'searchInput',
                clearSearchBtnId: 'clearSearch',
                loadingMessage: 'Loading vehicles...',
                errorMessage: 'Error loading vehicles. Please try again.',
                noDataMessage: 'No vehicles found',
                loadingColspan: 7,
                currentPage: <?php echo $paginationHelper->getJavaScriptVars()['currentPage']; ?>,
                rowsPerPage: <?php echo $paginationHelper->getJavaScriptVars()['rowsPerPage']; ?>,
                totalPages: <?php echo $paginationHelper->getJavaScriptVars()['totalPages']; ?>,
                totalRecords: <?php echo $paginationHelper->getJavaScriptVars()['totalRecords']; ?>,
                renderDataCallback: renderVehiclesTable
            });

            // Add event listeners for filters
            document.getElementById('typeFilter').addEventListener('change', function() {
                const url = new URL(window.location);
                if (this.value) {
                    url.searchParams.set('type', this.value);
                } else {
                    url.searchParams.delete('type');
                }
                window.history.replaceState({}, '', url);
                pagination.currentPage = 1;
                pagination.loadData();
            });

            document.getElementById('statusFilter').addEventListener('change', function() {
                const url = new URL(window.location);
                if (this.value) {
                    url.searchParams.set('status', this.value);
                } else {
                    url.searchParams.delete('status');
                }
                window.history.replaceState({}, '', url);
                pagination.currentPage = 1;
                pagination.loadData();
            });
        });

        function renderVehiclesTable(data, tableBody) {
            const vehicles = data.vehicles || [];
            // Clear any existing rows (including the loading row)
            tableBody.innerHTML = '';

            if (vehicles.length === 0) {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center py-4">
                            <i class="bi bi-truck fs-1 text-muted"></i>
                            <p class="mt-3">No vehicles found</p>
                        </td>
                    </tr>`;
                return;
            }

            vehicles.forEach(vehicle => {
                const vehicleName = `${vehicle.year} ${vehicle.make} ${vehicle.model} ${vehicle.trim && vehicle.trim !== 'N/A' ? vehicle.trim : ''}`.trim();
                const status = vehicle.status || 'Unknown';
                let statusClass = 'secondary';
                switch(status.toLowerCase()) {
                    case 'drivable': statusClass = 'success'; break;
                    case 'out of service': statusClass = 'danger'; break;
                    case 'in service': statusClass = 'warning text-dark'; break;
                    case 'scrapped': statusClass = 'secondary'; break;
                }
                
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${PaginationManager.escapeHtml(vehicleName)}</td>
                    <td>${PaginationManager.escapeHtml(vehicle.customer_name)}</td>
                    <td>${PaginationManager.escapeHtml(vehicle.vehicle_type)}</td>
                    <td>${PaginationManager.escapeHtml(vehicle.vin)}</td>
                    <td>${PaginationManager.escapeHtml(vehicle.unit_number)}</td>
                        <td>
                            <span class="badge bg-${statusClass}">
                            ${PaginationManager.escapeHtml(status)}
                            </span>
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="vehicle_view.php?id=${vehicle.vehicle_id}" 
                               class="btn btn-outline-primary" title="View">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="vehicle_edit.php?id=${vehicle.vehicle_id}" 
                               class="btn btn-outline-secondary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" 
                                        class="btn btn-outline-danger"
                                onclick="deleteVehicle(${vehicle.vehicle_id}, '${PaginationManager.escapeHtml(vehicleName)}')"
                                    title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                    </td>`;
                tableBody.appendChild(row);
            });
        }

        function deleteVehicle(vehicleId, vehicleName) {
            Swal.fire({
                title: 'Confirm Delete',
                text: `Are you sure you want to delete the vehicle "${vehicleName}"?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete!',
                cancelButtonText: 'Cancel',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
            vehicleIdToDelete = vehicleId;
            vehicleNameToDelete = vehicleName;
                    performVehicleDelete();
                }
            });
        }

        function performVehicleDelete() {
            fetch('api/delete_vehicle.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ vehicle_id: vehicleIdToDelete })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: `Vehicle "${vehicleNameToDelete}" has been deleted successfully.`,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        pagination.refresh();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Delete Failed',
                        text: data.message || 'Error deleting vehicle. Please try again.',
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
                    text: 'An error occurred while deleting the vehicle. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
        }

        // Clear all filters
        document.getElementById('clearSearch').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('typeFilter').value = '';
            document.getElementById('statusFilter').value = '';
            
            const url = new URL(window.location);
            url.searchParams.delete('search');
            url.searchParams.delete('type');
            url.searchParams.delete('status');
            window.history.replaceState({}, '', url);
            
            pagination.currentSearch = '';
            pagination.currentPage = 1;
            pagination.loadData();
        });
    </script>

<?php include 'includes/footer.php'; ?> 