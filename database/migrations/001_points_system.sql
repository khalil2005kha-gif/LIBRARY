-- ============================================================================
-- KHALIL LIBRARY - Points System & Leaderboard Migration (Stage 1)
-- Target DBMS: MariaDB 10.x / MySQL
-- Safe & non-destructive: preserves all existing users, books, comments, ratings.
-- ============================================================================

-- 1. Add total_points column and leaderboard index to `users` if missing
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `total_points` INT NOT NULL DEFAULT 0 AFTER `profile_picture`;

ALTER TABLE `users`
    ADD INDEX IF NOT EXISTS `idx_users_total_points` (`total_points`, `id`);

-- 2. Create `points_transactions` table if it does not already exist
-- Note: Ensure `user_id` matches `users.id` type (INT or INT UNSIGNED).
-- If your `users.id` is signed INT, change `INT UNSIGNED` below to `INT`
-- (or run `php database/migrate_points.php` which detects `users.id` type automatically).
CREATE TABLE IF NOT EXISTS `points_transactions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `points` INT NOT NULL,
    `activity_type` ENUM('comment', 'rating') NOT NULL,
    `reference_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_points_user_activity_ref` (`user_id`, `activity_type`, `reference_id`),
    KEY `idx_points_user_created` (`user_id`, `created_at`),
    KEY `idx_points_activity_ref` (`activity_type`, `reference_id`),
    CONSTRAINT `fk_points_transactions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
