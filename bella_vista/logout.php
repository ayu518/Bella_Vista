
<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['confirm_logout'])) {

    $_SESSION = [];

    session_destroy();

    header("Location: login.php");
    exit;
}

// Prevent direct access to the logout handler
header("Location: login.php");
exit;
?>
