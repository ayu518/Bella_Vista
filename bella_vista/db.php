
<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "bella_vista_db";

$conn = new mysqli(
    $host,
    $username,
    $password,
    $database
);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Start PHP session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

?>
