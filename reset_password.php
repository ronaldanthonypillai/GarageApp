<?php
require_once 'includes/init.php';
session_start();
require_once 'config/database.php';
require_once 'includes/classes/PasswordReset.php';

// If user is already logged in, redirect to index
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$token = $_GET['token'] ?? '';
$message = '';
$message_type = '';
$valid_token = false;
$email = '';

$passwordReset = new PasswordReset($conn);

// Validate token
if ($token) {
    $result = $passwordReset->validateToken($token);
    if ($result['success']) {
        $valid_token = true;
        $email = $result['data']['email'];
    } else {
        $message = $result['message'];
        $message_type = 'danger';
    }
} else {
    $message = 'Invalid reset link.';
    $message_type = 'danger';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($new_password) || empty($confirm_password)) {
        $message = 'Please enter both passwords.';
        $message_type = 'danger';
    } elseif ($new_password !== $confirm_password) {
        $message = 'Passwords do not match.';
        $message_type = 'danger';
    } elseif (strlen($new_password) < 8 || 
              !preg_match('/[A-Z]/', $new_password) || 
              !preg_match('/[a-z]/', $new_password) || 
              !preg_match('/[0-9]/', $new_password)) {
        $message = 'Password must be at least 8 characters and contain uppercase, lowercase, and numbers.';
        $message_type = 'danger';
    } else {
        $result = $passwordReset->resetPassword($token, $new_password);
        if ($result['success']) {
            $message = $result['message'] . ' You can now login with your new password.';
            $message_type = 'success';
            $valid_token = false; // Hide the form
        } else {
            $message = $result['message'];
            $message_type = 'danger';
        }
    }
}
?>

<?php include 'includes/header.php'; ?>

<style>
    .reset-password-container {
        max-width: 400px;
        margin: 100px auto;
    }
    .logo-container {
        text-align: center;
        margin-bottom: 30px;
    }
    .logo-container i {
        font-size: 48px;
        color: #0d6efd;
    }
</style>

<div class="container">
    <div class="reset-password-container">
        <div class="logo-container">
            <i class="bi bi-tools"></i>
            <h2 class="mt-3">Garage Assistant</h2>
            <p class="text-muted">Reset Password</p>
        </div>

            <div class="card shadow">
                <div class="card-body p-4">
                    <h4 class="card-title mb-4">Reset Password</h4>

                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $message_type; ?>">
                            <?php echo htmlspecialchars($message); ?>
                            <?php if ($message_type === 'success'): ?>
                                <div class="mt-3">
                                    <a href="login.php" class="btn btn-primary btn-sm">
                                        <i class="bi bi-box-arrow-in-right"></i> Go to Login
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($valid_token): ?>
                        <p class="text-muted mb-4">
                            Setting new password for: <?php echo htmlspecialchars($email); ?>
                        </p>

                        <form method="POST" class="needs-validation" novalidate>
                            <div class="mb-3">
                                <label for="new_password" class="form-label">New Password</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input type="password" class="form-control" id="new_password" 
                                           name="new_password" required minlength="8"
                                           pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}">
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

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                <div class="input-group">
                                    <span class="input-group-text">
                                        <i class="bi bi-lock"></i>
                                    </span>
                                    <input type="password" class="form-control" id="confirm_password" 
                                           name="confirm_password" required>
                                </div>
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-check-lg"></i> Set New Password
                                </button>
                            </div>
                        </form>
                    <?php elseif ($message_type !== 'success'): ?>
                        <div class="d-grid">
                            <a href="forgot_password.php" class="btn btn-primary">
                                <i class="bi bi-arrow-clockwise"></i> Try Again
                            </a>
                        </div>
                    <?php endif; ?>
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
    document.getElementById('confirm_password')?.addEventListener('input', function() {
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