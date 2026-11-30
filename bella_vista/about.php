
<?php
require_once "db.php";

// Prevent outdated cached login information
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Check customer login
$isCustomerLoggedIn = isset($_SESSION['customer_id'])
    && (int)$_SESSION['customer_id'] > 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>About Us | Bella Vista Dining</title>
<link rel="stylesheet" href="assets/style.css">

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #faf8f3;
    color: #493a30;
    font-family: Arial, sans-serif;
}

.container {
    width: 90%;
    max-width: 1180px;
    margin: auto;
}

/* NAVIGATION */
.navbar {
    position: sticky !important;
    top: 0;
    z-index: 1000;
    background: #fffdf9 !important;
    border-bottom: 1px solid #eee5da !important;
    box-shadow: 0 3px 14px #493a3010;
    padding: 0 !important;
}

.nav-content {
    width: 90%;
    max-width: 1180px;
    min-height: 86px;
    margin: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
}

.navbar .logo h2 {
    margin: 0;
    color: #513729;
    font: 27px Georgia, serif;
}

.navbar .logo span {
    display: block;
    margin-top: 4px;
    color: #a1846b;
    font-size: 10px;
    letter-spacing: 3px;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 22px;
    flex-wrap: wrap;
}

.nav-links a {
    color: #5e4b3e;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.nav-links a:hover,
.nav-links a.active {
    color: #9b7655;
}

.nav-links .staff-link {
    padding: 11px 17px;
    border-radius: 5px;
    background: #513729;
    color: white;
    border: 0;
    font-family: Arial, sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.nav-links .staff-link:hover {
    background: #805b40;
    color: white;
}

/* PAGE INTRO */
.hero {
    min-height: 390px;
    display: flex;
    align-items: center;
    background:
        linear-gradient(90deg, rgba(38, 28, 20, .78), rgba(38, 28, 20, .18)),
        url("https://www.frescobaldi.com/images/thumbs/0002445_due-tenute-toscane-da-visitare-tenuta-perano-e-castello-nipozzano.jpeg") center 55% / cover;
}

.hero-content {
    max-width: 650px;
    padding: 75px 0;
    color: #fffdf9;
}

.hero small {
    color: #e4c9a9;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 4px;
}

.hero h1 {
    margin: 16px 0;
    font: normal 48px Georgia, serif;
}

.hero p {
    max-width: 560px;
    margin: 0;
    color: #f4eae0;
    font-size: 15px;
    line-height: 1.9;
}

/* ABOUT THE COMPANY */
.about-section {
    padding: 75px 0;
}

.about-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 55px;
}

.section-label {
    color: #a1846b;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 3px;
}

.about-text h2,
.history-text h2 {
    margin: 13px 0 18px;
    color: #513729;
    font: normal 34px Georgia, serif;
}

.about-text p,
.history-text p {
    color: #766555;
    font-size: 14px;
    line-height: 1.9;
}

.about-image {
    width: 100%;
    height: 350px;
    object-fit: cover;
    border-radius: 12px;
    box-shadow: 0 14px 30px #493a3018;
}

/* RESTAURANT HIGHLIGHTS */
.highlights {
    padding: 60px 0;
    background: #f0e9df;
}

.highlights-heading {
    margin-bottom: 30px;
    text-align: center;
}

.highlights-heading h2 {
    margin: 12px 0;
    color: #513729;
    font: normal 32px Georgia, serif;
}

.highlights-heading p {
    color: #806c5b;
    font-size: 13px;
    line-height: 1.8;
}

.highlight-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.highlight-card {
    padding: 25px;
    background: #fffdf9;
    border: 1px solid #e8ded1;
    border-radius: 12px;
    text-align: center;
}

.highlight-card .symbol {
    color: #9b795b;
    font-size: 27px;
}

.highlight-card h3 {
    margin: 12px 0 8px;
    color: #513729;
    font: normal 20px Georgia, serif;
}

.highlight-card p {
    margin: 0;
    color: #806c5b;
    font-size: 12px;
    line-height: 1.8;
}

/* COMPANY HISTORY */
.history-section {
    padding: 75px 0;
}

.history-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    gap: 55px;
}

.history-image {
    width: 100%;
    height: 360px;
    object-fit: cover;
    border-radius: 12px;
    box-shadow: 0 14px 30px #493a3018;
}

.year {
    display: inline-block;
    margin-bottom: 10px;
    padding: 8px 15px;
    border-radius: 30px;
    background: #eee4d7;
    color: #78583d;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 1px;
}

/* CLOSING BANNER */
.closing {
    padding: 55px 20px;
    background: #604633;
    color: #fffaf4;
    text-align: center;
}

.closing h2 {
    margin: 0 0 12px;
    font: normal 32px Georgia, serif;
}

.closing p {
    max-width: 650px;
    margin: auto;
    color: #eadfd3;
    font-size: 13px;
    line-height: 1.8;
}

.closing a {
    display: inline-block;
    margin-top: 22px;
    padding: 12px 22px;
    border: 1px solid #e7d4bd;
    border-radius: 6px;
    color: white;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
}

.closing a:hover {
    background: #fffaf4;
    color: #604633;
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
    padding: 32px 0;
    background: #30231c;
    color: #e8ddd1;
}

.footer-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.footer .logo h2 {
    margin: 0;
    font: 25px Georgia, serif;
}

.footer .logo span {
    display: block;
    margin-top: 5px;
    color: #c1a68c;
    font-size: 10px;
    letter-spacing: 3px;
}

.footer p {
    color: #d0c0b1;
    font-size: 12px;
    line-height: 1.8;
    text-align: right;
}

/* TABLET */
@media (max-width: 800px) {
    .nav-content {
        padding: 15px 0;
        flex-direction: column;
    }

    .nav-links {
        justify-content: center;
    }

    .about-grid,
    .history-grid {
        grid-template-columns: 1fr;
        gap: 30px;
    }

    .about-image,
    .history-image {
        height: 300px;
    }

    .highlight-grid {
        grid-template-columns: 1fr;
    }
}

/* MOBILE */
@media (max-width: 600px) {
    .hero {
        min-height: 340px;
    }

    .hero h1 {
        font-size: 36px;
    }

    .hero p {
        font-size: 13px;
    }

    .about-section,
    .history-section {
        padding: 50px 0;
    }

    .about-text h2,
    .history-text h2 {
        font-size: 29px;
    }

    .about-image,
    .history-image {
        height: 240px;
    }

    .footer-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer p {
        text-align: left;
    }
}

@media (max-width: 430px) {
    .nav-links {
        gap: 12px;
    }

    .nav-links a {
        font-size: 11px;
    }

    .logout-buttons {
        flex-direction: column;
    }
}
</style>
</head>

<body>

<nav class="navbar">
    <div class="nav-content">
        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <div class="nav-links">
            <a href="landing.php">Home</a>
            <a href="about.php" class="active">About Us</a>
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

<header class="hero">
    <div class="container">
        <div class="hero-content">
            <small>GET TO KNOW BELLA VISTA</small>
            <h1>A Place to Gather, Dine, and Feel at Home.</h1>
            <p>
                Discover the story behind Bella Vista Dining, where comforting
                flavors, fresh ingredients, and a welcoming atmosphere come together.
            </p>
        </div>
    </div>
</header>

<main>

    <section class="about-section">
        <div class="container about-grid">

            <div class="about-text">
                <span class="section-label">ABOUT THE COMPANY</span>
                <h2>Good Food, Beautiful Moments.</h2>

                <p>
                    Bella Vista Dining is a premier farm-to-table restaurant
                    offering a cozy, ambient, and modern dining experience.
                    We serve a fusion of local Filipino comfort food and
                    continental specialties, thoughtfully prepared for families,
                    couples, and groups.
                </p>

                <p>
                    More than a place to eat, Bella Vista is a welcoming
                    destination where guests can enjoy delicious food,
                    relaxing surroundings, and meaningful moments together.
                </p>
            </div>

            <img
                class="about-image"
                src="https://images.pexels.com/photos/7890015/pexels-photo-7890015.jpeg?auto=compress&cs=tinysrgb&w=1200"
                alt="Fresh vegetables and herbs arranged on a wooden table"
            >

        </div>
    </section>

    <section class="highlights">
        <div class="container">

            <div class="highlights-heading">
                <span class="section-label">THE BELLA VISTA EXPERIENCE</span>
                <h2>What Makes Us Special</h2>
                <p>Every visit brings together the things we value most.</p>
            </div>

            <div class="highlight-grid">

                <article class="highlight-card">
                    <div class="symbol">✦</div>
                    <h3>Farm-to-Table</h3>
                    <p>
                        A dining concept inspired by fresh ingredients
                        and a connection to good food.
                    </p>
                </article>

                <article class="highlight-card">
                    <div class="symbol">❧</div>
                    <h3>Warm Ambience</h3>
                    <p>
                        A cozy and relaxing setting for family meals,
                        date nights, and group gatherings.
                    </p>
                </article>

                <article class="highlight-card">
                    <div class="symbol">✦</div>
                    <h3>Filipino and Continental Flavors</h3>
                    <p>
                        A thoughtful mix of familiar Filipino comfort
                        food and continental specialties.
                    </p>
                </article>

            </div>
        </div>
    </section>

    <section class="history-section">
        <div class="container history-grid">

            <img
                class="history-image"
                src="https://www.frescobaldi.com/images/thumbs/0002445_due-tenute-toscane-da-visitare-tenuta-perano-e-castello-nipozzano.jpeg"
                alt="Warm restaurant dining room overlooking a garden"
            >

            <div class="history-text">
                <span class="section-label">OUR JOURNEY</span>
                <h2>From Estate Dining to a Destination Restaurant.</h2>
                <span class="year">ESTABLISHED IN 2021</span>

                <p>
                    Bella Vista Dining was established alongside the Bella Vista
                    estate in 2021. It first served exclusively as a dining space
                    for in-house guests, offering a place to enjoy good food
                    within the estate.
                </p>

                <p>
                    As guests continued to enjoy its signature dishes and scenic
                    garden views, public interest grew. In response to this
                    overwhelming demand, the dining hall expanded into an
                    independent destination restaurant.
                </p>

                <p>
                    Today, Bella Vista Dining continues to welcome guests with
                    exquisite food, an ambient atmosphere, and a commitment
                    to exceptional customer service.
                </p>
            </div>

        </div>
    </section>

    <section class="closing">
        <div class="container">
            <h2>We Look Forward to Welcoming You.</h2>
            <p>
                Whether it is a quiet meal for two or a gathering with family
                and friends, there is always a place for you at Bella Vista.
            </p>
            <a href="reservation.php">MAKE A RESERVATION</a>
        </div>
    </section>

</main>

<footer class="footer">
    <div class="container footer-content">
        <div class="logo">
            <h2>Bella Vista</h2>
            <span>FARM · TABLE · COMFORT</span>
        </div>

        <p>
            Tuesday–Sunday · 10:00 AM–10:00 PM<br>
            © 2026 Bella Vista Dining
        </p>
    </div>
</footer>

<?php if ($isCustomerLoggedIn): ?>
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
