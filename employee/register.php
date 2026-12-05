<?php
session_start();

require_once "../config/database.php";
require_once "../config/mail.php";

date_default_timezone_set('Asia/Kolkata');

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";
$showOTPForm = false;

// Get event token
$eventToken = trim($_GET['event'] ?? $_POST['event'] ?? '');

if ($eventToken === '') {
    die("Invalid event registration link.");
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

// Check event registration availability
function checkEventAvailability($pdo, $event) {

    if ($event['status'] !== 'published') {
        return "Registration is not currently available.";
    }

    if (strtotime($event['event_date']) <= time()) {
        return "This event has already started or ended.";
    }

    if (
        !empty($event['registration_deadline']) &&
        strtotime($event['registration_deadline']) <= time()
    ) {
        return "The registration deadline has passed.";
    }

    if (!empty($event['capacity'])) {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM registrations
            WHERE event_id = ?
            AND registration_status != 'cancelled'
        ");

        $stmt->execute([$event['id']]);

        $count = (int)$stmt->fetchColumn();

        if ($count >= (int)$event['capacity']) {
            return "Sorry! All seats for this event are booked.";
        }
    }

    return true;
}

$availability = checkEventAvailability($pdo, $event);

if ($availability !== true) {
    die(escape($availability));
}


// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $action = $_POST['action'] ?? '';

    // =====================================
    // STEP 1: SEND OTP
    // =====================================

    if ($action === 'send_otp') {

        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $department = trim($_POST['department'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Validate name
        if ($name === '' || strlen($name) > 100) {
            $error = "Please enter a valid name.";
        }

        // Validate email
        elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !str_ends_with($email, '@niet.co.in')
        ) {
            $error = "Only official NIET email addresses ending with @niet.co.in are allowed.";
        }

        elseif (strlen($department) > 100) {
            $error = "Department name is too long.";
        }

        // Validate password
        elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        }

        elseif ($password !== $confirmPassword) {
            $error = "Passwords do not match.";
        }

        else {

            // Check whether employee already exists
            $stmt = $pdo->prepare("
                SELECT id
                FROM employees
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            if ($stmt->fetch()) {

                $error = "An account with this email already exists. Please login.";

            } else {

                // Check previous OTP request
                $stmt = $pdo->prepare("
                    SELECT created_at
                    FROM email_verifications
                    WHERE email = ?
                ");

                $stmt->execute([$email]);

                $previousVerification = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($previousVerification) {

                    $lastRequest = strtotime($previousVerification['created_at']);

                    if (time() - $lastRequest < 60) {
                        $error = "Please wait 60 seconds before requesting another OTP.";
                    }
                }

                if ($error === '') {

                    // Generate six-digit OTP
                    $otp = (string)random_int(100000, 999999);

                    // Hash password and OTP
                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $otpHash = password_hash(
                        $otp,
                        PASSWORD_DEFAULT
                    );

                    // OTP expires after 10 minutes
                    $expiry = date(
                        'Y-m-d H:i:s',
                        time() + 600
                    );

                    try {

                        // Save temporary verification details
                        $stmt = $pdo->prepare("
                            INSERT INTO email_verifications
                            (
                                email,
                                name,
                                department,
                                password_hash,
                                otp_hash,
                                expires_at,
                                attempts,
                                created_at
                            )
                            VALUES (?, ?, ?, ?, ?, ?, 0, NOW())

                            ON DUPLICATE KEY UPDATE
                                name = VALUES(name),
                                department = VALUES(department),
                                password_hash = VALUES(password_hash),
                                otp_hash = VALUES(otp_hash),
                                expires_at = VALUES(expires_at),
                                attempts = 0,
                                created_at = NOW()
                        ");

                        $stmt->execute([
                            $email,
                            $name,
                            $department,
                            $passwordHash,
                            $otpHash,
                            $expiry
                        ]);

                        // Send OTP email
                        if (sendOTPEmail($email, $name, $otp)) {

                            $_SESSION['verification_email'] = $email;
                            $_SESSION['verification_event'] = $eventToken;

                            $success = "OTP sent successfully to " . $email;

                            $showOTPForm = true;

                        } else {

                            $error = "Unable to send OTP. Please check your email configuration and try again.";

                            // Remove failed verification request
                            $stmt = $pdo->prepare("
                                DELETE FROM email_verifications
                                WHERE email = ?
                            ");

                            $stmt->execute([$email]);
                        }

                    } catch (PDOException $e) {

                        error_log($e->getMessage());

                        $error = "Something went wrong. Please try again.";
                    }
                }
            }
        }
    }


    // =====================================
    // STEP 2: VERIFY OTP
    // =====================================

    elseif ($action === 'verify_otp') {

        $otp = trim($_POST['otp'] ?? '');

        $email = $_SESSION['verification_email'] ?? '';

        $sessionEvent = $_SESSION['verification_event'] ?? '';

        if (
            $email === '' ||
            $sessionEvent !== $eventToken
        ) {

            $error = "Verification session expired. Please register again.";

        }

        elseif (!preg_match('/^[0-9]{6}$/', $otp)) {

            $error = "Please enter a valid six-digit OTP.";

            $showOTPForm = true;

        }

        else {

            $stmt = $pdo->prepare("
                SELECT *
                FROM email_verifications
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            $verification = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$verification) {

                $error = "OTP request not found. Please register again.";

            }

            elseif (strtotime($verification['expires_at']) < time()) {

                $error = "OTP has expired. Please request a new OTP.";

            }

            elseif ((int)$verification['attempts'] >= 5) {

                $error = "Maximum OTP attempts reached. Please request a new OTP.";

            }

            else {

                if (!password_verify($otp, $verification['otp_hash'])) {

                    $stmt = $pdo->prepare("
                        UPDATE email_verifications
                        SET attempts = attempts + 1
                        WHERE email = ?
                    ");

                    $stmt->execute([$email]);

                    $remaining = 4 - (int)$verification['attempts'];

                    $error = "Incorrect OTP. Remaining attempts: " . max(0, $remaining);

                    $showOTPForm = true;

                } else {

                    try {

                        $pdo->beginTransaction();

                        // Recheck event availability
                        $eventStmt = $pdo->prepare("
                            SELECT *
                            FROM events
                            WHERE registration_link = ?
                            FOR UPDATE
                        ");

                        $eventStmt->execute([$eventToken]);

                        $currentEvent = $eventStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$currentEvent) {
                            throw new Exception("Event not found.");
                        }

                        $availability = checkEventAvailability(
                            $pdo,
                            $currentEvent
                        );

                        if ($availability !== true) {
                            throw new Exception($availability);
                        }

                        // Check duplicate employee again
                        $stmt = $pdo->prepare("
                            SELECT id
                            FROM employees
                            WHERE email = ?
                            LIMIT 1
                        ");

                        $stmt->execute([$email]);

                        if ($stmt->fetch()) {

                            throw new Exception(
                                "An account with this email already exists."
                            );
                        }

                        // Create verified employee account
                        $stmt = $pdo->prepare("
                            INSERT INTO employees
                            (
                                name,
                                email,
                                department,
                                password,
                                is_verified
                            )
                            VALUES (?, ?, ?, ?, 1)
                        ");

                        $stmt->execute([
                            $verification['name'],
                            $verification['email'],
                            $verification['department'],
                            $verification['password_hash']
                        ]);

                        // Delete temporary OTP record
                        $stmt = $pdo->prepare("
                            DELETE FROM email_verifications
                            WHERE email = ?
                        ");

                        $stmt->execute([$email]);

                        $pdo->commit();

                        unset($_SESSION['verification_email']);
                        unset($_SESSION['verification_event']);

                        $_SESSION['registration_success'] = true;

                        header(
                            "Location: login.php?event=" .
                            urlencode($eventToken) .
                            "&registered=1"
                        );

                        exit;

                    } catch (Exception $e) {

                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        error_log($e->getMessage());

                        $error = $e->getMessage();
                        $showOTPForm = true;
                    }
                }
            }
        }
    }

    else {
        $error = "Invalid request.";
    }
}


// Show OTP form if an active verification exists
if (
    isset($_SESSION['verification_email']) &&
    $_SESSION['verification_event'] === $eventToken
) {
    $showOTPForm = true;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Registration | NIET Events</title>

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
            font-weight: bold;
            font-size: 22px;
        }

        .registration-container {
            max-width: 550px;
            margin: 55px auto;
            background: white;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .registration-title {
            font-size: 28px;
            font-weight: bold;
            text-align: center;
            margin-bottom: 10px;
        }

        .registration-subtitle {
            text-align: center;
            color: #6b7280;
            margin-bottom: 25px;
        }

        .form-control {
            padding: 12px;
            border-radius: 8px;
        }

        .btn-primary {
            width: 100%;
            padding: 12px;
            background: #2563eb;
            border: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .event-name {
            background: #eff6ff;
            padding: 12px;
            border-radius: 8px;
            color: #1d4ed8;
            text-align: center;
            margin-bottom: 25px;
            font-weight: bold;
        }

        .otp-input {
            text-align: center;
            font-size: 24px;
            letter-spacing: 10px;
            font-weight: bold;
        }

        footer {
            text-align: center;
            color: #777;
            padding: 20px;
        }

    </style>

</head>

<body>

<nav class="navbar">

    <div class="container">

        <a class="navbar-brand" href="../events.php">
            NIET Events
        </a>

        <a href="../events.php" class="btn btn-outline-light">
            All Events
        </a>

    </div>

</nav>


<div class="container">

    <div class="registration-container">

        <h2 class="registration-title">
            Employee Registration
        </h2>

        <p class="registration-subtitle">
            Create your account to register for NIET events.
        </p>

        <div class="event-name">
            Event: <?= escape($event['title']) ?>
        </div>


        <?php if ($error !== ''): ?>

            <div class="alert alert-danger">
                <?= escape($error) ?>
            </div>

        <?php endif; ?>


        <?php if ($success !== ''): ?>

            <div class="alert alert-success">
                <?= escape($success) ?>
            </div>

        <?php endif; ?>


        <?php if (!$showOTPForm): ?>

            <!-- EMPLOYEE REGISTRATION FORM -->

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

                <input
                    type="hidden"
                    name="action"
                    value="send_otp"
                >

                <div class="mb-3">

                    <label class="form-label">
                        Full Name
                    </label>

                    <input
                        type="text"
                        name="name"
                        class="form-control"
                        placeholder="Enter your full name"
                        maxlength="100"
                        required
                    >

                </div>


                <div class="mb-3">

                    <label class="form-label">
                        Official NIET Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        class="form-control"
                        placeholder="example@niet.co.in"
                        maxlength="150"
                        required
                    >

                    <small class="text-muted">
                        Only @niet.co.in email addresses are allowed.
                    </small>

                </div>


                <div class="mb-3">

                    <label class="form-label">
                        Department
                    </label>

                    <input
                        type="text"
                        name="department"
                        class="form-control"
                        placeholder="Enter your department"
                        maxlength="100"
                    >

                </div>


                <div class="mb-3">

                    <label class="form-label">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        class="form-control"
                        placeholder="Minimum 8 characters"
                        minlength="8"
                        required
                    >

                </div>


                <div class="mb-4">

                    <label class="form-label">
                        Confirm Password
                    </label>

                    <input
                        type="password"
                        name="confirm_password"
                        class="form-control"
                        placeholder="Re-enter your password"
                        minlength="8"
                        required
                    >

                </div>


                <button type="submit" class="btn btn-primary">
                    Send Verification OTP
                </button>

            </form>


            <p class="text-center mt-4 mb-0">

                Already have an account?

                <a href="login.php?event=<?= urlencode($eventToken) ?>">
                    Login here
                </a>

            </p>


        <?php else: ?>

            <!-- OTP VERIFICATION FORM -->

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

                <input
                    type="hidden"
                    name="action"
                    value="verify_otp"
                >

                <div class="mb-3">

                    <label class="form-label">
                        Enter Six-Digit OTP
                    </label>

                    <input
                        type="text"
                        name="otp"
                        class="form-control otp-input"
                        placeholder="000000"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        required
                    >

                </div>


                <button type="submit" class="btn btn-primary">
                    Verify OTP & Create Account
                </button>

            </form>


            <p class="text-center text-muted mt-3">
                OTP is valid for 10 minutes.
            </p>

        <?php endif; ?>

    </div>

</div>


<footer>

    &copy; <?= date('Y') ?> NIET Events. All Rights Reserved.

</footer>

</body>

</html>