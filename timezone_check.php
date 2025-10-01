<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';

// Only allow admin access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

require_once 'config/database.php';

echo "<h2>Timezone Settings Check</h2>";
echo "<div class='container mt-4'>";
echo "<div class='card'>";
echo "<div class='card-body'>";
echo "<pre>";

// PHP Settings
echo "PHP Timezone Settings:\n";
echo "==================\n";
echo "PHP Default Timezone: " . date_default_timezone_get() . "\n";
echo "Current PHP Time: " . date('Y-m-d H:i:s') . "\n\n";

// MySQL Settings
echo "MySQL Timezone Settings:\n";
echo "==================\n";
try {
    $stmt = $conn->query("SELECT @@global.time_zone as global_tz, @@session.time_zone as session_tz");
    $tzSettings = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "Global Timezone: " . $tzSettings['global_tz'] . "\n";
    echo "Session Timezone: " . $tzSettings['session_tz'] . "\n\n";
    
    // Check if timezone tables are installed
    $stmt = $conn->query("SELECT COUNT(*) FROM mysql.time_zone_name WHERE Name = 'America/Toronto'");
    $hasTimezoneTables = $stmt->fetchColumn() > 0;
    echo "Timezone Tables Installed: " . ($hasTimezoneTables ? 'Yes' : 'No') . "\n\n";
    
    // Test timezone conversion
    echo "Timezone Conversion Test:\n";
    echo "==================\n";
    $stmt = $conn->query("
        SELECT 
            NOW() as current_time,
            CONVERT_TZ(NOW(), @@session.time_zone, 'UTC') as utc_time,
            CONVERT_TZ(NOW(), 'UTC', @@session.time_zone) as local_time
    ");
    $times = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "Current Time: " . $times['current_time'] . "\n";
    echo "UTC Time: " . $times['utc_time'] . "\n";
    echo "Local Time: " . $times['local_time'] . "\n";
    
} catch (PDOException $e) {
    echo "Error checking MySQL timezone settings: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "</div>"; // card-body
echo "</div>"; // card
echo "<div class='mt-3'>";
echo "<a href='index.php' class='btn btn-secondary'>Back to Dashboard</a>";
echo "</div>";
echo "</div>"; // container 