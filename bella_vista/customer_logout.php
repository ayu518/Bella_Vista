
<?php
require_once "db.php";

// Remove customer login information
unset(
    $_SESSION["customer_id"],
    $_SESSION["customer_name"],
    $_SESSION["customer_email"]
);

// Prevent cached pages from showing old login information
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Return to guest homepage
header("Location: landing.php");
exit;
?>
