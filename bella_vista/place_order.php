
<?php
require_once "db.php";

// Check if customer came from the verification page
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: checkout.php");
    exit;
}

// Check cart and customer information
if (
    empty($_SESSION['cart']) ||
    empty($_SESSION['checkout_details'])
) {
    header("Location: cart.php");
    exit;
}

$customer = $_SESSION['checkout_details'];

$name = $customer['name'];
$email = $customer['email'];
$phone = $customer['phone'];
$date = $customer['date'];
$time = $customer['time'];
$payment = $customer['payment'];

try {
    $conn->begin_transaction();

    // Get current cart items and prices from database
    $cartItems = [];
    $total = 0;

    foreach ($_SESSION['cart'] as $item_id => $quantity) {

        $stmt = $conn->prepare(
            "SELECT id, price
             FROM menu_items
             WHERE id = ? AND is_available = 1"
        );

        $stmt->bind_param("i", $item_id);
        $stmt->execute();

        $result = $stmt->get_result();
        $item = $result->fetch_assoc();

        $stmt->close();

        if (!$item || (int)$quantity < 1) {
            throw new Exception("One of your selected menu items is unavailable.");
        }

        $cartItems[] = [
            'id' => $item['id'],
            'quantity' => (int)$quantity,
            'price' => (float)$item['price']
        ];

        $total += (float)$item['price'] * (int)$quantity;
    }

    if (empty($cartItems)) {
        throw new Exception("Your cart is empty.");
    }

    // Save main order
    $orderType = "Pre-order";
    $orderStatus = "Pending";
    $paymentStatus = "Unpaid";

    $stmt = $conn->prepare(
        "INSERT INTO orders
        (order_type, order_status, total_amount,
         payment_status, payment_method,
         customer_name, customer_email, customer_phone,
         pickup_date, pickup_time)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "ssdsssssss",
        $orderType,
        $orderStatus,
        $total,
        $paymentStatus,
        $payment,
        $name,
        $email,
        $phone,
        $date,
        $time
    );

    if (!$stmt->execute()) {
        throw new Exception("Could not save your order.");
    }

    $orderId = $conn->insert_id;
    $stmt->close();

    // Save each food item
    $itemStmt = $conn->prepare(
        "INSERT INTO order_items
        (order_id, menu_item_id, quantity, item_price)
        VALUES (?, ?, ?, ?)"
    );

    foreach ($cartItems as $item) {

        $itemStmt->bind_param(
            "iiid",
            $orderId,
            $item['id'],
            $item['quantity'],
            $item['price']
        );

        if (!$itemStmt->execute()) {
            throw new Exception("Could not save an order item.");
        }
    }

    $itemStmt->close();

    // Update sold quantities
    $soldStmt = $conn->prepare(
        "UPDATE menu_items
         SET sold = sold + ?
         WHERE id = ?"
    );

    foreach ($cartItems as $item) {
        $soldStmt->bind_param(
            "ii",
            $item['quantity'],
            $item['id']
        );

        if (!$soldStmt->execute()) {
            throw new Exception("Could not update menu sales.");
        }
    }

    $soldStmt->close();

    // Save order ID for confirmation page
    $_SESSION['completed_order_id'] = $orderId;
    $_SESSION['completed_order_total'] = $total;

    // Finish database transaction
    $conn->commit();

    // Clear cart and checkout information
    unset($_SESSION['cart']);
    unset($_SESSION['checkout_details']);

    header("Location: order_confirmation.php");
    exit;

} catch (Exception $e) {

    $conn->rollback();

    die("Order could not be completed: " .
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
?>
