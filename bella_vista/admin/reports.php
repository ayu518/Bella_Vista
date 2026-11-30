
<?php
require_once "../db.php";

// Check admin access
if (
    !isset($_SESSION['staff_id']) ||
    !isset($_SESSION['staff_role']) ||
    !in_array($_SESSION['staff_role'], ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

// Get date filter
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Validate dates
if (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) ||
    $startDate > $endDate ||
    !strtotime($startDate) ||
    !strtotime($endDate)
) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-d');
}

// Get order statistics
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(order_status = 'Served'), 0) AS completed_orders,
        COALESCE(SUM(order_status = 'Pending'), 0) AS pending_orders,
        COALESCE(SUM(order_status = 'Cancelled'), 0) AS cancelled_orders,
        COALESCE(SUM(
            CASE
                WHEN payment_status = 'Paid' THEN total_amount
                ELSE 0
            END
        ), 0) AS total_sales
     FROM orders
     WHERE DATE(created_at) BETWEEN ? AND ?"
);

$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get reservation statistics
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_reservations,
        COALESCE(SUM(status = 'Confirmed'), 0) AS confirmed_reservations,
        COALESCE(SUM(status = 'Pending'), 0) AS pending_reservations
     FROM reservations
     WHERE reservation_date BETWEEN ? AND ?"
);

$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();
$reservationStats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Get recent orders
$stmt = $conn->prepare(
    "SELECT id, customer_name, total_amount,
            order_status, payment_status, created_at
     FROM orders
     WHERE DATE(created_at) BETWEEN ? AND ?
     ORDER BY created_at DESC
     LIMIT 10"
);

$stmt->bind_param("ss", $startDate, $endDate);
$stmt->execute();
$recentOrders = $stmt->get_result();
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reports | Bella Vista Dining</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f7f3ed;
            font-family: Arial, sans-serif;
        }

        /* SIDEBAR */
        .admin-sidebar {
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
            display: block;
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

        .sidebar-logout a {
            display: block;
            color: #f5eee7;
            text-decoration: none;
            padding: 13px 15px;
            border-radius: 7px;
        }

        .sidebar-logout a:hover {
            background: #8b684b;
        }

        /* MAIN CONTENT */
        main.admin-main {
            display: block;
            margin-left: 230px;
            width: calc(100% - 230px);
            min-height: 100vh;
            padding: 35px;
            background: #f7f3ed;
        }

        .report-container {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
        }

        .report-container h1 {
            color: #4b3528;
            margin-top: 0;
        }

        .report-container > p {
            color: #6b625b;
        }

        .report-filters {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin: 25px 0;
            box-shadow: 0 3px 12px rgba(0,0,0,.07);
        }

        .report-filters form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }

        .report-filters label {
            color: #4b3528;
        }

        .report-filters input {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
        }

        .report-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .report-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,.07);
        }

        .report-card h3 {
            font-size: 15px;
            color: #777;
            margin-bottom: 10px;
        }

        .report-card p {
            font-size: 25px;
            font-weight: bold;
            color: #684b35;
            margin-bottom: 0;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        .report-table th,
        .report-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .report-table th {
            background: #eee9df;
            color: #4b3528;
        }

        .report-table-container {
            overflow-x: auto;
            border-radius: 8px;
        }

        .button {
            background: #765238;
            color: white;
            border: none;
            padding: 11px 18px;
            border-radius: 6px;
            cursor: pointer;
        }

        .button:hover {
            background: #543923;
        }

        @media(max-width: 900px) {
            .report-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 768px) {
            .admin-sidebar {
                width: 180px;
                padding: 15px 10px;
            }

            main.admin-main {
                margin-left: 180px;
                width: calc(100% - 180px);
                padding: 20px 12px;
            }

            .report-grid {
                grid-template-columns: 1fr;
            }

            .report-filters form {
                align-items: stretch;
                flex-direction: column;
            }
        }

        @media print {
            .admin-sidebar,
            .report-filters,
            .no-print {
                display: none !important;
            }

            body {
                background: white;
            }

            main.admin-main {
                margin: 0;
                width: 100%;
                padding: 0;
            }

            .report-container {
                margin: 0;
                max-width: 100%;
            }
        }
    </style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">

    <div class="report-container">

        <h1>Restaurant Reports</h1>

        <p>
            Monitor restaurant sales, orders, and reservations.
        </p>

        <!-- DATE FILTER -->
        <div class="report-filters">

            <form method="GET">

                <label>Start Date:</label>

                <input
                    type="date"
                    name="start_date"
                    value="<?= htmlspecialchars($startDate) ?>"
                    required
                >

                <label>End Date:</label>

                <input
                    type="date"
                    name="end_date"
                    value="<?= htmlspecialchars($endDate) ?>"
                    required
                >

                <button type="submit" class="button">
                    Generate Report
                </button>

            </form>

        </div>

        <!-- ORDER REPORTS -->
        <h2>Order Summary</h2>

        <div class="report-grid">

            <div class="report-card">
                <h3>Total Orders</h3>
                <p><?= (int)$stats['total_orders'] ?></p>
            </div>

            <div class="report-card">
                <h3>Completed Orders</h3>
                <p><?= (int)$stats['completed_orders'] ?></p>
            </div>

            <div class="report-card">
                <h3>Pending Orders</h3>
                <p><?= (int)$stats['pending_orders'] ?></p>
            </div>

            <div class="report-card">
                <h3>Cancelled Orders</h3>
                <p><?= (int)$stats['cancelled_orders'] ?></p>
            </div>

            <div class="report-card">
                <h3>Total Paid Sales</h3>
                <p>₱<?= number_format((float)$stats['total_sales'], 2) ?></p>
            </div>

        </div>

        <!-- RESERVATION REPORTS -->
        <h2>Reservation Summary</h2>

        <div class="report-grid">

            <div class="report-card">
                <h3>Total Reservations</h3>
                <p><?= (int)$reservationStats['total_reservations'] ?></p>
            </div>

            <div class="report-card">
                <h3>Confirmed Reservations</h3>
                <p><?= (int)$reservationStats['confirmed_reservations'] ?></p>
            </div>

            <div class="report-card">
                <h3>Pending Reservations</h3>
                <p><?= (int)$reservationStats['pending_reservations'] ?></p>
            </div>

        </div>

        <!-- RECENT ORDERS -->
        <h2>Recent Orders</h2>

        <div class="report-table-container">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Order Status</th>
                        <th>Payment Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($recentOrders->num_rows > 0): ?>

                        <?php while ($order = $recentOrders->fetch_assoc()): ?>

                            <tr>

                                <td>#<?= (int)$order['id'] ?></td>

                                <td>
                                    <?= htmlspecialchars($order['customer_name'] ?? 'Guest') ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float)$order['total_amount'], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($order['order_status']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($order['payment_status']) ?>
                                </td>

                                <td>
                                    <?= date('M d, Y', strtotime($order['created_at'])) ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6">No orders found for this period.</td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <br>

        <button onclick="window.print()" class="button no-print">
            Print Report
        </button>

    </div>

</main>

</body>
</html>
