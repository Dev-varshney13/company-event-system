<?php

session_start();

require_once "../config/database.php";
require_once "../config/payment.php";

if (!isset($_SESSION['employee_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request.");
}

$employeeId = $_SESSION['employee_id'];

$registrationId = $_POST['registration_id'] ?? '';
$paymentId = $_POST['razorpay_payment_id'] ?? '';
$orderId = $_POST['razorpay_order_id'] ?? '';
$signature = $_POST['razorpay_signature'] ?? '';
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !ctype_digit((string)$registrationId) ||
    empty($paymentId) ||
    empty($orderId) ||
    empty($signature) ||
    empty($csrfToken)
) {
    die("Invalid payment details.");
}

if (
    !isset($_SESSION['payment_csrf']) ||
    !hash_equals($_SESSION['payment_csrf'], $csrfToken)
) {
    die("Security validation failed.");
}

try {

    // Verify registration belongs to logged-in employee
    $stmt = $pdo->prepare("
        SELECT id
        FROM registrations
        WHERE id = ? AND employee_id = ?
    ");

    $stmt->execute([
        $registrationId,
        $employeeId
    ]);

    $registration = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$registration) {
        die("Registration not found.");
    }

    // Find matching payment order
    $stmt = $pdo->prepare("
        SELECT *
        FROM payments
        WHERE registration_id = ?
        AND razorpay_order_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $registrationId,
        $orderId
    ]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        die("Payment record not found.");
    }

    if ($payment['payment_status'] === 'paid') {
        header("Location: dashboard.php?payment=already_paid");
        exit;
    }

    if ($payment['payment_status'] !== 'created') {
        die("This payment cannot be processed.");
    }

    // Verify Razorpay signature
    $api->utility->verifyPaymentSignature([
        'razorpay_order_id' => $orderId,
        'razorpay_payment_id' => $paymentId,
        'razorpay_signature' => $signature
    ]);

    // Update database only after signature verification
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT *
        FROM payments
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$payment['id']]);

    $lockedPayment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$lockedPayment || $lockedPayment['payment_status'] !== 'created') {
        throw new Exception("Payment has already been processed.");
    }

    $stmt = $pdo->prepare("
        UPDATE payments
        SET
            razorpay_payment_id = ?,
            payment_status = 'paid',
            paid_at = NOW()
        WHERE id = ?
    ");

    $stmt->execute([
        $paymentId,
        $payment['id']
    ]);

    $stmt = $pdo->prepare("
        UPDATE registrations
        SET registration_status = 'confirmed'
        WHERE id = ?
    ");

    $stmt->execute([$registrationId]);

    $pdo->commit();

    unset($_SESSION['payment_csrf']);

    header("Location: dashboard.php?payment=success");
    exit;

} catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Razorpay signature verification failed: " . $e->getMessage());

    die("Payment verification failed. Please contact the administrator.");

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Payment verification error: " . $e->getMessage());

    die("Unable to verify payment. Please contact the administrator.");
}
?>