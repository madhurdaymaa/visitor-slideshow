<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
assert_secrets_configured();

/*
 * Visitor self-service deletion using the private code shown after upload.
 *  scope=upload : delete the photos from that one upload
 *  scope=all    : delete every photo of this visitor and forget them entirely
 */

$message = null;
$error   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim((string) ($_POST['token'] ?? ''));
    $scope = ($_POST['scope'] ?? '') === 'all' ? 'all' : 'upload';

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        $error = 'That code does not look right. It is 32 characters (0-9, a-f).';
    } else {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, visitor_id FROM uploads WHERE delete_token_hash = ?');
        $stmt->execute([token_hash($token)]);
        $upload = $stmt->fetch();

        if (!$upload) {
            $error = 'No photos found for that code (they may already be deleted or expired).';
        } else {
            $pdo->beginTransaction();
            if ($scope === 'all') {
                $files = $pdo->prepare('SELECT filename FROM photos WHERE visitor_id = ?');
                $files->execute([$upload['visitor_id']]);
            } else {
                $files = $pdo->prepare('SELECT filename FROM photos WHERE upload_id = ?');
                $files->execute([$upload['id']]);
            }
            $filenames = $files->fetchAll(PDO::FETCH_COLUMN);

            if ($scope === 'all') {
                // ON DELETE CASCADE removes uploads and photos rows too.
                $pdo->prepare('DELETE FROM visitors WHERE id = ?')->execute([$upload['visitor_id']]);
            } else {
                $pdo->prepare('DELETE FROM uploads WHERE id = ?')->execute([$upload['id']]);
                // If nothing is left, forget the visitor as well.
                $pdo->prepare(
                    'DELETE FROM visitors WHERE id = ? AND NOT EXISTS (SELECT 1 FROM uploads WHERE visitor_id = ?)'
                )->execute([$upload['visitor_id'], $upload['visitor_id']]);
            }
            $pdo->commit();

            // Remove files only after the DB commit succeeded.
            foreach ($filenames as $fn) {
                @unlink(config('storage_dir') . '/' . basename($fn));
            }
            $n = count($filenames);
            $message = $scope === 'all'
                ? "Done. All $n of your photos and your visitor record have been deleted."
                : "Done. $n photo" . ($n === 1 ? ' was' : 's were') . ' deleted.';
        }
    }
}

$prefill = (string) ($_GET['token'] ?? ($_POST['token'] ?? ''));
render_header('Delete my photos');
?>
<h1>Delete my photos</h1>
<?php if ($message): ?>
  <p class="success"><?= e($message) ?></p>
  <p><a class="button" href="index.php">Back</a></p>
<?php else: ?>
  <?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
  <p>Enter the private code you received after uploading. Deleted photos are removed from the
     screen and from the server immediately.</p>
  <form method="post" action="delete.php">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label for="token">Delete code</label>
    <input id="token" name="token" type="text" maxlength="32" required value="<?= e($prefill) ?>" autocomplete="off">
    <button type="submit" name="scope" value="upload">Delete photos from this upload</button>
    <button type="submit" name="scope" value="all" class="danger">Delete ALL my photos &amp; forget me</button>
  </form>
<?php endif; ?>
<?php
render_footer();
