<?php
require_once "db.php";

$message = "";
$isError = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $phone     = trim($_POST["phone"] ?? "");
    $email     = trim($_POST["email"] ?? "");
    $category  = trim($_POST["category"] ?? "");
    $city      = trim($_POST["city"] ?? "");
    $rate      = (int) ($_POST["rate"] ?? 0);
    $rate_unit = trim($_POST["rate_unit"] ?? "day");
    $exp       = max(0, (int) ($_POST["experience_years"] ?? 1));
    $password  = $_POST["password"] ?? "";

    if ($full_name === "" || $phone === "" || $email === "" || $category === "" || $city === "" || $rate <= 0 || $password === "") {
        $message = "Please fill in all fields properly.";
        $isError = true;
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
        $isError = true;
    } else {
        $check = $conn->prepare("SELECT worker_id FROM workers WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $message = "This email is already registered as a partner.";
            $isError = true;
        } else {
            $uploadDir = __DIR__ . "/uploads/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $photoPath = null;
            $kycPath = null;
            $allowedExt = ["jpg", "jpeg", "png", "webp"];

            if (!empty($_FILES["profile_photo"]["name"])) {
                $ext = strtolower(pathinfo($_FILES["profile_photo"]["name"], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExt, true)) {
                    $fileName = "photo_" . time() . "_" . random_int(100, 999) . "." . $ext;
                    if (move_uploaded_file($_FILES["profile_photo"]["tmp_name"], $uploadDir . $fileName)) {
                        $photoPath = "uploads/" . $fileName;
                    }
                }
            }

            if (!empty($_FILES["kyc_doc"]["name"])) {
                $ext = strtolower(pathinfo($_FILES["kyc_doc"]["name"], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExt, true)) {
                    $fileName = "kyc_" . time() . "_" . random_int(100, 999) . "." . $ext;
                    if (move_uploaded_file($_FILES["kyc_doc"]["tmp_name"], $uploadDir . $fileName)) {
                        $kycPath = "uploads/" . $fileName;
                    }
                }
            }

            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "INSERT INTO workers (full_name, phone, email, password, category, city, rate, rate_unit, experience_years, is_online, profile_photo, kyc_doc, kyc_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 'Pending')"
            );
            $stmt->bind_param("ssssssisis s", $full_name, $phone, $email, $hashed, $category, $city, $rate, $rate_unit, $exp, $photoPath, $kycPath);

            if ($stmt->execute()) {
                $message = "Partner application submitted! Once Admin verifies your KYC ID, you will appear live in search.";
            } else {
                $message = "Registration failed. Please try again.";
                $isError = true;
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
    <title>Become a Worker Partner | KaamConnect</title>
    <link rel="stylesheet" href="auth.css">
    <style>
        .auth-container { max-width: 540px; }
        .auth-form select, .auth-form input[type="file"] {
            width: 100%; padding: 11px 12px; border: 1px solid #dce5de;
            border-radius: 9px; font-size: 14px; background: #ffffff; outline: none;
        }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media (max-width: 500px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="auth-page">
    <div class="auth-container">
        <div class="auth-logo">Kaam<span>Connect</span> Partner</div>
        <h1>Join & Verify Your KYC</h1>
        <p class="auth-subtitle">Upload your photo and Government ID to earn the Verified Partner badge.</p>

        <?php if ($message !== ""): ?>
            <div class="auth-message" style="<?php echo $isError ? 'background:#fee2e2;color:#b91c1c;' : ''; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form class="auth-form" method="POST" enctype="multipart/form-data">
            <label>Full Name (As per ID)</label>
            <input type="text" name="full_name" placeholder="Enter your full name" required>

            <div class="grid-2">
                <div>
                    <label>Mobile Number</label>
                    <input type="tel" name="phone" pattern="[0-9]{10}" maxlength="10" placeholder="10-digit mobile" required>
                </div>
                <div>
                    <label>City</label>
                    <select name="city" required>
                        <option value="Indore">Indore</option>
                        <option value="Bhopal">Bhopal</option>
                        <option value="Ujjain">Ujjain</option>
                        <option value="Dewas">Dewas</option>
                    </select>
                </div>
            </div>

            <div class="grid-2">
                <div>
                    <label>Work Category</label>
                    <select name="category" required>
                        <option value="Labour Workers">Labour Workers</option>
                        <option value="Chef & Cook">Chef & Cook</option>
                        <option value="Waiters">Waiters</option>
                        <option value="Housekeeping">Housekeeping</option>
                        <option value="Electricians">Electricians</option>
                        <option value="Plumbers">Plumbers</option>
                        <option value="Painters">Painters</option>
                        <option value="Contractors">Contractors</option>
                    </select>
                </div>
                <div>
                    <label>Experience (Years)</label>
                    <input type="number" name="experience_years" min="0" max="40" value="2" required>
                </div>
            </div>

            <div class="grid-2">
                <div>
                    <label>Your Rate (₹)</label>
                    <input type="number" name="rate" min="100" placeholder="e.g. 600" required>
                </div>
                <div>
                    <label>Rate Basis</label>
                    <select name="rate_unit" required>
                        <option value="day">Per Day</option>
                        <option value="hour">Per Hour</option>
                        <option value="visit">Per Visit</option>
                    </select>
                </div>
            </div>

            <div class="grid-2">
                <div>
                    <label>Profile Photo (JPG/PNG)</label>
                    <input type="file" name="profile_photo" accept="image/*" required>
                </div>
                <div>
                    <label>Aadhaar / ID Proof (JPG/PNG)</label>
                    <input type="file" name="kyc_doc" accept="image/*" required>
                </div>
            </div>

            <label>Email Address</label>
            <input type="email" name="email" placeholder="Enter your email" required>

            <label>Create Password (min 8 chars)</label>
            <input type="password" name="password" minlength="8" placeholder="Create password" required>

            <button type="submit" class="auth-button">Submit KYC & Register</button>
        </form>

        <div class="auth-footer">
            Already registered? <a href="worker_login.php">Partner Login</a> •
            <a href="index.php">← Back to Home</a>
        </div>
    </div>
</div>
</body>
</html>