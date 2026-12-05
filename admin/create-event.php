<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Manager authentication
if (!isset($_SESSION['manager_id'])) {
    header("Location: login.php");
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $eventDate = $_POST['event_date'] ?? '';
        $venue = trim($_POST['venue'] ?? '');
        $registrationFee = $_POST['registration_fee'] ?? '';
        $deadline = $_POST['registration_deadline'] ?? '';
        $capacity = $_POST['capacity'] ?? '';
        $status = $_POST['status'] ?? 'draft';

        if (
            $title === '' ||
            $eventDate === '' ||
            $venue === '' ||
            $registrationFee === ''
        ) {
            $error = "Please fill all required fields.";

        } elseif (!is_numeric($registrationFee) || $registrationFee < 0) {
            $error = "Enter a valid registration fee.";

        } elseif (
            $capacity !== '' &&
            (!ctype_digit((string)$capacity) || (int)$capacity < 1)
        ) {
            $error = "Enter a valid event capacity.";

        } elseif (!in_array($status, ['draft', 'published'], true)) {
            $error = "Invalid event status.";

        } else {

            $capacity = ($capacity === '') ? null : (int)$capacity;
            $deadline = ($deadline === '') ? null : $deadline;

            $posterName = null;
            $destination = null;

            // Poster upload
            if (
                isset($_FILES['poster']) &&
                $_FILES['poster']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['poster']['error'] !== UPLOAD_ERR_OK) {
                    $error = "Poster upload failed. Please select the image again.";

                } elseif ($_FILES['poster']['size'] > 2 * 1024 * 1024) {
                    $error = "Poster must be smaller than 2 MB.";

                } else {

                    $allowedTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($_FILES['poster']['tmp_name']);

                    if (!isset($allowedTypes[$mime])) {
                        $error = "Only JPG, PNG and WEBP images are allowed.";

                    } else {

                        $uploadDir = dirname(__DIR__)
                            . DIRECTORY_SEPARATOR . 'assets'
                            . DIRECTORY_SEPARATOR . 'images'
                            . DIRECTORY_SEPARATOR . 'events'
                            . DIRECTORY_SEPARATOR;

                        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                            $error = "Events folder is missing or not writable.";

                        } else {

                            $posterName = bin2hex(random_bytes(16))
                                . "." . $allowedTypes[$mime];

                            $destination = $uploadDir . $posterName;

                            if (!move_uploaded_file(
                                $_FILES['poster']['tmp_name'],
                                $destination
                            )) {
                                $error = "Unable to save the poster.";
                                $posterName = null;
                                $destination = null;
                            }
                        }
                    }
                }
            }

            // Save event
            if ($error === "") {

                try {

                    $registrationLink = bin2hex(random_bytes(16));

                    $sql = "INSERT INTO events
                    (
                        title,
                        description,
                        poster,
                        event_date,
                        venue,
                        registration_fee,
                        registration_deadline,
                        capacity,
                        registration_link,
                        status
                    )
                    VALUES
                    (
                        :title,
                        :description,
                        :poster,
                        :event_date,
                        :venue,
                        :registration_fee,
                        :registration_deadline,
                        :capacity,
                        :registration_link,
                        :status
                    )";

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        ':title' => $title,
                        ':description' => $description,
                        ':poster' => $posterName,
                        ':event_date' => $eventDate,
                        ':venue' => $venue,
                        ':registration_fee' => $registrationFee,
                        ':registration_deadline' => $deadline,
                        ':capacity' => $capacity,
                        ':registration_link' => $registrationLink,
                        ':status' => $status
                    ]);

                    $success = "Event created successfully!";

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                } catch (PDOException $e) {

                    if ($destination !== null && file_exists($destination)) {
                        unlink($destination);
                    }

                    error_log($e->getMessage());
                    $error = "Unable to create event. Please try again.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Event | Manager Dashboard</title>

    <link rel="stylesheet" href="../assets/css/dashboard.css">

    <style>

        .form-container {
            max-width: 950px;
            margin: 30px auto;
            background: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
        }

        .form-container h2 {
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-sizing: border-box;
            font-size: 14px;
        }

        .form-group textarea {
            resize: vertical;
        }

        .form-group small {
            color: #777;
            display: block;
            margin-top: 6px;
        }

        .btn-create {
            background: #2563eb;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
        }

        .btn-create:hover {
            background: #1d4ed8;
        }

        .btn-cancel {
            display: inline-block;
            background: #64748b;
            color: white;
            padding: 12px 25px;
            border-radius: 6px;
            text-decoration: none;
            margin-left: 8px;
        }

        .poster-preview {
            max-width: 220px;
            display: none;
            margin-top: 12px;
            border-radius: 8px;
        }

        .alert {
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
        }

    </style>

</head>

<body>

<!-- Sidebar -->

<div class="sidebar">

    <h2>Event Manager</h2>

    <a href="dashboard.php">Dashboard</a>

    <a href="create-event.php" class="active">Create Event</a>

    <a href="events.php">Manage Events</a>

    <a href="registrations.php">Registrations</a>

    <a href="payments.php">Payments</a>

    <a href="reports.php">Reports</a>

    <a href="logout.php">Logout</a>

</div>


<!-- Main Content -->

<div class="main">

    <div class="topbar">

        <div>
            <h1>Create New Event</h1>

            <p>
                Welcome back,
                <?= htmlspecialchars($_SESSION['manager_name']) ?>
            </p>
        </div>

        <a href="logout.php">Logout</a>

    </div>


    <div class="form-container">

        <h2>Event Information</h2>

        <?php if ($error !== ""): ?>

            <div class="alert alert-danger">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <?php if ($success !== ""): ?>

            <div class="alert alert-success">

                <?= htmlspecialchars($success) ?>

                <br><br>

                <a href="events.php">View All Events</a>

            </div>

        <?php endif; ?>


        <form method="POST"
              enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">


            <div class="form-group">

                <label>Event Title *</label>

                <input type="text"
                       name="title"
                       maxlength="200"
                       placeholder="Enter event title"
                       value="<?= htmlspecialchars($_POST['title'] ?? '') ?>"
                       required>

            </div>


            <div class="form-group">

                <label>Event Description</label>

                <textarea name="description"
                          rows="4"
                          placeholder="Describe your event"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>

            </div>


            <div class="form-group">

                <label>Event Poster</label>

                <input type="file"
                       name="poster"
                       accept=".jpg,.jpeg,.png,.webp">

                <small>JPG, PNG or WEBP. Maximum size: 2 MB.</small>

                <img id="posterPreview"
                     class="poster-preview"
                     alt="Poster preview">

            </div>


            <div class="form-group">

                <label>Event Date & Time *</label>

                <input type="datetime-local"
                       name="event_date"
                       value="<?= htmlspecialchars($_POST['event_date'] ?? '') ?>"
                       required>

            </div>


            <div class="form-group">

                <label>Venue *</label>

                <input type="text"
                       name="venue"
                       maxlength="255"
                       placeholder="Enter event venue"
                       value="<?= htmlspecialchars($_POST['venue'] ?? '') ?>"
                       required>

            </div>


            <div class="form-group">

                <label>Registration Fee (₹) *</label>

                <input type="number"
                       name="registration_fee"
                       min="0"
                       step="0.01"
                       placeholder="Enter registration fee"
                       value="<?= htmlspecialchars($_POST['registration_fee'] ?? '') ?>"
                       required>

            </div>


            <div class="form-group">

                <label>Registration Deadline</label>

                <input type="datetime-local"
                       name="registration_deadline"
                       value="<?= htmlspecialchars($_POST['registration_deadline'] ?? '') ?>">

            </div>


            <div class="form-group">

                <label>Maximum Participants</label>

                <input type="number"
                       name="capacity"
                       min="1"
                       placeholder="Leave empty for unlimited participants"
                       value="<?= htmlspecialchars($_POST['capacity'] ?? '') ?>">

            </div>


            <div class="form-group">

                <label>Event Status</label>

                <select name="status">

                    <option value="draft"
                        <?= (($_POST['status'] ?? 'draft') === 'draft') ? 'selected' : '' ?>>
                        Draft
                    </option>

                    <option value="published"
                        <?= (($_POST['status'] ?? '') === 'published') ? 'selected' : '' ?>>
                        Published
                    </option>

                </select>

            </div>


            <button type="submit" class="btn-create">
                Create Event
            </button>

            <a href="dashboard.php" class="btn-cancel">
                Cancel
            </a>

        </form>

    </div>

</div>


<script>

const posterInput = document.querySelector('input[name="poster"]');
const posterPreview = document.getElementById('posterPreview');

posterInput.addEventListener('change', function () {

    const file = this.files[0];

    if (file) {

        posterPreview.src = URL.createObjectURL(file);
        posterPreview.style.display = 'block';

    } else {

        posterPreview.style.display = 'none';

    }

});

</script>

</body>
</html>
