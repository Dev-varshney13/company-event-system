<?php

require_once "config/database.php";

// Fetch published upcoming events
$stmt = $pdo->prepare("
    SELECT *
    FROM events
    WHERE status = 'published'
    AND event_date >= NOW()
    ORDER BY event_date ASC
");

$stmt->execute();
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Company Events</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f4f6fb;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #172554;
        }

        .navbar-brand {
            color: white;
            font-weight: bold;
        }

        .hero {
            background: linear-gradient(135deg, #1e3a8a, #2563eb);
            color: white;
            padding: 65px 20px;
            text-align: center;
        }

        .event-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.07);
            height: 100%;
            transition: 0.3s;
        }

        .event-card:hover {
            transform: translateY(-5px);
        }

        .event-poster {
            width: 100%;
            height: 210px;
            object-fit: cover;
        }

        .no-poster {
            height: 210px;
            background: #dbeafe;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #1e40af;
            font-size: 20px;
            font-weight: bold;
        }

        .event-content {
            padding: 22px;
        }

        .event-fee {
            color: #2563eb;
            font-size: 22px;
            font-weight: bold;
        }

        .register-btn {
            background: #2563eb;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 7px;
            text-decoration: none;
            display: inline-block;
        }

        .register-btn:hover {
            background: #1d4ed8;
            color: white;
        }

        footer {
            background: #172554;
            color: white;
            padding: 20px;
            text-align: center;
            margin-top: 60px;
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand-lg">
    <div class="container">

        <a class="navbar-brand" href="events.php">
            Company Events
        </a>

        <div>
            <a href="employee/login.php" class="btn btn-outline-light">
                Employee Login
            </a>
        </div>

    </div>
</nav>

<section class="hero">
    <h1>Discover Company Events</h1>

    <p class="mt-3">
        Explore upcoming celebrations, parties and company events.
    </p>
</section>

<div class="container my-5">

    <div class="text-center mb-5">
        <h2>Upcoming Events</h2>

        <p class="text-muted">
            Find an event and reserve your place.
        </p>
    </div>

    <div class="row g-4">

        <?php if (count($events) > 0): ?>

            <?php foreach ($events as $event): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="event-card">

                        <?php if (!empty($event['poster'])): ?>

                            <img
                                src="assets/images/events/<?= htmlspecialchars($event['poster']) ?>"
                                class="event-poster"
                                alt="Event poster">

                        <?php else: ?>

                            <div class="no-poster">
                                Company Event
                            </div>

                        <?php endif; ?>

                        <div class="event-content">

                            <h4>
                                <?= htmlspecialchars($event['title']) ?>
                            </h4>

                            <p class="text-muted">
                                <?= htmlspecialchars(
                                    substr($event['description'] ?? '', 0, 120)
                                ) ?>
                            </p>

                            <p>
                                <strong>Date:</strong>
                                <?= date(
                                    'd M Y, h:i A',
                                    strtotime($event['event_date'])
                                ) ?>
                            </p>

                            <p>
                                <strong>Venue:</strong>
                                <?= htmlspecialchars(
                                    $event['venue'] ?? 'To be announced'
                                ) ?>
                            </p>

                            <p class="event-fee">
                                ₹<?= number_format(
                                    (float)$event['registration_fee'],
                                    2
                                ) ?>
                            </p>

                            <a
                                href="register.php?event=<?= urlencode($event['registration_link']) ?>"
                                class="register-btn">
                                Register Now
                            </a>

                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="col-12 text-center">

                <div class="alert alert-info">
                    <h4>No Upcoming Events</h4>

                    <p>
                        There are currently no published events.
                        Please check again later.
                    </p>
                </div>

            </div>

        <?php endif; ?>

    </div>
</div>

<footer>
    <p class="mb-0">
        Company Events Management System
    </p>
</footer>

</body>
</html>