

<?php
date_default_timezone_set('Asia/Manila');
require_once "db.php";

$tz = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $tz);
$earliest = $now->modify('+1 hour');

$error = "";

// Retrieve previously entered reservation details.
// These remain available when the customer returns from food selection.
$draft = $_SESSION['reservation_summary'] ?? [];

$selectedTableId = (int)(
    $_POST['table_id']
    ?? $_GET['table_id']
    ?? $draft['table_id']
    ?? 0
);

// Identify the logged-in customer.
$customerId = isset($_SESSION['customer_id'])
    ? (int)$_SESSION['customer_id']
    : null;

$isCustomerLoggedIn = $customerId !== null && $customerId > 0;

$accountName = $_SESSION['customer_name'] ?? '';
$accountEmail = $_SESSION['customer_email'] ?? '';

// Prevent guests from submitting reservations.
if (isset($_POST['submit_reservation']) && !$isCustomerLoggedIn) {
    $error = "Please sign in or create an account before making a reservation.";
}

/* =========================================
   AJAX: GET AVAILABLE TIMES
========================================= */

if (($_POST['action'] ?? '') === 'get_available_times') {
    header('Content-Type: application/json');

    if (!$isCustomerLoggedIn) {
        http_response_code(401);

        echo json_encode([
            'success' => false,
            'message' => 'Please sign in or create an account before making a reservation.'
        ]);
        exit;
    }

    $date = $_POST['date'] ?? '';
    $guests = (int)($_POST['guests'] ?? 0);

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        !$dt ||
        (is_array($dateErrors) &&
        ($dateErrors['warning_count'] || $dateErrors['error_count'])) ||
        $dt->format('Y-m-d') !== $date ||
        $dt->format('N') == 1 ||
        $guests < 1 || $guests > 20 ||
        $date < $now->format('Y-m-d')
    ) {
        echo json_encode([
            'success' => false,
            'message' => 'Please select a valid date and guest count.'
        ]);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT id, table_name, table_type
        FROM restaurant_tables
        WHERE min_capacity <= ?
          AND max_capacity >= ?
        ORDER BY FIELD(table_type, 'Standard', 'Family', 'VIP'), table_name
    ");

    $stmt->bind_param("ii", $guests, $guests);
    $stmt->execute();

    $tablesForDate = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT table_id, reservation_time, status, completed_at
        FROM reservations
        WHERE reservation_date = ?
          AND status IN ('Pending', 'Confirmed', 'Seated', 'Completed')
    ");

    $stmt->bind_param("s", $date);
    $stmt->execute();

    $reservations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $tableResults = [];

    foreach ($tablesForDate as $table) {
        $slots = [];

        for ($minutes = 600; $minutes <= 1190; $minutes += 10) {
            $hour = floor($minutes / 60);
            $minute = $minutes % 60;
            $time = sprintf('%02d:%02d', $hour, $minute);

            $slotStart = new DateTimeImmutable("$date $time", $tz);
            $slotEnd = $slotStart->modify('+130 minutes');

            $available = true;

            if ($slotStart < $earliest) {
                $available = false;
            }

            if ($available) {
                foreach ($reservations as $reservation) {
                    if ((int)$reservation['table_id'] !== (int)$table['id']) {
                        continue;
                    }

                    $reservationStart = new DateTimeImmutable(
                        "$date " . $reservation['reservation_time'],
                        $tz
                    );

                    if (
                        $reservation['status'] === 'Completed' &&
                        !empty($reservation['completed_at'])
                    ) {
                        $reservationEnd = (new DateTimeImmutable(
                            $reservation['completed_at'],
                            $tz
                        ))->modify('+10 minutes');
                    } else {
                        $reservationEnd = $reservationStart->modify('+130 minutes');
                    }

                    if (
                        $reservationStart < $slotEnd &&
                        $reservationEnd > $slotStart
                    ) {
                        $available = false;
                        break;
                    }
                }
            }

            $slots[] = [
                'time' => $time,
                'available' => $available
            ];
        }

        $tableResults[] = [
            'id' => $table['id'],
            'name' => $table['table_name'],
            'type' => $table['table_type'],
            'slots' => $slots
        ];
    }

    echo json_encode([
        'success' => true,
        'tables' => $tableResults
    ]);
    exit;
}

/* =========================================
   PROCESS RESERVATION
   SAVE TEMPORARILY IN SESSION ONLY
========================================= */

if (isset($_POST['submit_reservation']) && $isCustomerLoggedIn) {

    $name = trim($_POST['customer_name'] ?? '');
    $email = trim($_POST['customer_email'] ?? '');
    $phone = trim($_POST['customer_phone'] ?? '');
    $date = $_POST['reservation_date'] ?? '';
    $time = $_POST['reservation_time'] ?? '';
    $guests = (int)($_POST['guest_count'] ?? 0);
    $tableId = (int)($_POST['table_id'] ?? 0);
    $request = trim($_POST['special_request'] ?? '');
    $ack = isset($_POST['outside_food_acknowledged']) ? 1 : 0;

    if (
        !$name ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !$phone ||
        $guests < 1 ||
        $guests > 20 ||
        !$date ||
        !$time ||
        $tableId < 1 ||
        !$ack
    ) {
        $error = "Please complete all required fields.";

    } else {

        $dt = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            "$date $time",
            $tz
        );

        $dateErrors = DateTimeImmutable::getLastErrors();

        $invalidDate = is_array($dateErrors) &&
            ($dateErrors['warning_count'] || $dateErrors['error_count']);

        if (
            !$dt ||
            $invalidDate ||
            $dt->format('Y-m-d H:i') !== "$date $time"
        ) {
            $error = "Please select a valid date and time.";

        } elseif ($dt->format('N') == 1) {
            $error = "The restaurant is closed every Monday.";

        } elseif ($time < '10:00' || $time > '19:50') {
            $error = "Reservations are available from 10:00 AM to 7:50 PM only.";

        } elseif ((int)substr($time, 3, 2) % 10 !== 0) {
            $error = "Reservation times must follow 10-minute intervals.";

        } elseif ($dt < $earliest) {
            $error = "Reservations must be made at least one hour ahead.";

        } else {

            try {

                // Check the selected table and its capacity.
                $stmt = $conn->prepare("
                    SELECT id, table_name, table_type,
                           min_capacity, max_capacity
                    FROM restaurant_tables
                    WHERE id = ?
                      AND min_capacity <= ?
                      AND max_capacity >= ?
                ");

                $stmt->bind_param("iii", $tableId, $guests, $guests);
                $stmt->execute();

                $table = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$table) {
                    throw new Exception(
                        "The selected table cannot accommodate your guests."
                    );
                }

                // Recheck availability.
                $stmt = $conn->prepare("
                    SELECT id
                    FROM reservations
                    WHERE table_id = ?
                      AND reservation_date = ?
                      AND status IN ('Pending', 'Confirmed', 'Seated', 'Completed')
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
                    "isss",
                    $tableId,
                    $date,
                    $time,
                    $time
                );

                $stmt->execute();
                $conflict = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($conflict) {
                    throw new Exception(
                        "This table is no longer available at that time. Please select another time."
                    );
                }

                // Calculate reservation fees.
                $type = $table['table_type'];
                $fee = 0;
                $minimumOrder = 0;
                $extraPersonFee = 0;

                if ($type === 'Standard') {
                    $minimumOrder = 1000;

                } elseif ($type === 'Family') {
                    $fee = 500;

                } elseif ($type === 'VIP') {
                    $extraPersonFee = max(0, $guests - 15) * 300;
                    $fee = 2500 + $extraPersonFee;

                } else {
                    throw new Exception("Invalid table category.");
                }

                /*
                 * IMPORTANT:
                 * Do not INSERT into reservations here.
                 * Do not create a reservation ID here.
                 * Do not commit a reservation transaction here.
                 *
                 * Store the details temporarily in the session.
                 * The actual reservation will be inserted only
                 * when the customer completes final checkout.
                 */

                $bookingChoice = $_POST['submit_reservation'] ?? 'preorder';
                $bookingType = ($bookingChoice === 'reservation_only')
                    ? 'Reservation Only'
                    : 'Dine-in Pre-order';

                $_SESSION['reservation_summary'] = [
                    'booking_type' => $bookingType,
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,

                    'date' => $date,
                    'time' => $time,

                    'guests' => $guests,

                    'table_type' => $type,
                    'table_name' => $table['table_name'],
                    'table_id' => $tableId,

                    'fee' => $fee,
                    'base_fee' => $type === 'VIP' ? 2500 : $fee,
                    'extra_person_fee' => $extraPersonFee,
                    'minimum_order' => $minimumOrder,

                    'special_request' => $request,
                    'outside_food_acknowledged' => $ack
                ];

                // Continue to the correct next step without saving yet.
                if ($bookingType === 'Reservation Only') {
                    // Reservation-only customers skip food selection.
                    unset($_SESSION['dinein_cart']);
                    header("Location: dinein_checkout.php");
                } else {
                    header("Location: dinein_menu.php");
                }
                exit;

            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    }
}

/* =========================================
   RESTORE PREVIOUSLY ENTERED FORM VALUES
========================================= */

$formName = $_POST['customer_name']
    ?? $draft['name']
    ?? $accountName;

$formEmail = $_POST['customer_email']
    ?? $draft['email']
    ?? $accountEmail;

$formPhone = $_POST['customer_phone']
    ?? $draft['phone']
    ?? '';

$formDate = $_POST['reservation_date']
    ?? $draft['date']
    ?? '';

$formTime = $_POST['reservation_time']
    ?? $draft['time']
    ?? '';

$formGuests = $_POST['guest_count']
    ?? $draft['guests']
    ?? '2';

$formRequest = $_POST['special_request']
    ?? $draft['special_request']
    ?? $draft['request']
    ?? '';

$formAck = isset($_POST['submit_reservation'])
    ? isset($_POST['outside_food_acknowledged'])
    : !empty($draft['outside_food_acknowledged']);

// Restore the selected table's display name.
$formTableDisplay = '';

if ($selectedTableId > 0) {
    $stmt = $conn->prepare("
        SELECT table_name, table_type
        FROM restaurant_tables
        WHERE id = ?
    ");

    $stmt->bind_param("i", $selectedTableId);
    $stmt->execute();

    $selectedTable = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($selectedTable) {
        $formTableDisplay =
            $selectedTable['table_name'] . ' - ' .
            $selectedTable['table_type'];
    }
}

// Load tables for display and capacity information.
$result = $conn->query("
    SELECT id, table_name, table_type, min_capacity, max_capacity
    FROM restaurant_tables
    ORDER BY FIELD(table_type, 'Standard', 'Family', 'VIP'), table_name
");

if (!$result) {
    die("Table error: " . $conn->error);
}

$tables = $result->fetch_all(MYSQLI_ASSOC);
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reserve a Table | Bella Vista Dining</title>
<link rel="stylesheet" href="assets/style.css">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f4ee;
    color: #493a30;
    font-family: Arial, sans-serif;
    line-height: 1.6;
}

/* NAVIGATION */

.navbar {
    position: sticky;
    top: 0;
    z-index: 100;
    background: #fffdf9;
    border-bottom: 1px solid #eee5da;
}

.navbar .container {
    width: 90%;
    max-width: 1180px;
    margin: auto;
}

.nav-content {
    min-height: 88px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
}

.logo h2 {
    margin: 0;
    font: normal 28px Georgia, serif;
    color: #513729;
}

.logo span {
    display: block;
    margin-top: 2px;
    font-size: 10px;
    letter-spacing: 3px;
    color: #a1846b;
}

.nav-links {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 22px;
}

.nav-links a {
    text-decoration: none;
    color: #5e4b3e;
    font-size: 13px;
    font-weight: bold;
    transition: color .2s;
}

.nav-links a:hover {
    color: #a1846b;
}

/* SAME SIGN IN / LOG OUT BUTTON SIZE */

.nav-links .staff-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 17px;
    border: none;
    border-radius: 5px;
    background: #513729;
    color: white;
    font-family: Arial, sans-serif;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.2;
    text-decoration: none;
    cursor: pointer;
}

.nav-links .staff-link:hover {
    background: #78543a;
    color: white;
}

/* LOG OUT CONFIRMATION POPUP */

.logout-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 3000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(35, 25, 18, .65);
}

.logout-box {
    width: 100%;
    max-width: 400px;
    padding: 35px 30px;
    border: 1px solid #e9dfd2;
    border-radius: 9px;
    background: #fffdf9;
    box-shadow: 0 15px 50px rgba(0, 0, 0, .2);
    text-align: center;
}

.logout-box h2 {
    margin: 0 0 12px;
    color: #513729;
    font: normal 28px Georgia, serif;
}

.logout-box p {
    margin: 0 0 25px;
    color: #877667;
    font-size: 13px;
    line-height: 1.8;
}

.logout-buttons {
    display: flex;
    justify-content: center;
    gap: 12px;
}

.cancel-logout,
.confirm-logout {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 10px 18px;
    border: 1px solid #513729;
    border-radius: 5px;
    font-family: Arial, sans-serif;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s, color .2s;
}

.cancel-logout {
    background: transparent;
    color: #513729;
}

.cancel-logout:hover {
    background: #f3ece3;
}

.confirm-logout {
    background: #513729;
    color: white;
}

.confirm-logout:hover {
    background: #78543a;
}

/* HERO */

.hero {
    min-height: 300px;
    padding: 65px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    color: white;
    background:
        linear-gradient(rgba(42, 29, 21, .65), rgba(42, 29, 21, .65)),
        url("https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=2000&q=85")
        center/cover;
}

.hero .eyebrow {
    margin: 0 0 10px;
    font-size: 11px;
    letter-spacing: 4px;
}

.hero h1 {
    margin: 0;
    font: normal 48px Georgia, serif;
}

.hero p:last-child {
    margin: 12px 0 0;
    font-size: 14px;
}

/* MAIN CONTENT */

.page {
    width: 92%;
    max-width: 950px;
    margin: 55px auto 70px;
}

.page-heading {
    margin-bottom: 25px;
    text-align: center;
}

.page-heading h2 {
    margin: 0 0 8px;
    font: normal 32px Georgia, serif;
    color: #513729;
}

.page-heading p {
    margin: 0;
    color: #877667;
    font-size: 14px;
}

.panel {
    padding: 38px;
    background: #fffdf9;
    border: 1px solid #e9dfd2;
    border-radius: 9px;
    box-shadow: 0 8px 25px rgba(67, 48, 34, .05);
}

.panel-heading {
    margin-bottom: 28px;
    padding-bottom: 20px;
    border-bottom: 1px solid #eee5da;
}

.panel-heading h2 {
    margin: 0 0 5px;
    font: normal 25px Georgia, serif;
    color: #513729;
}

.panel-heading p {
    margin: 0;
    color: #88796c;
    font-size: 13px;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 30px 0 17px;
    color: #513729;
    font: normal 20px Georgia, serif;
}

.section-number {
    width: 29px;
    height: 29px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #eee5da;
    color: #684b35;
    font: bold 13px Arial, sans-serif;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px 22px;
}

.form-group {
    min-width: 0;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    margin-bottom: 7px;
    color: #5e4b3e;
    font-size: 13px;
    font-weight: bold;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #ded4c8;
    border-radius: 5px;
    outline: none;
    background: #fff;
    color: #493a30;
    font: 14px Arial, sans-serif;
    transition: border-color .2s, box-shadow .2s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #98775d;
    box-shadow: 0 0 0 3px rgba(152, 119, 93, .12);
}

input[readonly] {
    background: #f8f5f0;
    cursor: default;
}

textarea {
    min-height: 95px;
    resize: vertical;
}

.sample {
    padding: 10px 15px;
    border: 1px solid #d8c8b7;
    border-radius: 5px;
    background: #f3ece3;
    color: #684b35;
    font-size: 12px;
    font-weight: bold;
}

.sample:hover {
    background: #e9ddcf;
}

.view-times {
    width: 100%;
    margin-top: 10px;
    padding: 13px 18px;
    border: 0;
    border-radius: 5px;
    background: #78543a;
    color: white;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: .7px;
    transition: background .2s;
}

.view-times:hover {
    background: #513729;
}

.selected-table {
    background: #f5f0e9 !important;
    color: #684b35 !important;
    font-weight: bold;
}

.selected-time-note {
    margin: 7px 0 0;
    color: #8a7868;
    font-size: 11px;
}

/* INFORMATION */

.notice {
    margin-top: 25px;
    padding: 18px 20px;
    border: 1px solid #e6d8c8;
    border-radius: 6px;
    background: #f6f0e8;
    color: #695747;
    font-size: 12px;
    line-height: 1.9;
}

.notice strong {
    color: #513729;
    font-size: 13px;
}

.notice p {
    margin: 5px 0 0;
}

.error {
    margin-bottom: 20px;
    padding: 14px 17px;
    border: 1px solid #e8b8b2;
    border-radius: 5px;
    background: #fdf0ed;
    color: #963b30;
    font-size: 13px;
}

.ack {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-top: 25px;
    color: #695747;
    font-size: 12px;
    line-height: 1.7;
}

.ack input {
    width: auto;
    margin: 3px 0 0;
    accent-color: #78543a;
}

.submit {
    width: 100%;
    margin-top: 25px;
    padding: 16px;
    border: 0;
    border-radius: 5px;
    background: #513729;
    color: white;
    font-size: 13px;
    font-weight: bold;
    letter-spacing: 1px;
    transition: background .2s;
}

.submit:hover {
    background: #78543a;
}

/* AVAILABLE TIMES MODAL */

.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 1000;
    padding: 25px 15px;
    overflow-y: auto;
    background: rgba(35, 25, 18, .65);
}

.modal-content {
    width: 100%;
    max-width: 900px;
    margin: 25px auto;
    padding: 30px;
    border-radius: 9px;
    background: #fffdf9;
    box-shadow: 0 15px 50px rgba(0, 0, 0, .2);
}

.modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #eee5da;
}

.modal-header h2 {
    margin: 0;
    color: #513729;
    font: normal 26px Georgia, serif;
}

.close-modal {
    width: 35px;
    height: 35px;
    border: 0;
    border-radius: 50%;
    background: #f1eae1;
    color: #513729;
    font-size: 23px;
}

.close-modal:hover {
    background: #e7d9ca;
}

.modal-description {
    margin: 15px 0;
    color: #877667;
    font-size: 13px;
}

.legend {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    margin: 18px 0 25px;
    font-size: 12px;
    color: #695747;
}

.legend span {
    display: flex;
    align-items: center;
    gap: 8px;
}

.dot {
    width: 11px;
    height: 11px;
    display: inline-block;
    border-radius: 50%;
}

.available-dot {
    background: #78966c;
}

.unavailable-dot {
    background: #bd7770;
}

.table-time-card {
    margin-bottom: 18px;
    padding: 20px;
    border: 1px solid #e9dfd2;
    border-radius: 7px;
    background: #fff;
}

.table-card-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 15px;
}

.table-card-heading h3 {
    margin: 0;
    color: #513729;
    font: normal 19px Georgia, serif;
}

.table-card-heading span {
    color: #907b68;
    font-size: 11px;
}

.time-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 9px;
}

.time-slot {
    min-height: 40px;
    padding: 9px 5px;
    border: 1px solid #a7b99d;
    border-radius: 5px;
    background: #edf3e9;
    color: #49633f;
    font-size: 12px;
    font-weight: bold;
    transition: background .2s;
}

.time-slot:hover {
    background: #dce9d5;
}

.time-slot.unavailable {
    border-color: #e0c7c2;
    background: #f6ecea;
    color: #a16d66;
    cursor: not-allowed;
    opacity: .8;
}

.time-slot.selected {
    border-color: #513729;
    background: #513729;
    color: white;
}

.no-tables,
.loading-message {
    padding: 22px;
    border-radius: 6px;
    background: #f6f0e8;
    color: #695747;
    text-align: center;
    font-size: 13px;
}

/* SIGN-IN REQUIRED POPUP */

.auth-overlay {
    position: fixed;
    inset: 0;
    z-index: 2000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(35, 25, 18, .78);
}

.auth-box {
    width: 100%;
    max-width: 450px;
    padding: 40px 32px;
    border: 1px solid #e9dfd2;
    border-radius: 9px;
    background: #fffdf9;
    box-shadow: 0 15px 50px rgba(0, 0, 0, .25);
    text-align: center;
}

.auth-eyebrow {
    margin: 0 0 12px;
    color: #a1846b;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 3px;
}

.auth-box h2 {
    margin: 0 0 12px;
    color: #513729;
    font: normal 30px Georgia, serif;
}

.auth-box p {
    margin: 0 0 25px;
    color: #877667;
    font-size: 13px;
    line-height: 1.8;
}

.auth-button {
    display: block;
    width: 100%;
    margin-top: 12px;
    padding: 14px 18px;
    border: 1px solid #513729;
    border-radius: 5px;
    background: #513729;
    color: white;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 1px;
    transition: background .2s;
}

.auth-button:hover {
    background: #78543a;
}

.auth-button.register {
    background: transparent;
    color: #513729;
}

.auth-button.register:hover {
    background: #f3ece3;
}

.auth-home {
    display: inline-block;
    margin-top: 20px;
    color: #8a7868;
    font-size: 12px;
    text-decoration: none;
}

.auth-home:hover {
    color: #513729;
    text-decoration: underline;
}

/* FOOTER */

.footer {
    padding: 30px 15px;
    background: #30231c;
    color: #eee2d4;
    text-align: center;
    font-size: 12px;
    line-height: 1.9;
}

/* RESPONSIVE */

@media(max-width: 750px) {
    .nav-content {
        flex-direction: column;
        justify-content: center;
        padding: 15px 0;
    }

    .nav-links {
        justify-content: center;
        gap: 13px;
    }

    .hero {
        min-height: 250px;
    }

    .hero h1 {
        font-size: 36px;
    }

    .page {
        margin: 35px auto 50px;
    }

    .panel {
        padding: 25px;
    }
}

@media(max-width: 550px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .panel {
        padding: 20px;
    }

    .page-heading h2 {
        font-size: 27px;
    }

    .hero h1 {
        font-size: 30px;
    }

    .modal-content {
        padding: 18px;
        margin: 5px auto;
    }

    .modal-header h2 {
        font-size: 21px;
    }

    .time-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .table-time-card {
        padding: 14px;
    }

    .auth-box {
        padding: 32px 22px;
    }

    .auth-box h2 {
        font-size: 26px;
    }

    .logout-box {
        padding: 30px 20px;
    }

    .logout-buttons {
        flex-direction: column;
    }
}

.reservation-actions {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 25px;
}

.reservation-actions .submit {
    margin-top: 0;
}

.reservation-actions .reservation-only {
    border: 1px solid #78543a;
    background: transparent;
    color: #513729;
}

.reservation-actions .reservation-only:hover {
    background: #f3ece3;
}
</style>
</head>

<body>

<!-- NAVIGATION -->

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

            <?php if ($isCustomerLoggedIn): ?>
                <a href="my_reservations.php">My Reservations</a>
                <button type="button" class="staff-link" id="logoutButton">
                    Log Out
                </button>
            <?php else: ?>
                <a href="customer_login.php" class="staff-link">
                    Sign In
                </a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<!-- HERO -->

<section class="hero">
    <p class="eyebrow">FARM · TABLE · COMFORT</p>
    <h1>A Table Worth Gathering Around.</h1>
    <p>We look forward to welcoming you.</p>
</section>

<!-- RESERVATION FORM -->

<main class="page">

    <div class="page-heading">
        <h2>Reserve Your Experience</h2>
        <p>Choose your date, find an available table, and reserve your seat.</p>
    </div>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="panel">

        <div class="panel-heading">
            <h2>Your Reservation Details</h2>
            <p>Please provide your information to continue to food selection.</p>
        </div>

        <?php if ($isCustomerLoggedIn): ?>
            <div class="notice" style="margin-top:0; margin-bottom:20px;">
                <strong>Welcome, <?= htmlspecialchars($accountName) ?>!</strong>
                <br>Your reservation will be saved to your customer account.
            </div>
        <?php endif; ?>

        <form method="POST" id="reservationForm">

            <button type="button" class="sample" id="sampleDataButton">
                Fill In Using Sample Data
            </button>

            <h3 class="section-title">
                <span class="section-number">1</span>
                Your Information
            </h3>

            <div class="form-grid">

                <div class="form-group">
                    <label for="customer_name">Full Name</label>
                    <input type="text" id="customer_name"
                        name="customer_name"
                        value="<?= htmlspecialchars($formName) ?>"
                        required>
                </div>

                <div class="form-group">
                    <label for="customer_email">Email Address</label>
                    <input type="email" id="customer_email"
                        name="customer_email"
                        value="<?= htmlspecialchars($formEmail) ?>"
                        required>
                </div>

                <div class="form-group">
                    <label for="customer_phone">Contact Number</label>
                    <input type="tel" id="customer_phone"
                        name="customer_phone"
                        value="<?= htmlspecialchars($formPhone) ?>"
                        required>
                </div>

            </div>

            <h3 class="section-title">
                <span class="section-number">2</span>
                Date and Guests
            </h3>

            <div class="form-grid">

                <div class="form-group">
                    <label for="reservation_date">Reservation Date</label>
                    <input type="date" name="reservation_date"
                        id="reservation_date"
                        min="<?= $now->format('Y-m-d') ?>"
                        value="<?= htmlspecialchars($formDate) ?>"
                        required>
                </div>

                <div class="form-group">
                    <label for="guest_count">Number of Guests</label>
                    <input type="number" name="guest_count"
                        id="guest_count"
                        min="1" max="20"
                        value="<?= htmlspecialchars($formGuests) ?>"
                        required>
                </div>

            </div>

            <div class="notice">
                <strong>Restaurant Operating Hours</strong><br>
                Tuesday to Sunday · 10:00 AM to 10:00 PM<br>
                Closed every Monday.<br>
                Reservations must be made at least one hour ahead.<br>
                Each booking includes 2 hours of dining and 10 minutes for table cleaning.
                <p>Latest reservation time: 7:50 PM.</p>
            </div>

            <h3 class="section-title">
                <span class="section-number">3</span>
                Choose Your Table and Time
            </h3>

            <div class="form-grid">

                <div class="form-group">
                    <label for="reservation_time_display">Selected Time</label>
                    <input type="text" id="reservation_time_display"
                        value="<?= htmlspecialchars($formTime ? date('h:i A', strtotime($formTime)) : '') ?>"
                        placeholder="No time selected" readonly required>

                    <input type="hidden" name="reservation_time"
                        id="reservation_time"
                        value="<?= htmlspecialchars($formTime) ?>">
                </div>

                <div class="form-group">
                    <label for="selected_table_display">Selected Table</label>
                    <input type="text" id="selected_table_display"
                        class="selected-table"
                        placeholder="No table selected" readonly>

                    <input type="hidden" name="table_id"
                        id="table_id"
                        value="<?= $selectedTableId ?: '' ?>">
                </div>

                <div class="form-group full">
                    <button type="button" class="view-times" id="viewTimesButton">
                        VIEW AVAILABLE BOOKING TIMES
                    </button>

                    <p class="selected-time-note">
                        Select your date and number of guests first. You can then view
                        available and unavailable times for every suitable table.
                    </p>
                </div>

            </div>

            <h3 class="section-title">
                <span class="section-number">4</span>
                Additional Requests
            </h3>

            <div class="form-group">
                <label for="special_request">Special Requests (Optional)</label>
                <textarea name="special_request" id="special_request"
                    placeholder="Let us know if you have any special requests..."><?= htmlspecialchars($formRequest) ?></textarea>
            </div>

            <label class="ack">
                <input type="checkbox" name="outside_food_acknowledged"
                    value="1"
                    <?= $formAck ? 'checked' : '' ?>
                    required>

                <span>
                    I understand that bringing outside food and beverages is prohibited
                    inside Bella Vista Dining.
                </span>
            </label>

            <div class="reservation-actions">
                <button type="submit" name="submit_reservation" value="preorder" class="submit">
                    CONTINUE TO FOOD SELECTION
                </button>

                <button type="submit" name="submit_reservation" value="reservation_only" class="submit reservation-only">
                    PROCEED TO CHECKOUT
                </button>
            </div>

        </form>
    </div>
</main>

<!-- AVAILABLE TIMES POP-UP -->

<div class="modal" id="timesModal">
    <div class="modal-content">

        <div class="modal-header">
            <h2>Available Booking Times</h2>
            <button type="button" class="close-modal"
                id="closeModal" aria-label="Close">&times;</button>
        </div>

        <p class="modal-description" id="modalDescription">
            Choose an available time under a suitable table.
        </p>

        <div class="legend">
            <span>
                <i class="dot available-dot"></i>
                Available — Click to select
            </span>

            <span>
                <i class="dot unavailable-dot"></i>
                Unavailable — Already booked
            </span>
        </div>

        <div id="availabilityResults">
            <div class="loading-message">
                Select a date and guest count to view booking times.
            </div>
        </div>

    </div>
</div>

<!-- SIGN-IN REQUIRED POPUP -->

<?php if (!$isCustomerLoggedIn): ?>
<div class="auth-overlay" id="authRequiredModal">
    <div class="auth-box">

        <p class="auth-eyebrow">BELLA VISTA · FARM · TABLE · COMFORT</p>

        <h2>Welcome to Bella Vista</h2>

        <p>
            Please sign in to your customer account or create a new account
            before making a reservation.
        </p>

        <a href="customer_login.php" class="auth-button">
            SIGN IN
        </a>

        <a href="customer_register.php" class="auth-button register">
            CREATE AN ACCOUNT
        </a>

        <a href="landing.php" class="auth-home">
            Return to Homepage
        </a>

    </div>
</div>
<?php endif; ?>

<!-- LOG OUT CONFIRMATION POPUP -->

<?php if ($isCustomerLoggedIn): ?>
<div class="logout-modal" id="logoutModal"
    role="dialog" aria-modal="true" aria-labelledby="logoutTitle">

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

<!-- FOOTER -->

<footer class="footer">
    Bella Vista Dining · FARM · TABLE · COMFORT<br>
    Tuesday–Sunday · 10:00 AM–10:00 PM · Closed Mondays<br>
    © <?= date("Y") ?> Bella Vista Dining
</footer>

<script>
const customerLoggedIn = <?= $isCustomerLoggedIn ? 'true' : 'false' ?>;

// LOG OUT CONFIRMATION POPUP

const logoutButton = document.getElementById("logoutButton");
const logoutModal = document.getElementById("logoutModal");
const cancelLogout = document.getElementById("cancelLogout");

if (logoutButton && logoutModal) {
    logoutButton.addEventListener("click", function() {
        logoutModal.style.display = "flex";
    });

    cancelLogout.addEventListener("click", function() {
        logoutModal.style.display = "none";
    });

    logoutModal.addEventListener("click", function(event) {
        if (event.target === logoutModal) {
            logoutModal.style.display = "none";
        }
    });

    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            logoutModal.style.display = "none";
        }
    });
}

const dateInput = document.getElementById("reservation_date");
const guestInput = document.getElementById("guest_count");

const timeInput = document.getElementById("reservation_time");
const timeDisplay = document.getElementById("reservation_time_display");

const tableInput = document.getElementById("table_id");
const tableDisplay = document.getElementById("selected_table_display");

// Restore the selected time and table when returning from another page.
if (timeInput.value) {
    timeDisplay.value = formatTime(timeInput.value);
}
if (tableInput.value) {
    tableDisplay.value = <?= json_encode($formTableDisplay) ?>;
}

const modal = document.getElementById("timesModal");
const results = document.getElementById("availabilityResults");

function clearSelection() {
    timeInput.value = "";
    timeDisplay.value = "";
    tableInput.value = "";
    tableDisplay.value = "";
}

dateInput.addEventListener("change", clearSelection);
guestInput.addEventListener("change", clearSelection);

if (customerLoggedIn) {
    document.getElementById("viewTimesButton")
        .addEventListener("click", loadTimes);

    document.getElementById("closeModal")
        .addEventListener("click", () => {
            modal.style.display = "none";
        });

    modal.addEventListener("click", event => {
        if (event.target === modal) {
            modal.style.display = "none";
        }
    });

    document.addEventListener("keydown", event => {
        if (event.key === "Escape") {
            modal.style.display = "none";
        }
    });
}

function formatTime(time) {
    const [hour, minute] = time.split(":").map(Number);

    return (hour % 12 || 12) + ":" +
        String(minute).padStart(2, "0") +
        (hour >= 12 ? " PM" : " AM");
}

async function loadTimes() {
    if (!customerLoggedIn) {
        return;
    }

    const date = dateInput.value;
    const guests = parseInt(guestInput.value);

    if (!date || !guests || guests < 1 || guests > 20) {
        alert("Please select a reservation date and a valid number of guests.");
        return;
    }

    const selectedDate = new Date(date + "T12:00:00");

    if (selectedDate.getDay() === 1) {
        alert("The restaurant is closed every Monday.");
        return;
    }

    modal.style.display = "block";
    results.innerHTML = `
        <div class="loading-message">
            Checking available tables and times...
        </div>`;

    const formData = new FormData();
    formData.append("action", "get_available_times");
    formData.append("date", date);
    formData.append("guests", guests);

    try {
        const response = await fetch("reservation.php", {
            method: "POST",
            body: formData
        });

        const data = await response.json();

        if (!data.success) {
            results.innerHTML = `
                <div class="no-tables">${escapeHTML(data.message)}</div>`;
            return;
        }

        if (!data.tables.length) {
            results.innerHTML = `
                <div class="no-tables">
                    No tables can accommodate ${guests} guests.
                    Please choose a different guest count.
                </div>`;
            return;
        }

        results.innerHTML = "";

        data.tables.forEach(table => {
            const card = document.createElement("div");
            card.className = "table-time-card";

            const heading = document.createElement("div");
            heading.className = "table-card-heading";

            const title = document.createElement("h3");
            title.textContent = table.name;

            const type = document.createElement("span");
            type.textContent = table.type + " Table";

            heading.appendChild(title);
            heading.appendChild(type);
            card.appendChild(heading);

            const grid = document.createElement("div");
            grid.className = "time-grid";

            table.slots.forEach(slot => {
                const button = document.createElement("button");
                button.type = "button";
                button.className = "time-slot";
                button.textContent = formatTime(slot.time);

                if (slot.available) {
                    button.addEventListener("click", () => {
                        timeInput.value = slot.time;
                        timeDisplay.value = formatTime(slot.time);

                        tableInput.value = table.id;
                        tableDisplay.value = table.name + " - " + table.type;

                        modal.style.display = "none";
                    });
                } else {
                    button.classList.add("unavailable");
                    button.disabled = true;
                    button.title = "This time is unavailable";
                }

                grid.appendChild(button);
            });

            card.appendChild(grid);
            results.appendChild(card);
        });

    } catch (error) {
        results.innerHTML = `
            <div class="no-tables">
                Unable to load available times. Please try again.
            </div>`;
    }
}

function escapeHTML(value) {
    const div = document.createElement("div");
    div.textContent = value;
    return div.innerHTML;
}

// Validate selected time and table.
document.getElementById("reservationForm")
    .addEventListener("submit", function(event) {

        if (!customerLoggedIn) {
            event.preventDefault();
            return;
        }

        if (!dateInput.value || !timeInput.value || !tableInput.value) {
            event.preventDefault();
            alert("Please select an available table and time first.");
            return;
        }
    });

// Sample information.
document.getElementById("sampleDataButton")
    .addEventListener("click", function() {

        if (!customerLoggedIn) {
            return;
        }

        document.getElementById("customer_name").value = "Juan Dela Cruz";
        document.getElementById("customer_email").value =
            "juan.delacruz@example.com";
        document.getElementById("customer_phone").value = "09171234567";

        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);

        const year = tomorrow.getFullYear();
        const month = String(tomorrow.getMonth() + 1).padStart(2, "0");
        const day = String(tomorrow.getDate()).padStart(2, "0");

        dateInput.value = `${year}-${month}-${day}`;
        guestInput.value = 2;

        clearSelection();

        document.getElementById("special_request").value =
            "Window-side seating, if available.";

        document.querySelector(
            '[name="outside_food_acknowledged"]'
        ).checked = true;

        alert(
            "Sample information filled in. Click VIEW AVAILABLE BOOKING TIMES to choose your table and time."
        );
    });
</script>

</body>
</html>
