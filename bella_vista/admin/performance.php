
<?php
require_once "../db.php";

if (!isset($_SESSION['staff_id']) ||
    !in_array($_SESSION['staff_role'] ?? '', ['admin', 'manager'], true)) {
    header("Location: ../login.php");
    exit;
}

// Date filter
$period = $_GET['period'] ?? 'monthly';
$today = date('Y-m-d');

switch ($period) {
    case 'daily':
        $start_date = $end_date = $today;
        break;
    case 'weekly':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'custom':
        $start_date = $_GET['start_date'] ?? $today;
        $end_date = $_GET['end_date'] ?? $today;
        break;
    default:
        $period = 'monthly';
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-t');
}

// Validate dates
$validStart = DateTime::createFromFormat('!Y-m-d', $start_date);
$validEnd = DateTime::createFromFormat('!Y-m-d', $end_date);

if (
    !$validStart || $validStart->format('Y-m-d') !== $start_date ||
    !$validEnd || $validEnd->format('Y-m-d') !== $end_date ||
    $start_date > $end_date
) {
    $period = 'monthly';
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}

// Menu performance query
$sql = "
    SELECT m.id, m.item_name, m.price, m.production_cost,
        COALESCE(s.quantity_sold, 0) AS quantity_sold,
        COALESCE(s.revenue, 0) AS revenue,
        COALESCE(s.profit, 0) AS profit
    FROM menu_items m
    LEFT JOIN (
        SELECT oi.menu_item_id,
            SUM(oi.quantity) AS quantity_sold,
            SUM(oi.quantity * oi.item_price) AS revenue,
            SUM(oi.quantity * (oi.item_price - mi.production_cost)) AS profit
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        INNER JOIN menu_items mi ON oi.menu_item_id = mi.id
        WHERE o.order_status = 'Served'
          AND o.created_at >= ?
          AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY oi.menu_item_id
    ) s ON m.id = s.menu_item_id
    ORDER BY quantity_sold DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();

$items = [];
$total_quantity = 0;
$total_revenue = 0;
$total_profit = 0;

while ($row = $result->fetch_assoc()) {
    $items[] = $row;
    $total_quantity += (int)$row['quantity_sold'];
    $total_revenue += (float)$row['revenue'];
    $total_profit += (float)$row['profit'];
}
$stmt->close();

// Best and least-selling items
$soldItems = array_values(array_filter($items, function ($item) {
    return $item['quantity_sold'] > 0;
}));

$bestItem = $soldItems[0] ?? null;
$leastItem = !empty($soldItems) ? end($soldItems) : null;

// Chart data
$chartItems = array_slice($soldItems, 0, 8);
$labels = array_column($chartItems, 'item_name');
$quantities = array_map('intval', array_column($chartItems, 'quantity_sold'));
$revenues = array_map('floatval', array_column($chartItems, 'revenue'));
$profits = array_map('floatval', array_column($chartItems, 'profit'));

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$chartOptions = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Menu Performance | Bella Vista Dining</title>

<link rel="stylesheet" href="../assets/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f4ef;
    color: #493a32;
    font-family: Arial, sans-serif;
}

main.admin-main {
    margin-left: 230px;
    width: calc(100% - 230px);
    min-height: 100vh;
    padding: 32px;
}

.dashboard {
    max-width: 1250px;
    margin: auto;
}

.page-header {
    margin-bottom: 25px;
}

.page-header h1 {
    margin: 0 0 8px;
    color: #513729;
    font: 30px Georgia, serif;
}

.page-header p {
    margin: 0;
    color: #89796d;
    font-size: 14px;
}

.card {
    background: white;
    padding: 22px;
    border: 1px solid #eee5dc;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(70, 50, 35, .04);
}

/* FILTER */
.filter-card {
    margin-bottom: 25px;
}

.section-title {
    margin: 0 0 18px;
    color: #513729;
    font: 20px Georgia, serif;
}

.filter-form {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 15px;
}

.filter-form label {
    display: block;
    margin-bottom: 7px;
    color: #6f5a49;
    font-size: 13px;
    font-weight: bold;
}

.filter-form select,
.filter-form input {
    min-width: 160px;
    padding: 11px;
    border: 1px solid #ded2c5;
    border-radius: 6px;
    background: white;
    color: #493a32;
}

#customDates {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.primary-button,
.print-button {
    padding: 11px 18px;
    border: none;
    border-radius: 6px;
    background: #684b35;
    color: white;
    cursor: pointer;
    font-size: 13px;
}

.primary-button:hover,
.print-button:hover {
    background: #4b3528;
}

.report-date {
    margin: 18px 0 0;
    color: #89796d;
    font-size: 13px;
}

/* SUMMARY */
.summary-grid {
    display: flex;
    gap: 12px;
    width: 100%;
    margin: 0 0 28px;
    align-items: stretch;
}

.summary-card {
    position: relative;
    flex: 1;
    min-width: 0;
    min-height: 180px;
    padding: 32px 25px;
    overflow: hidden;
    background: #fff;
    border: 1px solid #eee5dc;
    border-radius: 12px;
    box-shadow: 0 3px 10px rgba(70, 50, 35, .06);
}

.summary-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 5px;
    background: #9b795b;
}

.summary-card.revenue::before {
    background: #879b76;
}

.summary-card.profit::before {
    background: #c2a477;
}

.summary-card p {
    margin: 0 0 20px;
    color: #89796d;
    font-size: 14px;
    font-weight: 600;
    letter-spacing: .5px;
}

.summary-card h2 {
    margin: 0;
    color: #513729;
    font-size: 34px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.summary-card .summary-description {
    margin: 12px 0 0;
    color: #aa9b8e;
    font-size: 13px;
    font-weight: normal;
    letter-spacing: 0;
}

/* MOBILE */
@media (max-width: 550px) {
    .summary-grid {
        flex-direction: column;
        gap: 12px;
    }
}

/* HIGHLIGHTS */
.highlights {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.highlight-card h3 {
    margin: 0 0 12px;
    color: #89796d;
    font-size: 13px;
    font-weight: normal;
}

.highlight-card h2 {
    margin: 0 0 8px;
    color: #513729;
    font: 23px Georgia, serif;
}

.highlight-card p {
    margin: 0;
    color: #89796d;
    font-size: 13px;
}

/* CHARTS */
.chart-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.chart-card h2 {
    margin: 0 0 5px;
    color: #513729;
    font: 19px Georgia, serif;
}

.chart-card p {
    margin: 0 0 20px;
    color: #89796d;
    font-size: 12px;
}

.chart-container {
    position: relative;
    height: 300px;
    width: 100%;
}

/* TABLE */
.table-card {
    margin-bottom: 22px;
}

.table-header {
    margin-bottom: 15px;
}

.table-header h2 {
    margin: 0;
    color: #513729;
    font: 20px Georgia, serif;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 700px;
}

th, td {
    padding: 14px 12px;
    border-bottom: 1px solid #eee8e1;
    text-align: left;
    font-size: 13px;
}

th {
    background: #f5f0e9;
    color: #684b35;
    font-size: 12px;
}

td {
    color: #65564c;
}

tbody tr:hover {
    background: #faf8f4;
}

.profit {
    color: #58734d;
    font-weight: bold;
}

.no-data {
    padding: 25px;
    text-align: center;
    color: #89796d;
}

.report-note {
    color: #89796d;
    font-size: 12px;
    line-height: 1.6;
}

.print-button {
    margin-top: 10px;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    main.admin-main {
        padding: 25px 18px;
    }

    .chart-grid {
        grid-template-columns: 1fr;
    }

    .summary-card {
        padding: 20px;
    }

    .summary-card h2 {
        font-size: 25px;
    }
}

@media (max-width: 768px) {
    main.admin-main {
        margin-left: 180px;
        width: calc(100% - 180px);
        padding: 20px 12px;
    }

    .summary-grid {
        gap: 10px;
    }

    .summary-card {
        padding: 16px 12px;
        min-height: 125px;
    }

    .summary-card h2 {
        font-size: 19px;
    }

    .summary-card p {
        font-size: 11px;
    }

    .chart-container {
        height: 260px;
    }
}

@media (max-width: 550px) {
    .summary-grid,
    .highlights {
        grid-template-columns: 1fr;
    }

    .page-header h1 {
        font-size: 25px;
    }

    .filter-form {
        flex-direction: column;
        align-items: stretch;
    }

    .filter-form select,
    .filter-form input {
        width: 100%;
    }

    #customDates {
        flex-direction: column;
    }
}

/* PRINT */
@media print {
    .admin-sidebar,
    .filter-card,
    .print-button {
        display: none !important;
    }

    main.admin-main {
        margin: 0;
        width: 100%;
        padding: 0;
    }

    body {
        background: white;
    }

    .card {
        box-shadow: none;
        break-inside: avoid;
    }

    .chart-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="dashboard">

    <div class="page-header">
        <h1>Menu Performance</h1>
        <p>Analyze menu sales, revenue, and estimated profit.</p>
    </div>

    <!-- DATE FILTER -->
    <section class="card filter-card">
        <h2 class="section-title">Report Filters</h2>

        <form method="GET" class="filter-form">
            <div>
                <label>Report Period</label>
                <select name="period" id="period" onchange="toggleDates()">
                    <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>Daily</option>
                    <option value="weekly" <?= $period === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                    <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                    <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>>Custom Date Range</option>
                </select>
            </div>

            <div id="customDates" style="<?= $period === 'custom' ? '' : 'display:none;' ?>">
                <div>
                    <label>Start Date</label>
                    <input type="date" name="start_date" value="<?= h($start_date) ?>">
                </div>
                <div>
                    <label>End Date</label>
                    <input type="date" name="end_date" value="<?= h($end_date) ?>">
                </div>
            </div>

            <button type="submit" class="primary-button">Generate Report</button>
        </form>

        <p class="report-date">
            Report period: <strong><?= h($start_date) ?></strong> to
            <strong><?= h($end_date) ?></strong>
        </p>
    </section>

    <!-- SUMMARY -->
    <section class="summary-grid">

        <div class="summary-card">
            <p>TOTAL PORTIONS SOLD</p>
            <h2><?= number_format($total_quantity) ?></h2>
            <p class="summary-description">Total portions from served orders</p>
        </div>

        <div class="summary-card revenue">
            <p>TOTAL REVENUE</p>
            <h2>₱<?= number_format($total_revenue, 2) ?></h2>
            <p class="summary-description">Sales from completed orders</p>
        </div>

        <div class="summary-card profit">
            <p>ESTIMATED PROFIT</p>
            <h2>₱<?= number_format($total_profit, 2) ?></h2>
            <p class="summary-description">Revenue minus recorded food costs</p>
        </div>

    </section>

    <!-- BEST AND LEAST SELLING -->
    <section class="highlights">

        <div class="card highlight-card">
            <h3>Best-Selling Menu Item</h3>
            <?php if ($bestItem): ?>
                <h2><?= h($bestItem['item_name']) ?></h2>
                <p><?= number_format($bestItem['quantity_sold']) ?> portions sold</p>
            <?php else: ?>
                <p>No completed sales for this period.</p>
            <?php endif; ?>
        </div>

        <div class="card highlight-card">
            <h3>Least-Selling Menu Item</h3>
            <?php if ($leastItem): ?>
                <h2><?= h($leastItem['item_name']) ?></h2>
                <p><?= number_format($leastItem['quantity_sold']) ?> portions sold</p>
            <?php else: ?>
                <p>No completed sales for this period.</p>
            <?php endif; ?>
        </div>

    </section>

    <!-- CHARTS -->
    <section class="chart-grid">

        <div class="card chart-card">
            <h2>Best-Selling Items</h2>
            <p>Top menu items based on portions sold</p>
            <div class="chart-container">
                <canvas id="quantityChart"></canvas>
            </div>
        </div>

        <div class="card chart-card">
            <h2>Revenue and Profit</h2>
            <p>Financial performance of the top-selling items</p>
            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

    </section>

    <!-- PERFORMANCE TABLE -->
    <section class="card table-card">

        <div class="table-header">
            <h2>Menu Item Performance</h2>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Menu Item</th>
                        <th>Price</th>
                        <th>Cost</th>
                        <th>Quantity Sold</th>
                        <th>Revenue</th>
                        <th>Estimated Profit</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($items): ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= h($item['item_name']) ?></td>
                                <td>₱<?= number_format((float)$item['price'], 2) ?></td>
                                <td>₱<?= number_format((float)$item['production_cost'], 2) ?></td>
                                <td><?= number_format((int)$item['quantity_sold']) ?></td>
                                <td>₱<?= number_format((float)$item['revenue'], 2) ?></td>
                                <td class="profit">₱<?= number_format((float)$item['profit'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="no-data">No menu items found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="report-note">
            Estimated profit is calculated using selling prices minus recorded menu item costs.
            It does not include other restaurant expenses.
        </p>

        <button class="print-button" onclick="window.print()">Print Report</button>

    </section>

</div>
</main>

<script>
function toggleDates() {
    document.getElementById('customDates').style.display =
        document.getElementById('period').value === 'custom' ? 'flex' : 'none';
}

const labels = <?= json_encode($labels, $chartOptions) ?>;
const quantities = <?= json_encode($quantities) ?>;
const revenues = <?= json_encode($revenues) ?>;
const profits = <?= json_encode($profits) ?>;

Chart.defaults.font.family = 'Arial';
Chart.defaults.color = '#76675c';

// Best-selling items chart
new Chart(document.getElementById('quantityChart'), {
    type: 'bar',
    data: {
        labels: labels,
        datasets: [{
            label: 'Portions Sold',
            data: quantities,
            backgroundColor: '#9b795b',
            borderRadius: 5,
            maxBarThickness: 35
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: {
            legend: { display: false }
        },
        scales: {
            x: {
                beginAtZero: true,
                ticks: { precision: 0 }
            }
        }
    }
});

// Revenue and profit chart
new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: labels,
        datasets: [
            {
                label: 'Revenue',
                data: revenues,
                backgroundColor: '#9b795b',
                borderRadius: 4
            },
            {
                label: 'Estimated Profit',
                data: profits,
                backgroundColor: '#879b76',
                borderRadius: 4
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: value => '₱' + Number(value).toLocaleString()
                }
            }
        }
    }
});
</script>

</body>
</html>
