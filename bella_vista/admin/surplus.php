
<?php
require_once "../db.php";

if (
    !isset($_SESSION['staff_id']) ||
    !in_array($_SESSION['staff_role'] ?? '', ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = "";

// ADD SURPLUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_surplus'])) {
    $name = trim($_POST['item_name'] ?? '');
    $menuId = !empty($_POST['menu_item_id']) ? (int)$_POST['menu_item_id'] : null;
    $quantity = (int)($_POST['quantity'] ?? 0);
    $prepared = str_replace('T', ' ', $_POST['preparation_time'] ?? '');
    $safeUntil = !empty($_POST['safe_until'])
        ? str_replace('T', ' ', $_POST['safe_until'])
        : null;
    $notes = trim($_POST['notes'] ?? '');

    if ($name && $quantity > 0 && $prepared) {
        $stmt = $conn->prepare("
            INSERT INTO leftovers
            (menu_item_id, item_name, quantity, preparation_time, safe_until, recorded_by, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "isissis",
            $menuId,
            $name,
            $quantity,
            $prepared,
            $safeUntil,
            $_SESSION['staff_id'],
            $notes
        );

        $message = $stmt->execute()
            ? "Surplus item recorded successfully!"
            : "Unable to record surplus item.";

        $stmt->close();
    } else {
        $message = "Please complete the required fields.";
    }
}

// UPDATE SURPLUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_surplus'])) {
    $id = (int)($_POST['id'] ?? 0);
    $safety = $_POST['safety_status'] ?? '';
    $allocation = $_POST['allocation'] ?? '';
    $recipient = trim($_POST['recipient'] ?? '');

    $validSafety = ['Pending', 'Approved safe', 'Unsafe', 'Expired'];
    $validAllocation = ['Available', 'Donation', 'Staff Meal', 'Disposed'];

    if (
        $id <= 0 ||
        !in_array($safety, $validSafety, true) ||
        !in_array($allocation, $validAllocation, true)
    ) {
        $message = "Invalid selection.";
    } else {
        $stmt = $conn->prepare("
            SELECT safe_until
            FROM leftovers
            WHERE id = ?
        ");

        $stmt->bind_param("i", $id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item) {
            $message = "Surplus item not found.";
        } else {
            if (
                !empty($item['safe_until']) &&
                strtotime($item['safe_until']) <= time()
            ) {
                $safety = 'Expired';
            }

            if (
                in_array($allocation, ['Donation', 'Staff Meal'], true) &&
                $safety !== 'Approved safe'
            ) {
                $message = "Food must be approved safe before donation or staff allocation.";
            } else {
                $assessed = date("Y-m-d H:i:s");

                $stmt = $conn->prepare("
                    UPDATE leftovers
                    SET safety_status = ?,
                        allocation = ?,
                        recipient = ?,
                        assessed_at = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    "ssssi",
                    $safety,
                    $allocation,
                    $recipient,
                    $assessed,
                    $id
                );

                $message = $stmt->execute()
                    ? "Surplus record updated successfully!"
                    : "Unable to update surplus record.";

                $stmt->close();
            }
        }
    }
}

// DELETE SURPLUS RECORD
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_surplus'])) {
    $id = (int)($_POST['delete_id'] ?? 0);

    if ($id <= 0) {
        $message = "Invalid surplus record.";
    } else {
        $stmt = $conn->prepare("
            DELETE FROM leftovers
            WHERE id = ?
        ");

        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $message = $stmt->affected_rows > 0
                ? "Surplus record removed successfully!"
                : "Surplus record not found.";
        } else {
            $message = "Unable to remove surplus record.";
        }

        $stmt->close();
    }
}

// AUTOMATICALLY MARK EXPIRED RECORDS
$conn->query("
    UPDATE leftovers
    SET safety_status = 'Expired'
    WHERE safe_until IS NOT NULL
    AND safe_until <= NOW()
    AND safety_status != 'Expired'
");

// LOAD MENU ITEMS AND SURPLUS RECORDS
$menus = $conn->query("
    SELECT id, item_name
    FROM menu_items
    WHERE is_deleted = 0
    ORDER BY item_name
");

$records = $conn->query("
    SELECT *
    FROM leftovers
    ORDER BY created_at DESC
");

if (!$menus || !$records) {
    die("Database error: " . e($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Food Surplus | Bella Vista Dining</title>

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

button {
    cursor: pointer;
    font-family: inherit;
}

/* SIDEBAR */
.admin-sidebar {
    position: fixed;
    inset: 0 auto 0 0;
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

.sidebar-links a,
.sidebar-logout a {
    display: block;
    color: #f5eee7;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 7px;
    font-size: 14px;
}

.sidebar-links a:hover,
.sidebar-links a.active,
.sidebar-logout a:hover {
    background: #8b684b;
}

.sidebar-logout {
    margin-top: auto;
    border-top: 1px solid #705b4b;
    padding-top: 15px;
}

/* MAIN */
.admin-main {
    margin-left: 230px;
    min-height: 100vh;
    padding: 35px;
}

.container {
    max-width: 1150px;
    margin: auto;
}

h1, h2, h3 {
    color: #4b3528;
}

.page-title {
    margin: 0 0 8px;
    font-size: 29px;
}

.subtitle {
    color: #82756a;
    margin: 0 0 28px;
    font-size: 14px;
}

.message {
    background: #e6f3e7;
    color: #315c35;
    padding: 13px 16px;
    border-radius: 7px;
    margin-bottom: 20px;
}

/* FORM */
.panel {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.panel h2 {
    font-size: 20px;
    margin: 0 0 8px;
}

.panel-description {
    color: #887b70;
    font-size: 13px;
    margin: 0 0 22px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 20px;
}

.field {
    margin-bottom: 14px;
}

.field.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ded5cb;
    border-radius: 6px;
    background: #fff;
    color: #493a32;
    font: 14px Arial, sans-serif;
}

textarea {
    min-height: 85px;
    resize: vertical;
}

input:focus,
select:focus,
textarea:focus {
    outline: none;
    border-color: #8b684b;
}

.primary-button {
    background: #684b35;
    color: white;
    border: 0;
    padding: 12px 20px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: bold;
}

.primary-button:hover {
    background: #4b3528;
}

/* RECORDS */
.records-heading {
    margin: 30px 0 16px;
    font-size: 21px;
}

.records-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.record {
    background: white;
    padding: 22px;
    border: 1px solid #e9e0d6;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
    min-width: 0;
}

.record h3 {
    margin: 0 0 15px;
    font-size: 18px;
}

.record p {
    color: #65594f;
    font-size: 13px;
    line-height: 1.6;
    margin: 8px 0;
    overflow-wrap: anywhere;
}

.record hr {
    border: 0;
    border-top: 1px solid #eee7df;
    margin: 18px 0;
}

.record h4 {
    color: #513729;
    margin: 0 0 15px;
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    background: #eee8df;
    color: #684b35;
}

.status.safe {
    background: #e5f1e5;
    color: #347143;
}

.status.unsafe,
.status.expired {
    background: #f8e5e2;
    color: #a33d32;
}

.status.pending {
    background: #fff1df;
    color: #80501c;
}

.empty {
    background: white;
    padding: 25px;
    border-radius: 9px;
    color: #82756a;
    grid-column: 1 / -1;
}

/* DELETE BUTTON */
.delete-button {
    width: 100%;
    margin-top: 10px;
    padding: 12px 20px;
    background: #a33d32;
    color: white;
    border: 0;
    border-radius: 6px;
    font-size: 13px;
    font-weight: bold;
}

.delete-button:hover {
    background: #842e26;
}

/* RESPONSIVE */
@media(max-width: 1000px) {
    .records-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 768px) {
    .admin-sidebar {
        width: 180px;
        padding: 15px 10px;
    }

    .admin-main {
        margin-left: 180px;
        padding: 22px 15px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .field.full {
        grid-column: auto;
    }
}

@media(max-width: 520px) {
    .admin-sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .sidebar-logout {
        margin-top: 15px;
    }

    .admin-main {
        margin-left: 0;
        padding: 20px 14px;
    }

    .panel {
        padding: 18px;
    }
}
</style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="container">

    <h1 class="page-title">Food Surplus Tracking</h1>
    <p class="subtitle">
        Record leftover food, assess its safety, and manage its allocation.
    </p>

    <?php if ($message): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <!-- ADD SURPLUS FORM -->
    <section class="panel">
        <h2>Record Food Surplus</h2>
        <p class="panel-description">
            Enter the details of leftover food after preparation.
        </p>

        <form method="POST">
            <div class="form-grid">

                <div class="field">
                    <label>Food Item Name</label>
                    <input type="text" name="item_name" maxlength="150" required>
                </div>

                <div class="field">
                    <label>Related Menu Item</label>
                    <select name="menu_item_id">
                        <option value="">Not linked to a menu item</option>

                        <?php while ($menu = $menus->fetch_assoc()): ?>
                            <option value="<?= (int)$menu['id'] ?>">
                                <?= e($menu['item_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Quantity</label>
                    <input type="number" name="quantity" min="1" required>
                </div>

                <div class="field">
                    <label>Preparation Date and Time</label>
                    <input type="datetime-local" name="preparation_time" required>
                </div>

                <div class="field">
                    <label>Safe Until</label>
                    <input type="datetime-local" name="safe_until">
                </div>

                <div class="field full">
                    <label>Notes</label>
                    <textarea name="notes" placeholder="Additional information..."></textarea>
                </div>

            </div>

            <button type="submit" name="add_surplus" class="primary-button">
                Record Surplus
            </button>
        </form>
    </section>

    <!-- SURPLUS RECORDS -->
    <h2 class="records-heading">Surplus Records</h2>

    <div class="records-grid">

        <?php if ($records->num_rows > 0): ?>

            <?php while ($item = $records->fetch_assoc()): ?>

                <?php
                $safety = $item['safety_status'];

                $statusClass = match ($safety) {
                    'Approved safe' => 'safe',
                    'Unsafe', 'Expired' => 'unsafe',
                    default => 'pending'
                };
                ?>

                <article class="record">

                    <h3><?= e($item['item_name']) ?></h3>

                    <p>
                        <strong>Quantity:</strong>
                        <?= (int)$item['quantity'] ?>
                    </p>

                    <p>
                        <strong>Prepared:</strong>
                        <?= e($item['preparation_time']) ?>
                    </p>

                    <p>
                        <strong>Safe Until:</strong>
                        <?= e($item['safe_until'] ?: 'Not specified') ?>
                    </p>

                    <p>
                        <strong>Safety:</strong>
                        <span class="status <?= $statusClass ?>">
                            <?= e($safety) ?>
                        </span>
                    </p>

                    <p>
                        <strong>Allocation:</strong>
                        <?= e($item['allocation']) ?>
                    </p>

                    <p>
                        <strong>Recipient:</strong>
                        <?= e($item['recipient'] ?: 'None') ?>
                    </p>

                    <p>
                        <strong>Notes:</strong>
                        <?= e($item['notes'] ?: 'None') ?>
                    </p>

                    <hr>

                    <h4>Update Record</h4>

                    <!-- UPDATE FORM -->
                    <form method="POST">
                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$item['id'] ?>"
                        >

                        <div class="field">
                            <label>Safety Assessment</label>

                            <select name="safety_status" required>
                                <?php foreach (
                                    ['Pending', 'Approved safe', 'Unsafe', 'Expired']
                                    as $option
                                ): ?>
                                    <option
                                        value="<?= e($option) ?>"
                                        <?= $safety === $option ? 'selected' : '' ?>
                                    >
                                        <?= e($option) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label>Food Allocation</label>

                            <select name="allocation" required>
                                <?php foreach (
                                    ['Available', 'Donation', 'Staff Meal', 'Disposed']
                                    as $option
                                ): ?>
                                    <option
                                        value="<?= e($option) ?>"
                                        <?= $item['allocation'] === $option ? 'selected' : '' ?>
                                    >
                                        <?= e($option) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label>Recipient</label>

                            <input
                                type="text"
                                name="recipient"
                                maxlength="150"
                                value="<?= e($item['recipient'] ?? '') ?>"
                                placeholder="Recipient or organization"
                            >
                        </div>

                        <button
                            type="submit"
                            name="update_surplus"
                            class="primary-button"
                        >
                            Update Record
                        </button>
                    </form>

                    <!-- DELETE FORM -->
                    <form
                        method="POST"
                        onsubmit="return confirm('Are you sure you want to permanently remove this surplus record? This action cannot be undone.');"
                    >
                        <input
                            type="hidden"
                            name="delete_id"
                            value="<?= (int)$item['id'] ?>"
                        >

                        <button
                            type="submit"
                            name="delete_surplus"
                            class="delete-button"
                        >
                            Remove Record
                        </button>
                    </form>

                </article>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty">
                No surplus records available yet.
            </div>

        <?php endif; ?>

    </div>

</div>
</main>

</body>
</html>
