<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Read filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'name';

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Build base queries with optional search filter
$whereClause = '';
$params = [];
if (!empty($search)) {
    $whereClause = ' WHERE vt.name LIKE ? OR vt.description LIKE ?';
    $searchParam = "%{$search}%";
    $params = [$searchParam, $searchParam];
}

$countQuery = "SELECT COUNT(*) as total FROM vehicle_types vt{$whereClause}";

$dataQuery = "
    SELECT 
        vt.*,
        (SELECT COUNT(*) FROM vehicles v WHERE v.vehicle_type_id = vt.vehicle_type_id) as vehicle_count,
        (SELECT COUNT(*)
         FROM vehicles v 
         JOIN work_orders wo ON wo.vehicle_id = v.vehicle_id
         JOIN work_order_repair_items wori ON wori.work_order_id = wo.work_order_id
         WHERE v.vehicle_type_id = vt.vehicle_type_id) as repair_item_count
    FROM vehicle_types vt
    {$whereClause}
";

// Calculate pagination totals
$paginationHelper->calculatePagination($countQuery, $params);

// If AJAX, return paginated data
if ($paginationHelper->isAjaxRequest()) {
    // Determine ORDER BY based on sort
    $orderBy = '';
switch ($sort) {
    case 'name_desc':
            $orderBy = 'ORDER BY vt.name DESC';
        break;
    case 'vehicles_high':
            $orderBy = 'ORDER BY vehicle_count DESC, vt.name ASC';
        break;
    case 'vehicles_low':
            $orderBy = 'ORDER BY vehicle_count ASC, vt.name ASC';
        break;
    default:
            $orderBy = 'ORDER BY vt.name ASC';
    }

    $data = $paginationHelper->buildDataQuery($dataQuery, $params, $orderBy);
    $vehicle_types = $paginationHelper->executeDataQuery($data['query'], $data['params']);
    $paginationHelper->sendAjaxResponse($vehicle_types, 'vehicle_types');
}

// Set page title for header
$page_title = "Vehicle Types";
?>

<?php include 'includes/header.php'; ?>

    <div class="container-fluid">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <div>
                <h2 class="mb-0">Vehicle Types</h2>
                <p class="text-muted mb-0">Manage your vehicle categories and classifications</p>
            </div>
            <a href="vehicle_type_add.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Add Vehicle Type
            </a>
        </div>

        <!-- Message Container -->
        <div id="messageContainer" class="alert d-none mb-4">
        </div>

        <!-- Search and Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" class="form-control" id="searchInput" 
                                   value="<?php echo htmlspecialchars($search); ?>"
                                   placeholder="Search vehicle types by name or description...">
                        </div>
                    </div>
                        <div class="col-md-4">
                            <select class="form-select" id="sortSelect">
                            <option value="name" <?php echo $sort === 'name' ? 'selected' : ''; ?>>Sort by Name (A-Z)</option>
                            <option value="name_desc" <?php echo $sort === 'name_desc' ? 'selected' : ''; ?>>Sort by Name (Z-A)</option>
                            <option value="vehicles_high" <?php echo $sort === 'vehicles_high' ? 'selected' : ''; ?>>Sort by Most Vehicles</option>
                            <option value="vehicles_low" <?php echo $sort === 'vehicles_low' ? 'selected' : ''; ?>>Sort by Least Vehicles</option>
                            </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vehicle Types Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Vehicles</th>
                                <th>Repair Items</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="vehicleTypesTableBody">
                            <!-- Table content will be loaded via JavaScript -->
                            <tr id="loadingRow">
                                <td colspan="5" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2">Loading vehicle types...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php
                // Configure pagination component
                $paginationConfig = [
                    'tableBodyId' => 'vehicleTypesTableBody',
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
        let vehicleTypeIdToDelete = null;
        let vehicleTypeNameToDelete = null;
        let pagination = null;
        let searchTimeout = null;

        document.addEventListener('DOMContentLoaded', function() {
            
            // Initialize shared PaginationManager
            pagination = new PaginationManager({
                endpoint: 'vehicle_types.php',
                tableBodyId: 'vehicleTypesTableBody',
                loadingMessage: 'Loading vehicle types...',
                errorMessage: 'Error loading vehicle types. Please try again.',
                noDataMessage: 'No vehicle types found matching your criteria',
                loadingColspan: 5,
                rowsPerPageId: 'rowsPerPage',
                paginationInfoId: 'paginationInfo',
                prevPageBtnId: 'prevPageBtn',
                nextPageBtnId: 'nextPageBtn',
                searchFormId: null,
                renderDataCallback: renderVehicleTypesTable
            });
            
            // Wire up search and sort controls
            setupEventListeners();
            });

        function setupEventListeners() {
            const searchInput = document.getElementById('searchInput');
            const sortSelect = document.getElementById('sortSelect');

            // Debounced search
            if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                        pagination.setSearch(this.value || '');
                    }, 300);
                });
            }

            // Sort change updates URL param and refreshes
            if (sortSelect) {
                sortSelect.addEventListener('change', function() {
                    const url = new URL(window.location.href);
                    url.searchParams.set('sort', this.value);
                    window.history.replaceState({}, '', url);
                    pagination.refresh();
                });
            }
        }

        function renderVehicleTypesTable(data, tableBody) {
            const vehicleTypes = data.vehicle_types || [];
            tableBody.innerHTML = '';

            if (vehicleTypes.length === 0) {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="5" class="text-center py-4">
                            <i class="bi bi-truck fs-1 text-muted"></i>
                            <p class="mt-3">No vehicle types found matching your criteria</p>
                        </td>
                    </tr>`;
                return;
            }

            vehicleTypes.forEach(type => {
                const row = document.createElement('tr');
                row.innerHTML = `
                        <td>
                            <div class="d-flex align-items-center">
                                <i class="bi bi-truck me-2 text-primary"></i>
                                ${escapeHtml(type.name)}
                            </div>
                        </td>
                        <td>${escapeHtml(type.description)}</td>
                        <td>
                            <span class="badge bg-success">
                                ${type.vehicle_count} vehicles
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-secondary">
                                ${type.repair_item_count} items
                            </span>
                        </td>
                        <td>
                            <div class="btn-group">
                                <a href="vehicle_type_edit.php?id=${type.vehicle_type_id}" 
                                   class="btn btn-sm btn-outline-primary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" 
                                        class="btn btn-sm btn-outline-danger"
                                    onclick="deleteVehicleType(${type.vehicle_type_id}, '${escapeHtml(type.name)}')"
                                        title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                    </td>`;
                tableBody.appendChild(row);
            });
        }
        
        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return str.toString()
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }

        function deleteVehicleType(id, name) {
            Swal.fire({
                title: 'Confirm Delete',
                text: `Are you sure you want to delete the vehicle type "${name}"?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete!',
                cancelButtonText: 'Cancel',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
            vehicleTypeIdToDelete = id;
            vehicleTypeNameToDelete = name;
                    performVehicleTypeDelete();
                }
            });
        }

        function performVehicleTypeDelete() {
            const formData = new FormData();
            formData.append('vehicle_type_id', vehicleTypeIdToDelete);

            fetch('api/delete_vehicle_type.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: `Vehicle type "${vehicleTypeNameToDelete}" has been deleted successfully.`,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        pagination.refresh();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Delete Failed',
                        text: data.message || 'Error deleting vehicle type. Please try again.',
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
                    text: 'An error occurred while deleting the vehicle type. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
        }
    </script>

<?php include 'includes/footer.php'; ?> 