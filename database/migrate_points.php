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

    echo "[1/4] Inspecting `users` table...\n";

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

    $tpColStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col'
    );
    $tpColStmt->execute([
        ':db'    => $dbName,
        ':table' => 'users',
        ':col'   => 'total_points',
    ]);

    if ((int) $tpColStmt->fetchColumn() === 0) {
        echo "[2/4] Adding `total_points` column to `users`...\n";
        $pdo->exec('ALTER TABLE `users` ADD COLUMN `total_points` INT NOT NULL DEFAULT 0');
        echo "      Added `users.total_points` (INT NOT NULL DEFAULT 0).\n";
    } else {
        echo "[2/4] `users.total_points` already exists. Skipping.\n";
    }

    $idxStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND INDEX_NAME = :idx'
    );
    $idxStmt->execute([
        ':db'    => $dbName,
        ':table' => 'users',
        ':idx'   => 'idx_users_total_points',
    ]);

    if ((int) $idxStmt->fetchColumn() === 0) {
        echo "[3/4] Adding `idx_users_total_points` index on `users`...\n";
        $pdo->exec('ALTER TABLE `users` ADD INDEX `idx_users_total_points` (`total_points`, `id`)');
        echo "      Added index `idx_users_total_points`.\n";
    } else {
        echo "[3/4] Index `idx_users_total_points` already exists. Skipping.\n";
    }

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table'
    );
    $tblStmt->execute([
        ':db'    => $dbName,
        ':table' => 'points_transactions',
    ]);

    if ((int) $tblStmt->fetchColumn() === 0) {
        echo "[4/4] Creating `points_transactions` table...\n";
        $sql = sprintf(
            'CREATE TABLE `points_transactions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` %s NOT NULL,
                `points` INT NOT NULL,
                `activity_type` ENUM(\'comment\', \'rating\') NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType
        );
        $pdo->exec($sql);
        echo "      Created `points_transactions` table successfully.\n";
    } else {
        echo "[4/4] Table `points_transactions` already exists. Skipping.\n";
    }

    echo "\nMigration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
