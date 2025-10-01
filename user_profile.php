<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'config/database.php';
require_once 'includes/auth_check.php';
require_once 'includes/csrf_helper.php';

// Get user ID from session
$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error_message = "Invalid security token. Please try again.";
    } else {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

        // Validate current password first
        if (empty($current_password)) {
            $error_message = "Current password is required.";
        } else {
    try {
        // Verify current password
        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user || !password_verify($current_password, $user['password'])) {
            $error_message = "Current password is incorrect.";
                } else {
                    // Check if trying to change password
                    if (!empty($new_password) || !empty($confirm_password)) {
                        // Validate new password
                        if (empty($new_password)) {
                            $error_message = "New password is required.";
                        } elseif (empty($confirm_password)) {
                            $error_message = "Please confirm your new password.";
                        } elseif (strlen($new_password) < 8) {
                            $error_message = "Password must be at least 8 characters long.";
                        } elseif (!preg_match('/[A-Z]/', $new_password)) {
                            $error_message = "Password must contain at least one uppercase letter.";
                        } elseif (!preg_match('/[a-z]/', $new_password)) {
                            $error_message = "Password must contain at least one lowercase letter.";
                        } elseif (!preg_match('/[0-9]/', $new_password)) {
                            $error_message = "Password must contain at least one number.";
                        } elseif ($new_password !== $confirm_password) {
            $error_message = "New passwords do not match.";
        } else {
                            // All validations passed, update password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                            if ($stmt->execute([$hashed_password, $user_id])) {
                                $success_message = "Password updated successfully.";
                            } else {
                                $error_message = "Failed to update password. Please try again.";
                            }
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log("Password update error: " . $e->getMessage());
                $error_message = "An error occurred. Please try again.";
            }
        }
    }
}

// Fetch current user data
try {
    $stmt = $conn->prepare("SELECT username, email, role, created_at FROM users WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user_data) {
        die("Error: User not found.");
    }
} catch (PDOException $e) {
    error_log("Error fetching user data: " . $e->getMessage());
    die("An error occurred while fetching your profile data.");
}

$page_title = "User Profile";
include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="d-flex justify-content-between align-items-center mb-3 px-3">
                <h2 class="mb-0">User Profile</h2>
            </div>

            <div class="card mx-3">
                <div class="card-body">
                    <?php if ($success_message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($error_message): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" class="needs-validation" novalidate>
                        <?php echo getCSRFTokenField(); ?>
                        
                        <h5 class="mb-3">Account Information</h5>
                        
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" id="username" 
                                       value="<?php echo htmlspecialchars($user_data['username']); ?>" readonly disabled>
                            </div>
                            <div class="form-text text-muted">Username cannot be changed</div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email" class="form-control" id="email" 
                                       value="<?php echo htmlspecialchars($user_data['email']); ?>" readonly disabled>
                            </div>
                            <div class="form-text text-muted">Email address cannot be changed</div>
                        </div>

                        <hr class="my-4">
                        <h5 class="mb-3">Change Password</h5>

                        <div class="mb-3">
                            <label for="current_password" class="form-label">Current Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                </div>
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label">New Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-key"></i></span>
                                    <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required>
                                </div>
                                <div class="form-text">
                                    Password must be at least 8 characters and contain:
                                    <ul class="mb-0">
                                        <li>At least one uppercase letter</li>
                                        <li>At least one lowercase letter</li>
                                        <li>At least one number</li>
                                    </ul>
                                </div>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Save Changes
                            </button>
                                <a href="index.php" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-2"></i>Back to Dashboard
                                </a>
                        </div>
                    </form>

                    <div class="mt-4">
                        <small class="text-muted">
                                <i class="bi bi-clock-history me-1"></i>
                            Account created: <?php echo date('F j, Y', strtotime($user_data['created_at'])); ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Form validation
(function () {
    'use strict'
    var forms = document.querySelectorAll('.needs-validation')
    Array.prototype.slice.call(forms).forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault()
                event.stopPropagation()
            }
            form.classList.add('was-validated')
        }, false)
    })
})()

// Password confirmation validation
    document.getElementById('new_password').addEventListener('input', validatePasswords);
    document.getElementById('confirm_password').addEventListener('input', validatePasswords);

    function validatePasswords() {
        const newPassword = document.getElementById('new_password');
        const confirmPassword = document.getElementById('confirm_password');
        
        if (newPassword.value && confirmPassword.value) {
            if (newPassword.value !== confirmPassword.value) {
                confirmPassword.setCustomValidity("Passwords do not match");
    } else {
                confirmPassword.setCustomValidity("");
            }
    } else {
            confirmPassword.setCustomValidity("");
        }
    }

// Clear error messages when user starts typing
document.addEventListener('DOMContentLoaded', function() {
    const passwordFields = ['current_password', 'new_password', 'confirm_password'];
    
    passwordFields.forEach(function(fieldId) {
        const field = document.getElementById(fieldId);
        if (field) {
            field.addEventListener('input', function() {
                // Clear any existing error messages
                const errorAlerts = document.querySelectorAll('.alert-danger');
                errorAlerts.forEach(function(alert) {
                    alert.remove();
                });
                
                // Clear any existing success messages
                const successAlerts = document.querySelectorAll('.alert-success');
                successAlerts.forEach(function(alert) {
                    alert.remove();
                });
            });
        }
    });
    
    // Clear messages when form is submitted successfully
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function() {
            // Clear messages after a short delay to allow for server response
            setTimeout(function() {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(function(alert) {
                    alert.remove();
                });
            }, 3000); // Clear after 3 seconds
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?> 