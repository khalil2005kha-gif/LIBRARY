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

    $colStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col'
    );
    $colStmt->execute([
        ':db'    => $dbName,
        ':table' => 'book_comments',
        ':col'   => 'status',
    ]);

    if ((int) $colStmt->fetchColumn() === 0) {
        echo "[1/2] Adding `status` column to `book_comments`...\n";
        $pdo->exec(
            "ALTER TABLE `book_comments`
             ADD COLUMN `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' AFTER `comment`"
        );

        $updated = $pdo->exec("UPDATE `book_comments` SET `status` = 'approved'");
        echo "      Added `status` column and marked {$updated} existing comment(s) as approved.\n";
    } else {
        echo "[1/2] `book_comments.status` already exists. Skipping.\n";
    }

    $idxStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND INDEX_NAME = :idx'
    );
    $idxStmt->execute([
        ':db'    => $dbName,
        ':table' => 'book_comments',
        ':idx'   => 'idx_book_comments_book_status',
    ]);

    if ((int) $idxStmt->fetchColumn() === 0) {
        echo "[2/2] Adding `idx_book_comments_book_status` index...\n";
        $pdo->exec(
            'ALTER TABLE `book_comments`
             ADD INDEX `idx_book_comments_book_status` (`book_id`, `status`, `created_at`)'
        );
        echo "      Added index `idx_book_comments_book_status`.\n";
    } else {
        echo "[2/2] Index `idx_book_comments_book_status` already exists. Skipping.\n";
    }

    echo "\nComment approval migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
