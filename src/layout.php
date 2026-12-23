<?php
declare(strict_types=1);

function render_header(string $title): void
{
    ?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · Visitor Slideshow</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="card">
<?php
}

function render_footer(): void
{
    ?>
</main>
</body>
</html>
<?php
}
