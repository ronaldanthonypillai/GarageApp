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

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $message_type = 'danger';
    } else {
        $passwordReset = new PasswordReset($conn);
        $result = $passwordReset->createResetToken($email);
        
        if ($result['success'] && isset($result['token'])) {
            // Send reset email
            $passwordReset->sendResetEmail($email, $result['token']);
        }
        
        // Always show the same message whether the email exists or not
        $message = 'If the email exists in our system, you will receive a reset link.';
        $message_type = 'info';
    }
}
?>

<?php include 'includes/header.php'; ?>

<style>
    .forgot-password-container {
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
    <div class="forgot-password-container">
        <div class="logo-container">
            <i class="bi bi-tools"></i>
            <h2 class="mt-3">Garage Assistant</h2>
            <p class="text-muted">Password Reset</p>
        </div>

            <div class="card shadow">
                <div class="card-body p-4">
                    <h4 class="card-title mb-4">Forgot Password</h4>
                    <p class="text-muted mb-4">
                        Enter your email address and we'll send you a link to reset your password.
                    </p>

                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $message_type; ?>">
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="forgot_password.php">
                        <div class="mb-4">
                            <label for="email" class="form-label">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input type="email" class="form-control" id="email" name="email" 
                                       required autofocus>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-send"></i> Send Reset Link
                            </button>
                            <a href="login.php" class="btn btn-light">
                                <i class="bi bi-arrow-left"></i> Back to Login
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php include 'includes/footer.php'; ?> 