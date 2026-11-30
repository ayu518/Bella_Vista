
<?php
require_once "db.php";

$name = "Kitchen Staff";
$email = "kitchen@bellavista.com";
$password = password_hash("Kitchen123!", PASSWORD_DEFAULT);
$role = "kitchen";

$check = $conn->prepare("SELECT id FROM users WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {
    echo "Kitchen account already exists!";
} else {
    $stmt = $conn->prepare(
        "INSERT INTO users (full_name, email, password, role)
         VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param("ssss", $name, $email, $password, $role);

    if ($stmt->execute()) {
        echo "Kitchen account created successfully!";
    } else {
        echo "Error: " . $stmt->error;
    }
}
?>
