<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
assert_secrets_configured();

if (!display_key_valid($_GET['key'] ?? null)) {
    http_response_code(403);
    exit('Display key missing or wrong. Open display.php?key=YOUR_DISPLAY_KEY');
}

$cfg = [
    'key'            => (string) $_GET['key'],
    'displaySeconds' => config('display_seconds'),
    'pollSeconds'    => config('poll_seconds'),
];
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Slideshow</title>
  <link rel="stylesheet" href="assets/display.css">
</head>
<body>
  <div id="idle" class="idle">
    <h1>Share your photo!</h1>
    <p>Open the upload page on your phone and your photo appears here.</p>
  </div>

  <div id="stage" class="stage" hidden>
    <img id="slide" alt="">
    <div id="caption" class="caption"></div>
  </div>

  <div id="status" class="status"></div>
  <button id="fullscreen" class="fs-btn" type="button">Fullscreen</button>

  <script>window.SLIDESHOW_CONFIG = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
  <script src="assets/slideshow.js"></script>
</body>
</html>
