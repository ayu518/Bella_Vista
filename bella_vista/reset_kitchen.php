
<?php
require_once "db.php";

$name = "Kitchen Staff";
$email = "kitchen@bellavista.com";
$password = password_hash("Kitchen123!", PASSWORD_DEFAULT);
$role = "kitchen";

// Check if kitchen account already exists
$check = $conn->prepare(
    "SELECT id FROM users WHERE email = ?"
);
$check->bind_param("s", $email);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {

    // Update existing account
    $stmt = $conn->prepare(
        "UPDATE users SET password = ?, role = 'kitchen'
         WHERE email = ?"
    );
    $stmt->bind_param("ss", $password, $email);

} else {

    // Create new account
    $stmt = $conn->prepare(
        "INSERT INTO users (full_name, email, password, role)
         VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param("ssss", $name, $email, $password, $role);
}

if ($stmt->execute()) {
    echo "Kitchen account is ready!<br>";
    echo "Email: " . htmlspecialchars($email) . "<br>";
    echo "Password: Kitchen123!<br>";
    echo "Role: kitchen";
} else {
    echo "Error: " . htmlspecialchars($stmt->error);
}

$stmt->close();
$check->close();
?>
