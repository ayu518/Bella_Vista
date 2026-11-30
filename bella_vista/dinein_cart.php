

<?php
require_once "db.php";

// Check temporary reservation details.
// The reservation has not been saved to the database yet.
if (
    empty($_SESSION['reservation_summary']) ||
    !is_array($_SESSION['reservation_summary'])
) {
    header("Location: reservation.php");
    exit;
}

$reservation = $_SESSION['reservation_summary'];

// Validate the required reservation details.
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
        header("Location: reservation.php");
        exit;
    }
}

// Initialize the food cart.
if (!isset($_SESSION['dinein_cart']) || !is_array($_SESSION['dinein_cart'])) {
    $_SESSION['dinein_cart'] = [];
}

// REMOVE ITEM
if (isset($_POST['remove_item'])) {
    $itemId = (int)$_POST['remove_item'];

    unset($_SESSION['dinein_cart'][$itemId]);

    $_SESSION['dinein_cart_message'] =
        "Item successfully removed from your order.";

    header("Location: dinein_cart.php");
    exit;
}

// UPDATE QUANTITIES
if (isset($_POST['update_cart'])) {
    if (isset($_POST['quantities']) && is_array($_POST['quantities'])) {
        foreach ($_POST['quantities'] as $itemId => $quantity) {
            $itemId = (int)$itemId;
            $quantity = (int)$quantity;

            if (!isset($_SESSION['dinein_cart'][$itemId])) {
                continue;
            }

            if ($quantity <= 0) {
                unset($_SESSION['dinein_cart'][$itemId]);
            } else {
                $_SESSION['dinein_cart'][$itemId] = min($quantity, 99);
            }
        }
    }

    $_SESSION['dinein_cart_message'] =
        "Your order has been updated.";

    header("Location: dinein_cart.php");
    exit;
}

// ESCAPE OUTPUT
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// GET ACCURATE FOOD IMAGES
function getFoodImage($itemName, $databaseImage = '') {
    $name = strtolower(trim($itemName));

    $imageMap = [
        'crispy pata' =>
            'https://www.foxyfolksy.com/wp-content/uploads/2019/12/crispy-pata-640-500x500.jpg',

        'beef kare-kare' =>
            'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/beef_kare-kare.jpg',

        'grilled salmon' =>
            'https://cdn.prod.website-files.com/697085dbdcc21b73dfd7abcf/69d7502adcd4f3ad36db56d1_grilling%20av%20fisk%20laks%20filet.png',

        'caesar salad' =>
            'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/recipe_pics_v2/medium/easy_mostly_traditional_caesar_salad.jpg',

        'sinigang na hipon' =>
            'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/shrimp_sinigang.jpg',

        'mushroom soup' =>
            'https://itsonly.recipes/images/recipeimages/velvety-thyme-mushroom-soup.webp',

        'halo-halo cheesecake' =>
            'https://nolisoli.ph/wp-content/uploads/2020/09/118864591_119280789900498_967849344868413172_n.jpg',

        'fresh fruit shakes' =>
            'https://nebula.wsimg.com/2a71252e74586175c77a4fd781585e3b?AccessKeyId=8ED8CF7A975A528D273F&alloworigin=1&disposition=0',

        'iced tea' =>
            'https://s3.amazonaws.com/grocery-project/product_images/iced-tea-1493481-1.jpeg'
    ];

    foreach ($imageMap as $keyword => $imageUrl) {
        if (strpos($name, $keyword) !== false) {
            return $imageUrl;
        }
    }

    return trim((string)$databaseImage);
}

// GET CART ITEMS FROM DATABASE
$cartItems = [];
$total = 0;

foreach ($_SESSION['dinein_cart'] as $itemId => $quantity) {
    $itemId = (int)$itemId;
    $quantity = (int)$quantity;

    if ($quantity <= 0) {
        unset($_SESSION['dinein_cart'][$itemId]);
        continue;
    }

    $stmt = $conn->prepare("
        SELECT id, item_name, price, image
        FROM menu_items
        WHERE id = ? AND is_available = 1
        LIMIT 1
    ");

    $stmt->bind_param("i", $itemId);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($item = $result->fetch_assoc()) {
        $item['quantity'] = $quantity;
        $item['subtotal'] = (float)$item['price'] * $quantity;
        $item['display_image'] = getFoodImage(
            $item['item_name'],
            $item['image'] ?? ''
        );

        $cartItems[] = $item;
        $total += $item['subtotal'];
    } else {
        unset($_SESSION['dinein_cart'][$itemId]);
    }

    $stmt->close();
}

$cartCount = array_sum($_SESSION['dinein_cart']);
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Order | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #fbf9f5;
            color: #44352b;
            font-family: Arial, sans-serif;
            line-height: 1.6;
        }

        .container {
            width: 90%;
            max-width: 1180px;
            margin: auto;
        }

        /* NAVIGATION */

        .navbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #fffdf9;
            border-bottom: 1px solid #eee5da;
            box-shadow: 0 2px 12px rgba(50, 35, 20, 0.04);
        }

        .nav-content {
            min-height: 88px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 30px;
        }

        .logo {
            flex-shrink: 0;
        }

        .logo h2 {
            margin: 0;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 27px;
            line-height: 1.2;
        }

        .logo span {
            display: block;
            margin-top: 5px;
            color: #a1846b;
            font-size: 10px;
            letter-spacing: 3px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 24px;
        }

        .nav-links a {
            color: #5e4b3e;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: 0.2s;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: #a4774e;
        }

        .nav-links .staff-link {
            padding: 10px 17px;
            background: #513729;
            color: white;
            border-radius: 5px;
        }

        .nav-links .staff-link:hover {
            background: #805b40;
            color: white;
        }

        /* MAIN SECTION */

        .section {
            min-height: 65vh;
            padding: 65px 0 90px;
        }

        .page-heading {
            text-align: center;
            margin-bottom: 38px;
        }

        .eyebrow {
            color: #a47d5c;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 3px;
        }

        .section-title {
            margin: 10px 0;
            color: #513729;
            font-family: Georgia, serif;
            font-size: clamp(32px, 4vw, 43px);
            font-weight: normal;
        }

        .section-subtitle {
            margin: 0;
            color: #85766b;
            font-size: 14px;
        }

        /* RESERVATION DETAILS */

        .reservation-info {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 25px;
            margin-bottom: 35px;
            padding: 25px 28px;
            background: #f4ede4;
            border: 1px solid #e5d8c9;
            border-radius: 8px;
        }

        .reservation-heading {
            min-width: 180px;
        }

        .reservation-heading h3 {
            margin: 0 0 5px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 23px;
            font-weight: normal;
        }

        .reservation-heading p {
            margin: 0;
            color: #927c69;
            font-size: 12px;
        }

        .reservation-details {
            flex: 1;
            display: grid;
            grid-template-columns: repeat(3, minmax(130px, 1fr));
            gap: 16px 25px;
        }

        .detail-item small {
            display: block;
            margin-bottom: 3px;
            color: #9a8069;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .detail-item strong {
            color: #513729;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        /* MESSAGE */

        .cart-message {
            margin-bottom: 25px;
            padding: 13px 17px;
            background: #edf5e9;
            border: 1px solid #c9dfbd;
            border-radius: 6px;
            color: #42633a;
            font-size: 13px;
        }

        /* CART HEADER */

        .cart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 18px;
        }

        .cart-header h2 {
            margin: 0;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 24px;
            font-weight: normal;
        }

        .cart-header span {
            color: #927c69;
            font-size: 12px;
        }

        /* CART ITEMS */

        .cart-items {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 155px minmax(0, 1fr) auto;
            align-items: center;
            gap: 25px;
            padding: 20px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 8px;
            box-shadow: 0 3px 14px rgba(60, 40, 20, 0.035);
            transition: 0.2s;
        }

        .cart-item:hover {
            border-color: #d8c5b1;
            box-shadow: 0 5px 18px rgba(60, 40, 20, 0.07);
        }

        .food-image {
            width: 155px;
            height: 125px;
            display: block;
            object-fit: cover;
            border-radius: 6px;
            background: #eee5da;
        }

        .image-placeholder {
            width: 155px;
            height: 125px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px;
            background: #f1e9df;
            border-radius: 6px;
            color: #927c69;
            font-family: Georgia, serif;
            font-size: 14px;
            text-align: center;
        }

        .cart-item-info {
            min-width: 0;
        }

        .cart-item-info h3 {
            margin: 0 0 5px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 22px;
            font-weight: normal;
        }

        .item-price {
            margin: 0 0 15px;
            color: #987653;
            font-size: 14px;
            font-weight: bold;
        }

        .quantity-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .quantity-row label {
            color: #786657;
            font-size: 12px;
        }

        .quantity-input {
            width: 80px;
            height: 37px;
            padding: 7px 9px;
            background: white;
            border: 1px solid #d9cabb;
            border-radius: 5px;
            color: #513729;
            font-size: 13px;
            outline: none;
        }

        .quantity-input:focus {
            border-color: #987653;
            box-shadow: 0 0 0 2px rgba(152, 118, 83, 0.12);
        }

        .subtotal {
            margin: 13px 0 0;
            color: #85766b;
            font-size: 13px;
        }

        .subtotal strong {
            color: #78543a;
            font-size: 15px;
        }

        /* BUTTONS */

        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 43px;
            padding: 11px 20px;
            background: #78543a;
            color: white;
            border: 1px solid #78543a;
            border-radius: 5px;
            text-decoration: none;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
            transition: 0.2s;
        }

        .button:hover {
            background: #513729;
            border-color: #513729;
        }

        .remove-button {
            background: transparent;
            color: #95674f;
            border: 1px solid #d9cabb;
        }

        .remove-button:hover {
            background: #f7eee8;
            color: #75432e;
            border-color: #b88f78;
        }

        .update-area {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        /* ORDER TOTAL */

        .cart-total {
            margin-top: 30px;
            padding: 28px;
            background: #f4ede4;
            border: 1px solid #e5d8c9;
            border-radius: 8px;
        }

        .total-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .total-label {
            color: #85766b;
            font-size: 12px;
        }

        .total-label h2 {
            margin: 4px 0 0;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 29px;
            font-weight: normal;
        }

        .total-label h2 span {
            color: #906744;
            font-weight: bold;
        }

        .cart-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .continue-button {
            background: transparent;
            color: #78543a;
        }

        .continue-button:hover {
            background: #e9ddd0;
            color: #513729;
        }

        /* EMPTY CART */

        .empty-cart {
            padding: 65px 25px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 8px;
            text-align: center;
        }

        .empty-icon {
            margin-bottom: 15px;
            color: #b49b82;
            font-size: 40px;
        }

        .empty-cart h2 {
            margin: 0 0 10px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 27px;
            font-weight: normal;
        }

        .empty-cart p {
            max-width: 430px;
            margin: 0 auto 22px;
            color: #85766b;
            font-size: 14px;
        }

        /* FOOTER */

        .footer {
            padding: 40px 0;
            background: #30231c;
            color: #e7dcd1;
        }

        .footer-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 30px;
        }

        .footer .logo h2 {
            color: white;
        }

        .footer .logo span {
            color: #c5a789;
        }

        .footer p {
            margin: 0;
            color: #c9b9aa;
            font-size: 12px;
            line-height: 2;
            text-align: right;
        }

        /* RESPONSIVE */

        @media (max-width: 900px) {
            .nav-content {
                padding: 15px 0;
                flex-direction: column;
                gap: 15px;
            }

            .nav-links {
                justify-content: center;
                gap: 15px 20px;
            }

            .reservation-info {
                flex-direction: column;
            }

            .reservation-details {
                width: 100%;
            }
        }

        @media (max-width: 650px) {
            .section {
                padding: 45px 0 65px;
            }

            .cart-item {
                grid-template-columns: 105px minmax(0, 1fr);
                gap: 15px;
                padding: 15px;
            }

            .food-image,
            .image-placeholder {
                width: 105px;
                height: 105px;
            }

            .cart-item-info h3 {
                font-size: 18px;
            }

            .remove-button {
                grid-column: 1 / -1;
                width: 100%;
            }

            .reservation-details {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .total-content {
                flex-direction: column;
                align-items: stretch;
            }

            .cart-actions {
                flex-direction: column;
            }

            .cart-actions .button {
                width: 100%;
            }

            .footer-content {
                flex-direction: column;
                align-items: flex-start;
            }

            .footer p {
                text-align: left;
            }
        }

        @media (max-width: 420px) {
            .nav-links {
                gap: 12px;
            }

            .nav-links a {
                font-size: 11px;
            }

            .reservation-details {
                grid-template-columns: 1fr 1fr;
                gap: 13px;
            }

            .cart-item {
                grid-template-columns: 85px minmax(0, 1fr);
                gap: 12px;
            }

            .food-image,
            .image-placeholder {
                width: 85px;
                height: 90px;
            }

            .cart-item-info h3 {
                font-size: 16px;
            }

            .quantity-row {
                gap: 6px;
            }
        }
    </style>
</head>

<body>

<!-- NAVIGATION -->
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
            <a href="dinein_cart.php" class="active">My Order</a>
            <a href="login.php" class="staff-link">Staff Portal</a>
        </div>

    </div>
</nav>

<!-- MAIN CONTENT -->
<section class="section">
    <div class="container">

        <div class="page-heading">
            <span class="eyebrow">YOUR FOOD SELECTION</span>

            <h1 class="section-title">My Order</h1>

            <p class="section-subtitle">
                Review the dishes selected for your upcoming reservation.
            </p>
        </div>

        <!-- RESERVATION DETAILS -->
        <div class="reservation-info">

            <div class="reservation-heading">
    <h3>Your Reservation</h3>
    <p>Not yet confirmed — complete checkout to save your booking.</p>
</div>

            <div class="reservation-details">

                <div class="detail-item">
                    <small>Customer</small>
                    <strong><?= e($reservation['name'] ?? '') ?></strong>
                </div>

                <div class="detail-item">
                    <small>Date</small>
                    <strong><?= e($reservation['date'] ?? '') ?></strong>
                </div>

                <div class="detail-item">
                    <small>Time</small>
                    <strong><?= e($reservation['time'] ?? '') ?></strong>
                </div>

                <div class="detail-item">
                    <small>Table</small>
                    <strong>
                        <?= e($reservation['table_name'] ?? '') ?>
                        (<?= e($reservation['table_type'] ?? '') ?>)
                    </strong>
                </div>

                <div class="detail-item">
                    <small>Guests</small>
                    <strong><?= (int)($reservation['guests'] ?? 0) ?> Guests</strong>
                </div>

            </div>
        </div>

        <!-- SUCCESS MESSAGE -->
        <?php if (!empty($_SESSION['dinein_cart_message'])): ?>

            <div class="cart-message">
                <?= e($_SESSION['dinein_cart_message']) ?>
            </div>

            <?php unset($_SESSION['dinein_cart_message']); ?>

        <?php endif; ?>

        <?php if (!empty($cartItems)): ?>

            <div class="cart-header">
                <h2>Selected Dishes</h2>
                <span><?= (int)$cartCount ?> item(s) in your order</span>
            </div>

            <form method="POST" action="dinein_cart.php">

                <div class="cart-items">

                    <?php foreach ($cartItems as $item): ?>

                        <div class="cart-item">

                            <?php if (!empty($item['display_image'])): ?>

                                <img
                                    class="food-image"
                                    src="<?= e($item['display_image']) ?>"
                                    alt="<?= e($item['item_name']) ?>"
                                    loading="lazy"
                                    onerror="this.outerHTML='<div class=&quot;image-placeholder&quot;>Image unavailable</div>';"
                                >

                            <?php else: ?>

                                <div class="image-placeholder">
                                    <?= e($item['item_name']) ?>
                                </div>

                            <?php endif; ?>

                            <div class="cart-item-info">

                                <h3><?= e($item['item_name']) ?></h3>

                                <p class="item-price">
                                    ₱<?= number_format((float)$item['price'], 2) ?>
                                </p>

                                <div class="quantity-row">

                                    <label for="quantity-<?= (int)$item['id'] ?>">
                                        Quantity
                                    </label>

                                    <input
                                        class="quantity-input"
                                        id="quantity-<?= (int)$item['id'] ?>"
                                        type="number"
                                        name="quantities[<?= (int)$item['id'] ?>]"
                                        value="<?= (int)$item['quantity'] ?>"
                                        min="0"
                                        max="99"
                                        data-price="<?= e($item['price']) ?>"
                                    >

                                </div>

                                <p class="subtotal">
                                    Subtotal:
                                    <strong class="item-subtotal">
                                        ₱<?= number_format((float)$item['subtotal'], 2) ?>
                                    </strong>
                                </p>

                            </div>

                            <button
                                type="submit"
                                name="remove_item"
                                value="<?= (int)$item['id'] ?>"
                                class="button remove-button"
                                onclick="return confirm('Remove this item from your order?');"
                            >
                                Remove Item
                            </button>

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="update-area">
                    <button
                        type="submit"
                        name="update_cart"
                        value="1"
                        class="button"
                    >
                        Update Order
                    </button>
                </div>

            </form>

            <!-- ORDER TOTAL -->
            <div class="cart-total">

                <div class="total-content">

                    <div class="total-label">
                        Food Order Total

                        <h2>
                            <span id="cartTotal">
                                ₱<?= number_format($total, 2) ?>
                            </span>
                        </h2>
                    </div>

                    <div class="cart-actions">

                        <a href="dinein_menu.php" class="button continue-button">
                            Continue Browsing
                        </a>

                        <a href="dinein_checkout.php" class="button">
                            Proceed to Checkout
                        </a>

                    </div>

                </div>

            </div>

        <?php else: ?>

            <div class="empty-cart">

                <div class="empty-icon">♡</div>

                <h2>Your Order Is Empty</h2>

                <p>
                    You haven't selected any dishes yet.
                    Browse our menu and choose the food you would
                    like to enjoy during your reservation.
                </p>

                <a href="dinein_menu.php" class="button">
                    Browse Our Menu
                </a>

            </div>

        <?php endif; ?>

    </div>
</section>

<!-- FOOTER -->
<footer class="footer">
    <div class="container footer-content">

        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · SOUL</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM
            <br>
            Closed every Monday
            <br>
            Bella Vista Estate
            <br>
            © <?= date("Y") ?> Bella Vista Dining
        </p>

    </div>
</footer>

<!-- LIVE TOTAL CALCULATION -->
<script>
document.addEventListener("DOMContentLoaded", function () {

    const quantityInputs = document.querySelectorAll(".quantity-input");
    const cartTotal = document.getElementById("cartTotal");

    function updateTotals() {

        let total = 0;

        quantityInputs.forEach(function (input) {

            let quantity = parseInt(input.value) || 0;
            const price = parseFloat(input.dataset.price) || 0;

            quantity = Math.max(0, Math.min(quantity, 99));

            const subtotal = price * quantity;
            total += subtotal;

            const item = input.closest(".cart-item");
            const subtotalElement = item.querySelector(".item-subtotal");

            subtotalElement.textContent =
                "₱" + subtotal.toLocaleString("en-PH", {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
        });

        cartTotal.textContent =
            "₱" + total.toLocaleString("en-PH", {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
    }

    quantityInputs.forEach(function (input) {
        input.addEventListener("input", updateTotals);
    });

});
</script>

</body>
</html>
