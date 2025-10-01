<?php
require_once 'includes/init.php';
session_start();

// If user is already logged in, redirect to index
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/classes/UserManager.php';
require_once 'includes/csrf_helper.php';

$error = '';
$userManager = new UserManager($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Please enter both email and password.';
        } else {
            $result = $userManager->authenticate($email, $password);
            
            if ($result['success']) {
                $_SESSION['user_id'] = $result['user']['user_id'];
                $_SESSION['username'] = $result['user']['username'];
                $_SESSION['role'] = $result['user']['role'];
                
                // Regenerate CSRF token for new session
                regenerateCSRFToken();
                
                // Log successful login
                $userManager->logActivity(
                    $result['user']['user_id'],
                    'login_success',
                    'User logged in successfully'
                );
                
                if ($result['force_password_change']) {
                    // Redirect to password change page
                    header('Location: change_password.php');
                    exit;
                }
                
                // Check if user is a mechanic and redirect to perform_repair page
                if ($result['user']['role'] === 'mechanic') {
                    // Get mechanic_id for this user
                    $stmt = $conn->prepare("SELECT mechanic_id FROM mechanics WHERE user_id = ?");
                    $stmt->execute([$result['user']['user_id']]);
                    $mechanic = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($mechanic) {
                        // Redirect to mechanic's perform repair page
                        header('Location: perform_repair.php?mechanic_id=' . $mechanic['mechanic_id']);
                        exit;
                    }
                }
                
                // Default redirect to index.php for other roles
                header('Location: index.php');
                exit;
            } else {
                // Log failed login attempt
                $userManager->logActivity(
                    null,
                    'login_failed',
                    'Failed login attempt with email: ' . $email
                );
                $error = $result['message'];
            }
        }
    }
}

$page_title = "Login - Garage Assistant";
include 'includes/header.php';
?>

<style>
    .login-container {
        max-width: 400px;
        margin: 50px auto;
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
    <div class="login-container">
        <div class="logo-container">
            <i class="bi bi-tools"></i>
            <h2 class="mt-3">Garage Assistant</h2>
            <p class="text-muted">Management System</p>
        </div>

        <div class="card shadow">
            <div class="card-body p-4">
                <h4 class="card-title mb-4">Login</h4>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <?php if (isset($_GET['timeout'])): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-clock-history"></i> Your session has expired. Please login again.
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php">
                    <?php echo getCSRFTokenField(); ?>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="bi bi-envelope"></i>
                            </span>
                            <input type="email" class="form-control" id="email" name="email" required autofocus>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <span class="input-group-text">
                                <i class="bi bi-lock"></i>
                            </span>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-box-arrow-in-right"></i> Login
                        </button>
                    </div>

                    <div class="text-center mt-3">
                        <a href="forgot_password.php" class="text-decoration-none">
                            <i class="bi bi-key"></i> Forgot Password?
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?> 