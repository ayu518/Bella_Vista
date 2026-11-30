
<?php
require_once "db.php";

$isCustomerLoggedIn = isset($_SESSION['customer_id']);

$result = $conn->query("SELECT * FROM restaurant_tables ORDER BY FIELD(table_type, 'Standard', 'Family', 'VIP'), table_name");
if (!$result) die("Table error: " . $conn->error);

$tables = $byName = [];
while ($row = $result->fetch_assoc()) {
    $tables[] = $row;
    $byName[$row['table_name']] = $row;
}

$locations = [
    'S1' => 'Window Side - Upper Left', 'S2' => 'Window Side - Upper Center',
    'S3' => 'Window Side - Lower Left', 'S4' => 'Window Side - Lower Center',
    'F1' => 'Center Dining Area - Left', 'F2' => 'Center Dining Area - Middle',
    'F3' => 'Center Dining Area - Right', 'VIP Room 1' => 'Private Dining Area - Upper Room',
    'VIP Room 2' => 'Private Dining Area - Lower Room'
];

function tableFee($type) {
    return match ($type) {
        'Standard' => 'No reservation fee',
        'Family' => '₱500 consumable reservation fee',
        'VIP' => '₱2,500 consumable reservation fee',
        default => 'Please inquire about the reservation fee'
    };
}

function showTable($data, $name, $locations) {
    if (!isset($data[$name])) {
        echo '<div class="missing-table">Table not configured</div>';
        return;
    }

    $t = $data[$name];
    $icon = $t['table_type'] === 'VIP' ? '♛' : ($t['table_type'] === 'Family' ? '♧' : '♜');
    $location = $locations[$name] ?? 'Dining Area';

    echo '<button class="floor-table" type="button" onclick="showDetails(this)"'
        . ' data-id="' . (int)$t['id'] . '"'
        . ' data-name="' . htmlspecialchars($t['table_name'], ENT_QUOTES) . '"'
        . ' data-type="' . htmlspecialchars($t['table_type'], ENT_QUOTES) . '"'
        . ' data-location="' . htmlspecialchars($location, ENT_QUOTES) . '"'
        . ' data-min="' . (int)$t['min_capacity'] . '"'
        . ' data-max="' . (int)$t['max_capacity'] . '"'
        . ' data-fee="' . htmlspecialchars(tableFee($t['table_type']), ENT_QUOTES) . '">'
        . '<span class="chair-icon">' . $icon . '</span><strong>' . htmlspecialchars($name) . '</strong>'
        . '<small>' . (int)$t['min_capacity'] . '–' . (int)$t['max_capacity'] . ' guests</small></button>';
}

$placed = array_keys($locations);
$otherTables = array_filter($tables, fn($t) => !in_array($t['table_name'], $placed, true));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Our Tables | Bella Vista Dining</title>
<link rel="stylesheet" href="assets/style.css">
<style>

/* ========================================
   1. GENERAL STYLES
======================================== */

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #faf8f3;
    color: #493a30;
    font-family: Arial, sans-serif;
}


/* ========================================
   2. NAVIGATION BAR
======================================== */

.navbar {
    position: sticky !important;
    top: 0;
    z-index: 10;
    background: #fffdf9 !important;
    border-bottom: 1px solid #eee5da !important;
    box-shadow: 0 3px 14px #493a3010;
    padding: 0 !important;
}

.nav-content {
    width: 90%;
    max-width: 1180px;
    min-height: 86px;
    margin: auto;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
}

.navbar .logo h2 {
    margin: 0;
    color: #513729;
    font: 27px Georgia, serif;
}

.navbar .logo span {
    display: block;
    margin-top: 4px;
    color: #a1846b;
    font-size: 10px;
    letter-spacing: 3px;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 22px;
    flex-wrap: wrap;
}

.nav-links a {
    color: #5e4b3e;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.nav-links a:hover {
    color: #9b7655;
}

.nav-links .staff-link {
    padding: 11px 17px;
    border: none;
    border-radius: 5px;
    background: #513729;
    color: white;
    font-family: Arial, sans-serif;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.nav-links .staff-link:hover {
    background: #684b35;
    color: white;
}


/* ========================================
   3. LOGOUT CONFIRMATION POPUP
======================================== */

.logout-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 9999;

    align-items: center;
    justify-content: center;

    padding: 20px;
    background: rgba(35, 25, 19, 0.55);
}

.logout-modal.show {
    display: flex;
}

.logout-box {
    width: 100%;
    max-width: 400px;
    padding: 32px;

    text-align: center;
    background: #fffdf9;
    border: 1px solid #eee4d8;
    border-radius: 14px;
    box-shadow: 0 15px 45px rgba(0, 0, 0, 0.2);
}

.logout-box h2 {
    margin: 0 0 12px;
    color: #513729;
    font: normal 27px Georgia, serif;
}

.logout-box p {
    margin: 0 0 24px;
    color: #806c5b;
    font-size: 13px;
    line-height: 1.7;
}

.logout-buttons {
    display: flex;
    justify-content: center;
    gap: 12px;
}

.logout-buttons button,
.logout-buttons a {
    flex: 1;
    padding: 12px 10px;
    border: none;
    border-radius: 6px;

    font-family: Arial, sans-serif;
    font-size: 12px;
    font-weight: bold;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
}

.cancel-logout {
    background: #eee7df;
    color: #604832;
}

.cancel-logout:hover {
    background: #e3d8ca;
}

.confirm-logout {
    background: #513729;
    color: white;
}

.confirm-logout:hover {
    background: #684b35;
}

@media (max-width: 430px) {
    .logout-box {
        padding: 25px 20px;
    }

    .logout-buttons {
        flex-direction: column;
    }
}


/* ========================================
   4. MAIN SECTION AND PAGE HEADING
======================================== */

.section {
    padding: 58px 0 80px;
}

.container {
    width: 90%;
    max-width: 1180px;
    margin: auto;
}

.heading {
    text-align: center;
    margin: 0 auto 38px;
}

.heading small {
    color: #9b795b;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 4px;
}

.heading h1 {
    margin: 12px 0;
    color: #513729;
    font: normal 42px Georgia, serif;
}

.heading p {
    margin: 0;
    color: #806c5b;
    font-size: 14px;
    line-height: 1.7;
}


/* ========================================
   5. FLOOR PLAN LAYOUT
======================================== */

.floor-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.8fr) minmax(260px, .8fr);
    gap: 22px;
    align-items: stretch;
}

.floorplan {
    padding: 22px;
    background: #eee7dc;
    border: 1px solid #dfd2c1;
    border-radius: 18px;
    box-shadow: 0 12px 32px #493a3010;
}

.floor-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.floor-top strong {
    font: normal 20px Georgia, serif;
    color: #513729;
}

.floor-top span {
    color: #8a7867;
    font-size: 10px;
    letter-spacing: 2px;
}

.garden {
    padding: 13px;
    margin-bottom: 16px;
    text-align: center;
    border-radius: 10px;
    background: #dce2d1;
    color: #536448;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 2px;
}

.floor-main {
    display: grid;
    grid-template-columns: 1fr 1.15fr .9fr;
    gap: 12px;
    min-height: 330px;
}


/* ========================================
   6. DINING AREAS
======================================== */

.area {
    min-width: 0;
    padding: 14px 10px;
    background: #faf8f3;
    border: 1px solid #e3d8ca;
    border-radius: 12px;
}

.area h3 {
    margin: 0 0 16px;
    text-align: center;
    color: #6c513c;
    font: normal 16px Georgia, serif;
}

.area small {
    display: block;
    text-align: center;
    color: #a18c78;
    font-size: 9px;
    letter-spacing: 1.5px;
    margin-top: -9px;
    margin-bottom: 15px;
}


/* ========================================
   7. TABLE ARRANGEMENTS
======================================== */

.standard-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 9px;
    align-content: center;
}

.family-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 7px;
    align-content: center;
}

.vip-grid {
    display: grid;
    gap: 14px;
    align-content: center;
}


/* ========================================
   8. TABLE BUTTONS
======================================== */

.floor-table {
    width: 100%;
    min-width: 0;
    min-height: 104px;
    padding: 10px 4px;

    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 5px;

    border: 1px solid #cbb69d;
    border-radius: 12px;
    background: linear-gradient(145deg, #fffdf9, #e8ddce);
    color: #604832;

    cursor: pointer;
    box-shadow: 0 4px 9px #493a3010;
    transition: .2s;
}

.floor-table:hover {
    transform: translateY(-3px);
    border-color: #9c7958;
    box-shadow: 0 8px 16px #493a3020;
}

.floor-table.selected {
    outline: 3px solid #a88b68;
    outline-offset: 2px;
    background: #e8ddce;
}

.chair-icon {
    font-size: 23px;
    color: #927353;
}

.floor-table strong {
    font-size: 12px;
}

.floor-table small {
    font-size: 9px;
    color: #897663;
    letter-spacing: 0;
}

.family-grid .floor-table {
    min-height: 100px;
}

.family-grid .floor-table strong {
    font-size: 10px;
}

.vip-grid .floor-table {
    min-height: 135px;
    background: #e5d9c8;
    border-color: #bba58a;
}

.vip-grid .chair-icon {
    font-size: 25px;
}

.missing-table {
    padding: 15px 5px;
    text-align: center;
    color: #8b7968;
    border: 1px dashed #c9b9a6;
    border-radius: 9px;
    font-size: 11px;
}


/* ========================================
   9. FLOOR PLAN LABELS
======================================== */

.window-side {
    margin: 14px 0 0;
    text-align: center;
    color: #927d68;
    font-size: 9px;
    letter-spacing: 3px;
}

.entrance {
    width: 170px;
    margin: 13px auto 0;
    padding: 10px;

    text-align: center;
    border-radius: 7px;
    background: #604633;
    color: #fff8ef;

    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1.5px;
}


/* ========================================
   10. TABLE INFORMATION PANEL
======================================== */

.details {
    display: flex;
    flex-direction: column;

    padding: 26px;
    background: #fffdf9;
    border: 1px solid #eee4d8;
    border-radius: 16px;
    box-shadow: 0 10px 28px #493a300d;
}

.eyebrow {
    color: #a1846b;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 3px;
}

.details h2 {
    margin: 13px 0 18px;
    color: #513729;
    font: normal 25px Georgia, serif;
}

.empty {
    color: #806c5b;
    font-size: 13px;
    line-height: 1.9;
}

.info {
    display: none;
}

.detail {
    display: flex;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid #eee7de;
}

.detail:last-child {
    border: 0;
}

.detail-icon {
    width: 28px;
    font-size: 18px;
}

.detail strong {
    display: block;
    margin-bottom: 5px;
    color: #513729;
    font-size: 12px;
}

.detail span:last-child {
    color: #806c5b;
    font-size: 13px;
    line-height: 1.6;
}


/* ========================================
   11. RESERVATION BUTTON
======================================== */

.reserve-btn {
    display: block;
    margin-top: auto;
    padding: 14px;

    text-align: center;
    text-decoration: none;
    background: #684b35;
    color: white;

    border-radius: 7px;
    font-size: 13px;
    font-weight: bold;
    transition: .2s;
}

.reserve-btn:hover {
    background: #513729;
}


/* ========================================
   12. RESERVATION POLICIES
======================================== */

.policy {
    margin-top: 24px;
    padding: 25px 28px;
    background: #f3eee6;
    border: 1px solid #e8ded1;
    border-radius: 14px;
}

.policy h2,
.other h2 {
    margin: 0 0 14px;
    color: #513729;
    font: normal 24px Georgia, serif;
}

.policy-list {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
}

.policy-item {
    padding: 15px;
    background: #fffdf9;
    border: 1px solid #eee5da;
    border-radius: 10px;

    color: #75614f;
    font-size: 12px;
    line-height: 1.8;
}

.policy-item strong {
    display: block;
    margin-bottom: 5px;
    color: #513729;
    font-size: 13px;
}


/* ========================================
   13. ADDITIONAL SEATING
======================================== */

.other {
    margin-top: 38px;
}

.other > p {
    color: #806c5b;
    font-size: 13px;
}

.other-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px;
    margin-top: 18px;
}

.other-card {
    padding: 19px;
    background: #fffdf9;
    border: 1px solid #eee4d8;
    border-radius: 12px;
}

.other-card h3 {
    margin: 0 0 9px;
    color: #513729;
    font: normal 19px Georgia, serif;
}

.other-card p {
    color: #806c5b;
    font-size: 12px;
}

.other-card button {
    padding: 10px 14px;
    border: 0;
    border-radius: 6px;
    background: #684b35;
    color: white;
    cursor: pointer;
}


/* ========================================
   14. FOOTER
======================================== */

.footer {
    padding: 32px 0;
    background: #30231c;
    color: #e8ddd1;
}

.footer-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.footer .logo h2 {
    margin: 0;
    font: 25px Georgia, serif;
}

.footer .logo span {
    display: block;
    margin-top: 5px;
    color: #c1a68c;
    font-size: 10px;
    letter-spacing: 3px;
}

.footer p {
    color: #d0c0b1;
    font-size: 12px;
    line-height: 1.8;
    text-align: right;
}


/* ========================================
   15. TABLET RESPONSIVE DESIGN
======================================== */

@media (max-width: 900px) {

    .floor-layout {
        grid-template-columns: 1fr;
    }

    .details {
        min-height: 300px;
    }

    .nav-content {
        padding: 15px 0;
        flex-direction: column;
    }

    .nav-links {
        justify-content: center;
    }

    .policy-list {
        grid-template-columns: 1fr;
    }
}


/* ========================================
   16. MOBILE RESPONSIVE DESIGN
======================================== */

@media (max-width: 600px) {

    .section {
        padding: 40px 0 55px;
    }

    .heading h1 {
        font-size: 34px;
    }

    .floorplan {
        padding: 14px;
    }

    .floor-main {
        grid-template-columns: 1fr;
    }

    .area {
        padding: 15px;
    }

    .standard-grid {
        gap: 12px;
    }

    .family-grid {
        grid-template-columns: repeat(3, 1fr);
    }

    .vip-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .vip-grid .floor-table {
        min-height: 105px;
    }

    .floor-top {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer p {
        text-align: left;
    }
}


/* ========================================
   17. SMALL MOBILE SCREENS
======================================== */

@media (max-width: 430px) {

    .nav-links {
        gap: 12px;
    }

    .nav-links a {
        font-size: 11px;
    }

    .family-grid .floor-table {
        min-height: 85px;
    }

    .floor-table {
        min-height: 90px;
    }

    .family-grid .floor-table strong {
        font-size: 9px;
    }
}
</style>
</head>
<body>

<nav class="navbar">
    <div class="nav-content">
        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <div class="nav-links">
            <a href="landing.php">Home</a>
            <a href="about.php">About Us</a>
            <a href="menu.php">Menu</a>
            <a href="reservation.php">Reserve</a>
            <a href="tables.php">Our Tables</a>

            <?php if ($isCustomerLoggedIn): ?>
                <a href="my_reservations.php">My Reservations</a>
                <button type="button" class="staff-link" id="logoutButton">Log Out</button>
            <?php else: ?>
                <a href="customer/customer_login.php" class="staff-link">Sign In</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<section class="section">
    <div class="container">

        <header class="heading">
            <small>EXPLORE OUR SPACE</small>
            <h1>Find Your Perfect Table</h1>
            <p>
                Explore our dining spaces and select a table to view its details.<br>
                Choose your preferred date and time when making a reservation.
            </p>
        </header>

        <div class="floor-layout">

            <div class="floorplan">

                <div class="floor-top">
                    <strong>Bella Vista · Dining Floor</strong>
                    <span>SAMPLE FLOOR PLAN</span>
                </div>

                <div class="garden">✦ &nbsp; GARDEN TERRACE &nbsp; ✦</div>

                <div class="floor-main">

                    <section class="area">
                        <h3>Standard Dining</h3>
                        <small>WINDOW SEATING</small>

                        <div class="standard-grid">
                            <?php foreach (['S1','S2','S3','S4'] as $name) showTable($byName, $name, $locations); ?>
                        </div>
                    </section>

                    <section class="area">
                        <h3>Family Dining</h3>
                        <small>SHARED TABLES</small>

                        <div class="family-grid">
                            <?php foreach (['F1','F2','F3'] as $name) showTable($byName, $name, $locations); ?>
                        </div>
                    </section>

                    <section class="area">
                        <h3>Private Dining</h3>
                        <small>EXCLUSIVE ROOMS</small>

                        <div class="vip-grid">
                            <?php foreach (['VIP Room 1','VIP Room 2'] as $name) showTable($byName, $name, $locations); ?>
                        </div>
                    </section>

                </div>

                <div class="window-side">WINDOW SIDE</div>
                <div class="entrance">↓ &nbsp; MAIN ENTRANCE</div>

            </div>

            <aside class="details">

                <span class="eyebrow">TABLE INFORMATION</span>
                <h2 id="detailName">Choose a Table</h2>

                <div class="empty" id="emptyDetails">
                    Select any table on the floor plan to see its location, guest capacity, and reservation fee.
                </div>

                <div class="info" id="tableInformation">

                    <div class="detail">
                        <span class="detail-icon">⌖</span>
                        <div>
                            <strong>Location</strong>
                            <span id="detailLocation"></span>
                        </div>
                    </div>

                    <div class="detail">
                        <span class="detail-icon">♟</span>
                        <div>
                            <strong>Guest Capacity</strong>
                            <span id="detailCapacity"></span>
                        </div>
                    </div>

                    <div class="detail">
                        <span class="detail-icon">₱</span>
                        <div>
                            <strong>Reservation Fee</strong>
                            <span id="detailFee"></span>
                        </div>
                    </div>

                    <div class="detail">
                        <span class="detail-icon">i</span>
                        <div>
                            <strong>Additional Policy</strong>
                            <span id="detailPolicy"></span>
                        </div>
                    </div>

                </div>

                <a href="#" id="reservationLink" class="reserve-btn" style="display:none">
                    Make a Reservation&nbsp; →
                </a>

            </aside>

        </div>

        <section class="policy">
            <h2>Reservation Policies</h2>

            <div class="policy-list">

                <div class="policy-item">
                    <strong>Standard Tables · S1–S4</strong>
                    No reservation fee. A minimum food order of ₱1,000 is required upon seating.
                </div>

                <div class="policy-item">
                    <strong>Family Tables · F1–F3</strong>
                    ₱500 consumable reservation fee, applied toward the final food bill.
                </div>

                <div class="policy-item">
                    <strong>VIP Rooms</strong>
                    ₱2,500 consumable reservation fee, plus ₱300 for each guest above 15, up to 20 guests.
                </div>

            </div>
        </section>

        <?php if ($otherTables): ?>
            <section class="other">

                <h2>Additional Seating</h2>
                <p>
                    These tables are registered in the system but are not positioned on the sample floor plan.
                </p>

                <div class="other-list">

                    <?php foreach ($otherTables as $t): ?>

                        <article class="other-card">

                            <h3><?= htmlspecialchars($t['table_name']) ?></h3>

                            <p>
                                <?= htmlspecialchars($t['table_type']) ?>
                                · <?= (int)$t['min_capacity'] ?>–<?= (int)$t['max_capacity'] ?> guests
                            </p>

                            <button
                                type="button"
                                onclick="showDetails(this)"
                                data-id="<?= (int)$t['id'] ?>"
                                data-name="<?= htmlspecialchars($t['table_name'], ENT_QUOTES) ?>"
                                data-type="<?= htmlspecialchars($t['table_type'], ENT_QUOTES) ?>"
                                data-location="Additional seating area"
                                data-min="<?= (int)$t['min_capacity'] ?>"
                                data-max="<?= (int)$t['max_capacity'] ?>"
                                data-fee="<?= htmlspecialchars(tableFee($t['table_type']), ENT_QUOTES) ?>"
                            >
                                View Details
                            </button>

                        </article>

                    <?php endforeach; ?>

                </div>
            </section>
        <?php endif; ?>

    </div>
</section>

<footer class="footer">
    <div class="container footer-content">

        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM<br>
            © 2026 Bella Vista Dining
        </p>

    </div>
</footer>

<?php if ($isCustomerLoggedIn): ?>
<div class="logout-modal" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">

    <div class="logout-box">

        <h2 id="logoutTitle">Log Out?</h2>

        <p>
            Are you sure you want to log out of your Bella Vista account?
        </p>

        <div class="logout-buttons">

            <button type="button" class="cancel-logout" id="cancelLogout">
                Cancel
            </button>

            <a href="customer_logout.php" class="confirm-logout">
                Yes, Log Out
            </a>

        </div>

    </div>

</div>
<?php endif; ?>

<script>
function showDetails(table) {

    document.querySelectorAll('.floor-table').forEach(item => {
        item.classList.remove('selected');
    });

    if (table.classList.contains('floor-table')) {
        table.classList.add('selected');
    }

    const d = table.dataset;

    document.getElementById('detailName').textContent = d.name + ' · ' + d.type;
    document.getElementById('emptyDetails').style.display = 'none';
    document.getElementById('tableInformation').style.display = 'block';

    document.getElementById('detailLocation').textContent = d.location;
    document.getElementById('detailCapacity').textContent = d.min + '–' + d.max + ' guests';
    document.getElementById('detailFee').textContent = d.fee;

    let policy = 'Please check the reservation terms before confirming.';

    if (d.type === 'Standard') {
        policy = 'Minimum food order of ₱1,000 upon seating.';
    }

    if (d.type === 'Family') {
        policy = 'The ₱500 reservation fee is consumable toward your food bill.';
    }

    if (d.type === 'VIP') {
        policy = '₱2,500 consumable fee, plus ₱300 per guest above 15 (maximum 20 guests).';
    }

    document.getElementById('detailPolicy').textContent = policy;

    const link = document.getElementById('reservationLink');

    link.href = 'reservation.php?table_id=' + encodeURIComponent(d.id);
    link.style.display = 'block';

    if (window.innerWidth <= 900) {
        document.querySelector('.details').scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });
    }
}


/* ========================================
   LOGOUT POPUP
======================================== */

const logoutButton = document.getElementById('logoutButton');
const logoutModal = document.getElementById('logoutModal');
const cancelLogout = document.getElementById('cancelLogout');

if (logoutButton && logoutModal && cancelLogout) {

    logoutButton.addEventListener('click', function () {
        logoutModal.classList.add('show');
    });

    cancelLogout.addEventListener('click', function () {
        logoutModal.classList.remove('show');
    });

    logoutModal.addEventListener('click', function (event) {
        if (event.target === logoutModal) {
            logoutModal.classList.remove('show');
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            logoutModal.classList.remove('show');
        }
    });

}
</script>

</body>
</html>
