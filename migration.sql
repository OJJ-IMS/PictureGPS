-- =====================================================================
-- Photo Evidence Module — Database Migration
-- =====================================================================
-- Adds three tables required by the Photo Evidence module:
--   photo_evidence_folders       — sub-folders within a project
--   photo_evidence_photos        — individual photo records (original + watermarked)
--   photo_evidence_share_tokens  — time-limited tokens for public read-only links
--
-- INTEGRATION NOTE
-- ----------------
-- This migration intentionally does NOT add foreign-key constraints to the
-- existing IMS `project` or `users` tables. IMS is a multi-client platform
-- where the existing schemas may differ slightly across client servers.
-- The application layer enforces referential integrity using client_id and
-- project_id scoping on every query (see includes/db_schema.php).
--
-- All tables: InnoDB engine, utf8mb4 charset, utf8mb4_unicode_ci collation.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- photo_evidence_folders
-- ---------------------------------------------------------------------
-- A user-defined sub-folder inside a project (e.g. "Phase 1",
-- "North Elevation"). The label is shown in the UI; the id is used
-- in URLs and filesystem paths.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `photo_evidence_folders` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `project_id` INT UNSIGNED NOT NULL,
    `client_id`  INT UNSIGNED NOT NULL,
    `label`      VARCHAR(255) NOT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pef_project`  (`project_id`),
    KEY `idx_pef_client`   (`client_id`),
    KEY `idx_pef_scope`    (`client_id`, `project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- photo_evidence_photos
-- ---------------------------------------------------------------------
-- One row per uploaded photo. Stores filenames (not full paths) for
-- both the original upload and the watermarked variant. Real files
-- live under /uploads/photo_evidence/{client_id}/{project_id}/{folder_id}/
--
-- is_verified = 1 when GPS + timestamp came from the live capture flow
-- is_verified = 0 when GPS/time were taken from EXIF data of an
--                 existing gallery image (less trustworthy)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `photo_evidence_photos` (
    `id`                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `folder_id`            INT UNSIGNED  NOT NULL,
    `project_id`           INT UNSIGNED  NOT NULL,
    `client_id`            INT UNSIGNED  NOT NULL,
    `user_id`              INT UNSIGNED  NOT NULL,
    `user_name`            VARCHAR(255)  NOT NULL,
    `filename_original`    VARCHAR(255)  NOT NULL,
    `filename_watermarked` VARCHAR(255)  NOT NULL,
    `notes`                TEXT          NULL,
    `latitude`             DECIMAL(10,7) NULL,
    `longitude`            DECIMAL(10,7) NULL,
    `captured_at`          DATETIME      NULL,
    `is_verified`          TINYINT(1)    NOT NULL DEFAULT 0,
    `created_at`           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pep_folder`   (`folder_id`),
    KEY `idx_pep_project`  (`project_id`),
    KEY `idx_pep_client`   (`client_id`),
    KEY `idx_pep_user`     (`user_id`),
    KEY `idx_pep_captured` (`captured_at`),
    KEY `idx_pep_scope`    (`client_id`, `project_id`, `folder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- photo_evidence_share_tokens
-- ---------------------------------------------------------------------
-- A token grants public read-only access to a single project folder
-- until expires_at. share.php validates the token before rendering.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `photo_evidence_share_tokens` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folder_id`  INT UNSIGNED NOT NULL,
    `project_id` INT UNSIGNED NOT NULL,
    `token`      VARCHAR(64)  NOT NULL,
    `expires_at` DATETIME     NOT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_pest_token` (`token`),
    KEY `idx_pest_folder`        (`folder_id`),
    KEY `idx_pest_project`       (`project_id`),
    KEY `idx_pest_expires`       (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
