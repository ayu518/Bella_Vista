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

// Get the actual reservation fee from the database
$stmt = $conn->prepare(
    "SELECT id, reservation_fee, customer_name
     FROM reservations
     WHERE id = ?"
);
$stmt->bind_param("i", $reservationId);
$stmt->execute();
$result = $stmt->get_result();
$dbReservation = $result->fetch_assoc();
$stmt->close();

if (!$dbReservation) {
    die("Reservation not found.");
}

$fee = (float)$dbReservation['reservation_fee'];
$error = "";

// Demonstration payment details only
$gcashName = "Bella Vista Dining (Sample Account)";
$gcashNumber = "09XX-XXX-XXXX";

$bankName = "Sample Bank";
$bankAccountName = "Bella Vista Dining (Sample Account)";
$bankAccountNumber = "XXXX-XXXX-XXXX";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!isset($_POST['outside_food_acknowledged'])) {
        $error = "Please acknowledge the outside food and beverage policy.";
    } else {

        // Standard tables have no reservation fee
        if ($fee <= 0) {

            $stmt = $conn->prepare(
                "UPDATE reservations
                 SET outside_food_acknowledged = 1,
                     reservation_fee_payment_status = 'Not Required',
                     reservation_fee_payment_method = NULL
                 WHERE id = ?"
            );

            $stmt->bind_param("i", $reservationId);

            if ($stmt->execute()) {
                $stmt->close();
                header("Location: confirmation.php");
                exit;
            }

            $error = "Unable to update your reservation.";
            $stmt->close();

        } else {

            $paymentMethod = $_POST['payment_method'] ?? '';

            $allowedMethods = ['GCash', 'Bank Transfer'];

            if (!in_array($paymentMethod, $allowedMethods, true)) {
                $error = "Please select a valid payment method.";
            } elseif (
                !isset($_FILES['payment_proof']) ||
                $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK
            ) {
                $error = "Please upload your payment receipt.";
            } elseif ($_FILES['payment_proof']['size'] > 5 * 1024 * 1024) {
                $error = "The payment receipt must not exceed 5 MB.";
            } else {

                $temporaryFile = $_FILES['payment_proof']['tmp_name'];

                // Check the actual file type, not just its filename
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $finfo->file($temporaryFile);

                $allowedFiles = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'application/pdf' => 'pdf'
                ];

                if (!isset($allowedFiles[$mimeType])) {
                    $error = "Only JPG, PNG, and PDF receipts are accepted.";
                } else {

                    $uploadDirectory = __DIR__ . "/uploads/payment_proofs/";

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true)
                    ) {
                        $error = "Unable to create the payment upload folder.";
                    } else {

                        $fileName = "reservation_" . $reservationId . "_" .
                            bin2hex(random_bytes(8)) . "." .
                            $allowedFiles[$mimeType];

                        $filePath = $uploadDirectory . $fileName;
                        $databasePath = "uploads/payment_proofs/" . $fileName;

                        if (move_uploaded_file($temporaryFile, $filePath)) {

                            $stmt = $conn->prepare(
                                "UPDATE reservations
                                 SET outside_food_acknowledged = 1,
                                     reservation_fee_payment_method = ?,
                                     reservation_fee_payment_proof = ?,
                                     reservation_fee_payment_status = 'Pending'
                                 WHERE id = ?"
                            );

                            $stmt->bind_param(
                                "ssi",
                                $paymentMethod,
                                $databasePath,
                                $reservationId
                            );

                            if ($stmt->execute()) {
                                $stmt->close();

                                $_SESSION['reservation_summary']['payment_method'] = $paymentMethod;
                                $_SESSION['reservation_summary']['payment_status'] = 'Pending';

                                header("Location: confirmation.php");
                                exit;
                            }

                            $stmt->close();
                            unlink($filePath);

                            $error = "Unable to save your payment submission.";
                        } else {
                            $error = "Unable to upload your payment receipt.";
                        }
                    }
                }
            }
        }
    }
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reservation Payment | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        .payment-card {
            max-width: 750px;
            margin: 30px auto;
            padding: 30px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 12px;
        }

        .payment-card h2,
        .payment-card h3 {
            color: #513729;
        }

        .payment-card p {
            color: #5e4b3e;
            line-height: 1.6;
        }

        .payment-amount {
            background: #f5eee5;
            padding: 18px;
            border-radius: 8px;
            margin: 20px 0;
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        .payment-option {
            display: block;
            border: 1px solid #e5d9cb;
            border-radius: 8px;
            padding: 18px;
            margin: 12px 0;
            cursor: pointer;
        }

        .payment-option input {
            margin-right: 8px;
        }

        .payment-details {
            background: #faf6f0;
            padding: 18px;
            border-radius: 8px;
            margin: 12px 0 20px;
        }

        .payment-details p {
            margin: 7px 0;
        }

        .demo-notice {
            background: #fff4dc;
            border: 1px solid #ead6a8;
            padding: 14px;
            border-radius: 8px;
            margin: 20px 0;
            color: #73551e;
        }

        .policy-box {
            background: #f5eee5;
            padding: 16px;
            border-radius: 8px;
            margin: 22px 0;
        }

        .policy-box label {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            color: #513729;
            line-height: 1.5;
        }

        .policy-box input {
            margin-top: 5px;
        }

        .upload-field {
            margin: 20px 0;
        }

        .upload-field input {
            display: block;
            width: 100%;
            margin-top: 10px;
        }

        .error-message {
            background: #fbe8e6;
            color: #a12b20;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 18px;
        }

        .payment-card button {
            background: #765238;
            color: white;
            border: none;
            padding: 13px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
        }

        .payment-card button:hover {
            background: #543923;
        }

        @media(max-width: 600px) {
            .payment-card {
                padding: 20px;
            }

            .payment-amount {
                flex-direction: column;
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

        <div class="center">
            <small>SECURE YOUR RESERVATION</small>
            <h1 class="section-title">Reservation Payment</h1>
            <p class="section-subtitle">
                Review your payment requirement before submitting your reservation.
            </p>
        </div>

        <div class="payment-card">

            <?php if ($error !== ""): ?>
                <div class="error-message">
                    <?= escape($error) ?>
                </div>
            <?php endif; ?>

            <h2>Reservation #<?= $reservationId ?></h2>

            <div class="payment-amount">
                <span>Reservation Fee</span>
                <strong>₱<?= number_format($fee, 2) ?></strong>
            </div>

            <?php if ($fee <= 0): ?>

                <h3>No Reservation Fee Required</h3>

                <p>
                    Your Standard table reservation does not require an
                    advance reservation fee. A minimum food order of
                    ₱1,000 is required upon seating.
                </p>

            <?php else: ?>

                <h3>Choose Your Payment Method</h3>

                <div class="demo-notice">
                    <strong>Demonstration payment details</strong>
                    <p>
                        Bella Vista Dining is a proposal project.
                        The account details below are placeholders and
                        cannot receive actual payments.
                    </p>
                </div>

                <label class="payment-option">
                    <input
                        type="radio"
                        name="payment_method"
                        value="GCash"
                        form="paymentForm"
                        required
                    >
                    <strong>GCash</strong>
                    <div class="payment-details">
                        <p><strong>Account Name:</strong> <?= escape($gcashName) ?></p>
                        <p><strong>GCash Number:</strong> <?= escape($gcashNumber) ?></p>
                    </div>
                </label>

                <label class="payment-option">
                    <input
                        type="radio"
                        name="payment_method"
                        value="Bank Transfer"
                        form="paymentForm"
                        required
                    >
                    <strong>Bank Transfer</strong>
                    <div class="payment-details">
                        <p><strong>Bank:</strong> <?= escape($bankName) ?></p>
                        <p><strong>Account Name:</strong> <?= escape($bankAccountName) ?></p>
                        <p><strong>Account Number:</strong> <?= escape($bankAccountNumber) ?></p>
                    </div>
                </label>

                <div class="upload-field">
                    <label for="payment_proof">
                        <strong>Upload Payment Receipt</strong>
                    </label>

                    <input
                        type="file"
                        id="payment_proof"
                        name="payment_proof"
                        form="paymentForm"
                        accept=".jpg,.jpeg,.png,.pdf"
                        required
                    >

                    <small>Accepted formats: JPG, PNG, PDF. Maximum size: 5 MB.</small>
                </div>

            <?php endif; ?>

            <form
                id="paymentForm"
                method="POST"
                enctype="multipart/form-data"
            >

                <div class="policy-box">
                    <label>
                        <input
                            type="checkbox"
                            name="outside_food_acknowledged"
                            value="1"
                            required
                        >

                        <span>
                            I acknowledge that bringing outside food and
                            beverages is strictly prohibited inside the
                            dining premises.
                        </span>
                    </label>
                </div>

                <p>
                    <?php if ($fee > 0): ?>
                        Your payment submission will remain Pending until
                        a staff member verifies your uploaded receipt.
                    <?php else: ?>
                        Please acknowledge the policy to complete your
                        reservation submission.
                    <?php endif; ?>
                </p>

                <button type="submit">
                    <?= $fee > 0 ? 'Submit Payment Proof' : 'Complete Reservation' ?>
                </button>

            </form>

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