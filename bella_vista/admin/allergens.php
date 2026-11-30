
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

// CSRF protection
if (empty($_SESSION['allergen_csrf'])) {
    $_SESSION['allergen_csrf'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = "";
$messageType = "success";

// Get allergens
$allergenQuery = $conn->query(
    "SELECT id, allergen_name FROM allergens ORDER BY allergen_name"
);

if (!$allergenQuery) {
    die("Allergen error: " . h($conn->error));
}

$allergenList = $allergenQuery->fetch_all(MYSQLI_ASSOC);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['allergen_csrf'], $_POST['csrf_token'])
    ) {
        die("Invalid request. Please refresh the page and try again.");
    }

    $action = $_POST['action'] ?? '';

    // ----------------------------------
    // 1. ADD NEW INGREDIENT
    // ----------------------------------
    if ($action === 'add_ingredient') {

        $ingredientName = trim($_POST['ingredient_name'] ?? '');
        $selectedAllergens = $_POST['allergens'] ?? [];

        if ($ingredientName === '') {
            $message = "Please enter an ingredient name.";
            $messageType = "error";
        } else {

            $check = $conn->prepare(
                "SELECT id FROM ingredients
                 WHERE LOWER(ingredient_name) = LOWER(?)
                 LIMIT 1"
            );

            $check->bind_param("s", $ingredientName);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existing) {
                $message = "This ingredient already exists. You can update its allergen information below.";
                $messageType = "error";
            } else {

                $conn->begin_transaction();

                try {
                    $stmt = $conn->prepare(
                        "INSERT INTO ingredients (ingredient_name)
                         VALUES (?)"
                    );

                    $stmt->bind_param("s", $ingredientName);
                    $stmt->execute();

                    $ingredientId = $conn->insert_id;
                    $stmt->close();

                    if (is_array($selectedAllergens)) {
                        $insertAllergen = $conn->prepare(
                            "INSERT INTO ingredient_allergens
                             (ingredient_id, allergen_id)
                             VALUES (?, ?)"
                        );

                        foreach ($selectedAllergens as $allergenId) {
                            $allergenId = (int)$allergenId;

                            if ($allergenId <= 0) {
                                continue;
                            }

                            $insertAllergen->bind_param(
                                "ii",
                                $ingredientId,
                                $allergenId
                            );

                            $insertAllergen->execute();
                        }

                        $insertAllergen->close();
                    }

                    $conn->commit();

                    $message = "Ingredient added successfully!";
                    $messageType = "success";

                } catch (Throwable $e) {
                    $conn->rollback();
                    $message = "Unable to add ingredient. Please check your database.";
                    $messageType = "error";
                }
            }
        }
    }

    // ----------------------------------
    // 2. UPDATE ALLERGENS OF AN INGREDIENT
    // ----------------------------------
    elseif ($action === 'save_ingredient_allergens') {

        $ingredientId = (int)($_POST['ingredient_id'] ?? 0);
        $selectedAllergens = $_POST['allergens'] ?? [];

        $check = $conn->prepare(
            "SELECT id FROM ingredients WHERE id = ?"
        );

        $check->bind_param("i", $ingredientId);
        $check->execute();
        $ingredientExists = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$ingredientExists) {
            $message = "Please select a valid ingredient.";
            $messageType = "error";
        } else {

            $conn->begin_transaction();

            try {
                $delete = $conn->prepare(
                    "DELETE FROM ingredient_allergens
                     WHERE ingredient_id = ?"
                );

                $delete->bind_param("i", $ingredientId);
                $delete->execute();
                $delete->close();

                if (is_array($selectedAllergens)) {

                    $insert = $conn->prepare(
                        "INSERT INTO ingredient_allergens
                         (ingredient_id, allergen_id)
                         VALUES (?, ?)"
                    );

                    foreach ($selectedAllergens as $allergenId) {
                        $allergenId = (int)$allergenId;

                        if ($allergenId <= 0) {
                            continue;
                        }

                        $insert->bind_param(
                            "ii",
                            $ingredientId,
                            $allergenId
                        );

                        $insert->execute();
                    }

                    $insert->close();
                }

                $conn->commit();

                $message = "Ingredient allergen information updated!";
                $messageType = "success";

            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Unable to update ingredient allergens.";
                $messageType = "error";
            }
        }
    }

    // ----------------------------------
    // 3. ASSIGN INGREDIENTS TO MENU ITEM
    // ----------------------------------
    elseif ($action === 'save_menu_ingredients') {

        $menuItemId = (int)($_POST['menu_item_id'] ?? 0);
        $selectedIngredients = $_POST['ingredients'] ?? [];

        $check = $conn->prepare(
            "SELECT id FROM menu_items WHERE id = ?"
        );

        $check->bind_param("i", $menuItemId);
        $check->execute();
        $menuItemExists = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$menuItemExists) {
            $message = "Please select a valid menu item.";
            $messageType = "error";
        } else {

            $conn->begin_transaction();

            try {
                // Remove previous ingredient assignments
                $delete = $conn->prepare(
                    "DELETE FROM menu_item_ingredients
                     WHERE menu_item_id = ?"
                );

                $delete->bind_param("i", $menuItemId);
                $delete->execute();
                $delete->close();

                // Save newly selected ingredients
                if (is_array($selectedIngredients)) {

                    $insert = $conn->prepare(
                        "INSERT INTO menu_item_ingredients
                         (menu_item_id, ingredient_id)
                         VALUES (?, ?)"
                    );

                    foreach ($selectedIngredients as $ingredientId) {
                        $ingredientId = (int)$ingredientId;

                        if ($ingredientId <= 0) {
                            continue;
                        }

                        $insert->bind_param(
                            "ii",
                            $menuItemId,
                            $ingredientId
                        );

                        $insert->execute();
                    }

                    $insert->close();
                }

                $conn->commit();

                $message = "Menu item ingredients saved successfully!";
                $messageType = "success";

            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Unable to save menu item ingredients.";
                $messageType = "error";
            }
        }
    }

    // Redirect to prevent accidental form resubmission
    $_SESSION['allergen_message'] = $message;
    $_SESSION['allergen_message_type'] = $messageType;

    $redirect = "allergen_detector.php";

    if (!empty($_POST['menu_item_id']) && $action === 'save_menu_ingredients') {
        $redirect .= "?menu_item_id=" . (int)$_POST['menu_item_id'];
    } elseif (!empty($_POST['ingredient_id']) && $action === 'save_ingredient_allergens') {
        $redirect .= "?ingredient_id=" . (int)$_POST['ingredient_id'];
    }

    header("Location: " . $redirect);
    exit;
}

// Retrieve saved message
if (isset($_SESSION['allergen_message'])) {
    $message = $_SESSION['allergen_message'];
    $messageType = $_SESSION['allergen_message_type'] ?? 'success';

    unset($_SESSION['allergen_message']);
    unset($_SESSION['allergen_message_type']);
}

// Get menu items
$menuItems = [];

$menuQuery = $conn->query(
    "SELECT id, item_name
     FROM menu_items
     ORDER BY item_name"
);

if ($menuQuery) {
    $menuItems = $menuQuery->fetch_all(MYSQLI_ASSOC);
}

// Get ingredients
$ingredients = [];

$ingredientQuery = $conn->query(
    "SELECT id, ingredient_name
     FROM ingredients
     ORDER BY ingredient_name"
);

if ($ingredientQuery) {
    $ingredients = $ingredientQuery->fetch_all(MYSQLI_ASSOC);
}

// Selected menu item
$selectedMenuItem = isset($_GET['menu_item_id'])
    ? (int)$_GET['menu_item_id']
    : 0;

// Selected ingredient
$selectedIngredient = isset($_GET['ingredient_id'])
    ? (int)$_GET['ingredient_id']
    : 0;

// Get currently assigned ingredients for selected menu item
$assignedIngredients = [];

if ($selectedMenuItem > 0) {
    $stmt = $conn->prepare(
        "SELECT ingredient_id
         FROM menu_item_ingredients
         WHERE menu_item_id = ?"
    );

    $stmt->bind_param("i", $selectedMenuItem);
    $stmt->execute();

    $assignedResult = $stmt->get_result();

    while ($row = $assignedResult->fetch_assoc()) {
        $assignedIngredients[] = (int)$row['ingredient_id'];
    }

    $stmt->close();
}

// Get currently assigned allergens for selected ingredient
$assignedAllergens = [];

if ($selectedIngredient > 0) {
    $stmt = $conn->prepare(
        "SELECT allergen_id
         FROM ingredient_allergens
         WHERE ingredient_id = ?"
    );

    $stmt->bind_param("i", $selectedIngredient);
    $stmt->execute();

    $allergenResult = $stmt->get_result();

    while ($row = $allergenResult->fetch_assoc()) {
        $assignedAllergens[] = (int)$row['allergen_id'];
    }

    $stmt->close();
}

// ----------------------------------
// ALLERGEN DETECTOR
// ----------------------------------
$selectedAllergen = isset($_GET['allergen_id'])
    ? (int)$_GET['allergen_id']
    : 0;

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

        $stmt = $conn->prepare(
            "SELECT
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
                m.id, m.item_name, m.price,
                m.is_available, c.category_name
             ORDER BY m.item_name"
        );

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Allergen Management | Bella Vista Dining</title>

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
            color: #493a32;
        }

        main.admin-main {
            display: block;
            margin-left: 230px;
            width: calc(100% - 230px);
            min-height: 100vh;
            padding: 35px;
            background: #f7f3ed;
        }

        .allergen-container {
            width: 100%;
            max-width: 1150px;
            margin: 0 auto;
        }

        h1, h2, h3 {
            color: #4b3528;
        }

        h1 {
            margin: 0 0 10px;
            font-size: 28px;
        }

        .page-description {
            color: #6b625b;
            margin-bottom: 25px;
        }

        .section-box {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        .section-box h2 {
            margin-top: 0;
            margin-bottom: 10px;
        }

        .section-description {
            color: #756b63;
            font-size: 14px;
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 8px;
        }

        input[type="text"],
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d8cec3;
            border-radius: 6px;
            background: white;
            margin-bottom: 17px;
            font-size: 14px;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #8b684b;
        }

        .allergen-options,
        .ingredient-options {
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
            font-size: 14px;
            font-weight: normal;
            margin: 0;
        }

        .option input {
            accent-color: #765238;
            width: 16px;
            height: 16px;
        }

        .allergen-button {
            background: #765238;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        .allergen-button:hover {
            background: #543923;
        }

        .message {
            padding: 14px 17px;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .message.success {
            background: #e6f3e7;
            color: #315c35;
        }

        .message.error {
            background: #fff0ed;
            color: #923c30;
        }

        .warning {
            background: #fff1df;
            color: #80501c;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .allergen-result {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 15px;
            border-left: 5px solid #a65b43;
            box-shadow: 0 3px 10px rgba(0,0,0,.06);
        }

        .allergen-result h3 {
            margin-top: 0;
        }

        .contains-warning {
            color: #a34d36;
            font-weight: bold;
        }

        .no-results {
            background: #e6f3e7;
            color: #315c35;
            padding: 18px;
            border-radius: 8px;
        }

        .availability {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .available {
            background: #e6f3e7;
            color: #315c35;
        }

        .unavailable {
            background: #fbe7e4;
            color: #923c30;
        }

        .helper-text {
            color: #81766e;
            font-size: 13px;
            margin-top: -8px;
            margin-bottom: 18px;
        }

        .divider {
            border: none;
            border-top: 1px solid #eee5dc;
            margin: 25px 0;
        }

        @media (max-width: 768px) {
            main.admin-main {
                margin-left: 180px;
                width: calc(100% - 180px);
                padding: 20px 12px;
            }

            .section-box {
                padding: 18px;
            }
        }

        @media (max-width: 520px) {
            main.admin-main {
                margin-left: 0;
                width: 100%;
            }
        }
    </style>
</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">
<div class="allergen-container">

    <h1>Allergen Management</h1>

    <p class="page-description">
        Manage ingredients, connect allergens to ingredients, and identify menu items that contain them.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?= h($messageType) ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <!-- ADD INGREDIENT -->
    <div class="section-box">
        <h2>1. Add a New Ingredient</h2>

        <p class="section-description">
            Register an ingredient and identify which allergens it contains.
        </p>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['allergen_csrf']) ?>">
            <input type="hidden" name="action" value="add_ingredient">

            <label for="ingredient_name">Ingredient Name</label>

            <input
                type="text"
                id="ingredient_name"
                name="ingredient_name"
                placeholder="Example: Peanut Butter"
                required
            >

            <label>Allergens Associated With This Ingredient</label>

            <p class="helper-text">
                Select all applicable allergens. You may leave them unchecked if the ingredient has no registered allergens.
            </p>

            <div class="allergen-options">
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

            <button type="submit" class="allergen-button">
                Add Ingredient
            </button>
        </form>
    </div>

    <!-- EDIT INGREDIENT ALLERGENS -->
    <div class="section-box">
        <h2>2. Manage Ingredient Allergens</h2>

        <p class="section-description">
            Select an existing ingredient and update the allergens associated with it.
        </p>

        <form method="GET">
            <label for="ingredient_id">Select Ingredient</label>

            <select name="ingredient_id" id="ingredient_id" required>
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

            <button type="submit" class="allergen-button">
                Load Ingredient
            </button>
        </form>

        <?php if ($selectedIngredient > 0): ?>

            <hr class="divider">

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['allergen_csrf']) ?>">
                <input type="hidden" name="action" value="save_ingredient_allergens">
                <input type="hidden" name="ingredient_id" value="<?= $selectedIngredient ?>">

                <label>Choose the allergens associated with this ingredient</label>

                <div class="allergen-options">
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

                <button type="submit" class="allergen-button">
                    Save Ingredient Allergens
                </button>
            </form>

        <?php endif; ?>
    </div>

    <!-- ASSIGN INGREDIENTS TO MENU ITEM -->
    <div class="section-box">
        <h2>3. Assign Ingredients to a Menu Item</h2>

        <p class="section-description">
            Select a menu item and check all the ingredients used to prepare it.
        </p>

        <form method="GET">
            <label for="menu_item_id">Select Menu Item</label>

            <select name="menu_item_id" id="menu_item_id" required>
                <option value="">Choose a menu item</option>

                <?php foreach ($menuItems as $menuItem): ?>
                    <option
                        value="<?= (int)$menuItem['id'] ?>"
                        <?= $selectedMenuItem === (int)$menuItem['id'] ? 'selected' : '' ?>
                    >
                        <?= h($menuItem['item_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="allergen-button">
                Load Menu Item
            </button>
        </form>

        <?php if ($selectedMenuItem > 0): ?>

            <hr class="divider">

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['allergen_csrf']) ?>">
                <input type="hidden" name="action" value="save_menu_ingredients">
                <input type="hidden" name="menu_item_id" value="<?= $selectedMenuItem ?>">

                <label>Ingredients Used in This Menu Item</label>

                <?php if (count($ingredients) > 0): ?>

                    <p class="helper-text">
                        Check every ingredient used in preparing this dish. Saving will replace its previous ingredient list.
                    </p>

                    <div class="ingredient-options">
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

                    <button type="submit" class="allergen-button">
                        Save Menu Item Ingredients
                    </button>

                <?php else: ?>

                    <p class="no-results">
                        No ingredients have been registered yet. Add ingredients in Section 1 first.
                    </p>

                <?php endif; ?>
            </form>

        <?php endif; ?>
    </div>

    <!-- ALLERGEN DETECTOR -->
    <div class="section-box">
        <h2>4. Detect Allergens in Menu Items</h2>

        <p class="section-description">
            Search for an allergen to find all menu items containing ingredients associated with it.
        </p>

        <form method="GET">
            <label for="allergen_id">Select an Allergen</label>

            <select name="allergen_id" id="allergen_id" required>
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

            <button type="submit" class="allergen-button">
                Detect Allergen
            </button>
        </form>

        <?php if ($selectedAllergen > 0 && $selectedName !== ""): ?>

            <hr class="divider">

            <h3>Results for: <?= h($selectedName) ?></h3>

            <div class="warning">
                <strong>Important:</strong>
                These results are based on registered ingredient information.
                They do not guarantee that other items are allergen-free or
                prevent cross-contact during food preparation. Customers
                should inform restaurant staff about their allergies.
            </div>

            <?php if ($results && $results->num_rows > 0): ?>

                <?php while ($item = $results->fetch_assoc()): ?>

                    <div class="allergen-result">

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
                                <span class="availability available">Available</span>
                            <?php else: ?>
                                <span class="availability unavailable">Out of Stock</span>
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

            <p class="no-results">Invalid allergen selection.</p>

        <?php endif; ?>

    </div>

</div>
</main>

</body>
</html>
