-- Visitor Photo Slideshow schema
-- Import via phpMyAdmin (Import tab) or: mysql -u root < sql/schema.sql
-- Works on MySQL 8 and MariaDB 10.4+ (the version bundled with XAMPP).

CREATE DATABASE IF NOT EXISTS visitor_slideshow
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE visitor_slideshow;

-- One row per person. We never store the raw email: only an HMAC of it,
-- which is enough to recognise a returning visitor but useless if leaked.
CREATE TABLE IF NOT EXISTS visitors (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_hash    CHAR(64)     NOT NULL,
  display_name  VARCHAR(50)  NOT NULL,
  visit_count   INT UNSIGNED NOT NULL DEFAULT 1,
  first_seen_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_visitors_email_hash (email_hash)
) ENGINE=InnoDB;

-- One row per form submission (= one "visit"). Holds the consent record
-- and the hash of the private delete code given to the visitor.
CREATE TABLE IF NOT EXISTS uploads (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id           INT UNSIGNED NOT NULL,
  consent_version      VARCHAR(20)  NOT NULL,
  consent_given_at     DATETIME     NOT NULL,
  delete_token_hash    CHAR(64)     NOT NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_uploads_token (delete_token_hash),
  KEY idx_uploads_visitor (visitor_id),
  KEY idx_uploads_created (created_at),
  CONSTRAINT fk_uploads_visitor FOREIGN KEY (visitor_id)
    REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One row per stored image file (files live in storage/uploads/).
CREATE TABLE IF NOT EXISTS photos (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  upload_id      INT UNSIGNED      NOT NULL,
  visitor_id     INT UNSIGNED      NOT NULL,
  filename       VARCHAR(64)       NOT NULL,
  width          SMALLINT UNSIGNED NOT NULL,
  height         SMALLINT UNSIGNED NOT NULL,
  size_bytes     INT UNSIGNED      NOT NULL,
  original_mime  VARCHAR(20)       NOT NULL,
  created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_photos_filename (filename),
  KEY idx_photos_upload (upload_id),
  KEY idx_photos_visitor_created (visitor_id, created_at),
  CONSTRAINT fk_photos_upload FOREIGN KEY (upload_id)
    REFERENCES uploads(id) ON DELETE CASCADE,
  CONSTRAINT fk_photos_visitor FOREIGN KEY (visitor_id)
    REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;
