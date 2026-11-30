
<?php
require_once "../db.php";

if (
    !isset($_SESSION['staff_id']) ||
    !in_array($_SESSION['staff_role'] ?? '', ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

date_default_timezone_set('Asia/Manila');

$message = "";
$messageType = "success";
$staffId = (int)$_SESSION['staff_id'];

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {
    return strtolower(str_replace([' ', '-'], '-', (string)$status));
}

function peso($amount) {
    return '₱' . number_format((float)$amount, 2);
}

if (empty($_SESSION['reservation_csrf_token'])) {
    $_SESSION['reservation_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['reservation_csrf_token'];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } elseif (isset($_POST['update_payment'])) {

        $reservationId = (int)($_POST['reservation_id'] ?? 0);
        $decision = $_POST['payment_decision'] ?? '';

        if (
            $reservationId <= 0 ||
            !in_array($decision, ['Verified', 'Rejected'], true)
        ) {
            $message = "Invalid payment information.";
            $messageType = "error";

        } else {
            $conn->begin_transaction();

            try {
                $stmt = $conn->prepare("
                    SELECT *
                    FROM reservations
                    WHERE id = ?
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmt->bind_param("i", $reservationId);
                $stmt->execute();
                $reservation = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$reservation) {
                    throw new Exception("Reservation not found.");
                }

                $fee = (float)$reservation['reservation_fee'];

                if ($fee <= 0) {
                    throw new Exception("This reservation does not require a reservation fee.");
                }

                if (
                    $reservation['reservation_fee_payment_status'] !== 'Pending' ||
                    empty($reservation['reservation_fee_payment_proof'])
                ) {
                    throw new Exception("There is no pending reservation-fee payment to review.");
                }

                $paidAmount = $decision === 'Verified' ? $fee : 0;

                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET reservation_fee_payment_status = ?,
                        reservation_fee_paid_amount = ?,
                        reservation_fee_verified_at = NOW(),
                        reservation_fee_verified_by = ?
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    "sdii",
                    $decision,
                    $paidAmount,
                    $staffId,
                    $reservationId
                );

                if (!$stmt->execute()) {
                    throw new Exception("Unable to update reservation payment.");
                }
                $stmt->close();

                // Update the linked food order's reservation-fee credit.
                $stmt = $conn->prepare("
                    SELECT id, total_amount, amount_paid,
                           reservation_fee_credit
                    FROM orders
                    WHERE reservation_id = ?
                      AND order_type = 'Dine-in'
                    ORDER BY id DESC
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmt->bind_param("i", $reservationId);
                $stmt->execute();
                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($order) {
                    $orderId = (int)$order['id'];
                    $total = (float)$order['total_amount'];

                    $oldCredit = min(
                        $total,
                        max(0, (float)$order['reservation_fee_credit'])
                    );

                    $verifiedFoodPaid = max(
                        0,
                        (float)$order['amount_paid'] - $oldCredit
                    );

                    $newCredit = $decision === 'Verified'
                        ? min($total, $fee)
                        : 0;

                    $newAmountPaid = min(
                        $total,
                        $verifiedFoodPaid + $newCredit
                    );

                    $newRemaining = max(
                        0,
                        round($total - $newAmountPaid, 2)
                    );

                    if ($newRemaining <= 0) {
                        $foodPaymentStatus = 'Paid';
                    } elseif ($newAmountPaid > 0) {
                        $foodPaymentStatus = 'Downpayment';
                    } else {
                        $foodPaymentStatus = 'Unpaid';
                    }

                    $stmt = $conn->prepare("
                        UPDATE orders
                        SET amount_paid = ?,
                            remaining_balance = ?,
                            reservation_fee_credit = ?,
                            payment_status = ?
                        WHERE id = ?
                    ");
                    $stmt->bind_param(
                        "dddsi",
                        $newAmountPaid,
                        $newRemaining,
                        $newCredit,
                        $foodPaymentStatus,
                        $orderId
                    );

                    if (!$stmt->execute()) {
                        throw new Exception("Unable to update the food order's reservation-fee credit.");
                    }
                    $stmt->close();

                    if (
                        $decision === 'Verified' &&
                        $reservation['status'] === 'Seated'
                    ) {
                        $stmt = $conn->prepare("
                            UPDATE orders
                            SET order_status = 'Pending'
                            WHERE id = ?
                              AND order_status = 'Scheduled'
                        ");
                        $stmt->bind_param("i", $orderId);

                        if (!$stmt->execute()) {
                            throw new Exception("Unable to release the food order.");
                        }
                        $stmt->close();
                    }
                }

                $conn->commit();

                $message = $decision === 'Verified'
                    ? "Reservation fee verified. Its credit has been updated on the linked food order."
                    : "Reservation fee rejected. Its credit has been removed from the linked food order.";

            } catch (Exception $e) {
                $conn->rollback();
                $message = $e->getMessage();
                $messageType = "error";
                error_log($e->getMessage());
            }
        }

    } elseif (isset($_POST['update_status'])) {

        $reservationId = (int)($_POST['reservation_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        $allowedStatuses = [
            'Pending', 'Confirmed', 'Seated',
            'Cancelled', 'No-show', 'Completed'
        ];

        if (
            $reservationId <= 0 ||
            !in_array($status, $allowedStatuses, true)
        ) {
            $message = "Invalid reservation information.";
            $messageType = "error";

        } else {
            $conn->begin_transaction();

            try {
                $stmt = $conn->prepare("
                    SELECT table_id, reservation_fee,
                           reservation_fee_payment_status,
                           reservation_date, reservation_time, status
                    FROM reservations
                    WHERE id = ?
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmt->bind_param("i", $reservationId);
                $stmt->execute();
                $reservation = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$reservation) {
                    throw new Exception("Reservation not found.");
                }

                $tableId = (int)$reservation['table_id'];

                // Enforce the 15-minute grace period.
                if ($status === 'No-show') {

                    if (!in_array($reservation['status'], ['Pending', 'Confirmed'], true)) {
                        throw new Exception(
                            "Only Pending or Confirmed reservations can be marked as No-show."
                        );
                    }

                    $scheduledDateTime = new DateTimeImmutable(
                        $reservation['reservation_date'] . ' ' . $reservation['reservation_time'],
                        new DateTimeZone('Asia/Manila')
                    );

                    $noShowAllowedTime = $scheduledDateTime->modify('+15 minutes');
                    $currentTime = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

                    if ($currentTime < $noShowAllowedTime) {
                        throw new Exception(
                            "The 15-minute grace period has not ended. You can mark this reservation as No-show only after " .
                            $noShowAllowedTime->format('h:i A') . "."
                        );
                    }
                }

                if (
                    in_array($status, ['Confirmed', 'Seated'], true) &&
                    (float)$reservation['reservation_fee'] > 0 &&
                    $reservation['reservation_fee_payment_status'] !== 'Verified'
                ) {
                    throw new Exception(
                        "Verify the reservation fee before confirming or seating this reservation."
                    );
                }

                // Lock the table and check for conflicting bookings.
                if (
                    $tableId > 0 &&
                    in_array($status, ['Confirmed', 'Seated'], true)
                ) {
                    $stmt = $conn->prepare("
                        SELECT id
                        FROM restaurant_tables
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $stmt->bind_param("i", $tableId);
                    $stmt->execute();
                    $tableExists = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$tableExists) {
                        throw new Exception("The assigned table was not found.");
                    }

                    $stmt = $conn->prepare("
                        SELECT id
                        FROM reservations
                        WHERE table_id = ?
                          AND id <> ?
                          AND reservation_date = ?
                          AND status IN (
                              'Pending', 'Confirmed', 'Seated', 'Completed'
                          )
                          AND reservation_time < ADDTIME(?, '02:10:00')
                          AND (
                              CASE
                                  WHEN status = 'Completed'
                                       AND completed_at IS NOT NULL
                                  THEN ADDTIME(TIME(completed_at), '00:10:00')
                                  ELSE ADDTIME(reservation_time, '02:10:00')
                              END
                          ) > ?
                        LIMIT 1
                    ");

                    $stmt->bind_param(
                        "iisss",
                        $tableId,
                        $reservationId,
                        $reservation['reservation_date'],
                        $reservation['reservation_time'],
                        $reservation['reservation_time']
                    );

                    $stmt->execute();
                    $conflict = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if ($conflict) {
                        throw new Exception(
                            "This table has another reservation during the selected time. Please resolve the schedule conflict first."
                        );
                    }
                }

                // Save the actual completion time.
                $completedAt = $status === 'Completed'
                    ? date('Y-m-d H:i:s')
                    : null;

                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET status = ?, completed_at = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("ssi", $status, $completedAt, $reservationId);

                if (!$stmt->execute()) {
                    throw new Exception("Unable to update reservation status.");
                }
                $stmt->close();

                // Update the table's current operational status.
                if ($tableId > 0 && $status === 'Seated') {
                    $stmt = $conn->prepare("
                        UPDATE restaurant_tables
                        SET status = 'Occupied'
                        WHERE id = ?
                    ");
                    $stmt->bind_param("i", $tableId);
                    $stmt->execute();
                    $stmt->close();

                } elseif ($tableId > 0 && $status === 'Completed') {
                    $stmt = $conn->prepare("
                        UPDATE restaurant_tables
                        SET status = 'Clean-up'
                        WHERE id = ?
                    ");
                    $stmt->bind_param("i", $tableId);
                    $stmt->execute();
                    $stmt->close();

                } elseif (
                    $tableId > 0 &&
                    in_array($status, ['Cancelled', 'No-show'], true)
                ) {
                    $stmt = $conn->prepare("
                        UPDATE restaurant_tables
                        SET status = 'Available'
                        WHERE id = ?
                          AND status = 'Reserved'
                    ");
                    $stmt->bind_param("i", $tableId);
                    $stmt->execute();
                    $stmt->close();
                }

                // Release the food order after seating and fee verification.
                if ($status === 'Seated') {
                    $stmt = $conn->prepare("
                        UPDATE orders o
                        JOIN reservations r ON r.id = o.reservation_id
                        SET o.order_status = 'Pending'
                        WHERE o.reservation_id = ?
                          AND o.order_type = 'Dine-in'
                          AND o.order_status = 'Scheduled'
                          AND (
                              COALESCE(r.reservation_fee, 0) <= 0
                              OR r.reservation_fee_payment_status = 'Verified'
                          )
                    ");
                    $stmt->bind_param("i", $reservationId);

                    if (!$stmt->execute()) {
                        throw new Exception("Unable to release the food order to the kitchen.");
                    }

                    $releasedOrders = $stmt->affected_rows;
                    $stmt->close();

                } else {
                    $releasedOrders = 0;
                }

                $conn->commit();

                if ($status === 'Completed') {
                    $message = "Reservation completed. The table is now marked Clean-up. It can be booked again 10 minutes after the recorded completion time.";

                } elseif ($status === 'Seated') {
                    $message = "Reservation marked as Seated. The table is now Occupied.";

                    if ($releasedOrders > 0) {
                        $message .= " The eligible food order has been released to the kitchen.";
                    }

                } elseif ($status === 'No-show') {
                    $message = "Reservation marked as No-show. The 15-minute grace period has passed, and the reservation no longer blocks future bookings.";

                } else {
                    $message = "Reservation status updated successfully.";
                }

            } catch (Exception $e) {
                $conn->rollback();
                $message = $e->getMessage();
                $messageType = "error";
                error_log($e->getMessage());
            }
        }
    }
}

$reservations = $conn->query("
    SELECT r.*, t.table_name, t.table_type,
           t.status AS table_status
    FROM reservations r
    LEFT JOIN restaurant_tables t ON r.table_id = t.id
    WHERE r.status NOT IN ('Cancelled', 'No-show', 'Completed')
    ORDER BY r.reservation_date DESC, r.reservation_time DESC
");

if (!$reservations) {
    die("Reservation error: " . escape($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reservations | Bella Vista Dining</title>
<link rel="stylesheet" href="../assets/style.css">
<style>
* { box-sizing: border-box; }
body { margin:0; background:#f7f4ef; color:#493a32; font-family:Arial,sans-serif; }
.admin-main { margin-left:230px; width:calc(100% - 230px); min-height:100vh; padding:30px; }
.page-container { max-width:1250px; margin:auto; }
.page-heading { display:flex; justify-content:space-between; align-items:center; gap:15px; flex-wrap:wrap; margin-bottom:22px; }
.page-heading h1 { margin:0 0 7px; color:#513729; font:30px Georgia,serif; }
.page-heading p { margin:0; color:#89796d; font-size:13px; }
.message { padding:13px 16px; margin-bottom:18px; border-radius:7px; font-size:13px; }
.message.success { background:#e6f3e7; color:#285b30; }
.message.error { background:#fbe8e6; color:#a12b20; }
.button { display:inline-block; padding:10px 15px; border:0; border-radius:6px; background:#765238; color:white; font-size:12px; font-weight:bold; text-decoration:none; cursor:pointer; }
.button:hover { background:#543923; }
.verify-button { background:#357444; }
.reject-button { background:#a33d32; }
.search-box { flex:1; min-width:200px; }
.filter-card { display:flex; align-items:center; gap:12px; flex-wrap:wrap; padding:16px; margin-bottom:20px; background:#fff; border:1px solid #eee5dc; border-radius:9px; }
.search-box input,.filter-card select,.status-control select { width:100%; padding:11px 12px; border:1px solid #ded4c9; border-radius:6px; background:#fff; color:#493a32; font-size:13px; }
.filter-card select { width:190px; }
.reservation-card { margin-bottom:13px; background:#fff; border:1px solid #eee5dc; border-radius:10px; overflow:hidden; }
.card-summary { display:flex; align-items:center; justify-content:space-between; gap:15px; padding:17px 20px; cursor:pointer; list-style:none; }
.card-summary::-webkit-details-marker { display:none; }
.card-summary:hover { background:#fcfaf7; }
.summary-left { display:flex; align-items:center; gap:15px; min-width:0; }
.reservation-number { display:grid; place-items:center; width:42px; height:42px; flex-shrink:0; border-radius:8px; background:#f3ece3; color:#684b35; font-size:13px; font-weight:bold; }
.reservation-heading h2 { margin:0 0 5px; color:#513729; font-size:15px; }
.reservation-heading p { margin:0; color:#89796d; font-size:12px; }
.summary-right { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
.status-badge { display:inline-block; padding:6px 11px; border-radius:20px; background:#eee9df; color:#684b35; font-size:11px; font-weight:bold; white-space:nowrap; }
.status-badge.pending { background:#fff1d6; color:#93651c; }
.status-badge.confirmed,.status-badge.verified { background:#e4f3e5; color:#347143; }
.status-badge.seated { background:#e5effa; color:#315d8b; }
.status-badge.rejected { background:#fbe8e6; color:#a33d32; }
.card-content { padding:20px; border-top:1px solid #eee5dc; }
.details-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; }
.detail-section { padding:17px; border:1px solid #eee8e0; border-radius:8px; background:#fff; min-width:0; }
.detail-section h3,.payment-section h3 { margin:0 0 12px; padding-bottom:10px; border-bottom:1px solid #eee8e0; color:#684b35; font-size:13px; }
.detail-row { display:flex; justify-content:space-between; gap:12px; padding:7px 0; font-size:12px; line-height:1.5; }
.detail-row span { color:#89796d; }
.detail-row strong { color:#493a32; text-align:right; overflow-wrap:anywhere; }
.full-width { grid-column:1/-1; }
.payment-section { margin-top:18px; padding:18px; background:#faf7f2; border:1px solid #eee5da; border-radius:8px; }
.payment-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0 25px; }
.payment-proof { display:inline-block; margin-top:10px; color:#765238; font-size:12px; font-weight:bold; text-decoration:none; }
.payment-actions { display:flex; gap:9px; flex-wrap:wrap; margin-top:15px; }
.reviewed-info { margin-top:12px; color:#89796d; font-size:11px; }
.workflow-note { margin-top:15px; padding:12px 14px; background:#f8f1e5; border:1px solid #e9d9bd; border-radius:7px; color:#755c2f; font-size:12px; line-height:1.6; }
.status-control { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-top:18px; padding-top:16px; border-top:1px solid #eee5dc; }
.status-control label { color:#684b35; font-size:12px; font-weight:bold; }
.status-control select { width:auto; min-width:170px; }
.empty-message,.no-results { padding:35px; background:#fff; border:1px solid #eee5dc; border-radius:9px; color:#89796d; text-align:center; font-size:13px; }
.no-results { display:none; }
@media(max-width:900px) { .admin-main { padding:25px 18px; } .details-grid,.payment-grid { grid-template-columns:1fr; } }
@media(max-width:768px) { .admin-main { margin-left:180px; width:calc(100% - 180px); padding:20px 12px; } .card-content { padding:14px; } }
@media(max-width:500px) { .admin-main { margin-left:0; width:100%; padding:15px 10px; } .card-summary { align-items:flex-start; flex-direction:column; } .summary-right { width:100%; justify-content:space-between; } .filter-card { align-items:stretch; flex-direction:column; } .filter-card select,.search-box { width:100%; } .status-control { align-items:stretch; flex-direction:column; } .status-control select,.status-control button { width:100%; } .payment-actions { flex-direction:column; } }
</style>
</head>
<body>
<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="page-container">

<header class="page-heading">
    <div>
        <h1>Reservations Management</h1>
        <p>Manage active bookings and review reservation-fee payments.</p>
    </div>
    <a class="button" href="reservations_archive.php">View Reservation Archive</a>
</header>

<?php if ($message !== ""): ?>
    <div class="message <?= escape($messageType) ?>"><?= escape($message) ?></div>
<?php endif; ?>

<section class="filter-card">
    <div class="search-box">
        <input type="search" id="reservationSearch" placeholder="Search ID, customer, email, or phone...">
    </div>
    <select id="statusFilter">
        <option value="">All Active Statuses</option>
        <option>Pending</option>
        <option>Confirmed</option>
        <option>Seated</option>
    </select>
    <select id="paymentFilter">
        <option value="">All Payment Statuses</option>
        <option>Not Required</option>
        <option>Unpaid</option>
        <option>Pending</option>
        <option>Verified</option>
        <option>Rejected</option>
    </select>
</section>

<div id="reservationList">
<?php if ($reservations->num_rows > 0): ?>
    <?php while ($reservation = $reservations->fetch_assoc()): ?>
        <?php
        $id = (int)$reservation['id'];
        $reservationStatus = $reservation['status'] ?? 'Pending';
        $paymentStatus = $reservation['reservation_fee_payment_status'] ?? 'Not Required';
        $fee = (float)$reservation['reservation_fee'];
        $customerName = $reservation['customer_name'] ?? '';
        $searchText = strtolower(
            $id . ' ' . $customerName . ' ' .
            ($reservation['customer_email'] ?? '') . ' ' .
            ($reservation['customer_phone'] ?? '')
        );

        $scheduledDateTime = new DateTimeImmutable(
            $reservation['reservation_date'] . ' ' . $reservation['reservation_time'],
            new DateTimeZone('Asia/Manila')
        );

        $noShowAllowedTime = $scheduledDateTime->modify('+15 minutes');
        $currentTime = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));

        $canMarkNoShow =
            in_array($reservationStatus, ['Pending', 'Confirmed'], true)
            && $currentTime >= $noShowAllowedTime;
        ?>

        <details class="reservation-card"
            data-search="<?= escape($searchText) ?>"
            data-status="<?= escape($reservationStatus) ?>"
            data-payment="<?= escape($paymentStatus) ?>">

            <summary class="card-summary">
                <div class="summary-left">
                    <div class="reservation-number">#<?= $id ?></div>
                    <div class="reservation-heading">
                        <h2><?= escape($customerName ?: 'Customer') ?></h2>
                        <p>
                            <?= escape(date('M d, Y', strtotime($reservation['reservation_date']))) ?>
                            · <?= escape(date('h:i A', strtotime($reservation['reservation_time']))) ?>
                            · <?= (int)$reservation['guest_count'] ?> guests
                        </p>
                    </div>
                </div>
                <div class="summary-right">
                    <span class="status-badge <?= escape(statusClass($reservationStatus)) ?>">
                        <?= escape($reservationStatus) ?>
                    </span>
                    <span style="color:#9a897b;font-size:12px;">View details ▾</span>
                </div>
            </summary>

            <div class="card-content">
                <div class="details-grid">
                    <section class="detail-section">
                        <h3>Customer Information</h3>
                        <div class="detail-row"><span>Name</span><strong><?= escape($customerName ?: '-') ?></strong></div>
                        <div class="detail-row"><span>Email</span><strong><?= escape($reservation['customer_email'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Phone</span><strong><?= escape($reservation['customer_phone'] ?? '-') ?></strong></div>
                    </section>

                    <section class="detail-section">
                        <h3>Reservation Details</h3>
                        <div class="detail-row"><span>Table</span><strong><?= escape($reservation['table_name'] ?? 'Not assigned') ?></strong></div>
                        <div class="detail-row"><span>Table Type</span><strong><?= escape($reservation['table_type'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Table Status</span><strong><?= escape($reservation['table_status'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Guests</span><strong><?= (int)$reservation['guest_count'] ?></strong></div>
                        <div class="detail-row"><span>Reservation Fee</span><strong><?= peso($fee) ?></strong></div>
                    </section>

                    <section class="detail-section full-width">
                        <h3>Additional Information</h3>
                        <div class="detail-row">
                            <span>Special Request</span>
                            <strong><?= escape($reservation['special_request'] ?: 'None') ?></strong>
                        </div>
                        <div class="detail-row">
                            <span>Outside Food Policy</span>
                            <strong><?= (int)$reservation['outside_food_acknowledged'] === 1 ? 'Acknowledged' : 'Not acknowledged' ?></strong>
                        </div>
                    </section>
                </div>

                <section class="payment-section">
                    <h3>Reservation Fee Payment</h3>

                    <div class="payment-grid">
                        <div class="detail-row"><span>Required Fee</span><strong><?= peso($fee) ?></strong></div>
                        <div class="detail-row"><span>Amount Paid</span><strong><?= peso($reservation['reservation_fee_paid_amount']) ?></strong></div>
                        <div class="detail-row"><span>Payment Method</span><strong><?= escape($reservation['reservation_fee_payment_method'] ?? 'Not submitted') ?></strong></div>
                        <div class="detail-row">
                            <span>Payment Status</span>
                            <strong><span class="status-badge <?= escape(statusClass($paymentStatus)) ?>"><?= escape($paymentStatus) ?></span></strong>
                        </div>
                        <div class="detail-row"><span>Reference Number</span><strong><?= escape($reservation['reservation_fee_payment_reference'] ?? 'Not provided') ?></strong></div>
                    </div>

                    <?php if (!empty($reservation['reservation_fee_payment_proof'])): ?>
                        <a class="payment-proof" href="view_reservation_proof.php?id=<?= $id ?>" target="_blank" rel="noopener">
                            View Uploaded Reservation Fee Receipt →
                        </a>
                    <?php else: ?>
                        <p style="color:#89796d;font-size:12px;">No reservation-fee receipt uploaded.</p>
                    <?php endif; ?>

                    <?php if ($fee > 0 && $paymentStatus === 'Pending' && !empty($reservation['reservation_fee_payment_proof'])): ?>
                        <form method="POST" class="payment-actions">
                            <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                            <input type="hidden" name="reservation_id" value="<?= $id ?>">
                            <input type="hidden" name="update_payment" value="1">

                            <button type="submit" name="payment_decision" value="Verified"
                                class="button verify-button"
                                onclick="return confirm('Verify this reservation fee? The verified fee will be credited toward the food bill.');">
                                Verify Reservation Fee
                            </button>

                            <button type="submit" name="payment_decision" value="Rejected"
                                class="button reject-button"
                                onclick="return confirm('Reject this reservation fee payment?');">
                                Reject Payment
                            </button>
                        </form>
                    <?php endif; ?>

                    <?php if (!empty($reservation['reservation_fee_verified_at'])): ?>
                        <div class="reviewed-info">
                            Reviewed at: <?= escape($reservation['reservation_fee_verified_at']) ?>
                            · Staff ID: <?= (int)$reservation['reservation_fee_verified_by'] ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($fee <= 0): ?>
                        <div class="workflow-note">This table has no reservation fee. No reservation-fee payment is needed.</div>
                    <?php elseif ($paymentStatus === 'Verified'): ?>
                        <div class="workflow-note">The reservation fee is verified. Its amount is credited toward the linked food order. Food-payment verification is handled separately in Orders Management.</div>
                    <?php elseif ($paymentStatus === 'Rejected'): ?>
                        <div class="workflow-note">The reservation fee was rejected and has not been credited toward the food bill.</div>
                    <?php else: ?>
                        <div class="workflow-note">The reservation fee is awaiting verification. It cannot be credited until staff verifies the receipt.</div>
                    <?php endif; ?>
                </section>

                <?php if (($reservation['booking_type'] ?? '') === 'Dine-in Pre-order'): ?>
                    <div class="workflow-note">
                        The food order is released to the kitchen after the customer is marked Seated.
                        Reservations with a fee also require verified reservation-fee payment.
                        Food downpayment verification does not control kitchen release.
                    </div>
                <?php endif; ?>

                <div class="workflow-note">
                    <strong>15-Minute Grace Period:</strong>
                    <?php if ($canMarkNoShow): ?>
                        The grace period has ended. This reservation can now be marked as No-show.
                    <?php elseif (in_array($reservationStatus, ['Pending', 'Confirmed'], true)): ?>
                        The customer has until <?= escape($noShowAllowedTime->format('h:i A')) ?>
                        to arrive before staff can mark this reservation as No-show.
                    <?php else: ?>
                        The grace-period No-show option is not available for this reservation status.
                    <?php endif; ?>
                </div>

                <form method="POST" class="status-control">
                    <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                    <input type="hidden" name="reservation_id" value="<?= $id ?>">
                    <label for="status-<?= $id ?>">Reservation Status</label>
                    <select name="status" id="status-<?= $id ?>" required>
                        <?php foreach (['Pending', 'Confirmed', 'Seated', 'Cancelled', 'No-show', 'Completed'] as $status): ?>
                            <?php
                            $disabledNoShow = (
                                $status === 'No-show' &&
                                !$canMarkNoShow &&
                                $reservationStatus !== 'No-show'
                            );
                            ?>
                            <option
                                value="<?= escape($status) ?>"
                                <?= $reservationStatus === $status ? 'selected' : '' ?>
                                <?= $disabledNoShow ? 'disabled' : '' ?>>
                                <?= escape($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="update_status" class="button">Update Reservation</button>
                </form>
            </div>
        </details>
    <?php endwhile; ?>
<?php else: ?>
    <div class="empty-message">No active reservations found.</div>
<?php endif; ?>
</div>

<div class="no-results" id="noResults">No reservations match your search or selected filters.</div>
</div>
</main>

<script>
const searchInput = document.getElementById('reservationSearch');
const statusFilter = document.getElementById('statusFilter');
const paymentFilter = document.getElementById('paymentFilter');
const cards = document.querySelectorAll('.reservation-card');
const noResults = document.getElementById('noResults');

function filterReservations() {
    const query = searchInput.value.toLowerCase().trim();
    let count = 0;

    cards.forEach(card => {
        const matches =
            (card.dataset.search || '').includes(query) &&
            (!statusFilter.value || card.dataset.status === statusFilter.value) &&
            (!paymentFilter.value || card.dataset.payment === paymentFilter.value);

        card.style.display = matches ? '' : 'none';
        if (matches) count++;
    });

    noResults.style.display = count === 0 ? 'block' : 'none';
}

searchInput.addEventListener('input', filterReservations);
statusFilter.addEventListener('change', filterReservations);
paymentFilter.addEventListener('change', filterReservations);
filterReservations();
</script>
</body>
</html>
