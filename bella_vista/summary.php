
<?php
require_once "db.php";

// Check if reservation information exists
if (!isset($_SESSION['reservation_summary'])) {
    header("Location: reservation.php");
    exit;
}

$reservation = $_SESSION['reservation_summary'];

$tableType = $reservation['table_type'];
$guests = (int)$reservation['guests'];

$fee = (float)$reservation['fee'];
$baseFee = (float)($reservation['base_fee'] ?? $fee);
$extraPersonFee = (float)($reservation['extra_person_fee'] ?? 0);
$minimumOrder = (float)($reservation['minimum_order'] ?? 0);

$tableName = $reservation['table_name'] ?? $tableType;

if ($tableType === 'Standard') {
    $policy = "No reservation fee. A minimum food order of ₱1,000 is required upon seating.";
    $feeDescription = "No reservation fee";
} elseif ($tableType === 'Family') {
    $policy = "The ₱500 reservation fee is consumable and will be applied toward your final food bill.";
    $feeDescription = "Fully consumable reservation fee";
} else {
    $policy = "The ₱2,500 reservation fee is fully consumable. An additional ₱300 is charged per guest exceeding 15, up to 20 guests.";
    $feeDescription = "Fully consumable reservation fee";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reservation Summary | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        .summary-card {
            max-width: 750px;
            margin: 30px auto;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 12px;
            padding: 30px;
        }

        .summary-card h2 {
            color: #513729;
            margin-top: 20px;
        }

        .summary-card p {
            color: #5e4b3e;
            margin: 12px 0;
        }

        .summary-card hr {
            border: none;
            border-top: 1px solid #eee5da;
            margin: 22px 0;
        }

        .policy-summary {
            background: #f5eee5;
            border-radius: 8px;
            padding: 16px;
            margin-top: 20px;
        }

        .policy-summary h3 {
            color: #513729;
            margin-top: 0;
        }

        .policy-summary p {
            margin-bottom: 0;
        }

        .summary-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .summary-actions .button {
            text-align: center;
        }

        .fee-breakdown {
            background: #faf6f0;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
        }

        .fee-breakdown p {
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        @media (max-width: 600px) {
            .summary-card {
                padding: 20px;
            }

            .summary-actions {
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
            <small>PLEASE REVIEW YOUR DETAILS</small>
            <h1 class="section-title">Reservation Summary</h1>
            <p class="section-subtitle">
                Check your reservation information below.
            </p>
        </div>

        <div class="summary-card">

            <h2>Customer Information</h2>

            <p>
                <strong>Name:</strong>
                <?php echo htmlspecialchars($reservation['name']); ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?php echo htmlspecialchars($reservation['email']); ?>
            </p>

            <p>
                <strong>Contact:</strong>
                <?php echo htmlspecialchars($reservation['phone']); ?>
            </p>

            <hr>

            <h2>Reservation Details</h2>

            <p>
                <strong>Reservation ID:</strong>
                #<?php echo (int)$reservation['id']; ?>
            </p>

            <p>
                <strong>Date:</strong>
                <?php echo htmlspecialchars($reservation['date']); ?>
            </p>

            <p>
                <strong>Time:</strong>
                <?php echo htmlspecialchars($reservation['time']); ?>
            </p>

            <p>
                <strong>Guests:</strong>
                <?php echo $guests; ?>
            </p>

            <p>
                <strong>Selected Table:</strong>
                <?php echo htmlspecialchars($tableName); ?>
            </p>

            <p>
                <strong>Table Category:</strong>
                <?php echo htmlspecialchars($tableType); ?>
            </p>

            <div class="fee-breakdown">

                <h3>Reservation Fee Breakdown</h3>

                <?php if ($tableType === 'Standard'): ?>

                    <p>
                        <span>Reservation Fee</span>
                        <strong>₱0.00</strong>
                    </p>

                    <p>
                        <span>Minimum Food Order</span>
                        <strong>₱1,000.00</strong>
                    </p>

                <?php elseif ($tableType === 'Family'): ?>

                    <p>
                        <span>Consumable Reservation Fee</span>
                        <strong>₱500.00</strong>
                    </p>

                <?php else: ?>

                    <p>
                        <span>VIP Reservation Fee</span>
                        <strong>₱2,500.00</strong>
                    </p>

                    <?php if ($extraPersonFee > 0): ?>
                        <p>
                            <span>
                                Additional Guest Fee
                                (<?php echo $guests - 15; ?> × ₱300)
                            </span>
                            <strong>
                                ₱<?php echo number_format($extraPersonFee, 2); ?>
                            </strong>
                        </p>
                    <?php endif; ?>

                <?php endif; ?>

                <hr>

                <p>
                    <strong>
                        <?php echo $tableType === 'Standard' ? 'Reservation Fee' : 'Total Reservation Fee'; ?>
                    </strong>

                    <strong>
                        ₱<?php echo number_format($fee, 2); ?>
                    </strong>
                </p>

            </div>

            <div class="policy-summary">
                <h3>Table Policy</h3>
                <p><?php echo htmlspecialchars($policy); ?></p>
            </div>

            <p>
                <strong>Special Requests:</strong>
                <?php echo htmlspecialchars($reservation['request'] ?: 'None'); ?>
            </p>

            <p>
                <strong>Status:</strong>
                Pending
            </p>

            <div class="summary-actions">

                <a href="reservation.php" class="button">
                    Edit Reservation
                </a>

               <a href="reservation_fee.php" class="button">
    Continue to Payment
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
