
<?php
require_once "../db.php";

if (!isset($_SESSION['staff_id']) || ($_SESSION['staff_role'] ?? '') !== 'kitchen') {
    header("Location: ../login.php");
    exit;
}

$message = "";

if (empty($_SESSION['kitchen_token'])) {
    $_SESSION['kitchen_token'] = bin2hex(random_bytes(32));
}
$token = $_SESSION['kitchen_token'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// UPDATE MENU AVAILABILITY
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($token, $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
    } else {

        $itemId = (int)($_POST['item_id'] ?? 0);
        $availability = (int)($_POST['availability'] ?? -1);

        if ($itemId > 0 && in_array($availability, [0, 1], true)) {

            $stmt = $conn->prepare("
                UPDATE menu_items
                SET is_available = ?
                WHERE id = ?
            ");

            $stmt->bind_param("ii", $availability, $itemId);
            $stmt->execute();

            $message = $stmt->affected_rows >= 0
                ? ($availability === 1
                    ? "Menu item is now Available."
                    : "Menu item has been marked Out of Stock.")
                : "Unable to update menu availability.";

            $stmt->close();

        } else {
            $message = "Invalid menu item.";
        }
    }
}

// LOAD MENU ITEMS
$items = $conn->query("
    SELECT id, item_name, description, price, image, is_available
    FROM menu_items
    WHERE is_deleted = 0
    ORDER BY item_name
");

if (!$items) {
    die("Menu loading error: " . h($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menu Availability | Bella Vista Dining</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f4ef;
    color: #403126;
    font-family: Arial, sans-serif;
}

button {
    font-family: inherit;
    cursor: pointer;
}

/* SIDEBAR - MATCHING ADMIN PORTAL */
.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 230px;
    height: 100vh;
    background: #4b3528;
    padding: 25px 15px;
    display: flex;
    flex-direction: column;
    z-index: 1000;
}

.sidebar-logo {
    color: white;
    font-size: 19px;
    font-weight: bold;
    text-align: center;
    padding: 10px 5px 30px;
    border-bottom: 1px solid #705b4b;
    margin-bottom: 25px;
}

.sidebar-logo span {
    font-size: 12px;
    letter-spacing: 3px;
}

.sidebar-label {
    color: #cbb9a6;
    font-size: 11px;
    letter-spacing: 2px;
    margin: 0 10px 12px;
}

.sidebar-links {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-links a {
    color: #f5eee7;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 7px;
    font-size: 14px;
    transition: 0.2s;
}

.sidebar-links a:hover,
.sidebar-links a.active {
    background: #8b684b;
    color: white;
}

/* LOGOUT BUTTON */
.sidebar-logout {
    margin-top: auto;
    border-top: 1px solid #705b4b;
    padding-top: 15px;
}

.sidebar-logout button {
    display: block;
    width: 100%;
    background: transparent;
    border: none;
    color: #f5eee7;
    text-align: left;
    padding: 13px 15px;
    border-radius: 7px;
    font-size: 14px;
    cursor: pointer;
}

.sidebar-logout button:hover {
    background: #8b684b;
}

/* MAIN CONTENT */
.main {
    margin-left: 230px;
    padding: 35px;
}

.heading {
    margin-bottom: 25px;
}

.heading h1 {
    margin: 0 0 8px;
    color: #513729;
    font: 32px Georgia, serif;
}

.heading p {
    margin: 0;
    color: #8a796e;
    font-size: 14px;
}

.message {
    padding: 13px;
    margin-bottom: 20px;
    background: #e7f2e5;
    color: #315c35;
    border-radius: 7px;
}

/* MENU ITEMS */
.menu-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
}

.menu-card {
    overflow: hidden;
    background: white;
    border: 1px solid #e8dfd3;
    border-radius: 10px;
}

.menu-card img {
    display: block;
    width: 100%;
    height: 175px;
    object-fit: cover;
    background: #eee8df;
}

.menu-info {
    padding: 17px;
}

.menu-info h3 {
    margin: 0 0 8px;
    color: #513729;
    font-size: 17px;
}

.description {
    min-height: 35px;
    margin: 0 0 10px;
    color: #88786c;
    font-size: 12px;
    line-height: 1.5;
}

.price {
    margin-bottom: 12px;
    color: #68452f;
    font-size: 14px;
    font-weight: bold;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    margin-bottom: 12px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
}

.status.available {
    background: #e5f1e5;
    color: #347143;
}

.status.unavailable {
    background: #f8e5e2;
    color: #a33d32;
}

.stock-button {
    width: 100%;
    padding: 11px;
    border: 0;
    border-radius: 6px;
    background: #a33d32;
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.stock-button.make-available {
    background: #357444;
}

.stock-button:hover {
    opacity: .85;
}

/* ADMIN-STYLE LOGOUT MODAL */
.logout-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 9999;
    justify-content: center;
    align-items: center;
    padding: 20px;
}

.logout-overlay.show {
    display: flex;
}

.logout-modal {
    background: #fffdf9;
    width: 100%;
    max-width: 400px;
    padding: 35px;
    border-radius: 14px;
    text-align: center;
    box-shadow: 0 10px 35px rgba(0,0,0,0.2);
    animation: modalAppear 0.2s ease;
}

@keyframes modalAppear {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.logout-icon {
    font-size: 35px;
    margin-bottom: 15px;
}

.logout-modal h2 {
    color: #4b3528;
    font-size: 21px;
    margin: 0 0 12px;
}

.logout-modal p {
    color: #786b60;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 25px;
}

.logout-actions {
    display: flex;
    gap: 12px;
}

.logout-actions button {
    flex: 1;
    padding: 12px;
    border-radius: 7px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.cancel-logout {
    background: #eee8df;
    color: #594333;
    border: 1px solid #ddd1c4;
}

.confirm-logout {
    background: #684a36;
    color: white;
    border: 1px solid #684a36;
}

.cancel-logout:hover {
    background: #e4dace;
}

.confirm-logout:hover {
    background: #503725;
}

/* RESPONSIVE */
@media(max-width: 1100px) {
    .menu-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 768px) {
    .sidebar {
        width: 180px;
        padding: 15px 10px;
    }

    .main {
        margin-left: 180px;
        padding: 20px 15px;
    }

    .menu-grid {
        grid-template-columns: 1fr;
    }

    .heading h1 {
        font-size: 27px;
    }
}

@media(max-width: 520px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 15px;
    }

    .sidebar-logo {
        padding-bottom: 15px;
    }

    .sidebar-logout {
        margin-top: 15px;
    }

    .main {
        margin-left: 0;
        padding: 20px 15px;
    }

    .menu-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="sidebar-logo">
        BELLA VISTA<br>
        <span>DINING</span>
    </div>

    <p class="sidebar-label">MAIN MENU</p>

    <div class="sidebar-links">
    <a href="dashboard.php">Order Dashboard</a>
    <a href="menu_availability.php">Menu Availability</a>
    <a href="allergen_detector.php">Allergen Management</a>
</div>

    <div class="sidebar-logout">
        <button type="button" onclick="openLogoutModal()">
            ↪ Logout
        </button>
    </div>

</aside>

<!-- MAIN CONTENT -->
<main class="main">

    <div class="heading">
        <h1>Menu Availability</h1>
        <p>Manage which food items are available for customers to order.</p>
    </div>

    <?php if ($message): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>

    <div class="menu-grid">

        <?php while ($item = $items->fetch_assoc()): ?>

            <?php $available = (int)$item['is_available'] === 1; ?>

            <article class="menu-card">

                <?php if (!empty($item['image'])): ?>
                    <img src="<?= h($item['image']) ?>" alt="<?= h($item['item_name']) ?>">
                <?php else: ?>
                    <img src="../assets/placeholder.png" alt="No image available">
                <?php endif; ?>

                <div class="menu-info">

                    <h3><?= h($item['item_name']) ?></h3>

                    <p class="description">
                        <?= h($item['description'] ?: 'No description available.') ?>
                    </p>

                    <div class="price">
                        ₱<?= number_format((float)$item['price'], 2) ?>
                    </div>

                    <div>
                        <span class="status <?= $available ? 'available' : 'unavailable' ?>">
                            <?= $available ? 'AVAILABLE' : 'OUT OF STOCK' ?>
                        </span>
                    </div>

                    <form method="POST"
                          onsubmit="return confirm('Change the availability of this item?')">

                        <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                        <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                        <input type="hidden" name="availability" value="<?= $available ? 0 : 1 ?>">

                        <button type="submit" name="update_stock"
                                class="stock-button <?= $available ? '' : 'make-available' ?>">

                            <?= $available ? 'Mark as Out of Stock' : 'Make Available' ?>

                        </button>

                    </form>
 
                </div>
            </article>

        <?php endwhile; ?>

    </div>

</main>

<!-- LOGOUT CONFIRMATION POPUP -->
<div class="logout-overlay" id="logoutModal">

    <div class="logout-modal">

        <div class="logout-icon">↪</div>

        <h2>Are You Sure You Want to Log Out?</h2>

        <p>
            You will need to log in again to access your
            Bella Vista Dining account.
        </p>

        <div class="logout-actions">

            <button type="button"
                    class="cancel-logout"
                    onclick="closeLogoutModal()">
                Cancel
            </button>

            <form action="../logout.php" method="POST" style="flex:1;">
                <button type="submit"
                        name="confirm_logout"
                        value="1"
                        class="confirm-logout"
                        style="width:100%;">
                    Yes, Log Out
                </button>
            </form>

        </div>

    </div>

</div>

<script>
function openLogoutModal() {
    document.getElementById("logoutModal").classList.add("show");
}

function closeLogoutModal() {
    document.getElementById("logoutModal").classList.remove("show");
}

document.getElementById("logoutModal").addEventListener("click", function(event) {
    if (event.target === this) {
        closeLogoutModal();
    }
});

document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeLogoutModal();
    }
});
</script>

</body>
</html>
