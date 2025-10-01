<?php
require_once '../includes/init.php';
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }

    $search = $_GET['search'] ?? '';
    $limit = intval($_GET['limit'] ?? 20);

    // Search inventory for parts with current stock
    $whereClause = "WHERE i.is_active = 1 AND i.current_stock > 0";
    $params = [];

    if (!empty($search)) {
        $whereClause .= " AND (i.part_name_number LIKE ? OR i.description LIKE ? OR i.manufacturer_part_number LIKE ?)";
        $searchParam = "%$search%";
        $params = [$searchParam, $searchParam, $searchParam];
    }

    $stmt = $conn->prepare("
        SELECT 
            i.inventory_id,
            i.part_name_number,
            i.description,
            i.manufacturer_part_number,
            i.current_stock,
            i.unit_cost,
            i.sale_price,
            i.picture_url
        FROM inventory i
        $whereClause
        ORDER BY i.part_name_number ASC
        LIMIT ?
    ");

    $params[] = $limit;
    $stmt->execute($params);
    $inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'inventory' => $inventory
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?> 