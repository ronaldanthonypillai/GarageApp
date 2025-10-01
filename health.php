<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Restrict access to admin only
if ($_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit('Access Denied: Admin privileges required');
}

// Health Check Functions
function getSystemHealth() {
    $health = [];
    
    // PHP Version
    $health['php_version'] = [
        'value' => PHP_VERSION,
        'status' => version_compare(PHP_VERSION, '8.0.0', '>=') ? 'good' : 'warning',
        'message' => version_compare(PHP_VERSION, '8.0.0', '>=') ? 'PHP version is current' : 'Consider upgrading PHP'
    ];
    
    // Memory Usage
    $memory_usage = memory_get_usage(true);
    $memory_limit = ini_get('memory_limit');
    $memory_limit_bytes = return_bytes($memory_limit);
    $memory_percent = ($memory_usage / $memory_limit_bytes) * 100;
    
    $health['memory_usage'] = [
        'value' => formatBytes($memory_usage) . ' / ' . $memory_limit,
        'percentage' => round($memory_percent, 2),
        'status' => $memory_percent < 70 ? 'good' : ($memory_percent < 90 ? 'warning' : 'error'),
        'message' => $memory_percent < 70 ? 'Memory usage normal' : 'High memory usage detected'
    ];
    
    // Disk Space
    $disk_free = disk_free_space(__DIR__);
    $disk_total = disk_total_space(__DIR__);
    $disk_used_percent = (($disk_total - $disk_free) / $disk_total) * 100;
    
    $health['disk_space'] = [
        'value' => formatBytes($disk_free) . ' free of ' . formatBytes($disk_total),
        'percentage' => round($disk_used_percent, 2),
        'status' => $disk_used_percent < 80 ? 'good' : ($disk_used_percent < 95 ? 'warning' : 'error'),
        'message' => $disk_used_percent < 80 ? 'Disk space sufficient' : 'Low disk space warning'
    ];
    
    // Extensions Check
    $required_extensions = ['pdo', 'pdo_mysql', 'json', 'session', 'gd'];
    $missing_extensions = [];
    foreach ($required_extensions as $ext) {
        if (!extension_loaded($ext)) {
            $missing_extensions[] = $ext;
        }
    }
    
    $health['php_extensions'] = [
        'value' => count($required_extensions) - count($missing_extensions) . '/' . count($required_extensions) . ' loaded',
        'status' => empty($missing_extensions) ? 'good' : 'error',
        'message' => empty($missing_extensions) ? 'All required extensions loaded' : 'Missing: ' . implode(', ', $missing_extensions)
    ];
    
    return $health;
}

function getDatabaseHealth($conn) {
    $health = [];
    
    try {
        // Connection Test
        $start_time = microtime(true);
        $conn->query("SELECT 1");
        $query_time = (microtime(true) - $start_time) * 1000;
        
        $health['connection'] = [
            'value' => 'Connected (' . round($query_time, 2) . 'ms)',
            'status' => $query_time < 100 ? 'good' : ($query_time < 500 ? 'warning' : 'error'),
            'message' => $query_time < 100 ? 'Database responding quickly' : 'Database response time high'
        ];
        
        // Database Version
        $version = $conn->query("SELECT VERSION()")->fetchColumn();
        $health['mysql_version'] = [
            'value' => $version,
            'status' => 'good',
            'message' => 'MySQL/MariaDB version'
        ];
        
        // Table Count and Status
        $table_query = $conn->query("SHOW TABLE STATUS");
        $tables = $table_query->fetchAll(PDO::FETCH_ASSOC);
        $total_tables = count($tables);
        $total_rows = array_sum(array_column($tables, 'Rows'));
        
        $health['tables'] = [
            'value' => $total_tables . ' tables, ' . number_format($total_rows) . ' total rows',
            'status' => 'good',
            'message' => 'Database schema healthy'
        ];
        
        // Database Size
        $size_query = $conn->query("
            SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) AS size_mb 
            FROM information_schema.tables 
            WHERE table_schema = DATABASE()
        ");
        $db_size = $size_query->fetchColumn();
        
        $health['database_size'] = [
            'value' => $db_size . ' MB',
            'status' => $db_size < 500 ? 'good' : ($db_size < 1000 ? 'warning' : 'error'),
            'message' => $db_size < 500 ? 'Database size normal' : 'Large database size'
        ];
        
    } catch (Exception $e) {
        $health['connection'] = [
            'value' => 'Error: ' . $e->getMessage(),
            'status' => 'error',
            'message' => 'Database connection failed'
        ];
    }
    
    return $health;
}

function getApplicationHealth($conn) {
    $health = [];
    
    // Critical Files Check
    $critical_files = [
        'config/database.php',
        'includes/auth_check.php',
        'includes/session_config.php',
        'assets/css/style.css',
        'assets/js/schedule.js'
    ];
    
    $missing_files = [];
    foreach ($critical_files as $file) {
        if (!file_exists($file)) {
            $missing_files[] = $file;
        }
    }
    
    $health['critical_files'] = [
        'value' => count($critical_files) - count($missing_files) . '/' . count($critical_files) . ' found',
        'status' => empty($missing_files) ? 'good' : 'error',
        'message' => empty($missing_files) ? 'All critical files present' : 'Missing: ' . implode(', ', $missing_files)
    ];
    
    // Writable Directories
    $writable_dirs = ['uploads/', 'logs/', 'cache/', 'templates/uploads/'];
    $non_writable = [];
    foreach ($writable_dirs as $dir) {
        if (file_exists($dir) && !is_writable($dir)) {
            $non_writable[] = $dir;
        }
    }
    
    $health['file_permissions'] = [
        'value' => count($writable_dirs) - count($non_writable) . '/' . count($writable_dirs) . ' writable',
        'status' => empty($non_writable) ? 'good' : 'warning',
        'message' => empty($non_writable) ? 'File permissions correct' : 'Check permissions: ' . implode(', ', $non_writable)
    ];
    
    // Log File Size
    $log_file = 'logs/php_errors.log';
    if (file_exists($log_file)) {
        $log_size = filesize($log_file);
        $health['error_log'] = [
            'value' => formatBytes($log_size),
            'status' => $log_size < 10485760 ? 'good' : 'warning', // 10MB
            'message' => $log_size < 10485760 ? 'Error log size normal' : 'Large error log - consider rotation'
        ];
    }
    
    return $health;
}

function getUserActivity($conn) {
    // Active Sessions
    $active_sessions = $conn->query("
        SELECT COUNT(*) FROM user_sessions 
        WHERE last_activity > DATE_SUB(NOW(), INTERVAL 30 MINUTE)
    ")->fetchColumn();
    
    // Recent Logins (last 24h)
    $recent_logins = $conn->query("
        SELECT u.username, u.last_login, u.role
        FROM users u 
        WHERE u.last_login > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ORDER BY u.last_login DESC 
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // User Status Summary
    $user_stats = $conn->query("
        SELECT status, COUNT(*) as count 
        FROM users 
        GROUP BY status
    ")->fetchAll(PDO::FETCH_KEY_PAIR);
    
    return [
        'active_sessions' => $active_sessions,
        'recent_logins' => $recent_logins,
        'user_stats' => $user_stats
    ];
}

// Helper Functions
function return_bytes($val) {
    $val = trim($val);
    $last = strtolower($val[strlen($val)-1]);
    $val = (int) $val;
    switch($last) {
        case 'g': $val *= 1024;
        case 'm': $val *= 1024;
        case 'k': $val *= 1024;
    }
    return $val;
}

function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    for ($i = 0; $bytes > 1024; $i++) {
        $bytes /= 1024;
    }
    return round($bytes, $precision) . ' ' . $units[$i];
}

// Get all health data
$system_health = getSystemHealth();
$database_health = getDatabaseHealth($conn);
$app_health = getApplicationHealth($conn);
$user_activity = getUserActivity($conn);

// Calculate overall status
$all_statuses = [];
foreach ([$system_health, $database_health, $app_health] as $category) {
    foreach ($category as $check) {
        $all_statuses[] = $check['status'];
    }
}

$error_count = count(array_filter($all_statuses, fn($s) => $s === 'error'));
$warning_count = count(array_filter($all_statuses, fn($s) => $s === 'warning'));

if ($error_count > 0) {
    $overall_status = 'error';
    $overall_message = $error_count . ' critical issue(s) found';
} elseif ($warning_count > 0) {
    $overall_status = 'warning';
    $overall_message = $warning_count . ' warning(s) detected';
} else {
    $overall_status = 'good';
    $overall_message = 'All systems operational';
}
?>

<?php 
$page_title = "System Health Dashboard";
include 'includes/header.php'; 
?>

<style>
    .health-card {
        border-left: 3px solid #dee2e6;
        transition: all 0.3s ease;
        margin-bottom: 0.5rem !important;
    }
    .health-card.good { border-left-color: #198754; }
    .health-card.warning { border-left-color: #ffc107; }
    .health-card.error { border-left-color: #dc3545; }
    
    .status-badge.good { background-color: #198754; }
    .status-badge.warning { background-color: #ffc107; color: #000; }
    .status-badge.error { background-color: #dc3545; }
    
    .metric-value {
        font-size: 1rem;
        font-weight: 600;
    }
    
    .last-updated {
        font-size: 0.875rem;
        color: #6c757d;
    }
    
    .refresh-btn {
        position: fixed;
        bottom: 20px;
        right: 20px;
        z-index: 1000;
    }
    
    .overall-status {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border-radius: 8px;
        padding: 1.25rem;
        margin-bottom: 1.5rem;
    }
    
    .user-activity-table {
        max-height: 250px;
        overflow-y: auto;
    }
    
    .compact-card {
        margin-bottom: 1rem;
    }
    
    .compact-card .card-body {
        padding: 1rem;
    }
    
    .health-metric {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.5rem 0.75rem;
        border-radius: 6px;
        background: #f8f9fa;
        margin-bottom: 0.5rem;
        border-left: 3px solid #dee2e6;
    }
    
    .health-metric.good { border-left-color: #198754; background: #f0f9f0; }
    .health-metric.warning { border-left-color: #ffc107; background: #fffbf0; }
    .health-metric.error { border-left-color: #dc3545; background: #fdf2f2; }
    
    .metric-info h6 {
        margin-bottom: 0.25rem;
        font-size: 0.9rem;
    }
    
    .metric-info .metric-value {
        font-size: 0.95rem;
        margin-bottom: 0.25rem;
    }
    
    .metric-info small {
        font-size: 0.75rem;
    }
</style>

<div class="container-fluid py-3">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h4 mb-1">System Health Dashboard</h1>
                <p class="text-muted mb-0 small">Real-time monitoring of system components</p>
            </div>
            <div class="last-updated">
                <i class="bi bi-clock"></i> Last updated: <?php echo date('Y-m-d H:i:s'); ?>
            </div>
        </div>

        <!-- Overall Status -->
        <div class="overall-status">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <div class="d-flex align-items-center">
                        <div class="me-3">
                            <?php if ($overall_status === 'good'): ?>
                                <i class="bi bi-check-circle-fill text-success" style="font-size: 2rem;"></i>
                            <?php elseif ($overall_status === 'warning'): ?>
                                <i class="bi bi-exclamation-triangle-fill text-warning" style="font-size: 2rem;"></i>
                            <?php else: ?>
                                <i class="bi bi-x-circle-fill text-danger" style="font-size: 2rem;"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4 class="mb-1">System Status: 
                                <span class="badge status-badge <?php echo $overall_status; ?>">
                                    <?php echo ucfirst($overall_status); ?>
                                </span>
                            </h4>
                            <p class="mb-0 text-muted"><?php echo $overall_message; ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-flex justify-content-md-end gap-2">
                        <span class="badge bg-success"><?php echo count($all_statuses) - $error_count - $warning_count; ?> OK</span>
                        <?php if ($warning_count > 0): ?>
                            <span class="badge bg-warning text-dark"><?php echo $warning_count; ?> Warnings</span>
                        <?php endif; ?>
                        <?php if ($error_count > 0): ?>
                            <span class="badge bg-danger"><?php echo $error_count; ?> Errors</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Health Check Cards - Compact Layout -->
        <div class="row g-3">
            <!-- System Health -->
            <div class="col-lg-4">
                <div class="card compact-card">
                    <div class="card-header bg-primary text-white py-2">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-cpu"></i> System Health
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php foreach ($system_health as $key => $check): ?>
                            <div class="health-metric <?php echo $check['status']; ?>">
                                <div class="metric-info">
                                    <h6><?php echo ucwords(str_replace('_', ' ', $key)); ?></h6>
                                    <div class="metric-value"><?php echo $check['value']; ?></div>
                                    <small class="text-muted"><?php echo $check['message']; ?></small>
                                </div>
                                <span class="badge status-badge <?php echo $check['status']; ?>">
                                    <?php if ($check['status'] === 'good'): ?>
                                        <i class="bi bi-check"></i>
                                    <?php elseif ($check['status'] === 'warning'): ?>
                                        <i class="bi bi-exclamation-triangle"></i>
                                    <?php else: ?>
                                        <i class="bi bi-x"></i>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Database Health -->
            <div class="col-lg-4">
                <div class="card compact-card">
                    <div class="card-header bg-success text-white py-2">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-database"></i> Database Health
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php foreach ($database_health as $key => $check): ?>
                            <div class="health-metric <?php echo $check['status']; ?>">
                                <div class="metric-info">
                                    <h6><?php echo ucwords(str_replace('_', ' ', $key)); ?></h6>
                                    <div class="metric-value"><?php echo $check['value']; ?></div>
                                    <small class="text-muted"><?php echo $check['message']; ?></small>
                                </div>
                                <span class="badge status-badge <?php echo $check['status']; ?>">
                                    <?php if ($check['status'] === 'good'): ?>
                                        <i class="bi bi-check"></i>
                                    <?php elseif ($check['status'] === 'warning'): ?>
                                        <i class="bi bi-exclamation-triangle"></i>
                                    <?php else: ?>
                                        <i class="bi bi-x"></i>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Application Health -->
            <div class="col-lg-4">
                <div class="card compact-card">
                    <div class="card-header bg-info text-white py-2">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-gear"></i> Application Health
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php foreach ($app_health as $key => $check): ?>
                            <div class="health-metric <?php echo $check['status']; ?>">
                                <div class="metric-info">
                                    <h6><?php echo ucwords(str_replace('_', ' ', $key)); ?></h6>
                                    <div class="metric-value"><?php echo $check['value']; ?></div>
                                    <small class="text-muted"><?php echo $check['message']; ?></small>
                                </div>
                                <span class="badge status-badge <?php echo $check['status']; ?>">
                                    <?php if ($check['status'] === 'good'): ?>
                                        <i class="bi bi-check"></i>
                                    <?php elseif ($check['status'] === 'warning'): ?>
                                        <i class="bi bi-exclamation-triangle"></i>
                                    <?php else: ?>
                                        <i class="bi bi-x"></i>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Activity Section - Compact -->
        <div class="row g-3 mt-1">
            <div class="col-lg-8">
                <div class="card compact-card">
                    <div class="card-header bg-warning text-dark py-2">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-people"></i> Recent User Activity
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="user-activity-table">
                            <table class="table table-hover table-sm">
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th>Role</th>
                                        <th>Last Login</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($user_activity['recent_logins'] as $login): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($login['username']); ?></td>
                                            <td>
                                                <span class="badge bg-secondary">
                                                    <?php echo ucfirst($login['role']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, H:i', strtotime($login['last_login'])); ?></td>
                                            <td>
                                                <?php 
                                                $last_login = new DateTime($login['last_login']);
                                                $now = new DateTime();
                                                $diff = $now->diff($last_login);
                                                if ($diff->i < 30): ?>
                                                    <span class="badge bg-success">Online</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Offline</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card compact-card">
                    <div class="card-header bg-dark text-white py-2">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-graph-up"></i> System Statistics
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-12">
                                <div class="d-flex justify-content-between py-1">
                                    <span>Active Sessions:</span>
                                    <strong><?php echo $user_activity['active_sessions']; ?></strong>
                                </div>
                            </div>
                            <?php foreach ($user_activity['user_stats'] as $status => $count): ?>
                                <div class="col-12">
                                    <div class="d-flex justify-content-between py-1">
                                        <span><?php echo ucfirst($status); ?> Users:</span>
                                        <strong><?php echo $count; ?></strong>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <div class="col-12">
                                <hr class="my-2">
                                <div class="d-flex justify-content-between py-1">
                                    <span>Server Uptime:</span>
                                    <strong><?php echo shell_exec('uptime -p 2>/dev/null') ?: 'N/A'; ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Refresh Button -->
    <button class="btn btn-primary refresh-btn" onclick="location.reload()">
        <i class="bi bi-arrow-clockwise"></i> Refresh
    </button>

    <script>
        // Auto-refresh every 5 minutes
        setTimeout(() => location.reload(), 300000);
        
        // Add smooth animations
        document.addEventListener('DOMContentLoaded', function() {
            const metrics = document.querySelectorAll('.health-metric');
            metrics.forEach((metric, index) => {
                metric.style.opacity = '0';
                metric.style.transform = 'translateY(10px)';
                setTimeout(() => {
                    metric.style.transition = 'all 0.3s ease';
                    metric.style.opacity = '1';
                    metric.style.transform = 'translateY(0)';
                }, index * 50);
            });
        });
    </script>

<?php include 'includes/footer.php'; ?> 