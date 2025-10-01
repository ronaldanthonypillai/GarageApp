<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Get mechanic ID from URL
$mechanic_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$mechanic_id) {
    $_SESSION['error'] = "Invalid mechanic ID";
    header('Location: mechanics.php');
    exit;
}

// Fetch mechanic data
$stmt = $conn->prepare("
    SELECT 
        m.*,
        GROUP_CONCAT(ms.specialty) as specialties
    FROM mechanics m
    LEFT JOIN mechanic_specialties ms ON m.mechanic_id = ms.mechanic_id
    WHERE m.mechanic_id = ?
    GROUP BY m.mechanic_id
");
$stmt->execute([$mechanic_id]);
$mechanic = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mechanic) {
    $_SESSION['error'] = "Mechanic not found";
    header('Location: mechanics.php');
    exit;
}

$mechanic['specialties'] = $mechanic['specialties'] ? explode(',', $mechanic['specialties']) : [];

// Set page title for header
$page_title = "Edit Mechanic";
?>

<link href="assets/css/mechanic.css" rel="stylesheet">

<?php include 'includes/header.php'; ?>

<div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit Mechanic</h2>
            <a href="mechanics.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Mechanics
            </a>
        </div>



        <div class="card">
            <div class="card-body">
                <form id="editMechanicForm" method="POST">
                    <input type="hidden" name="mechanic_id" value="<?php echo htmlspecialchars($mechanic_id); ?>">
                    
                    <!-- Basic Information -->
                    <h5 class="mb-3">Basic Information</h5>
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="name" class="form-label">Name *</label>
                                <input type="text" class="form-control" id="name" name="name" 
                                       value="<?php echo htmlspecialchars($mechanic['name']); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="employee_id" class="form-label">Employee ID</label>
                                <input type="text" class="form-control" id="employee_id" name="employee_id" 
                                       value="<?php echo htmlspecialchars($mechanic['employee_id']); ?>" 
                                       readonly style="background-color: #f8f9fa; color: #6c757d;">
                                <small class="form-text text-muted">Employee ID cannot be changed after creation.</small>
                            </div>

                            <div class="mb-3">
                                <label for="contact_number" class="form-label">Contact Number</label>
                                <input type="tel" class="form-control" id="contact_number" name="contact_number" 
                                       value="<?php echo htmlspecialchars($mechanic['contact_number']); ?>">
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Status *</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="Available" <?php echo $mechanic['status'] === 'Available' ? 'selected' : ''; ?>>Available</option>
                                    <option value="Inactive" <?php echo $mechanic['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Specialties -->
                    <h5 class="mb-3">Specialties</h5>
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <select class="form-select" id="specialties" name="specialties[]" multiple>
                                    <option value="Engine" <?php echo in_array('Engine', $mechanic['specialties']) ? 'selected' : ''; ?>>Engine</option>
                                    <option value="Transmission" <?php echo in_array('Transmission', $mechanic['specialties']) ? 'selected' : ''; ?>>Transmission</option>
                                    <option value="Electrical" <?php echo in_array('Electrical', $mechanic['specialties']) ? 'selected' : ''; ?>>Electrical</option>
                                    <option value="Brakes" <?php echo in_array('Brakes', $mechanic['specialties']) ? 'selected' : ''; ?>>Brakes</option>
                                    <option value="Suspension" <?php echo in_array('Suspension', $mechanic['specialties']) ? 'selected' : ''; ?>>Suspension</option>
                                    <option value="HVAC" <?php echo in_array('HVAC', $mechanic['specialties']) ? 'selected' : ''; ?>>HVAC</option>
                                </select>
                                <div class="form-text">Hold Ctrl/Cmd to select multiple specialties</div>
                            </div>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('editMechanicForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        const form = this;
        
        // Show loading state
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving...';
        submitBtn.disabled = true;
        
        fetch('api/update_mechanic.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Show success message with SweetAlert2
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: 'Mechanic has been updated successfully.',
                    timer: 2000,
                    showConfirmButton: false
                }).then(() => {
                    window.location.href = 'mechanics.php';
                });
            } else {
                // Show error message with SweetAlert2
                Swal.fire({
                    icon: 'error',
                    title: 'Update Failed',
                    text: data.message || 'Failed to update mechanic. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
                
                // Reset button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            
            // Show error message with SweetAlert2
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: 'An error occurred while updating the mechanic. Please try again.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#d33'
            });
            
            // Reset button state
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        });
    });
    </script>

<?php include 'includes/footer.php'; ?> 