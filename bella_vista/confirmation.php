
<?php
require_once "db.php";

if (!isset($_SESSION['reservation_summary'])) {
    header("Location: reservation.php");
    exit;
}

$reservation = $_SESSION['reservation_summary'];
$reservationId = (int)($reservation['id'] ?? 0);

if ($reservationId <= 0) {
    header("Location: reservation.php");
    exit;
}

// Always retrieve the latest reservation and payment status
$stmt = $conn->prepare(
    "SELECT r.*, t.table_name, t.table_type
     FROM reservations r
     LEFT JOIN restaurant_tables t ON r.table_id = t.id
     WHERE r.id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $reservationId);
$stmt->execute();
$dbReservation = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$dbReservation) {
    die("Reservation not found.");
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$fee = (float)$dbReservation['reservation_fee'];
$paymentStatus = $dbReservation['reservation_fee_payment_status'];
$paymentMethod = $dbReservation['reservation_fee_payment_method'] ?? '';
$reservationStatus = $dbReservation['status'];
$bookingType = $dbReservation['booking_type'] ?? 'Reservation Only';

$requiresFee = $fee > 0;

if (!$requiresFee || $paymentStatus === 'Not Required') {
    $paymentLabel = "No reservation fee required";
} elseif ($paymentStatus === 'Verified') {
    $paymentLabel = "Payment Verified";
} elseif ($paymentStatus === 'Pending') {
    $paymentLabel = "Payment Under Verification";
} elseif ($paymentStatus === 'Rejected') {
    $paymentLabel = "Payment Rejected";
} else {
    $paymentLabel = "Payment Not Submitted";
}

$canProceedToFood =
    $bookingType === 'Dine-in Pre-order' &&
    (!$requiresFee || $paymentStatus === 'Verified');

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Reservation Received | Bella Vista Dining</title>

<link rel="stylesheet" href="assets/style.css">

<style>
.confirmation-card {
    max-width: 750px;
    margin: 30px auto;
    padding: 35px;
    background: #fffdf9;
    border: 1px solid #eee5da;
    border-radius: 12px;
    text-align: center;
}

.confirmation-icon {
    width: 65px;
    height: 65px;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: #e8f2e7;
    color: #427b46;
    font-size: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.confirmation-card h1 {
    color: #513729;
    margin: 15px 0;
}

.confirmation-card > p {
    color: #5e4b3e;
    line-height: 1.7;
}

.confirmation-details {
    margin-top: 25px;
    padding: 22px;
    background: #faf6f0;
    border-radius: 8px;
    text-align: left;
}

.confirmation-details h3 {
    color: #513729;
    margin-top: 0;
}

.confirmation-details p {
    color: #5e4b3e;
    margin: 12px 0;
    overflow-wrap: anywhere;
}

.status-box {
    margin: 20px 0;
    padding: 16px;
    border-radius: 8px;
    background: #fff4dc;
    color: #73551e;
    text-align: left;
    line-height: 1.7;
}

.status-box.verified {
    background: #e8f2e7;
    color: #285b30;
}

.status-box.rejected {
    background: #fbe8e6;
    color: #a12b20;
}

.status-box p {
    margin-bottom: 0;
}

.action-buttons {
    display: flex;
    justify-content: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 25px;
}

.action-buttons a {
    display: inline-block;
    padding: 13px 20px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.primary-button {
    background: #765238;
    color: white;
}

.primary-button:hover {
    background: #543923;
}

.secondary-button {
    background: #f1e9df;
    color: #513729;
}

.secondary-button:hover {
    background: #e7dacc;
}

.confirmation-note {
    margin: 22px 0;
    font-size: 13px;
}

@media(max-width: 600px) {
    .confirmation-card {
        padding: 20px;
    }

    .action-buttons {
        flex-direction: column;
    }

    .action-buttons a {
        text-align: center;
    }
}
</style>
</head>

<body>

<nav class="navbar">
    <div class="container nav-content">

        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · SOUL</span>
        </div>

        <div class="nav-links">
            <a href="index.php">Home</a>
            <a href="index.php#about">Our Story</a>
            <a href="menu.php">Menu</a>
            <a href="reservation.php">Reserve</a>
            <a href="tables.php">Our Tables</a>
            <a href="cart.php">Cart</a>
            <a href="login.php" class="staff-link">Staff Portal</a>
        </div>

    </div>
</nav>

<section class="section">
<div class="container">

    <div class="confirmation-card">

        <div class="confirmation-icon">✓</div>

        <small>THANK YOU FOR CHOOSING BELLA VISTA</small>

        <h1>Reservation Request Received!</h1>

        <p>
            Thank you,
            <?= escape($dbReservation['customer_name']) ?>!
            Your reservation request has been successfully submitted.
        </p>

        <div class="confirmation-details">

            <h3>Reservation Details</h3>

            <p>
                <strong>Reference Number:</strong>
                #<?= (int)$dbReservation['id'] ?>
            </p>

            <p>
                <strong>Booking Type:</strong>
                <?= escape($bookingType) ?>
            </p>

            <p>
                <strong>Reservation Date:</strong>
                <?= escape($dbReservation['reservation_date']) ?>
            </p>

            <p>
                <strong>Reservation Time:</strong>
                <?= date('h:i A', strtotime($dbReservation['reservation_time'])) ?>
            </p>

            <p>
                <strong>Number of Guests:</strong>
                <?= (int)$dbReservation['guest_count'] ?>
            </p>

            <p>
                <strong>Table:</strong>
                <?= escape($dbReservation['table_name'] ?? 'Not assigned') ?>
            </p>

            <p>
                <strong>Table Type:</strong>
                <?= escape($dbReservation['table_type'] ?? '-') ?>
            </p>

            <p>
                <strong>Reservation Fee:</strong>
                ₱<?= number_format($fee, 2) ?>
            </p>

            <p>
                <strong>Payment Method:</strong>
                <?= $requiresFee
                    ? escape($paymentMethod ?: 'Not submitted')
                    : 'Not required' ?>
            </p>

            <p>
                <strong>Payment Status:</strong>
                <?= escape($paymentLabel) ?>
            </p>

            <p>
                <strong>Reservation Status:</strong>
                <?= escape($reservationStatus) ?>
            </p>

        </div>

        <div class="status-box
            <?= (!$requiresFee || $paymentStatus === 'Verified')
                ? 'verified'
                : ($paymentStatus === 'Rejected' ? 'rejected' : '') ?>">

            <strong>Reservation Fee Payment</strong>

            <?php if (!$requiresFee): ?>

                <p>
                    No advance reservation fee is required for your
                    Standard table. The minimum food order of ₱1,000
                    applies upon seating.
                </p>

            <?php elseif ($paymentStatus === 'Pending'): ?>

                <p>
                    Your payment receipt has been submitted and is
                    awaiting staff verification. You may continue
                    once the payment has been verified.
                </p>

            <?php elseif ($paymentStatus === 'Verified'): ?>

                <p>
                    Your reservation fee payment has been verified.
                    This consumable fee will be credited toward your
                    final food bill.
                </p>

            <?php elseif ($paymentStatus === 'Rejected'): ?>

                <p>
                    Your payment submission was rejected.
                    Please return to the payment page and submit
                    a valid payment receipt.
                </p>

            <?php else: ?>

                <p>
                    Your reservation fee has not yet been paid.
                    Please submit your payment receipt to continue.
                </p>

            <?php endif; ?>

        </div>

        <?php if ($canProceedToFood): ?>

            <div class="status-box verified">
                <strong>Your next step</strong>
                <p>
                    You can now select your food for your dine-in
                    pre-order. Your verified reservation fee will
                    be credited toward your food bill.
                </p>
            </div>

        <?php elseif ($bookingType === 'Dine-in Pre-order'): ?>

            <div class="status-box">
                <strong>Food Pre-order Not Yet Available</strong>
                <p>
                    You can proceed to food selection after your
                    reservation-fee payment has been verified
                    by our staff.
                </p>
            </div>

        <?php endif; ?>

        <p class="confirmation-note">
            Your reservation is still subject to staff approval.
            Payment verification does not automatically confirm
            your reservation.
        </p>

        <div class="action-buttons">

            <?php if ($canProceedToFood): ?>

                <a href="dinein_menu.php" class="primary-button">
                    Continue to Food Menu
                </a>

            <?php elseif (
                $bookingType === 'Dine-in Pre-order' &&
                $requiresFee &&
                in_array($paymentStatus, ['Unpaid', 'Rejected'], true)
            ): ?>

                <a href="reservation_payment.php" class="primary-button">
                    Submit Reservation Payment
                </a>

            <?php elseif (
                $bookingType === 'Dine-in Pre-order' &&
                $requiresFee &&
                $paymentStatus === 'Pending'
            ): ?>

                <a href="confirmation.php" class="primary-button">
                    Refresh Payment Status
                </a>

            <?php endif; ?>

            <a href="index.php" class="secondary-button">
                Return to Homepage
            </a>

        </div>

    </div>

</div>
</section>

<footer class="footer">
    <div class="container footer-content">

        <div class="logo">
            <h2 style="color:white;">Bella Vista</h2>
            <span>FARM · TABLE · SOUL</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM
            <br>
            © 2026 Bella Vista Dining
        </p>

    </div>
</footer>

</body>
</html>
