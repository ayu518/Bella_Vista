
<?php
require_once "../db.php";

if (
    !isset($_SESSION['staff_id']) ||
    !in_array($_SESSION['staff_role'] ?? '', ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {
    return strtolower(str_replace([' ', '-'], '-', (string)$status));
}

$reservations = $conn->query("
    SELECT r.*, t.table_name, t.table_type
    FROM reservations r
    LEFT JOIN restaurant_tables t ON r.table_id = t.id
    WHERE r.status IN ('Cancelled', 'No-show', 'Completed')
    ORDER BY r.reservation_date DESC, r.reservation_time DESC
");

if (!$reservations) {
    die("Archive error: " . escape($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reservation Archive | Bella Vista Dining</title>
<link rel="stylesheet" href="../assets/style.css">

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    background: #f7f4ef;
    color: #493a32;
    font-family: Arial, sans-serif;
}

.admin-main {
    margin-left: 230px;
    width: calc(100% - 230px);
    min-height: 100vh;
    padding: 30px;
}

.container { max-width: 1250px; margin: auto; }

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.heading h1 {
    margin: 0 0 7px;
    color: #513729;
    font: 30px Georgia, serif;
}

.heading p {
    margin: 0;
    color: #89796d;
    font-size: 13px;
}

.button {
    display: inline-block;
    padding: 10px 15px;
    border-radius: 6px;
    background: #765238;
    color: white;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
}

.filters {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    padding: 16px;
    margin-bottom: 20px;
    background: white;
    border: 1px solid #eee5dc;
    border-radius: 9px;
}

.filters input,
.filters select {
    padding: 11px 12px;
    border: 1px solid #ded4c9;
    border-radius: 6px;
    font-size: 13px;
    background: white;
}

.filters input { flex: 1; min-width: 200px; }
.filters select { min-width: 180px; }

.archive-card {
    margin-bottom: 12px;
    background: white;
    border: 1px solid #eee5dc;
    border-radius: 9px;
    overflow: hidden;
}

.archive-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 17px 20px;
    cursor: pointer;
    list-style: none;
}
.archive-summary::-webkit-details-marker { display: none; }

.archive-info h2 {
    margin: 0 0 5px;
    color: #513729;
    font-size: 15px;
}
.archive-info p {
    margin: 0;
    color: #89796d;
    font-size: 12px;
}

.status-badge {
    padding: 6px 11px;
    border-radius: 20px;
    background: #eee9df;
    color: #684b35;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}
.status-badge.completed { background: #e4f3e5; color: #347143; }
.status-badge.cancelled,
.status-badge.no-show { background: #fbe8e6; color: #a33d32; }

.card-content {
    padding: 18px 20px;
    border-top: 1px solid #eee5dc;
    background: #fffdf9;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px 25px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 0;
    font-size: 12px;
}
.detail-row span { color: #89796d; }
.detail-row strong { text-align: right; overflow-wrap: anywhere; }

.empty {
    padding: 35px;
    background: white;
    border: 1px solid #eee5dc;
    border-radius: 9px;
    color: #89796d;
    text-align: center;
    font-size: 13px;
}

.no-results { display: none; }

@media(max-width: 768px) {
    .admin-main {
        margin-left: 180px;
        width: calc(100% - 180px);
        padding: 20px 12px;
    }
}

@media(max-width: 520px) {
    .admin-main { margin: 0; width: 100%; padding: 15px 10px; }
    .archive-summary { align-items: flex-start; flex-direction: column; }
    .details { grid-template-columns: 1fr; }
    .filters { flex-direction: column; }
    .filters input, .filters select { width: 100%; }
}
</style>
</head>

<body>
<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="container">

    <header class="heading">
        <div>
            <h1>Reservation Archive</h1>
            <p>Past reservations, including completed, cancelled, and no-show bookings.</p>
        </div>
        <a href="reservations.php" class="button">Back to Active Reservations</a>
    </header>

    <section class="filters">
        <input type="search" id="archiveSearch"
            placeholder="Search reservation ID, customer, email, or phone...">

        <select id="archiveStatus">
            <option value="">All Archived Statuses</option>
            <option value="Completed">Completed</option>
            <option value="Cancelled">Cancelled</option>
            <option value="No-show">No-show</option>
        </select>
    </section>

    <div id="archiveList">
    <?php if ($reservations->num_rows > 0): ?>

        <?php while ($r = $reservations->fetch_assoc()): ?>
            <?php
            $id = (int)$r['id'];
            $name = $r['customer_name'] ?? 'Customer';
            $status = $r['status'];
            $searchText = strtolower(
                $id . ' ' . $name . ' ' .
                ($r['customer_email'] ?? '') . ' ' .
                ($r['customer_phone'] ?? '')
            );
            ?>

            <details class="archive-card"
                data-search="<?= escape($searchText) ?>"
                data-status="<?= escape($status) ?>">

                <summary class="archive-summary">
                    <div class="archive-info">
                        <h2>#<?= $id ?> · <?= escape($name) ?></h2>
                        <p>
                            <?= escape(date('M d, Y', strtotime($r['reservation_date']))) ?>
                            · <?= escape(date('h:i A', strtotime($r['reservation_time']))) ?>
                            · <?= (int)$r['guest_count'] ?> guests
                        </p>
                    </div>

                    <span class="status-badge <?= escape(statusClass($status)) ?>">
                        <?= escape($status) ?>
                    </span>
                </summary>

                <div class="card-content">
                    <div class="details">
                        <div class="detail-row"><span>Email</span><strong><?= escape($r['customer_email'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Phone</span><strong><?= escape($r['customer_phone'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Table</span><strong><?= escape($r['table_name'] ?? 'Not assigned') ?></strong></div>
                        <div class="detail-row"><span>Table Type</span><strong><?= escape($r['table_type'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Reservation Fee</span><strong>₱<?= number_format((float)$r['reservation_fee'], 2) ?></strong></div>
                        <div class="detail-row"><span>Fee Payment</span><strong><?= escape($r['reservation_fee_payment_status'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Amount Paid</span><strong>₱<?= number_format((float)$r['reservation_fee_paid_amount'], 2) ?></strong></div>
                        <div class="detail-row"><span>Payment Method</span><strong><?= escape($r['reservation_fee_payment_method'] ?? '-') ?></strong></div>
                        <div class="detail-row"><span>Special Request</span><strong><?= escape($r['special_request'] ?: 'None') ?></strong></div>
                    </div>
                </div>
            </details>
        <?php endwhile; ?>

    <?php else: ?>
        <div class="empty">There are no archived reservations yet.</div>
    <?php endif; ?>
    </div>

    <div class="empty no-results" id="noResults">
        No archived reservations match your search.
    </div>

</div>
</main>

<script>
const search = document.getElementById('archiveSearch');
const status = document.getElementById('archiveStatus');
const cards = document.querySelectorAll('.archive-card');
const noResults = document.getElementById('noResults');

function filterArchive() {
    const query = search.value.toLowerCase().trim();
    let count = 0;

    cards.forEach(card => {
        const matches =
            card.dataset.search.includes(query) &&
            (!status.value || card.dataset.status === status.value);

        card.style.display = matches ? '' : 'none';
        if (matches) count++;
    });

    noResults.style.display = count === 0 ? 'block' : 'none';
}

search.addEventListener('input', filterArchive);
status.addEventListener('change', filterArchive);
filterArchive();
</script>
</body>
</html>
