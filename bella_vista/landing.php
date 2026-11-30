
<?php
require_once "db.php";

// Prevent the browser from showing outdated login information
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Check whether a customer is actually logged in
$isCustomerLoggedIn = isset($_SESSION['customer_id'])
    && (int)$_SESSION['customer_id'] > 0;

$featuredItems = [
    'Caesar Salad',
    'Beef Kare-Kare',
    'Sinigang na Hipon'
];

$foodImages = [
    'caesar salad' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/recipe_pics_v2/medium/easy_mostly_traditional_caesar_salad.jpg',
    'beef kare-kare' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/beef_kare-kare.jpg',
    'sinigang na hipon' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/shrimp_sinigang.jpg'
];

$menuItems = [];

$sql = "SELECT item_name, description, price, image
        FROM menu_items
        WHERE item_name IN ('Caesar Salad', 'Beef Kare-Kare', 'Sinigang na Hipon')";

$result = $conn->query($sql);

if ($result) {
    $fetchedItems = [];

    while ($row = $result->fetch_assoc()) {
        $fetchedItems[strtolower(trim($row['item_name']))] = $row;
    }

    foreach ($featuredItems as $name) {
        $key = strtolower(trim($name));

        if (isset($fetchedItems[$key])) {
            $menuItems[] = $fetchedItems[$key];
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bella Vista Dining | Farm · Table · Soul</title>
<link rel="stylesheet" href="assets/style.css">

<style>
* { box-sizing: border-box; }

html { scroll-behavior: smooth; }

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
    box-shadow: 0 2px 12px rgba(50,35,20,.04);
}

.nav-content {
    min-height: 88px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 30px;
}

.logo { flex-shrink: 0; }

/* CLICKABLE BELLA VISTA LOGO */
.logo-link {
    display: block;
    color: inherit;
    text-decoration: none;
}

.logo-link:hover {
    opacity: 0.85;
}

.logo h2 {
    margin: 0;
    color: #513729;
    font: 27px Georgia, serif;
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
}

.nav-links a:hover { color: #a4774e; }

.nav-links .staff-link {
    padding: 11px 17px;
    background: #513729;
    color: white;
    border: 0;
    border-radius: 5px;
    font-family: Arial, sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

.nav-links .staff-link:hover {
    background: #805b40;
    color: white;
}

/* HERO */
.hero {
    min-height: 590px;
    display: flex;
    align-items: center;
    text-align: center;
    color: white;
    background:
        linear-gradient(rgba(34,25,18,.50), rgba(34,25,18,.60)),
        url("https://images.pexels.com/photos/5425820/pexels-photo-5425820.jpeg?auto=compress&cs=tinysrgb&w=2400") center/cover no-repeat;
}

.hero-content {
    max-width: 850px;
    padding: 85px 0;
}

.hero small {
    display: block;
    margin-bottom: 20px;
    color: #e8c9a5;
    font-size: 12px;
    letter-spacing: 3px;
    text-transform: uppercase;
}

.hero h1 {
    max-width: 800px;
    margin: 0 auto 22px;
    font: normal clamp(42px, 6vw, 68px) Georgia, serif;
    line-height: 1.15;
}

.hero p {
    max-width: 620px;
    margin: 0 auto 30px;
    color: #f1e9df;
    font-size: 16px;
    line-height: 1.9;
}

.hero-buttons {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 13px;
}

.button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 47px;
    padding: 12px 25px;
    background: #78543a;
    color: white;
    border: 1px solid #78543a;
    border-radius: 4px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

.button:hover {
    background: #513729;
    border-color: #513729;
}

.button-light {
    background: transparent;
    color: white;
    border-color: white;
}

.button-light:hover {
    background: white;
    color: #513729;
}

.hero-hours {
    margin-top: 35px !important;
    font-size: 12px !important;
    letter-spacing: 1px;
}

/* GENERAL SECTIONS */
.section { padding: 85px 0; }

.section-heading {
    margin-bottom: 45px;
    text-align: center;
}

.section-heading small,
.about-text small {
    color: #a47d5c;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 3px;
}

.section-title {
    margin: 10px 0 12px;
    color: #513729;
    font: normal clamp(30px, 4vw, 40px) Georgia, serif;
    line-height: 1.25;
}

.section-subtitle {
    max-width: 600px;
    margin: 0 auto;
    color: #85766b;
    font-size: 14px;
}

/* ABOUT */
.about-section { background: #fffdf9; }

.about-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 65px;
}

.about-image {
    display: block;
    width: 100%;
    height: 430px;
    object-fit: cover;
    border-radius: 5px;
}

.about-text { max-width: 500px; }

.about-text .section-title {
    margin-top: 13px;
    margin-bottom: 20px;
}

.about-text p {
    margin-bottom: 17px;
    color: #77685d;
    font-size: 14px;
    line-height: 1.9;
}

.about-text .button { margin-top: 10px; }

/* FEATURED MENU */
.featured-section { background: #f7f3ed; }

.menu-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

.menu-card {
    position: relative;
    overflow: hidden;
    background: white;
    border-radius: 6px;
    box-shadow: 0 4px 15px rgba(60,40,20,.06);
}

.menu-card img {
    display: block;
    width: 100%;
    height: 230px;
    object-fit: cover;
}

.menu-info { padding: 23px; }

.menu-info h3 {
    margin: 0 0 10px;
    color: #513729;
    font: 21px Georgia, serif;
    line-height: 1.35;
}

.menu-info p {
    min-height: 55px;
    margin: 0 0 17px;
    color: #85766b;
    font-size: 13px;
    line-height: 1.7;
}

.price {
    color: #906744;
    font-size: 16px;
    font-weight: bold;
}

.menu-action {
    margin-top: 40px;
    text-align: center;
}

/* FEATURES */
.features-section { background: #fffdf9; }

.feature-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}

.feature-card {
    padding: 35px 27px;
    background: #f8f4ee;
    border: 1px solid #eee5da;
    border-radius: 5px;
    text-align: center;
}

.feature-number {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 43px;
    height: 43px;
    margin: 0 auto 18px;
    border: 1px solid #c7a98b;
    border-radius: 50%;
    color: #896447;
    font: 17px Georgia, serif;
}

.feature-card h3 {
    margin: 0 0 12px;
    color: #513729;
    font: 20px Georgia, serif;
}

.feature-card p {
    margin: 0;
    color: #85766b;
    font-size: 13px;
    line-height: 1.8;
}

/* CTA */
.cta {
    padding: 75px 0;
    background: #513729;
    color: white;
    text-align: center;
}

.cta h2 {
    margin: 0 0 25px;
    font: normal clamp(28px, 4vw, 38px) Georgia, serif;
    line-height: 1.3;
}

.cta .button {
    background: #e5c9a9;
    border-color: #e5c9a9;
    color: #513729;
}

.cta .button:hover {
    background: white;
    border-color: white;
}

/* LOGOUT CONFIRMATION POPUP */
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
    justify-content: space-between;
    align-items: center;
    gap: 30px;
}

.footer .logo h2 { color: white; }
.footer .logo span { color: #c5a789; }

.footer p {
    margin: 0;
    color: #c9b9aa;
    font-size: 12px;
    line-height: 2;
    text-align: right;
}

/* RESPONSIVE */
@media(max-width: 900px) {
    .nav-content {
        padding: 15px 0;
        flex-direction: column;
        gap: 15px;
    }

    .nav-links {
        justify-content: center;
        gap: 15px 20px;
    }

    .about-grid { gap: 35px; }
    .about-image { height: 360px; }
}

@media(max-width: 700px) {
    .section { padding: 60px 0; }

    .about-grid {
        grid-template-columns: 1fr;
        gap: 30px;
    }

    .about-image { height: 300px; }
    .about-text { max-width: none; }

    .menu-grid,
    .feature-grid { grid-template-columns: 1fr; }

    .menu-card img { height: 240px; }
    .menu-info p { min-height: auto; }
    .hero { min-height: 540px; }

    .footer-content {
        flex-direction: column;
        align-items: flex-start;
    }

    .footer p { text-align: left; }
}

@media(max-width: 450px) {
    .nav-links { gap: 12px; }
    .nav-links a { font-size: 12px; }

    .hero-buttons {
        flex-direction: column;
        align-items: center;
    }

    .hero-buttons .button { width: 210px; }

    .logout-buttons {
        flex-direction: column;
    }
}
</style>
</head>

<body>

<nav class="navbar">
    <div class="container nav-content">

        <!-- CLICKABLE BELLA VISTA LOGO -->
        <a href="index.php" class="logo logo-link">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </a>

        <div class="nav-links">
            <a href="landing.php">Home</a>
            <a href="about.php">About Us</a>
            <a href="menu.php">Menu</a>
            <a href="reservation.php">Reserve</a>
            <a href="tables.php">Our Tables</a>

            <?php if ($isCustomerLoggedIn): ?>
                <a href="my_reservations.php">My Reservations</a>
                <button type="button" class="staff-link" id="logoutButton">
                    Log Out
                </button>
            <?php else: ?>
                <a href="customer_login.php" class="staff-link">Sign In</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<section class="hero">
    <div class="container hero-content">
        <small>Rooted locally · Served beautifully</small>
        <h1>A Table Worth Gathering Around.</h1>

        <p>
            Enjoy thoughtfully prepared dishes made with fresh local
            ingredients. Experience good food, warm hospitality,
            and memorable moments at Bella Vista Dining.
        </p>

        <div class="hero-buttons">
            <a href="reservation.php" class="button">Reserve a Table</a>
            <a href="menu.php" class="button button-light">Explore Our Menu</a>
        </div>

        <p class="hero-hours">
            TUESDAY–SUNDAY · 10:00 AM–10:00 PM
            <br>
            Bella Vista Estate
        </p>
    </div>
</section>

<section class="section about-section" id="about">
    <div class="container about-grid">
        <div>
            <img
                src="https://www.aciar.gov.au/sites/default/files/2023-02/Vegetables%20-%20Philippines.jpg"
                class="about-image"
                alt="Local Filipino farmers harvesting fresh vegetables"
            >
        </div>

        <div class="about-text">
            <small>OUR STORY</small>
            <h2 class="section-title">Inspired by Nature. Made for Sharing.</h2>

            <p>
                Founded in 2021, Bella Vista Dining brings together
                fresh local ingredients and thoughtful cooking.
                We celebrate Filipino comfort food and continental
                specialties in a welcoming dining space.
            </p>

            <p>
                By working with local growers, we bring fresh
                ingredients from the farm straight to your table.
            </p>

            <a href="menu.php" class="button">Discover Our Menu</a>
        </div>
    </div>
</section>

<section class="section featured-section">
    <div class="container">

        <div class="section-heading">
            <small>FRESHLY PREPARED</small>
            <h2 class="section-title">From Our Kitchen</h2>
            <p class="section-subtitle">
                A selection of dishes prepared with care
                and made to be enjoyed.
            </p>
        </div>

        <div class="menu-grid">

            <?php if (count($menuItems) > 0): ?>

                <?php foreach ($menuItems as $item): ?>
                    <?php
                    $key = strtolower(trim($item['item_name']));
                    $image = !empty($item['image'])
                        ? $item['image']
                        : ($foodImages[$key] ?? 'https://placehold.co/600x400/f7f3ed/78543a?text=Food+Image');
                    ?>

                    <div class="menu-card">
                        <img
                            src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($item['item_name'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <div class="menu-info">
                            <h3><?= htmlspecialchars($item['item_name'], ENT_QUOTES, 'UTF-8') ?></h3>

                            <p>
                                <?= htmlspecialchars(
                                    $item['description'] ?: 'Freshly prepared at Bella Vista Dining.',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <span class="price">
                                ₱<?= number_format((float)$item['price'], 2) ?>
                            </span>
                        </div>
                    </div>

                <?php endforeach; ?>

            <?php else: ?>
                <p>No featured menu items available yet.</p>
            <?php endif; ?>

        </div>

        <div class="menu-action">
            <a href="menu.php" class="button">View Full Menu</a>
        </div>
    </div>
</section>

<section class="section features-section">
    <div class="container">

        <div class="section-heading">
            <small>WHAT WE OFFER</small>
            <h2 class="section-title">A Better Dining Experience</h2>
            <p class="section-subtitle">
                Everything you need to plan your next visit
                and enjoy your favorite meals.
            </p>
        </div>

        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-number">01</div>
                <h3>Table Reservations</h3>
                <p>
                    Choose your preferred date, time, number of guests,
                    and dining table before your visit.
                </p>
            </div>

            <div class="feature-card">
                <div class="feature-number">02</div>
                <h3>Online Food Ordering</h3>
                <p>
                    Browse our menu, select your favorite dishes,
                    and arrange your food order.
                </p>
            </div>

            <div class="feature-card">
                <div class="feature-number">03</div>
                <h3>Allergen Information</h3>
                <p>
                    Review dish ingredients and check allergen
                    information before choosing your meal.
                </p>
            </div>
        </div>
    </div>
</section>

<section class="cta">
    <div class="container">
        <h2>Come for the Meal. Stay for the Memory.</h2>
        <a href="reservation.php" class="button">Book Your Table</a>
    </div>
</section>

<footer class="footer">
    <div class="container footer-content">
        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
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

if (logoutButton && logoutModal) {
    logoutButton.addEventListener("click", function () {
        logoutModal.classList.add("show");
    });

    if (cancelLogout) {
        cancelLogout.addEventListener("click", function () {
            logoutModal.classList.remove("show");
        });
    }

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
