<?php
declare(strict_types=1);

/*
 * Unit tests. No PHPUnit/Composer needed:
 *   C:\xampp\php\php.exe tests\run_tests.php
 * Needs the gd, fileinfo and mbstring extensions (enabled in XAMPP's php.ini).
 * Does not touch the database.
 */

require __DIR__ . '/../src/config.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/photos.php';

ini_set('memory_limit', '512M'); // the decompression-bomb test builds a 30 MP image
$passed = 0;
$failed = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  PASS  $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  $name\n        " . $e->getMessage() . "\n";
    }
}
function check(bool $cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

$tmp = __DIR__ . '/tmp';
@mkdir($tmp, 0775, true);

function make_image(string $path, string $type, int $w = 200, int $h = 100): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 50, 50));
    match ($type) {
        'jpeg' => imagejpeg($im, $path),
        'png'  => imagepng($im, $path),
        'webp' => imagewebp($im, $path),
        'gif'  => imagegif($im, $path),
    };
    return $path;
}
function fake_upload(string $path, int $error = UPLOAD_ERR_OK): array
{
    return ['name' => basename($path), 'tmp_name' => $path, 'error' => $error, 'size' => (int) @filesize($path)];
}

echo "Visitor identity\n";

test('email hash ignores case and surrounding spaces', function () {
    check(email_hash('  Priya@Example.COM ', 's3cret') === email_hash('priya@example.com', 's3cret'));
});
test('different emails give different hashes', function () {
    check(email_hash('a@example.com', 's') !== email_hash('b@example.com', 's'));
});
test('hash depends on APP_SECRET (cannot be precomputed without it)', function () {
    check(email_hash('a@example.com', 'one') !== email_hash('a@example.com', 'two'));
});
test('hash does not contain the email', function () {
    $h = email_hash('a@example.com', 's');
    check(strlen($h) === 64 && !str_contains($h, 'example'));
});
test('email validation', function () {
    check(is_valid_email('ok@example.com'));
    check(!is_valid_email('not-an-email'));
    check(!is_valid_email(''));
    check(!is_valid_email(str_repeat('a', 250) . '@x.com'));
});
test('name normalisation strips control chars and collapses spaces', function () {
    check(normalize_name("  Ana \t\n  Maria\x07 ") === 'Ana Maria');
});
test('name length limits (1-50 chars, multibyte aware)', function () {
    check(!is_valid_name(''));
    check(is_valid_name(str_repeat('é', 50)));
    check(!is_valid_name(str_repeat('a', 51)));
});
test('invalid UTF-8 name is rejected', function () {
    check(!is_valid_name(normalize_name("\xC3\x28")));
});
test('only the first name is shown publicly', function () {
    check(first_name('Priya Sharma Rao') === 'Priya');
});
test('delete tokens are random 32-char hex', function () {
    $a = new_token();
    check(preg_match('/^[a-f0-9]{32}$/', $a) === 1);
    check($a !== new_token());
});

echo "\nFile validation\n";
$max = 5 * 1048576;

test('valid JPEG accepted', function () use ($tmp, $max) {
    $r = validate_image_file(fake_upload(make_image("$tmp/a.jpg", 'jpeg')), $max, false);
    check($r['ok'] === true && $r['mime'] === 'image/jpeg' && $r['width'] === 200, json_encode($r));
});
test('valid PNG accepted', function () use ($tmp, $max) {
    check(validate_image_file(fake_upload(make_image("$tmp/a.png", 'png')), $max, false)['ok']);
});
test('valid WebP accepted', function () use ($tmp, $max) {
    if (!function_exists('imagewebp')) { echo "        (skipped: GD built without WebP)\n"; return; }
    check(validate_image_file(fake_upload(make_image("$tmp/a.webp", 'webp')), $max, false)['ok']);
});
test('GIF rejected (not in allow-list)', function () use ($tmp, $max) {
    check(!validate_image_file(fake_upload(make_image("$tmp/a.gif", 'gif')), $max, false)['ok']);
});
test('PHP script renamed to .jpg rejected', function () use ($tmp, $max) {
    file_put_contents("$tmp/evil.jpg", '<?php system($_GET["c"]); ?>');
    $r = validate_image_file(fake_upload("$tmp/evil.jpg"), $max, false);
    check(!$r['ok'] && str_contains($r['error'], 'not a JPEG'), json_encode($r));
});
test('truncated/corrupt JPEG rejected', function () use ($tmp, $max) {
    $bytes = file_get_contents(make_image("$tmp/full.jpg", 'jpeg'));
    file_put_contents("$tmp/cut.jpg", substr($bytes, 0, 20)); // keeps the magic bytes only
    check(!validate_image_file(fake_upload("$tmp/cut.jpg"), $max, false)['ok']);
});
test('empty file rejected', function () use ($tmp, $max) {
    file_put_contents("$tmp/empty.jpg", '');
    $r = validate_image_file(fake_upload("$tmp/empty.jpg"), $max, false);
    check(!$r['ok'] && str_contains($r['error'], 'empty'));
});
test('file over the size limit rejected', function () use ($tmp) {
    $r = validate_image_file(fake_upload(make_image("$tmp/big.jpg", 'jpeg')), 100, false);
    check(!$r['ok'] && str_contains($r['error'], 'larger'), json_encode($r));
});
test('PHP upload_max_filesize error reported clearly', function () use ($max) {
    $r = validate_image_file(['name' => 'x.jpg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0], $max, false);
    check(!$r['ok'] && str_contains($r['error'], 'larger than 5 MB'), json_encode($r));
});
test('non-uploaded file rejected when real upload is required', function () use ($tmp, $max) {
    check(!validate_image_file(fake_upload("$tmp/a.jpg"), $max, true)['ok']);
});
test('oversized dimensions rejected (decompression bomb guard)', function () use ($tmp, $max) {
    make_image("$tmp/huge.png", 'png', 6000, 5000); // 30 MP > 25 MP limit, tiny file size
    $r = validate_image_file(fake_upload("$tmp/huge.png"), $max, false);
    check(!$r['ok'] && str_contains($r['error'], 'pixels'), json_encode($r));
});

echo "\nImage processing\n";

test('re-encode produces a JPEG and downsizes to 1920px', function () use ($tmp) {
    make_image("$tmp/wide.png", 'png', 4000, 1000);
    [$w, $h] = reencode_to_jpeg("$tmp/wide.png", 'image/png', "$tmp/out.jpg");
    check($w === 1920 && $h === 480, "got {$w}x{$h}");
    check((new finfo(FILEINFO_MIME_TYPE))->file("$tmp/out.jpg") === 'image/jpeg');
});
test('small images are not upscaled', function () use ($tmp) {
    [$w, $h] = reencode_to_jpeg("$tmp/a.jpg", 'image/jpeg', "$tmp/out2.jpg");
    check($w === 200 && $h === 100, "got {$w}x{$h}");
});
test('re-encode strips trailing hidden payload', function () use ($tmp) {
    file_put_contents("$tmp/payload.jpg", file_get_contents("$tmp/a.jpg") . '<?php echo "hidden"; ?>');
    reencode_to_jpeg("$tmp/payload.jpg", 'image/jpeg', "$tmp/clean.jpg");
    check(!str_contains(file_get_contents("$tmp/clean.jpg"), '<?php'));
});
test('stored filenames are random and never user-controlled', function () {
    $a = new_photo_filename();
    check(preg_match('/^[a-f0-9]{32}\.jpg$/', $a) === 1 && $a !== new_photo_filename());
});

echo "\nUpload form parsing\n";

test('multi-file $_FILES layout is flattened and empty inputs skipped', function () {
    $files = normalize_files_array([
        'name' => ['a.jpg', ''], 'type' => ['image/jpeg', ''], 'tmp_name' => ['/t/a', ''],
        'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], 'size' => [10, 0],
    ]);
    check(count($files) === 1 && $files[0]['name'] === 'a.jpg');
});
test('.env parser handles comments, quotes and empty values', function () use ($tmp) {
    file_put_contents("$tmp/.env.test", "# c\nA=1\nB=\"two words\"\nC=\n D = x \n");
    $env = load_env("$tmp/.env.test");
    check($env === ['A' => '1', 'B' => 'two words', 'C' => '', 'D' => 'x'], json_encode($env));
});

// Clean up generated files
foreach (array_merge(glob("$tmp/*") ?: [], ["$tmp/.env.test"]) as $f) {
    if (is_file($f)) {
        unlink($f);
    }
}
@rmdir($tmp);

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
