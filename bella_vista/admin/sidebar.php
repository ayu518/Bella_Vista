
<?php
$currentPage = basename($_SERVER['PHP_SELF']);

$sidebarLinks = [
    'dashboard.php' => 'Dashboard',
    'orders.php' => 'Orders',
    'reservations.php' => 'Reservations',
    'tables.php' => 'Tables',
    'menu.php' => 'Menu Management',
    'allergens.php' => 'Allergens',
    'reports.php' => 'Reports',
    'surplus.php' => 'Food Surplus',
    'performance.php' => 'Menu Performance'
];
?>

<style>
.admin-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 230px;
    height: 100vh;
    background: #4b3528;
    padding: 25px 15px;
    box-sizing: border-box;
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

/* Logout Modal */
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
    box-sizing: border-box;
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

@media(max-width: 768px) {
    .admin-sidebar {
        width: 180px;
        padding: 15px 10px;
    }
}
</style>

<aside class="admin-sidebar">

    <div class="sidebar-logo">
        BELLA VISTA<br>
        <span>DINING</span>
    </div>

    <p class="sidebar-label">MAIN MENU</p>

    <div class="sidebar-links">
        <?php foreach ($sidebarLinks as $file => $label): ?>
            <a href="<?= htmlspecialchars($file) ?>"
               class="<?= $currentPage === $file ? 'active' : '' ?>">
                <?= htmlspecialchars($label) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-logout">
        <button type="button" onclick="openLogoutModal()">
            ↪ Logout
        </button>
    </div>

</aside>

<!-- Logout Confirmation Popup -->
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

// Close popup when clicking outside it
document.getElementById("logoutModal").addEventListener("click", function(event) {
    if (event.target === this) {
        closeLogoutModal();
    }
});

// Close popup using Escape key
document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeLogoutModal();
    }
});
</script>
