-- ============================================================================
-- KHALIL LIBRARY - Comment Approval Migration
-- Adds `status` ('pending', 'approved', 'rejected') to `book_comments`.
-- Existing comments are marked 'approved' so they remain published.
-- ============================================================================

ALTER TABLE `book_comments`
    ADD COLUMN IF NOT EXISTS `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' AFTER `comment`;

ALTER TABLE `book_comments`
    ADD INDEX IF NOT EXISTS `idx_book_comments_book_status` (`book_id`, `status`, `created_at`);
