<?php
session_start();
require_once "db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conn->prepare("SELECT worker_id, full_name, password FROM workers WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 1) {
        $worker = $res->fetch_assoc();
        if (password_verify($password, $worker["password"])) {
            session_regenerate_id(true);
            $_SESSION["worker_id"] = $worker["worker_id"];
            $_SESSION["worker_name"] = $worker["full_name"];
            header("Location: worker_dashboard.php");
            exit();
        }
    }
    $message = "Incorrect partner email or password.";
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partner Login | KaamConnect</title>
    <link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-container">
        <div class="auth-logo">Kaam<span>Connect</span> Partner</div>
        <h1>Partner Login</h1>
        <p class="auth-subtitle">Go online, accept bookings, and manage your earnings.</p>

        <?php if ($message !== ""): ?>
            <div class="auth-message" style="background:#fee2e2;color:#b91c1c;">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form class="auth-form" method="POST">
            <label>Partner Email</label>
            <input type="email" name="email" placeholder="e.g. ramesh@kaamconnect.in" required>

            <label>Password</label>
            <input type="password" name="password" placeholder="Enter your password" required>

            <button type="submit" class="auth-button">Login to Partner Dashboard</button>
        </form>

        <div class="auth-footer">
            New worker? <a href="worker_register.php">Register Here</a> •
            <a href="login.php">Customer Login</a>
        </div>
        <div class="auth-footer">
            <a href="index.php">← Back to Home</a>
        </div>
    </div>
</div>
</body>
</html>