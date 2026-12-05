<?php
session_start();
require_once "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $stmt = $pdo->prepare(
        "SELECT * FROM managers WHERE email = :email"
    );

    $stmt->execute([':email' => $email]);
    $manager = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($manager && password_verify($password, $manager['password'])) {

        session_regenerate_id(true);

        $_SESSION['manager_id'] = $manager['id'];
        $_SESSION['manager_name'] = $manager['name'];

        header("Location: dashboard.php");
        exit;

    } else {
        $error = "Invalid email or password!";
    }
}
?>

<!DOCTYPE html>

<html>
<head>
    <title>Manager Login</title>
</head>
<body>

<h2>Manager Login</h2>

<?php if ($error): ?>

<p style="color:red;">
    <?= htmlspecialchars($error) ?>
</p>

<?php endif; ?>

<form method="POST">
    <input type="email" name="email"
           placeholder="Manager Email" required>

<br><br>

<input type="password" name="password"
       placeholder="Password" required>

<br><br>

<button type="submit">Login</button>

</form>

</body>
</html>