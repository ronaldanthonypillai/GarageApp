<?php
session_start();
require_once 'config/database.php';

// Check if work order ID is provided
if (!isset($_GET['work_order_id'])) {
    header('Location: work_orders.php');
    exit;
}

$work_order_id = $_GET['work_order_id'];

// Fetch work order details
$stmt = $conn->prepare("
    SELECT wo.*, 
           v.year, v.make, v.model, v.unit_number,
           c.name as customer_name
    FROM work_orders wo
    JOIN vehicles v ON wo.vehicle_id = v.vehicle_id
    JOIN customers c ON v.customer_id = c.customer_id
    WHERE wo.work_order_id = ?
");
$stmt->execute([$work_order_id]);
$work_order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work_order) {
    header('Location: work_orders.php');
    exit;
}

// Fetch mechanics for assignment
$stmt = $conn->prepare("
    SELECT mechanic_id, name 
    FROM mechanics 
    ORDER BY name
");
$stmt->execute();
$mechanics = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get current user's rate if they are a mechanic
$current_user_rate = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $conn->prepare("
        SELECT rate 
        FROM mechanics 
        WHERE user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) {
        $current_user_rate = $result['rate'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Labor Entry - Diesel Garage</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Add Labor Entry</h2>
            <a href="work_order_view.php?id=<?php echo $work_order_id; ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Work Order
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form id="addLaborEntryForm">
                    <input type="hidden" name="work_order_id" value="<?php echo $work_order_id; ?>">
                    
                    <!-- Basic Information -->
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Work Order #</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($work_order['work_order_number']); ?>" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Customer</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($work_order['customer_name']); ?>" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Vehicle</label>
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($work_order['year'] . ' ' . $work_order['make'] . ' ' . $work_order['model'] . ' (' . $work_order['unit_number'] . ')'); ?>" readonly>
                        </div>
                    </div>

                    <!-- Labor Details -->
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label for="mechanic_id" class="form-label">Mechanic</label>
                            <select class="form-select" id="mechanic_id" name="mechanic_id" required>
                                <option value="">Select Mechanic</option>
                                <?php foreach ($mechanics as $mech): ?>
                                    <option value="<?php echo $mech['mechanic_id']; ?>" data-rate="<?php echo $mech['rate']; ?>">
                                        <?php echo htmlspecialchars($mech['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="date" class="form-label">Date</label>
                            <input type="date" class="form-control" id="date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="hours" class="form-label">Hours</label>
                            <input type="number" class="form-control" id="hours" name="hours" step="0.25" min="0.25" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label for="rate" class="form-label">Rate</label>
                            <input type="number" class="form-control" id="rate" name="rate" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount</label>
                            <input type="text" class="form-control" id="amount" readonly>
                        </div>
                        <div class="col-md-4">
                            <label for="description" class="form-label">Description</label>
                            <input type="text" class="form-control" id="description" name="description" required>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-plus-circle"></i> Add Labor Entry
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/main.js"></script>
    <script>
        // Calculate amount when hours or rate changes
        function calculateAmount() {
            const hours = parseFloat(document.getElementById('hours').value) || 0;
            const rate = parseFloat(document.getElementById('rate').value) || 0;
            const amount = hours * rate;
            document.getElementById('amount').value = amount.toFixed(2);
        }

        // Update rate when mechanic is selected
        document.getElementById('mechanic_id').addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const rate = selectedOption.dataset.rate;
            if (rate) {
                document.getElementById('rate').value = rate;
                calculateAmount();
            }
        });

        // Calculate amount when hours or rate changes
        document.getElementById('hours').addEventListener('input', calculateAmount);
        document.getElementById('rate').addEventListener('input', calculateAmount);

        // Handle form submission
        document.getElementById('addLaborEntryForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('api/add_labor_entry.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.href = `work_order_view.php?id=${data.work_order_id}`;
                } else {
                    alert('Error adding labor entry: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error adding labor entry');
            });
        });
    </script>
</body>
</html> 