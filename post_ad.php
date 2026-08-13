<?php
// post_ad.php — final stage of the Ad Factory: records (publishes) the finished ad.
// If a Meta ad connector with a token exists it can be extended to post live; for
// now it stores the ad and returns success (the "Post Ad" popup uses this).
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

header('Content-Type: application/json');

$email     = $_SESSION['email'] ?? 'unknown';
$brand     = trim($_POST['brand'] ?? '');
$objective = trim($_POST['objective'] ?? '');
$platforms = trim($_POST['platforms'] ?? '');
$services  = trim($_POST['services'] ?? '');
$image     = trim($_POST['image'] ?? '');
$headline  = trim($_POST['headline'] ?? '');
$primary   = trim($_POST['primary'] ?? '');
$cta       = trim($_POST['cta'] ?? '');

if ($headline === '' && $image === '') {
    echo json_encode(['ok' => false, 'error' => 'Generate the creative before posting.']); exit;
}
// Only keep a local image reference we produced.
if ($image !== '' && strpos($image, 'uploads/') !== 0) { $image = ''; }

$stmt = $mysqli->prepare(
    'INSERT INTO ads (brand, objective, platforms, services, image, headline, primary_text, cta, status, created_by)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "posted", ?)'
);
$stmt->bind_param('sssssssss', $brand, $objective, $platforms, $services, $image, $headline, $primary, $cta, $email);
$stmt->execute();
$adId = (int) $stmt->insert_id;
$stmt->close();

echo json_encode([
    'ok'    => true,
    'id'    => $adId,
    'posted'=> array_values(array_filter(array_map('trim', explode(',', $platforms)))),
]);
