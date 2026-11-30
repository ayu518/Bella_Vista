
<?php
require_once "../db.php";

// Allow only admin and manager accounts.
if (
    !isset($_SESSION['staff_id']) ||
    !isset($_SESSION['staff_role']) ||
    !in_array($_SESSION['staff_role'], ['admin', 'manager'], true)
) {
    http_response_code(403);
    exit("Access denied.");
}

$orderId = (int)($_GET['id'] ?? 0);

if ($orderId <= 0) {
    http_response_code(400);
    exit("Invalid order.");
}

$stmt = $conn->prepare(
    "SELECT payment_proof
     FROM orders
     WHERE id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $orderId);
$stmt->execute();

$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order || empty($order['payment_proof'])) {
    http_response_code(404);
    exit("Payment proof not found.");
}

$relativePath = $order['payment_proof'];

// Only allow files stored in the payment proofs folder.
if (
    strpos($relativePath, 'uploads/payment_proofs/') !== 0 ||
    basename($relativePath) !== substr(
        $relativePath,
        strlen('uploads/payment_proofs/')
    )
) {
    http_response_code(403);
    exit("Invalid file path.");
}

$uploadDirectory = realpath(__DIR__ . "/../uploads/payment_proofs");

$filePath = realpath(__DIR__ . "/../" . $relativePath);

if (
    !$uploadDirectory ||
    !$filePath ||
    strpos($filePath, $uploadDirectory . DIRECTORY_SEPARATOR) !== 0 ||
    !is_file($filePath)
) {
    http_response_code(404);
    exit("File not found.");
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($filePath);

$allowedTypes = [
    'image/jpeg',
    'image/png',
    'application/pdf'
];

if (!in_array($mimeType, $allowedTypes, true)) {
    http_response_code(403);
    exit("Unsupported file type.");
}

header("Content-Type: " . $mimeType);
header('Content-Disposition: inline; filename="payment-proof-' . $orderId . '"');
header("X-Content-Type-Options: nosniff");
header("Content-Length: " . filesize($filePath));

readfile($filePath);
exit;
