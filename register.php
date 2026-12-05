<?php
session_start();

require_once "config/database.php";

// Check whether event token exists
if (!isset($_GET['event']) || empty($_GET['event'])) {
    http_response_code(404);
    die("Invalid event registration link.");
}

$eventToken = trim($_GET['event']);

// Fetch event using unique registration token
$stmt = $pdo->prepare("
    SELECT *
    FROM events
    WHERE registration_link = ?
    LIMIT 1
");

$stmt->execute([$eventToken]);

$event = $stmt->fetch(PDO::FETCH_ASSOC);

// Check whether event exists
if (!$event) {
    http_response_code(404);
    die("Event not found. Please check your registration link.");
}

// Count existing registrations
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM registrations
    WHERE event_id = ?
    AND registration_status != 'cancelled'
");

$countStmt->execute([$event['id']]);

$totalRegistrations = (int) $countStmt->fetchColumn();

// Registration availability
$isOpen = true;
$closedReason = "";

// Check event status
if ($event['status'] !== 'published') {
    $isOpen = false;
    $closedReason = "This event is currently not available for registration.";
}

// Check event date
elseif (strtotime($event['event_date']) <= time()) {
    $isOpen = false;
    $closedReason = "This event has already started or ended.";
}

// Check registration deadline
elseif (
    !empty($event['registration_deadline']) &&
    strtotime($event['registration_deadline']) <= time()
) {
    $isOpen = false;
    $closedReason = "The registration deadline has passed.";
}

// Check event capacity
elseif (
    !empty($event['capacity']) &&
    $totalRegistrations >= $event['capacity']
) {
    $isOpen = false;
    $closedReason = "Sorry! All seats for this event are booked.";
}

// Format event details
$eventDate = date("d M Y", strtotime($event['event_date']));
$eventTime = date("h:i A", strtotime($event['event_date']));

$deadline = !empty($event['registration_deadline'])
    ? date("d M Y, h:i A", strtotime($event['registration_deadline']))
    : "No deadline specified";

$poster = !empty($event['poster'])
    ? $event['poster']
    : "assets/images/default-event.jpg";

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= escape($event['title']) ?> | Event Registration
    </title>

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
            font-weight: bold;
            font-size: 23px;
        }

        .event-container {
            max-width: 1000px;
            margin: 60px auto;
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .event-poster {
            width: 100%;
            height: 400px;
            object-fit: cover;
        }

        .event-content {
            padding: 35px;
        }

        .event-title {
            font-size: 32px;
            font-weight: bold;
            color: #111827;
        }

        .event-description {
            color: #6b7280;
            line-height: 1.7;
            margin-top: 15px;
        }

        .event-info {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
            margin-top: 25px;
        }

        .info-item {
            margin-bottom: 15px;
        }

        .info-item:last-child {
            margin-bottom: 0;
        }

        .info-label {
            color: #6b7280;
            font-size: 14px;
        }

        .info-value {
            font-weight: bold;
            color: #111827;
        }

        .register-btn {
            background: #2563eb;
            color: white;
            padding: 13px 30px;
            border-radius: 8px;
            font-weight: bold;
            border: none;
            text-decoration: none;
            display: inline-block;
        }

        .register-btn:hover {
            background: #1d4ed8;
            color: white;
        }

        .closed-box {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px;
            border-radius: 8px;
            margin-top: 25px;
        }

        footer {
            background: #111827;
            color: white;
            text-align: center;
            padding: 20px;
            margin-top: 60px;
        }

        @media(max-width: 768px) {

            .event-poster {
                height: 250px;
            }

            .event-content {
                padding: 22px;
            }

            .event-title {
                font-size: 25px;
            }

        }

    </style>

</head>

<body>

<!-- Navbar -->

<nav class="navbar navbar-expand-lg">

    <div class="container">

        <a class="navbar-brand" href="events.php">
            NIET Events
        </a>

        <a href="events.php" class="btn btn-outline-light">
            All Events
        </a>

    </div>

</nav>


<!-- Event Details -->

<div class="container">

    <div class="event-container">

        <!-- Event Poster -->

        <?php if (!empty($event['poster'])): ?>

            <img
                src="<?= escape($poster) ?>"
                class="event-poster"
                alt="Event Poster"
            >

        <?php endif; ?>


        <div class="event-content">

            <h1 class="event-title">
                <?= escape($event['title']) ?>
            </h1>


            <p class="event-description">
                <?= nl2br(escape($event['description'])) ?>
            </p>


            <!-- Event Information -->

            <div class="event-info">

                <div class="row">

                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Event Date
                        </div>

                        <div class="info-value">
                            <?= escape($eventDate) ?>
                        </div>

                    </div>


                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Event Time
                        </div>

                        <div class="info-value">
                            <?= escape($eventTime) ?>
                        </div>

                    </div>


                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Venue
                        </div>

                        <div class="info-value">
                            <?= escape($event['venue']) ?>
                        </div>

                    </div>


                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Registration Fee
                        </div>

                        <div class="info-value">
                            ₹<?= number_format((float)$event['registration_fee'], 2) ?>
                        </div>

                    </div>


                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Registration Deadline
                        </div>

                        <div class="info-value">
                            <?= escape($deadline) ?>
                        </div>

                    </div>


                    <div class="col-md-6 info-item">

                        <div class="info-label">
                            Available Seats
                        </div>

                        <div class="info-value">

                            <?php if (!empty($event['capacity'])): ?>

                                <?= max(0, (int)$event['capacity'] - $totalRegistrations) ?>

                            <?php else: ?>

                                Unlimited

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>


            <!-- Registration Button -->

            <?php if ($isOpen): ?>

                <div class="mt-4">

                    <a
                        href="employee/register.php?event=<?= urlencode($eventToken) ?>"
                        class="register-btn"
                    >
                        Register for This Event
                    </a>

                </div>

            <?php else: ?>

                <div class="closed-box">

                    <strong>Registration Unavailable</strong>

                    <p class="mb-0 mt-2">
                        <?= escape($closedReason) ?>
                    </p>

                </div>

            <?php endif; ?>


        </div>

    </div>

</div>


<!-- Footer -->

<footer>

    <p class="mb-0">
        &copy; <?= date('Y') ?> NIET Events. All Rights Reserved.
    </p>

</footer>


</body>
</html>