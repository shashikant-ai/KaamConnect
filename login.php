<?php
session_start();
require_once "db.php";

$message = "";

if (isset($_GET["logged_out"])) {
    $message = "You have successfully logged out.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    $stmt = $conn->prepare("SELECT customer_id, full_name, password FROM customers WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $customer = $result->fetch_assoc();
        if (password_verify($password, $customer["password"])) {
            session_regenerate_id(true);
            $_SESSION["customer_id"] = $customer["customer_id"];
            $_SESSION["customer_name"] = $customer["full_name"];
            header("Location: customer_dashboard.php");
            exit();
        } else {
            $message = "Incorrect email or password.";
        }
    } else {
        $message = "Incorrect email or password.";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | KaamConnect</title>
    <link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-container">
        <div class="auth-logo">Kaam<span>Connect</span></div>
        <h1>Welcome Back!</h1>
        <p class="auth-subtitle">Login to find trusted professionals.</p>

        <?php if ($message !== ""): ?>
            <div class="auth-message"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <form class="auth-form" method="POST">
            <label>Email Address</label>
            <input type="email" name="email" placeholder="Enter your email" required>

            <label>Password</label>
            <input type="password" name="password" placeholder="Enter your password" required>

            <button type="submit" class="auth-button">Login to Account</button>
        </form>

        <div class="auth-footer">
            Don't have an account? <a href="register.php">Create Account</a>
        </div>
        <div class="auth-footer">
            Are you a worker? <a href="worker_login.php">Partner Login</a> •
            <a href="index.php">← Back to Home</a>
        </div>
    </div>
</div>
</body>
</html>