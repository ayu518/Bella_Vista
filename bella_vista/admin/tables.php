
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

$message = "";

// Update table status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_status'])) {

    $tableId = (int)($_POST['table_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    $allowedStatuses = [
        'Available',
        'Reserved',
        'Occupied',
        'Clean-up'
    ];

    if ($tableId > 0 && in_array($status, $allowedStatuses, true)) {

        $stmt = $conn->prepare(
            "UPDATE restaurant_tables
             SET status = ?
             WHERE id = ?"
        );

        $stmt->bind_param("si", $status, $tableId);

        if ($stmt->execute()) {
            $message = "Table status updated successfully.";
        } else {
            $message = "Unable to update table status.";
        }

        $stmt->close();

    } else {
        $message = "Invalid table information.";
    }
}

// Get all tables
$tables = $conn->query(
    "SELECT * FROM restaurant_tables
     ORDER BY
        CASE table_type
            WHEN 'Standard' THEN 1
            WHEN 'Family' THEN 2
            WHEN 'VIP' THEN 3
            ELSE 4
        END,
        table_name ASC"
);

if (!$tables) {
    die("Table error: " . htmlspecialchars($conn->error));
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Table Management | Bella Vista Dining</title>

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

        .table-container {
            max-width: 1100px;
            margin: 0 auto;
        }

        .page-title {
            color: #4b3528;
            margin-top: 0;
        }

        .page-subtitle {
            color: #777;
            margin-bottom: 30px;
        }

        /* TABLE CARDS */
        .admin-table-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .admin-table-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
        }

        .admin-table-card h2 {
            color: #4b3528;
            margin-top: 0;
            margin-bottom: 15px;
        }

        .admin-table-card p {
            color: #555;
            line-height: 1.5;
            margin: 10px 0;
        }

        .admin-table-card select {
            width: 100%;
            padding: 10px;
            margin: 12px 0;
            border: 1px solid #ccc;
            border-radius: 6px;
        }

        .admin-table-card button {
            width: 100%;
        }

        .table-status {
            font-weight: bold;
            color: #684b35 !important;
        }

        .message {
            background: #e6f3e7;
            color: #285b30;
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 6px;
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

        .empty-message {
            background: white;
            padding: 25px;
            border-radius: 10px;
            color: #777;
        }

        @media (max-width: 1000px) {
            .admin-table-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .admin-sidebar {
                width: 180px;
                padding: 15px 10px;
            }

            main.admin-main {
                margin-left: 180px;
                width: calc(100% - 180px);
                padding: 20px 12px;
            }

            .admin-table-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">

    <div class="table-container">

        <h1 class="page-title">Table Management</h1>

        <p class="page-subtitle">
            Monitor and manage restaurant table availability.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message">
                <?= escape($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($tables->num_rows > 0): ?>

            <div class="admin-table-grid">

                <?php while ($table = $tables->fetch_assoc()): ?>

                    <div class="admin-table-card">

                        <h2><?= escape($table['table_name']) ?></h2>

                        <p>
                            <strong>Type:</strong>
                            <?= escape($table['table_type']) ?>
                        </p>

                        <p>
                            <strong>Capacity:</strong>
                            <?= escape($table['min_capacity']) ?>
                            -
                            <?= escape($table['max_capacity']) ?> guests
                        </p>

                        <p>
                            <strong>Reservation Fee:</strong>
                            ₱<?= number_format((float)$table['reservation_fee'], 2) ?>
                        </p>

                        <p class="table-status">
                            Current Status:
                            <?= escape($table['status']) ?>
                        </p>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="table_id"
                                value="<?= escape($table['id']) ?>"
                            >

                            <select name="status" required>

                                <?php
                                $statuses = [
                                    'Available',
                                    'Reserved',
                                    'Occupied',
                                    'Clean-up'
                                ];
                                ?>

                                <?php foreach ($statuses as $status): ?>

                                    <option
                                        value="<?= escape($status) ?>"
                                        <?= $table['status'] === $status ? 'selected' : '' ?>
                                    >
                                        <?= escape($status) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <button
                                type="submit"
                                name="update_status"
                                class="button"
                            >
                                Update Table
                            </button>

                        </form>

                    </div>

                <?php endwhile; ?>

            </div>

        <?php else: ?>

            <p class="empty-message">No restaurant tables found.</p>

        <?php endif; ?>

    </div>

</main>

</body>
</html>
