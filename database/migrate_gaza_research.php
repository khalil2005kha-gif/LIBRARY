<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This migration script can only be executed from the command line.');
}

require_once __DIR__ . '/../config/database.php';

function gazaMigrationColumnExists(PDO $pdo, string $dbName, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :col'
    );
    $stmt->execute([':db' => $dbName, ':table' => $table, ':col' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    $pdo = getDBConnection();
    $dbName = DB_NAME;

    echo "[1/3] Extending `books` table with optional research metadata columns...\n";
    $bookColumns = [
        'language'         => 'ALTER TABLE `books` ADD COLUMN `language` VARCHAR(10) NULL DEFAULT NULL AFTER `author`',
        'publication_date' => 'ALTER TABLE `books` ADD COLUMN `publication_date` VARCHAR(20) NULL DEFAULT NULL AFTER `language`',
        'page_count'       => 'ALTER TABLE `books` ADD COLUMN `page_count` INT UNSIGNED NULL DEFAULT NULL AFTER `pdf_file`',
        'source_url'       => 'ALTER TABLE `books` ADD COLUMN `source_url` VARCHAR(700) NULL DEFAULT NULL AFTER `purchase_url`',
        'license_info'     => 'ALTER TABLE `books` ADD COLUMN `license_info` VARCHAR(255) NULL DEFAULT NULL AFTER `source_url`',
        'research_item_id' => 'ALTER TABLE `books` ADD COLUMN `research_item_id` INT UNSIGNED NULL DEFAULT NULL AFTER `license_info`',
    ];

    foreach ($bookColumns as $col => $sql) {
        if (!gazaMigrationColumnExists($pdo, $dbName, 'books', $col)) {
            $pdo->exec($sql);
            echo "      Added `books.{$col}`.\n";
        } else {
            echo "      `books.{$col}` already exists.\n";
        }
    }

    echo "[2/3] Creating `gaza_pdf_research` table...\n";
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `gaza_pdf_research` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `external_id` VARCHAR(191) NULL DEFAULT NULL,
            `title` VARCHAR(500) NOT NULL,
            `author_or_org` VARCHAR(255) NOT NULL,
            `publication_date` VARCHAR(20) NULL DEFAULT NULL,
            `language` VARCHAR(10) NOT NULL DEFAULT 'en',
            `description` TEXT NULL,
            `category_id` INT UNSIGNED NULL DEFAULT NULL,
            `topic_tag` VARCHAR(100) NULL DEFAULT NULL,
            `source_name` VARCHAR(150) NOT NULL,
            `source_url` VARCHAR(700) NOT NULL,
            `pdf_url` VARCHAR(700) NULL DEFAULT NULL,
            `license_type` VARCHAR(150) NULL DEFAULT NULL,
            `license_url` VARCHAR(500) NULL DEFAULT NULL,
            `redistribution_allowed` TINYINT(1) NOT NULL DEFAULT 0,
            `page_count` INT UNSIGNED NULL DEFAULT NULL,
            `cover_image` VARCHAR(500) NULL DEFAULT NULL,
            `local_pdf_path` VARCHAR(255) NULL DEFAULT NULL,
            `file_size_bytes` BIGINT UNSIGNED NULL DEFAULT NULL,
            `file_hash_sha256` CHAR(64) NULL DEFAULT NULL,
            `status` ENUM('Discovered','Pending Review','Approved','Published','Rejected','Link Only') NOT NULL DEFAULT 'Discovered',
            `book_id` INT UNSIGNED NULL DEFAULT NULL,
            `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
            `review_notes` TEXT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_gaza_research_source_url` (`source_url`(255)),
            KEY `idx_gaza_research_status` (`status`),
            KEY `idx_gaza_research_hash` (`file_hash_sha256`),
            KEY `idx_gaza_research_book` (`book_id`),
            KEY `idx_gaza_research_cat` (`category_id`),
            KEY `idx_gaza_research_ext` (`external_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "      `gaza_pdf_research` ready.\n";

    echo "[3/3] Seeding Gaza research categories...\n";
    $seedCategories = [
        ['name' => 'تقارير إنسانية وإغاثية', 'description' => 'تقارير الأمم المتحدة والمنظمات الإنسانية حول الأوضاع في قطاع غزة.'],
        ['name' => 'توثيق تاريخي وحروب غزة', 'description' => 'وثائق وتقارير تاريخية عن الحروب والأحداث في قطاع غزة منذ 2008.'],
        ['name' => 'التعليم والصحة في غزة', 'description' => 'دراسات وتقارير حول أثر الحروب على قطاعي التعليم والرعاية الصحية.'],
        ['name' => 'إعادة الإعمار والبنية التحتية', 'description' => 'تقارير الأضرار وإعادة الإعمار والخدمات الأساسية في غزة.'],
        ['name' => 'النزوح والأوضاع المدنية', 'description' => 'تقارير حول النزوح واللاجئين والأثر الاجتماعي والمدني.'],
        ['name' => 'أبحاث ودراسات أكاديمية', 'description' => 'أوراق بحثية ودراسات جامعية محكمة ومفتوحة المصدر حول غزة.'],
    ];

    $checkCatStmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $insCatStmt = $pdo->prepare('INSERT INTO categories (name, description) VALUES (:name, :description)');

    foreach ($seedCategories as $cat) {
        $checkCatStmt->execute([':name' => $cat['name']]);
        if ($checkCatStmt->fetchColumn() === false) {
            $insCatStmt->execute([
                ':name'        => $cat['name'],
                ':description' => $cat['description'],
            ]);
            echo "      Added category: {$cat['name']}\n";
        } else {
            echo "      Category already exists: {$cat['name']}\n";
        }
    }

    echo "Migration completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
