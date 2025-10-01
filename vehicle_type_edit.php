<?php
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Validate vehicle type ID
if (!isset($_GET['id'])) {
    header('Location: vehicle_types.php');
    exit;
}

$vehicle_type_id = $_GET['id'];

// Fetch vehicle type details
$stmt = $conn->prepare("SELECT * FROM vehicle_types WHERE vehicle_type_id = ?");
$stmt->execute([$vehicle_type_id]);
$vehicle_type = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle_type) {
    header('Location: vehicle_types.php');
    exit;
}

// Set page title for header
$page_title = "Edit Vehicle Type";
?>

<?php include 'includes/header.php'; ?>

<div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit Vehicle Type</h2>
            <a href="vehicle_types.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Vehicle Types
            </a>
        </div>



        <div class="card">
            <div class="card-body">
                <form id="editVehicleTypeForm">
                    <input type="hidden" name="vehicle_type_id" value="<?php echo htmlspecialchars($vehicle_type['vehicle_type_id']); ?>">
                    
                    <!-- Name -->
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control" id="name" name="name" 
                               value="<?php echo htmlspecialchars($vehicle_type['name']); ?>" required>
                    </div>

                    <!-- Description -->
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($vehicle_type['description']); ?></textarea>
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

    <script src="assets/js/main.js"></script>
    <script>
        document.getElementById('editVehicleTypeForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            // Show loading state
            const submitBtn = e.target.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="bi bi-hourglass-split"></i> Saving...';
            submitBtn.disabled = true;
            
            fetch('api/update_vehicle_type.php', {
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
                        text: 'Vehicle type has been updated successfully.',
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.href = 'vehicle_types.php';
                    });
                } else {
                    // Reset button state
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                    
                    // Show error message with SweetAlert2
                    Swal.fire({
                        icon: 'error',
                        title: 'Error!',
                        text: data.message || 'Failed to update vehicle type. Please try again.',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#d33'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                
                // Reset button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                
                // Show error message with SweetAlert2
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while updating the vehicle type. Please try again.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#d33'
                });
            });
        });
    </script>

<?php include 'includes/footer.php'; ?> 