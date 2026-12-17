<?php
session_start();
require_once "db.php";

$isCustomerLoggedIn = isset($_SESSION["customer_id"]);
$customerName = $isCustomerLoggedIn ? htmlspecialchars($_SESSION["customer_name"]) : "";

$workers = [];
$sql = "SELECT worker_id, full_name, category, city, rate, rate_unit, experience_years, rating, jobs_completed, is_online, profile_photo, kyc_status
        FROM workers
        WHERE is_online = 1 AND kyc_status = 'Verified'
        ORDER BY rating DESC, jobs_completed DESC";
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $workers[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KaamConnect — Instant Labour & Skilled Workforce Booking</title>
    <link rel="stylesheet" href="style.css?v=4">
</head>
<body>

    <header class="navbar">
        <a href="index.php" class="logo">Kaam<span>Connect.</span></a>

        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="#services">Services</a>
            <a href="#worker-results">Find Workers</a>
            <a href="worker_register.php" class="partner-link">Become a Partner</a>

            <?php if ($isCustomerLoggedIn): ?>
                <a href="customer_dashboard.php" class="nav-btn">Dashboard (<?php echo $customerName; ?>)</a>
                <a href="logout.php" class="nav-logout">Logout</a>
            <?php else: ?>
                <a href="login.php" class="nav-btn">Login / Sign Up</a>
            <?php endif; ?>
        </nav>
    </header>

    <section class="hero">
        <div class="hero-content">
            <span class="tagline">YOUR CITY. YOUR WORKFORCE.</span>

            <h1>
                Every Job Needs
                <span>The Right Person.</span>
            </h1>

            <p>
                Book KYC-verified construction workers, chefs, electricians, plumbers, and event teams in minutes—or ask our AI Job Matcher.
            </p>

            <div class="hero-search-box">
                <select id="searchCity" aria-label="Select City">
                    <option value="">All Cities</option>
                    <option value="Indore" selected>📍 Indore</option>
                    <option value="Bhopal">📍 Bhopal</option>
                    <option value="Ujjain">📍 Ujjain</option>
                    <option value="Dewas">📍 Dewas</option>
                </select>

                <select id="searchCategory" aria-label="Select Category">
                    <option value="">All Services</option>
                    <option value="Labour Workers">Labour Workers</option>
                    <option value="Chef & Cook">Chef & Cook</option>
                    <option value="Waiters">Waiters</option>
                    <option value="Housekeeping">Housekeeping</option>
                    <option value="Electricians">Electricians</option>
                    <option value="Plumbers">Plumbers</option>
                    <option value="Painters">Painters</option>
                    <option value="Contractors">Contractors</option>
                </select>

                <input type="text" id="searchText" placeholder="Try: 'electrician in indore under 500'">

                <button type="button" onclick="searchWorkers()">AI Search</button>
            </div>

            <div class="hero-stats">
                <div><strong>500+</strong><span>KYC Verified Workers</span></div>
                <div><strong>4.8 ★</strong><span>Average Rating</span></div>
                <div><strong>30 Min</strong><span>Fast Dispatch</span></div>
            </div>
        </div>

        <div class="hero-image">
            <img src="images/hero-banner.jpg" alt="Skilled workers" onerror="this.style.display='none'">
        </div>
    </section>

    <section class="section" id="services">
        <div class="section-header">
            <div>
                <h2>Explore Our Services</h2>
                <p class="section-sub">Tap a category to filter available professionals near you.</p>
            </div>
            <button type="button" class="reset-filter-btn" onclick="resetFilters()">Show All Workers</button>
        </div>

        <div class="services">
            <div class="service-card" onclick="filterByCategory('Labour Workers')">
                <img src="images/labour.jpg" alt="Labour workers">
                <div class="service-info">
                    <h3>Labour Workers</h3>
                    <p>Skilled construction & site helpers.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Chef & Cook')">
                <img src="images/chef.jpg" alt="Professional chef">
                <div class="service-info">
                    <h3>Chef & Cook</h3>
                    <p>Home cooks & event catering chefs.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Waiters')">
                <img src="images/waiter.jpg" alt="Waiters">
                <div class="service-info">
                    <h3>Waiters</h3>
                    <p>Trained servers for parties & weddings.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Housekeeping')">
                <img src="images/housekeeping.jpg" alt="Housekeeping">
                <div class="service-info">
                    <h3>Housekeeping</h3>
                    <p>Trusted home & office cleaning staff.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Electricians')">
                <img src="images/electrician.jpg" alt="Electricians">
                <div class="service-info">
                    <h3>Electricians</h3>
                    <p>Wiring, panel & appliance repairs.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Plumbers')">
                <img src="images/plumber.jpg" alt="Plumbers">
                <div class="service-info">
                    <h3>Plumbers</h3>
                    <p>Pipe fitting, leakages & bathroom work.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Painters')">
                <img src="images/painter.jpg" alt="Painters">
                <div class="service-info">
                    <h3>Painters</h3>
                    <p>Interior & exterior wall painting.</p>
                </div>
            </div>
            <div class="service-card" onclick="filterByCategory('Contractors')">
                <img src="images/contractor.jpg" alt="Contractors">
                <div class="service-info">
                    <h3>Contractors</h3>
                    <p>Full renovation & building supervision.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="section workers-section" id="worker-results">
        <div id="aiRecommendBar" class="ai-recommend-bar" style="display:none;">
            <div class="ai-badge">⚡ AI TOP MATCH</div>
            <div id="aiRecommendContent" class="ai-recommend-content"></div>
        </div>

        <div class="section-header">
            <div>
                <h2>Available Professionals Near You</h2>
                <p class="section-sub" id="resultSummary">Showing KYC-verified partners ready for booking</p>
            </div>
        </div>

        <div class="worker-grid">
            <?php foreach ($workers as $w):
                $initials = strtoupper(substr($w["full_name"], 0, 1));
                $hasPhoto = !empty($w["profile_photo"]) && file_exists(__DIR__ . "/" . $w["profile_photo"]);
            ?>
            <div class="worker-card"
                 data-category="<?php echo htmlspecialchars($w["category"]); ?>"
                 data-city="<?php echo htmlspecialchars($w["city"]); ?>"
                 data-rate="<?php echo (int)$w["rate"]; ?>">

                <div class="worker-card-top">
                    <?php if ($hasPhoto): ?>
                        <img src="<?php echo htmlspecialchars($w["profile_photo"]); ?>" alt="Partner photo" style="width:54px;height:54px;border-radius:14px;object-fit:cover;">
                    <?php else: ?>
                        <div class="worker-avatar"><?php echo $initials; ?></div>
                    <?php endif; ?>

                    <div class="worker-badges">
                        <span class="status-pill"><span class="dot"></span> Online</span>
                        <span class="rating-pill">★ <?php echo htmlspecialchars($w["rating"]); ?></span>
                    </div>
                </div>

                <div class="worker-card-body">
                    <div class="verified-tag">🛡️ KYC Verified • <?php echo (int)$w["experience_years"]; ?> Yrs Exp</div>
                    <h3><?php echo htmlspecialchars($w["full_name"]); ?></h3>
                    <p class="worker-role"><?php echo htmlspecialchars($w["category"]); ?></p>

                    <div class="worker-meta">
                        <span>📍 <?php echo htmlspecialchars($w["city"]); ?></span>
                        <span>• <?php echo (int)$w["jobs_completed"]; ?> jobs done</span>
                    </div>

                    <div class="worker-card-footer">
                        <div class="price-tag">
                            <strong>₹<?php echo (int)$w["rate"]; ?></strong>
                            <span>/ <?php echo htmlspecialchars($w["rate_unit"]); ?></span>
                        </div>

                        <button type="button" class="book-btn"
                            onclick="openBooking(
                                <?php echo (int)$w['worker_id']; ?>,
                                '<?php echo htmlspecialchars(addslashes($w['full_name'])); ?>',
                                '<?php echo htmlspecialchars(addslashes($w['category'])); ?>',
                                <?php echo (int)$w['rate']; ?>,
                                '<?php echo htmlspecialchars(addslashes($w['rate_unit'])); ?>'
                            )">
                            Book Now
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div id="noResults" class="no-results" style="display:none;">
            <h3>No workers matched your filter</h3>
            <p>Try switching to "All Cities" or clearing your search text.</p>
            <button type="button" class="reset-filter-btn" onclick="resetFilters()">Reset Filters</button>
        </div>
    </section>

    <section class="how-it-works">
        <h2>How KaamConnect Works</h2>
        <div class="steps-grid">
            <div class="step-card">
                <div class="step-num">1</div>
                <h3>Choose Single or Team</h3>
                <p>Book 1 expert or an entire team of workers with transparent upfront pricing.</p>
            </div>
            <div class="step-card">
                <div class="step-num">2</div>
                <h3>Pay via UPI or Cash</h3>
                <p>Apply promo codes like KAAM100 and pay online via UPI or after job completion.</p>
            </div>
            <div class="step-card">
                <div class="step-num">3</div>
                <h3>Verify PIN & Track Live</h3>
                <p>Share your 4-digit start PIN on arrival and get instant SMS confirmation alerts.</p>
            </div>
        </div>
    </section>

    <footer class="site-footer">
        <div class="footer-grid">
            <div>
                <div class="footer-logo">Kaam<span>Connect.</span></div>
                <p>Connecting households, events, and construction sites with KYC-verified local professionals.</p>
            </div>
            <div>
                <h4>Quick Links</h4>
                <a href="index.php">Home</a>
                <a href="#services">Services</a>
                <a href="login.php">Customer Login</a>
                <a href="worker_register.php">Become a Worker</a>
                <a href="worker_login.php">Partner Login</a>
                <a href="admin_dashboard.php">Admin Operations</a>
            </div>
            <div>
                <h4>Active Cities</h4>
                <p>Indore • Bhopal • Ujjain • Dewas</p>
                <p style="margin-top:8px;">Support: help@kaamconnect.in</p>
            </div>
        </div>
        <div class="footer-bottom">© 2026 KaamConnect. All Rights Reserved.</div>
    </footer>

    <!-- Smart Booking & Payment Modal -->
    <div id="bookingModal" class="booking-modal">
        <div class="booking-content">
            <button type="button" class="close-btn" onclick="closeBooking()">×</button>

            <h2>Confirm Your Booking</h2>
            <p>Instant dispatch request with transparent pricing.</p>

            <div class="selected-worker">
                <div>
                    <h3 id="selectedName">Worker Name</h3>
                    <p id="selectedCategory" style="margin:2px 0 0;">Category</p>
                </div>
                <div style="text-align:right;">
                    <h3 id="selectedPrice" style="color:#16834a;">₹0</h3>
                    <small id="selectedUnit" style="color:#647168;">per day</small>
                </div>
            </div>

            <div id="bookingFeedback" class="booking-feedback" style="display:none;"></div>

            <form id="bookingForm">
                <input type="hidden" id="workerId" name="worker_id">

                <div class="form-row">
                    <div>
                        <label>Your Name</label>
                        <input type="text" name="customer_name" value="<?php echo $customerName; ?>" placeholder="Full name" required>
                    </div>
                    <div>
                        <label>Phone Number</label>
                        <input type="tel" name="customer_phone" placeholder="10-digit mobile" pattern="[0-9]{10}" maxlength="10" required>
                    </div>
                </div>

                <div class="form-row">
                    <div>
                        <label>Date</label>
                        <input type="date" id="bookingDate" name="booking_date" onchange="updateTotalFare()" required>
                    </div>
                    <div>
                        <label>Start Time</label>
                        <input type="time" name="booking_time" required>
                    </div>
                </div>

                <div class="form-row">
                    <div>
                        <label id="durationLabel">Duration (Days / Hours)</label>
                        <input type="number" id="bookingDuration" name="duration" min="1" max="30" value="1" oninput="updateTotalFare()" required>
                    </div>
                    <div>
                        <label>Number of Workers</label>
                        <input type="number" id="workersCount" name="workers_count" min="1" max="20" value="1" oninput="updateTotalFare()" required>
                    </div>
                </div>

                <div>
                    <label>Complete Work Address</label>
                    <textarea name="work_address" placeholder="House/Flat no., Street, Landmark, City" required></textarea>
                </div>

                <div class="form-row">
                    <div>
                        <label>Promo Code (Try: KAAM100)</label>
                        <div style="display:flex;gap:6px;">
                            <input type="text" id="couponCode" name="coupon_code" placeholder="KAAM100" style="text-transform:uppercase;">
                            <button type="button" onclick="updateTotalFare()" style="padding:0 14px;background:#16834a;color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Apply</button>
                        </div>
                        <small id="couponMessage" style="color:#16834a;font-weight:600;display:block;margin-top:4px;"></small>
                    </div>
                    <div>
                        <label>Payment Mode</label>
                        <select id="paymentMethodSelect" name="payment_method" onchange="toggleUpiBox()" style="padding:11px 12px;border:1px solid #d5e0d8;border-radius:8px;font-size:14px;width:100%;background:#fff;">
                            <option value="Cash After Work">💵 Cash After Work</option>
                            <option value="UPI / Razorpay">⚡ Pay Online (UPI / QR)</option>
                        </select>
                    </div>
                </div>

                <!-- Simulated UPI / Razorpay Instant Checkout Box -->
                <div id="upiCheckoutBox" style="display:none;background:#eff6ff;border:1px solid #bfdbfe;padding:12px;border-radius:10px;text-align:center;">
                    <strong style="color:#1d4ed8;font-size:13.5px;">⚡ Instant UPI Checkout (kaamconnect@upi)</strong>
                    <p style="font-size:12px;color:#475569;margin:4px 0 0;">Click Confirm Booking below to authorize instant UPI payment and generate your Transaction ID.</p>
                </div>

                <div class="fare-breakdown">
                    <div class="fare-row">
                        <span>Base Service Fare</span>
                        <span id="baseFareDisplay">₹0</span>
                    </div>
                    <div class="fare-row">
                        <span id="surgeReasonDisplay">Demand Rate</span>
                        <span id="surgeBadge">1.0x</span>
                    </div>
                    <div class="fare-row">
                        <span>Platform & Safety Fee</span>
                        <span id="platformFeeDisplay">₹29</span>
                    </div>
                    <div class="fare-row" id="discountRow" style="display:none;color:#15803d;font-weight:600;">
                        <span>Promo Discount</span>
                        <span id="discountDisplay">-₹0</span>
                    </div>
                    <div class="fare-row total">
                        <span>Total Payable</span>
                        <strong id="totalFareDisplay">₹0</strong>
                    </div>
                </div>

                <button type="submit" id="submitBookingBtn" class="submit-booking">
                    Confirm Booking
                </button>
            </form>
        </div>
    </div>

    <script src="script.js?v=4"></script>
</body>
</html>