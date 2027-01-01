<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This migration script can only be executed from the command line.');
}

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = getDBConnection();
    $dbName = DB_NAME;

    echo "[1/3] Inspecting `users.id` and `admins.id` column types...\n";
    $colStmt = $pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_TYPE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME IN (\'users\', \'admins\') AND COLUMN_NAME = \'id\''
    );
    $colStmt->execute([':db' => $dbName]);
    $types = $colStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $userIdType = $types['users'] ?? null;
    $adminIdType = $types['admins'] ?? null;
    if (!$userIdType || !$adminIdType) {
        fwrite(STDERR, "Error: `users.id` or `admins.id` not found in `{$dbName}`.\n");
        exit(1);
    }
    echo "      users.id: {$userIdType}, admins.id: {$adminIdType}\n";

    echo "[2/3] Adding messaging privacy & presence columns to `users` if missing...\n";
    $existingColsStmt = $pdo->prepare(
        'SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = \'users\'
           AND COLUMN_NAME IN (\'message_privacy\', \'show_online_status\', \'last_seen_at\')'
    );
    $existingColsStmt->execute([':db' => $dbName]);
    $existingCols = $existingColsStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('message_privacy', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `message_privacy` ENUM('everyone', 'followers', 'following', 'nobody') NOT NULL DEFAULT 'everyone' AFTER `total_points`");
        echo "      Added `users.message_privacy`.\n";
    }
    if (!in_array('show_online_status', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `show_online_status` TINYINT(1) NOT NULL DEFAULT 1 AFTER `message_privacy`");
        echo "      Added `users.show_online_status`.\n";
    }
    if (!in_array('last_seen_at', $existingCols, true)) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `last_seen_at` TIMESTAMP NULL DEFAULT NULL AFTER `show_online_status`");
        echo "      Added `users.last_seen_at`.\n";
    }

    echo "[3/3] Creating private messaging tables if missing...\n";

    $tablesSql = [
        'conversations' => sprintf(
            'CREATE TABLE IF NOT EXISTS `conversations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_one_id` %s NOT NULL,
                `user_two_id` %s NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType,
            $userIdType
        ),
        'conversation_participants' => sprintf(
            'CREATE TABLE IF NOT EXISTS `conversation_participants` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` INT UNSIGNED NOT NULL,
                `user_id` %s NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'messages' => sprintf(
            'CREATE TABLE IF NOT EXISTS `messages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` INT UNSIGNED NOT NULL,
                `sender_id` %s NOT NULL,
                `message_type` ENUM(\'text\', \'image\', \'emoji\') NOT NULL DEFAULT \'text\',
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'user_blocks' => sprintf(
            'CREATE TABLE IF NOT EXISTS `user_blocks` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `blocker_id` %s NOT NULL,
                `blocked_id` %s NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType,
            $userIdType
        ),
        'message_reports' => sprintf(
            'CREATE TABLE IF NOT EXISTS `message_reports` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reporter_id` %s NOT NULL,
                `reported_user_id` %s NOT NULL,
                `conversation_id` INT UNSIGNED NOT NULL,
                `message_id` INT UNSIGNED NULL DEFAULT NULL,
                `reason` VARCHAR(100) NOT NULL,
                `details` TEXT NULL,
                `status` ENUM(\'pending\', \'reviewed\', \'resolved\') NOT NULL DEFAULT \'pending\',
                `reviewed_by` %s NULL DEFAULT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType,
            $userIdType,
            $adminIdType
        ),
        'admin_audit_logs' => sprintf(
            'CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `admin_id` %s NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $adminIdType
        ),
    ];

    foreach ($tablesSql as $name => $sql) {
        $pdo->exec($sql);
        echo "      Ensured table `{$name}` exists.\n";
    }

    echo "Migration 007 completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
