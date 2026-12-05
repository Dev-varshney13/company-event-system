<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION['manager_id'])) {
    header("Location: login.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle event status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $event_id = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
    $new_status = $_POST['status'] ?? '';

    $allowed_statuses = ['published', 'closed', 'cancelled'];

    if (!$event_id || !in_array($new_status, $allowed_statuses, true)) {
        die("Invalid event action.");
    }

    $stmt = $pdo->prepare(
        "UPDATE events SET status = ? WHERE id = ?"
    );

    $stmt->execute([$new_status, $event_id]);

    header("Location: events.php?updated=1");
    exit;
}

// Fetch events
$stmt = $pdo->query(
    "SELECT * FROM events ORDER BY created_at DESC"
);

$events = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Events</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">

    <style>
        .event-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .event-card img {
            width: 200px;
            max-height: 140px;
            object-fit: cover;
            border-radius: 8px;
        }

        .event-details {
            margin-top: 15px;
            line-height: 1.8;
        }

        .status {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .published { background: #dcfce7; color: #166534; }
        .draft { background: #fef3c7; color: #92400e; }
        .closed { background: #e5e7eb; color: #374151; }
        .cancelled { background: #fee2e2; color: #991b1b; }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .btn {
            border: none;
            padding: 9px 15px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 14px;
            display: inline-block;
        }

        .btn-edit { background: #2563eb; color: white; }
        .btn-publish { background: #16a34a; color: white; }
        .btn-close { background: #64748b; color: white; }
        .btn-cancel { background: #dc2626; color: white; }
        .btn-copy { background: #7c3aed; color: white; }

        .registration-link {
            word-break: break-all;
            color: #2563eb;
        }

        .success-message {
            background: #dcfce7;
            color: #166534;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

<div class="sidebar">
    <h2>Event Manager</h2>

    <a href="dashboard.php">Dashboard</a>
    <a href="create-event.php">Create Event</a>
    <a href="events.php" class="active">Manage Events</a>
    <a href="registrations.php">Registrations</a>
    <a href="payments.php">Payments</a>
    <a href="reports.php">Reports</a>
    <a href="logout.php">Logout</a>
</div>

<div class="main">

    <div class="topbar">
        <h1>Manage Events</h1>
        <a href="create-event.php">+ Create Event</a>
    </div>

    <?php if (isset($_GET['updated'])): ?>
        <div class="success-message">
            Event status updated successfully!
        </div>
    <?php endif; ?>

    <?php if (count($events) > 0): ?>

        <?php foreach ($events as $event): ?>

            <div class="event-card">

                <?php if (!empty($event['poster'])): ?>
                    <img
                        src="../assets/images/events/<?= htmlspecialchars($event['poster']) ?>"
                        alt="Event poster">
                <?php endif; ?>

                <h2><?= htmlspecialchars($event['title']) ?></h2>

                <div class="event-details">

                    <p>
                        <strong>Description:</strong>
                        <?= nl2br(htmlspecialchars($event['description'] ?? '')) ?>
                    </p>

                    <p>
                        <strong>Date:</strong>
                        <?= htmlspecialchars($event['event_date']) ?>
                    </p>

                    <p>
                        <strong>Venue:</strong>
                        <?= htmlspecialchars($event['venue'] ?? '') ?>
                    </p>

                    <p>
                        <strong>Registration Fee:</strong>
                        ₹<?= number_format((float)$event['registration_fee'], 2) ?>
                    </p>

                    <p>
                        <strong>Capacity:</strong>
                        <?= $event['capacity'] !== null ? (int)$event['capacity'] : 'Unlimited' ?>
                    </p>

                    <p>
                        <strong>Status:</strong>

                        <span class="status <?= htmlspecialchars($event['status']) ?>">
                            <?= htmlspecialchars($event['status']) ?>
                        </span>
                    </p>

                    <p>
                        <strong>Registration Link:</strong><br>

                        <span class="registration-link"
                              id="link-<?= (int)$event['id'] ?>">
                            <?= htmlspecialchars(
                                'http://' . $_SERVER['HTTP_HOST'] .
                                '/company-event-system/register.php?event=' .
                                $event['registration_link']
                            ) ?>
                        </span>
                    </p>

                </div>

                <div class="actions">

                    <a href="edit-event.php?id=<?= (int)$event['id'] ?>"
                       class="btn btn-edit">
                        Edit Event
                    </a>

                    <button
                        type="button"
                        class="btn btn-copy"
                        onclick="copyLink(<?= (int)$event['id'] ?>)">
                        Copy Registration Link
                    </button>

                    <?php if ($event['status'] === 'draft'): ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="event_id"
                                   value="<?= (int)$event['id'] ?>">
                            <input type="hidden" name="status" value="published">

                            <button class="btn btn-publish">
                                Publish Event
                            </button>
                        </form>

                    <?php elseif ($event['status'] === 'published'): ?>

                        <form method="POST"
                              onsubmit="return confirm('Close registrations for this event?')">

                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="event_id"
                                   value="<?= (int)$event['id'] ?>">
                            <input type="hidden" name="status" value="closed">

                            <button class="btn btn-close">
                                Close Registrations
                            </button>
                        </form>

                        <form method="POST"
                              onsubmit="return confirm('Are you sure you want to cancel this event?')">

                            <input type="hidden" name="csrf_token"
                                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="event_id"
                                   value="<?= (int)$event['id'] ?>">
                            <input type="hidden" name="status" value="cancelled">

                            <button class="btn btn-cancel">
                                Cancel Event
                            </button>
                        </form>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="event-card">
            <h3>No events created yet.</h3>
            <p>Click Create Event to add your first event.</p>
        </div>

    <?php endif; ?>
</div>
<script>
function copyLink(eventId) {
    const link = document.getElementById('link-' + eventId).innerText;

    navigator.clipboard.writeText(link)
        .then(() => alert('Registration link copied!'))
        .catch(() => alert('Unable to copy link. Please copy it manually.'));
</script>
</body>
</html>