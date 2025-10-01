<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'config/database.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

// Get filter parameters
$search = $_GET['search'] ?? '';
$role = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';

// Build query
$query = "
    SELECT 
        u.user_id,
        u.username,
        u.email,
        u.role,
        u.status,
        u.last_login,
        u.created_at,
        u.failed_attempts,
        u.profile_picture,
        m.mechanic_id,
        m.name as mechanic_name,
        m.employee_id
    FROM users u
    LEFT JOIN mechanics m ON u.user_id = m.user_id
    WHERE 1=1
";

$params = [];

if ($search) {
    $query .= " AND (username LIKE ? OR email LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
}

if ($role) {
    $query .= " AND role = ?";
    $params[] = $role;
}

if ($status) {
    $query .= " AND status = ?";
    $params[] = $status;
}

$query .= " ORDER BY username";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "User Management";
include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 px-3">
        <h2 class="mb-0">User Management</h2>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus"></i> Add New User
        </button>
    </div>

    <!-- Filters -->
    <div class="card mb-4 mx-3">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <div class="input-group">
                        <input type="text" class="form-control" name="search" 
                               placeholder="Search by username or email" 
                               value="<?php echo htmlspecialchars($search); ?>">
                        <button class="btn btn-outline-secondary" type="submit">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-3">
                    <select class="form-select" name="role" onchange="this.form.submit()">
                        <option value="">All Roles</option>
                        <?php
                        $roles_stmt = $conn->prepare("SELECT name FROM roles ORDER BY name");
                        $roles_stmt->execute();
                        while ($role_row = $roles_stmt->fetch(PDO::FETCH_ASSOC)) {
                            $selected = ($role === $role_row['name']) ? 'selected' : '';
                            echo '<option value="' . htmlspecialchars($role_row['name']) . '" ' . $selected . '>' . 
                                 htmlspecialchars(ucfirst($role_row['name'])) . '</option>';
                        }
                        ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select class="form-select" name="status" onchange="this.form.submit()">
                        <option value="">All Statuses</option>
                        <option value="active" <?php echo ($status === 'active') ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo ($status === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        <option value="suspended" <?php echo ($status === 'suspended') ? 'selected' : ''; ?>>Suspended</option>
                        <option value="pending" <?php echo ($status === 'pending') ? 'selected' : ''; ?>>Pending</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-outline-secondary" onclick="window.location.href='users.php'">
                        Reset
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="card mx-3">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Mechanic Profile</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <i class="bi bi-person-circle me-2"></i>
                                        <?php echo htmlspecialchars($user['username']); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $user['role'] === 'admin' ? 'danger' : 'primary'; ?>">
                                        <?php echo htmlspecialchars(ucfirst($user['role'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'mechanic' && $user['mechanic_id']): ?>
                                        <span class="badge bg-success">
                                            <i class="bi bi-tools"></i> <?php echo htmlspecialchars($user['mechanic_name']); ?>
                                        </span>
                                    <?php elseif ($user['role'] === 'mechanic'): ?>
                                        <span class="badge bg-warning">
                                            <i class="bi bi-tools"></i> No Profile
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo match($user['status']) {
                                            'active' => 'success',
                                            'inactive' => 'secondary',
                                            'suspended' => 'warning',
                                            'pending' => 'info',
                                            default => 'secondary'
                                        };
                                    ?>">
                                        <?php echo htmlspecialchars(ucfirst($user['status'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                    if ($user['last_login']) {
                                        echo date('M j, Y g:i A', strtotime($user['last_login']));
                                    } else {
                                        echo '<span class="text-muted">Never</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary me-1" 
                                            onclick='editUser(<?php echo json_encode($user); ?>)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" 
                                            onclick="confirmDelete(<?php echo $user['user_id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>', '<?php echo htmlspecialchars($user['status']); ?>')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addUserForm">
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" name="username" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" class="form-control" name="password" required 
                               minlength="8"
                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}"
                               title="Password must be at least 8 characters long and contain at least one number, one uppercase letter, and one lowercase letter">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select class="form-select" name="role" id="userRole" required onchange="handleRoleChange()">
                            <?php
                            $roles_stmt = $conn->prepare("SELECT name, description FROM roles ORDER BY name");
                            $roles_stmt->execute();
                            while ($role_row = $roles_stmt->fetch(PDO::FETCH_ASSOC)) {
                                echo '<option value="' . htmlspecialchars($role_row['name']) . '">' . 
                                     htmlspecialchars(ucfirst($role_row['name'])) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    
                    <!-- Mechanic Profile Section -->
                    <div id="mechanicProfileSection" style="display: none;">
                        <div class="card">
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label">Mechanic Profile <span class="text-danger">*</span></label>
                                    <small class="form-text text-muted d-block mb-2">Link to existing mechanic or create new profile with name and employee ID</small>
                                    <select class="form-select" name="mechanic_option" id="mechanicOption" onchange="handleMechanicOption()">
                                        <option value="">-- Select Option --</option>
                                        <option value="existing">Link to Existing Mechanic</option>
                                        <option value="new">Create New Mechanic Profile</option>
                                    </select>
                                </div>
                                
                                <!-- Existing Mechanic Selection -->
                                <div id="existingMechanicSection" style="display: none;">
                                    <div class="mb-3">
                                        <label class="form-label">Select Existing Mechanic <span class="text-danger">*</span></label>
                                        <select class="form-select" name="existing_mechanic_id" id="existingMechanicId">
                                            <option value="">-- Choose Mechanic --</option>
                                            <?php
                                            // Get mechanics without user accounts
                                            $stmt = $conn->prepare("
                                                SELECT m.mechanic_id, m.name, m.employee_id 
                                                FROM mechanics m 
                                                LEFT JOIN users u ON m.user_id = u.user_id 
                                                WHERE u.user_id IS NULL 
                                                ORDER BY m.name
                                            ");
                                            $stmt->execute();
                                            while ($mechanic = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                                echo "<option value='{$mechanic['mechanic_id']}'>{$mechanic['name']} ({$mechanic['employee_id']})</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- New Mechanic Creation -->
                                <div id="newMechanicSection" style="display: none;">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label class="form-label">Mechanic Name <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="mechanic_name" id="mechanicName" 
                                                   placeholder="Auto-filled from username">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Employee ID <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="employee_id" id="employeeId">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" required>
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" name="force_password_change" id="forcePasswordChange">
                        <label class="form-check-label" for="forcePasswordChange">
                            Force password change on first login
                        </label>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="addUser()">Add User</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editUserForm">
                    <input type="hidden" name="user_id" id="editUserId">
                    
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" name="username" id="editUsername" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" id="editEmail" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password (leave blank to keep current)</label>
                        <input type="password" class="form-control" name="password" 
                               minlength="8"
                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select class="form-select" name="role" id="editRole" required>
                            <?php
                            $roles_stmt = $conn->prepare("SELECT name, description FROM roles ORDER BY name");
                            $roles_stmt->execute();
                            while ($role_row = $roles_stmt->fetch(PDO::FETCH_ASSOC)) {
                                echo '<option value="' . htmlspecialchars($role_row['name']) . '">' . 
                                     htmlspecialchars(ucfirst($role_row['name'])) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" id="editStatus" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" name="force_password_change" id="editForcePasswordChange">
                        <label class="form-check-label" for="editForcePasswordChange">
                            Force Password Change
                        </label>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="updateUser()">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to delete user <span id="deleteUsername" class="fw-bold"></span>?
                This action cannot be undone.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="deleteUser()">Delete User</button>
            </div>
        </div>
    </div>
</div>

<script>
    let deleteUserId = null;
    const addModal = new bootstrap.Modal(document.getElementById('addUserModal'));
    const editModal = new bootstrap.Modal(document.getElementById('editUserModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));

    // Clear add user form when modal is opened
    document.getElementById('addUserModal').addEventListener('show.bs.modal', function() {
        document.getElementById('addUserForm').reset();
        // Reset mechanic profile section visibility and required attributes
        const mechanicSection = document.getElementById('mechanicProfileSection');
        const mechanicOption = document.getElementById('mechanicOption');
        const existingMechanicId = document.getElementById('existingMechanicId');
        const employeeId = document.getElementById('employeeId');
        
        mechanicSection.style.display = 'none';
        mechanicOption.removeAttribute('required');
        existingMechanicId.removeAttribute('required');
        employeeId.removeAttribute('required');
    });

    // Clear add user form when modal is hidden
    document.getElementById('addUserModal').addEventListener('hidden.bs.modal', function() {
        document.getElementById('addUserForm').reset();
        // Reset mechanic profile section visibility and required attributes
        const mechanicSection = document.getElementById('mechanicProfileSection');
        const mechanicOption = document.getElementById('mechanicOption');
        const existingMechanicId = document.getElementById('existingMechanicId');
        const employeeId = document.getElementById('employeeId');
        
        mechanicSection.style.display = 'none';
        mechanicOption.removeAttribute('required');
        existingMechanicId.removeAttribute('required');
        employeeId.removeAttribute('required');
    });

    function addUser() {
        const form = document.getElementById('addUserForm');
        
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const formData = new FormData(form);
        
        // Show loading state
        const submitButton = document.querySelector('#addUserModal .btn-primary');
        const originalText = submitButton.innerHTML;
        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Adding...';
        
        fetch('api/create_user.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Hide modal first
                addModal.hide();
                
                // Show success message
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: data.message || 'User added successfully',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    window.location.reload();
                });
            } else {
                throw new Error(data.message || 'Error creating user');
            }
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message
            });
        })
        .finally(() => {
            // Restore button state
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        });
    }

    function editUser(user) {
        document.getElementById('editUserId').value = user.user_id;
        document.getElementById('editUsername').value = user.username;
        document.getElementById('editEmail').value = user.email;
        document.getElementById('editRole').value = user.role;
        document.getElementById('editStatus').value = user.status;
        document.getElementById('editForcePasswordChange').checked = user.force_password_change === "1";
        
        editModal.show();
    }

    function updateUser() {
        const form = document.getElementById('editUserForm');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const formData = new FormData(form);
        const data = {};
        formData.forEach((value, key) => {
            if (key === 'password' && !value) return; // Skip empty password
            data[key] = value;
        });
        
        // Show loading state
        const submitButton = document.querySelector('#editUserModal .btn-primary');
        const originalText = submitButton.innerHTML;
        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving...';
        
        fetch('api/update_user.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Hide modal first
                editModal.hide();
                
                // Show success message
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: data.message || 'User updated successfully',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    window.location.reload();
                });
            } else {
                throw new Error(data.message || 'Error updating user');
            }
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message
            });
        })
        .finally(() => {
            // Restore button state
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        });
    }

    function confirmDelete(userId, username, status) {
        // Check if user is already inactive
        if (status === 'inactive') {
            Swal.fire({
                icon: 'info',
                title: 'User Already Inactive',
                text: `User "${username}" is already inactive. No action needed.`,
                confirmButtonColor: '#3085d6'
            });
            return;
        }

        deleteUserId = userId;
        Swal.fire({
            title: 'Delete User?',
            text: `Are you sure you want to delete user "${username}"? This action cannot be undone.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                deleteUser();
            }
        });
    }

    function deleteUser() {
        if (!deleteUserId) return;

        // Show loading state
        Swal.fire({
            title: 'Deleting...',
            text: 'Please wait while we delete the user.',
            allowOutsideClick: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        fetch(`api/delete_user.php?id=${deleteUserId}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Deleted!',
                    text: data.message || 'User deleted successfully',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    window.location.reload();
                });
            } else {
                throw new Error(data.message || 'Error deleting user');
            }
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: error.message
            });
        });
    }

    // Handle role change to show/hide mechanic profile section
    function handleRoleChange() {
        const role = document.getElementById('userRole').value;
        const mechanicSection = document.getElementById('mechanicProfileSection');
        const mechanicOption = document.getElementById('mechanicOption');
        const existingMechanicId = document.getElementById('existingMechanicId');
        const employeeId = document.getElementById('employeeId');
        
        if (role === 'mechanic') {
            mechanicSection.style.display = 'block';
            // Add required to mechanic option when role is mechanic
            mechanicOption.setAttribute('required', 'required');
        } else {
            mechanicSection.style.display = 'none';
            // Remove required attributes when role is not mechanic
            mechanicOption.removeAttribute('required');
            existingMechanicId.removeAttribute('required');
            employeeId.removeAttribute('required');
        }
    }

    // Handle mechanic option change
    function handleMechanicOption() {
        const option = document.getElementById('mechanicOption').value;
        const existingSection = document.getElementById('existingMechanicSection');
        const newSection = document.getElementById('newMechanicSection');
        const existingMechanicId = document.getElementById('existingMechanicId');
        const employeeId = document.getElementById('employeeId');
        
        if (option === 'existing') {
            existingSection.style.display = 'block';
            newSection.style.display = 'none';
            // Add required to existing mechanic field, remove from new mechanic fields
            existingMechanicId.setAttribute('required', 'required');
            employeeId.removeAttribute('required');
        } else if (option === 'new') {
            existingSection.style.display = 'none';
            newSection.style.display = 'block';
            // Remove required from existing mechanic field, add to new mechanic fields
            existingMechanicId.removeAttribute('required');
            employeeId.setAttribute('required', 'required');
            // Auto-fill mechanic name from username
            const username = document.querySelector('input[name="username"]').value;
            document.getElementById('mechanicName').value = username;
        } else {
            existingSection.style.display = 'none';
            newSection.style.display = 'none';
            // Remove required from both fields when no option selected
            existingMechanicId.removeAttribute('required');
            employeeId.removeAttribute('required');
        }
    }

    // Auto-fill mechanic name when username changes
    document.addEventListener('DOMContentLoaded', function() {
        const usernameField = document.querySelector('input[name="username"]');
        const mechanicNameField = document.getElementById('mechanicName');
        
        if (usernameField && mechanicNameField) {
            usernameField.addEventListener('input', function() {
                if (document.getElementById('mechanicOption').value === 'new') {
                    mechanicNameField.value = this.value;
                }
            });
        }
    });
</script>

<?php include 'includes/footer.php'; ?> 