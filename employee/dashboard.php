<?php
session_start();

require_once "../config/database.php";

date_default_timezone_set('Asia/Kolkata');

// Check employee login
if (!isset($_SESSION['employee_id'])) {
    header("Location: login.php");
    exit;
}

$employeeId = $_SESSION['employee_id'];
$employeeName = $_SESSION['employee_name'];

// Fetch employee details
$stmt = $pdo->prepare("
    SELECT name, email, department
    FROM employees
    WHERE id = ?
");

$stmt->execute([$employeeId]);
$employee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$employee) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Fetch employee registrations
$stmt = $pdo->prepare("
    SELECT
        r.id AS registration_id,
        r.registration_status,
        r.registered_at,
        e.id AS event_id,
        e.title,
        e.description,
        e.event_date,
        e.venue,
        e.registration_fee,
        e.poster,
        p.payment_status,
        p.razorpay_payment_id
    FROM registrations r
    INNER JOIN events e ON r.event_id = e.id
    LEFT JOIN payments p ON p.registration_id = r.id
    WHERE r.employee_id = ?
    ORDER BY r.registered_at DESC
");

$stmt->execute([$employeeId]);
$registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dashboard statistics
$totalRegistrations = count($registrations);

$confirmedRegistrations = 0;
$pendingPayments = 0;

foreach ($registrations as $registration) {

    if ($registration['payment_status'] === 'paid') {
        $confirmedRegistrations++;
    } else {
        $pendingPayments++;
    }
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Dashboard | NIET Events</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f4f6fb;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #111827;
        }

        .navbar-brand {
            color: white;
            font-size: 22px;
            font-weight: bold;
        }

        .dashboard-container {
            max-width: 1200px;
            margin: 40px auto;
        }

        .welcome-card {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }

        .stat-number {
            font-size: 30px;
            font-weight: bold;
            color: #2563eb;
        }

        .event-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
            height: 100%;
        }

        .event-poster {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }

        .event-content {
            padding: 20px;
        }

        .event-title {
            font-weight: bold;
            font-size: 20px;
        }

        .badge-paid {
            background: #dcfce7;
            color: #166534;
            padding: 7px 12px;
            border-radius: 20px;
        }

        .badge-pending {
            background: #fef3c7;
            color: #92400e;
            padding: 7px 12px;
            border-radius: 20px;
        }

        .empty-state {
            background: white;
            padding: 50px 20px;
            text-align: center;
            border-radius: 12px;
        }

        footer {
            background: #111827;
            color: white;
            text-align: center;
            padding: 20px;
            margin-top: 50px;
        }

    </style>

</head>

<body>

<!-- Navbar -->

<nav class="navbar navbar-expand-lg">

    <div class="container">

        <a class="navbar-brand" href="../events.php">
            NIET Events
        </a>

        <div class="ms-auto d-flex align-items-center gap-3">

            <span class="text-white">
                <?= escape($employeeName) ?>
            </span>

            <a href="logout.php" class="btn btn-outline-light">
                Logout
            </a>

        </div>

    </div>

</nav>


<div class="container dashboard-container">

    <!-- Welcome -->

    <div class="welcome-card">

        <h2>
            Welcome, <?= escape($employee['name']) ?>!
        </h2>

        <p class="mb-0">
            Manage your event registrations and payments here.
        </p>

    </div>


    <!-- Employee Information -->

    <div class="stat-card mb-4">

        <h5>Employee Information</h5>

        <p class="mb-1">
            <strong>Email:</strong>
            <?= escape($employee['email']) ?>
        </p>

        <p class="mb-0">
            <strong>Department:</strong>
            <?= escape($employee['department'] ?: 'Not specified') ?>
        </p>

    </div>


    <!-- Statistics -->

    <div class="row">

        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-1">
                    Total Registrations
                </p>

                <div class="stat-number">
                    <?= $totalRegistrations ?>
                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-1">
                    Paid Registrations
                </p>

                <div class="stat-number">
                    <?= $confirmedRegistrations ?>
                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-1">
                    Pending Payments
                </p>

                <div class="stat-number">
                    <?= $pendingPayments ?>
                </div>

            </div>

        </div>

    </div>


    <!-- My Registrations -->

    <div class="d-flex justify-content-between align-items-center mt-4 mb-3">

        <h3>My Event Registrations</h3>

        <a href="../events.php" class="btn btn-primary">
            Browse Events
        </a>

    </div>


    <?php if (count($registrations) > 0): ?>

        <div class="row">

            <?php foreach ($registrations as $registration): ?>

                <div class="col-md-6 col-lg-4 mb-4">

                    <div class="event-card">

                        <?php if (!empty($registration['poster'])): ?>

                            <img
                                src="../<?= escape($registration['poster']) ?>"
                                class="event-poster"
                                alt="Event Poster"
                            >

                        <?php endif; ?>


                        <div class="event-content">

                            <h5 class="event-title">
                                <?= escape($registration['title']) ?>
                            </h5>

                            <p class="text-muted mb-2">
                                <?= date(
                                    'd M Y, h:i A',
                                    strtotime($registration['event_date'])
                                ) ?>
                            </p>

                            <p class="mb-2">
                                <strong>Venue:</strong>
                                <?= escape($registration['venue']) ?>
                            </p>

                            <p class="mb-3">
                                <strong>Fee:</strong>
                                ₹<?= number_format(
                                    (float)$registration['registration_fee'],
                                    2
                                ) ?>
                            </p>


                            <?php if ($registration['payment_status'] === 'paid'): ?>

                                <span class="badge-paid">
                                    Payment Successful
                                </span>

                            <?php elseif ($registration['registration_status'] === 'cancelled'): ?>

                                <span class="badge bg-danger">
                                    Registration Cancelled
                                </span>

                            <?php else: ?>

                                <span class="badge-pending">
                                    Payment Pending
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <h4>No Registrations Yet</h4>

            <p class="text-muted">
                You haven't registered for any events.
            </p>

            <a href="../events.php" class="btn btn-primary">
                Explore Upcoming Events
            </a>

        </div>

    <?php endif; ?>

</div>


<footer>

    &copy; <?= date('Y') ?> NIET Events. All Rights Reserved.

</footer>

</body>

</html>