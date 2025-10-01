<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';
require_once 'includes/components/PaginationHelper.php';

// Function to get location from IP address
function getLocationFromIP($ip) {
    // Skip localhost and private IPs
    if (in_array($ip, ['127.0.0.1', '::1']) || 
        filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return 'Local/Private Network';
    }
    
    try {
        // Use cURL if available (more reliable in cPanel)
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "http://ip-api.com/json/{$ip}?fields=status,message,country,regionName,city,zip,lat,lon,isp,org");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_USERAGENT, 'GarageApp/1.0');
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($response === false || $httpCode !== 200) {
                // Try alternative service
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://ipapi.co/{$ip}/json/");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                curl_setopt($ch, CURLOPT_USERAGENT, 'GarageApp/1.0');
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($response === false || $httpCode !== 200) {
                    return 'Location unavailable';
                }
                
                $data = json_decode($response, true);
                
                if ($data && !isset($data['error'])) {
                    $location = [];
                    if (!empty($data['city'])) $location[] = $data['city'];
                    if (!empty($data['region'])) $location[] = $data['region'];
                    if (!empty($data['country_name'])) $location[] = $data['country_name'];
                    
                    $locationStr = implode(', ', $location);
                    if (!empty($data['latitude']) && !empty($data['longitude'])) {
                        $locationStr .= " ({$data['latitude']}, {$data['longitude']})";
                    }
                    
                    return $locationStr;
                }
                
                return 'Location unavailable';
            }
        } else {
            // Fallback to file_get_contents if cURL not available
        $url = "http://ip-api.com/json/{$ip}?fields=status,message,country,regionName,city,zip,lat,lon,isp,org";
            
            // Set up context with timeout and user agent
            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'user_agent' => 'GarageApp/1.0',
                    'method' => 'GET'
                ]
            ]);
            
            $response = @file_get_contents($url, false, $context);
            
            if ($response === false) {
                // Try alternative service if primary fails
                $altUrl = "https://ipapi.co/{$ip}/json/";
                $response = @file_get_contents($altUrl, false, $context);
        
        if ($response === false) {
            return 'Location unavailable';
                }
                
                $data = json_decode($response, true);
                
                if ($data && !isset($data['error'])) {
                    $location = [];
                    if (!empty($data['city'])) $location[] = $data['city'];
                    if (!empty($data['region'])) $location[] = $data['region'];
                    if (!empty($data['country_name'])) $location[] = $data['country_name'];
                    
                    $locationStr = implode(', ', $location);
                    if (!empty($data['latitude']) && !empty($data['longitude'])) {
                        $locationStr .= " ({$data['latitude']}, {$data['longitude']})";
                    }
                    
                    return $locationStr;
                }
                
                return 'Location unavailable';
            }
        }
        
        $data = json_decode($response, true);
        
        if ($data && isset($data['status']) && $data['status'] === 'success') {
            $location = [];
            if (!empty($data['city'])) $location[] = $data['city'];
            if (!empty($data['regionName'])) $location[] = $data['regionName'];
            if (!empty($data['country'])) $location[] = $data['country'];
            
            $locationStr = implode(', ', $location);
            if (!empty($data['lat']) && !empty($data['lon'])) {
                $locationStr .= " ({$data['lat']}, {$data['lon']})";
            }
            
            return $locationStr;
        } else {
            return 'Location unavailable';
        }
    } catch (Exception $e) {
        return 'Location unavailable';
    }
}

// Check if user is admin@garage.com specifically
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php?error=unauthorized');
    exit;
}

// Get user email to verify it's admin@garage.com
$stmt = $conn->prepare("SELECT email FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user['email'] !== 'admin@garage.com') {
    header('Location: index.php?error=unauthorized');
    exit;
}

$page_title = "Admin Activity Report";

// Initialize pagination helper
$paginationHelper = new PaginationHelper($conn);

// Get search parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$user_filter = isset($_GET['user_id']) ? trim($_GET['user_id']) : '';
$activity_type = isset($_GET['activity_type']) ? trim($_GET['activity_type']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

// Build base query with filters
$baseWhereClause = "1=1";
$params = [];

if (!empty($search)) {
    $searchConditions = [
        'u.username LIKE ?',
        'u.email LIKE ?',
        'ual.description LIKE ?',
        'ual.ip_address LIKE ?'
    ];
    $baseWhereClause .= " AND (" . implode(" OR ", $searchConditions) . ")";
    
    // Add search parameter multiple times for each condition
    $searchParam = "%{$search}%";
    for ($i = 0; $i < count($searchConditions); $i++) {
        $params[] = $searchParam;
    }
}

if (!empty($user_filter)) {
    $baseWhereClause .= " AND ual.user_id = ?";
    $params[] = $user_filter;
}

if (!empty($activity_type)) {
    $baseWhereClause .= " AND ual.activity_type = ?";
    $params[] = $activity_type;
}

if (!empty($date_from)) {
    $baseWhereClause .= " AND DATE(ual.created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $baseWhereClause .= " AND DATE(ual.created_at) <= ?";
    $params[] = $date_to;
}

// Build count query
$countQuery = "
    SELECT COUNT(*) as total 
    FROM user_activity_log ual
    LEFT JOIN users u ON ual.user_id = u.user_id
    WHERE $baseWhereClause
";

$countQueryData = $paginationHelper->buildCountQuery($countQuery, $params);
$paginationHelper->calculatePagination($countQueryData['query'], $countQueryData['params']);

// Build data query
$dataQuery = "
    SELECT 
        ual.*,
        u.username,
        u.email,
        u.role
    FROM user_activity_log ual
    LEFT JOIN users u ON ual.user_id = u.user_id
    WHERE $baseWhereClause
";

$dataQueryData = $paginationHelper->buildDataQuery($dataQuery, $params, "ORDER BY ual.created_at DESC");
$activities = $paginationHelper->executeDataQuery($dataQueryData['query'], $dataQueryData['params']);

// Handle AJAX requests
if ($paginationHelper->isAjaxRequest()) {
    $paginationHelper->sendAjaxResponse($activities, 'activities');
}

// Get users for filter dropdown
$stmt = $conn->prepare("SELECT user_id, username, email FROM users ORDER BY username");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get activity types for filter dropdown
$stmt = $conn->prepare("SELECT DISTINCT activity_type FROM user_activity_log ORDER BY activity_type");
$stmt->execute();
$activity_types = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get summary statistics
$stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_activities,
        COUNT(DISTINCT user_id) as unique_users,
        COUNT(DISTINCT DATE(created_at)) as active_days
    FROM user_activity_log 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$stmt->execute();
$summary_stats = $stmt->fetch(PDO::FETCH_ASSOC);

$jsVars = $paginationHelper->getJavaScriptVars();
include 'includes/header.php';
?>

<style>
    .stats-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 15px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .stats-card h3 {
        color: white;
        margin-bottom: 10px;
    }
    .stats-number {
        font-size: 2.5rem;
        font-weight: bold;
        margin-bottom: 5px;
    }
    .activity-type-badge {
        font-size: 0.8rem;
        padding: 0.25rem 0.5rem;
    }
    .ip-address {
        font-family: monospace;
        background-color: #f8f9fa;
        padding: 2px 6px;
        border-radius: 4px;
        font-size: 0.9rem;
    }
    .user-agent {
        max-width: 300px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .location-info {
        font-size: 0.9rem;
        color: #6c757d;
    }
    .location-info i {
        color: #0d6efd;
        margin-right: 4px;
    }
</style>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-3 px-3">
        <h2 class="mb-0">Admin Activity Report</h2>
    </div>

    <!-- Summary Statistics -->
    <div class="row mb-4 px-3">
        <div class="col-md-4">
            <div class="stats-card">
                <h3>Total Activities (30 days)</h3>
                <div class="stats-number"><?php echo number_format($summary_stats['total_activities']); ?></div>
                <small>All user activities</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card">
                <h3>Active Users (30 days)</h3>
                <div class="stats-number"><?php echo number_format($summary_stats['unique_users']); ?></div>
                <small>Unique users logged in</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card">
                <h3>Active Days (30 days)</h3>
                <div class="stats-number"><?php echo number_format($summary_stats['active_days']); ?></div>
                <small>Days with activity</small>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4 mx-3">
        <div class="card-body">
            <form id="searchForm" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Search</label>
                    <input type="text" class="form-control" id="searchInput" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search users, descriptions, IP...">
                </div>
                <div class="col-md-2">
                    <label class="form-label">User</label>
                    <select class="form-select" id="userFilter" name="user_id">
                        <option value="">All Users</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['user_id']; ?>"
                                    <?php echo ($user_filter == $user['user_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Activity Type</label>
                    <select class="form-select" id="activityTypeFilter" name="activity_type">
                        <option value="">All Types</option>
                        <?php foreach ($activity_types as $type): ?>
                            <option value="<?php echo $type['activity_type']; ?>"
                                    <?php echo ($activity_type == $type['activity_type']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($type['activity_type']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date From</label>
                    <input type="date" class="form-control" name="date_from" 
                           value="<?php echo htmlspecialchars($date_from); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date To</label>
                    <input type="date" class="form-control" name="date_to" 
                           value="<?php echo htmlspecialchars($date_to); ?>">
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Activity Table -->
    <div class="card mx-3">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="activityTable">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>User</th>
                            <th>Activity Type</th>
                            <th>Description</th>
                            <th>IP Address</th>
                            <th>Location</th>
                            <th>User Agent</th>
                            <th>Role</th>
                        </tr>
                    </thead>
                    <tbody id="activityTableBody">
                        <!-- Initial data will be populated by JavaScript -->
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php
            $paginationConfig = [
                'containerId' => 'paginationContainer',
                'rowsPerPageId' => 'rowsPerPage',
                'paginationInfoId' => 'paginationInfo',
                'prevBtnId' => 'prevBtn',
                'nextBtnId' => 'nextBtn',
                'rowsPerPageOptions' => [25, 50, 100, 250]
            ];
            include 'includes/components/pagination.php';
            ?>
        </div>
    </div>
</div>

<script>
// Initialize pagination
let pagination;

document.addEventListener('DOMContentLoaded', function() {
    pagination = new PaginationManager({
            endpoint: 'admin_report.php',
        tableBodyId: 'activityTableBody',
        searchFormId: 'searchForm',
        searchInputId: 'searchInput',
        clearSearchBtnId: null,
        loadingMessage: 'Loading activities...',
        errorMessage: 'Error loading activities. Please try again.',
        noDataMessage: 'No activities found',
        loadingColspan: 8,
        currentPage: <?php echo $jsVars['currentPage']; ?>,
        rowsPerPage: <?php echo $jsVars['rowsPerPage']; ?>,
        totalPages: <?php echo $jsVars['totalPages']; ?>,
        totalRecords: <?php echo $jsVars['totalRecords']; ?>,
        renderDataCallback: renderActivityTable
    });
});

function renderActivityTable(response, tableBody) {
    const activities = response.activities || [];
    
    if (!activities || activities.length === 0) {
        tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-4">
                    <i class="bi bi-exclamation-triangle fs-1 text-muted"></i>
                    <p class="mt-3">No activities found</p>
                </td>
            </tr>
        `;
        return;
    }
    
    tableBody.innerHTML = activities.map(activity => {
        const activityTypeClass = getActivityTypeClass(activity.activity_type);
        
        return `
        <tr>
            <td>${formatDateTime(activity.created_at)}</td>
            <td>
                <strong>${PaginationManager.escapeHtml(activity.username)}</strong><br>
                <small class="text-muted">${PaginationManager.escapeHtml(activity.email)}</small>
            </td>
            <td>
                <span class="badge ${activityTypeClass} activity-type-badge">
                    ${PaginationManager.escapeHtml(activity.activity_type)}
                </span>
            </td>
            <td>${PaginationManager.escapeHtml(activity.description)}</td>
            <td>
                <span class="ip-address">${PaginationManager.escapeHtml(activity.ip_address)}</span>
            </td>
            <td>
                <span class="location-info" data-ip="${PaginationManager.escapeHtml(activity.ip_address)}">
                    <i class="bi bi-geo-alt"></i> Loading...
                </span>
            </td>
            <td>
                <div class="user-agent" title="${PaginationManager.escapeHtml(activity.user_agent)}">
                    ${PaginationManager.escapeHtml(activity.user_agent)}
                </div>
            </td>
            <td>
                <span class="badge bg-secondary">${PaginationManager.escapeHtml(activity.role)}</span>
            </td>
        </tr>
    `}).join('');
    
    // Load locations for all IP addresses
    loadLocationsForTable();
}

function getActivityTypeClass(activityType) {
    switch(activityType.toLowerCase()) {
        case 'login': return 'bg-success';
        case 'logout': return 'bg-danger';
        case 'page_access': return 'bg-primary';
        case 'data_access': return 'bg-info';
        case 'data_modification': return 'bg-warning text-dark';
        case 'error': return 'bg-danger';
        default: return 'bg-secondary';
    }
}

function formatDateTime(dateString) {
    const date = new Date(dateString);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false
    }).replace(',', '');
}



// Function to load location information for IP addresses
function loadLocationsForTable() {
    const locationElements = document.querySelectorAll('.location-info[data-ip]');
    
    locationElements.forEach(element => {
        const ip = element.getAttribute('data-ip');
        
        // Skip localhost and private IPs
        if (ip === '127.0.0.1' || ip === '::1' || 
            ip.startsWith('192.168.') || ip.startsWith('10.') || ip.startsWith('172.')) {
            element.innerHTML = '<i class="bi bi-geo-alt"></i> Local/Private Network';
            return;
        }
        
        // Use our server-side API for better production compatibility
        fetch('api/get_location.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ ip: ip })
        })
            .then(response => response.json())
            .then(data => {
            if (data && data.success) {
                element.innerHTML = `<i class="bi bi-geo-alt"></i> ${data.location}`;
                } else {
                    element.innerHTML = '<i class="bi bi-geo-alt"></i> Location unavailable';
                }
            })
            .catch(error => {
            console.log('Location service error for IP ' + ip + ':', error);
                element.innerHTML = '<i class="bi bi-geo-alt"></i> Location unavailable';
            });
    });
}
</script>

<?php include 'includes/footer.php'; ?>
