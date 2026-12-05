<?php
session_start();

require_once "../config/database.php";

date_default_timezone_set('Asia/Kolkata');

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Check employee login
if (!isset($_SESSION['employee_id'])) {
    header("Location: login.php");
    exit;
}

$employeeId = $_SESSION['employee_id'];

$eventToken = trim($_GET['event'] ?? $_POST['event'] ?? '');

if ($eventToken === '') {
    die("Invalid event registration link.");
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch event
$stmt = $pdo->prepare("
    SELECT *
    FROM events
    WHERE registration_link = ?
    LIMIT 1
");

$stmt->execute([$eventToken]);

$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    http_response_code(404);
    die("Event not found.");
}

$error = "";
$success = "";

// Check whether employee already registered
$stmt = $pdo->prepare("
    SELECT id, registration_status
    FROM registrations
    WHERE employee_id = ? AND event_id = ?
");

$stmt->execute([$employeeId, $event['id']]);

$existingRegistration = $stmt->fetch(PDO::FETCH_ASSOC);


// Handle registration submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    if ($existingRegistration) {

        $error = "You have already registered for this event.";

    } else {

        try {

            $pdo->beginTransaction();

            // Lock event row to prevent simultaneous capacity overbooking
            $stmt = $pdo->prepare("
                SELECT *
                FROM events
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$event['id']]);

            $currentEvent = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$currentEvent) {
                throw new Exception("Event not found.");
            }

            if ($currentEvent['status'] !== 'published') {
                throw new Exception("This event is not open for registration.");
            }

            if (strtotime($currentEvent['event_date']) <= time()) {
                throw new Exception("This event has already started or ended.");
            }

            if (
                !empty($currentEvent['registration_deadline']) &&
                strtotime($currentEvent['registration_deadline']) <= time()
            ) {
                throw new Exception("The registration deadline has passed.");
            }

            // Check event capacity
            if (!empty($currentEvent['capacity'])) {

                $countStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM registrations
                    WHERE event_id = ?
                    AND registration_status != 'cancelled'
                ");

                $countStmt->execute([$currentEvent['id']]);

                $totalRegistrations = (int)$countStmt->fetchColumn();

                if ($totalRegistrations >= (int)$currentEvent['capacity']) {
                    throw new Exception("Sorry! All seats are booked.");
                }
            }

            // Insert employee registration
            $insertStmt = $pdo->prepare("
                INSERT INTO registrations
                (
                    employee_id,
                    event_id,
                    registration_status
                )
                VALUES (?, ?, 'pending')
            ");

            $insertStmt->execute([
                $employeeId,
                $currentEvent['id']
            ]);

            $registrationId = $pdo->lastInsertId();

            $pdo->commit();

            // Save registration ID for next payment step
            $_SESSION['current_registration_id'] = $registrationId;

            header(
                "Location: event-register.php?event=" .
                urlencode($eventToken) .
                "&registered=1"
            );

            exit;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof PDOException && $e->getCode() === '23000') {
                $error = "You have already registered for this event.";
            } else {
                $error = $e->getMessage();
            }
        }
    }
}


// Check registration after submission
if (isset($_GET['registered']) && $_GET['registered'] === '1') {

    $success = "Your event registration has been recorded. Payment is still pending.";

    $stmt = $pdo->prepare("
        SELECT id, registration_status
        FROM registrations
        WHERE employee_id = ? AND event_id = ?
    ");

    $stmt->execute([$employeeId, $event['id']]);

    $existingRegistration = $stmt->fetch(PDO::FETCH_ASSOC);
}


// Get registration fee
$fee = (float)$event['registration_fee'];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Confirm Registration | NIET Events</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f3f5fa;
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

        .registration-card {
            max-width: 650px;
            margin: 60px auto;
            background: white;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .event-title {
            font-size: 28px;
            font-weight: bold;
            margin-bottom: 20px;
        }

        .event-info {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            margin: 25px 0;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .info-row:last-child {
            margin-bottom: 0;
        }

        .fee {
            color: #2563eb;
            font-size: 25px;
            font-weight: bold;
        }

        .btn-register {
            width: 100%;
            background: #2563eb;
            color: white;
            padding: 13px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .btn-register:hover {
            background: #1d4ed8;
            color: white;
        }

    </style>

</head>

<body>

<nav class="navbar">

    <div class="container">

        <a class="navbar-brand" href="dashboard.php">
            NIET Events
        </a>

        <a href="dashboard.php" class="btn btn-outline-light">
            Dashboard
        </a>

    </div>

</nav>


<div class="container">

    <div class="registration-card">

        <h2 class="event-title">
            Confirm Your Registration
        </h2>

        <p class="text-muted">
            Please review the event details before registering.
        </p>


        <?php if ($error): ?>

            <div class="alert alert-danger">
                <?= escape($error) ?>
            </div>

        <?php endif; ?>


        <?php if ($success): ?>

            <div class="alert alert-success">
                <?= escape($success) ?>
            </div>

        <?php endif; ?>


        <h4>
            <?= escape($event['title']) ?>
        </h4>


        <div class="event-info">

            <div class="info-row">

                <span>Event Date</span>

                <strong>
                    <?= date('d M Y, h:i A', strtotime($event['event_date'])) ?>
                </strong>

            </div>


            <div class="info-row">

                <span>Venue</span>

                <strong>
                    <?= escape($event['venue']) ?>
                </strong>

            </div>


            <div class="info-row">

                <span>Registration Fee</span>

                <span class="fee">
                    ₹<?= number_format($fee, 2) ?>
                </span>

            </div>

        </div>


        <?php if ($existingRegistration): ?>

            <div class="alert alert-info">

                <h5>Registration Recorded</h5>

                <p class="mb-0">
                    Your registration ID is
                    <strong>#<?= (int)$existingRegistration['id'] ?></strong>.
                </p>

                <p class="mb-0 mt-2">
                    Registration status:
                    <strong><?= escape($existingRegistration['registration_status']) ?></strong>
                </p>

                <hr>

                Payment integration will be added in the next step.
                Your seat is not confirmed until payment is successful.

            </div>


            <a href="dashboard.php" class="btn btn-primary w-100">
                Go to Dashboard
            </a>


        <?php else: ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escape($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="event"
                    value="<?= escape($eventToken) ?>"
                >

                <button
                    type="submit"
                    class="btn-register"
                    onclick="return confirm('Are you sure you want to register for this event?')"
                >
                    Confirm Registration
                </button>

            </form>

        <?php endif; ?>

    </div>

</div>

</body>

</html>