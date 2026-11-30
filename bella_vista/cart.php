
<?php
require_once "db.php";

// Create cart if it does not exist
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Food images for the required menu items
$foodImages = [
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

// ADD ITEM TO CART
if (isset($_POST['add_to_cart'])) {

    $item_id = (int)($_POST['item_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 1);

    if ($quantity < 1 || $quantity > 99) {
        $quantity = 1;
    }

    $stmt = $conn->prepare(
        "SELECT id FROM menu_items
         WHERE id = ? AND is_available = 1
         LIMIT 1"
    );

    $stmt->bind_param("i", $item_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows > 0) {

        $currentQuantity = (int)($_SESSION['cart'][$item_id] ?? 0);

        $_SESSION['cart'][$item_id] = min(
            99,
            $currentQuantity + $quantity
        );

        $_SESSION['cart_message'] =
            "Item successfully added to your cart! You can continue browsing our menu.";

    } else {

        $_SESSION['cart_message'] =
            "Sorry, this menu item is no longer available.";

    }

    $stmt->close();

    if (isset($_POST['return_to_menu'])) {
        header("Location: menu.php");
    } else {
        header("Location: cart.php");
    }

    exit;
}

// REMOVE ITEM
if (isset($_POST['remove_item'])) {

    $item_id = (int)$_POST['remove_item'];

    unset($_SESSION['cart'][$item_id]);

    header("Location: cart.php");
    exit;
}

// UPDATE QUANTITY
if (isset($_POST['update_cart'])) {

    if (isset($_POST['quantities']) && is_array($_POST['quantities'])) {

        foreach ($_POST['quantities'] as $item_id => $quantity) {

            $item_id = (int)$item_id;
            $quantity = (int)$quantity;

            if ($quantity <= 0) {

                unset($_SESSION['cart'][$item_id]);

            } elseif (isset($_SESSION['cart'][$item_id])) {

                $_SESSION['cart'][$item_id] = min($quantity, 99);

            }
        }
    }

    header("Location: cart.php");
    exit;
}

// GET CART ITEMS FROM DATABASE
$cartItems = [];
$total = 0;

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

        // Use database image if available.
        // Otherwise, use the matching food image.
        $itemKey = strtolower(trim($item['item_name']));

        $item['display_image'] = !empty($item['image'])
            ? $item['image']
            : ($foodImages[$itemKey] ??
                'https://images.unsplash.com/photo-1547592180-85f173990554?auto=format&fit=crop&w=800&q=80');

        $cartItems[] = $item;

        $total += $item['subtotal'];

    } else {

        unset($_SESSION['cart'][$item_id]);

    }

    $stmt->close();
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

    <title>Your Cart | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #44352b;
            background: #fbf9f5;
            font-family: Arial, sans-serif;
            line-height: 1.7;
        }

        .container {
            width: 90%;
            max-width: 1180px;
            margin: 0 auto;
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
            background: #513729;
            color: white;
            padding: 10px 17px;
            border-radius: 5px;
        }

        .nav-links .staff-link:hover {
            background: #805b40;
            color: white;
        }

        /* PAGE */

        .section {
            min-height: 65vh;
            padding: 75px 0 90px;
        }

        .center {
            text-align: center;
        }

        .center small {
            color: #a47d5c;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 3px;
        }

        .section-title {
            margin: 10px 0 12px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: clamp(30px, 4vw, 40px);
            font-weight: normal;
        }

        .section-subtitle {
            color: #85766b;
            font-size: 14px;
        }

        /* CART ITEMS */

        .cart-items {
            margin-top: 40px;
        }

        .cart-item {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-bottom: 18px;
            padding: 22px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 6px;
            box-shadow: 0 3px 12px rgba(60, 40, 20, 0.04);
        }

        .cart-item img {
            width: 125px;
            height: 110px;
            object-fit: cover;
            border-radius: 5px;
        }

        .cart-item-info {
            flex: 1;
            min-width: 0;
        }

        .cart-item-info h3 {
            margin: 0 0 5px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 21px;
        }

        .cart-item-info p {
            margin: 5px 0;
            color: #85766b;
            font-size: 13px;
        }

        .cart-item-info label {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
            color: #5e4b3e;
            font-size: 13px;
        }

        .cart-item-info input {
            width: 75px;
            padding: 8px;
            border: 1px solid #d9cabb;
            border-radius: 4px;
            color: #513729;
            background: white;
        }

        .cart-item-info strong {
            color: #906744;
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
            border-radius: 4px;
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
            border: 1px solid #cdbba8;
        }

        .remove-button:hover {
            background: #f7eee8;
            color: #75432e;
            border-color: #b88f78;
        }

        .update-button {
            margin-top: 12px;
        }

        /* CART TOTAL */

        .cart-total {
            margin-top: 35px;
            padding: 25px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 6px;
            text-align: right;
        }

        .cart-total h2 {
            margin: 0 0 20px;
            color: #513729;
            font-family: Georgia, serif;
            font-size: 26px;
            font-weight: normal;
        }

        .cart-total h2 span {
            color: #906744;
            font-weight: bold;
        }

        .cart-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 12px;
        }

        /* EMPTY CART */

        .empty-cart {
            margin-top: 40px;
            padding: 50px 20px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 6px;
            text-align: center;
        }

        .empty-cart h2 {
            color: #513729;
            font-family: Georgia, serif;
            font-weight: normal;
        }

        .empty-cart p {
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
        }

        @media (max-width: 700px) {
            .section {
                padding: 55px 0 65px;
            }

            .cart-item {
                align-items: flex-start;
                flex-wrap: wrap;
                gap: 15px;
            }

            .cart-item img {
                width: 100px;
                height: 95px;
            }

            .cart-item-info {
                flex: 1;
            }

            .cart-item .remove-button {
                width: 100%;
            }

            .cart-total {
                text-align: center;
            }

            .cart-actions {
                justify-content: center;
            }

            .footer-content {
                flex-direction: column;
                align-items: flex-start;
            }

            .footer p {
                text-align: left;
            }
        }

        @media (max-width: 450px) {
            .nav-links {
                gap: 12px;
            }

            .nav-links a {
                font-size: 12px;
            }

            .cart-actions {
                flex-direction: column;
            }

            .cart-actions .button {
                width: 100%;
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
            <a href="cart.php" class="active">Cart</a>
            <a href="login.php" class="staff-link">Staff Portal</a>
        </div>

    </div>
</nav>

<section class="section">

    <div class="container">

        <div class="center">

            <small>YOUR SELECTION</small>

            <h1 class="section-title">Your Shopping Cart</h1>

            <p class="section-subtitle">
                Review your selected dishes before checkout.
            </p>

        </div>

        <?php if (!empty($cartItems)): ?>

            <form method="POST" action="cart.php">

                <div class="cart-items">

                    <?php foreach ($cartItems as $item): ?>

                        <div class="cart-item">

                            <img
                                src="<?= e($item['display_image']) ?>"
                                alt="<?= e($item['item_name']) ?>"
                            >

                            <div class="cart-item-info">

                                <h3><?= e($item['item_name']) ?></h3>

                                <p>
                                    ₱<?= number_format((float)$item['price'], 2) ?>
                                </p>

                                <label>
                                    Quantity:

                                    <input
                                        type="number"
                                        name="quantities[<?= (int)$item['id'] ?>]"
                                        value="<?= (int)$item['quantity'] ?>"
                                        min="0"
                                        max="99"
                                    >
                                </label>

                                <p>
                                    Subtotal:
                                    <strong>
                                        ₱<?= number_format((float)$item['subtotal'], 2) ?>
                                    </strong>
                                </p>

                            </div>

                            <button
                                type="submit"
                                name="remove_item"
                                value="<?= (int)$item['id'] ?>"
                                class="button remove-button"
                                onclick="return confirm('Remove this item from your cart?');"
                            >
                                Remove
                            </button>

                        </div>

                    <?php endforeach; ?>

                </div>

                <button
                    type="submit"
                    name="update_cart"
                    value="1"
                    class="button update-button"
                >
                    Update Cart
                </button>

            </form>

            <div class="cart-total">

                <h2>
                    Total:
                    <span>₱<?= number_format($total, 2) ?></span>
                </h2>

                <div class="cart-actions">

                    <a href="menu.php" class="button">
                        Continue Shopping
                    </a>

                    <a href="checkout.php" class="button">
                        Proceed to Checkout
                    </a>

                </div>

            </div>

        <?php else: ?>

            <div class="empty-cart">

                <h2>Your Cart Is Empty</h2>

                <p>
                    Browse our menu and add your favorite dishes.
                </p>

                <a href="menu.php" class="button">
                    Browse Menu
                </a>

            </div>

        <?php endif; ?>

    </div>

</section>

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

</body>
</html>
