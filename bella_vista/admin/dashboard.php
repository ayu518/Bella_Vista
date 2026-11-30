
<?php
require_once "../db.php";

// Only admin and manager can access this page
if (
    !isset($_SESSION['staff_id'], $_SESSION['staff_role']) ||
    !in_array($_SESSION['staff_role'], ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

// Dashboard statistics
$totalOrders = 0;
$pendingOrders = 0;
$pendingReservations = 0;
$totalMenuItems = 0;
$totalSales = 0;

$result = $conn->query("SELECT COUNT(*) AS total FROM orders");
if ($result) {
    $totalOrders = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM orders
    WHERE order_status = 'Pending'
");
if ($result) {
    $pendingOrders = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM reservations
    WHERE status = 'Pending'
");
if ($result) {
    $pendingReservations = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM menu_items
    WHERE is_available = 1
");
if ($result) {
    $totalMenuItems = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COALESCE(SUM(total_amount), 0) AS total
    FROM orders
    WHERE payment_status = 'Paid'
");
if ($result) {
    $totalSales = (float)$result->fetch_assoc()['total'];
}

// Last 7 days of paid sales
date_default_timezone_set('Asia/Manila');

$dailySales = [];
$dailyLabels = [];

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $dailyLabels[] = date('M d', strtotime($date));
    $dailySales[$date] = 0;
}

$startDate = date('Y-m-d', strtotime('-6 days'));

$salesQuery = $conn->prepare("
    SELECT DATE(created_at) AS sale_date,
           SUM(total_amount) AS daily_total
    FROM orders
    WHERE payment_status = 'Paid'
      AND created_at >= ?
      AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    GROUP BY DATE(created_at)
    ORDER BY sale_date
");

if ($salesQuery) {
    $salesQuery->bind_param("s", $startDate);
    $salesQuery->execute();
    $salesResult = $salesQuery->get_result();

    while ($row = $salesResult->fetch_assoc()) {
        if (isset($dailySales[$row['sale_date']])) {
            $dailySales[$row['sale_date']] = (float)$row['daily_total'];
        }
    }

    $salesQuery->close();
}

// Order status chart
$orderStatuses = [
    'Pending' => 0,
    'Scheduled' => 0,
    'Preparing' => 0,
    'Served' => 0,
    'Cancelled' => 0
];

$statusResult = $conn->query("
    SELECT order_status, COUNT(*) AS total
    FROM orders
    GROUP BY order_status
");

if ($statusResult) {
    while ($row = $statusResult->fetch_assoc()) {
        if (isset($orderStatuses[$row['order_status']])) {
            $orderStatuses[$row['order_status']] = (int)$row['total'];
        }
    }
}

// Recent orders
$recentOrders = $conn->query("
    SELECT id, customer_name, total_amount, order_status, created_at
    FROM orders
    ORDER BY created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Bella Vista Dining</title>

    <link rel="stylesheet" href="../assets/style.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f7f3ed;
            color: #44352b;
        }

        .admin-main {
            margin-left: 230px;
            width: calc(100% - 230px);
            min-height: 100vh;
            padding: 35px;
        }

        /* Dashboard Header */
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 28px;
        }

        .dashboard-header h1 {
            font-family: Georgia, serif;
            color: #513729;
            font-size: 30px;
            margin: 0 0 8px;
        }

        .dashboard-header p {
            color: #89796c;
            margin: 0;
            font-size: 14px;
        }

        .dashboard-date {
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 8px;
            padding: 11px 16px;
            color: #78543a;
            font-size: 13px;
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 10px;
            padding: 21px;
            box-shadow: 0 3px 12px rgba(75, 53, 40, 0.04);
            min-width: 0;
        }

        .stat-card h3 {
            color: #89796c;
            font-size: 12px;
            font-weight: 600;
            margin: 0 0 13px;
        }

        .stat-card h2 {
            color: #513729;
            font-family: Georgia, serif;
            font-size: 27px;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .stat-card .stat-note {
            color: #a1846b;
            font-size: 11px;
            margin-top: 8px;
        }

        /* Charts */
        .charts-grid {
            display: grid;
            grid-template-columns: 1.7fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }

        .dashboard-card {
            background: #fffdf9;
            border: 1px solid #eee5da;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 3px 12px rgba(75, 53, 40, 0.04);
            min-width: 0;
        }

        .card-heading {
            margin-bottom: 20px;
        }

        .card-heading h2 {
            font-family: Georgia, serif;
            color: #513729;
            font-size: 19px;
            margin: 0 0 6px;
        }

        .card-heading p {
            color: #9a897b;
            font-size: 12px;
            margin: 0;
        }

        .chart-container {
            position: relative;
            height: 280px;
            width: 100%;
        }

        /* Recent Orders */
        .recent-orders {
            margin-bottom: 25px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .recent-orders table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .recent-orders th {
            background: #f5efe7;
            color: #6b5140;
            font-size: 12px;
            font-weight: 600;
            text-align: left;
            padding: 15px;
            border-bottom: 1px solid #e8ded2;
        }

        .recent-orders td {
            color: #65564b;
            font-size: 13px;
            padding: 15px;
            border-bottom: 1px solid #f0e9e0;
        }

        .recent-orders tbody tr:hover {
            background: #faf6f0;
        }

        .order-id {
            color: #78543a;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: #eee5da;
            color: #78543a;
        }

        .status.pending {
            background: #f6ecd8;
            color: #98713b;
        }

        .status.preparing {
            background: #e8eee1;
            color: #5e754d;
        }

        .status.served {
            background: #e4eee7;
            color: #54745c;
        }

        .status.cancelled {
            background: #f1e3df;
            color: #9b6558;
        }

        .status.scheduled {
            background: #e9e7f0;
            color: #70658d;
        }

        .empty-orders {
            color: #89796c;
            text-align: center;
            padding: 30px;
            font-size: 14px;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 950px) {
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .admin-main {
                margin-left: 180px;
                width: calc(100% - 180px);
                padding: 20px 12px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .stat-card {
                padding: 16px;
            }

            .stat-card h2 {
                font-size: 22px;
            }

            .dashboard-header h1 {
                font-size: 25px;
            }

            .dashboard-card {
                padding: 17px;
            }

            .chart-container {
                height: 250px;
            }
        }

        @media (max-width: 480px) {
            .admin-main {
                margin-left: 0;
                width: 100%;
                padding: 18px 12px;
            }

            .stats-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">

    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <div>
            <h1>Admin Dashboard</h1>
            <p>
                Welcome, <?= htmlspecialchars($_SESSION['staff_name'] ?? 'Admin') ?>!
                Here's an overview of your restaurant.
            </p>
        </div>

        <div class="dashboard-date">
            <?= date('F d, Y') ?>
        </div>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">

        <div class="stat-card">
            <h3>Total Orders</h3>
            <h2><?= number_format($totalOrders) ?></h2>
            <div class="stat-note">All recorded orders</div>
        </div>

        <div class="stat-card">
            <h3>Pending Orders</h3>
            <h2><?= number_format($pendingOrders) ?></h2>
            <div class="stat-note">Orders awaiting action</div>
        </div>

        <div class="stat-card">
            <h3>Pending Reservations</h3>
            <h2><?= number_format($pendingReservations) ?></h2>
            <div class="stat-note">Reservations awaiting review</div>
        </div>

        <div class="stat-card">
            <h3>Available Menu Items</h3>
            <h2><?= number_format($totalMenuItems) ?></h2>
            <div class="stat-note">Currently available items</div>
        </div>

        <div class="stat-card">
            <h3>Total Paid Sales</h3>
            <h2>₱<?= number_format($totalSales, 2) ?></h2>
            <div class="stat-note">Orders with Paid status</div>
        </div>

    </div>

    <!-- Charts -->
    <div class="charts-grid">

        <div class="dashboard-card">
            <div class="card-heading">
                <h2>Daily Sales</h2>
                <p>Paid order sales over the last 7 days</p>
            </div>

            <div class="chart-container">
                <canvas id="salesChart"></canvas>
            </div>
        </div>

        <div class="dashboard-card">
            <div class="card-heading">
                <h2>Order Status</h2>
                <p>Overview of all recorded orders</p>
            </div>

            <div class="chart-container">
                <canvas id="statusChart"></canvas>
            </div>
        </div>

    </div>

    <!-- Recent Orders -->
    <div class="dashboard-card recent-orders">

        <div class="card-heading">
            <h2>Recent Orders</h2>
            <p>The latest 5 orders received by the restaurant</p>
        </div>

        <div class="table-wrapper">

            <?php if ($recentOrders && $recentOrders->num_rows > 0): ?>

                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Total Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php while ($order = $recentOrders->fetch_assoc()): ?>

                            <?php
                            $statusClass = strtolower($order['order_status']);
                            ?>

                            <tr>
                                <td class="order-id">
                                    #<?= (int)$order['id'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($order['customer_name'] ?? 'Walk-in') ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float)$order['total_amount'], 2) ?>
                                </td>

                                <td>
                                    <span class="status <?= htmlspecialchars($statusClass) ?>">
                                        <?= htmlspecialchars($order['order_status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= date('M d, Y', strtotime($order['created_at'])) ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>
                    </tbody>
                </table>

            <?php else: ?>

                <div class="empty-orders">
                    No orders have been placed yet.
                </div>

            <?php endif; ?>

        </div>
    </div>

</main>

<script>
    // Daily Sales Chart
    const salesLabels = <?= json_encode($dailyLabels) ?>;
    const salesData = <?= json_encode(array_values($dailySales)) ?>;

    new Chart(document.getElementById('salesChart'), {
        type: 'line',
        data: {
            labels: salesLabels,
            datasets: [{
                label: 'Paid Sales',
                data: salesData,
                borderColor: '#78543a',
                backgroundColor: 'rgba(120, 84, 58, 0.12)',
                borderWidth: 3,
                fill: true,
                tension: 0.35,
                pointBackgroundColor: '#78543a',
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return ' ₱' + Number(context.raw).toLocaleString('en-PH', {
                                minimumFractionDigits: 2
                            });
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₱' + Number(value).toLocaleString('en-PH');
                        }
                    },
                    grid: {
                        color: '#f0e9e0'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    // Order Status Doughnut Chart
    const statusLabels = <?= json_encode(array_keys($orderStatuses)) ?>;
    const statusData = <?= json_encode(array_values($orderStatuses)) ?>;

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: statusLabels,
            datasets: [{
                data: statusData,
                backgroundColor: [
                    '#c49a58',
                    '#8b7969',
                    '#71805d',
                    '#54745c',
                    '#a96b5e'
                ],
                borderWidth: 2,
                borderColor: '#fffdf9',
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 16,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        font: {
                            size: 11
                        }
                    }
                }
            }
        }
    });
</script>

</body>
</html>
