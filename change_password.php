<?php
require_once 'includes/init.php';
session_start();
require_once 'config/database.php';
require_once 'includes/classes/UserManager.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$error = '';
$success = '';
$userManager = new UserManager($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    try {
        // Validate passwords
        if (empty($new_password) || empty($confirm_password)) {
            throw new Exception('Please enter both passwords.');
        }

        if ($new_password !== $confirm_password) {
            throw new Exception('Passwords do not match.');
        }

        if (strlen($new_password) < 8 || 
            !preg_match('/[A-Z]/', $new_password) || 
            !preg_match('/[a-z]/', $new_password) || 
            !preg_match('/[0-9]/', $new_password)) {
            throw new Exception('Password must be at least 8 characters and contain uppercase, lowercase, and numbers.');
        }

        // Update password and reset force_password_change flag
        $stmt = $conn->prepare("
            UPDATE users 
            SET password = ?, 
                force_password_change = 0,
                last_password_change = NOW()
            WHERE user_id = ?
        ");
        $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), $_SESSION['user_id']]);

        // Log the activity
        $userManager->logActivity($_SESSION['user_id'], 'password_change', 'Changed password');

        // Check if user is a mechanic and redirect to perform_repair page
        if ($_SESSION['role'] === 'mechanic') {
            // Get mechanic_id for this user
            $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE user_id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($mechanic) {
                // Redirect to mechanic's perform repair page
                header('Location: perform_repair.php?mechanic_id=' . $mechanic['mechanic_id']);
                exit;
            }
        }
        
        // Default redirect to index.php for other roles
        header('Location: index.php?success=Password changed successfully');
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <div class="row justify-content-center mt-5">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-body p-4">
                    <h4 class="card-title mb-4 text-center">Change Password</h4>
                    <p class="text-muted text-center mb-4">Your password needs to be changed before continuing.</p>

                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>

                        <form method="POST" class="needs-validation" novalidate>
                            <div class="mb-3">
                                <label for="new_password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" 
                                       required minlength="8" 
                                       pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}">
                                <div class="form-text">
                                    Password must be at least 8 characters and contain:
                                    <ul class="mb-0">
                                        <li>At least one uppercase letter</li>
                                        <li>At least one lowercase letter</li>
                                        <li>At least one number</li>
                                    </ul>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" 
                                       name="confirm_password" required>
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-key me-2"></i>Change Password
                                </button>
                            </div>
                        </form>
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
    document.getElementById('confirm_password').addEventListener('input', function() {
        const password = document.getElementById('new_password').value;
        const confirm = this.value;
        
        if (password !== confirm) {
            this.setCustomValidity('Passwords do not match');
        } else {
            this.setCustomValidity('');
        }
    });
    </script>

<?php include 'includes/footer.php'; ?> 