<?php
// Redirect from mechanic_schedule.php to perform_repair.php
$mechanic_id = isset($_GET['id']) ? intval($_GET['id']) : null;

if ($mechanic_id) {
    header("Location: perform_repair.php?mechanic_id=" . $mechanic_id);
} else {
    header("Location: perform_repair.php");
}
exit; 