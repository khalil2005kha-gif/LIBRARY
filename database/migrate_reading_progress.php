<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This migration script can only be executed from the command line.');
}

require_once __DIR__ . '/../config/database.php';

function getColType(PDO $pdo, string $dbName, string $table, string $column): string
{
    $stmt = $pdo->prepare(
        'SELECT COLUMN_TYPE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col
         LIMIT 1'
    );
    $stmt->execute([':db' => $dbName, ':table' => $table, ':col' => $column]);
    $type = $stmt->fetchColumn();
    if (!$type) {
        throw new RuntimeException("Column `{$table}.{$column}` not found in `{$dbName}`.");
    }
    return (string) $type;
}

try {
    $pdo = getDBConnection();
    $dbName = DB_NAME;

    $bookIdType = getColType($pdo, $dbName, 'books', 'id');
    $userIdType = getColType($pdo, $dbName, 'users', 'id');

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table'
    );
    $tblStmt->execute([':db' => $dbName, ':table' => 'book_reading_progress']);

    if ((int) $tblStmt->fetchColumn() === 0) {
        echo "Creating `book_reading_progress` table...\n";
        $sql = "CREATE TABLE `book_reading_progress` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` {$userIdType} NOT NULL,
            `book_id` {$bookIdType} NOT NULL,
            `current_page` INT UNSIGNED NOT NULL DEFAULT 1,
            `total_pages` INT UNSIGNED NOT NULL DEFAULT 0,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_brp_user_book` (`user_id`, `book_id`),
            KEY `idx_brp_user_updated` (`user_id`, `updated_at`),
            CONSTRAINT `fk_brp_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE,
            CONSTRAINT `fk_brp_book`
                FOREIGN KEY (`book_id`) REFERENCES `books` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $pdo->exec($sql);
        echo "Created `book_reading_progress` successfully.\n";
    } else {
        echo "`book_reading_progress` already exists. Skipping.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
