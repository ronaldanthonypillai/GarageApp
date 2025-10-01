<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get filter parameters
$search = $_GET['search'] ?? '';
$specialty = $_GET['specialty'] ?? '';
$sort = $_GET['sort'] ?? 'name';
$order = $_GET['order'] ?? 'ASC';

// Validate sort and order parameters
$allowed_sorts = ['name', 'active_work_orders', 'completed_orders'];
$sort = in_array($sort, $allowed_sorts) ? $sort : 'name';
$order = $order === 'DESC' ? 'DESC' : 'ASC';

// Base query with today's stats
$base_query = "
    WITH mechanic_stats AS (
        SELECT 
            m.mechanic_id,
            COUNT(DISTINCT CASE 
                WHEN ma.status != 'Completed' 
                AND DATE(ma.start_datetime) = CURDATE()
                THEN wori.work_order_repair_item_id 
            END) as active_work_orders,
            COUNT(DISTINCT CASE 
                WHEN ma.status = 'Completed' 
                AND DATE(ma.start_datetime) = CURDATE()
                THEN wori.work_order_repair_item_id 
            END) as completed_orders,
            COALESCE(SUM(CASE 
                WHEN DATE(ma.start_datetime) = CURDATE()
                THEN ri.estimated_hours 
                ELSE 0 
            END), 0) as total_hours
        FROM mechanics m
        LEFT JOIN mechanic_assignments ma ON m.mechanic_id = ma.mechanic_id
        LEFT JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        LEFT JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        LEFT JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
        GROUP BY m.mechanic_id
    )
    SELECT 
        m.*,
        ms.active_work_orders,
        ms.completed_orders,
        ms.total_hours,
        GROUP_CONCAT(DISTINCT msp.specialty) as specialties,
        u.username,
        u.email,
        u.status as user_status
    FROM mechanics m
    LEFT JOIN mechanic_stats ms ON m.mechanic_id = ms.mechanic_id
    LEFT JOIN mechanic_specialties msp ON m.mechanic_id = msp.mechanic_id
    LEFT JOIN users u ON m.user_id = u.user_id
    WHERE 1=1
";

$params = [];

// Add search filter
if (!empty($search)) {
    $base_query .= " AND (
        m.name LIKE ? OR 
        m.employee_id LIKE ?
    )";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param]);
}

// Add specialty filter
if (!empty($specialty)) {
    $base_query .= " AND EXISTS (
        SELECT 1 FROM mechanic_specialties ms3 
        WHERE ms3.mechanic_id = m.mechanic_id 
        AND ms3.specialty = ?
    )";
    $params[] = $specialty;
}

$base_query .= " GROUP BY m.mechanic_id, m.name, m.employee_id, m.contact_number, m.status, m.created_at, ms.active_work_orders, ms.completed_orders, ms.total_hours, u.username, u.email, u.status";

// Add sorting
    $base_query .= " ORDER BY $sort $order, m.name ASC";

// Execute query
try {
$stmt = $conn->prepare($base_query);
    if (!$stmt->execute($params)) {
        throw new Exception("Query execution failed: " . implode(" ", $stmt->errorInfo()));
    }
$mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Database error: " . $e->getMessage());
}

// Process mechanic data
foreach ($mechanics as &$mechanic) {
    // Parse specialties
    $mechanic['specialty_list'] = $mechanic['specialties'] 
        ? explode(',', $mechanic['specialties']) 
        : [];
}
unset($mechanic); // Break reference

// Set page title for header
$page_title = "Mechanics";
?>

    <style>
        .mechanic-avatar {
            width: 64px;
            height: 64px;
            background-color: #0d6efd;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            margin-right: 1rem;
        }
        .efficiency-bar {
            height: 8px;
            border-radius: 4px;
            margin: 8px 0;
        }
        .specialty-badge {
            background-color: #e9ecef;
            color: #212529;
            padding: 0.25rem 0.5rem;
            border-radius: 0.25rem;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-weight: 500;
        }
        .status-working {
            background-color: #0d6efd;
            color: white;
        }
        .status-available {
            background-color: #198754;
            color: white;
        }
        .status-inactive {
            background-color: #dc3545;
            color: white;
        }
        .mechanic-card {
            border: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: transform 0.2s, box-shadow 0.2s;
            border-radius: 0.5rem;
        }
        .mechanic-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .container-fluid {
            padding-left: 1rem;
            padding-right: 1rem;
        }
        .btn-primary {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        .btn-primary:hover {
            background-color: #0b5ed7;
            border-color: #0a58ca;
        }
        .btn-outline-primary {
            color: #0d6efd;
            border-color: #0d6efd;
        }
        .btn-outline-primary:hover {
            background-color: #0d6efd;
            color: white;
        }
        .btn-outline-secondary {
            color: #6c757d;
            border-color: #6c757d;
        }
        .btn-outline-secondary:hover {
            background-color: #6c757d;
            color: white;
        }
        .btn-outline-danger {
            color: #dc3545;
            border-color: #dc3545;
        }
        .btn-outline-danger:hover {
            background-color: #dc3545;
            color: white;
        }
        .card {
            border: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-radius: 0.5rem;
        }
        .card-body {
            padding: 1.25rem;
        }
        /* Remove margins */
        .row {
            margin-left: 0;
            margin-right: 0;
        }
        .col-12, .col-md-6, .col-lg-4 {
            padding: 0.75rem;
        }
        
        /* Ensure search and clear buttons are the same size */
        .search-buttons .btn {
            flex: 1;
            min-width: 0;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
    </style>

<?php include 'includes/header.php'; ?>

<div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4 px-3">
            <h2 class="mb-0">Mechanics</h2>
            <a href="mechanic_add.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Add New Mechanic
            </a>
        </div>

        <!-- Search and Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Search</label>
                        <div class="input-group">
                            <input type="text" class="form-control" name="search" id="searchInput"
                                   placeholder="Search by name or ID..." value="<?php echo htmlspecialchars($search); ?>">
                            <button class="btn btn-outline-secondary" type="submit">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Specialty</label>
                        <select class="form-select" name="specialty" id="specialtyFilter" onchange="this.form.submit()">
                            <option value="">All Specialties</option>
                            <?php
                            $specialties = ['Engine', 'Transmission', 'Electrical', 'Brakes', 'Suspension', 'AC/Heating'];
                            foreach ($specialties as $specialty_option) {
                                $selected = $specialty === $specialty_option ? 'selected' : '';
                                echo "<option value=\"$specialty_option\" $selected>$specialty_option</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sort By</label>
                        <select class="form-select" name="sort" id="sortFilter" onchange="this.form.submit()">
                            <option value="name" <?php echo $sort === 'name' ? 'selected' : ''; ?>>Sort by Name</option>
                            <option value="active_work_orders" <?php echo $sort === 'active_work_orders' ? 'selected' : ''; ?>>Sort by Active Orders</option>
                            <option value="completed_orders" <?php echo $sort === 'completed_orders' ? 'selected' : ''; ?>>Sort by Completed Orders</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-flex gap-2 search-buttons">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search"></i> Search
                            </button>
                            <button type="button" class="btn btn-secondary" id="clearFilters">
                                <i class="bi bi-x-circle"></i> Clear
                            </button>
                        </div>
                    </div>
                    <input type="hidden" name="order" value="<?php echo $order === 'ASC' ? 'DESC' : 'ASC'; ?>">
                </form>
            </div>
        </div>

        <!-- Mechanics Grid -->
        <div class="row g-3">
            <?php foreach ($mechanics as $mechanic): ?>
                <div class="col-12 col-md-6 col-lg-3">
                    <div class="card h-100 mechanic-card">
                        <div class="card-body">
                            <!-- Header with Avatar and Basic Info -->
                            <div class="d-flex align-items-start mb-3">
                                <div class="mechanic-avatar">
                                    <i class="bi bi-person-gear fs-1"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h5 class="card-title mb-0"><?php echo htmlspecialchars($mechanic['name']); ?></h5>
                                            <div class="btn-group btn-group-sm mt-1">
                                                <button type="button" class="btn btn-outline-secondary btn-sm" 
                                                        onclick="viewMechanic(<?php echo htmlspecialchars(json_encode($mechanic)); ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-secondary btn-sm"
                                                        onclick="window.location.href='mechanic_edit.php?id=<?php echo $mechanic['mechanic_id']; ?>'">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-danger btn-sm"
                                                        onclick="confirmDelete(<?php echo $mechanic['mechanic_id']; ?>, '<?php echo htmlspecialchars($mechanic['name']); ?>', '<?php echo htmlspecialchars($mechanic['status']); ?>')">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <span class="status-badge <?php 
                                            switch($mechanic['status']) {
                                                case 'Working':
                                                    echo 'status-working';
                                                    break;
                                                case 'Available':
                                                    echo 'status-available';
                                                    break;
                                                default:
                                                    echo 'status-inactive';
                                                    break;
                                            }
                                        ?>">
                                            <?php echo htmlspecialchars($mechanic['status']); ?>
                                        </span>
                                    </div>
                                    <p class="text-muted mb-0">ID: <?php echo htmlspecialchars($mechanic['employee_id'] ?? 'N/A'); ?></p>
                                </div>
                            </div>

                            <!-- User Account Info -->
                            <div class="mb-3">
                                <?php if ($mechanic['username']): ?>
                                    <span class="badge bg-success">
                                        <i class="bi bi-person-check"></i> <?php echo htmlspecialchars($mechanic['username']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning">
                                        <i class="bi bi-person-x"></i> No User Account
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Stats -->
                            <div class="d-flex gap-4 mb-3">
                                <div>
                                    <i class="bi bi-clock"></i>
                                    <?php echo number_format($mechanic['total_hours'], 1); ?> hrs today
                                </div>
                                <div>
                                    <i class="bi bi-tools"></i>
                                    <?php echo $mechanic['completed_orders']; ?> completed today
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="d-flex gap-2">
                                <a href="mechanic_schedule.php?id=<?php echo $mechanic['mechanic_id']; ?>" 
                                   class="btn btn-outline-primary flex-grow-1">
                                    <i class="bi bi-calendar3"></i> SCHEDULE
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>



    <!-- View Mechanic Modal -->
    <div class="modal fade" id="viewMechanicModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Mechanic Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">Name:</div>
                        <div class="col-8" id="viewName"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">Employee ID:</div>
                        <div class="col-8" id="viewEmployeeId"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">Contact Number:</div>
                        <div class="col-8" id="viewContactNumber"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">Specialties:</div>
                        <div class="col-8" id="viewSpecialties"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">Current Status:</div>
                        <div class="col-8" id="viewStatus"></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-4 fw-bold">User Account:</div>
                        <div class="col-8" id="viewUserAccount"></div>
                    </div>
                    <!-- Add QR Code Display -->
                    <div class="row mb-3">
                        <div class="col-12 text-center">
                            <div id="qrCodeContainer" class="d-none">
                                <h6 class="mb-3">Mechanic QR Code</h6>
                                <img id="viewQrCode" src="" alt="Mechanic QR Code" class="img-fluid mb-3" style="max-width: 200px;">
                                <div>
                                    <a id="downloadQrCode" href="" download class="btn btn-primary btn-sm">
                                        <i class="bi bi-download"></i> Download QR Code
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal instances
        const viewModal = new bootstrap.Modal(document.getElementById('viewMechanicModal'));
        let deleteMechanicId = null;

        // Clear filters functionality
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('clearFilters').addEventListener('click', function() {
                // Clear all form inputs
                document.getElementById('searchInput').value = '';
                document.getElementById('specialtyFilter').value = '';
                document.getElementById('sortFilter').value = 'name';
                
                // Redirect to clean URL
                window.location.href = 'mechanics.php';
            });
        });

        function confirmDelete(mechanicId, mechanicName, mechanicStatus) {
            // Check if mechanic is already deactivated
            if (mechanicStatus === 'Inactive') {
                Swal.fire({
                    title: 'Already Deactivated',
                    text: `"${mechanicName}" is already deactivated. You can reactivate them in the edit screen.`,
                    icon: 'info',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#3085d6'
                });
                return;
            }

            Swal.fire({
                title: 'Confirm Deactivation',
                text: `Are you sure you want to deactivate "${mechanicName}"?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, deactivate!',
                cancelButtonText: 'Cancel',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
            deleteMechanicId = mechanicId;
                    deleteMechanic();
                }
            });
        }

        function deleteMechanic() {
            if (!deleteMechanicId) return;

            fetch('api/delete_mechanic.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ mechanic_id: deleteMechanicId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: 'Mechanic has been deactivated successfully.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                    window.location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Cannot Deactivate Mechanic',
                        text: data.message || 'Error deactivating mechanic',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#3085d6'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while deactivating the mechanic. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
        }

        function viewMechanic(mechanic) {
            fetch(`api/get_mechanic.php?id=${mechanic.mechanic_id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const mechanic = data.data;
                    document.getElementById('viewName').textContent = mechanic.name;
                    document.getElementById('viewEmployeeId').textContent = mechanic.employee_id;
                    document.getElementById('viewContactNumber').textContent = mechanic.contact_number || 'N/A';
                    document.getElementById('viewSpecialties').textContent = mechanic.specialties || 'None';
                    document.getElementById('viewStatus').textContent = mechanic.status;
                    
                    // Handle user account display
                    if (mechanic.username) {
                        document.getElementById('viewUserAccount').innerHTML = 
                            `<span class="badge bg-success">${mechanic.username} (${mechanic.email})</span>`;
                    } else {
                        document.getElementById('viewUserAccount').innerHTML = 
                            '<span class="badge bg-warning">No user account linked</span>';
                    }
                    
                    // Handle QR Code display
                    const qrCodeContainer = document.getElementById('qrCodeContainer');
                    const qrCodeImage = document.getElementById('viewQrCode');
                    const downloadQrCode = document.getElementById('downloadQrCode');
                    
                    if (mechanic.qr_code_path) {
                        qrCodeImage.src = mechanic.qr_code_path;
                        downloadQrCode.href = mechanic.qr_code_path;
                        qrCodeContainer.classList.remove('d-none');
                    } else {
                        qrCodeContainer.classList.add('d-none');
                    }
                    
                    viewModal.show();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error!',
                        text: data.message || 'Error loading mechanic details',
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
                    text: 'Error loading mechanic details. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
        }
    </script>

<?php include 'includes/footer.php'; ?> 