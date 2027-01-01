<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This migration script can only be executed from the command line.');
}

require_once __DIR__ . '/../config/database.php';

function columnExists(PDO $pdo, string $dbName, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col'
    );
    $stmt->execute([':db' => $dbName, ':table' => $table, ':col' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function indexExists(PDO $pdo, string $dbName, string $table, string $index): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND INDEX_NAME = :idx'
    );
    $stmt->execute([':db' => $dbName, ':table' => $table, ':idx' => $index]);
    return (int) $stmt->fetchColumn() > 0;
}

function getColumnType(PDO $pdo, string $dbName, string $table, string $column): string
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

    echo "[1/5] Inspecting `books.id` and `users.id` types...\n";
    $bookIdType = getColumnType($pdo, $dbName, 'books', 'id');
    $userIdType = getColumnType($pdo, $dbName, 'users', 'id');
    echo "      books.id: {$bookIdType}, users.id: {$userIdType}\n";

    if (!columnExists($pdo, $dbName, 'books', 'reads_count')) {
        echo "[2/5] Adding `books.reads_count`...\n";
        $pdo->exec('ALTER TABLE `books` ADD COLUMN `reads_count` INT UNSIGNED NOT NULL DEFAULT 0');
    } else {
        echo "[2/5] `books.reads_count` already exists. Skipping.\n";
    }

    if (!columnExists($pdo, $dbName, 'books', 'downloads_count')) {
        echo "[3/5] Adding `books.downloads_count`...\n";
        $pdo->exec('ALTER TABLE `books` ADD COLUMN `downloads_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `reads_count`');
    } else {
        echo "[3/5] `books.downloads_count` already exists. Skipping.\n";
    }

    echo "[4/5] Checking indexes on `books`...\n";
    if (!indexExists($pdo, $dbName, 'books', 'idx_books_reads_count')) {
        $pdo->exec('ALTER TABLE `books` ADD INDEX `idx_books_reads_count` (`reads_count`, `id`)');
        echo "      Added `idx_books_reads_count`.\n";
    }
    if (!indexExists($pdo, $dbName, 'books', 'idx_books_downloads_count')) {
        $pdo->exec('ALTER TABLE `books` ADD INDEX `idx_books_downloads_count` (`downloads_count`, `id`)');
        echo "      Added `idx_books_downloads_count`.\n";
    }

    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table'
    );
    $tblStmt->execute([':db' => $dbName, ':table' => 'book_activity_logs']);

    if ((int) $tblStmt->fetchColumn() === 0) {
        echo "[5/5] Creating `book_activity_logs` table...\n";
        $sql = "CREATE TABLE `book_activity_logs` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `book_id` {$bookIdType} NOT NULL,
            `user_id` {$userIdType} NOT NULL,
            `action_type` ENUM('view', 'download') NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_bal_user_book_action_created` (`user_id`, `book_id`, `action_type`, `created_at`),
            KEY `idx_bal_book_action_created` (`book_id`, `action_type`, `created_at`),
            KEY `idx_bal_user_created` (`user_id`, `created_at`),
            CONSTRAINT `fk_bal_book`
                FOREIGN KEY (`book_id`) REFERENCES `books` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE,
            CONSTRAINT `fk_bal_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $pdo->exec($sql);
        echo "      Created `book_activity_logs`.\n";
    } else {
        echo "[5/5] `book_activity_logs` already exists. Skipping.\n";
    }

    echo "\nReading & download statistics migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
