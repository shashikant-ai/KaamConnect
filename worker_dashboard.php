<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["worker_id"])) {
    header("Location: worker_login.php");
    exit();
}

$workerId = (int) $_SESSION["worker_id"];
$toast = "";
$isError = false;

// 1. Toggle Online / Offline Duty Status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_duty"])) {
    $newStatus = (int) $_POST["new_status"];
    $tStmt = $conn->prepare("UPDATE workers SET is_online = ? WHERE worker_id = ?");
    $tStmt->bind_param("ii", $newStatus, $workerId);
    $tStmt->execute();
    $tStmt->close();
    $toast = $newStatus === 1 ? "You are now ONLINE and visible to customers!" : "You are now OFFLINE.";
}

// 2. Verify 4-Digit Start OTP to Begin Job (Rapido Style)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["verify_otp_booking_id"])) {
    $bId = (int) $_POST["verify_otp_booking_id"];
    $enteredOtp = trim($_POST["entered_otp"] ?? "");

    $checkStmt = $conn->prepare("SELECT start_otp FROM bookings WHERE booking_id = ? AND worker_id = ?");
    $checkStmt->bind_param("ii", $bId, $workerId);
    $checkStmt->execute();
    $row = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if ($row && $row["start_otp"] !== "" && $row["start_otp"] === $enteredOtp) {
        $uStmt = $conn->prepare("UPDATE bookings SET status = 'In Progress' WHERE booking_id = ? AND worker_id = ?");
        $uStmt->bind_param("ii", $bId, $workerId);
        $uStmt->execute();
        $uStmt->close();
        $toast = "OTP Verified! Job #KC-" . $bId . " is now IN PROGRESS.";
    } else {
        $toast = "Invalid 4-digit Start PIN. Ask the customer for their booking PIN.";
        $isError = true;
    }
}

// 3. Update Booking Status (Accept with OTP, On the Way, Completed, Cancelled)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["booking_id"], $_POST["action_status"])) {
    $bId = (int) $_POST["booking_id"];
    $newBookingStatus = $_POST["action_status"];
    $allowed = ["Accepted", "On the Way", "Completed", "Cancelled"];

    if (in_array($newBookingStatus, $allowed, true)) {
        if ($newBookingStatus === "Accepted") {
            $otp = (string) random_int(1000, 9999);
            $uStmt = $conn->prepare("UPDATE bookings SET status = 'Accepted', start_otp = ? WHERE booking_id = ? AND worker_id = ?");
            $uStmt->bind_param("sii", $otp, $bId, $workerId);
            $uStmt->execute();
            
            $uStmt->close();
            triggerBookingNotification($conn, $bId, "ACCEPTED");
            $toast = "Booking #KC-" . $bId . " Accepted! Ask customer for their 4-digit PIN when you arrive.";
        } else {
            $uStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE booking_id = ? AND worker_id = ?");
            $uStmt->bind_param("sii", $newBookingStatus, $bId, $workerId);
            $uStmt->execute();
            $uStmt->close();

            if ($newBookingStatus === "Completed") {
                $conn->query("UPDATE workers SET jobs_completed = jobs_completed + 1 WHERE worker_id = " . $workerId);
                triggerBookingNotification($conn, $bId, "COMPLETED");
            }
            $toast = "Booking #KC-" . $bId . " updated to " . $newBookingStatus . ".";
        }
    }
}

$wStmt = $conn->prepare("SELECT * FROM workers WHERE worker_id = ?");
$wStmt->bind_param("i", $workerId);
$wStmt->execute();
$worker = $wStmt->get_result()->fetch_assoc();
$wStmt->close();

$jobs = [];
$totalEarnings = 0;
$jStmt = $conn->prepare("SELECT * FROM bookings WHERE worker_id = ? ORDER BY created_at DESC");
$jStmt->bind_param("i", $workerId);
$jStmt->execute();
$jRes = $jStmt->get_result();
while ($row = $jRes->fetch_assoc()) {
    if ($row["status"] === "Completed") {
        $totalEarnings += (int) $row["total_amount"];
    }
    $jobs[] = $row;
}
$jStmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Partner Dashboard | KaamConnect</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f8f5; color: #1e2b23; }
        .wrap { max-width: 1120px; margin: 30px auto; padding: 0 20px; }
        .topbar {
            background: #ffffff; padding: 18px 24px; border-radius: 14px; border: 1px solid #e2ece5;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 24px;
        }
        .topbar h1 { color: #16834a; font-size: 24px; }
        .topbar span { color: #1e2b23; }
        .btn { padding: 10px 18px; border-radius: 8px; border: none; font-weight: 600; font-size: 14px; text-decoration: none; cursor: pointer; display: inline-block; }
        .btn-dark { background: #26332b; color: #fff; }
        .btn-light { background: #eaf4ec; color: #16834a; }

        .duty-banner {
            background: <?php echo $worker["is_online"] ? 'linear-gradient(125deg, #116b3c, #21965a)' : '#334155'; ?>;
            color: #ffffff; padding: 28px 32px; border-radius: 16px; display: flex; justify-content: space-between;
            align-items: center; flex-wrap: wrap; gap: 20px; margin-bottom: 24px;
        }
        .duty-banner h2 { font-size: 26px; margin-bottom: 6px; }
        .duty-toggle {
            background: #ffffff; color: <?php echo $worker["is_online"] ? '#b91c1c' : '#16834a'; ?>;
            padding: 13px 22px; border-radius: 10px; font-weight: 800; border: none; cursor: pointer; font-size: 15px;
        }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 28px; }
        .stat-box { background: #ffffff; padding: 20px; border-radius: 14px; border: 1px solid #e1ebe3; }
        .stat-box span { color: #6b7970; font-size: 13px; }
        .stat-box strong { display: block; font-size: 26px; margin-top: 4px; color: #18241d; }

        .toast { background: #dcfce7; color: #15803d; padding: 13px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }
        .toast.error { background: #fee2e2; color: #b91c1c; }

        .job-card { background: #ffffff; border: 1px solid #e1ebe3; border-radius: 14px; padding: 22px; margin-bottom: 16px; }
        .job-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
        .job-meta {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;
            font-size: 14px; padding: 12px 0; border-top: 1px solid #edf3ee; border-bottom: 1px solid #edf3ee;
        }
        .job-actions { margin-top: 14px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .otp-form { display: flex; gap: 8px; align-items: center; background: #f0fdf4; padding: 8px 12px; border-radius: 10px; border: 1px solid #bbf7d0; }
        .otp-input { width: 110px; padding: 8px 10px; border: 1px solid #16834a; border-radius: 7px; font-size: 15px; font-weight: 700; letter-spacing: 3px; text-align: center; }
        .act-accept { background: #16834a; color: #fff; }
        .act-way { background: #2563eb; color: #fff; }
        .act-done { background: #0f766e; color: #fff; }
        .act-reject { background: #fee2e2; color: #b91c1c; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="topbar">
        <h1>Kaam<span>Connect</span> Partner</h1>
        <div style="display:flex;gap:10px;">
            <a href="index.php" class="btn btn-light">View Live Site</a>
            <a href="logout.php" class="btn btn-dark">Logout</a>
        </div>
    </div>

    <div class="duty-banner">
        <div>
            <h2>Welcome, <?php echo htmlspecialchars($worker["full_name"]); ?> (<?php echo htmlspecialchars($worker["category"]); ?>)</h2>
            <p>Status: <strong><?php echo $worker["is_online"] ? "● ONLINE — Receiving Customer Requests" : "○ OFFLINE — Hidden from Search"; ?></strong></p>
        </div>
        <form method="POST">
            <input type="hidden" name="toggle_duty" value="1">
            <input type="hidden" name="new_status" value="<?php echo $worker["is_online"] ? 0 : 1; ?>">
            <button type="submit" class="duty-toggle">
                <?php echo $worker["is_online"] ? "Go Offline" : "Go Online Now"; ?>
            </button>
        </form>
    </div>

    <?php if ($toast !== ""): ?>
        <div class="toast <?php echo $isError ? 'error' : ''; ?>"><?php echo htmlspecialchars($toast); ?></div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-box"><span>Total Completed Earnings</span><strong>₹<?php echo $totalEarnings; ?></strong></div>
        <div class="stat-box"><span>Jobs Completed</span><strong><?php echo (int)$worker["jobs_completed"]; ?></strong></div>
        <div class="stat-box"><span>Partner Rating</span><strong>★ <?php echo htmlspecialchars($worker["rating"]); ?></strong></div>
        <div class="stat-box"><span>Your Rate</span><strong>₹<?php echo (int)$worker["rate"]; ?> / <?php echo htmlspecialchars($worker["rate_unit"]); ?></strong></div>
    </div>

    <h2 style="margin-bottom:16px;">Incoming & Active Job Requests (<?php echo count($jobs); ?>)</h2>

    <?php if (empty($jobs)): ?>
        <div class="job-card" style="text-align:center;color:#65746b;">
            No booking requests yet. Keep your status <strong>Online</strong> so customers in <?php echo htmlspecialchars($worker["city"]); ?> can book you!
        </div>
    <?php else: ?>
        <?php foreach ($jobs as $j): ?>
        <div class="job-card">
            <div class="job-head">
                <div>
                    <small style="color:#6b7970;font-weight:700;">#KC-<?php echo (int)$j["booking_id"]; ?></small>
                    <h3>Customer: <?php echo htmlspecialchars($j["customer_name"]); ?> (📞 <?php echo htmlspecialchars($j["customer_phone"]); ?>)</h3>
                </div>
                <strong style="color:#16834a;font-size:18px;">₹<?php echo (int)$j["total_amount"]; ?> • <?php echo htmlspecialchars($j["status"]); ?></strong>
            </div>

            <div class="job-meta">
                <div><strong>Date & Time:</strong><br><?php echo htmlspecialchars($j["booking_date"]); ?> at <?php echo date("h:i A", strtotime($j["booking_time"])); ?></div>
                <div><strong>Duration:</strong><br><?php echo (int)$j["duration"] . " " . htmlspecialchars($worker["rate_unit"]); ?>(s)</div>
                <div><strong>Site Address:</strong><br><?php echo htmlspecialchars($j["work_address"]); ?></div>
            </div>

            <?php if (!empty($j["customer_rating"])): ?>
                <div style="margin-top:12px;background:#fefce8;padding:10px 14px;border-radius:8px;font-size:14px;color:#854d0e;">
                    <strong>Customer Rating: ★ <?php echo (int)$j["customer_rating"]; ?>/5</strong>
                    <?php if (!empty($j["customer_review"])): ?>
                        — "<?php echo htmlspecialchars($j["customer_review"]); ?>"
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="job-actions">
                <?php if ($j["status"] === "Pending"): ?>
                    <form method="POST">
                        <input type="hidden" name="booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="hidden" name="action_status" value="Accepted">
                        <button type="submit" class="btn act-accept">✔ Accept Job</button>
                    </form>
                    <form method="POST">
                        <input type="hidden" name="booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="hidden" name="action_status" value="Cancelled">
                        <button type="submit" class="btn act-reject">✕ Decline</button>
                    </form>
                <?php elseif ($j["status"] === "Accepted"): ?>
                    <form method="POST">
                        <input type="hidden" name="booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="hidden" name="action_status" value="On the Way">
                        <button type="submit" class="btn act-way">🛵 Mark On the Way</button>
                    </form>
                    <form method="POST" class="otp-form">
                        <input type="hidden" name="verify_otp_booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="text" name="entered_otp" class="otp-input" maxlength="4" pattern="[0-9]{4}" placeholder="4-Digit PIN" required>
                        <button type="submit" class="btn act-accept">Start Work</button>
                    </form>
                <?php elseif ($j["status"] === "On the Way"): ?>
                    <form method="POST" class="otp-form">
                        <input type="hidden" name="verify_otp_booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="text" name="entered_otp" class="otp-input" maxlength="4" pattern="[0-9]{4}" placeholder="4-Digit PIN" required>
                        <button type="submit" class="btn act-accept">Verify PIN & Start Work</button>
                    </form>
                <?php elseif ($j["status"] === "In Progress"): ?>
                    <form method="POST">
                        <input type="hidden" name="booking_id" value="<?php echo (int)$j["booking_id"]; ?>">
                        <input type="hidden" name="action_status" value="Completed">
                        <button type="submit" class="btn act-done">✔ Mark Job Completed & Collect ₹<?php echo (int)$j["total_amount"]; ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>