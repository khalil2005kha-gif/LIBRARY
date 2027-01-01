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

    echo "[1/2] Checking `books.reads_count` column...\n";
    $colStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col'
    );
    $colStmt->execute([
        ':db'    => $dbName,
        ':table' => 'books',
        ':col'   => 'reads_count',
    ]);

    if ((int) $colStmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `books` ADD COLUMN `reads_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `purchase_url`');
        echo "      Added `books.reads_count` (INT UNSIGNED NOT NULL DEFAULT 0).\n";
    } else {
        echo "      `books.reads_count` already exists. Skipping.\n";
    }

    echo "[2/2] Checking `idx_books_reads_count` index...\n";
    $idxStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND INDEX_NAME = :idx'
    );
    $idxStmt->execute([
        ':db'    => $dbName,
        ':table' => 'books',
        ':idx'   => 'idx_books_reads_count',
    ]);

    if ((int) $idxStmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `books` ADD INDEX `idx_books_reads_count` (`reads_count`, `id`)');
        echo "      Added index `idx_books_reads_count`.\n";
    } else {
        echo "      Index `idx_books_reads_count` already exists. Skipping.\n";
    }

    echo "\nBook reads count migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
