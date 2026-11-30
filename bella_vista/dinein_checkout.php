
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
date_default_timezone_set('Asia/Manila');

require_once "db.php";

function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function peso($v) {
    return '₱' . number_format((float)$v, 2);
}

function uploadPaymentProof($field, $reservationId, &$error) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        $error = "Please upload your payment proof.";
        return null;
    }

    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        $error = "Payment proof must not exceed 5 MB.";
        return null;
    }

    $types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES[$field]['tmp_name']);

    if (!isset($types[$mime])) {
        $error = "Only JPG, PNG, and PDF files are accepted.";
        return null;
    }

    $folder = __DIR__ . "/uploads/payment_proofs/";

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        $error = "Unable to create the payment upload folder.";
        return null;
    }

    $filename = "payment_" . $reservationId . "_" .
        bin2hex(random_bytes(8)) . "." . $types[$mime];

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $folder . $filename)) {
        $error = "Unable to upload payment proof.";
        return null;
    }

    return "uploads/payment_proofs/" . $filename;
}

/* GET TEMPORARY RESERVATION DETAILS */

if (
    empty($_SESSION['reservation_summary']) ||
    !is_array($_SESSION['reservation_summary'])
) {
    header("Location: reservation.php");
    exit;
}

$reservation = $_SESSION['reservation_summary'];

$requiredFields = [
    'name',
    'date',
    'time',
    'table_id',
    'table_name',
    'table_type',
    'guests'
];

foreach ($requiredFields as $field) {
    if (!isset($reservation[$field]) || $reservation[$field] === '') {
        unset($_SESSION['reservation_summary'], $_SESSION['dinein_cart']);
        header("Location: reservation.php");
        exit;
    }
}

$reservationId = 0; // No reservation ID exists until final checkout.
$bookingType = $reservation['booking_type'] ?? 'Dine-in Pre-order';
$isReservationOnly = ($bookingType === 'Reservation Only');

$tableType = $reservation['table_type'];
$tableName = $reservation['table_name'];
$guestCount = (int)$reservation['guests'];

$customerName = $reservation['name'];
$customerEmail = $reservation['email'] ?? '';
$customerPhone = $reservation['phone'] ?? '';

$displayDate = date('F d, Y', strtotime($reservation['date']));
$displayTime = date('h:i A', strtotime($reservation['time']));

$minimumOrder = (!$isReservationOnly && strcasecmp($tableType, 'Standard') === 0) ? 1000 : 0;

/* RESERVATION FEE BREAKDOWN */

$baseReservationFee = 0;
$extraGuestCount = 0;
$extraGuestRate = 300;
$extraGuestFee = 0;

if (strcasecmp($tableType, 'Family') === 0) {
    $baseReservationFee = 500;
} elseif (strcasecmp($tableType, 'VIP') === 0) {
    $baseReservationFee = 2500;
    $extraGuestCount = max(0, $guestCount - 15);
    $extraGuestFee = $extraGuestCount * $extraGuestRate;
}

$reservationFee = $baseReservationFee + $extraGuestFee;

/* SUCCESS OR EXISTING ORDER */

$success = isset($_GET['success'], $_SESSION['dinein_order_success']);
$receipt = $_SESSION['dinein_order_success'] ?? null;
$existingOrder = null;

/* LOAD FOOD CART
 * Reservation Only bookings do not require or create a food order.
 */

$items = [];
$foodTotal = 0;

if (!$success && !$isReservationOnly) {
    if (empty($_SESSION['dinein_cart'])) {
        header("Location: dinein_cart.php");
        exit;
    }

    foreach ($_SESSION['dinein_cart'] as $id => $qty) {
        $id = (int)$id;
        $qty = (int)$qty;

        if ($id <= 0 || $qty <= 0 || $qty > 99) {
            unset($_SESSION['dinein_cart'][$id]);
            continue;
        }

        $stmt = $conn->prepare("
            SELECT id, item_name, price
            FROM menu_items
            WHERE id = ? AND is_available = 1
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item) {
            unset($_SESSION['dinein_cart'][$id]);
            continue;
        }

        $item['quantity'] = $qty;
        $item['subtotal'] = (float)$item['price'] * $qty;
        $items[] = $item;
        $foodTotal += $item['subtotal'];
    }

    if (!$items || $foodTotal <= 0) {
        header("Location: dinein_cart.php");
        exit;
    }
}

/* NEW RESERVATION HAS NO PREVIOUSLY PAID FEE */

$previouslyPaid = 0;
$feeCredit = 0;
$feeDue = $reservationFee;

/*
 * The reservation fee is projected as a food credit after verification.
 * It is not recorded as paid until staff verifies the payment.
 */
$projectedFeeCredit = $isReservationOnly ? 0 : min($reservationFee, $foodTotal);
$foodBalance = max(0, round($foodTotal - $projectedFeeCredit, 2));

$error = "";

$paymentChoice = $_POST['payment_choice'] ?? ($isReservationOnly ? 'online_full' : 'onsite_cash');
$paymentMethod = $_POST['payment_method'] ?? 'GCash';
$paymentReference = trim($_POST['payment_reference'] ?? '');

$allowedChoices = [
    'online_downpayment',
    'online_full',
    'onsite_cash',
    'onsite_card'
];

/* CHECKOUT */

if (!$success && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$isReservationOnly && $minimumOrder > 0 && $foodTotal < $minimumOrder) {
        $error = "Standard tables require a minimum food order of " .
            peso($minimumOrder) . ".";
    }

    if (!$error && !$isReservationOnly && !in_array($paymentChoice, $allowedChoices, true)) {
        $error = "Please select a valid payment option.";
    }

    if (!$error && !isset($_POST['policy_acknowledged'])) {
        $error = "Please acknowledge the payment policy.";
    }

    $uploadedFile = null;
    $transactionStarted = false;

    if (!$error) {
        try {
            /* VALIDATE RESERVATION DATE AND TIME AGAIN */

            $reservationDate = $reservation['date'];
            $reservationTime = $reservation['time'];

            $dateTime = DateTime::createFromFormat(
                'Y-m-d H:i:s',
                $reservationDate . ' ' . $reservationTime
            );

            if (!$dateTime) {
                $dateTime = DateTime::createFromFormat(
                    'Y-m-d H:i',
                    $reservationDate . ' ' . $reservationTime
                );
            }

            if (!$dateTime) {
                throw new Exception("Invalid reservation date or time.");
            }

            $now = new DateTime();
            $minimumBookingTime = (clone $now)->modify('+1 hour');

            if ($dateTime <= $minimumBookingTime) {
                throw new Exception(
                    "Reservations must be made at least one hour in advance."
                );
            }

            if ($dateTime->format('N') == 1) {
                throw new Exception(
                    "The restaurant is closed every Monday."
                );
            }

            if (
                $dateTime->format('H:i') < '10:00' ||
                $dateTime->format('H:i') > '19:50'
            ) {
                throw new Exception(
                    "Reservations are only available from 10:00 AM to 7:50 PM."
                );
            }

            if ($guestCount < 1 || $guestCount > 20) {
                throw new Exception("The guest count is invalid.");
            }

            if (!isset($reservation['outside_food_acknowledged']) ||
                (int)$reservation['outside_food_acknowledged'] !== 1) {
                throw new Exception(
                    "Outside food policy acknowledgment is required."
                );
            }

            /* CALCULATE FOOD PAYMENT */

            $foodDeposit = 0;
            $foodDepositPercentage = 0;

            if (!$isReservationOnly && $paymentChoice === 'online_downpayment') {
                $foodDepositPercentage = 30;
                $foodDeposit = round($foodBalance * 0.30, 2);
            } elseif (!$isReservationOnly && $paymentChoice === 'online_full') {
                $foodDepositPercentage = 100;
                $foodDeposit = $foodBalance;
            }

            /* ONE COMBINED ONLINE PAYMENT */

            $combinedAmount = round($feeDue + $foodDeposit, 2);
            $needsOnlinePayment = $combinedAmount > 0;

            if ($needsOnlinePayment) {
                if (!in_array($paymentMethod, ['GCash', 'Bank Transfer'], true)) {
                    throw new Exception(
                        "Please select GCash or Bank Transfer for your online payment."
                    );
                }

                if ($paymentReference === '' || strlen($paymentReference) > 100) {
                    throw new Exception(
                        "Please enter a valid payment reference number."
                    );
                }
            }

            /* START DATABASE TRANSACTION */

            $conn->begin_transaction();
            $transactionStarted = true;

            /*
             * LOCK THE SELECTED TABLE.
             * This helps prevent two customers from booking the same table
             * at overlapping times.
             */

            $tableId = (int)$reservation['table_id'];

            $stmt = $conn->prepare("
                SELECT id, table_name, table_type, min_capacity, max_capacity
                FROM restaurant_tables
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $tableId);
            $stmt->execute();
            $selectedTable = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$selectedTable) {
                throw new Exception(
                    "The selected table is no longer available."
                );
            }

            if (
                (int)$selectedTable['min_capacity'] > $guestCount ||
                (int)$selectedTable['max_capacity'] < $guestCount
            ) {
                throw new Exception(
                    "The selected table cannot accommodate the number of guests."
                );
            }

            if (
                $selectedTable['table_type'] !== $tableType ||
                $selectedTable['table_name'] !== $tableName
            ) {
                throw new Exception(
                    "Your selected table details have changed. Please select a table again."
                );
            }

            /*
             * CHECK OVERLAPPING RESERVATIONS.
             * Each reservation occupies a table for 130 minutes.
             * Completed reservations release the table 10 minutes
             * after completed_at.
             */

            $stmt = $conn->prepare("
                SELECT id
                FROM reservations
                WHERE table_id = ?
                  AND reservation_date = ?
                  AND status IN ('Pending', 'Confirmed', 'Seated', 'Completed')
                  AND reservation_time < ADDTIME(?, '02:10:00')
                  AND (
                    CASE
                      WHEN status = 'Completed' AND completed_at IS NOT NULL
                      THEN ADDTIME(TIME(completed_at), '00:10:00')
                      ELSE ADDTIME(reservation_time, '02:10:00')
                    END
                  ) > ?
                LIMIT 1
            ");

            $stmt->bind_param(
                "isss",
                $tableId,
                $reservationDate,
                $reservationTime,
                $reservationTime
            );

            $stmt->execute();
            $overlap = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($overlap) {
                throw new Exception(
                    "Sorry, this table has already been reserved for that time. Please choose another time."
                );
            }

            /* GET CUSTOMER ACCOUNT ID */

            $userId = isset($_SESSION['customer_id'])
                ? (int)$_SESSION['customer_id']
                : null;

            /* CREATE THE RESERVATION ONLY NOW */

            $reservationStatus = "Pending";
            $bookingType = $isReservationOnly ? "Reservation Only" : "Dine-in Pre-order";
            $specialRequest = $reservation['special_request'] ?? '';
            $outsideFoodAcknowledged = 1;

            $stmt = $conn->prepare("
                INSERT INTO reservations (
                    customer_name,
                    customer_email,
                    customer_phone,
                    user_id,
                    table_id,
                    reservation_date,
                    reservation_time,
                    guest_count,
                    reservation_fee,
                    status,
                    special_request,
                    outside_food_acknowledged,
                    booking_type
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "sssiissidssis",
                $customerName,
                $customerEmail,
                $customerPhone,
                $userId,
                $tableId,
                $reservationDate,
                $reservationTime,
                $guestCount,
                $reservationFee,
                $reservationStatus,
                $specialRequest,
                $outsideFoodAcknowledged,
                $bookingType
            );

            if (!$stmt->execute()) {
                throw new Exception(
                    "Unable to save your reservation: " . $stmt->error
                );
            }

            $reservationId = $conn->insert_id;
            $stmt->close();

            /*
             * UPLOAD PAYMENT PROOF AFTER THE RESERVATION ID EXISTS.
             * The uploaded file will be deleted if the transaction fails.
             */

            if ($needsOnlinePayment) {
                $uploadedFile = uploadPaymentProof(
                    'payment_proof',
                    $reservationId,
                    $error
                );

                if (!$uploadedFile) {
                    throw new Exception(
                        $error ?: "Payment proof is required."
                    );
                }
            }

            $savedProof = $needsOnlinePayment ? $uploadedFile : null;
            $savedReference = $needsOnlinePayment ? $paymentReference : null;
            $orderId = null;
            $verification = $needsOnlinePayment ? 'Pending' : 'Not Submitted';

            if (!$isReservationOnly) {

            /* PREVENT DUPLICATE ORDER */

            $stmt = $conn->prepare("
                SELECT id
                FROM orders
                WHERE reservation_id = ?
                  AND order_type = 'Dine-in'
                  AND order_status != 'Cancelled'
                LIMIT 1
            ");

            $stmt->bind_param("i", $reservationId);
            $stmt->execute();
            $duplicate = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($duplicate) {
                throw new Exception(
                    "An order already exists for this reservation."
                );
            }

            /* INITIAL PAYMENT STATUS */

            $amountPaid = 0;
            $remaining = max(0, round($foodTotal - $amountPaid, 2));
            $paymentStatus = 'Unpaid';

            $orderMethod = $needsOnlinePayment
                ? $paymentMethod
                : ($paymentChoice === 'onsite_cash' ? 'Cash' : 'Card');

            $notes = "Food payment option: " . $paymentChoice .
                ". Reservation fee and food payment are submitted together when online payment is required.";

            $orderType = "Dine-in";
            $orderStatus = "Scheduled";

            $savedProof = $needsOnlinePayment ? $uploadedFile : null;
            $savedReference = $needsOnlinePayment
                ? $paymentReference
                : null;

            /*
             * The reservation fee is not credited as paid yet.
             * It will be credited after staff verifies the payment.
             */

            $feeCredit = 0;

            /* INSERT FOOD ORDER */

            $stmt = $conn->prepare("
                INSERT INTO orders (
                    user_id,
                    reservation_id,
                    order_type,
                    order_status,
                    total_amount,
                    payment_status,
                    payment_method,
                    order_notes,
                    customer_name,
                    customer_email,
                    customer_phone,
                    deposit_percentage,
                    required_deposit,
                    reservation_fee_credit,
                    amount_paid,
                    remaining_balance,
                    payment_verification_status,
                    payment_proof,
                    payment_reference
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "iissdssssssdddddsss",
                $userId,
                $reservationId,
                $orderType,
                $orderStatus,
                $foodTotal,
                $paymentStatus,
                $orderMethod,
                $notes,
                $customerName,
                $customerEmail,
                $customerPhone,
                $foodDepositPercentage,
                $foodDeposit,
                $feeCredit,
                $amountPaid,
                $remaining,
                $verification,
                $savedProof,
                $savedReference
            );

            if (!$stmt->execute()) {
                throw new Exception(
                    "Unable to save your food order: " . $stmt->error
                );
            }

            $orderId = $conn->insert_id;
            $stmt->close();

            /* INSERT FOOD ORDER ITEMS */

            $stmt = $conn->prepare("
                INSERT INTO order_items (
                    order_id,
                    menu_item_id,
                    quantity,
                    item_price
                ) VALUES (?, ?, ?, ?)
            ");

            foreach ($items as $item) {
                $itemId = (int)$item['id'];
                $qty = (int)$item['quantity'];
                $price = (float)$item['price'];

                $stmt->bind_param(
                    "iiid",
                    $orderId,
                    $itemId,
                    $qty,
                    $price
                );

                if (!$stmt->execute()) {
                    throw new Exception(
                        "Unable to save a food order item."
                    );
                }
            }

            $stmt->close();

            } // End Dine-in Pre-order order creation.

            /* SAVE RESERVATION FEE PAYMENT INFORMATION */

            if ($feeDue > 0) {
                $pending = "Pending";

                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET reservation_fee_payment_status = ?,
                        reservation_fee_payment_method = ?,
                        reservation_fee_payment_proof = ?,
                        reservation_fee_payment_reference = ?,
                        reservation_fee_paid_amount = 0
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    "ssssi",
                    $pending,
                    $paymentMethod,
                    $savedProof,
                    $savedReference,
                    $reservationId
                );

                if (!$stmt->execute()) {
                    throw new Exception(
                        "Unable to save reservation payment information."
                    );
                }

                $stmt->close();

            } else {
                $stmt = $conn->prepare("
                    UPDATE reservations
                    SET reservation_fee_payment_status = 'Not Required',
                        reservation_fee_paid_amount = 0
                    WHERE id = ?
                ");

                $stmt->bind_param("i", $reservationId);

                if (!$stmt->execute()) {
                    throw new Exception(
                        "Unable to update reservation payment information."
                    );
                }

                $stmt->close();
            }

            /* COMMIT ALL DATABASE CHANGES */

            $conn->commit();
            $transactionStarted = false;

            /*
             * SAVE THE NEW RESERVATION ID IN THE SESSION
             * ONLY AFTER THE TRANSACTION HAS BEEN SUCCESSFUL.
             */

            $_SESSION['reservation_summary']['id'] = $reservationId;

            /* CREATE RECEIPT */

            $receiptItems = [];

            foreach ($items as $item) {
                $receiptItems[] = [
                    'name' => $item['item_name'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'subtotal' => $item['subtotal']
                ];
            }

            $choiceLabels = [
                'online_downpayment' => 'Online Downpayment (30%)',
                'online_full' => 'Online Full Payment',
                'onsite_cash' => 'Cash After Meal',
                'onsite_card' => 'Card After Meal'
            ];

            $_SESSION['dinein_order_success'] = [
                'order_id' => $orderId,
                'booking_type' => $bookingType,
                'receipt_date' => date('F d, Y h:i A'),
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone,
                'date' => $displayDate,
                'time' => $displayTime,
                'table' => $tableName,
                'table_type' => $tableType,
                'guests' => $guestCount,
                'items' => $receiptItems,
                'food_total' => $foodTotal,
                'has_food_order' => !$isReservationOnly,
                'base_reservation_fee' => $baseReservationFee,
                'extra_guest_count' => $extraGuestCount,
                'extra_guest_rate' => $extraGuestRate,
                'extra_guest_fee' => $extraGuestFee,
                'reservation_fee' => $reservationFee,
                'fee_credit' => $feeCredit,
                'fee_due' => $feeDue,
                'food_balance' => max(
                    0,
                    round($foodBalance - $foodDeposit, 2)
                ),
                'food_deposit' => $foodDeposit,
                'food_deposit_percentage' => $foodDepositPercentage,
                'combined_amount' => $combinedAmount,
                'payment_choice' => $isReservationOnly ? 'Reservation Fee Only' : $choiceLabels[$paymentChoice],
                'payment_method' => $needsOnlinePayment ? $paymentMethod : 'No payment required',
                'payment_reference' => $savedReference,
                'verification' => $verification,
                'reservation_verification' => $feeDue > 0
                    ? 'Pending'
                    : 'Not Required'
            ];

            unset($_SESSION['dinein_cart']);

            header("Location: dinein_checkout.php?success=1");
            exit;

        } catch (Exception $ex) {

            if ($transactionStarted) {
                $conn->rollback();
            }

            /* DELETE UPLOADED PROOF IF CHECKOUT FAILED */

            if ($uploadedFile) {
                $path = __DIR__ . "/" . $uploadedFile;

                if (is_file($path)) {
                    unlink($path);
                }
            }

            $error = $ex->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Checkout | Bella Vista Dining</title>
<link rel="stylesheet" href="assets/style.css">

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    background: #fbf9f5;
    color: #493a30;
    font-family: Arial, sans-serif;
}

.container {
    width: 90%;
    max-width: 1050px;
    margin: auto;
}

.checkout-page { padding: 50px 0 80px; }

.heading { text-align: center; margin-bottom: 30px; }
.heading small { color: #a1846b; letter-spacing: 4px; font-size: 11px; font-weight: bold; }
.heading h1 { color: #513729; font: normal 40px Georgia, serif; margin: 12px 0; }
.heading p { color: #806c5b; font-size: 13px; }

.grid {
    display: grid;
    grid-template-columns: 1.15fr .85fr;
    gap: 22px;
    align-items: start;
}

.card, .receipt, .message {
    background: #fffdf9;
    border: 1px solid #e9dfd2;
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 20px;
}

.card h2, .receipt h3 {
    color: #513729;
    font: normal 21px Georgia, serif;
    margin: 0 0 18px;
}

.card h3 { color: #513729; font: normal 17px Georgia, serif; margin-top: 22px; }

.details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.detail {
    background: #f7f2eb;
    padding: 12px;
    border-radius: 6px;
    overflow-wrap: anywhere;
}

.detail span, .detail strong { display: block; }
.detail span { color: #907c6a; font-size: 11px; }
.detail strong { color: #513729; font-size: 13px; margin-top: 5px; }

.line {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #eee5da;
    font-size: 13px;
}

.line strong { color: #513729; white-space: nowrap; }
.total {
    border-top: 1px solid #e8ddd0;
    border-bottom: 0;
    margin-top: 10px;
    padding-top: 16px;
    font-size: 16px;
    font-weight: bold;
}

.notice {
    background: #f6f0e8;
    border: 1px solid #e6d8c8;
    border-radius: 7px;
    padding: 15px;
    margin-top: 15px;
    color: #695544;
    font-size: 12px;
    line-height: 1.8;
}

label.field {
    display: block;
    margin: 17px 0 8px;
    color: #594535;
    font-size: 13px;
    font-weight: bold;
}

input[type="text"], input[type="file"] {
    width: 100%;
    padding: 12px;
    border: 1px solid #ded4c8;
    border-radius: 6px;
    background: white;
}

.options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-top: 12px;
}

.option {
    display: block;
    padding: 14px;
    background: #f8f4ee;
    border: 1px solid #e7dacc;
    border-radius: 7px;
    color: #513729;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
}

.option input { accent-color: #78543a; margin-right: 6px; }
.option:has(input:checked) { background: #f1e8dc; border-color: #78543a; }

.policy {
    display: flex;
    gap: 10px;
    margin: 20px 0;
    padding: 14px;
    background: #f8f4ee;
    border: 1px solid #e7dacc;
    border-radius: 7px;
    font-size: 12px;
    line-height: 1.7;
}

.policy input { margin-top: 4px; accent-color: #78543a; }

.button {
    display: block;
    width: 100%;
    padding: 15px;
    background: #513729;
    color: white;
    border: 0;
    border-radius: 5px;
    text-align: center;
    text-decoration: none;
    font-size: 13px;
    cursor: pointer;
}

.button:hover { background: #78543a; }

.error {
    background: #fdf0ed;
    border: 1px solid #e8b8b2;
    color: #a33226;
    padding: 13px;
    margin-bottom: 20px;
    border-radius: 6px;
    font-size: 13px;
}

.message { max-width: 650px; margin: auto; text-align: center; }
.message h2 { color: #513729; font: normal 27px Georgia, serif; }
.message p { color: #806c5b; font-size: 13px; line-height: 1.8; }

/* RECEIPT */

.receipt {
    max-width: 780px;
    margin: auto;
    padding: 40px;
    color: #493a30;
}

.receipt-header { text-align: center; }
.receipt-header h1 { color: #513729; font: normal 34px Georgia, serif; margin: 0; }
.receipt-header p { color: #a1846b; font-size: 11px; letter-spacing: 3px; }

.receipt-header .status {
    display: inline-block;
    padding: 7px 15px;
    background: #f2ede5;
    border: 1px solid #dfd0bd;
    color: #78543a;
    font-size: 11px;
    font-weight: bold;
}

.receipt h3 {
    margin-top: 25px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e9dfd2;
}

.receipt .line { font-size: 12px; }

.receipt table { width: 100%; border-collapse: collapse; font-size: 11px; }
.receipt th, .receipt td {
    padding: 10px 6px;
    border-bottom: 1px solid #eee5da;
    text-align: left;
}

.receipt th { background: #f4ede4; color: #513729; }
.receipt th:not(:first-child), .receipt td:not(:first-child) { text-align: right; }

.receipt-note {
    margin-top: 25px;
    padding: 15px;
    background: #f7f2eb;
    border: 1px solid #e5d8c8;
    border-radius: 6px;
    color: #695544;
    font-size: 12px;
    line-height: 1.8;
}

.receipt-footer {
    text-align: center;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid #e9dfd2;
    color: #78543a;
    font: normal 18px Georgia, serif;
}

.receipt-actions {
    max-width: 780px;
    margin: 0 auto 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.receipt-actions p { color: #806c5b; font-size: 13px; }
.receipt-actions .button { width: auto; padding: 13px 22px; }

@media(max-width: 750px) {
    .grid { grid-template-columns: 1fr; }
    .card { padding: 20px; }
    .receipt { padding: 22px; }
}

@media(max-width: 480px) {
    .details, .options { grid-template-columns: 1fr; }
    .receipt-actions { flex-direction: column; align-items: stretch; }
    .receipt-actions .button { width: 100%; }
    .receipt table { font-size: 9px; }
    .receipt th, .receipt td { padding: 8px 3px; }
}

@page { size: A4; margin: 12mm; }

@media print {
    body { background: white; }
    .navbar, .footer, .no-print, .heading { display: none !important; }
    .checkout-page { padding: 0; }
    .container { width: 100%; max-width: none; }
    .receipt { border: 0; box-shadow: none; padding: 10px; max-width: none; }
    .receipt-note, .receipt th {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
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
            <a href="landing.php">Home</a>
            <a href="landing.php#about">Our Story</a>
            <a href="menu.php">Menu</a>
            <a href="reservation.php">Reserve</a>
            <a href="tables.php">Our Tables</a>
            <a href="dinein_cart.php">My Order</a>
            <a href="login.php" class="staff-link">Staff Portal</a>
        </div>
    </div>
</nav>

<main class="checkout-page">
<div class="container">

<header class="heading">
    <small>COMPLETE YOUR BOOKING</small>
    <h1>Reservation Checkout</h1>
    <p><?= $isReservationOnly ? 'Review your reservation before submitting.' : 'Review your reservation and food order before submitting.' ?></p>
</header>

<?php if ($success && $receipt): ?>

    <div class="receipt-actions no-print">
        <p><?= !empty($receipt['has_food_order']) ? 'Your reservation and food order have been submitted.' : 'Your reservation-only booking has been submitted.' ?></p>
        <button class="button" onclick="window.print()">PRINT RECEIPT</button>
    </div>

    <div class="receipt">
        <div class="receipt-header">
            <h1>Bella Vista Dining</h1>
            <p>FARM · TABLE · SOUL</p>
            <p><?= !empty($receipt['has_food_order']) ? 'RESERVATION & FOOD ORDER RECEIPT' : 'RESERVATION CONFIRMATION RECEIPT' ?></p>
            <span class="status">RESERVATION SUBMITTED</span>
        </div>

        <h3>Receipt Information</h3>
        <?php if (!empty($receipt['order_id'])): ?>
            <div class="line"><span>Order Number</span><strong>#<?= (int)$receipt['order_id'] ?></strong></div>
        <?php endif; ?>
        <div class="line"><span>Receipt Date</span><strong><?= e($receipt['receipt_date']) ?></strong></div>

        <h3>Customer Information</h3>
        <?php foreach ([
            'Customer Name' => $receipt['customer_name'],
            'Email' => $receipt['customer_email'],
            'Contact Number' => $receipt['customer_phone']
        ] as $label => $value): ?>
            <div class="line"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
        <?php endforeach; ?>

        <h3>Reservation Details</h3>
        <?php foreach ([
            'Reservation Date' => $receipt['date'],
            'Reservation Time' => $receipt['time'],
            'Table' => $receipt['table'],
            'Table Type' => $receipt['table_type'],
            'Guests' => $receipt['guests'],
            'Booking Type' => $receipt['booking_type']
        ] as $label => $value): ?>
            <div class="line"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
        <?php endforeach; ?>

        <?php if (!empty($receipt['has_food_order'])): ?>
        <h3>Food Order</h3>
        <table>
            <thead>
                <tr><th>Item</th><th>Qty</th><th>Price</th><th>Subtotal</th></tr>
            </thead>
            <tbody>
                <?php foreach ($receipt['items'] as $item): ?>
                    <tr>
                        <td><?= e($item['name']) ?></td>
                        <td><?= (int)$item['quantity'] ?></td>
                        <td><?= peso($item['price']) ?></td>
                        <td><?= peso($item['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php endif; ?>

        <h3>Complete Cost Breakdown</h3>
        <?php
        $receiptCosts = [
            'Total Reservation Fee' => $receipt['reservation_fee'],
            'Reservation Fee Included in Online Payment' => $receipt['fee_due'],
            'Total Online Payment Submitted' => $receipt['combined_amount']
        ];
        if (!empty($receipt['has_food_order'])) {
            $receiptCosts = [
                'Food Total' => $receipt['food_total'],
                'Total Reservation Fee' => $receipt['reservation_fee'],
                'Previously Verified Reservation Fee Credit' => $receipt['fee_credit'],
                'Reservation Fee Included in Online Payment' => $receipt['fee_due'],
                'Food Payment Included in Online Payment' => $receipt['food_deposit'],
                'Total Online Payment Submitted' => $receipt['combined_amount'],
                'Food Balance After Payment Verification' => $receipt['food_balance']
            ];
        }
        foreach ($receiptCosts as $label => $value):
        ?>
            <div class="line">
                <span><?= e($label) ?></span>
                <strong><?= peso($value) ?></strong>
            </div>
        <?php endforeach; ?>

        <h3>Payment Details</h3>
        <div class="line">
            <span>Selected Payment Option</span>
            <strong><?= e($receipt['payment_choice']) ?></strong>
        </div>
        <div class="line">
            <span>Payment Method</span>
            <strong><?= e($receipt['payment_method']) ?></strong>
        </div>
        <div class="line">
            <span>Payment Reference</span>
            <strong><?= e($receipt['payment_reference'] ?: 'Not applicable') ?></strong>
        </div>
        <div class="line">
            <span>Online Payment Verification</span>
            <strong><?= e($receipt['verification']) ?></strong>
        </div>
        <div class="line">
            <span>Reservation Fee Verification</span>
            <strong><?= e($receipt['reservation_verification']) ?></strong>
        </div>

        <div class="receipt-note">
            <strong>IMPORTANT REMINDERS</strong>
            <?php if ($receipt['fee_due'] > 0): ?>
                <p>Your reservation fee payment is not considered paid until restaurant staff verifies the submitted proof.</p>
            <?php endif; ?>
            <?php if (!empty($receipt['has_food_order'])): ?>
                <p>The reservation fee will be credited toward your food bill after verification.</p>
                <p>Any remaining food balance must be settled at the restaurant after your meal if you selected a downpayment or onsite payment.</p>
                <p>Your pre-ordered food will be sent to the kitchen after staff marks your reservation as Seated.</p>
            <?php else: ?>
                <p>This is a reservation-only booking. No food order was created.</p>
            <?php endif; ?>
        </div>

        <div class="receipt-footer">Thank you for choosing Bella Vista Dining!</div>
    </div>

    <div class="receipt-actions no-print" style="margin-top:20px;">
        <a href="landing.php" class="button">RETURN TO HOME</a>
        <button class="button" onclick="window.print()">PRINT RECEIPT</button>
    </div>

<?php elseif ($existingOrder): ?>

    <div class="message">
        <h2>Order Already Submitted</h2>
        <p>An order already exists for this reservation.</p>
        <div class="notice">
            <strong>Order Number:</strong> #<?= (int)$existingOrder['id'] ?><br>
            <strong>Order Status:</strong> <?= e($existingOrder['order_status']) ?><br>
            <strong>Payment Status:</strong> <?= e($existingOrder['payment_status']) ?><br>
            <strong>Payment Verification:</strong> <?= e($existingOrder['payment_verification_status']) ?><br>
            <strong>Remaining Balance:</strong> <?= peso($existingOrder['remaining_balance']) ?>
        </div>
        <a href="landing.php" class="button">RETURN TO HOME</a>
    </div>

<?php else: ?>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
    <div class="grid">

        <div>
            <section class="card">
                <h2>Reservation Details</h2>
                <div class="details">
                    <?php foreach ([
                        'Customer' => $customerName,
                        'Table' => $tableName,
                        'Date' => $displayDate,
                        'Time' => $displayTime,
                        'Guests' => $guestCount,
                        'Table Type' => $tableType
                    ] as $label => $value): ?>
                        <div class="detail">
                            <span><?= e($label) ?></span>
                            <strong><?= e($value) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if (!$isReservationOnly): ?>
            <section class="card">
                <h2>Your Food Order</h2>
                <?php foreach ($items as $item): ?>
                    <div class="line">
                        <span>
                            <strong><?= e($item['item_name']) ?></strong><br>
                            <?= (int)$item['quantity'] ?> × <?= peso($item['price']) ?>
                        </span>
                        <strong><?= peso($item['subtotal']) ?></strong>
                    </div>
                <?php endforeach; ?>

                <div class="line total">
                    <span>Food Total</span>
                    <strong><?= peso($foodTotal) ?></strong>
                </div>

                <?php if ($minimumOrder > 0): ?>
                    <div class="notice">
                        Standard tables require a minimum food order of
                        <strong><?= peso($minimumOrder) ?></strong>.
                    </div>
                <?php endif; ?>
            </section>
            <?php else: ?>
            <section class="card">
                <h2>Booking Type</h2>
                <p style="font-size:13px;color:#806c5b;line-height:1.8;">You selected Reservation Only. No food selection or food order is required. You will only pay the reservation fee, if applicable.</p>
            </section>
            <?php endif; ?>
        </div>

        <div>
            <section class="card">
                <h2>Complete Cost Breakdown</h2>

                <?php
                $checkoutCosts = [
                    'Base Reservation Fee' => $baseReservationFee,
                    'Additional Guests (' . $extraGuestCount . ' × ' . peso($extraGuestRate) . ')' => $extraGuestFee,
                    'Total Reservation Fee' => $reservationFee,
                    'Reservation Fee Still Due' => $feeDue
                ];
                if (!$isReservationOnly) {
                    $checkoutCosts = [
                        'Food Total' => $foodTotal,
                        'Base Reservation Fee' => $baseReservationFee,
                        'Additional Guests (' . $extraGuestCount . ' × ' . peso($extraGuestRate) . ')' => $extraGuestFee,
                        'Total Reservation Fee' => $reservationFee,
                        'Previously Verified Fee' => $previouslyPaid,
                        'Reservation Fee Still Due' => $feeDue,
                        'Food Balance After Verified Fee Credit' => $foodBalance
                    ];
                }
                foreach ($checkoutCosts as $label => $value):
                ?>
                    <div class="line">
                        <span><?= e($label) ?></span>
                        <strong><?= peso($value) ?></strong>
                    </div>
                <?php endforeach; ?>

                <div class="notice">
                    <?php if ($isReservationOnly): ?>
                        Your booking does not include a food order. Only the reservation fee, if applicable, is payable.
                    <?php else: ?>
                        Your reservation fee will be credited toward your food bill after staff verifies your payment.
                    <?php endif; ?>
                </div>
            </section>

            <section class="card">
                <h2>Payment Options</h2>

                <p style="font-size:13px;color:#806c5b;">
                    <?php if ($isReservationOnly): ?>
                        Reservation fee payments must be submitted online using GCash or Bank Transfer.
                    <?php else: ?>
                        Choose whether to pay your food bill online or settle it after your meal.
                    <?php endif; ?>
                </p>

                <?php if (!$isReservationOnly): ?>
                <div class="options">
                    <label class="option">
                        <input type="radio" name="payment_choice" value="online_downpayment"
                            <?= $paymentChoice === 'online_downpayment' ? 'checked' : '' ?>>
                        Online Downpayment (30%)
                    </label>

                    <label class="option">
                        <input type="radio" name="payment_choice" value="online_full"
                            <?= $paymentChoice === 'online_full' ? 'checked' : '' ?>>
                        Online Full Payment
                    </label>

                    <label class="option">
                        <input type="radio" name="payment_choice" value="onsite_cash"
                            <?= $paymentChoice === 'onsite_cash' ? 'checked' : '' ?>>
                        Cash After Meal
                    </label>

                    <label class="option">
                        <input type="radio" name="payment_choice" value="onsite_card"
                            <?= $paymentChoice === 'onsite_card' ? 'checked' : '' ?>>
                        Card After Meal
                    </label>
                </div>
                <?php endif; ?>

                <h3>Online Payment Breakdown</h3>

                <div class="line">
                    <span>Reservation Fee Still Due</span>
                    <strong id="feeDueDisplay"><?= peso($feeDue) ?></strong>
                </div>

                <?php if (!$isReservationOnly): ?>
                <div class="line">
                    <span>Food Payment</span>
                    <strong id="foodDepositDisplay">₱0.00</strong>
                </div>
                <?php endif; ?>

                <div class="line total">
                    <span>Total Amount to Pay Online</span>
                    <strong id="combinedAmountDisplay">₱<?= number_format($feeDue, 2) ?></strong>
                </div>

                <div id="onlinePaymentSection">
                    <div class="notice">
                        <strong><?= $isReservationOnly ? 'Reservation Fee Payment' : 'One Combined Online Payment' ?></strong><br>
                        <?= $isReservationOnly
                            ? 'Pay the reservation fee using GCash or Bank Transfer. Submit your reference number and payment proof for staff verification.'
                            : 'Pay the displayed total using GCash or Bank Transfer. Submit one reference number and one payment proof. Staff will verify the payment in one step.' ?>
                    </div>

                    <h3>Choose Payment Method</h3>

                    <div class="options">
                        <label class="option">
                            <input type="radio" name="payment_method" value="GCash"
                                <?= $paymentMethod === 'GCash' ? 'checked' : '' ?>>
                            GCash
                        </label>

                        <label class="option">
                            <input type="radio" name="payment_method" value="Bank Transfer"
                                <?= $paymentMethod === 'Bank Transfer' ? 'checked' : '' ?>>
                            Bank Transfer
                        </label>
                    </div>

                    <div class="notice" id="gcashDetails">
                        <strong>GCash Details</strong><br>
                        Account Name: Bella Vista Dining (Sample Account)<br>
                        GCash Number: 09XX-XXX-XXXX<br>
                        <em>Sample details for proposal and testing only.</em>
                    </div>

                    <div class="notice" id="bankDetails" style="display:none;">
                        <strong>Bank Transfer Details</strong><br>
                        Bank: Sample Bank<br>
                        Account Name: Bella Vista Dining (Sample Account)<br>
                        Account Number: XXXX-XXXX-XXXX<br>
                        <em>Sample details for proposal and testing only.</em>
                    </div>

                    <label class="field" for="payment_reference">Payment Reference Number</label>
                    <input
                        type="text"
                        name="payment_reference"
                        id="payment_reference"
                        maxlength="100"
                        value="<?= e($paymentReference) ?>"
                        placeholder="Enter your payment reference"
                    >

                    <label class="field" for="payment_proof">Payment Proof</label>
                    <input
                        type="file"
                        name="payment_proof"
                        id="payment_proof"
                        accept=".jpg,.jpeg,.png,.pdf"
                    >

                    <p style="font-size:11px;color:#907c6a;">
                        JPG, PNG, or PDF. Maximum 5 MB.
                    </p>
                </div>

                <div id="onsitePaymentSection" class="notice" style="display:none;">
                    <strong>Onsite Food Payment</strong><br>
                    You will settle your food bill with restaurant staff after your meal.
                    Staff will record the actual amount received.
                    <span id="onsiteFeeMessage"></span>
                </div>

                <div class="notice">
                    <strong>Payment Reminder</strong><br>
                    Online payments are not considered paid until staff verifies the submitted proof. Any remaining food balance must be settled at the restaurant.
                </div>

                <label class="policy">
                    <input type="checkbox" name="policy_acknowledged" value="1" required>
                    <span>
                        I confirm that my reservation<?= $isReservationOnly ? '' : ' and food order' ?> is correct.
                        I understand that any required online payment must be verified by restaurant staff
                        <?= $isReservationOnly ? '.' : 'and that any remaining food balance must be settled at the restaurant.' ?>
                    </span>
                </label>

                <button type="submit" class="button">
                    <?= $isReservationOnly ? 'SUBMIT RESERVATION' : 'SUBMIT RESERVATION AND FOOD ORDER' ?>
                </button>
            </section>
        </div>

    </div>
    </form>

<?php endif; ?>

</div>
</main>

<footer class="footer">
    <div class="container footer-content">
        <div class="logo">
            <h2 style="color:white;">Bella Vista</h2>
            <span>FARM · TABLE · SOUL</span>
        </div>
        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM<br>
            © <?= date('Y') ?> Bella Vista Dining
        </p>
    </div>
</footer>

<script>
const feeDue = <?= json_encode($feeDue) ?>;
const foodBalance = <?= json_encode($foodBalance) ?>;

const paymentChoices = document.querySelectorAll('[name="payment_choice"]');
const onlineSection = document.getElementById('onlinePaymentSection');
const onsiteSection = document.getElementById('onsitePaymentSection');

const referenceInput = document.getElementById('payment_reference');
const proofInput = document.getElementById('payment_proof');

const foodDepositDisplay = document.getElementById('foodDepositDisplay');
const combinedAmountDisplay = document.getElementById('combinedAmountDisplay');
const onsiteFeeMessage = document.getElementById('onsiteFeeMessage');

const gcashDetails = document.getElementById('gcashDetails');
const bankDetails = document.getElementById('bankDetails');

function money(amount) {
    return '₱' + amount.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function updatePaymentMethod() {
    const selected = document.querySelector('[name="payment_method"]:checked');
    const method = selected ? selected.value : 'GCash';

    if (gcashDetails) {
        gcashDetails.style.display = method === 'GCash' ? 'block' : 'none';
    }

    if (bankDetails) {
        bankDetails.style.display = method === 'Bank Transfer' ? 'block' : 'none';
    }
}

function updatePaymentChoice() {
    const selected = document.querySelector('[name="payment_choice"]:checked');
    const choice = selected ? selected.value : 'onsite_cash';

    let foodDeposit = 0;

    if (choice === 'online_downpayment') {
        foodDeposit = Math.round(foodBalance * 0.30 * 100) / 100;
    } else if (choice === 'online_full') {
        foodDeposit = foodBalance;
    }

    const combinedAmount = Math.round((feeDue + foodDeposit) * 100) / 100;
    const needsOnlinePayment = combinedAmount > 0;

    foodDepositDisplay.textContent = money(foodDeposit);
    combinedAmountDisplay.textContent = money(combinedAmount);

    onlineSection.style.display = needsOnlinePayment ? 'block' : 'none';
    onsiteSection.style.display =
        (!<?= $isReservationOnly ? 'true' : 'false' ?> &&
         (choice === 'onsite_cash' || choice === 'onsite_card')) ? 'block' : 'none';

    referenceInput.required = needsOnlinePayment;
    proofInput.required = needsOnlinePayment;

    onsiteFeeMessage.textContent = feeDue > 0
        ? ' Your reservation fee must still be paid online before your reservation can be completed.'
        : ' No online payment is required for this selection.';

    updatePaymentMethod();
}

paymentChoices.forEach(radio => {
    radio.addEventListener('change', updatePaymentChoice);
});

document.querySelectorAll('[name="payment_method"]').forEach(radio => {
    radio.addEventListener('change', updatePaymentMethod);
});

updatePaymentChoice();
</script>

</body>
</html>
