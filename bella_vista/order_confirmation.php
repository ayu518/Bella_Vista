
<?php
require_once "db.php";

// Check if an order was successfully placed
if (empty($_SESSION['completed_order_id'])) {
    header("Location: index.php");
    exit;
}

$orderId = $_SESSION['completed_order_id'];

// Get order information from database
$stmt = $conn->prepare(
    "SELECT *
     FROM orders
     WHERE id = ?"
);

$stmt->bind_param("i", $orderId);
$stmt->execute();

$result = $stmt->get_result();
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
    die("Order not found.");
}

// Get ordered food items
$stmt = $conn->prepare(
    "SELECT oi.quantity, oi.item_price, m.item_name
     FROM order_items oi
     JOIN menu_items m ON oi.menu_item_id = m.id
     WHERE oi.order_id = ?"
);

$stmt->bind_param("i", $orderId);
$stmt->execute();

$items = $stmt->get_result();

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Order Confirmation | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<nav class="navbar">
    <div class="logo">BELLA VISTA DINING</div>

    <div class="nav-links">
        <a href="index.php">Home</a>
        <a href="menu.php">Menu</a>
        <a href="cart.php">Cart</a>
    </div>
</nav>

<section class="section">

    <div class="container">

        <div class="confirmation-card">

            <div class="confirmation-icon">✓</div>

            <h1 class="section-title">
                Order Successfully Placed!
            </h1>

            <p class="section-subtitle">
                Thank you for ordering from Bella Vista Dining.
                Your order is now waiting for staff confirmation.
            </p>

            <div class="confirmation-details">

                <h2>Order Details</h2>

                <p>
                    <strong>Order Number:</strong>
                    #<?= escape($order['id']) ?>
                </p>

                <p>
                    <strong>Customer:</strong>
                    <?= escape($order['customer_name']) ?>
                </p>

                <p>
                    <strong>Email:</strong>
                    <?= escape($order['customer_email']) ?>
                </p>

                <p>
                    <strong>Phone:</strong>
                    <?= escape($order['customer_phone']) ?>
                </p>

                <p>
                    <strong>Pickup Date:</strong>
                    <?= escape($order['pickup_date']) ?>
                </p>

                <p>
                    <strong>Pickup Time:</strong>
                    <?= escape($order['pickup_time']) ?>
                </p>

                <p>
                    <strong>Payment Method:</strong>
                    <?= escape($order['payment_method']) ?>
                </p>

                <p>
                    <strong>Order Status:</strong>
                    <span class="pending-status">
                        <?= escape($order['order_status']) ?>
                    </span>
                </p>

                <hr>

                <h2>Ordered Items</h2>

                <?php while ($item = $items->fetch_assoc()): ?>

                    <p>
                        <?= escape($item['item_name']) ?>
                        × <?= escape($item['quantity']) ?>

                        <span style="float:right;">
                            ₱<?= number_format(
                                $item['item_price'] * $item['quantity'],
                                2
                            ) ?>
                        </span>
                    </p>

                <?php endwhile; ?>

                <hr>

                <h2>
                    Total:
                    ₱<?= number_format($order['total_amount'], 2) ?>
                </h2>

            </div>

            <p class="confirmation-note">
                Please arrive at your scheduled pickup time.
                Payment status:
                <?= escape($order['payment_status']) ?>.
            </p>

            <a href="index.php" class="button">
                Return to Homepage
            </a>

        </div>

    </div>

</section>

</body>
</html>

<?php
$stmt->close();

// Prevent refreshing the page from displaying an old order
unset($_SESSION['completed_order_id']);
unset($_SESSION['completed_order_total']);
?>
