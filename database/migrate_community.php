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

    echo "[1/3] Inspecting `users.id` column type...\n";
    $colStmt = $pdo->prepare(
        'SELECT COLUMN_TYPE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col
         LIMIT 1'
    );
    $colStmt->execute([':db' => $dbName, ':table' => 'users', ':col' => 'id']);
    $userIdType = $colStmt->fetchColumn();
    if (!$userIdType) {
        fwrite(STDERR, "Error: `users.id` column not found in database `{$dbName}`.\n");
        exit(1);
    }
    echo "      Detected `users.id`: {$userIdType}\n";

    echo "[2/3] Updating `points_transactions.activity_type` ENUM...\n";
    $pdo->exec(
        "ALTER TABLE `points_transactions`
         MODIFY COLUMN `activity_type` ENUM(
             'comment',
             'rating',
             'community_post',
             'community_comment',
             'community_reaction'
         ) NOT NULL"
    );
    echo "      Updated `points_transactions.activity_type`.\n";

    echo "[3/3] Creating community tables if missing...\n";

    $tablesSql = [
        'posts' => sprintf(
            'CREATE TABLE IF NOT EXISTS `posts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` %s NOT NULL,
                `content` TEXT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_posts_created` (`created_at`, `id`),
                KEY `idx_posts_user_created` (`user_id`, `created_at`),
                CONSTRAINT `fk_posts_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'post_images' => 'CREATE TABLE IF NOT EXISTS `post_images` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `post_id` INT UNSIGNED NOT NULL,
            `image_path` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_post_images_post` (`post_id`, `id`),
            CONSTRAINT `fk_post_images_post`
                FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'post_comments' => sprintf(
            'CREATE TABLE IF NOT EXISTS `post_comments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` %s NOT NULL,
                `parent_id` INT UNSIGNED NULL DEFAULT NULL,
                `content` TEXT NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_post_comments_post_parent` (`post_id`, `parent_id`, `created_at`),
                KEY `idx_post_comments_user` (`user_id`),
                KEY `idx_post_comments_parent` (`parent_id`),
                CONSTRAINT `fk_post_comments_post`
                    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_post_comments_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_post_comments_parent`
                    FOREIGN KEY (`parent_id`) REFERENCES `post_comments` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'post_reactions' => sprintf(
            'CREATE TABLE IF NOT EXISTS `post_reactions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` %s NOT NULL,
                `reaction_type` ENUM(\'like\', \'love\', \'haha\', \'wow\', \'sad\', \'support\') NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_post_reaction_user` (`post_id`, `user_id`),
                KEY `idx_post_reactions_post_type` (`post_id`, `reaction_type`),
                KEY `idx_post_reactions_user` (`user_id`),
                CONSTRAINT `fk_post_reactions_post`
                    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_post_reactions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'saved_posts' => sprintf(
            'CREATE TABLE IF NOT EXISTS `saved_posts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` %s NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_saved_post_user` (`post_id`, `user_id`),
                KEY `idx_saved_posts_user_created` (`user_id`, `created_at`),
                CONSTRAINT `fk_saved_posts_post`
                    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_saved_posts_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
        'user_follows' => sprintf(
            'CREATE TABLE IF NOT EXISTS `user_follows` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `follower_id` %s NOT NULL,
                `following_id` %s NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_follow_pair` (`follower_id`, `following_id`),
                KEY `idx_user_follows_following` (`following_id`),
                CONSTRAINT `fk_user_follows_follower`
                    FOREIGN KEY (`follower_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_user_follows_following`
                    FOREIGN KEY (`following_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType,
            $userIdType
        ),
        'post_reports' => sprintf(
            'CREATE TABLE IF NOT EXISTS `post_reports` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` %s NOT NULL,
                `reason` VARCHAR(100) NOT NULL,
                `details` TEXT NULL,
                `status` ENUM(\'pending\', \'resolved\', \'dismissed\') NOT NULL DEFAULT \'pending\',
                `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `resolved_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_post_report_user` (`post_id`, `user_id`),
                KEY `idx_post_reports_status_created` (`status`, `created_at`),
                CONSTRAINT `fk_post_reports_post`
                    FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_post_reports_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        ),
    ];

    foreach ($tablesSql as $name => $sql) {
        $pdo->exec($sql);
        echo "      Ensured table `{$name}`.\n";
    }

    echo "\nCommunity migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
