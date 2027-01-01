-- ============================================================================
-- KHALIL COMMUNITY - Private Messaging System Migration (007)
-- Target DBMS: MariaDB 10.x / MySQL
-- Safe & non-destructive: preserves all existing tables and records.
-- ============================================================================

-- 1. Extend `users` table with messaging privacy & presence columns
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `message_privacy` ENUM('everyone', 'followers', 'following', 'nobody') NOT NULL DEFAULT 'everyone' AFTER `total_points`,
    ADD COLUMN IF NOT EXISTS `show_online_status` TINYINT(1) NOT NULL DEFAULT 1 AFTER `message_privacy`,
    ADD COLUMN IF NOT EXISTS `last_seen_at` TIMESTAMP NULL DEFAULT NULL AFTER `show_online_status`;

-- 2. Conversations (1-to-1 canonical pair: user_one_id < user_two_id)
CREATE TABLE IF NOT EXISTS `conversations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_one_id` INT UNSIGNED NOT NULL,
    `user_two_id` INT UNSIGNED NOT NULL,
    `last_message_id` INT UNSIGNED NULL DEFAULT NULL,
    `last_message_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_conversations_pair` (`user_one_id`, `user_two_id`),
    KEY `idx_conversations_user_one_last` (`user_one_id`, `last_message_at`),
    KEY `idx_conversations_user_two_last` (`user_two_id`, `last_message_at`),
    CONSTRAINT `fk_conversations_user_one`
        FOREIGN KEY (`user_one_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_conversations_user_two`
        FOREIGN KEY (`user_two_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Conversation Participants (per-user deletion/hiding & read state)
CREATE TABLE IF NOT EXISTS `conversation_participants` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `conversation_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `last_read_message_id` INT UNSIGNED NULL DEFAULT NULL,
    `cleared_before_id` INT UNSIGNED NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_conv_participant` (`conversation_id`, `user_id`),
    KEY `idx_conv_part_user_deleted` (`user_id`, `deleted_at`),
    CONSTRAINT `fk_conv_part_conversation`
        FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_conv_part_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Messages (text, image, emoji only)
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `conversation_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `message_type` ENUM('text', 'image', 'emoji') NOT NULL DEFAULT 'text',
    `message_content` TEXT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `is_delivered` TINYINT(1) NOT NULL DEFAULT 1,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_messages_conv_id` (`conversation_id`, `id`),
    KEY `idx_messages_conv_read_sender` (`conversation_id`, `is_read`, `sender_id`),
    KEY `idx_messages_sender_created` (`sender_id`, `created_at`),
    CONSTRAINT `fk_messages_conversation`
        FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_messages_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. User Blocks
CREATE TABLE IF NOT EXISTS `user_blocks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `blocker_id` INT UNSIGNED NOT NULL,
    `blocked_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_block_pair` (`blocker_id`, `blocked_id`),
    KEY `idx_user_blocks_blocked` (`blocked_id`),
    CONSTRAINT `fk_user_blocks_blocker`
        FOREIGN KEY (`blocker_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_user_blocks_blocked`
        FOREIGN KEY (`blocked_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Message & Conversation Reports
CREATE TABLE IF NOT EXISTS `message_reports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reporter_id` INT UNSIGNED NOT NULL,
    `reported_user_id` INT UNSIGNED NOT NULL,
    `conversation_id` INT UNSIGNED NOT NULL,
    `message_id` INT UNSIGNED NULL DEFAULT NULL,
    `reason` VARCHAR(100) NOT NULL,
    `details` TEXT NULL,
    `status` ENUM('pending', 'reviewed', 'resolved') NOT NULL DEFAULT 'pending',
    `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
    `admin_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_msg_reports_status_created` (`status`, `created_at`),
    KEY `idx_msg_reports_reporter` (`reporter_id`),
    KEY `idx_msg_reports_reported_user` (`reported_user_id`),
    KEY `idx_msg_reports_conversation` (`conversation_id`),
    CONSTRAINT `fk_msg_reports_reporter`
        FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_msg_reports_reported_user`
        FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_msg_reports_conversation`
        FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_msg_reports_message`
        FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Admin Audit Logs (for moderation access to reported private content)
CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `target_type` VARCHAR(50) NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `details` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_admin_audit_admin_created` (`admin_id`, `created_at`),
    KEY `idx_admin_audit_target` (`target_type`, `target_id`),
    CONSTRAINT `fk_admin_audit_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
