
<?php
require_once "../db.php";

// KITCHEN STAFF ACCESS
if (!isset($_SESSION['staff_id']) || ($_SESSION['staff_role'] ?? '') !== 'kitchen') {
    header("Location: ../login.php");
    exit;
}

$message = "";
$statuses = ['Pending', 'Preparing', 'Served', 'Cancelled'];

if (empty($_SESSION['kitchen_token'])) {
    $_SESSION['kitchen_token'] = bin2hex(random_bytes(32));
}
$token = $_SESSION['kitchen_token'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// UPDATE ORDER STATUS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {

    if (!hash_equals($token, $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
    } else {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = $_POST['order_status'] ?? '';

        if ($orderId > 0 && in_array($status, $statuses, true)) {
            $stmt = $conn->prepare("
                UPDATE orders o
                LEFT JOIN reservations r ON r.id = o.reservation_id
                SET o.order_status = ?
                WHERE o.id = ?
                AND (
                    o.order_type <> 'Dine-in'
                    OR (
                        r.status = 'Seated'
                        AND (
                            COALESCE(r.reservation_fee, 0) <= 0
                            OR o.payment_verification_status = 'Verified'
                        )
                    )
                )
            ");

            $stmt->bind_param("si", $status, $orderId);
            $stmt->execute();

            $message = $stmt->affected_rows > 0
                ? "Order #$orderId updated successfully."
                : "Order could not be updated. Check its reservation and payment status.";

            $stmt->close();
        }
    }
}

// CLAIM SERVED ORDER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['claim_order'])) {

    if (!hash_equals($token, $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
    } else {
        $orderId = (int)($_POST['order_id'] ?? 0);

        $stmt = $conn->prepare("
            UPDATE orders
            SET claimed_at = NOW()
            WHERE id = ?
            AND order_status = 'Served'
            AND claimed_at IS NULL
        ");

        $stmt->bind_param("i", $orderId);
        $stmt->execute();

        $message = $stmt->affected_rows > 0
            ? "Order #$orderId has been claimed."
            : "Unable to claim this order.";

        $stmt->close();
    }
}

// LOAD ORDERS
$sql = "
    SELECT o.*, t.table_name, r.reservation_fee
    FROM orders o
    LEFT JOIN reservations r ON o.reservation_id = r.id
    LEFT JOIN restaurant_tables t ON r.table_id = t.id
    WHERE o.order_status IN ('Pending', 'Preparing', 'Served')
    AND o.claimed_at IS NULL
    AND (
        o.order_type <> 'Dine-in'
        OR (
            r.status = 'Seated'
            AND (
                COALESCE(r.reservation_fee, 0) <= 0
                OR o.payment_verification_status = 'Verified'
            )
        )
    )
    ORDER BY o.created_at DESC
    LIMIT 50
";

$result = $conn->query($sql);

if (!$result) {
    die("Order loading error: " . h($conn->error));
}

$orders = [
    'Pending' => [],
    'Preparing' => [],
    'Served' => []
];

while ($order = $result->fetch_assoc()) {
    $orders[$order['order_status']][] = $order;
}

// ORDER ITEMS
$itemStmt = $conn->prepare("
    SELECT oi.quantity, m.item_name
    FROM order_items oi
    LEFT JOIN menu_items m ON oi.menu_item_id = m.id
    WHERE oi.order_id = ?
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kitchen Dashboard | Bella Vista Dining</title>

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

button, select {
    font-family: inherit;
}

/* SIDEBAR */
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

/* SIDEBAR LOGOUT - SAME AS ADMIN */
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
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.welcome {
    color: #78685e;
    font-size: 13px;
}

.heading h1 {
    margin: 0 0 7px;
    color: #513729;
    font: 32px Georgia, serif;
}

.heading p {
    margin: 0;
    color: #8a796e;
    font-size: 14px;
}

.refresh {
    padding: 11px 16px;
    background: white;
    color: #68452f;
    border: 1px solid #dfd2c4;
    border-radius: 6px;
    cursor: pointer;
}

.message {
    margin-bottom: 20px;
    padding: 13px;
    background: #e7f2e5;
    color: #315c35;
    border-radius: 7px;
}

/* ORDER BOARD */
.board {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    align-items: start;
}

.column {
    min-height: 350px;
    padding: 15px;
    background: #eee9e2;
    border-radius: 10px;
}

.column-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 5px 3px 15px;
    margin-bottom: 15px;
    border-bottom: 1px solid #d9cdbf;
}

.column-header h2 {
    margin: 0;
    color: #513729;
    font-size: 16px;
}

.count {
    padding: 5px 10px;
    background: white;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.card {
    padding: 16px;
    margin-bottom: 14px;
    background: white;
    border: 1px solid #e8dfd3;
    border-radius: 9px;
}

.card-top {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 13px;
}

.card h3 {
    margin: 0;
    color: #68452f;
    font-size: 17px;
}

.date {
    color: #9a8b7e;
    font-size: 11px;
}

.details {
    padding-bottom: 12px;
    margin-bottom: 12px;
    border-bottom: 1px solid #eee8e1;
}

.details p {
    margin: 7px 0;
    color: #76675c;
    font-size: 13px;
    line-height: 1.5;
}

.details strong {
    color: #493a32;
}

.table-name {
    color: #68452f !important;
    font-weight: bold;
}

.food-heading {
    color: #513729;
    font-size: 13px;
}

.food-list {
    padding-left: 20px;
    color: #76675c;
    font-size: 13px;
    line-height: 1.8;
}

.notes {
    padding: 10px;
    background: #faf6ef;
    border-radius: 6px;
    color: #80684f;
    font-size: 12px;
    line-height: 1.5;
}

.status-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: 15px;
}

.status-form label {
    color: #6f5a49;
    font-size: 12px;
    font-weight: bold;
}

.status-form select {
    padding: 10px;
    background: white;
    border: 1px solid #ded2c5;
    border-radius: 6px;
}

.status-form button,
.claim-button {
    width: 100%;
    padding: 11px;
    background: #765238;
    color: white;
    border: 0;
    border-radius: 6px;
    cursor: pointer;
}

.claim-button {
    background: #879b76;
}

.empty {
    padding: 25px 12px;
    background: rgba(255,255,255,.7);
    border-radius: 7px;
    color: #96877a;
    text-align: center;
    font-size: 13px;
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
    .board {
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

    .board {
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

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .board {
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

<!-- MAIN -->
<main class="main">

    <div class="topbar">
        <div class="heading">
            <h1>Kitchen Order Board</h1>
            <p>Monitor incoming orders and manage food preparation.</p>
        </div>

        <div>
            <div class="welcome">
                Welcome, <?= h($_SESSION['staff_name'] ?? 'Kitchen Staff') ?>
            </div>
            <br>
            <button class="refresh" onclick="location.reload()">
                ↻ Refresh Orders
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>

    <div class="board">

        <?php
        $panels = [
            'Pending' => 'Pending',
            'Preparing' => 'Preparing',
            'Served' => 'Now Serving'
        ];

        foreach ($panels as $status => $title):
        ?>

        <section class="column">

            <div class="column-header">
                <h2><?= h($title) ?></h2>
                <span class="count"><?= count($orders[$status]) ?></span>
            </div>

            <?php if (empty($orders[$status])): ?>
                <div class="empty">
                    No <?= strtolower($title) ?> orders right now.
                </div>
            <?php endif; ?>

            <?php foreach ($orders[$status] as $order): ?>

                <article class="card">

                    <div class="card-top">
                        <h3>Order #<?= (int)$order['id'] ?></h3>
                        <span class="date">
                            <?= h(date('M d, h:i A', strtotime($order['created_at']))) ?>
                        </span>
                    </div>

                    <div class="details">
                        <p>
                            <strong>Customer:</strong>
                            <?= h($order['customer_name'] ?: 'Walk-in') ?>
                        </p>

                        <p>
                            <strong>Order Type:</strong>
                            <?= h($order['order_type'] ?: 'N/A') ?>
                        </p>

                        <?php if ($order['order_type'] === 'Dine-in'): ?>
                            <p>
                                <strong>Reservation:</strong>
                                #<?= (int)$order['reservation_id'] ?>
                            </p>

                            <p class="table-name">
                                <strong>Table:</strong>
                                <?= h($order['table_name'] ?: 'Not assigned') ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <strong class="food-heading">Food Items</strong>

                    <ul class="food-list">
                        <?php
                        $orderId = (int)$order['id'];
                        $itemStmt->bind_param("i", $orderId);
                        $itemStmt->execute();
                        $items = $itemStmt->get_result();

                        if ($items->num_rows):
                            while ($item = $items->fetch_assoc()):
                        ?>
                            <li>
                                <?= h($item['item_name'] ?: 'Unknown item') ?>
                                × <?= (int)$item['quantity'] ?>
                            </li>
                        <?php
                            endwhile;
                            $items->free();
                        else:
                        ?>
                            <li>No food items found.</li>
                        <?php endif; ?>
                    </ul>

                    <?php if (!empty($order['order_notes'])): ?>
                        <div class="notes">
                            <strong>Special Notes:</strong><br>
                            <?= nl2br(h($order['order_notes'])) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($status === 'Served'): ?>

                        <form method="POST" onsubmit="return confirm('Mark this order as claimed?')">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">

                            <button class="claim-button" name="claim_order" type="submit">
                                Mark as Claimed
                            </button>
                        </form>

                    <?php else: ?>

                        <form method="POST" class="status-form">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">

                            <label>Update Order Status</label>

                            <select name="order_status" required>
                                <?php foreach ($statuses as $option): ?>
                                    <option value="<?= h($option) ?>"
                                        <?= $status === $option ? 'selected' : '' ?>>
                                        <?= h($option) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" name="update_status">
                                Update Status
                            </button>
                        </form>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

        <?php endforeach; ?>

    </div>

</main>

<?php $itemStmt->close(); ?>

<!-- ADMIN-STYLE LOGOUT CONFIRMATION -->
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

// AUTO REFRESH
setInterval(() => {
    const active = document.activeElement;
    const usingForm = ['INPUT', 'SELECT', 'TEXTAREA'].includes(active.tagName);

    if (!document.hidden && !usingForm &&
        !document.getElementById("logoutModal").classList.contains("show")) {
        location.reload();
    }
}, 30000);
</script>

</body>
</html>
