
<?php
require_once "db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Check temporary reservation details.
if (
    empty($_SESSION['reservation_summary']) ||
    !is_array($_SESSION['reservation_summary'])
) {
    header("Location: reservation.php");
    exit;
}

$reservation = $_SESSION['reservation_summary'];

$requiredFields = [
    'name', 'date', 'time', 'table_id',
    'table_name', 'table_type', 'guests'
];

foreach ($requiredFields as $field) {
    if (!isset($reservation[$field]) || $reservation[$field] === '') {
        header("Location: reservation.php");
        exit;
    }
}

// Initialize food cart.
if (!isset($_SESSION['dinein_cart']) || !is_array($_SESSION['dinein_cart'])) {
    $_SESSION['dinein_cart'] = [];
}

// AJAX: Add item to cart.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_add_dinein_item'])) {
    header('Content-Type: application/json');

    $id = (int)($_POST['item_id'] ?? 0);
    $qty = (int)($_POST['quantity'] ?? 0);

    if ($id <= 0 || $qty < 1 || $qty > 99) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid quantity.'
        ]);
        exit;
    }

    // Only allow available and non-deleted menu items.
    $stmt = $conn->prepare("
        SELECT item_name
        FROM menu_items
        WHERE id = ?
          AND is_available = 1
          AND is_deleted = 0
        LIMIT 1
    ");

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$item) {
        echo json_encode([
            'success' => false,
            'message' => 'This item is unavailable or has been removed from the menu.'
        ]);
        exit;
    }

    $current = (int)($_SESSION['dinein_cart'][$id] ?? 0);

    if ($current + $qty > 99) {
        echo json_encode([
            'success' => false,
            'message' => 'Maximum quantity is 99.'
        ]);
        exit;
    }

    $_SESSION['dinein_cart'][$id] = $current + $qty;

    echo json_encode([
        'success' => true,
        'message' => $item['item_name'] . ' added to your order.',
        'cartCount' => array_sum($_SESSION['dinein_cart'])
    ]);
    exit;
}

// Food image fallbacks for original menu items.
$foodImages = [
    'crispy pata' => 'https://www.foxyfolksy.com/wp-content/uploads/2019/12/crispy-pata-640-500x500.jpg',
    'beef kare-kare' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/beef_kare-kare.jpg',
    'grilled salmon' => 'https://cdn.prod.website-files.com/697085dbdcc21b73dfd7abcf/69d7502adcd4f3ad36db56d1_grilling%20av%20fisk%20laks%20filet.png',
    'caesar salad' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/recipe_pics_v2/medium/easy_mostly_traditional_caesar_salad.jpg',
    'sinigang na hipon' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/shrimp_sinigang.jpg',
    'mushroom soup' => 'https://itsonly.recipes/images/recipeimages/velvety-thyme-mushroom-soup.webp',
    'halo-halo cheesecake' => 'https://nolisoli.ph/wp-content/uploads/2020/09/118864591_119280789900498_967849344868413172_n.jpg',
    'fresh fruit shakes' => 'https://nebula.wsimg.com/2a71252e74586175c77a4fd781585e3b?AccessKeyId=8ED8CF7A975A528D273F&alloworigin=1&disposition=0',
    'iced tea' => 'https://s3.amazonaws.com/grocery-project/product_images/iced-tea-1493481-1.jpeg'
];

// Get all active menu items, including out-of-stock items.
$sql = "
    SELECT
        mi.id,
        mi.item_name,
        mi.description,
        mi.price,
        mi.image,
        mi.is_available,
        c.category_name,
        GROUP_CONCAT(
            DISTINCT a.allergen_name
            ORDER BY a.allergen_name
            SEPARATOR ', '
        ) AS allergens
    FROM menu_items mi
    LEFT JOIN categories c
        ON mi.category_id = c.id
    LEFT JOIN menu_item_ingredients mii
        ON mi.id = mii.menu_item_id
    LEFT JOIN ingredient_allergens ia
        ON mii.ingredient_id = ia.ingredient_id
    LEFT JOIN allergens a
        ON ia.allergen_id = a.id
    WHERE mi.is_deleted = 0
    GROUP BY
        mi.id,
        mi.item_name,
        mi.description,
        mi.price,
        mi.image,
        mi.is_available,
        c.category_name
    ORDER BY
        c.category_name ASC,
        mi.item_name ASC
";

$result = $conn->query($sql);

// Fallback if allergen tables are unavailable.
if (!$result) {
    $result = $conn->query("
        SELECT
            mi.id,
            mi.item_name,
            mi.description,
            mi.price,
            mi.image,
            mi.is_available,
            c.category_name,
            NULL AS allergens
        FROM menu_items mi
        LEFT JOIN categories c
            ON mi.category_id = c.id
        WHERE mi.is_deleted = 0
        ORDER BY
            c.category_name ASC,
            mi.item_name ASC
    ");
}

// Group menu items dynamically using database categories.
$categories = [];

if ($result) {
    while ($item = $result->fetch_assoc()) {
        $category = $item['category_name'] ?: 'Our Menu';
        $categories[$category][] = $item;
    }
}

$cartCount = array_sum($_SESSION['dinein_cart']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Your Food | Bella Vista Dining</title>
<link rel="stylesheet" href="assets/style.css">

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    background: #fbf9f5;
    color: #44352b;
    font-family: Arial, sans-serif;
    line-height: 1.6;
}

.container {
    width: 90%;
    max-width: 1200px;
    margin: auto;
}

/* Navigation */
.navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fffdf9;
    border-bottom: 1px solid #eee5da;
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
    color: #513729;
    font: 27px Georgia, serif;
}

.logo span {
    display: block;
    color: #a1846b;
    font-size: 10px;
    letter-spacing: 3px;
}

.nav-links {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
}

.nav-links a {
    color: #5e4b3e;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.nav-links a:hover,
.nav-links .active {
    color: #a4774e;
}

.staff-link {
    padding: 10px 15px;
    background: #513729;
    border-radius: 4px;
    color: white !important;
}

/* Page heading */
.page-intro {
    padding: 55px 0;
    background: #f7f3ed;
    text-align: center;
}

.page-intro small {
    color: #a47d5c;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 3px;
}

.page-intro h1 {
    margin: 12px 0;
    color: #513729;
    font: normal clamp(34px, 5vw, 46px) Georgia, serif;
}

.page-intro p {
    max-width: 650px;
    margin: auto;
    color: #85766b;
    font-size: 14px;
}

/* Main content */
.menu-section {
    padding: 35px 0 70px;
}

.reservation-info {
    margin-bottom: 35px;
    padding: 22px;
    background: #fffdf9;
    border: 1px solid #eee5da;
    border-radius: 7px;
}

.reservation-info h3 {
    margin: 0 0 15px;
    color: #513729;
    font: 22px Georgia, serif;
}

.reservation-details {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px 20px;
}

.reservation-details p {
    margin: 0;
    color: #77685d;
    font-size: 13px;
}

.reservation-details strong {
    color: #513729;
}

/* Category navigation */
.category-nav {
    position: sticky;
    top: 88px;
    z-index: 900;
    background: #fffdf9;
    border-bottom: 1px solid #eee5da;
}

.category-links {
    display: flex;
    gap: 10px;
    padding: 13px 0;
    overflow-x: auto;
}

.category-links a {
    flex-shrink: 0;
    padding: 8px 16px;
    background: #f7f3ed;
    border: 1px solid #e9dfd3;
    border-radius: 25px;
    color: #705746;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
}

.category-links a:hover {
    background: #78543a;
    color: white;
}

/* Menu cards */
.menu-category {
    margin: 40px 0 55px;
    scroll-margin-top: 165px;
}

.category-heading {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
}

.category-heading h2 {
    margin: 0;
    color: #513729;
    font: 28px Georgia, serif;
}

.category-heading span {
    flex: 1;
    height: 1px;
    background: #e5d9cb;
}

.menu-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 24px;
}

.menu-card {
    position: relative;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #fffdf9;
    border: 1px solid #eee5da;
    border-radius: 7px;
    box-shadow: 0 4px 14px rgba(60,40,20,.05);
}

.menu-card img {
    width: 100%;
    height: 210px;
    display: block;
    object-fit: cover;
    background: #eee5da;
}

.menu-info {
    display: flex;
    flex-direction: column;
    flex: 1;
    padding: 18px;
}

.menu-info h3 {
    margin: 0 0 8px;
    color: #513729;
    font: 21px Georgia, serif;
}

.menu-description {
    flex: 1;
    margin: 0 0 15px;
    color: #85766b;
    font-size: 13px;
}

/* Allergen information */
.allergen-box {
    margin: 5px 0 15px;
    padding: 11px 13px;
    background: #f7f3ed;
    border-left: 3px solid #b18b67;
    border-radius: 3px;
}

.allergen-box strong {
    display: block;
    margin-bottom: 4px;
    color: #513729;
    font-size: 10px;
    letter-spacing: .7px;
}

.allergen-box p {
    margin: 0;
    color: #77685d;
    font-size: 12px;
}

.no-allergen {
    color: #85766b;
    font-size: 11px;
    font-style: italic;
}

/* Price and button */
.menu-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding-top: 15px;
    border-top: 1px solid #eee5da;
}

.menu-price {
    color: #906744;
    font-size: 17px;
    font-weight: bold;
}

.add-button {
    padding: 10px 15px;
    background: #78543a;
    border: 1px solid #78543a;
    border-radius: 4px;
    color: white;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.add-button:hover {
    background: #513729;
}

/* Out of stock */
.menu-card.out-of-stock img {
    filter: grayscale(100%);
}

.menu-card.out-of-stock .menu-info {
    background: #f0eeeb;
}

.stock-label {
    display: inline-block;
    width: fit-content;
    margin-bottom: 12px;
    padding: 7px 12px;
    background: #777;
    border-radius: 3px;
    color: white;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 1px;
}

.out-of-stock .add-button {
    background: #aaa;
    border-color: #aaa;
    cursor: not-allowed;
}

/* Bottom buttons */
.bottom-actions {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
    margin-top: 35px;
    padding: 22px;
    background: #fffdf9;
    border: 1px solid #eee5da;
    border-radius: 7px;
}

.button {
    display: inline-block;
    padding: 12px 20px;
    background: #78543a;
    border: 1px solid #78543a;
    border-radius: 4px;
    color: white;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
}

.secondary-button {
    background: transparent;
    color: #705746;
    border-color: #cdbba8;
}

/* Allergy reminder */
.allergen-reminder {
    margin-top: 25px;
    padding: 17px 20px;
    background: #f7f3ed;
    border-left: 3px solid #b18b67;
    color: #77685d;
    font-size: 12px;
}

/* Modal */
.modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 2000;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(35,25,18,.55);
}

.modal-overlay.show {
    display: flex;
}

.quantity-modal {
    width: 100%;
    max-width: 400px;
    padding: 25px;
    background: #fffdf9;
    border-radius: 8px;
}

.modal-header,
.modal-total,
.modal-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.modal-header h2 {
    margin: 0;
    color: #513729;
    font: 24px Georgia, serif;
}

.close-modal {
    background: none;
    border: none;
    font-size: 25px;
    cursor: pointer;
}

.modal-item-name {
    margin: 15px 0 3px;
    font-weight: bold;
}

.modal-item-price {
    color: #906744;
}

.quantity-label {
    display: block;
    margin: 15px 0 8px;
    font-size: 13px;
    font-weight: bold;
}

.quantity-control {
    display: flex;
    align-items: center;
    gap: 12px;
}

.quantity-control button {
    width: 38px;
    height: 38px;
    background: #f7f3ed;
    border: 1px solid #e5d9cb;
    border-radius: 4px;
    font-size: 19px;
    cursor: pointer;
}

.quantity-control input {
    width: 75px;
    height: 38px;
    text-align: center;
    border: 1px solid #d9cabb;
    border-radius: 4px;
}

.modal-total {
    padding: 15px 0;
    margin-top: 15px;
    border-top: 1px solid #eee5da;
    font-weight: bold;
}

.modal-actions button {
    flex: 1;
    padding: 11px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: bold;
}

.cancel-button {
    background: white;
    border: 1px solid #cdbba8;
    color: #705746;
}

.confirm-button {
    background: #78543a;
    border: 1px solid #78543a;
    color: white;
}

.confirm-button:disabled {
    opacity: .6;
    cursor: wait;
}

/* Toast */
.toast {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 3000;
    padding: 13px 18px;
    background: #513729;
    border-radius: 5px;
    color: white;
    opacity: 0;
    visibility: hidden;
    transition: .2s;
}

.toast.show {
    opacity: 1;
    visibility: visible;
}

.toast.error {
    background: #8b3f32;
}

/* Footer */
.footer {
    padding: 35px 0;
    background: #30231c;
    color: #e7dcd1;
}

.footer-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 25px;
}

.footer p {
    margin: 0;
    color: #c9b9aa;
    font-size: 12px;
    line-height: 2;
    text-align: right;
}

.footer .logo h2 {
    color: white;
}

.footer .logo span {
    color: #c5a789;
}

/* Responsive */
@media(max-width: 900px) {
    .nav-content {
        padding: 15px 0;
        flex-direction: column;
    }

    .nav-links {
        justify-content: center;
    }

    .menu-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .menu-grid,
    .reservation-details {
        grid-template-columns: 1fr;
    }

    .footer-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer p {
        text-align: left;
    }

    .bottom-actions {
        flex-direction: column;
    }

    .bottom-actions a {
        text-align: center;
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
            <a href="dinein_cart.php" class="active">
                My Order (<span id="navCartCount"><?= (int)$cartCount ?></span>)
            </a>
            <a href="login.php" class="staff-link">Staff Portal</a>
        </div>
    </div>
</nav>

<section class="page-intro">
    <div class="container">
        <small>FRESH FROM OUR KITCHEN</small>
        <h1>Choose Your Food</h1>
        <p>Explore our freshly prepared dishes and add your favorites to your reservation.</p>
    </div>
</section>

<main class="menu-section">
<div class="container">

    <div class="reservation-info">
        <h3>Your Reservation</h3>

        <div class="reservation-details">
            <p><strong>Booking:</strong> Not yet confirmed</p>
            <p><strong>Name:</strong> <?= e($reservation['name'] ?? '') ?></p>
            <p><strong>Date:</strong> <?= e($reservation['date'] ?? '') ?></p>
            <p><strong>Time:</strong> <?= e($reservation['time'] ?? '') ?></p>
            <p><strong>Table:</strong> <?= e($reservation['table_name'] ?? '') ?> (<?= e($reservation['table_type'] ?? '') ?>)</p>
            <p><strong>Guests:</strong> <?= (int)($reservation['guests'] ?? 0) ?></p>
        </div>
    </div>

    <?php if (!empty($categories)): ?>
    <nav class="category-nav">
        <div class="container category-links">
            <?php foreach (array_keys($categories) as $index => $name): ?>
                <a href="#category-<?= $index ?>"><?= e($name) ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php endif; ?>

    <?php if ($categories): ?>

        <?php foreach ($categories as $categoryIndex => $items): ?>
        <section class="menu-category" id="category-<?= $categoryIndex ?>">
            <div class="category-heading">
                <h2><?= e($categoryIndex) ?></h2>
                <span></span>
            </div>

            <div class="menu-grid">

                <?php foreach ($items as $item): ?>
                    <?php
                    $available = (int)$item['is_available'] === 1;
                    $key = strtolower(trim($item['item_name']));

                    // Use uploaded database image first, then fallback image.
                    $image = !empty($item['image'])
                        ? $item['image']
                        : ($foodImages[$key] ?? 'https://placehold.co/800x500/f7f3ed/78543a?text=Bella+Vista');

                    $allergens = trim((string)($item['allergens'] ?? ''));
                    ?>

                    <article class="menu-card <?= $available ? '' : 'out-of-stock' ?>">

                        <img
                            src="<?= e($image) ?>"
                            alt="<?= e($item['item_name']) ?>"
                            loading="lazy"
                            onerror="this.onerror=null;this.src='https://placehold.co/800x500/f7f3ed/78543a?text=Image+Unavailable';"
                        >

                        <div class="menu-info">

                            <?php if (!$available): ?>
                                <span class="stock-label">OUT OF STOCK</span>
                            <?php endif; ?>

                            <h3><?= e($item['item_name']) ?></h3>

                            <p class="menu-description">
                                <?= e($item['description'] ?: 'Freshly prepared at Bella Vista Dining.') ?>
                            </p>

                            <div class="allergen-box">
                                <strong>ALLERGEN INFORMATION</strong>

                                <?php if ($allergens !== ''): ?>
                                    <p><?= e($allergens) ?></p>
                                <?php else: ?>
                                    <p class="no-allergen">No allergen information recorded.</p>
                                <?php endif; ?>
                            </div>

                            <div class="menu-bottom">
                                <span class="menu-price">
                                    ₱<?= number_format((float)$item['price'], 2) ?>
                                </span>

                                <?php if ($available): ?>
                                    <button
                                        type="button"
                                        class="add-button"
                                        onclick='openQuantityModal(
                                            <?= (int)$item['id'] ?>,
                                            <?= json_encode($item['item_name']) ?>,
                                            <?= (float)$item['price'] ?>
                                        )'
                                    >
                                        Add to Cart
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="add-button" disabled>
                                        Unavailable
                                    </button>
                                <?php endif; ?>
                            </div>

                        </div>
                    </article>

                <?php endforeach; ?>

            </div>
        </section>
        <?php endforeach; ?>

        <div class="allergen-reminder">
            <strong>Food Allergy Reminder:</strong>
            Allergen information is based on the ingredient records currently
            available in our database. Items without recorded allergens are
            not guaranteed to be allergen-free. Cross-contact may occur during
            food preparation. Please inform our staff about any food allergies.
        </div>

    <?php else: ?>
        <div class="reservation-info">
            <h3>Our Menu Is Being Prepared</h3>
            <p>There are currently no menu items to display.</p>
        </div>
    <?php endif; ?>

    <div class="bottom-actions">
        <a href="reservation.php" class="button secondary-button">Back to Reservation</a>

        <a href="dinein_cart.php" class="button">
            Review My Order (<span id="bottomCartCount"><?= (int)$cartCount ?></span>)
        </a>
    </div>

</div>
</main>

<!-- Quantity popup -->
<div class="modal-overlay" id="quantityModal">
    <div class="quantity-modal">

        <div class="modal-header">
            <h2>Add to Your Order</h2>
            <button type="button" class="close-modal" onclick="closeQuantityModal()">&times;</button>
        </div>

        <p class="modal-item-name" id="modalItemName"></p>
        <p class="modal-item-price" id="modalItemPrice"></p>

        <label class="quantity-label" for="modalQuantity">Quantity</label>

        <div class="quantity-control">
            <button type="button" onclick="changeQuantity(-1)">−</button>
            <input type="number" id="modalQuantity" value="1" min="1" max="99">
            <button type="button" onclick="changeQuantity(1)">+</button>
        </div>

        <div class="modal-total">
            <span>Subtotal</span>
            <span id="modalSubtotal">₱0.00</span>
        </div>

        <div class="modal-actions">
            <button type="button" class="cancel-button" onclick="closeQuantityModal()">Cancel</button>
            <button type="button" class="confirm-button" id="confirmAddButton" onclick="addItemToCart()">Add to Cart</button>
        </div>

    </div>
</div>

<div class="toast" id="toastMessage"></div>

<footer class="footer">
    <div class="container footer-content">
        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · SOUL</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM<br>
            Closed every Monday<br>
            Bella Vista Estate<br>
            © <?= date("Y") ?> Bella Vista Dining
        </p>
    </div>
</footer>

<script>
let selectedItemId = 0;
let selectedItemPrice = 0;

const modal = document.getElementById('quantityModal');
const quantityInput = document.getElementById('modalQuantity');
const confirmButton = document.getElementById('confirmAddButton');

function openQuantityModal(id, name, price) {
    selectedItemId = id;
    selectedItemPrice = Number(price);

    document.getElementById('modalItemName').textContent = name;
    document.getElementById('modalItemPrice').textContent =
        'Price: ₱' + selectedItemPrice.toFixed(2);

    quantityInput.value = 1;
    updateSubtotal();

    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeQuantityModal() {
    modal.classList.remove('show');
    document.body.style.overflow = '';
}

function changeQuantity(amount) {
    let qty = Math.max(
        1,
        Math.min(99, (parseInt(quantityInput.value) || 1) + amount)
    );

    quantityInput.value = qty;
    updateSubtotal();
}

function updateSubtotal() {
    let qty = Math.max(
        1,
        Math.min(99, parseInt(quantityInput.value) || 1)
    );

    document.getElementById('modalSubtotal').textContent =
        '₱' + (selectedItemPrice * qty).toFixed(2);
}

quantityInput.addEventListener('input', updateSubtotal);

async function addItemToCart() {
    const qty = parseInt(quantityInput.value);

    if (!Number.isInteger(qty) || qty < 1 || qty > 99) {
        showToast('Enter a quantity between 1 and 99.', true);
        return;
    }

    confirmButton.disabled = true;
    confirmButton.textContent = 'Adding...';

    const formData = new FormData();
    formData.append('ajax_add_dinein_item', '1');
    formData.append('item_id', selectedItemId);
    formData.append('quantity', qty);

    try {
        const response = await fetch('dinein_menu.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            showToast(data.message || 'Unable to add item.', true);
            return;
        }

        document.getElementById('navCartCount').textContent = data.cartCount;
        document.getElementById('bottomCartCount').textContent = data.cartCount;

        closeQuantityModal();
        showToast(data.message, false);

    } catch (error) {
        showToast('Something went wrong. Please try again.', true);
    } finally {
        confirmButton.disabled = false;
        confirmButton.textContent = 'Add to Cart';
    }
}

let toastTimer;

function showToast(message, isError) {
    const toast = document.getElementById('toastMessage');

    toast.textContent = message;
    toast.classList.toggle('error', isError);
    toast.classList.add('show');

    clearTimeout(toastTimer);

    toastTimer = setTimeout(() => {
        toast.classList.remove('show');
    }, 3000);
}

modal.addEventListener('click', function(event) {
    if (event.target === modal) {
        closeQuantityModal();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeQuantityModal();
    }
});
</script>

</body>
</html>
