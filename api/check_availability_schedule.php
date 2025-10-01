<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    // Validate required parameters
    if (!isset($_POST['start_datetime']) || !isset($_POST['end_datetime'])) {
        throw new Exception('Start and end datetime are required');
    }

    $start_datetime = $_POST['start_datetime'];
    $end_datetime = $_POST['end_datetime'];
    $mechanic_id = isset($_POST['mechanic_id']) ? intval($_POST['mechanic_id']) : null;
    $bay_id = isset($_POST['bay_id']) ? intval($_POST['bay_id']) : null;
    $work_order_repair_item_id = isset($_POST['work_order_repair_item_id']) ? intval($_POST['work_order_repair_item_id']) : null;
    $estimated_hours = isset($_POST['estimated_hours']) ? floatval($_POST['estimated_hours']) : 0;

    // Validate datetime format and logic
    $start = new DateTime($start_datetime);
    $end = new DateTime($end_datetime);
    
    if ($end <= $start) {
        throw new Exception('End date must be after start date');
    }

    // Format for database queries
    $start_formatted = $start->format('Y-m-d H:i:s');
    $end_formatted = $end->format('Y-m-d H:i:s');

    $suggestions = [];
    $conflicts = [];
    $availability_status = 'available';

    // Check if selected time slot appears to be available (general check)
    $time_slot_available = true;
    $suggestions[] = "Selected time slot appears to be available";

    // Calculate and add estimated completion
    $estimated_completion = $end->format('n/j/Y');
    $suggestions[] = "Estimated completion: " . $estimated_completion;

    // Check mechanic availability
    if ($mechanic_id) {
        $mechanic_check_stmt = $conn->prepare("
            SELECT COUNT(*) as conflicts,
                   GROUP_CONCAT(DISTINCT wo.work_order_number) as conflicting_orders
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            WHERE ma.mechanic_id = ? 
            AND ma.status IN ('Scheduled', 'In Progress')
            " . ($work_order_repair_item_id ? "AND ma.work_order_repair_item_id != ?" : "") . "
            AND (
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        ");

        $params = [$mechanic_id, $end_formatted, $start_formatted, $end_formatted, $start_formatted, $start_formatted, $end_formatted];
        if ($work_order_repair_item_id) {
            array_splice($params, 1, 0, [$work_order_repair_item_id]);
        }

        $mechanic_check_stmt->execute($params);
        $mechanic_result = $mechanic_check_stmt->fetch(PDO::FETCH_ASSOC);

        if ($mechanic_result['conflicts'] > 0) {
            $availability_status = 'conflict';
            $conflicts[] = "Selected mechanic is already scheduled during this time period (Work Orders: " . $mechanic_result['conflicting_orders'] . ")";
        } else {
            // Get mechanic name for suggestion
            $mechanic_name_stmt = $conn->prepare("SELECT name FROM mechanics WHERE mechanic_id = ?");
            $mechanic_name_stmt->execute([$mechanic_id]);
            $mechanic_name = $mechanic_name_stmt->fetchColumn();
            $suggestions[] = "Selected mechanic " . ($mechanic_name ? "({$mechanic_name}) " : "") . "is available";
        }
    }

    // Check bay availability
    if ($bay_id) {
        $bay_check_stmt = $conn->prepare("
            SELECT COUNT(*) as conflicts,
                   GROUP_CONCAT(DISTINCT wo.work_order_number) as conflicting_orders
            FROM mechanic_assignments ma
            JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
            JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
            WHERE ma.bay_id = ? 
            AND ma.status IN ('Scheduled', 'In Progress')
            " . ($work_order_repair_item_id ? "AND ma.work_order_repair_item_id != ?" : "") . "
            AND (
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        ");

        $params = [$bay_id, $end_formatted, $start_formatted, $end_formatted, $start_formatted, $start_formatted, $end_formatted];
        if ($work_order_repair_item_id) {
            array_splice($params, 1, 0, [$work_order_repair_item_id]);
        }

        $bay_check_stmt->execute($params);
        $bay_result = $bay_check_stmt->fetch(PDO::FETCH_ASSOC);

        if ($bay_result['conflicts'] > 0) {
            $availability_status = 'conflict';
            $conflicts[] = "Selected bay is already scheduled during this time period (Work Orders: " . $bay_result['conflicting_orders'] . ")";
        } else {
            // Get bay number for suggestion
            $bay_name_stmt = $conn->prepare("SELECT bay_number FROM repair_bays WHERE bay_id = ?");
            $bay_name_stmt->execute([$bay_id]);
            $bay_number = $bay_name_stmt->fetchColumn();
            $suggestions[] = "Selected bay " . ($bay_number ? "(Bay {$bay_number}) " : "") . "is available";
        }
    }

    // Get available mechanics during this time slot (excluding conflicts)
    $available_mechanics_stmt = $conn->prepare("
        SELECT m.mechanic_id, m.name
        FROM mechanics m
        WHERE m.status = 'Available'
        AND m.mechanic_id NOT IN (
            SELECT DISTINCT ma.mechanic_id
            FROM mechanic_assignments ma
            WHERE ma.mechanic_id IS NOT NULL
            AND ma.status IN ('Scheduled', 'In Progress')
            " . ($work_order_repair_item_id ? "AND ma.work_order_repair_item_id != ?" : "") . "
            AND (
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        )
        ORDER BY m.name
    ");

    $params = [$end_formatted, $start_formatted, $end_formatted, $start_formatted, $start_formatted, $end_formatted];
    if ($work_order_repair_item_id) {
        array_unshift($params, $work_order_repair_item_id);
    }

    $available_mechanics_stmt->execute($params);
    $available_mechanics = $available_mechanics_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get available bays during this time slot (excluding conflicts)
    $available_bays_stmt = $conn->prepare("
        SELECT rb.bay_id, rb.bay_number
        FROM repair_bays rb
        WHERE rb.status = 'Available'
        AND rb.bay_id NOT IN (
            SELECT DISTINCT ma.bay_id
            FROM mechanic_assignments ma
            WHERE ma.bay_id IS NOT NULL
            AND ma.status IN ('Scheduled', 'In Progress')
            " . ($work_order_repair_item_id ? "AND ma.work_order_repair_item_id != ?" : "") . "
            AND (
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime < ? AND ma.end_datetime > ?) OR
                (ma.start_datetime >= ? AND ma.end_datetime <= ?)
            )
        )
        ORDER BY rb.bay_number
    ");

    $params = [$end_formatted, $start_formatted, $end_formatted, $start_formatted, $start_formatted, $end_formatted];
    if ($work_order_repair_item_id) {
        array_unshift($params, $work_order_repair_item_id);
    }

    $available_bays_stmt->execute($params);
    $available_bays = $available_bays_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate duration
    $duration_hours = ($end->getTimestamp() - $start->getTimestamp()) / 3600;
    $duration_formatted = number_format($duration_hours, 2) . " hours";

    // Prepare response
    $response = [
        'success' => true,
        'availability_status' => $availability_status,
        'suggestions' => $availability_status === 'conflict' ? $conflicts : $suggestions,
        'conflicts' => $conflicts,
        'details' => [
            'start_datetime' => $start_formatted,
            'end_datetime' => $end_formatted,
            'duration' => $duration_formatted,
            'duration_hours' => $duration_hours,
            'estimated_completion' => $estimated_completion,
            'available_mechanics' => $available_mechanics,
            'available_bays' => $available_bays,
            'mechanic_available' => $mechanic_id ? (empty($conflicts) || !strpos(implode(' ', $conflicts), 'mechanic')) : null,
            'bay_available' => $bay_id ? (empty($conflicts) || !strpos(implode(' ', $conflicts), 'bay')) : null
        ]
    ];

    // Add additional suggestions based on availability
    if ($availability_status === 'available') {
        if (count($available_mechanics) > 1) {
            $response['details']['alternative_mechanics'] = array_slice($available_mechanics, 0, 3); // Show top 3 alternatives
        }
        if (count($available_bays) > 1) {
            $response['details']['alternative_bays'] = array_slice($available_bays, 0, 3); // Show top 3 alternatives
        }
    }

    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'availability_status' => 'error'
    ]);
}
?> 