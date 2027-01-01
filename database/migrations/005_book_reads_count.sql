-- ============================================================================
-- KHALIL LIBRARY - Book Reads Count Migration
-- Target DBMS: MariaDB 10.x / MySQL
-- Safe & non-destructive: adds `reads_count` column and index to `books`.
-- ============================================================================

ALTER TABLE `books`
    ADD COLUMN IF NOT EXISTS `reads_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `purchase_url`;

ALTER TABLE `books`
    ADD INDEX IF NOT EXISTS `idx_books_reads_count` (`reads_count`, `id`);
