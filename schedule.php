<?php
require_once 'includes/init.php';
require_once 'includes/session_config.php';
require_once 'includes/auth_check.php';
require_once 'config/database.php';

// Fetch all mechanics
$stmt = $conn->prepare("SELECT mechanic_id, name FROM mechanics WHERE status = 'Available' ORDER BY name");
$stmt->execute();
$mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all repair bays
$stmt = $conn->prepare("SELECT bay_id, bay_number FROM repair_bays WHERE status = 'Available' ORDER BY bay_number");
$stmt->execute();
$repair_bays = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Default to current week
$start_date = new DateTime('monday this week');
$end_date = clone $start_date;
$end_date->modify('+6 days');

// Helper function to get status color
function getStatusColor($status, $start_datetime = null, $end_datetime = null) {
    // Check for overdue items
    if ($status === 'Scheduled' && $end_datetime) {
        $end = new DateTime($end_datetime);
        $now = new DateTime();
        if ($end < $now) {
            return '#DC2626'; // Bright red color for overdue items
        }
    }
    
    // Regular status colors
    switch ($status) {
        case 'Scheduled':
            return '#4F46E5'; // A rich indigo color
        case 'In Progress':
            return '#F97316'; // Professional orange
        case 'Completed':
            return '#059669'; // A darker emerald green
        default:
            return '#6B7280'; // A neutral gray for unknown status
    }
}

// Fetch schedule data
$stmt = $conn->prepare("
    SELECT 
        wo.work_order_id,
        wo.work_order_number,
        wo.status as work_order_status,
        wo.priority,
        c.name as customer_name,
        v.make, v.model, v.year, v.unit_number,
        wori.work_order_repair_item_id,
        ri.name as repair_item_name,
        ri.estimated_hours,
        GROUP_CONCAT(DISTINCT d.defect_id) as defect_id,
        GROUP_CONCAT(DISTINCT d.name) as defect_name,
        GROUP_CONCAT(DISTINCT d.description) as defect_description,
        GROUP_CONCAT(DISTINCT ma.mechanic_id) as mechanic_id,
        GROUP_CONCAT(DISTINCT m.name SEPARATOR ', ') as mechanic_name,
        ma.bay_id,
        rb.bay_number,
        ma.start_datetime,
        ma.end_datetime,
        COALESCE(ma.status, 'Scheduled') as assignment_status
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    JOIN work_order_repair_items wori ON wo.work_order_id = wori.work_order_id
    JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
    LEFT JOIN defect_repair_items dri ON ri.repair_item_id = dri.repair_item_id
    LEFT JOIN defects d ON dri.defect_id = d.defect_id AND d.work_order_id = wo.work_order_id
    LEFT JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
    LEFT JOIN mechanics m ON ma.mechanic_id = m.mechanic_id
    LEFT JOIN repair_bays rb ON ma.bay_id = rb.bay_id
    WHERE 
        wo.status != 'Cancelled'
        AND (
            wo.status != 'Completed' 
            OR 
            (wo.status = 'Completed' AND ma.end_datetime >= DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY))
        )
    GROUP BY 
        wo.work_order_id,
        wo.work_order_number,
        wo.status,
        wo.priority,
        c.name,
        v.make, v.model, v.year, v.unit_number,
        wori.work_order_repair_item_id,
        ri.name,
        ri.estimated_hours,
        ma.bay_id,
        rb.bay_number,
        ma.start_datetime,
        ma.end_datetime,
        ma.status
    ORDER BY 
        CASE 
            WHEN wo.status = 'In Progress' THEN 1
            WHEN wo.status = 'Scheduled' THEN 2
            ELSE 3 
        END,
        wo.priority DESC,
        wo.work_order_number
");

$stmt->execute();
$scheduleData = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Update to FullCalendar v6 -->
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/main.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <!-- jQuery DateTimePicker CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/jquery-datetimepicker/2.5.20/jquery.datetimepicker.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/schedule.css" rel="stylesheet">
    
    <!-- Load Moment.js and Moment Timezone here -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment-timezone/0.5.37/moment-timezone-with-data.min.js"></script>
    <script>
        // Set Moment.js default timezone *before* other scripts that might use it
        moment.tz.setDefault('America/Toronto');
    </script>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0">Schedule</h1>
            
            <!-- View Toggle in Center -->
            <div class="view-toggle btn-group">
                <button class="btn btn-primary active" data-view="calendar">
                    <i class="bi bi-calendar3"></i> Calendar
                </button>
                <button class="btn btn-outline-primary" data-view="board">
                    <i class="bi bi-kanban"></i> Board
                </button>
                <button class="btn btn-outline-primary" data-view="timeline">
                    <i class="bi bi-diagram-3"></i> Timeline
                </button>
            </div>
            
            <!-- Right Side Controls -->
            <div class="d-flex align-items-center gap-3">
                <!-- Zoom Controls -->
                <div class="zoom-controls btn-group">
                    <button class="btn btn-outline-secondary" id="zoomOut" title="Zoom Out">
                        <i class="bi bi-zoom-out"></i>
                    </button>
                    <button class="btn btn-outline-secondary" id="zoomReset" title="Reset Zoom">
                        <i class="bi bi-zoom-in"></i>
                    </button>
                    <button class="btn btn-outline-secondary" id="zoomIn" title="Zoom In">
                        <i class="bi bi-zoom-in"></i>
                    </button>
                </div>
                
                <!-- New Work Order Button -->
                <a href="work_order_add.php" class="btn btn-primary" target="_blank">
                    <i class="bi bi-plus-circle"></i> New Work Order
                </a>
            </div>
        </div>

        <!-- Common Filter Section -->
        <div class="filter-section mb-4">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="mechanicFilter" class="form-label">Mechanic</label>
                    <select id="mechanicFilter" class="form-select select2">
                        <option value="">All Mechanics</option>
                        <?php foreach ($mechanics as $mechanic): ?>
                            <option value="<?= $mechanic['mechanic_id'] ?>"><?= htmlspecialchars($mechanic['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="bayFilter" class="form-label">Bay</label>
                    <select id="bayFilter" class="form-select select2">
                        <option value="">All Bays</option>
                        <?php foreach ($repair_bays as $bay): ?>
                            <option value="<?= $bay['bay_id'] ?>">Bay <?= htmlspecialchars($bay['bay_number']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="priorityFilter" class="form-label">Priority</label>
                    <select id="priorityFilter" class="form-select select2">
                        <option value="">All Priorities</option>
                        <option value="Urgent">Urgent</option>
                        <option value="High">High</option>
                        <option value="Medium">Medium</option>
                        <option value="Low">Low</option>
                    </select>
                    </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div>
                        <button id="resetFilters" class="btn btn-outline-secondary w-100">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset Filters
                    </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Calendar View Container -->
        <div id="calendarContainer">
                <div id="calendar"></div>
            </div>

        <!-- Board View Container -->
        <div id="boardContainer" style="display: none;">
            <div class="row"></div>
        </div>

        <!-- Timeline View Container -->
        <div id="timelineContainer" style="display: none;">
            <div class="timeline-wrapper">
                <div class="timeline-header">
                    <div class="timeline-resource-header">Resources</div>
                    <div class="timeline-time-header" id="timelineTimeHeader"></div>
                </div>
                <div class="timeline-body" id="timelineBody"></div>
            </div>
        </div>
    </div>

    <!-- Floating Unscheduled Work Notification -->
    <div id="unscheduledWorkNotification" class="unscheduled-notification" style="display: none;">
        <div class="notification-icon">
            <i class="bi bi-calendar-x"></i>
            <span class="notification-badge" id="unscheduledCount">0</span>
        </div>
    </div>

    <!-- Unscheduled Work Panel -->
    <div id="unscheduledWorkPanel" class="unscheduled-work-panel">
        <div class="panel-header">
            <div class="panel-title">
                <i class="bi bi-calendar-plus"></i>
                Unscheduled Work
            </div>
            <button type="button" class="btn-close-panel" id="closeUnscheduledPanel">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        
        <div class="panel-filters">
            <div class="row g-2">
                <div class="col-md-6">
                    <select id="unscheduledCustomerFilter" class="form-select form-select-sm">
                        <option value="">All Customers</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <select id="unscheduledPriorityFilter" class="form-select form-select-sm">
                        <option value="">All Priorities</option>
                        <option value="Urgent">Urgent</option>
                        <option value="High">High</option>
                        <option value="Medium">Medium</option>
                        <option value="Low">Low</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="panel-content" id="unscheduledWorkContent">
            <div class="loading-state">
                <i class="bi bi-hourglass-split"></i>
                Loading unscheduled work...
            </div>
        </div>
    </div>

    <!-- Panel Overlay -->
    <div id="panelOverlay" class="panel-overlay"></div>

    <!-- Assignment Modal -->
    <div class="modal fade" id="assignmentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Schedule Assignment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="assignmentForm">
                        <input type="hidden" name="work_order_repair_item_id" id="workOrderRepairItemId">
                        <input type="hidden" name="work_order_id" id="workOrderId">
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Work Order</label>
                                <input type="text" class="form-control" id="workOrderInfo" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Vehicle</label>
                                <input type="text" class="form-control" id="vehicleInfo" readonly>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Repair Item</label>
                                <input type="text" class="form-control" id="repairItemInfo" readonly>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Related Defect</label>
                                <textarea class="form-control" id="defectInfo" readonly rows="2"></textarea>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Assigned Mechanics</label>
                                <select class="form-select" name="mechanic_id">
                                    <option value="">Select Mechanic</option>
                                    <?php foreach ($mechanics as $mechanic): ?>
                                        <option value="<?php echo $mechanic['mechanic_id']; ?>">
                                            <?php echo htmlspecialchars($mechanic['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Repair Bay</label>
                                <select class="form-select" name="bay_id">
                                    <option value="">Select Bay</option>
                                    <?php foreach ($repair_bays as $bay): ?>
                                        <option value="<?php echo $bay['bay_id']; ?>">
                                            Bay <?php echo htmlspecialchars($bay['bay_number']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Start Date & Time</label>
                                <div class="input-group">
                                    <input type="text" class="form-control datetime-picker" name="start_datetime" required>
                                    <span class="input-group-text"><i class="bi bi-calendar-clock"></i></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">End Date & Time</label>
                                <div class="input-group">
                                    <input type="text" class="form-control datetime-picker" name="end_datetime" required>
                                    <span class="input-group-text"><i class="bi bi-calendar-clock"></i></span>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-12">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status">
                                    <option value="Scheduled">Scheduled</option>
                                    <option value="In Progress">In Progress</option>
                                    <option value="Completed">Completed</option>
                                </select>
                            </div>
                        </div>

                        <!-- Availability Results Section -->
                        <div id="availabilityResults" style="display: none;" class="mt-4">
                            <div class="alert alert-info">
                                <h6 class="alert-heading"><i class="bi bi-info-circle"></i> Availability Check Results</h6>
                                <div id="availabilityContent"></div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-outline-primary" id="viewWorkOrder">
                        <i class="bi bi-eye"></i> View Work Order
                    </button>
                    <div class="ms-auto">
                        <button type="button" class="btn btn-info me-2" id="checkAvailability">
                            <i class="bi bi-search"></i> Check Availability
                        </button>
                    <button type="button" class="btn btn-primary" id="saveAssignment">Save Assignment</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Update to FullCalendar v6 -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
    <!-- Add FullCalendar Moment Plugin for proper timezone handling in v6 -->
    <script src="https://cdn.jsdelivr.net/npm/@fullcalendar/moment@6.1.8/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- jQuery DateTimePicker JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-datetimepicker/2.5.20/jquery.datetimepicker.full.min.js"></script>
    <script>
        // Pass PHP data to JavaScript
        window.scheduleData = <?php 
            $calendarEvents = array_map(function($item) {
                $torontoTz = new DateTimeZone('America/Toronto');
                $start = null;
                $end = null;
                if (!empty($item['start_datetime'])) {
                    try {
                        $start = new DateTime($item['start_datetime'], $torontoTz);
                    } catch (Exception $e) {
                        error_log("Error parsing start date: " . $e->getMessage());
                    }
                }
                if (!empty($item['end_datetime'])) {
                    try {
                        $end = new DateTime($item['end_datetime'], $torontoTz);
                    } catch (Exception $e) {
                        error_log("Error parsing end date: " . $e->getMessage());
                    }
                }
                $startFormatted = $start ? $start->format('c') : null;
                $endFormatted = $end ? $end->format('c') : null;
                return [
                    'id' => $item['work_order_repair_item_id'],
                    'title' => $item['work_order_number'] . ' - ' . $item['repair_item_name'],
                    'start' => $startFormatted,
                    'end' => $endFormatted,
                    'backgroundColor' => getStatusColor($item['assignment_status'], $item['start_datetime'], $item['end_datetime']),
                    'borderColor' => getStatusColor($item['assignment_status'], $item['start_datetime'], $item['end_datetime']),
                    'extendedProps' => array_merge($item, [
                        'start_datetime' => $item['start_datetime'],
                        'end_datetime' => $item['end_datetime']
                    ])
                ];
            }, $scheduleData);
            echo json_encode($calendarEvents);
        ?>;

        window.userTimezone = 'America/Toronto'; 

        // Initialize Select2, datetimepicker, and other non-FullCalendar elements
        $(document).ready(function() {
            $('.select2').select2({
                width: '100%',
                placeholder: 'Select an option'
            });

            $('.datetime-picker').datetimepicker({
                format: 'Y-m-d H:i',
                formatDate: 'Y-m-d',
                formatTime: 'H:i',
                step: 60,
                scrollInput: false,
                theme: 'default',
                todayButton: true,
                closeOnDateSelect: true,
                validateOnBlur: true,
                dayOfWeekStart: 1,
                timepickerScrollbar: false,
                position: 'bottom'
            });

            $('input[name="start_datetime"]').datetimepicker({
                onShow: function(ct) {
                    const endValue = $('input[name="end_datetime"]').val();
                    if (endValue) {
                        this.setOptions({
                            maxDate: moment(endValue, 'YYYY-MM-DD HH:mm').format('YYYY/MM/DD')
                        });
                    }
                }
            });

            $('input[name="end_datetime"]').datetimepicker({
                onShow: function(ct) {
                    const startValue = $('input[name="start_datetime"]').val();
                    if (startValue) {
                        this.setOptions({
                            minDate: moment(startValue, 'YYYY-MM-DD HH:mm').format('YYYY/MM/DD')
                        });
                    }
                }
            });
        });
    </script>
    <script src="assets/js/schedule.js"></script>
</body>
</html> 