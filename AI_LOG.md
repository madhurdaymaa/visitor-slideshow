# AI Log

Tool used: Antigravity (AI coding assistant)

## 1. Starting the project
Prompt: Role act as a senior software developer help me solve this assignemnt unsing php, and mysql".

Result: The AI planned the app as plain PHP + MySQL with no framework: an upload page, a slideshow page that polls the server, three tables (visitors, uploads, photos), and email as the way to recognise returning visitors.

My check: The AI's reason for polling instead of WebSockets was that XAMPP/Apache doesn't support WebSockets without an extra server. That made sense to me, so I kept polling.

## 2. AI was wrong: delete link built from the Host header
What happened: In `upload.php` the first version built the full delete link from `$_SERVER['HTTP_HOST']`.

How it was noticed: During review of upload.php. The Host header comes from the browser, so it can be faked, and the link on the page would then point to another site.

Fix: Changed it to a relative link, `delete.php?token=...`.

## 3. AI was wrong: slideshow could skip an upload
What happened: The first idea for `api/queue.php` was "give me uploads with id > last id I saw".

How it was noticed: When thinking about two people uploading at the same time: MySQL hands out the auto increment id when the INSERT runs, but other connections only see the row after COMMIT. If upload 11 commits before upload 10, the TV moves past 10 and never shows it.

Fix: The API also returns uploads from the last 60 seconds, and the JavaScript keeps a list of upload ids it has already shown so nothing plays twice.

## 4. AI was wrong: no handling of deadlocks
What happened: The upload transaction had no retry.

How it was noticed: `INSERT ... ON DUPLICATE KEY UPDATE` on the same unique key from two connections at the same time can cause an InnoDB deadlock. The user would then just see an error, even though their upload was fine.

Fix: Added a loop in `upload.php` that retries up to 3 times on MySQL errors 1213 (deadlock) and 1205 (lock timeout). Also wrote `tests/concurrent_upload_test.php` to send 10 uploads at once.

## 5. AI was wrong: name cleaning joined words together
What happened: `normalize_name()` removed control characters first and collapsed spaces after. A tab is a control character, so "Ana<TAB>Maria" became "AnaMaria".

How it was noticed: Reading the function again while writing the unit test for it.

Fix: Swapped the order: first turn all whitespace into single spaces, then remove the other control characters.

## 6. AI was wrong: `form.name` in JavaScript
What happened: `upload.js` used `form.name.value` to read the name input.

How it was noticed: `form.name` is also the property for the form's own `name` attribute, so it's confusing and easy to break.

Fix: Changed it to `document.getElementById('name')`.

## 7. AI assumed PHP was installed in the usual place
What happened: The AI tried to run `php -v` and `C:\xampp\php\php.exe`, but neither worked on my machine, so it could not run the tests itself.

Fix: I installed/started XAMPP and ran the tests myself (results in TESTING.md).
