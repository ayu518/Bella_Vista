
<?php
require_once "../db.php";

if (
    !isset($_SESSION['staff_id']) ||
    !in_array($_SESSION['staff_role'] ?? '', ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

$message = "";
$messageType = "success";
$staffId = (int)$_SESSION['staff_id'];

if (empty($_SESSION['orders_csrf_token'])) {
    $_SESSION['orders_csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['orders_csrf_token'];

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function peso($amount) {
    return '₱' . number_format((float)$amount, 2);
}

function statusClass($status) {
    return strtolower(str_replace([' ', '-'], '-', (string)$status));
}

function getOrderItems($conn, $orderId) {
    $stmt = $conn->prepare("
        SELECT m.item_name, oi.quantity, oi.item_price
        FROM order_items oi
        JOIN menu_items m ON oi.menu_item_id = m.id
        WHERE oi.order_id = ?
    ");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $items;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";
    }

    // VERIFY THE COMBINED ONLINE PAYMENT
    elseif (isset($_POST['verify_payment'])) {

        $orderId = (int)($_POST['order_id'] ?? 0);
        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("
                SELECT o.*, r.status AS reservation_status,
                       r.reservation_fee,
                       r.reservation_fee_paid_amount,
                       r.reservation_fee_payment_status
                FROM orders o
                LEFT JOIN reservations r ON r.id = o.reservation_id
                WHERE o.id = ?
                  AND o.order_type = 'Dine-in'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (
                !$order ||
                $order['payment_verification_status'] !== 'Pending' ||
                empty($order['payment_proof'])
            ) {
                throw new Exception("No pending online payment proof was found.");
            }

            $total = (float)$order['total_amount'];
            $fee = (float)($order['reservation_fee'] ?? 0);
            $reservationId = (int)($order['reservation_id'] ?? 0);

            $previousFeePaid = (
                ($order['reservation_fee_payment_status'] ?? '') === 'Verified'
            ) ? (float)$order['reservation_fee_paid_amount'] : 0;

            $previousFeePaid = min($fee, max(0, $previousFeePaid));

            if ($fee > 0 && $reservationId > 0 && $previousFeePaid <= 0) {
                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET reservation_fee_payment_status = 'Verified',
                        reservation_fee_paid_amount = reservation_fee,
                        reservation_fee_verified_at = NOW(),
                        reservation_fee_verified_by = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("ii", $staffId, $reservationId);

                if (!$stmt->execute()) {
                    throw new Exception("Unable to verify the reservation fee.");
                }
                $stmt->close();

                $previousFeePaid = $fee;
            }

            $feeCredit = min($total, $previousFeePaid);

            $foodPayment = max(0, (float)$order['required_deposit']);
            $foodPayment = min($foodPayment, max(0, $total - $feeCredit));

            $amountPaid = min($total, $feeCredit + $foodPayment);
            $remaining = max(0, round($total - $amountPaid, 2));

            if ($remaining <= 0) {
                $paymentStatus = 'Paid';
            } elseif ($amountPaid > 0) {
                $paymentStatus = 'Downpayment';
            } else {
                $paymentStatus = 'Unpaid';
            }

            $newOrderStatus = $order['order_status'];

            if (
                $order['reservation_status'] === 'Seated' &&
                ($fee <= 0 || $previousFeePaid >= $fee)
            ) {
                if ($newOrderStatus === 'Scheduled') {
                    $newOrderStatus = 'Pending';
                }
            }

            $stmt = $conn->prepare("
                UPDATE orders
                SET payment_verification_status = 'Verified',
                    payment_verified_at = NOW(),
                    payment_verified_by = ?,
                    amount_paid = ?,
                    remaining_balance = ?,
                    reservation_fee_credit = ?,
                    payment_status = ?,
                    order_status = ?
                WHERE id = ?
                  AND payment_verification_status = 'Pending'
            ");
            $stmt->bind_param(
                "idddssi",
                $staffId,
                $amountPaid,
                $remaining,
                $feeCredit,
                $paymentStatus,
                $newOrderStatus,
                $orderId
            );

            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new Exception("Unable to verify the online payment.");
            }
            $stmt->close();

            $conn->commit();
            $message = "Combined online payment for Order #$orderId has been verified.";

        } catch (Exception $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $messageType = "error";
            error_log($e->getMessage());
        }
    }

    // REJECT THE COMBINED ONLINE PAYMENT
    elseif (isset($_POST['reject_payment'])) {

        $orderId = (int)($_POST['order_id'] ?? 0);
        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("
                SELECT o.*, r.reservation_fee,
                       r.reservation_fee_paid_amount,
                       r.reservation_fee_payment_status
                FROM orders o
                LEFT JOIN reservations r ON r.id = o.reservation_id
                WHERE o.id = ?
                  AND o.order_type = 'Dine-in'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (
                !$order ||
                $order['payment_verification_status'] !== 'Pending'
            ) {
                throw new Exception("This online payment is not pending.");
            }

            $total = (float)$order['total_amount'];
            $fee = (float)($order['reservation_fee'] ?? 0);

            $previousFeePaid = (
                ($order['reservation_fee_payment_status'] ?? '') === 'Verified'
            ) ? (float)$order['reservation_fee_paid_amount'] : 0;

            $previousFeePaid = min($fee, max(0, $previousFeePaid));
            $oldCredit = min($total, $previousFeePaid);

            $oldAmountPaid = max(0, (float)$order['amount_paid']);
            $verifiedFoodPaid = max(0, $oldAmountPaid - $oldCredit);

            $amountPaid = min($total, $oldCredit + $verifiedFoodPaid);
            $remaining = max(0, round($total - $amountPaid, 2));

            if ($remaining <= 0) {
                $paymentStatus = 'Paid';
            } elseif ($amountPaid > 0) {
                $paymentStatus = 'Downpayment';
            } else {
                $paymentStatus = 'Unpaid';
            }

            $stmt = $conn->prepare("
                UPDATE orders
                SET payment_verification_status = 'Rejected',
                    amount_paid = ?,
                    remaining_balance = ?,
                    reservation_fee_credit = ?,
                    payment_status = ?,
                    payment_verified_at = NULL,
                    payment_verified_by = NULL
                WHERE id = ?
                  AND payment_verification_status = 'Pending'
            ");
            $stmt->bind_param(
                "dddsi",
                $amountPaid,
                $remaining,
                $oldCredit,
                $paymentStatus,
                $orderId
            );

            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new Exception("Unable to reject the online payment.");
            }
            $stmt->close();

            $reservationId = (int)($order['reservation_id'] ?? 0);

            if (
                $reservationId > 0 &&
                $fee > 0 &&
                $previousFeePaid <= 0 &&
                $order['reservation_fee_payment_status'] === 'Pending'
            ) {
                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET reservation_fee_payment_status = 'Rejected',
                        reservation_fee_paid_amount = 0,
                        reservation_fee_verified_at = NULL,
                        reservation_fee_verified_by = NULL
                    WHERE id = ?
                ");
                $stmt->bind_param("i", $reservationId);

                if (!$stmt->execute()) {
                    throw new Exception("Unable to update the reservation-fee status.");
                }
                $stmt->close();
            }

            $conn->commit();
            $message = "Online payment for Order #$orderId has been rejected.";

        } catch (Exception $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $messageType = "error";
            error_log($e->getMessage());
        }
    }

    // RECORD ONSITE CASH OR CARD PAYMENT
    elseif (isset($_POST['record_onsite_payment'])) {

        $orderId = (int)($_POST['order_id'] ?? 0);
        $received = round((float)($_POST['amount_received'] ?? 0), 2);
        $method = $_POST['onsite_method'] ?? '';

        if (
            $orderId <= 0 ||
            $received <= 0 ||
            !in_array($method, ['Cash', 'Card'], true)
        ) {
            $message = "Enter a valid amount and select Cash or Card.";
            $messageType = "error";

        } else {
            $conn->begin_transaction();

            try {
                $stmt = $conn->prepare("
                    SELECT *
                    FROM orders
                    WHERE id = ?
                      AND order_type = 'Dine-in'
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmt->bind_param("i", $orderId);
                $stmt->execute();
                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$order) {
                    throw new Exception("Order not found.");
                }

                $remaining = max(0, (float)$order['remaining_balance']);

                if ($received > $remaining + 0.009) {
                    throw new Exception(
                        "The amount received cannot be greater than the remaining balance of " .
                        peso($remaining) . "."
                    );
                }

                if ($remaining <= 0) {
                    throw new Exception("This order has no remaining balance.");
                }

                $newAmountPaid = min(
                    (float)$order['total_amount'],
                    (float)$order['amount_paid'] + $received
                );

                $newRemaining = max(
                    0,
                    round((float)$order['total_amount'] - $newAmountPaid, 2)
                );

                $newPaymentStatus = $newRemaining <= 0
                    ? 'Paid'
                    : 'Downpayment';

                $stmt = $conn->prepare("
                    UPDATE orders
                    SET amount_paid = ?,
                        remaining_balance = ?,
                        payment_status = ?,
                        payment_method = ?
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    "ddssi",
                    $newAmountPaid,
                    $newRemaining,
                    $newPaymentStatus,
                    $method,
                    $orderId
                );

                if (!$stmt->execute()) {
                    throw new Exception("Unable to record the onsite payment.");
                }
                $stmt->close();

                $conn->commit();
                $message = peso($received) . " onsite " . $method .
                    " payment recorded for Order #$orderId.";

            } catch (Exception $e) {
                $conn->rollback();
                $message = $e->getMessage();
                $messageType = "error";
                error_log($e->getMessage());
            }
        }
    }

    // PROCESS OR COMPLETE FOOD REFUND
    elseif (
        isset($_POST['start_food_refund']) ||
        isset($_POST['complete_food_refund'])
    ) {

        $orderId = (int)($_POST['order_id'] ?? 0);
        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("
                SELECT id, total_amount, amount_paid,
                       reservation_fee_credit,
                       food_refund_amount, food_refund_status
                FROM orders
                WHERE id = ?
                  AND order_type = 'Dine-in'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                throw new Exception("Dine-in order not found.");
            }

            $refundAmount = round((float)$order['food_refund_amount'], 2);
            $total = max(0, (float)$order['total_amount']);
            $amountPaid = max(0, (float)$order['amount_paid']);
            $feeCredit = max(0, (float)$order['reservation_fee_credit']);

            // Only verified food payments can be refunded.
            // Reservation fee credit is excluded.
            $eligibleFoodPayment = max(0, $amountPaid - $feeCredit);
            $eligibleFoodPayment = min($total, $eligibleFoodPayment);

            if (
                $refundAmount <= 0 ||
                $refundAmount > $eligibleFoodPayment + 0.009
            ) {
                throw new Exception(
                    "This order does not have a valid refundable food payment. " .
                    "Check its verified payment amount and reservation fee credit."
                );
            }

            // PENDING -> PROCESSING
            if (isset($_POST['start_food_refund'])) {

                if ($order['food_refund_status'] !== 'Pending') {
                    throw new Exception(
                        "Only pending refunds can be moved to Processing."
                    );
                }

                $stmt = $conn->prepare("
                    UPDATE orders
                    SET food_refund_status = 'Processing'
                    WHERE id = ?
                      AND order_type = 'Dine-in'
                      AND food_refund_status = 'Pending'
                ");
                $stmt->bind_param("i", $orderId);

                if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                    throw new Exception("Unable to start refund processing.");
                }
                $stmt->close();

                $conn->commit();
                $message = "Food refund for Order #$orderId is now being processed.";
            }

            // PROCESSING -> REFUNDED
            elseif (isset($_POST['complete_food_refund'])) {

                if ($order['food_refund_status'] !== 'Processing') {
                    throw new Exception(
                        "Only refunds currently being processed can be marked as refunded."
                    );
                }

                $stmt = $conn->prepare("
                    UPDATE orders
                    SET food_refund_status = 'Refunded',
                        food_refunded_at = NOW()
                    WHERE id = ?
                      AND order_type = 'Dine-in'
                      AND food_refund_status = 'Processing'
                ");
                $stmt->bind_param("i", $orderId);

                if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                    throw new Exception("Unable to complete the refund record.");
                }
                $stmt->close();

                $conn->commit();
                $message = "Order #$orderId has been marked as refunded. Make sure the money has actually been returned to the customer.";
            }

        } catch (Exception $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $messageType = "error";
            error_log($e->getMessage());
        }
    }

    // UPDATE ORDER STATUS
    elseif (isset($_POST['update_status'])) {

        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = $_POST['order_status'] ?? '';

        $allowedStatuses = [
            'Scheduled', 'Pending', 'Preparing', 'Served', 'Cancelled'
        ];

        if ($orderId <= 0 || !in_array($status, $allowedStatuses, true)) {
            $message = "Invalid order information.";
            $messageType = "error";

        } else {
            $stmt = $conn->prepare("
                SELECT o.order_status, r.status AS reservation_status,
                       r.reservation_fee,
                       r.reservation_fee_payment_status
                FROM orders o
                LEFT JOIN reservations r ON r.id = o.reservation_id
                WHERE o.id = ?
                  AND o.order_type = 'Dine-in'
                LIMIT 1
            ");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $order = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$order) {
                $message = "Dine-in order not found.";
                $messageType = "error";

            } else {
                $fee = (float)($order['reservation_fee'] ?? 0);
                $requiresKitchen = in_array(
                    $status,
                    ['Pending', 'Preparing', 'Served'],
                    true
                );

                if (
                    $requiresKitchen &&
                    $fee > 0 &&
                    $order['reservation_fee_payment_status'] !== 'Verified'
                ) {
                    $message = "Verify the reservation fee before sending this order to the kitchen.";
                    $messageType = "error";

                } elseif (
                    $requiresKitchen &&
                    $order['reservation_status'] !== 'Seated'
                ) {
                    $message = "Mark the reservation as Seated before sending the order to the kitchen.";
                    $messageType = "error";

                } else {
                    $stmt = $conn->prepare("
                        UPDATE orders
                        SET order_status = ?
                        WHERE id = ?
                          AND order_type = 'Dine-in'
                    ");
                    $stmt->bind_param("si", $status, $orderId);

                    if ($stmt->execute()) {
                        $message = "Order status updated successfully.";
                    } else {
                        $message = "Unable to update order status.";
                        $messageType = "error";
                    }
                    $stmt->close();
                }
            }
        }
    }
}

// LOAD DINE-IN ORDERS
$orders = $conn->query("
    SELECT o.*, r.status AS reservation_status,
           r.reservation_fee,
           r.reservation_fee_payment_status
    FROM orders o
    LEFT JOIN reservations r ON r.id = o.reservation_id
    WHERE o.order_type = 'Dine-in'
    ORDER BY o.created_at DESC
");

if (!$orders) {
    die("Unable to load orders: " . escape($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders Management | Bella Vista Dining</title>
<link rel="stylesheet" href="../assets/style.css">

<style>
* { box-sizing:border-box; }
body { margin:0; background:#f7f3ed; color:#44352b; font-family:Arial,sans-serif; }
.admin-main { margin-left:230px; width:calc(100% - 230px); min-height:100vh; padding:28px; }
.orders-container { max-width:1250px; margin:auto; }
.page-heading { margin-bottom:22px; }
.page-heading h1 { margin:0 0 6px; color:#513729; font:28px Georgia,serif; }
.page-heading p { margin:0; color:#89796c; font-size:13px; }
.message { padding:12px 16px; margin-bottom:18px; border-radius:6px; font-size:13px; }
.message.success { background:#e6f3e7; color:#285b30; }
.message.error { background:#fbe8e6; color:#a12b20; }
.filter-panel { padding:17px; margin-bottom:18px; background:#fffdf9; border:1px solid #eee5da; border-radius:8px; }
.filter-grid { display:grid; grid-template-columns:2fr 1fr 1fr auto; gap:12px; align-items:end; }
.filter-group label { display:block; margin-bottom:7px; color:#78543a; font-size:11px; font-weight:bold; }
.filter-group input,.filter-group select { width:100%; height:40px; padding:0 10px; border:1px solid #ded4c9; border-radius:5px; background:white; color:#44352b; font-size:12px; }
.clear-button { height:40px; padding:0 15px; border:1px solid #ded4c9; border-radius:5px; background:#f5efe7; color:#684b35; cursor:pointer; }
.order-count { display:flex; justify-content:space-between; margin:18px 2px 10px; color:#89796c; font-size:12px; }
.order-list { display:flex; flex-direction:column; gap:10px; }
.order-card { overflow:hidden; background:#fffdf9; border:1px solid #eee5da; border-radius:8px; }
.order-card[open] { border-color:#cbb8a5; }
.order-summary { display:grid; grid-template-columns:.65fr 1.3fr .9fr .9fr 1fr 1fr 20px; gap:10px; align-items:center; padding:15px; cursor:pointer; list-style:none; }
.order-summary::-webkit-details-marker { display:none; }
.order-summary:hover { background:#faf6f0; }
.order-summary>div { min-width:0; }
.summary-label { display:block; margin-bottom:5px; color:#a08e7f; font-size:10px; }
.summary-value { display:block; overflow-wrap:anywhere; color:#4b3528; font-size:12px; font-weight:bold; }
.order-number { color:#78543a; font-size:13px; font-weight:bold; }
.expand-icon { color:#78543a; text-align:center; }
.order-card[open] .expand-icon { transform:rotate(180deg); }
.status-badge { display:inline-block; padding:5px 9px; border-radius:20px; background:#eee9df; color:#684b35; font-size:10px; font-weight:bold; white-space:nowrap; }
.status-badge.pending { background:#fff1d6; color:#93651c; }
.status-badge.scheduled { background:#eee8f7; color:#70528e; }
.status-badge.preparing { background:#e5effa; color:#315d8b; }
.status-badge.served,.status-badge.paid,.status-badge.verified,.status-badge.refunded { background:#e4f3e5; color:#347143; }
.status-badge.cancelled,.status-badge.rejected,.status-badge.not-eligible { background:#fbe8e6; color:#a33d32; }
.status-badge.processing { background:#e5effa; color:#315d8b; }
.order-details { padding:20px; border-top:1px solid #eee5da; background:white; }
.details-grid,.payment-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; }
.detail-section h3,.items-section h3,.payment-section h3,.refund-section h3 { margin:0 0 12px; padding-bottom:9px; border-bottom:1px solid #eee5da; color:#684b35; font-size:14px; }
.detail-row { display:flex; justify-content:space-between; gap:12px; padding:7px 0; font-size:12px; }
.detail-row span:first-child { color:#89796c; }
.detail-row strong { color:#4b4038; text-align:right; overflow-wrap:anywhere; }
.items-section,.payment-section { padding:17px; margin-top:20px; background:#faf7f2; border:1px solid #eee5da; border-radius:7px; }
.item-row,.order-total { display:flex; justify-content:space-between; gap:12px; padding:9px 0; border-bottom:1px solid #e9e2d9; font-size:12px; }
.item-price { font-weight:bold; white-space:nowrap; }
.order-total { margin-top:10px; padding-top:12px; border-top:1px solid #ded4c9; border-bottom:none; font-size:14px; font-weight:bold; }
.proof-link { display:inline-block; margin-top:10px; color:#765238; font-size:12px; font-weight:bold; text-decoration:none; }
.payment-actions { display:flex; flex-wrap:wrap; gap:9px; margin-top:14px; }
.button { padding:9px 14px; border:0; border-radius:5px; background:#765238; color:white; font-size:11px; font-weight:bold; cursor:pointer; }
.verify-button,.refund-complete-button { background:#357444; }
.reject-button { background:#a33d32; }
.refund-process-button { background:#426b91; }
.onsite-form { display:flex; flex-wrap:wrap; gap:10px; align-items:end; margin-top:16px; padding-top:15px; border-top:1px solid #e9e2d9; }
.onsite-form label { display:block; margin-bottom:6px; color:#684b35; font-size:11px; font-weight:bold; }
.onsite-form input,.onsite-form select { min-width:140px; padding:9px; border:1px solid #ded4c9; border-radius:5px; background:white; color:#44352b; }
.order-note { padding:11px 14px; margin-top:15px; background:#fff5df; border:1px solid #ead5a5; border-radius:5px; color:#755c2f; font-size:12px; line-height:1.6; }
.status-control { display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-top:18px; padding-top:17px; border-top:1px solid #eee5da; }
.status-control label { color:#684b35; font-size:12px; font-weight:bold; }
.status-control select { min-width:150px; padding:9px; border:1px solid #ded4c9; border-radius:5px; background:white; }
.refund-section { padding:17px; margin-top:20px; background:#f8f5fb; border:1px solid #e7deed; border-radius:7px; }
.refund-section .detail-row span:first-child { color:#776b80; }
.refund-note { padding:11px 13px; margin-top:12px; background:#fff; border:1px solid #e7deed; border-radius:5px; color:#65566f; font-size:12px; line-height:1.6; }
.refund-actions { display:flex; flex-wrap:wrap; gap:9px; margin-top:14px; }
.empty-message { padding:30px; background:#fffdf9; border:1px solid #eee5da; border-radius:7px; color:#89796c; text-align:center; font-size:13px; }
@media(max-width:1100px) { .order-summary { grid-template-columns:.7fr 1.3fr .9fr 1fr 1fr 20px; } .summary-date { display:none; } }
@media(max-width:850px) { .order-summary { grid-template-columns:.7fr 1.3fr 1fr 1fr 20px; } .summary-date,.summary-payment { display:none; } .filter-grid { grid-template-columns:1fr 1fr; } }
@media(max-width:768px) { .admin-main { margin-left:180px; width:calc(100% - 180px); padding:20px 12px; } .details-grid,.payment-grid { grid-template-columns:1fr; } }
@media(max-width:520px) { .admin-main { margin-left:0; width:100%; padding:15px 10px; } .filter-grid { grid-template-columns:1fr; } .order-summary { grid-template-columns:1fr 1fr 20px; } .summary-date,.summary-payment,.summary-total { display:none; } .status-control { align-items:stretch; flex-direction:column; } .status-control select,.status-control button { width:100%; } .onsite-form { align-items:stretch; flex-direction:column; } .onsite-form input,.onsite-form select,.onsite-form button { width:100%; } }
</style>
</head>

<body>
<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="orders-container">

<header class="page-heading">
    <h1>Orders Management</h1>
    <p>Review online payments, record onsite payments, manage food orders, and process food refunds.</p>
</header>

<?php if ($message !== ""): ?>
    <div class="message <?= escape($messageType) ?>"><?= escape($message) ?></div>
<?php endif; ?>

<section class="filter-panel">
    <div class="filter-grid">
        <div class="filter-group">
            <label for="orderSearch">Search Orders</label>
            <input type="search" id="orderSearch" placeholder="Order ID, customer, email, or phone">
        </div>
        <div class="filter-group">
            <label for="orderStatusFilter">Order Status</label>
            <select id="orderStatusFilter">
                <option value="">All Statuses</option>
                <option>Scheduled</option>
                <option>Pending</option>
                <option>Preparing</option>
                <option>Served</option>
                <option>Cancelled</option>
            </select>
        </div>
        <div class="filter-group">
            <label for="paymentFilter">Payment Verification</label>
            <select id="paymentFilter">
                <option value="">All Payments</option>
                <option>Pending</option>
                <option>Verified</option>
                <option>Rejected</option>
                <option>Not Submitted</option>
            </select>
        </div>
        <button type="button" class="clear-button" id="clearFilters">Clear Filters</button>
    </div>
</section>

<div class="order-count">
    <span id="resultCount"></span>
    <span>Click an order to view details</span>
</div>

<div class="order-list" id="orderList">

<?php if ($orders->num_rows > 0): ?>
    <?php while ($order = $orders->fetch_assoc()): ?>
        <?php
        $id = (int)$order['id'];
        $items = getOrderItems($conn, $id);
        $fee = (float)($order['reservation_fee'] ?? 0);
        $verification = $order['payment_verification_status'] ?? 'Not Submitted';
        $remaining = max(0, (float)$order['remaining_balance']);

        $refundStatus = $order['food_refund_status'] ?? 'Not Applicable';
        $refundAmount = max(0, (float)($order['food_refund_amount'] ?? 0));
        $refundedAt = $order['food_refunded_at'] ?? null;

        $searchText = implode(' ', [
            $id,
            $order['customer_name'] ?? '',
            $order['customer_email'] ?? '',
            $order['customer_phone'] ?? ''
        ]);
        ?>

        <details class="order-card"
            data-search="<?= escape($searchText) ?>"
            data-order-status="<?= escape($order['order_status']) ?>"
            data-payment-status="<?= escape($verification) ?>">

            <summary class="order-summary">
                <div>
                    <span class="summary-label">ORDER ID</span>
                    <span class="order-number">#<?= $id ?></span>
                </div>
                <div>
                    <span class="summary-label">CUSTOMER</span>
                    <span class="summary-value"><?= escape($order['customer_name'] ?? 'Customer') ?></span>
                </div>
                <div class="summary-date">
                    <span class="summary-label">DATE</span>
                    <span class="summary-value"><?= date('M d, Y', strtotime($order['created_at'])) ?></span>
                </div>
                <div class="summary-total">
                    <span class="summary-label">FOOD TOTAL</span>
                    <span class="summary-value"><?= peso($order['total_amount']) ?></span>
                </div>
                <div>
                    <span class="summary-label">ORDER STATUS</span>
                    <span class="status-badge <?= escape(statusClass($order['order_status'])) ?>">
                        <?= escape($order['order_status']) ?>
                    </span>
                </div>
                <div class="summary-payment">
                    <span class="summary-label">PAYMENT</span>
                    <span class="status-badge <?= escape(statusClass($verification)) ?>">
                        <?= escape($verification) ?>
                    </span>
                </div>
                <span class="expand-icon">⌄</span>
            </summary>

            <div class="order-details">

                <div class="details-grid">
                    <section class="detail-section">
                        <h3>Customer Information</h3>
                        <div class="detail-row"><span>Name</span><strong><?= escape($order['customer_name'] ?? 'Customer') ?></strong></div>
                        <div class="detail-row"><span>Email</span><strong><?= escape($order['customer_email'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Phone</span><strong><?= escape($order['customer_phone'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Order Date</span><strong><?= date('M d, Y h:i A', strtotime($order['created_at'])) ?></strong></div>
                    </section>

                    <section class="detail-section">
                        <h3>Reservation Information</h3>
                        <div class="detail-row"><span>Reservation ID</span><strong><?= escape($order['reservation_id'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Reservation Status</span><strong><?= escape($order['reservation_status'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Reservation Fee</span><strong><?= peso($fee) ?></strong></div>
                        <div class="detail-row"><span>Fee Payment Status</span><strong><?= escape($order['reservation_fee_payment_status'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Payment Method</span><strong><?= escape($order['payment_method'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Food Payment Status</span><strong><?= escape($order['payment_status'] ?? '-') ?></strong></div>
                    </section>
                </div>

                <section class="items-section">
                    <h3>Ordered Items</h3>
                    <?php if ($items): ?>
                        <?php foreach ($items as $item): ?>
                            <div class="item-row">
                                <span><?= escape($item['item_name']) ?> × <?= (int)$item['quantity'] ?></span>
                                <strong class="item-price"><?= peso($item['item_price'] * $item['quantity']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No items found for this order.</p>
                    <?php endif; ?>
                    <div class="order-total">
                        <span>Food Total</span>
                        <span><?= peso($order['total_amount']) ?></span>
                    </div>
                </section>

                <section class="payment-section">
                    <h3>Payment Information</h3>

                    <div class="payment-grid">
                        <div class="detail-row"><span>Reservation Fee Credit</span><strong><?= peso($order['reservation_fee_credit']) ?></strong></div>
                        <div class="detail-row"><span>Amount Paid</span><strong><?= peso($order['amount_paid']) ?></strong></div>
                        <div class="detail-row"><span>Remaining Balance</span><strong><?= peso($remaining) ?></strong></div>
                        <div class="detail-row"><span>Food Payment Amount Submitted</span><strong><?= peso($order['required_deposit']) ?></strong></div>
                        <div class="detail-row"><span>Payment Reference</span><strong><?= escape($order['payment_reference'] ?? 'Not provided') ?></strong></div>
                        <div class="detail-row"><span>Verification Status</span><strong><?= escape($verification) ?></strong></div>
                    </div>

                    <?php if (!empty($order['payment_proof'])): ?>
                        <a class="proof-link" href="view_order_proof.php?id=<?= $id ?>" target="_blank" rel="noopener">
                            View Uploaded Online Payment Proof →
                        </a>
                    <?php endif; ?>

                    <?php if ($verification === 'Pending' && !empty($order['payment_proof'])): ?>
                        <div class="payment-actions">
                            <form method="POST" onsubmit="return confirm('Verify this combined online payment?');">
                                <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                                <input type="hidden" name="order_id" value="<?= $id ?>">
                                <button class="button verify-button" name="verify_payment">Verify Payment</button>
                            </form>

                            <form method="POST" onsubmit="return confirm('Reject this combined online payment?');">
                                <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                                <input type="hidden" name="order_id" value="<?= $id ?>">
                                <button class="button reject-button" name="reject_payment">Reject Payment</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($fee > 0 && ($order['reservation_fee_payment_status'] ?? '') !== 'Verified'): ?>
                        <div class="order-note">
                            The reservation fee must be verified before the customer can be seated and the order released to the kitchen.
                        </div>
                    <?php endif; ?>

                    <?php if ($verification === 'Pending'): ?>
                        <div class="order-note">
                            The online payment is awaiting staff verification. The submitted amount has not been credited yet.
                        </div>
                    <?php elseif ($verification === 'Rejected'): ?>
                        <div class="order-note">
                            The submitted online payment was rejected. No amount from that submission has been credited.
                        </div>
                    <?php endif; ?>

                    <?php if ($remaining > 0): ?>
                        <form method="POST" class="onsite-form">
                            <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $id ?>">

                            <div>
                                <label for="amount-<?= $id ?>">Onsite Amount Received</label>
                                <input
                                    type="number"
                                    name="amount_received"
                                    id="amount-<?= $id ?>"
                                    min="0.01"
                                    max="<?= escape(number_format($remaining, 2, '.', '')) ?>"
                                    step="0.01"
                                    placeholder="Amount in pesos"
                                    required
                                >
                            </div>

                            <div>
                                <label for="method-<?= $id ?>">Payment Method</label>
                                <select name="onsite_method" id="method-<?= $id ?>" required>
                                    <option value="">Select method</option>
                                    <option value="Cash">Cash</option>
                                    <option value="Card">Card</option>
                                </select>
                            </div>

                            <button type="submit" name="record_onsite_payment" class="button">
                                Record Onsite Payment
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="order-note">This order has been fully paid.</div>
                    <?php endif; ?>
                </section>

                <!-- FOOD REFUND MANAGEMENT -->
                <section class="refund-section">
                    <h3>Food Refund Management</h3>

                    <div class="detail-row">
                        <span>Refund Status</span>
                        <strong>
                            <span class="status-badge <?= escape(statusClass($refundStatus)) ?>">
                                <?= escape($refundStatus) ?>
                            </span>
                        </strong>
                    </div>

                    <div class="detail-row">
                        <span>Refund Amount</span>
                        <strong><?= peso($refundAmount) ?></strong>
                    </div>

                    <?php if ($refundStatus === 'Pending'): ?>

                        <div class="refund-note">
                            The customer has a pending food refund request. Review the amount and begin processing the refund.
                            The reservation fee is excluded from this amount.
                        </div>

                        <form method="POST" class="refund-actions"
                            onsubmit="return confirm('Move this food refund to Processing?');">
                            <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $id ?>">
                            <button type="submit" name="start_food_refund" class="button refund-process-button">
                                Start Refund Processing
                            </button>
                        </form>

                    <?php elseif ($refundStatus === 'Processing'): ?>

                        <div class="refund-note">
                            This refund is being processed. Only mark it as Refunded after the money has actually been returned to the customer through the agreed payment method.
                        </div>

                        <form method="POST" class="refund-actions"
                            onsubmit="return confirm('Confirm that the refund money has actually been returned to the customer?');">
                            <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                            <input type="hidden" name="order_id" value="<?= $id ?>">
                            <button type="submit" name="complete_food_refund" class="button refund-complete-button">
                                Mark as Refunded
                            </button>
                        </form>

                    <?php elseif ($refundStatus === 'Refunded'): ?>

                        <div class="refund-note">
                            This food refund has been marked as completed.
                            <?php if (!empty($refundedAt)): ?>
                                <br><strong>Refund completion date:</strong>
                                <?= date('M d, Y h:i A', strtotime($refundedAt)) ?>
                            <?php endif; ?>
                        </div>

                    <?php elseif ($refundStatus === 'Not Eligible'): ?>

                        <div class="refund-note">
                            This order is not eligible for a food refund.
                        </div>

                    <?php else: ?>

                        <div class="refund-note">
                            No food refund request has been recorded for this order.
                        </div>

                    <?php endif; ?>
                </section>

                <form method="POST" class="status-control">
                    <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                    <input type="hidden" name="order_id" value="<?= $id ?>">

                    <label for="status-<?= $id ?>">Update Order Status:</label>
                    <select name="order_status" id="status-<?= $id ?>" required>
                        <?php foreach (['Scheduled', 'Pending', 'Preparing', 'Served', 'Cancelled'] as $status): ?>
                            <option value="<?= escape($status) ?>" <?= $order['order_status'] === $status ? 'selected' : '' ?>>
                                <?= escape($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button class="button" name="update_status">Save Status</button>
                </form>

            </div>
        </details>

    <?php endwhile; ?>
<?php else: ?>
    <div class="empty-message">No dine-in orders found.</div>
<?php endif; ?>

<div class="empty-message" id="noResults" style="display:none;">
    No orders match your search or filters.
</div>

</div>
</div>
</main>

<script>
const search = document.getElementById('orderSearch');
const statusFilter = document.getElementById('orderStatusFilter');
const paymentFilter = document.getElementById('paymentFilter');
const cards = document.querySelectorAll('.order-card');
const resultCount = document.getElementById('resultCount');
const noResults = document.getElementById('noResults');

function filterOrders() {
    let count = 0;

    cards.forEach(card => {
        const text = (
            card.dataset.search + ' ' + card.textContent
        ).toLowerCase();

        const matches =
            text.includes(search.value.toLowerCase().trim()) &&
            (!statusFilter.value || card.dataset.orderStatus === statusFilter.value) &&
            (!paymentFilter.value || card.dataset.paymentStatus === paymentFilter.value);

        card.style.display = matches ? '' : 'none';
        if (matches) count++;
    });

    resultCount.textContent = `Showing ${count} of ${cards.length} orders`;
    noResults.style.display = count ? 'none' : 'block';
}

search.addEventListener('input', filterOrders);
statusFilter.addEventListener('change', filterOrders);
paymentFilter.addEventListener('change', filterOrders);

document.getElementById('clearFilters').addEventListener('click', () => {
    search.value = '';
    statusFilter.value = '';
    paymentFilter.value = '';
    filterOrders();
});

filterOrders();
</script>

</body>
</html>
