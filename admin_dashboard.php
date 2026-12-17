<?php
session_start();
require_once "db.php";

$ADMIN_PASS = "admin123";
$authError = "";

if (isset($_GET["admin_logout"])) {
    unset($_SESSION["is_admin"]);
    header("Location: admin_dashboard.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["admin_password"])) {
    if ($_POST["admin_password"] === $ADMIN_PASS) {
        $_SESSION["is_admin"] = true;
    } else {
        $authError = "Incorrect Admin Password.";
    }
}

if (empty($_SESSION["is_admin"])):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | KaamConnect</title>
    <link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-container">
        <div class="auth-logo">Kaam<span>Connect</span> Admin</div>
        <h1>Operations Control</h1>
        <p class="auth-subtitle">Enter admin passcode to manage KYC, partners, bookings & analytics.</p>

        <?php if ($authError !== ""): ?>
            <div class="auth-message" style="background:#fee2e2;color:#b91c1c;"><?php echo htmlspecialchars($authError); ?></div>
        <?php endif; ?>

        <form class="auth-form" method="POST">
            <label>Admin Passcode</label>
            <input type="password" name="admin_password" placeholder="Default: admin123" required>
            <button type="submit" class="auth-button">Unlock Admin Panel</button>
        </form>

        <div class="auth-footer"><a href="index.php">← Back to Home</a></div>
    </div>
</div>
</body>
</html>
<?php
exit();
endif;

$toast = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_worker_id"])) {
    $wId = (int) $_POST["toggle_worker_id"];
    $newOnline = (int) $_POST["new_online"];
    $u = $conn->prepare("UPDATE workers SET is_online = ? WHERE worker_id = ?");
    $u->bind_param("ii", $newOnline, $wId);
    $u->execute();
    $u->close();
    $toast = "Updated online status for Partner #" . $wId . ".";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["kyc_worker_id"], $_POST["new_kyc"])) {
    $wId = (int) $_POST["kyc_worker_id"];
    $newKyc = $_POST["new_kyc"] === "Verified" ? "Verified" : "Rejected";
    $k = $conn->prepare("UPDATE workers SET kyc_status = ? WHERE worker_id = ?");
    $k->bind_param("si", $newKyc, $wId);
    $k->execute();
    $k->close();
    $toast = "Partner #" . $wId . " KYC marked as " . $newKyc . ".";
}

$kpiCustomers = $conn->query("SELECT COUNT(*) AS c FROM customers")->fetch_assoc()["c"] ?? 0;
$kpiWorkers   = $conn->query("SELECT COUNT(*) AS c FROM workers")->fetch_assoc()["c"] ?? 0;
$kpiBookings  = $conn->query("SELECT COUNT(*) AS c FROM bookings")->fetch_assoc()["c"] ?? 0;
$kpiRevenue   = $conn->query("SELECT COALESCE(SUM(total_amount), 0) AS rev FROM bookings WHERE status = 'Completed'")->fetch_assoc()["rev"] ?? 0;
$kpiFeeEarned = $conn->query("SELECT COALESCE(SUM(workers_count * 29), 0) AS fees FROM bookings WHERE status = 'Completed'")->fetch_assoc()["fees"] ?? 0;

$workers = [];
$wRes = $conn->query("SELECT * FROM workers ORDER BY worker_id DESC");
while ($row = $wRes->fetch_assoc()) $workers[] = $row;

$bookings = [];
$bRes = $conn->query(
    "SELECT b.*, w.full_name AS worker_name, w.category
     FROM bookings b
     JOIN workers w ON b.worker_id = w.worker_id
     ORDER BY b.created_at DESC LIMIT 20"
);
while ($row = $bRes->fetch_assoc()) $bookings[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Operations & Analytics | KaamConnect</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f3f7f4; color: #1e2b23; }
        .wrap { max-width: 1260px; margin: 28px auto; padding: 0 20px; }

        .topbar {
            background: #14221a; color: #ffffff; padding: 18px 26px; border-radius: 14px;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 24px;
        }
        .topbar h1 { color: #34d399; font-size: 24px; }
        .topbar h1 span { color: #ffffff; }
        .btn { padding: 9px 15px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 13px; border: none; cursor: pointer; display: inline-block; }
        .btn-green { background: #16834a; color: #fff; }
        .btn-blue { background: #2563eb; color: #fff; }
        .btn-red { background: #dc2626; color: #fff; }

        .toast { background: #dcfce7; color: #15803d; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }

        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 28px; }
        .kpi { background: #ffffff; padding: 20px; border-radius: 14px; border: 1px solid #e1ebe3; }
        .kpi span { font-size: 13px; color: #6b7970; }
        .kpi strong { display: block; font-size: 26px; margin-top: 5px; color: #18241d; }

        .analytics-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 28px; }
        .panel { background: #ffffff; padding: 22px; border-radius: 15px; border: 1px solid #e1ebe3; margin-bottom: 24px; overflow-x: auto; }
        .panel h2 { font-size: 19px; margin-bottom: 14px; color: #18241d; }

        .bar-row { margin-bottom: 12px; }
        .bar-label { display: flex; justify-content: space-between; font-size: 13.5px; font-weight: 600; margin-bottom: 5px; }
        .bar-track { background: #eaf4ec; height: 10px; border-radius: 10px; overflow: hidden; }
        .bar-fill { background: #16834a; height: 100%; border-radius: 10px; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 12px 10px; text-align: left; border-bottom: 1px solid #edf3ee; }
        th { background: #f8fbf9; color: #4a5950; font-weight: 700; }
        .pill-on { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        .pill-warn { background: #fef3c7; color: #b45309; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        .pill-off { background: #fee2e2; color: #b91c1c; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }

        @media (max-width: 800px) { .analytics-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="topbar">
        <h1>Kaam<span>Connect</span> Operations</h1>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
            <a href="http://127.0.0.1:5000/api/export-bookings.csv" class="btn btn-blue">📥 Export CSV Report</a>
            <a href="index.php" class="btn btn-green">Live Website</a>
            <a href="admin_dashboard.php?admin_logout=1" class="btn btn-red">Lock Panel</a>
        </div>
    </div>

    <?php if ($toast !== ""): ?>
        <div class="toast"><?php echo htmlspecialchars($toast); ?></div>
    <?php endif; ?>

    <div class="kpi-grid">
        <div class="kpi"><span>Gross Booking Volume</span><strong>₹<?php echo (int)$kpiRevenue; ?></strong></div>
        <div class="kpi"><span>Platform Fee Revenue</span><strong>₹<?php echo (int)$kpiFeeEarned; ?></strong></div>
        <div class="kpi"><span>Total Bookings</span><strong><?php echo (int)$kpiBookings; ?></strong></div>
        <div class="kpi"><span>Registered Partners</span><strong><?php echo (int)$kpiWorkers; ?></strong></div>
        <div class="kpi"><span>Registered Customers</span><strong><?php echo (int)$kpiCustomers; ?></strong></div>
    </div>

    <div class="analytics-grid">
        <div class="panel">
            <h2>📊 Category Demand (Python Analytics)</h2>
            <div id="categoryChart"><p style="color:#6b7970;font-size:14px;">Loading from Python engine (127.0.0.1:5000)...</p></div>
        </div>
        <div class="panel">
            <h2>📍 City Coverage & Bookings (Python Analytics)</h2>
            <div id="cityChart"><p style="color:#6b7970;font-size:14px;">Loading from Python engine (127.0.0.1:5000)...</p></div>
        </div>
    </div>

    <div class="panel">
        <h2>Partner KYC Verification & Status (<?php echo count($workers); ?>)</h2>
        <table>
            <thead>
                <tr>
                    <th>Partner</th>
                    <th>Category & City</th>
                    <th>Rate</th>
                    <th>KYC Status & ID Proof</th>
                    <th>Duty</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($workers as $w): ?>
                <tr>
                    <td>
                        <strong><?php echo htmlspecialchars($w["full_name"]); ?></strong> (#<?php echo (int)$w["worker_id"]; ?>)<br>
                        <small><?php echo htmlspecialchars($w["phone"]); ?></small>
                    </td>
                    <td><?php echo htmlspecialchars($w["category"]); ?><br><small>📍 <?php echo htmlspecialchars($w["city"]); ?></small></td>
                    <td>₹<?php echo (int)$w["rate"]; ?> / <?php echo htmlspecialchars($w["rate_unit"]); ?></td>
                    <td>
                        <?php if ($w["kyc_status"] === "Verified"): ?>
                            <span class="pill-on">🛡️ Verified</span>
                        <?php elseif ($w["kyc_status"] === "Pending"): ?>
                            <span class="pill-warn">⏳ Pending Review</span>
                        <?php else: ?>
                            <span class="pill-off">✕ Rejected</span>
                        <?php endif; ?>

                        <?php if (!empty($w["kyc_doc"])): ?>
                            <br><a href="<?php echo htmlspecialchars($w["kyc_doc"]); ?>" target="_blank" style="font-size:12px;color:#2563eb;">View ID Doc ↗</a>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $w["is_online"] ? '<span class="pill-on">Online</span>' : '<span class="pill-off">Offline</span>'; ?></td>
                    <td style="display:flex;gap:6px;flex-wrap:wrap;">
                        <?php if ($w["kyc_status"] !== "Verified"): ?>
                            <form method="POST">
                                <input type="hidden" name="kyc_worker_id" value="<?php echo (int)$w["worker_id"]; ?>">
                                <input type="hidden" name="new_kyc" value="Verified">
                                <button type="submit" class="btn btn-green">Approve KYC</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST">
                            <input type="hidden" name="toggle_worker_id" value="<?php echo (int)$w["worker_id"]; ?>">
                            <input type="hidden" name="new_online" value="<?php echo $w["is_online"] ? 0 : 1; ?>">
                            <button type="submit" class="btn <?php echo $w["is_online"] ? 'btn-red' : 'btn-blue'; ?>">
                                <?php echo $w["is_online"] ? 'Set Offline' : 'Set Online'; ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Recent Platform Bookings</h2>
        <table>
            <thead>
                <tr>
                    <th>Booking ID</th>
                    <th>Customer</th>
                    <th>Partner & Team</th>
                    <th>Date & Time</th>
                    <th>Payment</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $b): ?>
                <tr>
                    <td><strong>#KC-<?php echo (int)$b["booking_id"]; ?></strong></td>
                    <td><?php echo htmlspecialchars($b["customer_name"]); ?><br><small><?php echo htmlspecialchars($b["customer_phone"]); ?></small></td>
                    <td><?php echo htmlspecialchars($b["worker_name"]); ?> (<?php echo (int)$b["workers_count"]; ?>x <?php echo htmlspecialchars($b["category"]); ?>)</td>
                    <td><?php echo htmlspecialchars($b["booking_date"]); ?> • <?php echo date("h:i A", strtotime($b["booking_time"])); ?></td>
                    <td>
                        <strong>₹<?php echo (int)$b["total_amount"]; ?></strong><br>
                        <small><?php echo htmlspecialchars($b["payment_method"]); ?> (<?php echo htmlspecialchars($b["payment_status"]); ?>)</small>
                    </td>
                    <td><strong><?php echo htmlspecialchars($b["status"]); ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", async function () {
    try {
        const res = await fetch("http://127.0.0.1:5000/api/analytics");
        const data = await res.json();
        if (!data.success) return;

        const maxCat = Math.max(1, ...data.by_category.map(c => Number(c.total_bookings)));
        document.getElementById("categoryChart").innerHTML = data.by_category.map(c => {
            const pct = Math.max(8, Math.round((Number(c.total_bookings) / maxCat) * 100));
            return `
                <div class="bar-row">
                    <div class="bar-label"><span>${c.category}</span><span>${c.total_bookings} bookings • ₹${c.completed_revenue}</span></div>
                    <div class="bar-track"><div class="bar-fill" style="width:${pct}%"></div></div>
                </div>
            `;
        }).join("");

        const maxCity = Math.max(1, ...data.by_city.map(c => Number(c.active_workers)));
        document.getElementById("cityChart").innerHTML = data.by_city.map(c => {
            const pct = Math.max(12, Math.round((Number(c.active_workers) / maxCity) * 100));
            return `
                <div class="bar-row">
                    <div class="bar-label"><span>📍 ${c.city}</span><span>${c.active_workers} workers • ${c.total_bookings} bookings</span></div>
                    <div class="bar-track"><div class="bar-fill" style="width:${pct}%"></div></div>
                </div>
            `;
        }).join("");
    } catch (e) {
        document.getElementById("categoryChart").innerHTML = "<p style='color:#b91c1c;'>Start ai_engine.py on port 5000 to view live Python charts.</p>";
        document.getElementById("cityChart").innerHTML = "";
    }
});
</script>
</body>
</html>