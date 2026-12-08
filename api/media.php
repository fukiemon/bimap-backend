<?php
// GET /api/media.php?t=driver|resident&f=profile_pic|license_photo&id=5&k=<token>
// Streams an image that is stored in the database as a data URI.
// The token "k" must match the image, so links can't be guessed.

require_once __DIR__ . '/../includes/db.php';   // must define $conn (mysqli)
require_once __DIR__ . '/media_helpers.php';

$allowed = [
    'driver'   => ['profile_pic', 'license_photo'],
    'resident' => ['profile_pic'],
];

$t  = (string) ($_GET['t'] ?? '');
$f  = (string) ($_GET['f'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
$k  = (string) ($_GET['k'] ?? '');

function not_found(): void
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

if (!isset($allowed[$t]) || !in_array($f, $allowed[$t], true) || $id <= 0 || $k === '') {
    not_found();
}

// $t and $f are whitelisted above, so interpolating them is safe.
$stmt = $conn->prepare("SELECT `$f` AS img FROM `$t` WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if (!$row) not_found();

$value = (string) ($row['img'] ?? '');
if (!preg_match('#^data:(image/(?:png|jpeg|webp));base64,(.+)$#is', $value, $m)) {
    not_found();
}
if (!hash_equals(image_token($value), $k)) {
    not_found();
}

$bytes = base64_decode($m[2], true);
if ($bytes === false || $bytes === '') not_found();

header('Content-Type: ' . strtolower($m[1]));
header('Content-Length: ' . strlen($bytes));
header('X-Content-Type-Options: nosniff');
// The token changes whenever the picture changes, so caching is safe.
header('Cache-Control: private, max-age=31536000, immutable');
echo $bytes;
