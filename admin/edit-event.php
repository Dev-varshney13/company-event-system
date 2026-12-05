<?php
session_start();

require_once "../config/database.php";

// Check manager login
if (!isset($_SESSION['manager_id'])) {
    header("Location: login.php");
    exit;
}

// Check event ID
$event_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$event_id) {
    die("Invalid event ID.");
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch existing event
$stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
$stmt->execute([$event_id]);

$event = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$event) {
    die("Event not found.");
}

$errors = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF verification
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $event_date = $_POST['event_date'] ?? '';
    $venue = trim($_POST['venue'] ?? '');
    $registration_fee = $_POST['registration_fee'] ?? '';
    $registration_deadline = $_POST['registration_deadline'] ?? '';
    $capacity = $_POST['capacity'] ?? '';
    $status = $_POST['status'] ?? '';

    $allowed_statuses = ['draft', 'published', 'closed', 'cancelled'];

    // Validation
    if ($title === '') {
        $errors[] = "Event title is required.";
    }

    if ($event_date === '') {
        $errors[] = "Event date is required.";
    } else {
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $event_date);

        if (!$date || $date->format('Y-m-d\TH:i') !== $event_date) {
            $errors[] = "Invalid event date.";
        }
    }

    if (!is_numeric($registration_fee) || (float)$registration_fee < 0) {
        $errors[] = "Enter a valid registration fee.";
    }

    if (
        $capacity !== '' &&
        (!ctype_digit($capacity) || (int)$capacity < 1)
    ) {
        $errors[] = "Capacity must be a positive whole number.";
    }

    if (!in_array($status, $allowed_statuses, true)) {
        $errors[] = "Invalid event status.";
    }

    if ($registration_deadline !== '') {
        $deadline = DateTime::createFromFormat(
            'Y-m-d\TH:i',
            $registration_deadline
        );

        if (
            !$deadline ||
            $deadline->format('Y-m-d\TH:i') !== $registration_deadline
        ) {
            $errors[] = "Invalid registration deadline.";
        }
    }

    // Keep existing poster unless a new one is uploaded
    $poster = $event['poster'];

    if (
        isset($_FILES['poster']) &&
        $_FILES['poster']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['poster']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Poster upload failed.";
        } elseif ($_FILES['poster']['size'] > 2 * 1024 * 1024) {
            $errors[] = "Poster size must be less than 2 MB.";
        } else {

            $allowed_types = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['poster']['tmp_name']);

            if (!isset($allowed_types[$mime])) {
                $errors[] = "Only JPG, PNG and WEBP images are allowed.";
            } else {

                $upload_dir = dirname(__DIR__) .
                    DIRECTORY_SEPARATOR . 'assets' .
                    DIRECTORY_SEPARATOR . 'images' .
                    DIRECTORY_SEPARATOR . 'events' .
                    DIRECTORY_SEPARATOR;

                if (!is_dir($upload_dir) || !is_writable($upload_dir)) {
                    $errors[] = "Poster upload folder is unavailable.";
                } else {

                    $new_filename = bin2hex(random_bytes(16)) .
                        '.' . $allowed_types[$mime];

                    if (
                        move_uploaded_file(
                            $_FILES['poster']['tmp_name'],
                            $upload_dir . $new_filename
                        )
                    ) {
                        $poster = $new_filename;
                    } else {
                        $errors[] = "Unable to save the new poster.";
                    }
                }
            }
        }
    }

    // Update event in database
    if (empty($errors)) {

        try {
            $pdo->beginTransaction();

            $update = $pdo->prepare("
                UPDATE events SET
                    title = ?,
                    description = ?,
                    poster = ?,
                    event_date = ?,
                    venue = ?,
                    registration_fee = ?,
                    registration_deadline = ?,
                    capacity = ?,
                    status = ?
                WHERE id = ?
            ");

            $update->execute([
                $title,
                $description,
                $poster,
                $event_date ? str_replace('T', ' ', $event_date) . ':00' : null,
                $venue,
                $registration_fee,
                $registration_deadline !== ''
                    ? str_replace('T', ' ', $registration_deadline) . ':00'
                    : null,
                $capacity !== '' ? (int)$capacity : null,
                $status,
                $event_id
            ]);

            $pdo->commit();

            // Remove old poster only after successful database update
            if (
                $poster !== $event['poster'] &&
                !empty($event['poster'])
            ) {
                $old_poster = dirname(__DIR__) .
                    DIRECTORY_SEPARATOR . 'assets' .
                    DIRECTORY_SEPARATOR . 'images' .
                    DIRECTORY_SEPARATOR . 'events' .
                    DIRECTORY_SEPARATOR . basename($event['poster']);

                if (is_file($old_poster)) {
                    unlink($old_poster);
                }
            }

            header("Location: events.php?updated=1");
            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $errors[] = "Unable to update event. Please try again.";
        }
    }

    // Preserve submitted values if validation fails
    $event['title'] = $title;
    $event['description'] = $description;
    $event['event_date'] = $event_date;
    $event['venue'] = $venue;
    $event['registration_fee'] = $registration_fee;
    $event['registration_deadline'] = $registration_deadline;
    $event['capacity'] = $capacity;
    $event['status'] = $status;
    $event['poster'] = $poster;
}

// Format dates for datetime-local inputs
function formatDateForInput($value) {
    if (empty($value)) {
        return '';
    }

    return date('Y-m-d\TH:i', strtotime($value));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Event</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">

    <style>
        .form-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            max-width: 850px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 11px;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .poster-preview {
            width: 200px;
            max-height: 150px;
            object-fit: cover;
            border-radius: 8px;
            display: block;
            margin-bottom: 12px;
        }

        .btn {
            padding: 11px 20px;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .btn-save {
            background: #2563eb;
            color: white;
        }

        .btn-back {
            background: #e5e7eb;
            color: #111827;
            margin-left: 8px;
        }

        .error-box {
            background: #fee2e2;
            color: #991b1b;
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
        <h1>Edit Event</h1>
    </div>

    <div class="form-card">

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <?php foreach ($errors as $error): ?>
                    <p><?= htmlspecialchars($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="form-group">
                <label>Event Title</label>
                <input type="text" name="title" required
                       value="<?= htmlspecialchars($event['title']) ?>">
            </div>

            <div class="form-group">
                <label>Description</label>
                <textarea name="description"><?= htmlspecialchars($event['description'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label>Current Poster</label>

                <?php if (!empty($event['poster'])): ?>
                    <img
                        src="../assets/images/events/<?= htmlspecialchars($event['poster']) ?>"
                        class="poster-preview"
                        alt="Current event poster">
                <?php else: ?>
                    <p>No poster uploaded.</p>
                <?php endif; ?>

                <label>Upload New Poster (Optional)</label>
                <input type="file" name="poster" accept=".jpg,.jpeg,.png,.webp">
                <small>Maximum size: 2 MB.</small>
            </div>

            <div class="form-group">
                <label>Event Date and Time</label>
                <input type="datetime-local" name="event_date" required
                       value="<?= htmlspecialchars(formatDateForInput($event['event_date'])) ?>">
            </div>

            <div class="form-group">
                <label>Venue</label>
                <input type="text" name="venue"
                       value="<?= htmlspecialchars($event['venue'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label>Registration Fee (₹)</label>
                <input type="number" name="registration_fee"
                       min="0" step="0.01" required
                       value="<?= htmlspecialchars((string)$event['registration_fee']) ?>">
            </div>

            <div class="form-group">
                <label>Registration Deadline</label>
                <input type="datetime-local" name="registration_deadline"
                       value="<?= htmlspecialchars(formatDateForInput($event['registration_deadline'])) ?>">
            </div>

            <div class="form-group">
                <label>Maximum Capacity</label>
                <input type="number" name="capacity" min="1"
                       value="<?= htmlspecialchars((string)($event['capacity'] ?? '')) ?>"
                       placeholder="Leave empty for unlimited">
            </div>

            <div class="form-group">
                <label>Event Status</label>

                <select name="status" required>
                    <option value="draft" <?= $event['status'] === 'draft' ? 'selected' : '' ?>>
                        Draft
                    </option>

                    <option value="published" <?= $event['status'] === 'published' ? 'selected' : '' ?>>
                        Published
                    </option>

                    <option value="closed" <?= $event['status'] === 'closed' ? 'selected' : '' ?>>
                        Closed
                    </option>

                    <option value="cancelled" <?= $event['status'] === 'cancelled' ? 'selected' : '' ?>>
                        Cancelled
                    </option>
                </select>
            </div>

            <button type="submit" class="btn btn-save">
                Save Changes
            </button>

            <a href="events.php" class="btn btn-back">
                Back
            </a>

        </form>

    </div>

</div>

</body>
</html>