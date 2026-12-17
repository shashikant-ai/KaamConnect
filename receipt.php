<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["customer_id"]) || !isset($_GET["id"])) {
    header("Location: customer_dashboard.php");
    exit();
}

$customerId = (int) $_SESSION["customer_id"];
$bookingId = (int) $_GET["id"];

$stmt = $conn->prepare(
    "SELECT b.*, w.full_name AS worker_name, w.category, w.phone AS worker_phone, w.rate, w.rate_unit
     FROM bookings b
     JOIN workers w ON b.worker_id = w.worker_id
     WHERE b.booking_id = ? AND b.customer_id = ?"
);
$stmt->bind_param("ii", $bookingId, $customerId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    die("Receipt not found.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt #KC-<?php echo (int)$booking["booking_id"]; ?> | KaamConnect</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f3f6f4; padding: 30px 15px; color: #1e2b23; }
        .invoice {
            max-width: 680px; margin: auto; background: #ffffff; padding: 40px;
            border-radius: 16px; border: 1px solid #dce6df; box-shadow: 0 10px 30px rgba(0,0,0,0.06);
        }
        .head { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #eaf4ec; padding-bottom: 20px; margin-bottom: 25px; }
        .brand { font-size: 28px; font-weight: 800; color: #16834a; }
        .brand span { color: #1e2b23; }
        .meta { text-align: right; font-size: 14px; color: #5b6960; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 28px; font-size: 14px; }
        .box { background: #f8fbf9; padding: 15px; border-radius: 10px; border: 1px solid #e6eee8; }
        .box h4 { color: #16834a; margin-bottom: 6px; font-size: 13px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 15px; }
        th, td { padding: 13px 12px; text-align: left; border-bottom: 1px solid #e6eee8; }
        th { background: #eaf4ec; color: #14532d; }
        .total-row td { font-size: 18px; font-weight: 800; color: #16834a; border-top: 2px solid #16834a; }
        .actions { text-align: center; margin-top: 25px; }
        .print-btn { background: #16834a; color: #fff; border: none; padding: 12px 26px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 15px; }
        @media print { .actions { display: none; } body { background: #fff; padding: 0; } .invoice { box-shadow: none; border: none; } }
    </style>
</head>
<body>
<div class="invoice">
    <div class="head">
        <div class="brand">Kaam<span>Connect.</span></div>
        <div class="meta">
            <strong>TAX INVOICE / RECEIPT</strong><br>
            Receipt No: #KC-<?php echo (int)$booking["booking_id"]; ?><br>
            Date: <?php echo date("d M Y", strtotime($booking["created_at"])); ?>
        </div>
    </div>

    <div class="grid">
        <div class="box">
            <h4>Billed To (Customer)</h4>
            <strong><?php echo htmlspecialchars($booking["customer_name"]); ?></strong><br>
            Phone: <?php echo htmlspecialchars($booking["customer_phone"]); ?><br>
            Address: <?php echo htmlspecialchars($booking["work_address"]); ?>
        </div>
        <div class="box">
            <h4>Service Partner</h4>
            <strong><?php echo htmlspecialchars($booking["worker_name"]); ?></strong><br>
            Category: <?php echo htmlspecialchars($booking["category"]); ?><br>
            Partner Phone: <?php echo htmlspecialchars($booking["worker_phone"]); ?>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Service Description</th>
                <th>Rate</th>
                <th>Duration</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><?php echo htmlspecialchars($booking["category"]); ?> Service (<?php echo htmlspecialchars($booking["booking_date"]); ?>)</td>
                <td>₹<?php echo (int)$booking["rate"]; ?> / <?php echo htmlspecialchars($booking["rate_unit"]); ?></td>
                <td><?php echo (int)$booking["duration"]; ?> <?php echo htmlspecialchars($booking["rate_unit"]); ?>(s)</td>
                <td>₹<?php echo (int)$booking["total_amount"]; ?></td>
            </tr>
            <tr class="total-row">
                <td colspan="3">Total Paid</td>
                <td>₹<?php echo (int)$booking["total_amount"]; ?></td>
            </tr>
        </tbody>
    </table>

    <p style="font-size:13px;color:#6b7970;text-align:center;">
        Thank you for choosing KaamConnect. This is a computer-generated booking receipt.
    </p>

    <div class="actions">
        <button onclick="window.print()" class="print-btn">🖨 Print / Save as PDF</button>
    </div>
</div>
</body>
</html>