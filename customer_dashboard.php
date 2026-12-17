<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customerId = (int) $_SESSION["customer_id"];
$customerName = htmlspecialchars($_SESSION["customer_name"]);
$toastMessage = "";

// 1. Handle Customer Cancellation (only while Pending)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_booking_id"])) {
    $cancelId = (int) $_POST["cancel_booking_id"];
    $cStmt = $conn->prepare(
        "UPDATE bookings SET status = 'Cancelled'
         WHERE booking_id = ? AND customer_id = ? AND status = 'Pending'"
    );
    $cStmt->bind_param("ii", $cancelId, $customerId);
    if ($cStmt->execute() && $cStmt->affected_rows > 0) {
        $toastMessage = "Booking #KC-" . $cancelId . " has been cancelled.";
    }
    $cStmt->close();
}

// 2. Handle Star Rating & Review Submission (for Completed Jobs)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["rate_booking_id"], $_POST["rating"])) {
    $rateBookingId = (int) $_POST["rate_booking_id"];
    $rating = max(1, min(5, (int) $_POST["rating"]));
    $review = trim($_POST["review"] ?? "");

    $rStmt = $conn->prepare(
        "UPDATE bookings SET customer_rating = ?, customer_review = ?
         WHERE booking_id = ? AND customer_id = ? AND status = 'Completed' AND customer_rating IS NULL"
    );
    $rStmt->bind_param("isii", $rating, $review, $rateBookingId, $customerId);
    if ($rStmt->execute() && $rStmt->affected_rows > 0) {
        // Recalculate worker's live average rating
        $wLookup = $conn->prepare("SELECT worker_id FROM bookings WHERE booking_id = ?");
        $wLookup->bind_param("i", $rateBookingId);
        $wLookup->execute();
        $wRow = $wLookup->get_result()->fetch_assoc();
        $wLookup->close();

        if ($wRow) {
            $wId = (int) $wRow["worker_id"];
            $avgStmt = $conn->prepare("SELECT ROUND(AVG(customer_rating), 1) AS avg_r FROM bookings WHERE worker_id = ? AND customer_rating IS NOT NULL");
            $avgStmt->bind_param("i", $wId);
            $avgStmt->execute();
            $avgRow = $avgStmt->get_result()->fetch_assoc();
            $avgStmt->close();

            if ($avgRow && $avgRow["avg_r"] !== null) {
                $newAvg = (float) $avgRow["avg_r"];
                $upW = $conn->prepare("UPDATE workers SET rating = ? WHERE worker_id = ?");
                $upW->bind_param("di", $newAvg, $wId);
                $upW->execute();
                $upW->close();
            }
        }
        $toastMessage = "Thank you! Your " . $rating . "★ review has been published.";
    }
    $rStmt->close();
}

$bookings = [];
$stmt = $conn->prepare(
    "SELECT b.*, w.full_name AS worker_name, w.category, w.phone AS worker_phone, w.rate_unit
     FROM bookings b
     JOIN workers w ON b.worker_id = w.worker_id
     WHERE b.customer_id = ?
     ORDER BY b.created_at DESC"
);
$stmt->bind_param("i", $customerId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard | KaamConnect</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f8f5; color: #1e2b23; }
        .dashboard { max-width: 1150px; margin: 30px auto; padding: 0 20px; }
        .dash-nav {
            background: #ffffff; padding: 18px 26px; border-radius: 14px; border: 1px solid #e2ece5;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 26px;
        }
        .dash-nav h1 { color: #16834a; font-size: 25px; }
        .dash-nav h1 span { color: #1e2b23; }
        .nav-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .dash-btn {
            display: inline-block; padding: 10px 18px; background: #16834a; color: #ffffff;
            text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 14px; border: none; cursor: pointer;
        }
        .dash-btn:hover { background: #106b3b; }
        .dash-btn.secondary { background: #eaf4ec; color: #16834a; }
        .dash-btn.logout { background: #26332b; }

        .welcome {
            background: linear-gradient(125deg, #116b3c, #21965a); color: #ffffff; padding: 34px;
            border-radius: 16px; margin-bottom: 30px; display: flex; justify-content: space-between;
            align-items: center; flex-wrap: wrap; gap: 20px;
        }
        .welcome h2 { font-size: 28px; margin-bottom: 8px; }
        .welcome p { opacity: 0.92; line-height: 1.5; max-width: 560px; }
        .welcome .cta-white { background: #ffffff; color: #16834a; padding: 13px 22px; font-weight: 700; }

        .toast {
            background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0;
            padding: 13px 18px; border-radius: 10px; margin-bottom: 22px; font-weight: 600;
        }
        .section-title { font-size: 22px; margin-bottom: 16px; color: #18241d; }
        .bookings-list { display: flex; flex-direction: column; gap: 18px; margin-bottom: 40px; }
        .booking-card {
            background: #ffffff; border: 1px solid #e1ebe3; border-radius: 15px; padding: 22px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        }
        .booking-top {
            display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap;
            gap: 12px; padding-bottom: 14px; border-bottom: 1px solid #edf3ee;
        }
        .booking-id { font-size: 12px; color: #6b7970; font-weight: 700; }
        .booking-top h3 { font-size: 20px; margin: 3px 0; }
        .booking-cat { color: #16834a; font-weight: 600; font-size: 14px; }

        .otp-box {
            background: #fefce8; border: 1px dashed #eab308; color: #854d0e;
            padding: 8px 14px; border-radius: 10px; font-size: 13px; text-align: center;
        }
        .otp-box strong { display: block; font-size: 20px; letter-spacing: 4px; color: #713f12; }

        .badge { padding: 6px 13px; border-radius: 20px; font-size: 13px; font-weight: 700; }
        .badge.Pending { background: #fef3c7; color: #b45309; }
        .badge.Accepted { background: #dbeafe; color: #1d4ed8; }
        .badge.On-the-Way { background: #e0e7ff; color: #4338ca; }
        .badge.In-Progress { background: #ccfbf1; color: #0f766e; }
        .badge.Completed { background: #dcfce7; color: #15803d; }
        .badge.Cancelled { background: #fee2e2; color: #b91c1c; }

        .tracker { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin: 18px 0; }
        .track-step {
            text-align: center; padding: 8px 6px; border-radius: 8px;
            background: #f1f5f2; color: #7b887f; font-size: 12px; font-weight: 600;
        }
        .track-step.active { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }

        .booking-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-top: 12px; font-size: 14px; }
        .detail-item span { display: block; color: #6b7970; font-size: 12px; margin-bottom: 2px; }
        .detail-item strong { color: #18241d; }

        .review-box {
            margin-top: 16px; padding: 14px; background: #f8fbf9; border: 1px solid #dce8df; border-radius: 10px;
            display: flex; gap: 10px; flex-wrap: wrap; align-items: center;
        }
        .review-box select, .review-box input {
            padding: 9px 12px; border: 1px solid #cbd8ce; border-radius: 8px; font-size: 14px;
        }
        .review-box input { flex: 1; min-width: 200px; }

        .booking-footer {
            margin-top: 16px; padding-top: 14px; border-top: 1px solid #edf3ee;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
        }
        .cancel-btn { background: #fee2e2; color: #b91c1c; border: none; padding: 8px 15px; border-radius: 7px; font-weight: 600; cursor: pointer; }
        .receipt-btn { background: #eaf4ec; color: #16834a; text-decoration: none; padding: 8px 15px; border-radius: 7px; font-weight: 600; font-size: 13.5px; }

        .empty-state { background: #ffffff; padding: 45px 20px; text-align: center; border-radius: 15px; border: 1px dashed #cbd8ce; }
        .empty-state p { color: #65746b; margin: 8px 0 18px; }
        .dash-footer { text-align: center; color: #7b887f; padding: 25px 10px; border-top: 1px solid #e2ece5; font-size: 14px; }
        @media (max-width: 700px) { .tracker { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard">
    <header class="dash-nav">
        <h1>Kaam<span>Connect.</span></h1>
        <div class="nav-actions">
            <a href="index.php" class="dash-btn secondary">Browse Workers</a>
            <a href="logout.php" class="dash-btn logout">Logout</a>
        </div>
    </header>

    <section class="welcome">
        <div>
            <h2>Hello, <?php echo $customerName; ?>!</h2>
            <p>Track your active worker dispatches in real time, share your 4-digit start PIN on arrival, and download receipts.</p>
        </div>
        <a href="index.php#worker-results" class="dash-btn cta-white">+ Book a Worker</a>
    </section>

    <?php if ($toastMessage !== ""): ?>
        <div class="toast"><?php echo htmlspecialchars($toastMessage); ?></div>
    <?php endif; ?>
    <?php
// Mark notifications as read & fetch latest 5 alerts for this customer
$notifList = [];
$nStmt = $conn->prepare("SELECT * FROM notifications WHERE recipient_role = 'customer' AND recipient_id = ? ORDER BY created_at DESC LIMIT 5");
$nStmt->bind_param("i", $customerId);
$nStmt->execute();
$nRes = $nStmt->get_result();
while ($nRow = $nRes->fetch_assoc()) $notifList[] = $nRow;
$nStmt->close();
$conn->query("UPDATE notifications SET is_read = 1 WHERE recipient_role = 'customer' AND recipient_id = " . $customerId);
?>

<?php if (!empty($notifList)): ?>
<div style="background:#ffffff;border:1px solid #d7ecdd;border-radius:14px;padding:18px 22px;margin-bottom:26px;">
    <h3 style="font-size:17px;color:#16834a;margin-bottom:12px;">🔔 Recent SMS & Booking Notifications</h3>
    <div style="display:flex;flex-direction:column;gap:10px;">
        <?php foreach ($notifList as $n): ?>
        <div style="background:#f6fbf8;border-left:4px solid #16834a;padding:10px 14px;border-radius:8px;font-size:13.5px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:3px;">
                <strong><?php echo htmlspecialchars($n["title"]); ?></strong>
                <span style="color:#15803d;font-size:12px;font-weight:600;">📱 <?php echo htmlspecialchars($n["delivery_status"]); ?> → <?php echo htmlspecialchars($n["recipient_phone"]); ?></span>
            </div>
            <p style="color:#4a5950;margin:0;"><?php echo htmlspecialchars($n["sms_body"]); ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

    <h2 class="section-title">My Bookings & Live Tracking (<?php echo count($bookings); ?>)</h2>

    <?php if (empty($bookings)): ?>
        <div class="empty-state">
            <h3>No bookings yet</h3>
            <p>You haven't booked any workers yet. Explore verified professionals near you.</p>
            <a href="index.php#worker-results" class="dash-btn">Find Workers Now</a>
        </div>
    <?php else: ?>
        <div class="bookings-list">
            <?php
            $stages = ["Pending", "Accepted", "On the Way", "In Progress", "Completed"];
            foreach ($bookings as $b):
                $statusClass = str_replace(" ", "-", $b["status"]);
                $currentIndex = array_search($b["status"], $stages);
            ?>
            <div class="booking-card">
                <div class="booking-top">
                    <div>
                        <div class="booking-id">BOOKING #KC-<?php echo (int)$b["booking_id"]; ?></div>
                        <h3><?php echo htmlspecialchars($b["worker_name"]); ?></h3>
                        <div class="booking-cat"><?php echo htmlspecialchars($b["category"]); ?></div>
                    </div>

                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <?php if (($b["status"] === "Accepted" || $b["status"] === "On the Way") && !empty($b["start_otp"])): ?>
                            <div class="otp-box">
                                Share Start PIN
                                <strong><?php echo htmlspecialchars($b["start_otp"]); ?></strong>
                            </div>
                        <?php endif; ?>
                        <span class="badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($b["status"]); ?></span>
                    </div>
                </div>

                <?php if ($b["status"] !== "Cancelled"): ?>
                <div class="tracker">
                    <?php foreach ($stages as $idx => $stageName): ?>
                        <div class="track-step <?php echo ($currentIndex !== false && $idx <= $currentIndex) ? 'active' : ''; ?>">
                            <?php echo ($idx + 1) . ". " . $stageName; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="booking-details">
                    <div class="detail-item">
                        <span>Schedule</span>
                        <strong><?php echo htmlspecialchars($b["booking_date"]); ?> at <?php echo date("h:i A", strtotime($b["booking_time"])); ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Duration & Total Fare</span>
                        <strong><?php echo (int)$b["duration"] . " " . htmlspecialchars($b["rate_unit"]); ?>(s) • ₹<?php echo (int)$b["total_amount"]; ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Work Address</span>
                        <strong><?php echo htmlspecialchars($b["work_address"]); ?></strong>
                    </div>
                    <div class="detail-item">
                        <span>Partner Contact</span>
                        <strong>
                            <?php echo ($b["status"] !== "Pending" && $b["status"] !== "Cancelled")
                                ? "📞 " . htmlspecialchars($b["worker_phone"])
                                : "Unlocks once accepted"; ?>
                        </strong>
                    </div>
                </div>

                <?php if ($b["status"] === "Completed"): ?>
                    <?php if (empty($b["customer_rating"])): ?>
                        <form method="POST" class="review-box">
                            <input type="hidden" name="rate_booking_id" value="<?php echo (int)$b["booking_id"]; ?>">
                            <strong>Rate Service:</strong>
                            <select name="rating" required>
                                <option value="5">★★★★★ (5 - Excellent)</option>
                                <option value="4">★★★★☆ (4 - Good)</option>
                                <option value="3">★★★☆☆ (3 - Average)</option>
                                <option value="2">★★☆☆☆ (2 - Fair)</option>
                                <option value="1">★☆☆☆☆ (1 - Poor)</option>
                            </select>
                            <input type="text" name="review" placeholder="Write a short review about the work..." maxlength="250">
                            <button type="submit" class="dash-btn">Submit Review</button>
                        </form>
                    <?php else: ?>
                        <div class="review-box" style="background:#fefce8;border-color:#fde047;">
                            <strong>Your Rating: ★ <?php echo (int)$b["customer_rating"]; ?>/5</strong>
                            <?php if (!empty($b["customer_review"])): ?>
                                <span>— "<?php echo htmlspecialchars($b["customer_review"]); ?>"</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="booking-footer">
                    <small style="color:#6b7970;">Booked on <?php echo date("d M Y, h:i A", strtotime($b["created_at"])); ?></small>
                    <div style="display:flex;gap:10px;">
                        <?php if ($b["status"] === "Completed"): ?>
                            <a href="receipt.php?id=<?php echo (int)$b["booking_id"]; ?>" target="_blank" class="receipt-btn">📄 View / Print Receipt</a>
                        <?php endif; ?>
                        <?php if ($b["status"] === "Pending"): ?>
                            <form method="POST" onsubmit="return confirm('Cancel this booking request?');">
                                <input type="hidden" name="cancel_booking_id" value="<?php echo (int)$b["booking_id"]; ?>">
                                <button type="submit" class="cancel-btn">Cancel Request</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <footer class="dash-footer">© 2026 KaamConnect. Connecting People with Skilled Professionals.</footer>
</div>
</body>
</html>