<?php
declare(strict_types=1);

/*
 * Retention cleanup. Deletes photos older than RETENTION_DAYS (files + rows),
 * then any uploads/visitors left with no photos.
 *   php scripts/cleanup.php
 * Schedule it daily (Windows Task Scheduler / cron). photo.php and the queue API
 * already hide expired photos, so a missed run never exposes old photos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require __DIR__ . '/../src/config.php';
require __DIR__ . '/../src/db.php';

$pdo  = db();
$days = config('retention_days');
$dir  = config('storage_dir');

$stmt = $pdo->prepare('SELECT id, filename FROM photos WHERE created_at < NOW() - INTERVAL ? DAY');
$stmt->bindValue(1, $days, PDO::PARAM_INT);
$stmt->execute();
$expired = $stmt->fetchAll();

$pdo->beginTransaction();
$del = $pdo->prepare('DELETE FROM photos WHERE id = ?');
foreach ($expired as $p) {
    $del->execute([$p['id']]);
}
$uploads  = $pdo->exec('DELETE u FROM uploads u LEFT JOIN photos p ON p.upload_id = u.id WHERE p.id IS NULL');
$visitors = $pdo->exec('DELETE v FROM visitors v LEFT JOIN uploads u ON u.visitor_id = v.id WHERE u.id IS NULL');
$pdo->commit();

$files = 0;
foreach ($expired as $p) {
    if (@unlink($dir . '/' . basename($p['filename']))) {
        $files++;
    }
}

printf("Removed %d photos (%d files), %d empty uploads, %d visitors with no photos left.\n",
    count($expired), $files, $uploads, $visitors);
