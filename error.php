<?php
$page_title = "Error";
include 'includes/header.php';

$error_code = $_GET['code'] ?? '404';
$error_messages = [
    '403' => [
        'title' => 'Access Denied',
        'message' => 'You do not have permission to access this page.',
        'icon' => 'bi-shield-exclamation'
    ],
    '404' => [
        'title' => 'Page Not Found',
        'message' => 'The requested page could not be found.',
        'icon' => 'bi-question-circle'
    ],
    '500' => [
        'title' => 'Server Error',
        'message' => 'An internal server error occurred.',
        'icon' => 'bi-exclamation-triangle'
    ]
];

$error = $error_messages[$error_code] ?? $error_messages['404'];
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card text-center">
                <div class="card-body p-5">
                    <i class="bi <?php echo $error['icon']; ?> display-1 text-danger mb-4"></i>
                    <h2 class="card-title"><?php echo $error['title']; ?></h2>
                    <p class="card-text lead"><?php echo $error['message']; ?></p>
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