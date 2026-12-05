<?php
session_start();

require_once "../config/database.php";

date_default_timezone_set('Asia/Kolkata');

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = "";
$success = "";

$eventToken = trim($_GET['event'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $eventToken = trim($_POST['event'] ?? '');

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !str_ends_with($email, '@niet.co.in')
    ) {
        $error = "Please use your official NIET email address.";
    } else {

        $stmt = $pdo->prepare("
            SELECT id, name, email, password, is_verified
            FROM employees
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);

        $employee = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employee || !password_verify($password, $employee['password'])) {

            $error = "Incorrect email or password.";

        } elseif (!$employee['is_verified']) {

            $error = "Please verify your email before logging in.";

        } else {

            session_regenerate_id(true);

            $_SESSION['employee_id'] = $employee['id'];
            $_SESSION['employee_name'] = $employee['name'];
            $_SESSION['employee_email'] = $employee['email'];

            if ($eventToken !== '') {

                $eventStmt = $pdo->prepare("
                    SELECT id
                    FROM events
                    WHERE registration_link = ?
                    AND status = 'published'
                    LIMIT 1
                ");

                $eventStmt->execute([$eventToken]);

                if ($eventStmt->fetch()) {
                    header("Location: event-register.php?event=" . urlencode($eventToken));
                    exit;
                }
            }

            header("Location: dashboard.php");
            exit;
        }
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $success = "Your account has been created successfully! Please login.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Login | NIET Events</title>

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

        .login-container {
            max-width: 450px;
            margin: 80px auto;
            background: white;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .login-title {
            text-align: center;
            font-size: 28px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .login-subtitle {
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
            border: none;
            background: #2563eb;
            border-radius: 8px;
            font-weight: bold;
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

    <div class="login-container">

        <h2 class="login-title">
            Employee Login
        </h2>

        <p class="login-subtitle">
            Login to your NIET Events account.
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

            <div class="mb-3">

                <label class="form-label">
                    NIET Email Address
                </label>

                <input
                    type="email"
                    name="email"
                    class="form-control"
                    placeholder="example@niet.co.in"
                    required
                >

            </div>


            <div class="mb-4">

                <label class="form-label">
                    Password
                </label>

                <input
                    type="password"
                    name="password"
                    class="form-control"
                    placeholder="Enter your password"
                    required
                >

            </div>


            <button type="submit" class="btn btn-primary">
                Login
            </button>

        </form>


        <p class="text-center mt-4 mb-0">

            Don't have an account?

            <a href="../events.php">
                Browse Events
            </a>

        </p>

    </div>

</div>

</body>
</html>