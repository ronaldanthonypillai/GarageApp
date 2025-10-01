<?php
$page_title = "Unauthorized Access";
include 'includes/header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card text-center">
                <div class="card-body p-5">
                    <i class="bi bi-shield-exclamation display-1 text-warning mb-4"></i>
                    <h2 class="card-title">Unauthorized Access</h2>
                    <p class="card-text lead">You do not have permission to access this page.</p>
                    <p class="card-text">Please contact your administrator if you believe this is an error.</p>
                    <div class="mt-4">
                        <a href="index.php" class="btn btn-primary">
                            <i class="bi bi-house-door me-2"></i>Return to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
