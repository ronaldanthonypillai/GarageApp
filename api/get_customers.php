<?php
require_once '../includes/init.php';
require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Check permission for viewing customers
requirePermission('manage_customers');

header('Content-Type: application/json');

try {
    // Get customers with vehicle count, ordered by vehicle count (descending) then by name
    $query = "
        SELECT 
            c.customer_id,
            c.name,
            c.email,
            c.phone,
            COUNT(v.vehicle_id) as vehicle_count
        FROM customers c
        LEFT JOIN vehicles v ON c.customer_id = v.customer_id
        GROUP BY c.customer_id, c.name, c.email, c.phone
        ORDER BY vehicle_count DESC, c.name ASC
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'customers' => $customers
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error loading customers: ' . $e->getMessage()
    ]);
}
?>
