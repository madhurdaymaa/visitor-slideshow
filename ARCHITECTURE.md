# Architecture

## Why this stack
- PHP + MySQL + phpMyAdmin: this is what we use in class, and it runs on XAMPP without installing anything else.
- No framework or Composer: the app is small, and without a framework I can explain every file.
- PDO with prepared statements: protects against SQL injection, and supports transactions.
- GD: comes with PHP. I use it to resize photos and remove EXIF data.
- Polling instead of WebSockets: Apache + PHP can't easily keep connections open. The TV just asks the server every 3 seconds whether there's anything new. If the WiFi drops it keeps trying.
- Photos saved as files, not in the database: keeps the database small. Only the file name is in the database.

## How it works

```mermaid
flowchart LR
    Phone["Visitor phone (index.php)"] -- "name, email, photos" --> Upload["upload.php"]
    Upload -- "check + resize" --> Files[("storage/uploads")]
    Upload -- "save info" --> DB[("MySQL")]
    TV["TV (display.php)"] -- "every 3 sec" --> Queue["api/queue.php"]
    Queue --> DB
    TV -- "load image" --> Photo["photo.php"]
    Photo --> Files
    Phone -. "delete code" .-> Delete["delete.php"]
    Delete --> DB
    Delete --> Files
```

## Upload flow

```mermaid
sequenceDiagram
    participant V as Phone
    participant U as upload.php
    participant DB as MySQL
    participant T as TV

    V->>U: submit form
    U->>U: check name, email, consent, files
    U->>U: resize photos and save as jpg
    U->>DB: find or create visitor (by email hash)
    U->>DB: save upload + photos
    U-->>V: success page with delete code
    T->>DB: any new uploads? (every 3 sec)
    DB-->>T: new photos + old photos of that visitor
    T->>T: show each photo for 8 sec
```

## Database

```mermaid
erDiagram
    visitors ||--o{ uploads : has
    uploads ||--|{ photos : has
    visitors ||--o{ photos : has

    visitors {
        int id PK
        char email_hash "unique"
        varchar display_name
        int visit_count
        datetime first_seen_at
        datetime last_seen_at
    }
    uploads {
        int id PK
        int visitor_id FK
        varchar consent_version
        datetime consent_given_at
        char delete_token_hash "unique"
        datetime created_at
    }
    photos {
        int id PK
        int upload_id FK
        int visitor_id FK
        varchar filename "random name"
        smallint width
        smallint height
        int size_bytes
        varchar original_mime
        datetime created_at
    }
```

- visitors: one row per person.
- uploads: one row per form submission. It stores the consent time and the hash of the delete code.
- photos: one row per photo file. `visitor_id` is stored here too, so getting all old photos of a visitor is one simple query.
- All foreign keys are `ON DELETE CASCADE`, so deleting a visitor also deletes their uploads and photos.

## Important parts

Returning visitor: email → lowercase → HMAC hash → look it up in `visitors.email_hash`. I use `INSERT ... ON DUPLICATE KEY UPDATE` so creating or finding the visitor happens in one query. Two uploads with the same email at the same time can't create duplicates.

Many uploads at once:
- File names are random, so there are no collisions.
- Photos are resized before the transaction starts, so the database is locked for a very short time.
- If MySQL gives a deadlock error, the upload is retried.
- The slideshow asks for uploads newer than the last one it saw, plus anything from the last 60 seconds. Auto increment IDs are given out before the commit, so upload #11 can become visible before #10. Without the 60-second look-back, #10 would be skipped. The TV ignores uploads it has already seen.

Security:
- File type is checked from the file content, then the image is fully re-saved by GD, so any hidden code in it is removed.
- Photos are stored outside `public/`, and `.htaccess` blocks the folder.
- The TV page, the queue API and photo.php all need the display key.
- CSRF token on forms, `htmlspecialchars` when printing user input, prepared statements for all queries.
