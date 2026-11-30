<?php
require_once "db.php";

// Prevent outdated cached login information
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Check customer login
$isCustomerLoggedIn = isset($_SESSION['customer_id'])
    && (int)$_SESSION['customer_id'] > 0;

// GET ALL MENU ITEMS AND THEIR CATEGORIES
$categories = [];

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

// FALLBACK IF ALLERGEN TABLES ARE UNAVAILABLE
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
        ORDER BY
            c.category_name ASC,
            mi.item_name ASC
    ");
}

// Check for database errors
if (!$result) {
    die("Menu loading error: " . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

// GROUP MENU ITEMS BY DATABASE CATEGORY
while ($item = $result->fetch_assoc()) {

    $categoryName = !empty($item['category_name'])
        ? $item['category_name']
        : 'Uncategorized';

    if (!isset($categories[$categoryName])) {
        $categories[$categoryName] = [];
    }

    $categories[$categoryName][] = $item;
}

// ESCAPE OUTPUT
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// DEFAULT FOOD IMAGES FOR ORIGINAL MENU ITEMS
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

// CATEGORY NAVIGATION IDS
$categoryIds = [];

foreach (array_keys($categories) as $index => $name) {
    $categoryIds[$name] = 'category-' . $index;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Our Menu | Bella Vista Dining</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: #fbf9f5;
            color: #44352b;
            font-family: Arial, sans-serif;
            line-height: 1.7;
        }

        .container {
            width: 90%;
            max-width: 1180px;
            margin: auto;
        }

        /* MAIN NAVIGATION */

        .navbar .container.nav-content {
            height: 88px !important;
            min-height: 88px !important;
            width: 90% !important;
            max-width: 1180px !important;
            margin: 0 auto !important;
            padding: 0 !important;
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 30px !important;
            box-sizing: border-box !important;
        }

        .navbar .logo {
            flex-shrink: 0 !important;
        }

        .navbar .logo h2 {
            margin: 0 !important;
            color: #513729 !important;
            font-family: Georgia, serif !important;
            font-size: 27px !important;
            line-height: 1.2 !important;
        }

        .navbar .logo span {
            display: block !important;
            margin-top: 5px !important;
            color: #a1846b !important;
            font-size: 10px !important;
            letter-spacing: 3px !important;
        }

        .navbar .nav-links {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: flex-end !important;
            flex-wrap: wrap !important;
            gap: 24px !important;
        }

        .navbar .nav-links a {
            color: #5e4b3e !important;
            text-decoration: none !important;
            font-size: 13px !important;
            font-weight: 600 !important;
        }

        .navbar .nav-links a:hover,
        .navbar .nav-links a.active {
            color: #a4774e !important;
        }

        .navbar .nav-links .staff-link {
            background: #513729 !important;
            color: white !important;
            padding: 10px 17px !important;
            border: none !important;
            border-radius: 5px !important;
            font-family: Arial, sans-serif !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            cursor: pointer;
        }

        .navbar .nav-links .staff-link:hover {
            background: #805b40 !important;
            color: white !important;
        }

        /* INTRODUCTION */

        .page-intro {
            padding: 65px 0;
            background: #f7f3ed;
            text-align: center;
            border-bottom: 1px solid #eee5da;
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
            font: normal clamp(35px, 5vw, 48px) Georgia, serif;
        }

        .page-intro p {
            max-width: 620px;
            margin: auto;
            color: #85766b;
            font-size: 14px;
        }

        /* CATEGORY NAVIGATION */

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
            padding: 14px 0;
            overflow-x: auto;
        }

        .category-links a {
            flex-shrink: 0;
            padding: 8px 17px;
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
            border-color: #78543a;
            color: white;
        }

        /* MENU GRID */

        .menu-section {
            padding: 50px 0 80px;
        }

        .menu-category {
            margin-bottom: 55px;
            scroll-margin-top: 175px;
        }

        .category-heading {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 25px;
        }

        .category-heading h2 {
            margin: 0;
            color: #513729;
            font: normal 28px Georgia, serif;
        }

        .category-heading span {
            flex: 1;
            height: 1px;
            background: #e5d9cb;
        }

        .menu-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 25px;
        }

        .menu-card {
            display: flex;
            flex-direction: column;
            overflow: hidden;
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 7px;
            box-shadow: 0 4px 14px rgba(60, 40, 20, 0.05);
            transition: 0.2s;
        }

        .menu-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(60, 40, 20, 0.10);
        }

        .menu-card img {
            display: block;
            width: 100%;
            height: 210px;
            object-fit: cover;
            background: #eee5da;
        }

        .menu-info {
            display: flex;
            flex-direction: column;
            flex: 1;
            padding: 20px;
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

        /* OUT OF STOCK APPEARANCE */

        .menu-card.is-out-of-stock {
            background: #f0eeeb;
            border-color: #d8d3cd;
            opacity: 0.68;
            filter: grayscale(100%);
        }

        .menu-card.is-out-of-stock img {
            filter: grayscale(100%);
        }

        .menu-card.is-out-of-stock:hover {
            transform: none;
            box-shadow: 0 4px 14px rgba(60, 40, 20, 0.05);
        }

        .stock-label {
            display: inline-block;
            width: fit-content;
            margin-bottom: 12px;
            padding: 6px 12px;
            background: #777;
            color: white;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        /* ALLERGEN INFORMATION */

        .allergen-box {
            margin-top: auto;
            padding: 12px 14px;
            background: #f7f3ed;
            border-left: 3px solid #b18b67;
            border-radius: 3px;
        }

        .allergen-box strong {
            display: block;
            margin-bottom: 4px;
            color: #513729;
            font-size: 11px;
            letter-spacing: 0.5px;
        }

        .allergen-box p {
            margin: 0;
            color: #77685d;
            font-size: 11px;
            line-height: 1.6;
        }

        .menu-bottom {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #eee5da;
        }

        .menu-price {
            color: #906744;
            font-size: 17px;
            font-weight: bold;
        }

        .empty-menu {
            padding: 50px 20px;
            background: #fffdf9;
            border: 1px solid #eee5da;
            text-align: center;
        }

        .empty-menu h2 {
            color: #513729;
            font-family: Georgia, serif;
        }

        .allergen-reminder {
            margin-top: 25px;
            padding: 17px 20px;
            background: #f7f3ed;
            border-left: 3px solid #b18b67;
            color: #77685d;
            font-size: 12px;
        }

        /* LOGOUT POPUP */

        .logout-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(35, 25, 18, .70);
        }

        .logout-modal.show {
            display: flex;
        }

        .logout-box {
            width: 100%;
            max-width: 420px;
            padding: 35px 30px;
            background: #fffdf9;
            border: 1px solid #e9dfd2;
            border-radius: 9px;
            box-shadow: 0 15px 45px rgba(0,0,0,.20);
            text-align: center;
        }

        .logout-box h2 {
            margin: 0 0 12px;
            color: #513729;
            font: normal 29px Georgia, serif;
        }

        .logout-box p {
            margin: 0 0 25px;
            color: #85766b;
            font-size: 14px;
            line-height: 1.8;
        }

        .logout-buttons {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

        .logout-buttons button,
        .logout-buttons a {
            flex: 1;
            min-height: 43px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 14px;
            border: 1px solid #513729;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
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

        /* FOOTER */

        .footer {
            padding: 40px 0;
            background: #30231c;
            color: #e7dcd1;
        }

        .footer-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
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
            .navbar .container.nav-content {
                height: auto !important;
                min-height: 88px !important;
                padding: 15px 0 !important;
                flex-direction: column !important;
                gap: 15px !important;
            }

            .navbar .nav-links {
                justify-content: center !important;
            }

            .category-nav {
                top: 145px;
            }

            .menu-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 600px) {
            .menu-grid {
                grid-template-columns: 1fr;
            }

            .menu-card img {
                height: 230px;
            }

            .category-heading h2 {
                font-size: 23px;
            }

            .footer-content {
                align-items: flex-start;
                flex-direction: column;
            }

            .footer p {
                text-align: left;
            }

            .logout-buttons {
                flex-direction: column;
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
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <div class="nav-links">
            <a href="landing.php">Home</a>
            <a href="about.php">About Us</a>
            <a href="menu.php" class="active">Menu</a>
            <a href="reservation.php">Reserve</a>
            <a href="tables.php">Our Tables</a>

            <?php if ($isCustomerLoggedIn): ?>
                <a href="my_reservations.php">My Reservations</a>
                <button type="button" class="staff-link" id="logoutButton">
                    Log Out
                </button>
            <?php else: ?>
                <a href="customer/customer_login.php" class="staff-link">Sign In</a>
            <?php endif; ?>
        </div>

    </div>
</nav>

<!-- PAGE INTRO -->

<section class="page-intro">
    <div class="container">
        <small>FRESHLY PREPARED · THOUGHTFULLY SERVED</small>
        <h1>Our Menu</h1>
        <p>
            Discover dishes made with fresh ingredients, thoughtful
            preparation, and flavors worth sharing. Find your next
            favorite at Bella Vista Dining.
        </p>
    </div>
</section>

<!-- CATEGORY LINKS -->

<?php if (!empty($categories)): ?>
<nav class="category-nav">
    <div class="container category-links">
        <?php foreach ($categories as $name => $items): ?>
            <a href="#<?= e($categoryIds[$name]) ?>">
                <?= e($name) ?>
            </a>
        <?php endforeach; ?>
    </div>
</nav>
<?php endif; ?>

<!-- MENU -->

<main class="menu-section">
    <div class="container">

        <?php if (!empty($categories)): ?>

            <?php foreach ($categories as $name => $items): ?>

                <section class="menu-category" id="<?= e($categoryIds[$name]) ?>">

                    <div class="category-heading">
                        <h2><?= e($name) ?></h2>
                        <span></span>
                    </div>

                    <div class="menu-grid">

                        <?php foreach ($items as $item): ?>

                            <?php
                            $itemNameKey = strtolower(trim($item['item_name']));

                            // Use the image saved by the admin first.
                            // If no image was saved, use the default image.
                            $image = !empty($item['image'])
                                ? $item['image']
                                : ($foodImages[$itemNameKey]
                                    ?? 'https://images.unsplash.com/photo-1547592180-85f173990554?auto=format&fit=crop&w=800&q=80');

                            $allergens = trim((string)($item['allergens'] ?? ''));

                            if ($allergens === '') {
                                $allergens = 'No registered allergens found in the current ingredient records.';
                            }

                            $isAvailable = (int)$item['is_available'] === 1;
                            ?>

                            <article class="menu-card <?= $isAvailable ? '' : 'is-out-of-stock' ?>">

                                <img
                                    src="<?= e($image) ?>"
                                    alt="<?= e($item['item_name']) ?>"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='https://placehold.co/800x500/f7f3ed/78543a?text=Image+Unavailable';"
                                >

                                <div class="menu-info">

                                    <?php if (!$isAvailable): ?>
                                        <span class="stock-label">OUT OF STOCK</span>
                                    <?php endif; ?>

                                    <h3><?= e($item['item_name']) ?></h3>

                                    <p class="menu-description">
                                        <?= e($item['description'] ?: 'Freshly prepared at Bella Vista Dining.') ?>
                                    </p>

                                    <div class="allergen-box">
                                        <strong>ALLERGEN INFORMATION</strong>
                                        <p><?= e($allergens) ?></p>
                                    </div>

                                    <div class="menu-bottom">
                                        <span class="menu-price">
                                            ₱<?= number_format((float)$item['price'], 2) ?>
                                        </span>
                                    </div>

                                </div>
                            </article>

                        <?php endforeach; ?>

                    </div>
                </section>

            <?php endforeach; ?>

            <div class="allergen-reminder">
                <strong>Food allergy reminder:</strong>
                Allergen information is based on the ingredient records
                currently available in our database. An item displaying
                no registered allergens is not guaranteed to be allergen-free.
                Cross-contact may still occur during food preparation.
                Please inform our staff about any food allergies or dietary restrictions.
            </div>

        <?php else: ?>

            <div class="empty-menu">
                <h2>Our Menu Is Being Prepared</h2>
                <p>
                    There are currently no menu items available.
                    Please check the menu records in the database.
                </p>
            </div>

        <?php endif; ?>

    </div>
</main>

<!-- FOOTER -->

<footer class="footer">
    <div class="container footer-content">

        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM<br>
            Closed every Monday<br>
            Bella Vista Estate<br>
            © <?= date("Y") ?> Bella Vista Dining
        </p>

    </div>
</footer>

<?php if ($isCustomerLoggedIn): ?>

<!-- LOGOUT CONFIRMATION POPUP -->

<div class="logout-modal" id="logoutModal" role="dialog"
     aria-modal="true" aria-labelledby="logoutTitle">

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

<script>
const logoutButton = document.getElementById("logoutButton");
const logoutModal = document.getElementById("logoutModal");
const cancelLogout = document.getElementById("cancelLogout");

if (logoutButton && logoutModal && cancelLogout) {

    logoutButton.addEventListener("click", function () {
        logoutModal.classList.add("show");
    });

    cancelLogout.addEventListener("click", function () {
        logoutModal.classList.remove("show");
    });

    logoutModal.addEventListener("click", function (event) {
        if (event.target === logoutModal) {
            logoutModal.classList.remove("show");
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            logoutModal.classList.remove("show");
        }
    });
}
</script>

</body>
</html>