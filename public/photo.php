<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

/*
 * Serves a stored photo to the display. Photos are NOT in a public folder:
 * this script checks the display key and the retention window first, so a
 * deleted or expired photo can never be shown, even from a cached URL.
 */

if (!display_key_valid($_GET['key'] ?? null)) {
    http_response_code(403);
    exit;
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    http_response_code(400);
    exit;
}

$stmt = db()->prepare(
    'SELECT filename FROM photos WHERE id = ? AND created_at >= NOW() - INTERVAL ? DAY'
);
$stmt->bindValue(1, $id, PDO::PARAM_INT);
$stmt->bindValue(2, config('retention_days'), PDO::PARAM_INT);
$stmt->execute();
$filename = $stmt->fetchColumn();

$path = $filename ? config('storage_dir') . '/' . basename($filename) : null;
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
