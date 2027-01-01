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

    echo "[1/3] Inspecting `users.id` and `books.id` column types...\n";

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

    $colStmt->execute([':db' => $dbName, ':table' => 'books', ':col' => 'id']);
    $bookIdType = $colStmt->fetchColumn();
    if (!$bookIdType) {
        fwrite(STDERR, "Error: `books.id` column not found in database `{$dbName}`.\n");
        exit(1);
    }

    echo "      Detected `users.id`: {$userIdType}, `books.id`: {$bookIdType}\n";

    echo "[2/3] Checking if `user_book_lists` table already exists...\n";
    $tblStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table'
    );
    $tblStmt->execute([':db' => $dbName, ':table' => 'user_book_lists']);

    if ((int) $tblStmt->fetchColumn() === 0) {
        echo "[3/3] Creating `user_book_lists` table...\n";
        $sql = sprintf(
            'CREATE TABLE `user_book_lists` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` %s NOT NULL,
                `book_id` %s NOT NULL,
                `list_type` ENUM(\'favorite\', \'want_to_read\') NOT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $userIdType,
            $bookIdType
        );
        $pdo->exec($sql);
        echo "      Created `user_book_lists` table successfully.\n";
    } else {
        echo "[3/3] Table `user_book_lists` already exists. Skipping.\n";
    }

    echo "\nBookmarks & Reading List migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
