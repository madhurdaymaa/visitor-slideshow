<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
assert_secrets_configured();

$maxMb    = config('max_file_mb');
$maxFiles = config('max_files');
$days     = config('retention_days');

render_header('Share your photo');
?>
<h1>Welcome! 📸</h1>
<p>Add your name and photos and they'll appear on the big screen in a few seconds.
   Visited before? Use the same email and we'll show your earlier photos too.</p>

<form id="upload-form" action="upload.php" method="post" enctype="multipart/form-data" novalidate>
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

  <label for="name">Your name</label>
  <input id="name" name="name" type="text" maxlength="50" required autocomplete="name">

  <label for="email">Email <small>(only used to recognise you next time — never shown or stored as plain text)</small></label>
  <input id="email" name="email" type="email" maxlength="254" required autocomplete="email">

  <label for="photos">Photos <small>(JPEG, PNG or WebP · up to <?= $maxFiles ?> files · max <?= $maxMb ?> MB each)</small></label>
  <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required
         data-max-files="<?= $maxFiles ?>" data-max-bytes="<?= $maxMb * 1048576 ?>">

  <fieldset class="consent">
    <legend>Consent</legend>
    <p>By ticking the box you agree that:</p>
    <ul>
      <li>your photos and <strong>first name</strong> will be shown publicly on the screen at this venue;</li>
      <li>you have permission from <strong>everyone visible</strong> in the photos;</li>
      <li>photos are kept for <?= $days ?> days so we can show them again if you return, then deleted automatically;</li>
      <li>you can delete them at any time with the private code you'll get after uploading.</li>
    </ul>
    <label class="check"><input type="checkbox" name="consent" value="yes" required> I agree</label>
  </fieldset>

  <p id="client-error" class="error" hidden></p>
  <button type="submit">Upload &amp; show on screen</button>
</form>

<p class="muted"><a href="delete.php">Delete my photos</a></p>
<script src="assets/upload.js"></script>
<?php
render_footer();
