
<?php
require_once "../db.php";

if (
    !isset($_SESSION['staff_id']) ||
    !isset($_SESSION['staff_role']) ||
    !in_array($_SESSION['staff_role'], ['admin', 'manager'], true)
) {
    header("Location: ../login.php");
    exit;
}

$message = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$foodImages = [
    'crispy pata' => 'https://www.foxyfolksy.com/wp-content/uploads/2019/12/crispy-pata-640-500x500.jpg',
    'beef kare-kare' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/beef_kare-kare.jpg',
    'grilled salmon' => 'https://cdn.prod.website-files.com/697085dbdcc21b73dfd7abcf/69d7502adcd4f3ad36db56d1_grilling%20av%20fisk%20laks%20filet.png',
    'caesar salad' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/recipe_pics_v2/medium/easy_mostly_traditional_caesar_salad.jpg',
    'sinigang na hipon' => 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/food_pics_v2/medium/shrimp_sinigang.jpg',
    'mushroom soup' => 'https://itsonly.recipes/images/recipeimages/velvety-thyme-mushroom-soup.webp',
    'halo-halo cheesecake' => 'https://nolisoli.ph/wp-content/uploads/2020/09/118864591_119280789900498_967849344868413172_n.jpg',
    'fresh fruit shakes' => 'https://nebula.wsimg.com/2a71252e74586175c77a4fd781585e3b?AccessKeyId=8ED8CF7A975A528D273F&alloworigin=1&disposition=0',
    'iced teas' => 'https://s3.amazonaws.com/grocery-project/product_images/iced-tea-1493481-1.jpeg'
];

// ADD ITEM
if (isset($_POST['add_item'])) {

    $name = trim($_POST['item_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $productionCost = (float)($_POST['production_cost'] ?? 0);
    $image = trim($_POST['image'] ?? '');

    if ($image === '') {
        $image = $foodImages[strtolower($name)] ?? '';
    }

    if ($name === '' || $category <= 0 || $price <= 0 || $productionCost < 0) {

        $message = "Please complete all required fields correctly.";

    } else {

        $stmt = $conn->prepare(
            "INSERT INTO menu_items
            (item_name, description, category_id, price, production_cost, image, is_available, is_deleted)
            VALUES (?, ?, ?, ?, ?, ?, 1, 0)"
        );

        $stmt->bind_param("ssidds", $name, $description, $category, $price, $productionCost, $image);

        $message = $stmt->execute()
            ? "Menu item added successfully!"
            : "Error adding menu item: " . $stmt->error;

        $stmt->close();
    }
}

// UPDATE ITEM
if (isset($_POST['edit_item'])) {

    $id = (int)($_POST['item_id'] ?? 0);
    $name = trim($_POST['item_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $productionCost = (float)($_POST['production_cost'] ?? 0);
    $image = trim($_POST['image'] ?? '');
    $available = (int)($_POST['is_available'] ?? 0);

    if ($image === '') {
        $image = $foodImages[strtolower($name)] ?? '';
    }

    if (
        $id <= 0 ||
        $name === '' ||
        $category <= 0 ||
        $price <= 0 ||
        $productionCost < 0 ||
        !in_array($available, [0, 1], true)
    ) {

        $message = "Please complete all fields correctly.";

    } else {

        $stmt = $conn->prepare(
            "UPDATE menu_items
             SET item_name = ?,
                 description = ?,
                 category_id = ?,
                 price = ?,
                 production_cost = ?,
                 image = ?,
                 is_available = ?
             WHERE id = ? AND is_deleted = 0"
        );

        $stmt->bind_param(
            "ssiddsii",
            $name,
            $description,
            $category,
            $price,
            $productionCost,
            $image,
            $available,
            $id
        );

        $message = $stmt->execute()
            ? "Menu item updated successfully!"
            : "Error updating menu item: " . $stmt->error;

        $stmt->close();
    }
}

// REMOVE ITEM FROM MENU (SOFT DELETE)
if (isset($_POST['remove_item'])) {

    $id = (int)($_POST['item_id'] ?? 0);

    if ($id <= 0) {

        $message = "Invalid menu item.";

    } else {

        $stmt = $conn->prepare(
            "UPDATE menu_items
             SET is_deleted = 1
             WHERE id = ? AND is_deleted = 0"
        );

        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {

            $message = $stmt->affected_rows > 0
                ? "Menu item removed from the customer menu successfully!"
                : "Menu item was not found or has already been removed.";

        } else {

            $message = "Unable to remove menu item.";
        }

        $stmt->close();
    }
}

// CATEGORIES
$categoryResult = $conn->query(
    "SELECT id, category_name
     FROM categories
     ORDER BY category_name"
);

if (!$categoryResult) {
    die("Category error: " . e($conn->error));
}

$categories = $categoryResult->fetch_all(MYSQLI_ASSOC);

// ACTIVE MENU ITEMS ONLY
$menuResult = $conn->query(
    "SELECT m.*, c.category_name
     FROM menu_items m
     LEFT JOIN categories c ON m.category_id = c.id
     WHERE m.is_deleted = 0
     ORDER BY c.category_name, m.item_name"
);

if (!$menuResult) {
    die("Menu error: " . e($conn->error));
}

$items = $menuResult->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Menu Management | Bella Vista Dining</title>

<link rel="stylesheet" href="../assets/style.css">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f3ed;
    color: #493a32;
    font-family: Arial, sans-serif;
}

.admin-main {
    margin-left: 230px;
    width: calc(100% - 230px);
    min-height: 100vh;
    padding: 30px;
}

.menu-container {
    max-width: 1250px;
    margin: auto;
}

.page-heading {
    margin-bottom: 25px;
}

.page-heading h1 {
    margin: 0 0 6px;
    color: #513729;
    font: normal 30px Georgia, serif;
}

.page-heading p {
    margin: 0;
    color: #89796d;
    font-size: 13px;
}

.message {
    padding: 13px 16px;
    margin-bottom: 20px;
    background: #eaf3e7;
    border: 1px solid #d2e3ca;
    border-radius: 7px;
    color: #42633a;
    font-size: 13px;
}

.panel {
    padding: 23px;
    margin-bottom: 28px;
    background: #fff;
    border: 1px solid #eee5da;
    border-radius: 10px;
    box-shadow: 0 3px 10px rgba(60,40,20,.04);
}

.panel h2,
.section-title {
    margin: 0 0 18px;
    color: #513729;
    font: normal 22px Georgia, serif;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 18px;
}

.form-group {
    min-width: 0;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    margin-bottom: 6px;
    color: #665346;
    font-size: 12px;
    font-weight: bold;
}

input,
select,
textarea {
    width: 100%;
    padding: 10px 11px;
    border: 1px solid #ded4c9;
    border-radius: 5px;
    background: white;
    color: #493a32;
    font: 13px Arial, sans-serif;
}

textarea {
    resize: vertical;
}

input:focus,
select:focus,
textarea:focus {
    outline: none;
    border-color: #9b795b;
}

.button {
    padding: 10px 16px;
    border: 0;
    border-radius: 5px;
    background: #78543a;
    color: white;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.button:hover {
    background: #513729;
}

.menu-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.menu-card {
    min-width: 0;
    overflow: hidden;
    background: white;
    border: 1px solid #eee5da;
    border-radius: 9px;
    box-shadow: 0 3px 10px rgba(60,40,20,.04);
}

.card-top {
    display: grid;
    grid-template-columns: 125px minmax(0, 1fr);
    gap: 16px;
    padding: 16px;
    border-bottom: 1px solid #eee5da;
}

.card-top img {
    width: 125px;
    height: 115px;
    object-fit: cover;
    border-radius: 6px;
    background: #f7f3ed;
}

.card-info h3 {
    margin: 3px 0 8px;
    color: #513729;
    font: normal 19px Georgia, serif;
}

.card-info p {
    margin: 0 0 9px;
    color: #89796d;
    font-size: 12px;
}

.price {
    color: #896447;
    font-size: 14px;
    font-weight: bold;
}

.cost-display {
    margin: 6px 0 0;
    color: #89796d;
    font-size: 12px;
}

.status {
    display: inline-block;
    margin-top: 8px;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.available {
    background: #eaf3e7;
    color: #42633a;
}

.out-stock {
    background: #fbe8e6;
    color: #a33d32;
}

.edit-form {
    padding: 17px;
}

.edit-form .form-group {
    margin-bottom: 12px;
}

.remove-form {
    padding: 0 17px 17px;
}

.remove-button {
    width: 100%;
    padding: 10px 16px;
    border: 1px solid #d9aaa5;
    border-radius: 5px;
    background: #fff2f0;
    color: #a33d32;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.remove-button:hover {
    background: #a33d32;
    color: white;
}

.empty-state {
    padding: 35px;
    background: white;
    border: 1px solid #eee5da;
    border-radius: 8px;
    color: #89796d;
    text-align: center;
}

@media(max-width: 1050px) {
    .menu-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 768px) {
    .admin-main {
        margin-left: 180px;
        width: calc(100% - 180px);
        padding: 20px 12px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }
}

@media(max-width: 520px) {
    .card-top {
        grid-template-columns: 95px minmax(0, 1fr);
    }

    .card-top img {
        width: 95px;
        height: 100px;
    }

    .panel {
        padding: 16px;
    }
}

</style>

</head>

<body>

<?php include "sidebar.php"; ?>

<main class="admin-main">

<div class="menu-container">

    <div class="page-heading">
        <h1>Menu Management</h1>
        <p>Add menu items, update prices, and manage item availability.</p>
    </div>

    <?php if ($message): ?>
        <div class="message">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <!-- ADD NEW MENU ITEM -->
    <section class="panel">

        <h2>Add New Menu Item</h2>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Food Name</label>

                    <input
                        type="text"
                        name="item_name"
                        placeholder="Example: Crispy Pata"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Category</label>

                    <select name="category_id" required>

                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>

                            <option value="<?= (int)$category['id'] ?>">
                                <?= e($category['category_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group full">
                    <label>Description</label>

                    <textarea
                        name="description"
                        rows="2"
                        placeholder="Describe the menu item"
                    ></textarea>
                </div>

                <div class="form-group">
                    <label>Selling Price (₱)</label>

                    <input
                        type="number"
                        name="price"
                        min="1"
                        step="0.01"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Production Cost (₱)</label>

                    <input
                        type="number"
                        name="production_cost"
                        min="0"
                        step="0.01"
                        value="0.00"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Image URL</label>

                    <input
                        type="url"
                        name="image"
                        placeholder="Paste an image URL"
                    >
                </div>

            </div>

            <button type="submit" name="add_item" class="button">
                Add Menu Item
            </button>

        </form>

    </section>

    <h2 class="section-title">Existing Menu Items</h2>

    <?php if ($items): ?>

        <div class="menu-grid">

            <?php foreach ($items as $item): ?>

                <?php
                $key = strtolower(trim($item['item_name']));

                $image = !empty($item['image'])
                    ? $item['image']
                    : ($foodImages[$key] ?? 'https://placehold.co/400x300/f7f3ed/78543a?text=No+Image');
                ?>

                <article class="menu-card">

                    <div class="card-top">

                        <img
                            src="<?= e($image) ?>"
                            alt="<?= e($item['item_name']) ?>"
                        >

                        <div class="card-info">

                            <h3><?= e($item['item_name']) ?></h3>

                            <p>
                                <?= e($item['category_name'] ?? 'Uncategorized') ?>
                            </p>

                            <div class="price">
                                Selling Price: ₱<?= number_format((float)$item['price'], 2) ?>
                            </div>

                            <p class="cost-display">
                                Production Cost: ₱<?= number_format((float)$item['production_cost'], 2) ?>
                            </p>

                            <span class="status <?= $item['is_available'] ? 'available' : 'out-stock' ?>">
                                <?= $item['is_available'] ? 'Available' : 'Out of Stock' ?>
                            </span>

                        </div>

                    </div>

                    <!-- EDIT MENU ITEM -->
                    <form method="POST" class="edit-form">

                        <input
                            type="hidden"
                            name="item_id"
                            value="<?= (int)$item['id'] ?>"
                        >

                        <div class="form-group">
                            <label>Food Name</label>

                            <input
                                type="text"
                                name="item_name"
                                value="<?= e($item['item_name']) ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label>Description</label>

                            <textarea
                                name="description"
                                rows="2"
                            ><?= e($item['description'] ?? '') ?></textarea>
                        </div>

                        <div class="form-grid">

                            <div class="form-group">
                                <label>Category</label>

                                <select name="category_id" required>

                                    <?php foreach ($categories as $category): ?>

                                        <option
                                            value="<?= (int)$category['id'] ?>"
                                            <?= $item['category_id'] == $category['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($category['category_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="form-group">
                                <label>Selling Price (₱)</label>

                                <input
                                    type="number"
                                    name="price"
                                    min="0.01"
                                    step="0.01"
                                    value="<?= e($item['price']) ?>"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label>Production Cost (₱)</label>

                                <input
                                    type="number"
                                    name="production_cost"
                                    min="0"
                                    step="0.01"
                                    value="<?= e($item['production_cost']) ?>"
                                    required
                                >
                            </div>

                        </div>

                        <div class="form-group">
                            <label>Image URL</label>

                            <input
                                type="url"
                                name="image"
                                value="<?= e($item['image'] ?? '') ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>Item Availability</label>

                            <select name="is_available">

                                <option
                                    value="1"
                                    <?= $item['is_available'] ? 'selected' : '' ?>
                                >
                                    Available
                                </option>

                                <option
                                    value="0"
                                    <?= !$item['is_available'] ? 'selected' : '' ?>
                                >
                                    Out of Stock
                                </option>

                            </select>
                        </div>

                        <button
                            type="submit"
                            name="edit_item"
                            class="button"
                        >
                            Save Changes
                        </button>

                    </form>

                    <!-- REMOVE FROM MENU -->
                    <form
                        method="POST"
                        class="remove-form"
                        onsubmit="return confirm('Are you sure you want to remove this item from the customer menu? Existing orders will be preserved.');"
                    >

                        <input
                            type="hidden"
                            name="item_id"
                            value="<?= (int)$item['id'] ?>"
                        >

                        <button
                            type="submit"
                            name="remove_item"
                            class="remove-button"
                        >
                            Remove from Menu
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-state">
            No menu items have been added yet.
        </div>

    <?php endif; ?>

</div>

</main>

</body>
</html>
