<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION['manager_id'])) {
    header("Location: login.php");
    exit;
}

// Total Events
$totalEvents = $pdo->query(
    "SELECT COUNT(*) FROM events"
)->fetchColumn();

// Total Employees
$totalEmployees = $pdo->query(
    "SELECT COUNT(*) FROM employees"
)->fetchColumn();

// Total Registrations
$totalRegistrations = $pdo->query(
    "SELECT COUNT(*) FROM registrations"
)->fetchColumn();

// Total Revenue from successful payments
$totalRevenue = $pdo->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM payments
     WHERE payment_status = 'paid'"
)->fetchColumn();

// Recent Registrations
$sql = "SELECT
            employees.name AS employee_name,
            events.title AS event_title,
            registrations.registered_at
        FROM registrations
        JOIN employees
            ON registrations.employee_id = employees.id
        JOIN events
            ON registrations.event_id = events.id
        ORDER BY registrations.registered_at DESC
        LIMIT 5";

$recentRegistrations = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Manager Dashboard</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>

<body>

<div class="sidebar">

    <h2>Event Manager</h2>

    <a href="dashboard.php" class="active">Dashboard</a>

    <a href="create-event.php">Create Event</a>

    <a href="events.php">Manage Events</a>

    <a href="registrations.php">Registrations</a>

    <a href="payments.php">Payments</a>

    <a href="reports.php">Reports</a>

    <a href="logout.php">Logout</a>

</div>

<div class="main">

    <div class="topbar">

        <div>
            <h1>Dashboard</h1>
            <p>Welcome back, <?= htmlspecialchars($_SESSION['manager_name']) ?></p>
        </div>

        <a href="logout.php">Logout</a>

    </div>

    <div class="cards">

        <div class="card">
            <h3>Total Events</h3>
            <h1><?= $totalEvents ?></h1>
        </div>

        <div class="card">
            <h3>Total Employees</h3>
            <h1><?= $totalEmployees ?></h1>
        </div>

        <div class="card">
            <h3>Total Registrations</h3>
            <h1><?= $totalRegistrations ?></h1>
        </div>

        <div class="card">
            <h3>Total Revenue</h3>
            <h1>₹<?= number_format((float)$totalRevenue, 2) ?></h1>
        </div>

    </div>

    <div class="section">

        <h2>Recent Registrations</h2>

        <table>

            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Event</th>
                    <th>Registration Date</th>
                </tr>
            </thead>

            <tbody>

                <?php if (count($recentRegistrations) > 0): ?>

                    <?php foreach ($recentRegistrations as $registration): ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars($registration['employee_name']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($registration['event_title']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($registration['registered_at']) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="3">No registrations yet.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>