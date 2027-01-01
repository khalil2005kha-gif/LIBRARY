-- ============================================================================
-- KHALIL LIBRARY - Bookmarks & Reading List Migration
-- Target DBMS: MariaDB 10.x / MySQL
-- Safe & non-destructive: creates `user_book_lists` only if missing.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `user_book_lists` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `list_type` ENUM('favorite', 'want_to_read') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_book_list` (`user_id`, `book_id`, `list_type`),
    KEY `idx_ubl_user_type_created` (`user_id`, `list_type`, `created_at`),
    KEY `idx_ubl_book` (`book_id`),
    CONSTRAINT `fk_user_book_lists_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_user_book_lists_book`
        FOREIGN KEY (`book_id`) REFERENCES `books` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
