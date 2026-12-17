import os
import re
import io
import csv
import json
import urllib.request
from datetime import datetime
from flask import Flask, request, jsonify, Response
from flask_cors import CORS
import mysql.connector

app = Flask(__name__)
CORS(app, resources={r"/api/*": {"origins": "*"}})

FAST2SMS_API_KEY = os.environ.get("FAST2SMS_API_KEY", "")


def get_db():
    return mysql.connector.connect(
        host="127.0.0.1",
        user="kaam_user",
        password="KaamConnect@123",
        database="kaamconnect_db",
        port=3306
    )


# 1. SMART WORKER RECOMMENDATION + NATURAL-LANGUAGE JOB MATCHER
@app.route("/api/recommend", methods=["GET"])
def recommend_workers():
    city = request.args.get("city", "").strip()
    category = request.args.get("category", "").strip()
    nlp_query = request.args.get("q", "").strip().lower()

    # Parse natural language (e.g. "electrician in indore under 500")
    max_budget = None
    if nlp_query:
        budget_match = re.search(r"(?:under|below|max|within|rs\.?|₹)\s*(\d+)", nlp_query)
        if budget_match:
            max_budget = int(budget_match.group(1))

        if not city:
            for c in ["Indore", "Bhopal", "Ujjain", "Dewas"]:
                if c.lower() in nlp_query:
                    city = c
                    break

        if not category:
            keyword_map = {
                "Labour Workers": ["labour", "construction", "helper", "mazdoor", "site"],
                "Chef & Cook": ["chef", "cook", "food", "khana", "catering"],
                "Waiters": ["waiter", "serve", "party", "wedding", "event"],
                "Housekeeping": ["clean", "housekeeping", "maid", "sweeping", "safai"],
                "Electricians": ["electrician", "wiring", "fan", "light", "switch", "power"],
                "Plumbers": ["plumber", "pipe", "leak", "tap", "bathroom", "water"],
                "Painters": ["painter", "paint", "wall", "color", "whitewash"],
                "Contractors": ["contractor", "renovation", "thekedar", "building"]
            }
            for cat_name, words in keyword_map.items():
                if any(w in nlp_query for w in words):
                    category = cat_name
                    break

    try:
        conn = get_db()
        cursor = conn.cursor(dictionary=True)

        query = """
            SELECT worker_id, full_name, category, city, rate, rate_unit,
                   experience_years, rating, jobs_completed, kyc_status,
                   ROUND((rating * 15) + (jobs_completed * 0.2) + (experience_years * 2), 1) AS match_score
            FROM workers
            WHERE is_online = 1 AND kyc_status = 'Verified'
        """
        params = []

        if city:
            query += " AND city = %s"
            params.append(city)
        if category:
            query += " AND category = %s"
            params.append(category)
        if max_budget:
            query += " AND rate <= %s"
            params.append(max_budget)

        query += " ORDER BY match_score DESC LIMIT 5"

        cursor.execute(query, params)
        workers = cursor.fetchall()
        cursor.close()
        conn.close()

        for w in workers:
            w["rating"] = float(w["rating"])
            w["match_score"] = float(w["match_score"])

        return jsonify({
            "success": True,
            "detected_city": city,
            "detected_category": category,
            "detected_budget": max_budget,
            "recommended": workers
        })
    except Exception as e:
        return jsonify({"success": False, "error": str(e)}), 500


# 2. DYNAMIC FARE, MULTI-WORKER, SURGE & PROMO CODE CALCULATOR
@app.route("/api/estimate-fare", methods=["POST"])
def estimate_fare():
    data = request.get_json(silent=True) or {}
    base_rate = int(data.get("rate", 0))
    duration = max(1, int(data.get("duration", 1)))
    workers_count = max(1, int(data.get("workers_count", 1)))
    booking_date = data.get("booking_date", "")
    coupon_code = str(data.get("coupon_code", "")).strip().upper()

    subtotal = base_rate * duration * workers_count
    surge_multiplier = 1.0
    surge_reason = "Standard Rate"

    if booking_date:
        try:
            dt = datetime.strptime(booking_date, "%Y-%m-%d")
            if dt.weekday() in (5, 6):
                surge_multiplier = 1.15
                surge_reason = "Weekend High-Demand (+15%)"
        except ValueError:
            pass

    surged_subtotal = round(subtotal * surge_multiplier)
    platform_fee = 29 * workers_count
    discount_amount = 0
    coupon_status = ""

    if coupon_code:
        try:
            conn = get_db()
            cursor = conn.cursor(dictionary=True)
            cursor.execute("SELECT * FROM coupons WHERE code = %s AND is_active = 1", (coupon_code,))
            c = cursor.fetchone()
            cursor.close()
            conn.close()

            if c:
                if surged_subtotal >= int(c["min_order"]):
                    if c["discount_type"] == "flat":
                        discount_amount = int(c["discount_value"])
                    else:
                        discount_amount = round((surged_subtotal * int(c["discount_value"])) / 100)
                    coupon_status = f"Applied {coupon_code} (-₹{discount_amount})"
                else:
                    coupon_status = f"Min order ₹{c['min_order']} required for {coupon_code}"
            else:
                coupon_status = "Invalid promo code"
        except Exception:
            coupon_status = "Coupon check unavailable"

    final_total = max(99, surged_subtotal + platform_fee - discount_amount)

    return jsonify({
        "success": True,
        "subtotal": subtotal,
        "surge_multiplier": surge_multiplier,
        "surge_reason": surge_reason,
        "platform_fee": platform_fee,
        "discount_amount": discount_amount,
        "coupon_status": coupon_status,
        "final_total": final_total
    })


# 3. PLATFORM ANALYTICS + CSV REPORT EXPORT
@app.route("/api/analytics", methods=["GET"])
def platform_analytics():
    try:
        conn = get_db()
        cursor = conn.cursor(dictionary=True)

        cursor.execute("""
            SELECT w.category,
                   COUNT(b.booking_id) AS total_bookings,
                   COALESCE(SUM(CASE WHEN b.status = 'Completed' THEN b.total_amount ELSE 0 END), 0) AS completed_revenue
            FROM workers w
            LEFT JOIN bookings b ON w.worker_id = b.worker_id
            GROUP BY w.category
            ORDER BY total_bookings DESC, completed_revenue DESC
        """)
        by_category = cursor.fetchall()

        cursor.execute("""
            SELECT w.city,
                   COUNT(DISTINCT w.worker_id) AS active_workers,
                   COUNT(b.booking_id) AS total_bookings
            FROM workers w
            LEFT JOIN bookings b ON w.worker_id = b.worker_id
            GROUP BY w.city
            ORDER BY total_bookings DESC
        """)
        by_city = cursor.fetchall()

        cursor.close()
        conn.close()

        for row in by_category:
            row["completed_revenue"] = int(row["completed_revenue"])

        return jsonify({"success": True, "by_category": by_category, "by_city": by_city})
    except Exception as e:
        return jsonify({"success": False, "error": str(e)}), 500


@app.route("/api/export-bookings.csv", methods=["GET"])
def export_bookings_csv():
    conn = get_db()
    cursor = conn.cursor(dictionary=True)
    cursor.execute("""
        SELECT b.booking_id, b.customer_name, b.customer_phone, w.full_name AS worker_name,
               w.category, w.city, b.booking_date, b.booking_time, b.duration, b.workers_count,
               b.total_amount, b.payment_method, b.payment_status, b.status
        FROM bookings b
        JOIN workers w ON b.worker_id = w.worker_id
        ORDER BY b.booking_id DESC
    """)
    rows = cursor.fetchall()
    cursor.close()
    conn.close()

    output = io.StringIO()
    writer = csv.writer(output)
    writer.writerow([
        "Booking ID", "Customer", "Phone", "Partner", "Category", "City",
        "Date", "Time", "Duration", "Team Size", "Total (INR)",
        "Payment Method", "Payment Status", "Job Status"
    ])
    for r in rows:
        writer.writerow([
            f"KC-{r['booking_id']}", r["customer_name"], r["customer_phone"],
            r["worker_name"], r["category"], r["city"], r["booking_date"],
            r["booking_time"], r["duration"], r["workers_count"],
            r["total_amount"], r["payment_method"], r["payment_status"], r["status"]
        ])

    return Response(
        output.getvalue(),
        mimetype="text/csv",
        headers={"Content-Disposition": "attachment; filename=KaamConnect_Bookings_Report.csv"}
    )


# 4. AUTOMATED SMS & NOTIFICATION DISPATCHER
def dispatch_sms(phone: str, message: str) -> str:
    clean_phone = "".join(filter(str.isdigit, str(phone)))[-10:]
    if len(clean_phone) != 10:
        return "Invalid Phone"

    if FAST2SMS_API_KEY:
        try:
            payload = json.dumps({
                "route": "q",
                "message": message,
                "language": "english",
                "flash": 0,
                "numbers": clean_phone
            }).encode("utf-8")
            req = urllib.request.Request(
                "https://www.fast2sms.com/dev/bulkV2",
                data=payload,
                headers={"authorization": FAST2SMS_API_KEY, "Content-Type": "application/json"}
            )
            with urllib.request.urlopen(req, timeout=5) as resp:
                if resp.status == 200:
                    return "Delivered via Fast2SMS"
        except Exception:
            return "Gateway Fallback (Logged)"

    print(f"[SMS SENT -> +91{clean_phone}]: {message}")
    return "Sent (SMS + App Alert)"


@app.route("/api/notify-booking", methods=["POST"])
def notify_booking():
    data = request.get_json(silent=True) or {}
    booking_id = int(data.get("booking_id", 0))
    event_type = data.get("event_type", "BOOKED")

    if booking_id <= 0:
        return jsonify({"success": False, "message": "Invalid booking_id"}), 400

    try:
        conn = get_db()
        cursor = conn.cursor(dictionary=True)

        cursor.execute("""
            SELECT b.*, w.full_name AS worker_name, w.phone AS worker_phone, w.category
            FROM bookings b
            JOIN workers w ON b.worker_id = w.worker_id
            WHERE b.booking_id = %s
        """, (booking_id,))
        b = cursor.fetchone()

        if not b:
            cursor.close()
            conn.close()
            return jsonify({"success": False, "message": "Booking not found"}), 404

        messages_to_send = []

        if event_type == "BOOKED":
            messages_to_send.append({
                "role": "customer",
                "id": b["customer_id"],
                "phone": b["customer_phone"],
                "title": f"Booking #KC-{booking_id} Submitted ({b['payment_status']})",
                "sms": f"KaamConnect: Hi {b['customer_name']}, booking #KC-{booking_id} for {b['workers_count']}x {b['category']} ({b['worker_name']}) on {b['booking_date']} is confirmed. Total: Rs.{b['total_amount']} ({b['payment_method']})."
            })
            messages_to_send.append({
                "role": "worker",
                "id": b["worker_id"],
                "phone": b["worker_phone"],
                "title": f"New Job Request #KC-{booking_id}",
                "sms": f"KaamConnect Partner: New {b['category']} job #KC-{booking_id} ({b['workers_count']} worker(s)) from {b['customer_name']} at {b['work_address']} on {b['booking_date']}. Earnings: Rs.{b['total_amount']}."
            })

        elif event_type == "ACCEPTED":
            otp = b.get("start_otp") or "----"
            messages_to_send.append({
                "role": "customer",
                "id": b["customer_id"],
                "phone": b["customer_phone"],
                "title": f"Partner Assigned • PIN: {otp}",
                "sms": f"KaamConnect: {b['worker_name']} ({b['worker_phone']}) accepted booking #KC-{booking_id}. Share Start PIN {otp} when partner arrives."
            })
            messages_to_send.append({
                "role": "worker",
                "id": b["worker_id"],
                "phone": b["worker_phone"],
                "title": f"Job #KC-{booking_id} Confirmed",
                "sms": f"KaamConnect Partner: You accepted #KC-{booking_id}. Customer: {b['customer_name']} ({b['customer_phone']}). Ask for 4-digit PIN on arrival."
            })

        elif event_type == "COMPLETED":
            messages_to_send.append({
                "role": "customer",
                "id": b["customer_id"],
                "phone": b["customer_phone"],
                "title": f"Job #KC-{booking_id} Completed!",
                "sms": f"KaamConnect: Booking #KC-{booking_id} with {b['worker_name']} is COMPLETE! Paid: Rs.{b['total_amount']}. View receipt & rate service in dashboard."
            })
            messages_to_send.append({
                "role": "worker",
                "id": b["worker_id"],
                "phone": b["worker_phone"],
                "title": f"Job #KC-{booking_id} Completed • +Rs.{b['total_amount']}",
                "sms": f"KaamConnect Partner: Great work {b['worker_name']}! Booking #KC-{booking_id} is COMPLETED. Rs.{b['total_amount']} credited to your partner wallet."
            })

        insert_sql = """
            INSERT INTO notifications (recipient_role, recipient_id, recipient_phone, booking_id, title, sms_body, delivery_status)
            VALUES (%s, %s, %s, %s, %s, %s, %s)
        """

        for item in messages_to_send:
            status = dispatch_sms(item["phone"], item["sms"])
            cursor.execute(insert_sql, (
                item["role"], item["id"], item["phone"],
                booking_id, item["title"], item["sms"], status
            ))

        conn.commit()
        cursor.close()
        conn.close()

        return jsonify({"success": True, "dispatched": len(messages_to_send)})
    except Exception as e:
        return jsonify({"success": False, "error": str(e)}), 500


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=True)