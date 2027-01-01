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

    echo "[1/2] Inspecting `users` table...\n";

    $idColStmt = $pdo->prepare(
        'SELECT COLUMN_TYPE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col
         LIMIT 1'
    );
    $idColStmt->execute([
        ':db'    => $dbName,
        ':table' => 'users',
        ':col'   => 'id',
    ]);
    $userIdType = $idColStmt->fetchColumn();

    if (!$userIdType) {
        fwrite(STDERR, "Error: `users.id` column not found in database `{$dbName}`.\n");
        exit(1);
    }

    echo "      Detected `users.id` type: {$userIdType}\n";

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table'
    );
    $tblStmt->execute([
        ':db'    => $dbName,
        ':table' => 'password_resets',
    ]);

    if ((int) $tblStmt->fetchColumn() === 0) {
        echo "[2/2] Creating `password_resets` table...\n";
        $sql = sprintf(
            'CREATE TABLE `password_resets` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` %s NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_password_resets_token_hash` (`token_hash`),
                KEY `idx_password_resets_user_created` (`user_id`, `created_at`),
                KEY `idx_password_resets_user_active` (`user_id`, `used_at`, `expires_at`),
                KEY `idx_password_resets_expires` (`expires_at`),
                CONSTRAINT `fk_password_resets_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                    ON DELETE CASCADE
                    ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        );
        $pdo->exec($sql);
        echo "      Created `password_resets` table successfully.\n";
    } else {
        echo "[2/2] Table `password_resets` already exists. Skipping.\n";
    }

    echo "\nPassword resets migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
