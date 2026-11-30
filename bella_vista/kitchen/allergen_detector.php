
<?php
require_once "../db.php";

if (!isset($_SESSION['staff_id']) || ($_SESSION['staff_role'] ?? '') !== 'kitchen') {
    header("Location: ../login.php");
    exit;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF token
if (empty($_SESSION['kitchen_allergen_token'])) {
    $_SESSION['kitchen_allergen_token'] = bin2hex(random_bytes(32));
}

$token = $_SESSION['kitchen_allergen_token'];

$message = "";
$messageType = "success";

// ----------------------------------
// LOAD ALLERGENS
// ----------------------------------
$allergenQuery = $conn->query("
    SELECT id, allergen_name
    FROM allergens
    ORDER BY allergen_name
");

if (!$allergenQuery) {
    die("Allergen loading error: " . h($conn->error));
}

$allergenList = $allergenQuery->fetch_all(MYSQLI_ASSOC);

// ----------------------------------
// HANDLE FORMS
// ----------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($token, $_POST['csrf_token'] ?? '')) {
        die("Invalid request. Please refresh the page.");
    }

    $action = $_POST['action'] ?? '';

    // ADD INGREDIENT
    if ($action === 'add_ingredient') {

        $ingredientName = trim($_POST['ingredient_name'] ?? '');
        $selectedAllergens = $_POST['allergens'] ?? [];

        if ($ingredientName === '') {
            $message = "Please enter an ingredient name.";
            $messageType = "error";
        } else {

            $check = $conn->prepare("
                SELECT id
                FROM ingredients
                WHERE LOWER(ingredient_name) = LOWER(?)
                LIMIT 1
            ");

            $check->bind_param("s", $ingredientName);
            $check->execute();

            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                $message = "This ingredient already exists.";
                $messageType = "error";
            } else {

                $conn->begin_transaction();

                try {
                    $stmt = $conn->prepare("
                        INSERT INTO ingredients (ingredient_name)
                        VALUES (?)
                    ");

                    $stmt->bind_param("s", $ingredientName);
                    $stmt->execute();

                    $ingredientId = $conn->insert_id;
                    $stmt->close();

                    if (is_array($selectedAllergens)) {

                        $insert = $conn->prepare("
                            INSERT INTO ingredient_allergens
                            (ingredient_id, allergen_id)
                            VALUES (?, ?)
                        ");

                        foreach ($selectedAllergens as $allergenId) {
                            $allergenId = (int)$allergenId;

                            if ($allergenId <= 0) {
                                continue;
                            }

                            $insert->bind_param("ii", $ingredientId, $allergenId);
                            $insert->execute();
                        }

                        $insert->close();
                    }

                    $conn->commit();

                    $message = "Ingredient added successfully!";

                } catch (Throwable $e) {
                    $conn->rollback();
                    $message = "Unable to add ingredient. Please check your database.";
                    $messageType = "error";
                }
            }
        }
    }

    // UPDATE INGREDIENT ALLERGENS
    elseif ($action === 'save_ingredient_allergens') {

        $ingredientId = (int)($_POST['ingredient_id'] ?? 0);
        $selectedAllergens = $_POST['allergens'] ?? [];

        $check = $conn->prepare("
            SELECT id FROM ingredients WHERE id = ?
        ");

        $check->bind_param("i", $ingredientId);
        $check->execute();

        $exists = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$exists) {
            $message = "Invalid ingredient.";
            $messageType = "error";
        } else {

            $conn->begin_transaction();

            try {
                $delete = $conn->prepare("
                    DELETE FROM ingredient_allergens
                    WHERE ingredient_id = ?
                ");

                $delete->bind_param("i", $ingredientId);
                $delete->execute();
                $delete->close();

                if (is_array($selectedAllergens)) {

                    $insert = $conn->prepare("
                        INSERT INTO ingredient_allergens
                        (ingredient_id, allergen_id)
                        VALUES (?, ?)
                    ");

                    foreach ($selectedAllergens as $allergenId) {
                        $allergenId = (int)$allergenId;

                        if ($allergenId <= 0) {
                            continue;
                        }

                        $insert->bind_param("ii", $ingredientId, $allergenId);
                        $insert->execute();
                    }

                    $insert->close();
                }

                $conn->commit();

                $message = "Ingredient allergen information updated!";

            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Unable to update ingredient allergens.";
                $messageType = "error";
            }
        }
    }

    // ASSIGN INGREDIENTS TO MENU ITEM
    elseif ($action === 'save_menu_ingredients') {

        $menuItemId = (int)($_POST['menu_item_id'] ?? 0);
        $selectedIngredients = $_POST['ingredients'] ?? [];

        $check = $conn->prepare("
            SELECT id FROM menu_items WHERE id = ?
        ");

        $check->bind_param("i", $menuItemId);
        $check->execute();

        $exists = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$exists) {
            $message = "Invalid menu item.";
            $messageType = "error";
        } else {

            $conn->begin_transaction();

            try {
                $delete = $conn->prepare("
                    DELETE FROM menu_item_ingredients
                    WHERE menu_item_id = ?
                ");

                $delete->bind_param("i", $menuItemId);
                $delete->execute();
                $delete->close();

                if (is_array($selectedIngredients)) {

                    $insert = $conn->prepare("
                        INSERT INTO menu_item_ingredients
                        (menu_item_id, ingredient_id)
                        VALUES (?, ?)
                    ");

                    foreach ($selectedIngredients as $ingredientId) {
                        $ingredientId = (int)$ingredientId;

                        if ($ingredientId <= 0) {
                            continue;
                        }

                        $insert->bind_param("ii", $menuItemId, $ingredientId);
                        $insert->execute();
                    }

                    $insert->close();
                }

                $conn->commit();

                $message = "Menu item ingredients saved successfully!";

            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Unable to save menu item ingredients.";
                $messageType = "error";
            }
        }
    }

    $_SESSION['kitchen_allergen_message'] = $message;
    $_SESSION['kitchen_allergen_message_type'] = $messageType;

    $redirect = "allergen_detector.php";

    if ($action === 'save_menu_ingredients' && !empty($_POST['menu_item_id'])) {
        $redirect .= "?menu_item_id=" . (int)$_POST['menu_item_id'];
    } elseif ($action === 'save_ingredient_allergens' && !empty($_POST['ingredient_id'])) {
        $redirect .= "?ingredient_id=" . (int)$_POST['ingredient_id'];
    }

    header("Location: " . $redirect);
    exit;
}

// ----------------------------------
// DISPLAY FORM MESSAGES
// ----------------------------------
if (isset($_SESSION['kitchen_allergen_message'])) {
    $message = $_SESSION['kitchen_allergen_message'];
    $messageType = $_SESSION['kitchen_allergen_message_type'] ?? 'success';

    unset($_SESSION['kitchen_allergen_message']);
    unset($_SESSION['kitchen_allergen_message_type']);
}

// ----------------------------------
// LOAD MENU ITEMS AND INGREDIENTS
// ----------------------------------
$menuItems = [];
$menuQuery = $conn->query("
    SELECT id, item_name
    FROM menu_items
    ORDER BY item_name
");

if ($menuQuery) {
    $menuItems = $menuQuery->fetch_all(MYSQLI_ASSOC);
}

$ingredients = [];
$ingredientQuery = $conn->query("
    SELECT id, ingredient_name
    FROM ingredients
    ORDER BY ingredient_name
");

if ($ingredientQuery) {
    $ingredients = $ingredientQuery->fetch_all(MYSQLI_ASSOC);
}

// ----------------------------------
// SELECTED MENU ITEM
// ----------------------------------
$selectedMenuItem = (int)($_GET['menu_item_id'] ?? 0);
$assignedIngredients = [];

if ($selectedMenuItem > 0) {

    $stmt = $conn->prepare("
        SELECT ingredient_id
        FROM menu_item_ingredients
        WHERE menu_item_id = ?
    ");

    $stmt->bind_param("i", $selectedMenuItem);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $assignedIngredients[] = (int)$row['ingredient_id'];
    }

    $stmt->close();
}

// ----------------------------------
// SELECTED INGREDIENT
// ----------------------------------
$selectedIngredient = (int)($_GET['ingredient_id'] ?? 0);
$assignedAllergens = [];

if ($selectedIngredient > 0) {

    $stmt = $conn->prepare("
        SELECT allergen_id
        FROM ingredient_allergens
        WHERE ingredient_id = ?
    ");

    $stmt->bind_param("i", $selectedIngredient);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $assignedAllergens[] = (int)$row['allergen_id'];
    }

    $stmt->close();
}

// ----------------------------------
// ALLERGEN DETECTOR
// ----------------------------------
$selectedAllergen = (int)($_GET['allergen_id'] ?? 0);
$selectedName = "";
$results = null;

if ($selectedAllergen > 0) {

    foreach ($allergenList as $allergen) {
        if ((int)$allergen['id'] === $selectedAllergen) {
            $selectedName = $allergen['allergen_name'];
            break;
        }
    }

    if ($selectedName !== "") {

        $stmt = $conn->prepare("
            SELECT
                m.id,
                m.item_name,
                m.price,
                m.is_available,
                c.category_name,
                GROUP_CONCAT(
                    DISTINCT i.ingredient_name
                    ORDER BY i.ingredient_name
                    SEPARATOR ', '
                ) AS ingredients
            FROM menu_items m
            LEFT JOIN categories c
                ON m.category_id = c.id
            LEFT JOIN menu_item_ingredients mi
                ON m.id = mi.menu_item_id
            LEFT JOIN ingredients i
                ON mi.ingredient_id = i.id
            WHERE m.id IN (
                SELECT DISTINCT mi2.menu_item_id
                FROM menu_item_ingredients mi2
                INNER JOIN ingredient_allergens ia
                    ON mi2.ingredient_id = ia.ingredient_id
                WHERE ia.allergen_id = ?
            )
            GROUP BY
                m.id,
                m.item_name,
                m.price,
                m.is_available,
                c.category_name
            ORDER BY m.item_name
        ");

        $stmt->bind_param("i", $selectedAllergen);
        $stmt->execute();

        $results = $stmt->get_result();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Allergen Management | Bella Vista Dining</title>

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
}

.sidebar-logout button:hover {
    background: #8b684b;
}

/* MAIN */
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

.section-box {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 22px;
    border: 1px solid #e8dfd3;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.section-box h2 {
    color: #513729;
    margin: 0 0 10px;
    font-size: 21px;
}

.section-description {
    color: #88786c;
    font-size: 13px;
    margin-bottom: 20px;
    line-height: 1.6;
}

label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: bold;
}

input[type="text"],
select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8cec3;
    border-radius: 6px;
    margin-bottom: 17px;
    background: white;
    font-size: 14px;
}

input:focus,
select:focus {
    outline: none;
    border-color: #8b684b;
}

.option-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 10px;
    margin: 12px 0 20px;
}

.option {
    display: flex;
    align-items: center;
    gap: 9px;
    background: #faf8f5;
    border: 1px solid #e8dfd5;
    border-radius: 7px;
    padding: 11px;
    font-size: 13px;
    font-weight: normal;
    margin: 0;
}

.option input {
    accent-color: #765238;
    width: 16px;
    height: 16px;
}

.helper-text {
    color: #88786c;
    font-size: 12px;
    line-height: 1.5;
}

.action-button {
    background: #765238;
    color: white;
    border: none;
    padding: 12px 22px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: bold;
}

.action-button:hover {
    background: #543923;
}

.message {
    padding: 13px 16px;
    margin-bottom: 20px;
    border-radius: 7px;
    font-size: 14px;
}

.message.success {
    background: #e7f2e5;
    color: #315c35;
}

.message.error {
    background: #f8e5e2;
    color: #a33d32;
}

.divider {
    border: none;
    border-top: 1px solid #eee5dc;
    margin: 24px 0;
}

.warning {
    background: #fff1df;
    color: #80501c;
    padding: 15px;
    border-radius: 8px;
    margin: 18px 0;
    font-size: 13px;
    line-height: 1.6;
}

.result-card {
    background: white;
    border: 1px solid #e8dfd3;
    border-left: 5px solid #a65b43;
    padding: 20px;
    border-radius: 9px;
    margin-bottom: 14px;
}

.result-card h3 {
    color: #704b32;
    margin: 0 0 12px;
}

.result-card p {
    font-size: 13px;
    line-height: 1.6;
}

.contains-warning {
    color: #a34d36;
    font-weight: bold;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.available {
    background: #e5f1e5;
    color: #347143;
}

.unavailable {
    background: #f8e5e2;
    color: #a33d32;
}

.no-results {
    background: #e7f2e5;
    color: #315c35;
    padding: 17px;
    border-radius: 8px;
    font-size: 14px;
}

/* LOGOUT MODAL */
.logout-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.55);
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
    box-shadow: 0 10px 35px rgba(0,0,0,.2);
    animation: modalAppear .2s ease;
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
@media(max-width: 768px) {
    .sidebar {
        width: 180px;
        padding: 15px 10px;
    }

    .main {
        margin-left: 180px;
        padding: 20px 15px;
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
        <a href="allergen_detector.php" class="active">Allergen Management</a>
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
        <h1>Allergen Management</h1>
        <p>Manage ingredients and identify allergens in menu items.</p>
    </div>

    <?php if ($message): ?>
        <div class="message <?= h($messageType) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <!-- ADD INGREDIENT -->
    <section class="section-box">

        <h2>1. Add a New Ingredient</h2>

        <p class="section-description">
            Register an ingredient and identify the allergens associated with it.
        </p>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
            <input type="hidden" name="action" value="add_ingredient">

            <label>Ingredient Name</label>

            <input
                type="text"
                name="ingredient_name"
                placeholder="Example: Peanut Butter"
                required
            >

            <label>Associated Allergens</label>

            <div class="option-grid">
                <?php foreach ($allergenList as $allergen): ?>
                    <label class="option">
                        <input
                            type="checkbox"
                            name="allergens[]"
                            value="<?= (int)$allergen['id'] ?>"
                        >
                        <?= h($allergen['allergen_name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>

            <button type="submit" class="action-button">
                Add Ingredient
            </button>

        </form>

    </section>

    <!-- EDIT INGREDIENT ALLERGENS -->
    <section class="section-box">

        <h2>2. Manage Ingredient Allergens</h2>

        <p class="section-description">
            Update the allergens associated with an existing ingredient.
        </p>

        <form method="GET">

            <label>Select Ingredient</label>

            <select name="ingredient_id" required>
                <option value="">Choose an ingredient</option>

                <?php foreach ($ingredients as $ingredient): ?>
                    <option
                        value="<?= (int)$ingredient['id'] ?>"
                        <?= $selectedIngredient === (int)$ingredient['id'] ? 'selected' : '' ?>
                    >
                        <?= h($ingredient['ingredient_name']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="action-button">
                Load Ingredient
            </button>

        </form>

        <?php if ($selectedIngredient > 0): ?>

            <hr class="divider">

            <form method="POST">

                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                <input type="hidden" name="action" value="save_ingredient_allergens">
                <input type="hidden" name="ingredient_id" value="<?= $selectedIngredient ?>">

                <label>Select the associated allergens</label>

                <div class="option-grid">
                    <?php foreach ($allergenList as $allergen): ?>
                        <label class="option">
                            <input
                                type="checkbox"
                                name="allergens[]"
                                value="<?= (int)$allergen['id'] ?>"
                                <?= in_array((int)$allergen['id'], $assignedAllergens, true) ? 'checked' : '' ?>
                            >
                            <?= h($allergen['allergen_name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="action-button">
                    Save Ingredient Allergens
                </button>

            </form>

        <?php endif; ?>

    </section>

    <!-- ASSIGN INGREDIENTS -->
    <section class="section-box">

        <h2>3. Assign Ingredients to a Menu Item</h2>

        <p class="section-description">
            Choose a menu item and select all ingredients used to prepare it.
        </p>

        <form method="GET">

            <label>Select Menu Item</label>

            <select name="menu_item_id" required>
                <option value="">Choose a menu item</option>

                <?php foreach ($menuItems as $item): ?>
                    <option
                        value="<?= (int)$item['id'] ?>"
                        <?= $selectedMenuItem === (int)$item['id'] ? 'selected' : '' ?>
                    >
                        <?= h($item['item_name']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="action-button">
                Load Menu Item
            </button>

        </form>

        <?php if ($selectedMenuItem > 0): ?>

            <hr class="divider">

            <form method="POST">

                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                <input type="hidden" name="action" value="save_menu_ingredients">
                <input type="hidden" name="menu_item_id" value="<?= $selectedMenuItem ?>">

                <label>Ingredients Used</label>

                <?php if (count($ingredients) > 0): ?>

                    <div class="option-grid">
                        <?php foreach ($ingredients as $ingredient): ?>
                            <label class="option">
                                <input
                                    type="checkbox"
                                    name="ingredients[]"
                                    value="<?= (int)$ingredient['id'] ?>"
                                    <?= in_array((int)$ingredient['id'], $assignedIngredients, true) ? 'checked' : '' ?>
                                >
                                <?= h($ingredient['ingredient_name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <p class="helper-text">
                        Saving replaces the previous ingredient list for this menu item.
                    </p>

                    <button type="submit" class="action-button">
                        Save Menu Item Ingredients
                    </button>

                <?php else: ?>

                    <div class="no-results">
                        No ingredients registered yet. Add ingredients in Section 1 first.
                    </div>

                <?php endif; ?>

            </form>

        <?php endif; ?>

    </section>

    <!-- ALLERGEN DETECTOR -->
    <section class="section-box">

        <h2>4. Detect Allergens in Menu Items</h2>

        <p class="section-description">
            Search for an allergen to identify menu items containing it.
        </p>

        <form method="GET">

            <label>Select Allergen</label>

            <select name="allergen_id" required>
                <option value="">Choose an allergen</option>

                <?php foreach ($allergenList as $allergen): ?>
                    <option
                        value="<?= (int)$allergen['id'] ?>"
                        <?= $selectedAllergen === (int)$allergen['id'] ? 'selected' : '' ?>
                    >
                        <?= h($allergen['allergen_name']) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="action-button">
                Detect Allergen
            </button>

        </form>

        <?php if ($selectedAllergen > 0 && $selectedName !== ""): ?>

            <hr class="divider">

            <h3>Results for: <?= h($selectedName) ?></h3>

            <div class="warning">
                <strong>Important:</strong>
                Results are based on registered ingredient information.
                They do not guarantee that other items are allergen-free or
                prevent cross-contact during food preparation. Always verify
                ingredients and preparation procedures before serving.
            </div>

            <?php if ($results && $results->num_rows > 0): ?>

                <?php while ($item = $results->fetch_assoc()): ?>

                    <div class="result-card">

                        <h3><?= h($item['item_name']) ?></h3>

                        <p>
                            <strong>Category:</strong>
                            <?= h($item['category_name'] ?? 'Uncategorized') ?>
                        </p>

                        <p>
                            <strong>Price:</strong>
                            ₱<?= number_format((float)$item['price'], 2) ?>
                        </p>

                        <p>
                            <strong>Ingredients:</strong>
                            <?= h($item['ingredients'] ?? 'No ingredients recorded') ?>
                        </p>

                        <p>
                            <strong>Availability:</strong>

                            <?php if ((int)$item['is_available'] === 1): ?>
                                <span class="status available">AVAILABLE</span>
                            <?php else: ?>
                                <span class="status unavailable">OUT OF STOCK</span>
                            <?php endif; ?>
                        </p>

                        <p class="contains-warning">
                            Contains registered allergen: <?= h($selectedName) ?>
                        </p>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="no-results">
                    No menu items are currently recorded as containing this allergen.
                </div>

            <?php endif; ?>

        <?php elseif ($selectedAllergen > 0): ?>

            <div class="no-results">
                Invalid allergen selection.
            </div>

        <?php endif; ?>

    </section>

</main>

<!-- LOGOUT MODAL -->
<div class="logout-overlay" id="logoutModal">

    <div class="logout-modal">

        <div class="logout-icon">↪</div>

        <h2>Are You Sure You Want to Log Out?</h2>

        <p>
            You will need to log in again to access your
            Bella Vista Dining account.
        </p>

        <div class="logout-actions">

            <button
                type="button"
                class="cancel-logout"
                onclick="closeLogoutModal()"
            >
                Cancel
            </button>

            <form action="../logout.php" method="POST" style="flex:1;">
                <button
                    type="submit"
                    name="confirm_logout"
                    value="1"
                    class="confirm-logout"
                >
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
