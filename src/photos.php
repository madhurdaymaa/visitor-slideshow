<?php
declare(strict_types=1);

/*
 * Photo validation and processing.
 * Rule: never trust the browser. The client-sent filename and MIME type are
 * ignored; we inspect the actual bytes, then re-encode with GD so that what we
 * store is always a clean JPEG we generated ourselves.
 */

const ALLOWED_MIME   = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_DIMENSION  = 10000;      // px per side
const MAX_PIXELS     = 25000000;   // ~25 MP: guards against "decompression bomb" images
const OUTPUT_MAX_EDGE = 1920;      // Full HD is plenty for a TV
const JPEG_QUALITY   = 85;

/** Turn PHP's $_FILES['photos'] (multi-upload layout) into a list of files. */
function normalize_files_array(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        $files = [
            'name' => [$files['name']], 'type' => [$files['type'] ?? ''],
            'tmp_name' => [$files['tmp_name'] ?? ''], 'error' => [$files['error'] ?? UPLOAD_ERR_NO_FILE],
            'size' => [$files['size'] ?? 0],
        ];
    }
    $out = [];
    foreach ($files['name'] as $i => $name) {
        $error = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue; // empty file input
        }
        $out[] = [
            'name'     => (string) $name,
            'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
            'error'    => $error,
            'size'     => (int) ($files['size'][$i] ?? 0),
        ];
    }
    return $out;
}

function upload_error_message(int $code, int $maxMb): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return "is larger than {$maxMb} MB";
        case UPLOAD_ERR_PARTIAL:
            return 'was only partly uploaded, please try again';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            return 'could not be saved by the server';
        default:
            return 'failed to upload';
    }
}

/**
 * Validate one uploaded file.
 * Returns ['ok' => true, 'mime', 'width', 'height', 'size'] or ['ok' => false, 'error'].
 * $mustBeUploaded is false only in tests (files there are not real HTTP uploads).
 */
function validate_image_file(array $file, int $maxBytes, bool $mustBeUploaded = true): array
{
    $maxMb = (int) round($maxBytes / 1048576) ?: 1;
    $fail = fn(string $msg) => ['ok' => false, 'error' => $msg];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return $fail(upload_error_message((int) $file['error'], $maxMb));
    }
    $path = $file['tmp_name'] ?? '';
    if ($path === '' || !is_file($path) || ($mustBeUploaded && !is_uploaded_file($path))) {
        return $fail('is not a valid upload');
    }
    $size = filesize($path);
    if ($size === false || $size === 0) {
        return $fail('is empty');
    }
    if ($size > $maxBytes) {
        return $fail("is larger than {$maxMb} MB");
    }

    // Real content type from magic bytes (not the extension or browser header).
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ALLOWED_MIME, true)) {
        return $fail('is not a JPEG, PNG or WebP image');
    }

    $info = @getimagesize($path);
    if ($info === false || ($info['mime'] ?? '') !== $mime) {
        return $fail('is damaged or not a real image');
    }
    [$w, $h] = $info;
    if ($w < 1 || $h < 1 || $w > MAX_DIMENSION || $h > MAX_DIMENSION || $w * $h > MAX_PIXELS) {
        return $fail('has too many pixels (max ' . (MAX_PIXELS / 1000000) . ' megapixels)');
    }

    return ['ok' => true, 'mime' => $mime, 'width' => $w, 'height' => $h, 'size' => $size];
}

/**
 * Re-encode to JPEG: strips EXIF (incl. GPS location), fixes phone rotation,
 * downsizes to OUTPUT_MAX_EDGE and destroys anything hidden in the original file.
 * Returns [width, height, bytes].
 */
function reencode_to_jpeg(string $src, string $mime, string $dest): array
{
    if (!extension_loaded('gd')) {
        throw new RuntimeException('PHP GD extension is not enabled.');
    }
    switch ($mime) {
        case 'image/jpeg': $img = @imagecreatefromjpeg($src); break;
        case 'image/png':  $img = @imagecreatefrompng($src);  break;
        case 'image/webp':
            $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false;
            break;
        default: $img = false;
    }
    if (!$img) {
        throw new RuntimeException('Could not decode image.');
    }

    // Phones store rotation as an EXIF flag; since we strip EXIF we must apply it.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $rotated = imagerotate($img, $angle, 0);
            if ($rotated) {
                $img = $rotated;
            }
        }
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1.0, OUTPUT_MAX_EDGE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));

    $canvas = imagecreatetruecolor($nw, $nh);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // transparent PNG -> white
    imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

    if (!imagejpeg($canvas, $dest, JPEG_QUALITY)) {
        throw new RuntimeException('Could not write image.');
    }
    clearstatcache(true, $dest);
    return [$nw, $nh, (int) filesize($dest)];
}

/** Random, unguessable filename. Never derived from user input. */
function new_photo_filename(): string
{
    return bin2hex(random_bytes(16)) . '.jpg';
}
