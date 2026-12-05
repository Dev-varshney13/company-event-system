<?php

session_start();

require_once "../config/database.php";
require_once "../config/payment.php";

if (!isset($_SESSION['employee_id'])) {
    header("Location: login.php");
    exit;
}

$employeeId = $_SESSION['employee_id'];

if (!isset($_GET['registration_id']) || !ctype_digit($_GET['registration_id'])) {
    die("Invalid registration ID.");
}

$registrationId = (int) $_GET['registration_id'];

// Fetch registration and event details
$stmt = $pdo->prepare("
    SELECT
        r.id AS registration_id,
        r.employee_id,
        r.registration_status,
        e.title,
        e.registration_fee,
        e.event_date,
        e.status AS event_status
    FROM registrations r
    INNER JOIN events e ON r.event_id = e.id
    WHERE r.id = ? AND r.employee_id = ?
");

$stmt->execute([$registrationId, $employeeId]);

$registration = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$registration) {
    die("Registration not found.");
}

if ($registration['event_status'] === 'cancelled') {
    die("This event has been cancelled.");
}

if (strtotime($registration['event_date']) <= time()) {
    die("This event has already started or ended.");
}

// Check whether payment is already completed
$stmt = $pdo->prepare("
    SELECT *
    FROM payments
    WHERE registration_id = ?
    AND payment_status = 'paid'
    ORDER BY id DESC
    LIMIT 1
");

$stmt->execute([$registrationId]);

$paidPayment = $stmt->fetch(PDO::FETCH_ASSOC);

if ($paidPayment) {
    header("Location: dashboard.php?payment=already_paid");
    exit;
}

$amount = (float) $registration['registration_fee'];

if ($amount <= 0) {
    die("Invalid registration amount.");
}

// Reuse an existing unpaid Razorpay order if available
$stmt = $pdo->prepare("
    SELECT *
    FROM payments
    WHERE registration_id = ?
    AND payment_status = 'created'
    AND razorpay_order_id IS NOT NULL
    ORDER BY id DESC
    LIMIT 1
");

$stmt->execute([$registrationId]);

$payment = $stmt->fetch(PDO::FETCH_ASSOC);

try {

    if ($payment) {

        $orderId = $payment['razorpay_order_id'];

    } else {

        // Create Razorpay order
        $order = $api->order->create([
            'receipt' => 'reg_' . $registrationId . '_' . time(),
            'amount' => (int) round($amount * 100),
            'currency' => 'INR',
            'notes' => [
                'registration_id' => (string) $registrationId,
                'employee_id' => (string) $employeeId
            ]
        ]);

        $orderId = $order['id'];

        // Save payment order in database
        $stmt = $pdo->prepare("
            INSERT INTO payments
            (registration_id, razorpay_order_id, amount, payment_status)
            VALUES (?, ?, ?, 'created')
        ");

        $stmt->execute([
            $registrationId,
            $orderId,
            $amount
        ]);
    }

} catch (Exception $e) {

    error_log("Razorpay order error: " . $e->getMessage());

    die("Unable to initialize payment. Please try again later.");
}

// CSRF token
if (empty($_SESSION['payment_csrf'])) {
    $_SESSION['payment_csrf'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complete Payment</title>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .payment-card {
            max-width: 500px;
            margin: 100px auto;
            background: white;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
            text-align: center;
        }

        .amount {
            font-size: 32px;
            font-weight: bold;
            color: #198754;
            margin: 20px 0;
        }

        .pay-btn {
            width: 100%;
            padding: 13px;
            font-size: 17px;
            border-radius: 8px;
        }

    </style>

</head>

<body>

<div class="payment-card">

    <h3>Complete Your Registration</h3>

    <p class="text-muted mt-3">
        Event: <?= htmlspecialchars($registration['title']) ?>
    </p>

    <div class="amount">
        ₹<?= number_format($amount, 2) ?>
    </div>

    <p class="text-muted">
        Complete your payment securely using Razorpay.
    </p>

    <button
        id="payButton"
        class="btn btn-success pay-btn"
    >
        Pay Now
    </button>

    <a href="dashboard.php" class="btn btn-outline-secondary mt-3 w-100">
        Back to Dashboard
    </a>

</div>

<script>

const options = {

    key: <?= json_encode(RAZORPAY_KEY_ID) ?>,

    amount: <?= (int) round($amount * 100) ?>,

    currency: "INR",

    name: "Company Event Registration",

    description: <?= json_encode($registration['title']) ?>,

    order_id: <?= json_encode($orderId) ?>,

    handler: function (response) {

        const form = document.createElement("form");

        form.method = "POST";
        form.action = "verify-payment.php";

        const fields = {
            razorpay_payment_id: response.razorpay_payment_id,
            razorpay_order_id: response.razorpay_order_id,
            razorpay_signature: response.razorpay_signature,
            registration_id: <?= json_encode($registrationId) ?>,
            csrf_token: <?= json_encode($_SESSION['payment_csrf']) ?>
        };

        for (const key in fields) {

            const input = document.createElement("input");

            input.type = "hidden";
            input.name = key;
            input.value = fields[key];

            form.appendChild(input);
        }

        document.body.appendChild(form);

        form.submit();
    },

    theme: {
        color: "#198754"
    }

};

const razorpay = new Razorpay(options);

document.getElementById("payButton").addEventListener("click", function(e) {

    razorpay.open();

    e.preventDefault();

});

</script>

</body>
</html>