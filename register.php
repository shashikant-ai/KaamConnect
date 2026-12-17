
<?php
require_once "db.php";

$message = "";
$success = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"]);
    $phone = trim($_POST["phone"]);
    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    if ($full_name === "" || $phone === "" || $email === "" || $password === "") {
        $message = "Please fill in all fields.";
    } elseif (strlen($password) < 8) {
        $message = "Password must contain at least 8 characters.";
    } else {

        $check = $conn->prepare(
            "SELECT customer_id FROM customers WHERE email = ?"
        );
        $check->bind_param("s", $email);
        $check->execute();

        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $message = "This email is already registered.";
        } else {

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare(
                "INSERT INTO customers (full_name, phone, email, password)
                 VALUES (?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "ssss",
                $full_name,
                $phone,
                $email,
                $hashed_password
            );

            if ($stmt->execute()) {
                $message = "Account created successfully! You can now log in.";
                $success = true;
            } else {
                $message = "Registration failed. Please try again.";
            }

            $stmt->close();
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | KaamConnect</title>
    <link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="auth-page">
    <div class="auth-container">

        <div class="auth-logo">Kaam<span>Connect</span></div>

        <h1>Create Account</h1>
        <p class="auth-subtitle">Find trusted professionals for your needs.</p>

        <?php if ($message !== ""): ?>
            <div class="auth-message">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form class="auth-form" method="POST">

            <label>Full Name</label>
            <input type="text" name="full_name"
                   placeholder="Enter your full name"
                   value="<?php echo htmlspecialchars($_POST["full_name"] ?? ""); ?>"
                   required>

            <label>Phone Number</label>
            <input type="tel" name="phone"
                   placeholder="Enter your phone number"
                   value="<?php echo htmlspecialchars($_POST["phone"] ?? ""); ?>"
                   required>

            <label>Email Address</label>
            <input type="email" name="email"
                   placeholder="Enter your email"
                   value="<?php echo htmlspecialchars($_POST["email"] ?? ""); ?>"
                   required>

            <label>Password</label>
            <input type="password" name="password"
                   placeholder="Create a password (minimum 8 characters)"
                   minlength="8" required>

            <button class="auth-button" type="submit">
                Create Account
            </button>

        </form>

        <div class="auth-footer">
            Already have an account?
            <a href="login.php">Login</a>
        </div>

        <div class="auth-footer">
            <a href="index.php">← Back to Home</a>
        </div>

    </div>
</div>

</body>
</html>
