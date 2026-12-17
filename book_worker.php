<?php
session_start();
require_once "db.php";
require_once "notify_helper.php";

header("Content-Type: application/json");

if (!isset($_SESSION["customer_id"])) {
    echo json_encode([
        "success" => false,
        "require_login" => true,
        "message" => "Please login as a customer to book a worker."
    ]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit();
}

$customer_id    = (int) $_SESSION["customer_id"];
$worker_id      = (int) ($_POST["worker_id"] ?? 0);
$customer_name  = trim($_POST["customer_name"] ?? "");
$customer_phone = trim($_POST["customer_phone"] ?? "");
$booking_date   = trim($_POST["booking_date"] ?? "");
$booking_time   = trim($_POST["booking_time"] ?? "");
$duration       = max(1, (int) ($_POST["duration"] ?? 1));
$workers_count  = max(1, min(20, (int) ($_POST["workers_count"] ?? 1)));
$work_address   = trim($_POST["work_address"] ?? "");
$coupon_code    = strtoupper(trim($_POST["coupon_code"] ?? ""));
$payment_method = ($_POST["payment_method"] ?? "") === "UPI / Razorpay" ? "UPI / Razorpay" : "Cash After Work";
$payment_status = $payment_method === "UPI / Razorpay" ? "Paid" : "Pending";
$transaction_id = $payment_method === "UPI / Razorpay" ? ("UPI" . date("Ymd") . random_int(10000, 99999)) : null;

if ($worker_id <= 0 || $customer_name === "" || $customer_phone === "" || $booking_date === "" || $booking_time === "" || $work_address === "") {
    echo json_encode(["success" => false, "message" => "Please fill in all required booking fields."]);
    exit();
}

// 1. Check worker availability & KYC verification
$wStmt = $conn->prepare("SELECT rate, full_name FROM workers WHERE worker_id = ? AND is_online = 1 AND kyc_status = 'Verified'");
$wStmt->bind_param("i", $worker_id);
$wStmt->execute();
$wRes = $wStmt->get_result();

if ($wRes->num_rows !== 1) {
    echo json_encode(["success" => false, "message" => "Selected worker is currently unavailable or pending KYC."]);
    exit();
}
$worker = $wRes->fetch_assoc();
$wStmt->close();

// 2. Double-Booking Guard
$dupStmt = $conn->prepare(
    "SELECT booking_id FROM bookings
     WHERE worker_id = ? AND booking_date = ?
       AND status IN ('Pending', 'Accepted', 'On the Way', 'In Progress')"
);
$dupStmt->bind_param("is", $worker_id, $booking_date);
$dupStmt->execute();
if ($dupStmt->get_result()->num_rows > 0) {
    echo json_encode([
        "success" => false,
        "message" => $worker["full_name"] . " is already booked on " . $booking_date . ". Please choose another date or partner."
    ]);
    exit();
}
$dupStmt->close();

// 3. Calculate Base + Team Size + Weekend Surge + Promo Discount
$subtotal = (int) $worker["rate"] * $duration * $workers_count;
$dayOfWeek = (int) date("N", strtotime($booking_date));
$surgeMultiplier = ($dayOfWeek === 6 || $dayOfWeek === 7) ? 1.15 : 1.0;
$surgedSubtotal = (int) round($subtotal * $surgeMultiplier);
$platformFee = 29 * $workers_count;
$discount_amount = 0;
$appliedCoupon = null;

if ($coupon_code !== "") {
    $cStmt = $conn->prepare("SELECT discount_type, discount_value, min_order FROM coupons WHERE code = ? AND is_active = 1");
    $cStmt->bind_param("s", $coupon_code);
    $cStmt->execute();
    $cRow = $cStmt->get_result()->fetch_assoc();
    $cStmt->close();

    if ($cRow && $surgedSubtotal >= (int) $cRow["min_order"]) {
        $appliedCoupon = $coupon_code;
        if ($cRow["discount_type"] === "flat") {
            $discount_amount = (int) $cRow["discount_value"];
        } else {
            $discount_amount = (int) round(($surgedSubtotal * (int) $cRow["discount_value"]) / 100);
        }
    }
}

$total_amount = max(99, $surgedSubtotal + $platformFee - $discount_amount);

$stmt = $conn->prepare(
    "INSERT INTO bookings (customer_id, worker_id, customer_name, customer_phone, booking_date, booking_time, duration, workers_count, total_amount, work_address, coupon_code, discount_amount, payment_method, payment_status, transaction_id)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "iissssiiississs",
    $customer_id,
    $worker_id,
    $customer_name,
    $customer_phone,
    $booking_date,
    $booking_time,
    $duration,
    $workers_count,
    $total_amount,
    $work_address,
    $appliedCoupon,
    $discount_amount,
    $payment_method,
    $payment_status,
    $transaction_id
);

if ($stmt->execute()) {
    $newBookingId = (int) $stmt->insert_id;
    triggerBookingNotification($conn, $newBookingId, "BOOKED");

    echo json_encode([
        "success" => true,
        "booking_id" => $newBookingId,
        "message" => "Booking #KC-" . $newBookingId . " confirmed! SMS alert sent to you & " . $worker["full_name"] . "."
    ]);
} else {
    echo json_encode(["success" => false, "message" => "Could not create booking. Please try again."]);
}

$stmt->close();
?>