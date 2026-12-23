<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

/*
 * Polled by the display every POLL_SECONDS.
 *   GET api/queue.php?key=K            -> {cursor, items: []}   (first call: start "now")
 *   GET api/queue.php?key=K&after=N    -> new uploads to play
 *
 * Why the 60-second look-back: upload IDs are assigned when the INSERT runs,
 * but become visible only at COMMIT. If upload #11 commits before #10, a pure
 * "id > cursor" query would move the cursor past 10 and never show it.
 * Re-sending the last 60 s of uploads (the display de-duplicates by upload_id)
 * closes that gap. Transactions here last milliseconds, so 60 s is generous.
 */

if (!display_key_valid($_GET['key'] ?? null)) {
    json_response(['error' => 'forbidden'], 403);
}

$pdo = db();
$retention = config('retention_days');

if (!isset($_GET['after'])) {
    $max = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM uploads')->fetchColumn();
    json_response(['cursor' => $max, 'items' => []]);
}

$after = max(0, (int) $_GET['after']);

$stmt = $pdo->prepare(
    'SELECT u.id, u.visitor_id, v.display_name
       FROM uploads u
       JOIN visitors v ON v.id = u.visitor_id
      WHERE u.id > ? OR u.created_at >= NOW() - INTERVAL 60 SECOND
      ORDER BY u.id ASC
      LIMIT 50'
);
$stmt->bindValue(1, $after, PDO::PARAM_INT);
$stmt->execute();
$uploads = $stmt->fetchAll();

$newPhotos = $pdo->prepare('SELECT id FROM photos WHERE upload_id = ? ORDER BY id');
$prevPhotos = $pdo->prepare(
    'SELECT id FROM photos
      WHERE visitor_id = ? AND upload_id < ?
        AND created_at >= NOW() - INTERVAL ? DAY
      ORDER BY id DESC
      LIMIT ?'
);
$prevUploads = $pdo->prepare('SELECT EXISTS(SELECT 1 FROM uploads WHERE visitor_id = ? AND id < ?)');

$key = (string) $_GET['key'];
$url = fn(int $photoId) => 'photo.php?id=' . $photoId . '&key=' . rawurlencode($key);

$cursor = $after;
$items = [];
foreach ($uploads as $u) {
    $uid = (int) $u['id'];
    $vid = (int) $u['visitor_id'];
    $cursor = max($cursor, $uid);

    $newPhotos->execute([$uid]);
    $new = array_map('intval', $newPhotos->fetchAll(PDO::FETCH_COLUMN));
    if (!$new) {
        continue; // deleted before it was played
    }

    $prevPhotos->bindValue(1, $vid, PDO::PARAM_INT);
    $prevPhotos->bindValue(2, $uid, PDO::PARAM_INT);
    $prevPhotos->bindValue(3, $retention, PDO::PARAM_INT);
    $prevPhotos->bindValue(4, config('max_previous_photos'), PDO::PARAM_INT);
    $prevPhotos->execute();
    $prev = array_map('intval', $prevPhotos->fetchAll(PDO::FETCH_COLUMN));

    $prevUploads->execute([$vid, $uid]);

    $items[] = [
        'upload_id'       => $uid,
        'name'            => first_name($u['display_name']), // first name only on a public screen
        'is_returning'    => (bool) $prevUploads->fetchColumn(),
        'new_photos'      => array_map($url, $new),
        'previous_photos' => array_map($url, $prev),
    ];
}

json_response(['cursor' => $cursor, 'items' => $items]);
