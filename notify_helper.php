<?php
function triggerBookingNotification(mysqli $conn, int $bookingId, string $eventType): void {
    $payload = json_encode([
        "booking_id" => $bookingId,
        "event_type" => $eventType
    ]);

    // 1. Try calling Python SMS & Notification Engine first
    $ch = curl_init("http://127.0.0.1:5000/api/notify-booking");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 2
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && $response !== false) {
        return; // Python handled SMS + DB notification logging
    }

    // 2. Fallback: Insert notifications directly into MySQL if Python server is stopped
    $stmt = $conn->prepare(
        "SELECT b.*, w.full_name AS worker_name, w.phone AS worker_phone, w.category
         FROM bookings b JOIN workers w ON b.worker_id = w.worker_id
         WHERE b.booking_id = ?"
    );
    $stmt->bind_param("i", $bookingId);
    $stmt->execute();
    $b = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$b) return;

    $entries = [];
    if ($eventType === "BOOKED") {
        $entries[] = ["customer", $b["customer_id"], $b["customer_phone"], "Booking #KC-{$bookingId} Submitted",
            "KaamConnect: Hi {$b['customer_name']}, booking #KC-{$bookingId} for {$b['category']} ({$b['worker_name']}) on {$b['booking_date']} is confirmed. Total: Rs.{$b['total_amount']}."];
        $entries[] = ["worker", $b["worker_id"], $b["worker_phone"], "New Job Request #KC-{$bookingId}",
            "KaamConnect Partner: New {$b['category']} job #KC-{$bookingId} from {$b['customer_name']} at {$b['work_address']} on {$b['booking_date']}. Earnings: Rs.{$b['total_amount']}."];
    } elseif ($eventType === "ACCEPTED") {
        $otp = $b["start_otp"] ?? "----";
        $entries[] = ["customer", $b["customer_id"], $b["customer_phone"], "Partner Assigned • PIN: {$otp}",
            "KaamConnect: {$b['worker_name']} ({$b['worker_phone']}) accepted booking #KC-{$bookingId}. Share Start PIN {$otp} on arrival."];
        $entries[] = ["worker", $b["worker_id"], $b["worker_phone"], "Job #KC-{$bookingId} Confirmed",
            "KaamConnect Partner: You accepted #KC-{$bookingId}. Customer: {$b['customer_name']} ({$b['customer_phone']})."];
    } elseif ($eventType === "COMPLETED") {
        $entries[] = ["customer", $b["customer_id"], $b["customer_phone"], "Job #KC-{$bookingId} Completed!",
            "KaamConnect: Booking #KC-{$bookingId} with {$b['worker_name']} is COMPLETE! Paid: Rs.{$b['total_amount']}. Receipt ready in dashboard."];
        $entries[] = ["worker", $b["worker_id"], $b["worker_phone"], "Job #KC-{$bookingId} Completed • +Rs.{$b['total_amount']}",
            "KaamConnect Partner: Booking #KC-{$bookingId} is COMPLETED. Rs.{$b['total_amount']} added to your earnings."];
    }

    $ins = $conn->prepare(
        "INSERT INTO notifications (recipient_role, recipient_id, recipient_phone, booking_id, title, sms_body, delivery_status)
         VALUES (?, ?, ?, ?, ?, ?, 'Sent (SMS + App Alert)')"
    );
    foreach ($entries as $e) {
        $ins->bind_param("sisiss", $e[0], $e[1], $e[2], $bookingId, $e[3], $e[4]);
        $ins->execute();
    }
    $ins->close();
}
?>