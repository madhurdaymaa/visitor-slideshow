# Assumptions

The assignment left some things open, so these are the decisions I made.

## Identifying returning visitors
1. Visitors are identified by email. Names are not unique (two people can both be "Rahul"), so using only the name would mix up people's photos. Face recognition was another option but it felt like too much of a privacy issue for this project.
2. The email is not saved directly. I save an HMAC-SHA256 hash of it (using the secret in `.env`). That's enough to check "has this person been here before" and if the database leaks nobody gets the email list. The downside is we can't email visitors, but the app never needs to.
3. Email is lowercased and trimmed before hashing, so `Asha@Test.com ` and `asha@test.com` are the same person.
4. No login/password. It's supposed to be quick at an event. The risk is someone could type another person's email and that person's old photos would show again. I think that's acceptable here but it's a known limitation.
5. If the same email comes with a different name, the new name is used.** People fix typos or use nicknames.
6. Every form submission counts as one visit.

## Slideshow
7. Each photo shows for 8 seconds. The assignment says "a specific duration" without a number. It can be changed with `DISPLAY_SECONDS` in `.env`.
8. Uploads are shown in the order they arrive. A new upload doesn't cut into the one that is playing.
9. New photos come first, then up to 10 old photos. I limited the old photos so one regular visitor doesn't take over the screen while others wait.
10. When nobody has uploaded, the TV shows a "Share your photo!" screen instead of looping old photos. People agreed to be shown when they upload, not all day.
11. The slideshow checks for new uploads every 3 seconds (polling). I looked at WebSockets but they need a separate server and don't really work with normal XAMPP/Apache. 3 seconds still feels instant.
12. Only one TV/display is used.
13. When the slideshow page is opened it starts from now and doesn't replay old uploads.

## Privacy and consent
14. Consent checkbox is required and is not ticked by default. The time and version of the consent text are saved with each upload.
15. The uploader confirms they have permission from everyone in the photo, since we can't check other people in a group photo.
16. Only the first name is shown on the TV.
17. Photos are re-saved with GD, which removes the EXIF data (phone photos can have GPS location in them).
18. Photos are kept for 30 days so returning visitors can see them again, then deleted.
19. Visitors get a delete code after uploading. With it they can delete that upload or all their photos. If they lose the code, an admin can delete them from phpMyAdmin.
20. The slideshow page needs a key (`DISPLAY_KEY`), so random people on the network can't open it. Photos are stored outside the public folder.
21. No automatic check for inappropriate photos. That would need an external AI service. At a real event someone would keep an eye on the screen.
22. No age check.

## Files and limits
23. Allowed types: JPEG, PNG, WebP. These cover almost all phones and GD can open them. iPhones usually convert HEIC to JPEG when uploading in a browser.
24. Max 5 MB per photo and 5 photos per upload. 5 x 5 MB = 25 MB, which is under XAMPP's default `post_max_size` of 40 MB.
25. Max 25 megapixels per image, because a small file can still be a huge image that uses up all of PHP's memory.
26. The file type is checked from the file's content (`finfo` and `getimagesize`), not from the file extension, because the extension can be faked.
27. If one file is invalid the whole upload is rejected and the error says which file. It's simpler than saving half an upload.
28. No rate limiting per IP, because at a venue everyone might be on the same WiFi/IP.

## Many uploads at the same time
29. 
Expected load is small (an event, not thousands of users per second).
30. Each upload gets random file names so files never overwrite each other. Images are processed before the database transaction so the transaction is very short. The email hash column is UNIQUE so the same person uploading from two phones at once doesn't create two visitors. If MySQL reports a deadlock, the upload retries (max 3 times).

## Setup
31. It runs on XAMPP on a PC at the venue, and phones connect over the same WiFi.
32. No HTTPS locally. A real deployment would need it.
