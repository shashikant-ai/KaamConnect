const PYTHON_API_URL = "http://127.0.0.1:5000";
let currentWorkerRate = 0;

async function loadAIRecommendation(city, category, rawQuery = "") {
    const bar = document.getElementById("aiRecommendBar");
    const content = document.getElementById("aiRecommendContent");
    if (!bar || !content) return;

    try {
        const params = new URLSearchParams({ city, category, q: rawQuery });
        const res = await fetch(`${PYTHON_API_URL}/api/recommend?${params.toString()}`);
        const data = await res.json();

        if (data.success && data.recommended && data.recommended.length > 0) {
            const top = data.recommended[0];
            bar.style.display = "flex";
            content.innerHTML = `
                <div>
                    <strong>${top.full_name}</strong> (${top.category} in ${top.city}) •
                    ★ ${top.rating} • ${top.jobs_completed} jobs • <strong>AI Match Score: ${top.match_score}</strong>
                </div>
                <button type="button" class="ai-book-btn"
                    onclick="openBooking(${top.worker_id}, '${top.full_name.replace(/'/g, "\\'")}', '${top.category.replace(/'/g, "\\'")}', ${top.rate}, '${top.rate_unit}')">
                    Book Top Match (₹${top.rate}/${top.rate_unit})
                </button>
            `;
        } else {
            bar.style.display = "none";
        }
    } catch (e) {
        bar.style.display = "none";
    }
}

function searchWorkers(shouldScroll = true) {
    const rawSearch = (document.getElementById("searchText")?.value || "").trim();
    const searchText = rawSearch.toLowerCase();
    let category = document.getElementById("searchCategory")?.value || "";
    let city = document.getElementById("searchCity")?.value || "";

    // Natural-language budget extraction in frontend too (e.g. "under 600")
    const budgetMatch = searchText.match(/(?:under|below|max|within|rs\.?|₹)\s*(\d+)/);
    const maxBudget = budgetMatch ? Number(budgetMatch[1]) : null;

    const workers = document.querySelectorAll(".worker-card");
    let count = 0;

    workers.forEach(function (worker) {
        const workerCategory = worker.dataset.category;
        const workerCity = worker.dataset.city;
        const workerRate = Number(worker.dataset.rate || 0);

        const cleanWords = searchText.replace(/(?:under|below|max|within|rs\.?|₹)\s*\d+/g, "").trim();
        const textMatch = !cleanWords || worker.innerText.toLowerCase().includes(cleanWords) || cleanWords.split(" ").some(w => w.length > 2 && worker.innerText.toLowerCase().includes(w));
        const categoryMatch = !category || workerCategory === category;
        const cityMatch = !city || workerCity === city;
        const budgetOk = !maxBudget || workerRate <= maxBudget;

        if (textMatch && categoryMatch && cityMatch && budgetOk) {
            worker.style.display = "flex";
            count++;
        } else {
            worker.style.display = "none";
        }
    });

    const noResults = document.getElementById("noResults");
    if (noResults) noResults.style.display = count === 0 ? "block" : "none";

    const summary = document.getElementById("resultSummary");
    if (summary) {
        const cityLabel = city ? ` in ${city}` : " across all cities";
        const catLabel = category ? ` • ${category}` : "";
        const budgetLabel = maxBudget ? ` • Under ₹${maxBudget}` : "";
        summary.innerText = `Showing ${count} KYC-verified professional(s)${cityLabel}${catLabel}${budgetLabel}`;
    }

    loadAIRecommendation(city, category, rawSearch);

    if (shouldScroll) {
        document.getElementById("worker-results")?.scrollIntoView({ behavior: "smooth" });
    }
}

function filterByCategory(categoryName) {
    const catSelect = document.getElementById("searchCategory");
    if (catSelect) catSelect.value = categoryName;
    searchWorkers(true);
}

function resetFilters() {
    if (document.getElementById("searchText")) document.getElementById("searchText").value = "";
    if (document.getElementById("searchCategory")) document.getElementById("searchCategory").value = "";
    if (document.getElementById("searchCity")) document.getElementById("searchCity").value = "";
    searchWorkers(false);
}

window.toggleUpiBox = function () {
    const method = document.getElementById("paymentMethodSelect")?.value;
    const upiBox = document.getElementById("upiCheckoutBox");
    if (upiBox) {
        upiBox.style.display = method === "UPI / Razorpay" ? "block" : "none";
    }
};

window.openBooking = function (workerId, name, category, rate, unit) {
    const modal = document.getElementById("bookingModal");
    if (!modal) return;

    currentWorkerRate = Number(rate) || 0;

    document.getElementById("workerId").value = workerId;
    document.getElementById("selectedName").innerText = name;
    document.getElementById("selectedCategory").innerText = category;
    document.getElementById("selectedPrice").innerText = "₹" + currentWorkerRate;
    document.getElementById("selectedUnit").innerText = "per " + unit;
    document.getElementById("durationLabel").innerText = `Number of ${unit}s`;

    const durationInput = document.getElementById("bookingDuration");
    if (durationInput) durationInput.value = 1;

    const countInput = document.getElementById("workersCount");
    if (countInput) countInput.value = 1;

    const feedback = document.getElementById("bookingFeedback");
    if (feedback) feedback.style.display = "none";

    toggleUpiBox();
    updateTotalFare();
    modal.style.display = "flex";
};

window.updateTotalFare = async function () {
    const duration = Math.max(1, Number(document.getElementById("bookingDuration")?.value || 1));
    const workersCount = Math.max(1, Number(document.getElementById("workersCount")?.value || 1));
    const bookingDate = document.getElementById("bookingDate")?.value || "";
    const couponCode = (document.getElementById("couponCode")?.value || "").trim().toUpperCase();

    try {
        const res = await fetch(`${PYTHON_API_URL}/api/estimate-fare`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                rate: currentWorkerRate,
                duration: duration,
                workers_count: workersCount,
                booking_date: bookingDate,
                coupon_code: couponCode
            })
        });
        const data = await res.json();

        document.getElementById("baseFareDisplay").innerText = "₹" + data.subtotal;
        document.getElementById("surgeReasonDisplay").innerText = data.surge_reason;
        document.getElementById("surgeBadge").innerText = data.surge_multiplier > 1 ? "1.15x" : "1.0x";
        document.getElementById("platformFeeDisplay").innerText = "₹" + data.platform_fee;

        const discountRow = document.getElementById("discountRow");
        const couponMsg = document.getElementById("couponMessage");
        if (data.discount_amount > 0) {
            discountRow.style.display = "flex";
            document.getElementById("discountDisplay").innerText = "-₹" + data.discount_amount;
            if (couponMsg) { couponMsg.style.color = "#15803d"; couponMsg.innerText = data.coupon_status; }
        } else {
            discountRow.style.display = "none";
            if (couponMsg) { couponMsg.style.color = "#b91c1c"; couponMsg.innerText = data.coupon_status || ""; }
        }

        document.getElementById("totalFareDisplay").innerText = "₹" + data.final_total;
    } catch (e) {
        const fallbackTotal = (currentWorkerRate * duration * workersCount) + (29 * workersCount);
        document.getElementById("baseFareDisplay").innerText = "₹" + (currentWorkerRate * duration * workersCount);
        document.getElementById("totalFareDisplay").innerText = "₹" + fallbackTotal;
    }
};

window.closeBooking = function () {
    const modal = document.getElementById("bookingModal");
    if (modal) modal.style.display = "none";
};

document.addEventListener("DOMContentLoaded", function () {
    searchWorkers(false);

    const searchInput = document.getElementById("searchText");
    if (searchInput) {
        searchInput.addEventListener("keyup", function (e) {
            if (e.key === "Enter") searchWorkers(true);
        });
    }

    const dateInput = document.getElementById("bookingDate");
    if (dateInput) {
        dateInput.min = new Date().toISOString().split("T")[0];
    }

    const bookingForm = document.getElementById("bookingForm");
    if (bookingForm) {
        bookingForm.addEventListener("submit", async function (event) {
            event.preventDefault();

            const btn = document.getElementById("submitBookingBtn");
            const feedback = document.getElementById("bookingFeedback");
            btn.disabled = true;
            btn.innerText = "Processing Booking...";

            try {
                const formData = new FormData(bookingForm);
                const response = await fetch("book_worker.php", {
                    method: "POST",
                    body: formData
                });
                const result = await response.json();

                if (result.require_login) {
                    window.location.href = "login.php";
                    return;
                }

                feedback.style.display = "block";
                if (result.success) {
                    feedback.className = "booking-feedback success";
                    feedback.innerText = result.message;
                    setTimeout(() => {
                        window.location.href = "customer_dashboard.php";
                    }, 1200);
                } else {
                    feedback.className = "booking-feedback error";
                    feedback.innerText = result.message;
                }
            } catch (err) {
                feedback.style.display = "block";
                feedback.className = "booking-feedback error";
                feedback.innerText = "Network error. Make sure XAMPP Apache & MySQL are running.";
            } finally {
                btn.disabled = false;
                btn.innerText = "Confirm Booking";
            }
        });
    }
});