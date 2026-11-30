
<?php
require_once "db.php";

// Check if cart has items
if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$cartItems = [];
$total = 0;

// Get cart products
foreach ($_SESSION['cart'] as $item_id => $quantity) {

    $stmt = $conn->prepare(
        "SELECT id, item_name, price, image
         FROM menu_items
         WHERE id = ? AND is_available = 1"
    );

    $stmt->bind_param("i", $item_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($item = $result->fetch_assoc()) {

        $item['quantity'] = $quantity;
        $item['subtotal'] = $item['price'] * $quantity;

        $cartItems[] = $item;
        $total += $item['subtotal'];
    }

    $stmt->close();
}

if (empty($cartItems)) {
    header("Location: cart.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">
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
            <small>ALMOST THERE</small>
            <h1 class="section-title">Checkout</h1>
            <p class="section-subtitle">
                Enter your information to prepare your pickup order.
            </p>
        </div>

        <div class="checkout-layout">

            <!-- Customer Information -->
            <div class="checkout-form">

                <h2>Customer Information</h2>

                <form action="verifyorder.php" method="POST">

                    <label>Full Name</label>
                    <input
                        type="text"
                        name="customer_name"
                        placeholder="Enter your full name"
                        required
                    >

                    <label>Email Address</label>
                    <input
                        type="email"
                        name="customer_email"
                        placeholder="Enter your email"
                        required
                    >

                    <label>Mobile Number</label>
                    <input
                        type="tel"
                        name="customer_phone"
                        placeholder="Enter your mobile number"
                        required
                    >

                    <h2>Pickup Information</h2>

                    <label>Pickup Date</label>
                    <input
                        type="date"
                        name="pickup_date"
                        min="<?php echo date('Y-m-d'); ?>"
                        required
                    >

                    <label>Pickup Time</label>
                    <input
                        type="time"
                        name="pickup_time"
                        min="10:00"
                        max="21:00"
                        required
                    >

                    <h2>Payment Method</h2>

                    <label>Choose Payment Method</label>

                    <select name="payment_method" required>
                        <option value="">Select Payment Method</option>
                        <option value="Cash">Cash upon pickup</option>
                        <option value="Card">Card upon pickup</option>
                        <option value="Online">Online Payment</option>
                    </select>

                    <button
                        type="submit"
                        name="continue_checkout"
                        class="button"
                    >
                        Continue to Verification
                    </button>

                </form>

            </div>

            <!-- Order Summary -->
            <div class="checkout-summary">

                <h2>Your Order</h2>

                <?php foreach ($cartItems as $item): ?>

                    <div class="checkout-item">

                        <div>
                            <h4>
                                <?php echo htmlspecialchars($item['item_name']); ?>
                            </h4>

                            <p>
                                Quantity: <?php echo (int)$item['quantity']; ?>
                            </p>
                        </div>

                        <strong>
                            ₱<?php echo number_format($item['subtotal'], 2); ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

                <hr>

                <div class="checkout-total">
                    <span>Total Amount</span>

                    <strong>
                        ₱<?php echo number_format($total, 2); ?>
                    </strong>
                </div>

                <a href="cart.php" class="continue-shopping">
                    Back to Cart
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
