
<?php
require_once "db.php";

$name = "Bella Vista Admin";
$email = "admin@bellavista.com";
$password = "Admin123!";
$role = "admin";

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// Check if account exists
$check = $conn->prepare(
    "SELECT id FROM users WHERE email = ?"
);

$check->bind_param("s", $email);
$check->execute();

$result = $check->get_result();

if ($result->num_rows > 0) {
    echo "Admin account already exists.";
} else {

    $stmt = $conn->prepare(
        "INSERT INTO users
        (full_name, email, password, role)
        VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "ssss",
        $name,
        $email,
        $hashedPassword,
        $role
    );

    if ($stmt->execute()) {
        echo "Admin account created successfully!";
        echo "<br>Email: admin@bellavista.com";
        echo "<br>Password: Admin123!";
    } else {
        echo "Database error: " . htmlspecialchars($stmt->error);
    }

    $stmt->close();
}

$check->close();
?>
