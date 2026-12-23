<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
assert_secrets_configured();
ini_set('memory_limit', '256M'); // decoding a 25 MP image needs ~125 MB

/** Show an error page and stop. Nothing has been saved at this point. */
function fail_page(string $message, int $status = 400): void
{
    http_response_code($status);
    render_header('Upload failed');
    echo '<h1>Upload failed</h1><p class="error">' . e($message) . '</p>';
    echo '<p><a class="button" href="index.php">Try again</a></p>';
    render_footer();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$maxMb    = config('max_file_mb');
$maxFiles = config('max_files');

// If the whole request exceeds post_max_size, PHP silently empties $_POST and $_FILES.
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fail_page("Your upload was too big. Send at most $maxFiles photos of $maxMb MB each.", 413);
}

if (!csrf_valid($_POST['csrf'] ?? null)) {
    fail_page('Your session expired. Please reload the form and try again.', 419);
}

// ---- Validate form fields ----
$name  = normalize_name((string) ($_POST['name'] ?? ''));
$email = normalize_email((string) ($_POST['email'] ?? ''));
$errors = [];
if (!is_valid_name($name)) {
    $errors[] = 'Please enter your name (1–50 characters).';
}
if (!is_valid_email($email)) {
    $errors[] = 'Please enter a valid email address.';
}
if (($_POST['consent'] ?? '') !== 'yes') {
    $errors[] = 'You must agree to the consent terms before your photos can be shown.';
}

// ---- Validate files (all-or-nothing: one bad file rejects the batch) ----
$files = normalize_files_array($_FILES['photos'] ?? []);
if (count($files) === 0) {
    $errors[] = 'Please choose at least one photo.';
} elseif (count($files) > $maxFiles) {
    $errors[] = "Please choose at most $maxFiles photos.";
}
$validated = [];
if (count($files) <= $maxFiles) {
    foreach ($files as $f) {
        $r = validate_image_file($f, $maxMb * 1048576);
        if (!$r['ok']) {
            $errors[] = '"' . mb_substr($f['name'], 0, 60) . '" ' . $r['error'] . '.';
        } else {
            $validated[] = $r + ['tmp_name' => $f['tmp_name']];
        }
    }
}
if ($errors) {
    fail_page(implode(' ', $errors));
}

// ---- Process images BEFORE opening the DB transaction (keeps it short) ----
$storage = config('storage_dir');
if (!is_dir($storage) && !mkdir($storage, 0775, true)) {
    fail_page('Server storage is not writable.', 500);
}
$written = [];
try {
    foreach ($validated as $v) {
        $filename = new_photo_filename();
        [$w, $h, $bytes] = reencode_to_jpeg($v['tmp_name'], $v['mime'], "$storage/$filename");
        $written[] = compact('filename', 'w', 'h', 'bytes') + ['mime' => $v['mime']];
    }
} catch (Throwable $ex) {
    foreach ($written as $p) {
        @unlink("$storage/{$p['filename']}");
    }
    error_log('Image processing failed: ' . $ex->getMessage());
    fail_page('One of your photos could not be processed. Please try a different photo.', 422);
}

// ---- Save everything atomically ----
$deleteToken = new_token();
$pdo = db();
// Retry loop: when several people upload at once, InnoDB may abort one transaction
// with a deadlock (1213) or lock-wait timeout (1205). Those are safe to retry.
for ($attempt = 1; ; $attempt++) {
try {
    $pdo->beginTransaction();

    // Upsert visitor. The UNIQUE key on email_hash makes this safe even when the
    // same person submits from two devices at the same moment.
    // LAST_INSERT_ID(id) makes lastInsertId() return the existing row's id on update.
    $stmt = $pdo->prepare(
        'INSERT INTO visitors (email_hash, display_name) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE display_name = VALUES(display_name),
             visit_count = visit_count + 1, last_seen_at = CURRENT_TIMESTAMP,
             id = LAST_INSERT_ID(id)'
    );
    $stmt->execute([email_hash($email, config('app_secret')), $name]);
    $visitorId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO uploads (visitor_id, consent_version, consent_given_at, delete_token_hash)
         VALUES (?, ?, NOW(), ?)'
    );
    $stmt->execute([$visitorId, config('consent_version'), token_hash($deleteToken)]);
    $uploadId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO photos (upload_id, visitor_id, filename, width, height, size_bytes, original_mime)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($written as $p) {
        $stmt->execute([$uploadId, $visitorId, $p['filename'], $p['w'], $p['h'], $p['bytes'], $p['mime']]);
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM uploads WHERE visitor_id = ? AND id < ?');
    $countStmt->execute([$visitorId, $uploadId]);
    $isReturning = (int) $countStmt->fetchColumn() > 0;

    $pdo->commit();
    break;
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $mysqlCode = $ex instanceof PDOException ? (int) ($ex->errorInfo[1] ?? 0) : 0;
    if (in_array($mysqlCode, [1213, 1205], true) && $attempt < 3) {
        usleep(random_int(20000, 100000)); // small random back-off
        continue;
    }
    foreach ($written as $p) {
        @unlink("$storage/{$p['filename']}");
    }
    error_log('Upload DB error: ' . $ex->getMessage());
    fail_page('Something went wrong saving your photos. Please try again.', 500);
}
}

// ---- Success ----
// Relative link on purpose: building an absolute URL from HTTP_HOST would trust a client header.
$deleteUrl = 'delete.php?token=' . urlencode($deleteToken);

render_header('Uploaded!');
?>
<h1><?= $isReturning ? 'Welcome back' : 'Thanks' ?>, <?= e(first_name($name)) ?>! 🎉</h1>
<p>Your <?= count($written) ?> photo<?= count($written) === 1 ? '' : 's' ?> will appear on the screen shortly<?=
    $isReturning ? ', followed by photos from your earlier visits' : '' ?>.</p>

<div class="notice">
  <p><strong>Your private delete code</strong> (screenshot or save this — we can't show it again):</p>
  <p class="token"><?= e($deleteToken) ?></p>
  <p><a href="<?= e($deleteUrl) ?>">Delete these photos</a></p>
</div>

<p><a class="button" href="index.php">Upload more</a></p>
<?php
render_footer();
