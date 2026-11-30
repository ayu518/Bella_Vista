<?php
date_default_timezone_set('Asia/Manila');
require_once "db.php";

if (!isset($_SESSION["customer_id"])) {
    header("Location: customer_login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function peso($amount) {
    return '₱' . number_format((float)$amount, 2);
}

$customerId = (int)$_SESSION["customer_id"];
$customerName = $_SESSION["customer_name"] ?? "Customer";
$timezone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $timezone);

if (empty($_SESSION["cancel_token"])) {
    $_SESSION["cancel_token"] = bin2hex(random_bytes(32));
}

$notice = "";
$noticeType = "success";

// =====================================
// HANDLE RESERVATION CANCELLATION
// =====================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_reservation"])) {
    $reservationId = (int)($_POST["reservation_id"] ?? 0);
    $submittedToken = $_POST["cancel_token"] ?? "";

    if (!hash_equals($_SESSION["cancel_token"], $submittedToken)) {
        $notice = "Invalid request. Please refresh the page and try again.";
        $noticeType = "error";
    } else {
        try {
            $conn->begin_transaction();

            $checkSql = "SELECT
                            r.id, r.reservation_date, r.reservation_time,
                            r.reservation_fee, r.reservation_fee_paid_amount,
                            r.status, t.table_type
                         FROM reservations r
                         LEFT JOIN restaurant_tables t ON r.table_id = t.id
                         WHERE r.id = ? AND r.user_id = ?
                         LIMIT 1 FOR UPDATE";

            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("ii", $reservationId, $customerId);
            $checkStmt->execute();
            $reservation = $checkStmt->get_result()->fetch_assoc();
            $checkStmt->close();

            if (!$reservation) {
                $conn->rollback();
                $notice = "Reservation not found.";
                $noticeType = "error";
            } elseif (!in_array($reservation["status"], ["Pending", "Confirmed"], true)) {
                $conn->rollback();
                $notice = "This reservation can no longer be cancelled.";
                $noticeType = "error";
            } else {
                $reservationDateTime = new DateTimeImmutable(
                    $reservation["reservation_date"] . " " . $reservation["reservation_time"],
                    $timezone
                );

                if ($reservationDateTime <= $now) {
                    $conn->rollback();
                    $notice = "This reservation has already passed and can no longer be cancelled.";
                    $noticeType = "error";
                } else {
                    $secondsUntilReservation = $reservationDateTime->getTimestamp() - $now->getTimestamp();
                    $within24Hours = $secondsUntilReservation <= 86400;

                    $orderSql = "SELECT
                                    id, total_amount, amount_paid,
                                    reservation_fee_credit, food_refund_amount,
                                    food_refund_status
                                 FROM orders
                                 WHERE reservation_id = ?
                                   AND order_type = 'Dine-in'
                                 ORDER BY id DESC
                                 LIMIT 1 FOR UPDATE";

                    $orderStmt = $conn->prepare($orderSql);
                    $orderStmt->bind_param("i", $reservationId);
                    $orderStmt->execute();
                    $order = $orderStmt->get_result()->fetch_assoc();
                    $orderStmt->close();

                    $foodAmountPaid = 0;
                    $refundAmount = 0;
                    $refundStatus = "Not Applicable";

                    if ($order) {
                        $amountPaid = (float)$order["amount_paid"];
                        $feeCredit = (float)$order["reservation_fee_credit"];
                        $foodTotal = (float)$order["total_amount"];

                        $foodAmountPaid = max(0, $amountPaid - $feeCredit);
                        $foodAmountPaid = min($foodAmountPaid, $foodTotal);

                        if ($foodAmountPaid > 0) {
                            if ($within24Hours) {
                                $refundAmount = $foodAmountPaid;
                                $refundStatus = "Pending";
                            } else {
                                $refundAmount = 0;
                                $refundStatus = "Not Eligible";
                            }
                        }
                    }

                    $reservationFee = (float)$reservation["reservation_fee"];
                    $reservationFeePaid = (float)$reservation["reservation_fee_paid_amount"];

                    if ($reservationFee <= 0) {
                        $feeStatus = "No Fee";
                    } elseif ($reservationFeePaid > 0) {
                        $feeStatus = "Non-Refundable";
                    } else {
                        $feeStatus = "Unpaid - Non-Refundable";
                    }

                    if ($order) {
                        $refundUpdateSql = "UPDATE orders
                                            SET food_refund_amount = ?,
                                                food_refund_status = ?
                                            WHERE id = ?";
                        $refundUpdateStmt = $conn->prepare($refundUpdateSql);
                        $orderId = (int)$order["id"];
                        $refundUpdateStmt->bind_param("dsi", $refundAmount, $refundStatus, $orderId);
                        $refundUpdateStmt->execute();
                        $refundUpdateStmt->close();
                    }

                    $updateSql = "UPDATE reservations
                                  SET status = 'Cancelled',
                                      cancellation_fee_status = ?
                                  WHERE id = ?
                                    AND user_id = ?
                                    AND status IN ('Pending', 'Confirmed')";

                    $updateStmt = $conn->prepare($updateSql);
                    $updateStmt->bind_param("sii", $feeStatus, $reservationId, $customerId);
                    $updateStmt->execute();

                    if ($updateStmt->affected_rows > 0) {
                        $conn->commit();

                        if ($refundStatus === "Pending") {
                            $notice = "Your reservation has been cancelled. Your food payment of "
                                . peso($refundAmount)
                                . " is eligible for a refund and has been submitted for staff processing. Your reservation fee is non-refundable.";
                        } elseif ($refundStatus === "Not Eligible") {
                            $notice = "Your reservation has been cancelled. Your food payment was not eligible for a refund under the 24-hour cancellation policy. Your reservation fee is also non-refundable.";
                        } elseif ($refundStatus === "Not Applicable") {
                            $notice = "Your reservation has been successfully cancelled. No food payment refund is applicable. Any reservation fee paid is non-refundable.";
                        } else {
                            $notice = "Your reservation has been successfully cancelled.";
                        }
                    } else {
                        $conn->rollback();
                        $notice = "The reservation could not be cancelled. Please refresh the page and try again.";
                        $noticeType = "error";
                    }
                    $updateStmt->close();
                }
            }
        } catch (Throwable $error) {
            $conn->rollback();
            $notice = "An error occurred while cancelling your reservation. Please check your request and try again.";
            $noticeType = "error";
        }
    }
}

// =====================================
// GET CUSTOMER RESERVATIONS
// =====================================
$sql = "SELECT
            r.id, r.customer_name, r.reservation_date, r.reservation_time,
            r.guest_count, r.reservation_fee, r.reservation_fee_paid_amount,
            r.status, r.reservation_fee_payment_status, r.booking_type,
            r.cancellation_fee_status,
            t.table_name, t.table_type,
            o.id AS order_id,
            o.total_amount AS food_total,
            o.amount_paid AS order_amount_paid,
            o.reservation_fee_credit,
            o.payment_verification_status,
            o.food_refund_amount,
            o.food_refund_status,
            o.food_refunded_at
        FROM reservations r
        LEFT JOIN restaurant_tables t ON r.table_id = t.id
        LEFT JOIN orders o ON o.id = (
            SELECT o2.id
            FROM orders o2
            WHERE o2.reservation_id = r.id
              AND o2.order_type = 'Dine-in'
            ORDER BY o2.id DESC
            LIMIT 1
        )
        WHERE r.user_id = ?
        ORDER BY r.reservation_date DESC, r.reservation_time DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $customerId);
$stmt->execute();
$result = $stmt->get_result();
$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Reservations | Bella Vista Dining</title>
<link rel="stylesheet" href="../assets/style.css">

<style>
*{box-sizing:border-box}
body{margin:0;background:#f7f5f0;color:#44362d;font-family:Arial,sans-serif;line-height:1.6}
a{text-decoration:none}
.navbar{position:sticky;top:0;z-index:100;background:#fffdf9;border-bottom:1px solid #e9e1d7}
.navbar .container{width:92%;max-width:1200px;margin:auto}
.nav-content{min-height:82px;display:flex;align-items:center;justify-content:space-between;gap:22px}
.logo h2{margin:0;color:#513729;font:normal 27px Georgia,serif}
.logo span{display:block;color:#a1846b;font-size:9px;letter-spacing:3px}
.nav-links{display:flex;align-items:center;flex-wrap:wrap;gap:20px}
.nav-links a{color:#5e4b3e;font-size:12px;font-weight:bold}
.nav-links a:hover{color:#a1846b}
.staff-link{padding:10px 16px;border:0;border-radius:5px;background:#513729;color:#fff;font-size:12px;font-weight:bold;cursor:pointer}
.staff-link:hover{background:#78543a}

.hero{padding:58px 20px;background:linear-gradient(110deg,rgba(40,27,19,.88),rgba(72,48,31,.68)),url("https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=2000&q=85") center/cover;color:#fff;text-align:center}
.hero .eyebrow{margin:0 0 9px;color:#e1c9ad;font-size:10px;letter-spacing:4px}
.hero h1{margin:0;font:normal 43px Georgia,serif}
.hero p:last-child{margin:12px 0 0;color:#f0e8df;font-size:13px}

.main{width:92%;max-width:1100px;margin:42px auto 75px}
.intro{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-bottom:25px}
.intro h2{margin:0;color:#513729;font:normal 30px Georgia,serif}
.intro p{margin:5px 0 0;color:#8b7767;font-size:13px}
.welcome{color:#8b7767;font-size:12px;white-space:nowrap}
.notice{margin:0 0 20px;padding:13px 16px;border-radius:6px;font-size:13px;line-height:1.7}
.notice.success{border:1px solid #d5e4d0;background:#eaf2e7;color:#385a35}
.notice.error{border:1px solid #e8c9c2;background:#f8e9e5;color:#8a4035}

.toolbar{display:flex;align-items:center;gap:12px;margin-bottom:18px;padding:15px;border:1px solid #e9dfd2;border-radius:8px;background:#fffdf9}
.search-wrap{position:relative;flex:1}
.search-wrap span{position:absolute;left:13px;top:9px;color:#a1846b;font-size:17px}
.toolbar input,.toolbar select{height:42px;border:1px solid #e4d8ca;border-radius:5px;background:#fff;color:#493a32;font:13px Arial,sans-serif}
.toolbar input{width:100%;padding:10px 13px 10px 38px}
.toolbar select{width:220px;padding:10px 12px}
.toolbar input:focus,.toolbar select:focus{outline:2px solid #d8c3aa;border-color:#a1846b}

.list-heading{display:flex;justify-content:space-between;align-items:center;margin:0 2px 12px}
.list-heading h3{margin:0;color:#513729;font:normal 19px Georgia,serif}
.list-heading span{color:#9a8777;font-size:11px}
.reservation-card{margin-bottom:13px;border:1px solid #e8dfd5;border-radius:8px;background:#fffdf9;box-shadow:0 3px 12px rgba(67,48,34,.035);overflow:hidden}
.reservation-card[hidden]{display:none}
.reservation-summary{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:18px 21px;cursor:pointer;list-style:none}
.reservation-summary::-webkit-details-marker{display:none}
.reservation-summary::marker{content:""}
.card-main{display:flex;align-items:center;gap:15px;min-width:0}
.date-tile{width:55px;min-width:55px;padding:7px 4px;border-radius:6px;background:#f3ece3;text-align:center}
.date-tile strong{display:block;color:#513729;font:normal 21px Georgia,serif;line-height:1.2}
.date-tile span{display:block;color:#987b62;font-size:9px;font-weight:bold;letter-spacing:1px;text-transform:uppercase}
.card-title{min-width:0}
.card-title h3{margin:0 0 3px;color:#513729;font:normal 19px Georgia,serif}
.card-title p{margin:0;color:#8b7767;font-size:11px;overflow-wrap:anywhere}
.card-side{display:flex;align-items:center;gap:13px}
.status{display:inline-block;padding:5px 11px;border-radius:20px;background:#f2e9df;color:#78543a;font-size:10px;font-weight:bold;white-space:nowrap}
.status.confirmed,.status.completed,.status.refunded{background:#e8f1e5;color:#42633d}
.status.cancelled,.status.rejected,.status.not-eligible{background:#f8e9e5;color:#8a4035}
.status.pending,.status.processing,.status.seated{background:#f9efd9;color:#87652d}
.expand-icon{color:#a1846b;font-size:18px;transition:transform .2s}
.reservation-card[open] .expand-icon{transform:rotate(180deg)}
.reservation-content{padding:0 21px 21px;border-top:1px solid #eee5da}
.section-label{margin:19px 0 10px;color:#a1846b;font-size:9px;font-weight:bold;letter-spacing:2px;text-transform:uppercase}
.details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.detail{min-width:0;padding:12px 13px;border:1px solid #f0e9e0;border-radius:6px;background:#faf8f3}
.detail small,.payment-box small{display:block;margin-bottom:4px;color:#8b7767;font-size:10px}
.detail strong{display:block;color:#493a32;font-size:12px;font-weight:600;overflow-wrap:anywhere}
.payment-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.payment-box{padding:14px;border:1px solid #e9dfd2;border-radius:6px;background:#faf8f3}
.payment-box strong{display:block;color:#513729;font-size:17px}
.payment-box p{margin:4px 0 0;color:#8b7767;font-size:10px;line-height:1.6}
.payment-box.refund{border-color:#d5e4d0;background:#f1f6ef}
.payment-box.refund strong{color:#42633d}
.refund-note{margin-top:12px;padding:12px 14px;border-left:3px solid #a1846b;background:#f7f1e9;color:#6e5848;font-size:11px;line-height:1.7}
.refund-note.success{border-left-color:#72936b;background:#eef5eb;color:#42633d}
.refund-note.warning{border-left-color:#c28c45;background:#fbf3e4;color:#87652d}
.cancel-section{margin-top:18px;padding-top:16px;border-top:1px solid #eee5da}
.cancel-section p{margin:0 0 11px;color:#8b7767;font-size:11px;line-height:1.7}
.cancel-section p.cancellation-warning{color:#a34a35;font-weight:bold}
.cancel-button{padding:10px 16px;border:0;border-radius:5px;background:#78543a;color:#fff;font-size:11px;font-weight:bold;cursor:pointer}
.cancel-button:hover{background:#513729}
.cancel-unavailable{color:#987b62!important}
.empty,.no-results{padding:45px 22px;border:1px solid #e9dfd2;border-radius:8px;background:#fffdf9;text-align:center}
.empty h3{margin:0;color:#513729;font:normal 25px Georgia,serif}
.empty p,.no-results{color:#8b7767;font-size:12px}
.empty p{margin:10px 0 20px}
.button{display:inline-block;padding:11px 19px;border-radius:5px;background:#78543a;color:#fff;font-size:11px;font-weight:bold}
.button:hover{background:#513729}
.no-results{display:none}
.footer{padding:28px 15px;background:#30231c;color:#eee2d4;text-align:center;font-size:11px;line-height:1.9}

.logout-modal{display:none;position:fixed;inset:0;z-index:3000;align-items:center;justify-content:center;padding:20px;background:rgba(35,25,18,.65)}
.logout-box{width:100%;max-width:390px;padding:32px 27px;border:1px solid #e9dfd2;border-radius:9px;background:#fffdf9;box-shadow:0 15px 50px rgba(0,0,0,.2);text-align:center}
.logout-box h2{margin:0 0 10px;color:#513729;font:normal 27px Georgia,serif}
.logout-box p{margin:0 0 22px;color:#877667;font-size:12px;line-height:1.8}
.logout-buttons{display:flex;justify-content:center;gap:10px}
.cancel-logout,.confirm-logout{display:inline-flex;align-items:center;justify-content:center;min-height:39px;padding:9px 17px;border:1px solid #513729;border-radius:5px;font-size:11px;font-weight:bold;cursor:pointer}
.cancel-logout{background:transparent;color:#513729}
.confirm-logout{background:#513729;color:#fff}
.cancel-logout:hover{background:#f3ece3}
.confirm-logout:hover{background:#78543a}

@media(max-width:760px){
 .nav-content{flex-direction:column;justify-content:center;padding:14px 0}
 .nav-links{justify-content:center;gap:12px}
 .intro{align-items:flex-start;flex-direction:column;gap:5px}
 .welcome{white-space:normal}
 .details{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:560px){
 .hero{padding:43px 15px}
 .hero h1{font-size:32px}
 .main{margin:30px auto 50px}
 .intro h2{font-size:26px}
 .toolbar{align-items:stretch;flex-direction:column;padding:12px}
 .toolbar select{width:100%}
 .reservation-summary{padding:14px}
 .reservation-content{padding:0 14px 16px}
 .card-main{gap:10px}
 .date-tile{width:46px;min-width:46px}
 .date-tile strong{font-size:18px}
 .card-title h3{font-size:16px}
 .card-title p{font-size:10px}
 .card-side{gap:6px}
 .status{padding:5px 8px;font-size:9px}
 .details,.payment-details{grid-template-columns:1fr}
 .logout-buttons{flex-direction:column}
}
</style>
</head>

<body>
<nav class="navbar">
    <div class="container nav-content">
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
            <a href="my_reservations.php">My Reservations</a>
            <button type="button" class="staff-link" id="logoutButton">Log Out</button>
        </div>
    </div>
</nav>

<section class="hero">
    <p class="eyebrow">BELLA VISTA · FARM · TABLE · COMFORT</p>
    <h1>My Reservations</h1>
    <p>Your upcoming dining plans, all in one place.</p>
</section>

<main class="main">
    <div class="intro">
        <div>
            <h2>Your Reservations</h2>
            <p>View your booking details, payment information, and refund updates.</p>
        </div>
        <div class="welcome">Welcome, <?= e($customerName) ?>!</div>
    </div>

    <?php if ($notice !== ""): ?>
        <div class="notice <?= e($noticeType) ?>"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if (count($reservations) > 0): ?>
        <div class="toolbar">
            <div class="search-wrap">
                <span>⌕</span>
                <input type="search" id="reservationSearch"
                       placeholder="Search by reservation number, date, or table..."
                       aria-label="Search reservations">
            </div>
            <select id="reservationFilter" aria-label="Filter reservations">
                <option value="active" selected>Pending &amp; Confirmed</option>
                <option value="Pending">Pending</option>
                <option value="Confirmed">Confirmed</option>
                <option value="Cancelled">Cancelled</option>
                <option value="Seated">Seated</option>
                <option value="Completed">Completed</option>
                <option value="No-show">No-show</option>
            </select>
        </div>

        <div class="list-heading">
            <h3 id="listHeading">Pending &amp; Confirmed Reservations</h3>
            <span> Select a reservation to view its details</span>
        </div>

        <div id="reservationList">
        <?php foreach ($reservations as $reservation): ?>
            <?php
                $reservationDateTime = new DateTimeImmutable(
                    $reservation["reservation_date"] . " " . $reservation["reservation_time"],
                    $timezone
                );

                $activeReservation = in_array($reservation["status"], ["Pending", "Confirmed"], true);
                $canCancel = $activeReservation && $reservationDateTime > $now;
                $secondsUntilReservation = $reservationDateTime->getTimestamp() - $now->getTimestamp();
                $within24Hours = $secondsUntilReservation <= 86400;

                $reservationFee = (float)$reservation["reservation_fee"];
                $reservationFeePaid = (float)$reservation["reservation_fee_paid_amount"];
                $foodTotal = (float)($reservation["food_total"] ?? 0);
                $orderAmountPaid = (float)($reservation["order_amount_paid"] ?? 0);
                $feeCredit = (float)($reservation["reservation_fee_credit"] ?? 0);

                $foodAmountPaid = max(0, $orderAmountPaid - $feeCredit);
                $foodAmountPaid = min($foodAmountPaid, $foodTotal);

                $refundAmount = (float)($reservation["food_refund_amount"] ?? 0);
                $refundStatus = $reservation["food_refund_status"] ?? "Not Applicable";
                $verificationStatus = $reservation["payment_verification_status"] ?? "No Food Order";

                $tableName = $reservation["table_name"] ?? "Not available";
                $tableType = $reservation["table_type"] ?? "N/A";
                $status = $reservation["status"];

                $searchText = strtolower(
                    "reservation " . $reservation["id"] . " " .
                    $reservation["reservation_date"] . " " .
                    $tableName . " " . $tableType . " " . $status
                );

                $statusClass = strtolower(str_replace(" ", "-", $status));
                $refundClass = strtolower(str_replace(" ", "-", $refundStatus));
                $dateObject = new DateTimeImmutable($reservation["reservation_date"], $timezone);
            ?>

            <details class="reservation-card"
                     data-status="<?= e($status) ?>"
                     data-search="<?= e($searchText) ?>">
                <summary class="reservation-summary">
                    <div class="card-main">
                        <div class="date-tile">
                            <strong><?= $dateObject->format("d") ?></strong>
                            <span><?= $dateObject->format("M") ?></span>
                        </div>
                        <div class="card-title">
                            <h3>Reservation #<?= e($reservation["id"]) ?></h3>
                            <p>
                                <?= $dateObject->format("F d, Y") ?>
                                · <?= date("h:i A", strtotime($reservation["reservation_time"])) ?>
                                · <?= e($tableName) ?>
                            </p>
                        </div>
                    </div>
                    <div class="card-side">
                        <span class="status <?= e($statusClass) ?>"><?= e($status) ?></span>
                        <span class="expand-icon">⌄</span>
                    </div>
                </summary>

                <div class="reservation-content">
                    <p class="section-label">Reservation Details</p>
                    <div class="details">
                        <div class="detail">
                            <small>Reservation Date</small>
                            <strong><?= $dateObject->format("F d, Y") ?></strong>
                        </div>
                        <div class="detail">
                            <small>Reservation Time</small>
                            <strong><?= date("h:i A", strtotime($reservation["reservation_time"])) ?></strong>
                        </div>
                        <div class="detail">
                            <small>Table</small>
                            <strong><?= e($tableName) ?> (<?= e($tableType) ?>)</strong>
                        </div>
                        <div class="detail">
                            <small>Number of Guests</small>
                            <strong><?= e($reservation["guest_count"]) ?></strong>
                        </div>
                        <div class="detail">
                            <small>Booking Type</small>
                            <strong><?= e($reservation["booking_type"] ?? "Not available") ?></strong>
                        </div>
                        <div class="detail">
                            <small>Reservation Status</small>
                            <strong><?= e($status) ?></strong>
                        </div>
                    </div>

                    <p class="section-label">Payment &amp; Refund Information</p>
                    <div class="payment-details">
                        <div class="payment-box">
                            <small>Reservation Fee</small>
                            <strong><?= peso($reservationFee) ?></strong>
                            <p>Paid: <?= peso($reservationFeePaid) ?></p>
                            <p>Payment status: <?= e($reservation["reservation_fee_payment_status"]) ?></p>
                            <p>Reservation fee is non-refundable.</p>
                        </div>
                        <div class="payment-box">
                            <small>Total Food Order</small>
                            <strong><?= peso($foodTotal) ?></strong>
                            <p>Food payment verification: <?= e($verificationStatus) ?></p>
                            <p>Reservation fee credit is excluded from food payments.</p>
                        </div>
                        <div class="payment-box">
                            <small>Actual Food Amount Paid</small>
                            <strong><?= peso($foodAmountPaid) ?></strong>
                            <p>This amount excludes the reservation fee.</p>
                        </div>
                        <div class="payment-box refund">
                            <small>Food Refund Amount</small>
                            <strong><?= peso($refundAmount) ?></strong>
                            <p>Refund status:
                                <span class="status <?= e($refundClass) ?>"><?= e($refundStatus) ?></span>
                            </p>
                            <?php if (!empty($reservation["food_refunded_at"])): ?>
                                <p>Refunded on: <?= date("M d, Y h:i A", strtotime($reservation["food_refunded_at"])) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($refundStatus === "Pending"): ?>
                        <div class="refund-note success">
                            Your food payment is eligible for a refund and is awaiting staff processing.
                            The reservation fee is not included in the refund.
                        </div>
                    <?php elseif ($refundStatus === "Processing"): ?>
                        <div class="refund-note warning">
                            Your food refund is currently being processed by Bella Vista Dining staff.
                        </div>
                    <?php elseif ($refundStatus === "Refunded"): ?>
                        <div class="refund-note success">
                            Your food refund has been marked as completed by Bella Vista Dining staff.
                        </div>
                    <?php elseif ($refundStatus === "Not Eligible"): ?>
                        <div class="refund-note warning">
                            This food payment is not eligible for a refund under the 24-hour cancellation policy.
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($reservation["cancellation_fee_status"])): ?>
                        <div class="refund-note">
                            Reservation fee outcome: <?= e($reservation["cancellation_fee_status"]) ?>.
                            The reservation fee is separate from the food refund.
                        </div>
                    <?php endif; ?>

                    <?php if ($canCancel): ?>
                        <div class="cancel-section">
                            <?php if ($within24Hours && $foodAmountPaid > 0): ?>
                                <p class="cancellation-warning">
                                    This reservation is within 24 hours of its scheduled time.
                                    If you cancel, your food payment of <?= peso($foodAmountPaid) ?>
                                    will be submitted for refund processing. Your reservation fee will not be refunded.
                                </p>
                            <?php elseif (!$within24Hours && $foodAmountPaid > 0): ?>
                                <p>
                                    Your reservation is more than 24 hours away. Under the current policy,
                                    your food payment will not be eligible for a refund if you cancel.
                                    Your reservation fee is also non-refundable.
                                </p>
                            <?php else: ?>
                                <p>
                                    You may cancel this upcoming reservation. Any reservation fee already paid is non-refundable.
                                </p>
                            <?php endif; ?>

                            <form method="POST"
                                  onsubmit="return confirm('Are you sure you want to cancel this reservation? Please review the payment and refund information before continuing.');">
                                <input type="hidden" name="reservation_id" value="<?= e($reservation["id"]) ?>">
                                <input type="hidden" name="cancel_token" value="<?= e($_SESSION["cancel_token"]) ?>">
                                <button type="submit" name="cancel_reservation" class="cancel-button">
                                    Cancel Reservation
                                </button>
                            </form>
                        </div>
                    <?php elseif ($activeReservation): ?>
                        <div class="cancel-section">
                            <p class="cancel-unavailable">
                                This reservation has already passed and can no longer be cancelled.
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
        </div>

        <div class="no-results" id="noResults">
            No reservations match your search or selected filter.
        </div>
    <?php else: ?>
        <div class="empty">
            <h3>No Reservations Yet</h3>
            <p>Your account does not have any linked reservations yet. Start by booking a table with us.</p>
            <a href="reservation.php" class="button">Make a Reservation</a>
        </div>
    <?php endif; ?>
</main>

<div class="logout-modal" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <div class="logout-box">
        <h2 id="logoutTitle">Log Out?</h2>
        <p>Are you sure you want to log out of your Bella Vista account?</p>
        <div class="logout-buttons">
            <button type="button" class="cancel-logout" id="cancelLogout">Cancel</button>
            <a href="customer_logout.php" class="confirm-logout">Yes, Log Out</a>
        </div>
    </div>
</div>

<footer class="footer">
    Bella Vista Dining · FARM · TABLE · COMFORT<br>
    Tuesday–Sunday · 10:00 AM–10:00 PM · Closed Mondays<br>
    © <?= date("Y") ?> Bella Vista Dining. All Rights Reserved.
</footer>

<script>
// Logout confirmation
const logoutButton = document.getElementById("logoutButton");
const logoutModal = document.getElementById("logoutModal");
const cancelLogout = document.getElementById("cancelLogout");

if (logoutButton && logoutModal && cancelLogout) {
    logoutButton.addEventListener("click", () => logoutModal.style.display = "flex");
    cancelLogout.addEventListener("click", () => logoutModal.style.display = "none");
    logoutModal.addEventListener("click", event => {
        if (event.target === logoutModal) logoutModal.style.display = "none";
    });
    document.addEventListener("keydown", event => {
        if (event.key === "Escape") logoutModal.style.display = "none";
    });
}

// Reservation search and filtering.
// The initial filter deliberately displays only Pending and Confirmed.
const reservationSearch = document.getElementById("reservationSearch");
const reservationFilter = document.getElementById("reservationFilter");
const reservationCards = document.querySelectorAll(".reservation-card");
const noResults = document.getElementById("noResults");
const listHeading = document.getElementById("listHeading");

const filterHeadings = {
    active: "Pending & Confirmed Reservations",
    Pending: "Pending Reservations",
    Confirmed: "Confirmed Reservations",
    Cancelled: "Cancelled Reservations",
    Seated: "Seated Reservations",
    Completed: "Completed Reservations",
    "No-show": "No-show Reservations"
};

function filterReservations() {
    if (!reservationSearch || !reservationFilter) return;

    const searchValue = reservationSearch.value.toLowerCase().trim();
    const filterValue = reservationFilter.value;
    let visibleCount = 0;

    reservationCards.forEach(card => {
        const searchText = card.dataset.search || "";
        const status = card.dataset.status || "";

        const matchesSearch = searchText.includes(searchValue);
        const matchesFilter = filterValue === "active"
            ? (status === "Pending" || status === "Confirmed")
            : status === filterValue;

        const visible = matchesSearch && matchesFilter;
        card.hidden = !visible;

        if (visible) visibleCount++;
    });

    if (noResults) noResults.style.display = visibleCount === 0 ? "block" : "none";
    if (listHeading) listHeading.textContent = filterHeadings[filterValue] || "Reservations";
}

if (reservationSearch && reservationFilter) {
    reservationSearch.addEventListener("input", filterReservations);
    reservationFilter.addEventListener("change", filterReservations);
    filterReservations();
}
</script>
</body>
</html>
