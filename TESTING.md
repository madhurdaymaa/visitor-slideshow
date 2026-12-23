# Testing

## Automated tests

`tests/run_tests.php` is a simple test script (no PHPUnit needed). It tests:
- email hashing (same email with different case gives the same hash)
- name cleaning and length check
- file validation: valid JPEG/PNG/WebP, GIF rejected, a PHP file renamed to .jpg, broken JPEG, empty file, too big, too many pixels
- resizing (big image becomes 1920px, small image is not made bigger)
- reading the `.env` file

Run:
```
C:\xampp\php\php.exe tests\run_tests.php
```
Result: `27 passed, 0 failed` (verified on PHP 8.5 / XAMPP)

`tests/concurrent_upload_test.php` sends 10 uploads at exactly the same time (half of them with the same email) to check nothing breaks when many people upload together.
```
C:\xampp\php\php.exe tests\concurrent_upload_test.php http://localhost/visitor-slideshow/public 10
```
Expected: 10/10 OK, and in phpMyAdmin the shared email has only one row with visit_count = 5.
Result: _(fill in)_

## Manual tests

| # | Test | Expected | Result |
|---|---|---|---|
| 1 | Upload 1 photo as a new visitor while the TV page is open | Photo shows on TV within a few seconds with "Welcome, name!" | |
| 2 | Upload again with the same email in capital letters | "Welcome back", new photo first, then the old one | |
| 3 | Upload 3 photos at once | All 3 are shown one after another | |
| 4 | Two people upload one after the other quickly | First person's photos finish, then the second person's start | |
| 5 | Submit without ticking consent | Error, nothing saved | |
| 6 | Upload a PDF, and a .txt file renamed to .jpg | Error "not a JPEG, PNG or WebP image" | |
| 7 | Upload a photo bigger than 5 MB | Error "larger than 5 MB" | |
| 8 | Select 6 photos | Error "at most 5 photos" | |
| 9 | Upload a phone photo with location on, then check the saved file's properties | No GPS / camera info | |
| 10 | Use the delete code (this upload) | Photo removed from database and storage folder | |
| 11 | Use the delete code (all my photos) | Visitor and all their photos removed | |
| 12 | Open display.php without the key | 403 error | |
| 13 | Open /visitor-slideshow/.env and /visitor-slideshow/storage/uploads/ in the browser | 403 error | |
| 14 | Use `<script>alert(1)</script>` as name | Shown as text, no popup | |
| 15 | Change a photo's created_at to 40 days ago in phpMyAdmin, run cleanup.php | Photo deleted | |
| 16 | Stop Apache for a few seconds while the TV page is open | "reconnecting..." shown, then it continues by itself | |
| 17 | Upload from a real phone on the same WiFi | Works | |

Testing done it is working, 
