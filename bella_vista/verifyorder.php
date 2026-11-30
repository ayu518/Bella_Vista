
<?php
require_once "db.php";

// Make sure the customer has items in the cart
if (empty($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

// Only accept information submitted from checkout.php
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: checkout.php");
    exit;
}

$name = trim($_POST['customer_name'] ?? '');
$email = trim($_POST['customer_email'] ?? '');
$phone = trim($_POST['customer_phone'] ?? '');
$pickup_date = $_POST['pickup_date'] ?? '';
$pickup_time = $_POST['pickup_time'] ?? '';
$payment = $_POST['payment_method'] ?? '';

// Validate customer information
if (
    $name === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) ||
    $pickup_date === '' ||
    $pickup_time === '' ||
    !in_array($payment, ['Cash', 'Card', 'Online'], true)
) {
    die("Invalid information. Please return to checkout and check your details.");
}

// Validate pickup date and time
if ($pickup_date < date('Y-m-d')) {
    die("Pickup date cannot be in the past.");
}

if ($pickup_time < '10:00' || $pickup_time > '21:00') {
    die("Pickup time must be between 10:00 AM and 9:00 PM.");
}

// Save checkout details in the session
$_SESSION['checkout_details'] = [
    'name' => $name,
    'email' => $email,
    'phone' => $phone,
    'pickup_date' => $pickup_date,
    'pickup_time' => $pickup_time,
    'payment' => $payment
];

// Get cart items from the database
$cartItems = [];
$total = 0;

foreach ($_SESSION['cart'] as $item_id => $quantity) {
    $stmt = $conn->prepare(
        "SELECT id, item_name, price
         FROM menu_items
         WHERE id = ? AND is_available = 1"
    );

    $stmt->bind_param("i", $item_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($item = $result->fetch_assoc()) {
        $item['quantity'] = (int)$quantity;
        $item['subtotal'] = $item['price'] * $item['quantity'];

        $cartItems[] = $item;
        $total += $item['subtotal'];
    }

    $stmt->close();
}

if (empty($cartItems)) {
    header("Location: cart.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Order | Bella Vista Dining</title>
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

        <h1 class="section-title">Review Your Order</h1>
        <p class="section-subtitle">
            Please check your information before placing your order.
        </p>

        <div class="checkout-layout">

            <div class="checkout-form">

                <h2>Customer Information</h2>

                <p><strong>Name:</strong> <?= e($name) ?></p>
                <p><strong>Email:</strong> <?= e($email) ?></p>
                <p><strong>Mobile Number:</strong> <?= e($phone) ?></p>

                <hr>

                <h2>Pickup Information</h2>

                <p><strong>Pickup Date:</strong> <?= e($pickup_date) ?></p>
                <p><strong>Pickup Time:</strong> <?= e($pickup_time) ?></p>
                <p><strong>Payment Method:</strong> <?= e($payment) ?></p>

                <hr>

                <form action="place_order.php" method="POST">
                    <button type="submit" class="button">
                        Confirm and Place Order
                    </button>
                </form>

                <p class="continue-shopping">
                    <a href="cart.php">Return to Cart</a>
                </p>

            </div>

            <div class="checkout-summary">

                <h2>Order Summary</h2>

                <?php foreach ($cartItems as $item): ?>
                    <div class="checkout-item">
                        <div>
                            <strong><?= e($item['item_name']) ?></strong>
                            <p>Quantity: <?= $item['quantity'] ?></p>
                        </div>

                        <span>
                            ₱<?= number_format($item['subtotal'], 2) ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <div class="checkout-total">
                    <strong>Total:</strong>
                    <strong>₱<?= number_format($total, 2) ?></strong>
                </div>

            </div>

        </div>

    </div>
</section>

</body>
</html>
