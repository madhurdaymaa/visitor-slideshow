# Visitor Photo Slideshow

A small PHP + MySQL app for events or offices. A visitor opens the upload page on their phone, types their name and email and picks some photos. Right after the upload finishes, the photos show up on a TV or a second monitor running the slideshow page. If the same person comes back later (same email), the slideshow also plays the photos from their earlier visits.

## Tech stack
- PHP 8 (plain PHP, no framework)
- MySQL / MariaDB (managed with phpMyAdmin)
- PHP GD extension for resizing images
- HTML, CSS and a bit of JavaScript for the slideshow
- XAMPP for running everything locally

## Features
- Upload form with name, email, photos (max 5) and a consent checkbox
- Slideshow page that checks for new uploads every 3 seconds and shows each photo for 8 seconds
- Returning visitors get a "Welcome back" message and their old photos are shown after the new ones
- Visitors get a delete code after uploading so they can remove their photos later
- Photos are deleted automatically after 30 days
- Only the first name is shown on the TV

## How to run it (XAMPP)

1. Install XAMPP and start Apache and MySQL.
2. Open `C:\xampp\php\php.ini` and make sure these lines don't have a `;` in front:
   ```
   extension=gd
   extension=fileinfo
   extension=mbstring
   extension=pdo_mysql
   extension=exif
   ```
   Restart Apache after saving.
3. Put the project inside `C:\xampp\htdocs`:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/madhurdaymaa/visitor-slideshow.git
   ```
4. Go to http://localhost/phpmyadmin, click Import, select `sql/schema.sql` and press Go. This creates the `visitor_slideshow` database.
5. Copy `.env.example` to `.env` and change:
   - `APP_SECRET` to any long random text (you can generate one with `C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32));"`)
   - `DISPLAY_KEY` to some password for the TV page
   - `DB_USER` / `DB_PASS` if your MySQL isn't the default root with no password
6. Open:
   - Upload page: http://localhost/visitor-slideshow/public/
   - Slideshow (on the TV): http://localhost/visitor-slideshow/public/display.php?key=YOUR_DISPLAY_KEY

To use it from phones, connect them to the same WiFi and use the PC's IP address instead of localhost (find it with `ipconfig`).

## Cleanup of old photos
```
C:\xampp\php\php.exe scripts\cleanup.php
```
This deletes photos older than 30 days. It can be scheduled with Windows Task Scheduler. Even if it doesn't run, old photos are already hidden from the slideshow.

## Tests
```
C:\xampp\php\php.exe tests\run_tests.php
C:\xampp\php\php.exe tests\concurrent_upload_test.php http://localhost/visitor-slideshow/public 10
```
The manual test plan is in [TESTING.md](TESTING.md).

## Folder structure
```
public/          pages that are opened in the browser
  index.php      upload form
  upload.php     handles the upload
  display.php    slideshow page
  api/queue.php  returns new uploads as JSON for the slideshow
  photo.php      sends a photo to the slideshow
  delete.php     visitor can delete their photos
  assets/        css and js
src/             config, database connection, helper functions
sql/schema.sql   database tables
storage/uploads/ uploaded photos (not in git)
scripts/         cleanup script
tests/           tests
```

## Deployed link
Not deployed. It is meant to run on a local network at the venue.

## Other docs
- [ASSUMPTIONS.md](ASSUMPTIONS.md)
- [ARCHITECTURE.md](ARCHITECTURE.md)
- [AI_LOG.md](AI_LOG.md)
- [TESTING.md](TESTING.md)
