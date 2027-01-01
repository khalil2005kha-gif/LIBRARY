<?php

declare(strict_types=1);

const BOOK_SORT_OPTIONS = [
    'default',
    'newest',
    'highest_rated',
    'most_read',
    'most_downloaded',
    'title_asc',
    'title_desc',
];

const BOOK_RATING_FILTERS = [0, 4, 3, 2];
const BOOK_AVAILABILITY_FILTERS = ['all', 'pdf', 'no_pdf'];

function normalizeBookCatalogFilters(array $input): array
{
    $q = trim((string) ($input['q'] ?? ''));
    if (mb_strlen($q, 'UTF-8') > 150) {
        $q = mb_substr($q, 0, 150, 'UTF-8');
    }

    $categoryId = isset($input['category_id']) && $input['category_id'] !== '' ? (int) $input['category_id'] : 0;
    if ($categoryId < 0) {
        $categoryId = 0;
    }

    $author = trim((string) ($input['author'] ?? ''));
    if (mb_strlen($author, 'UTF-8') > 150) {
        $author = mb_substr($author, 0, 150, 'UTF-8');
    }

    $minRating = isset($input['min_rating']) && $input['min_rating'] !== '' ? (int) $input['min_rating'] : 0;
    if (!in_array($minRating, BOOK_RATING_FILTERS, true)) {
        $minRating = 0;
    }

    $availability = trim((string) ($input['availability'] ?? 'all'));
    if (!in_array($availability, BOOK_AVAILABILITY_FILTERS, true)) {
        $availability = 'all';
    }

    $sort = trim((string) ($input['sort'] ?? 'default'));
    if (!in_array($sort, BOOK_SORT_OPTIONS, true)) {
        $sort = 'default';
    }

    $page = max(1, (int) ($input['page'] ?? 1));

    return [
        'q'            => $q,
        'category_id'  => $categoryId,
        'author'       => $author,
        'min_rating'   => $minRating,
        'availability' => $availability,
        'sort'         => $sort,
        'page'         => $page,
    ];
}

function getAvailableBookAuthors(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT DISTINCT TRIM(author) AS author_name
         FROM books
         WHERE author IS NOT NULL AND TRIM(author) != ''
         ORDER BY author_name ASC"
    );
    return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
}

function buildBookCatalogQueryParams(array $filters, ?int $overridePage = null): array
{
    $params = [];
    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }
    if ((int) $filters['category_id'] > 0) {
        $params['category_id'] = (int) $filters['category_id'];
    }
    if ($filters['author'] !== '') {
        $params['author'] = $filters['author'];
    }
    if ((int) $filters['min_rating'] > 0) {
        $params['min_rating'] = (int) $filters['min_rating'];
    }
    if ($filters['availability'] !== 'all') {
        $params['availability'] = $filters['availability'];
    }
    if ($filters['sort'] !== 'default') {
        $params['sort'] = $filters['sort'];
    }
    $page = $overridePage ?? (int) $filters['page'];
    if ($page > 1) {
        $params['page'] = $page;
    }
    return $params;
}

function hasActiveBookCatalogFilters(array $filters): bool
{
    return $filters['q'] !== ''
        || (int) $filters['category_id'] > 0
        || $filters['author'] !== ''
        || (int) $filters['min_rating'] > 0
        || $filters['availability'] !== 'all'
        || $filters['sort'] !== 'default';
}

function queryBookCatalog(PDO $pdo, array $filters, int $perPage = 9): array
{
    $perPage = max(1, min(48, $perPage));

    $ratingAggJoin = ' LEFT JOIN (
        SELECT book_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS ratings_count
        FROM book_ratings
        GROUP BY book_id
    ) r ON r.book_id = b.id';

    $baseFrom = ' FROM books b
                  LEFT JOIN categories c ON c.id = b.category_id'
        . $ratingAggJoin;

    $whereParts = ['1=1'];
    $bindings = [];

    if ($filters['q'] !== '') {
        $like = '%' . $filters['q'] . '%';
        $whereParts[] = '(b.title LIKE :q_title OR b.author LIKE :q_author OR b.description LIKE :q_desc OR c.name LIKE :q_cat)';
        $bindings[':q_title'] = [$like, PDO::PARAM_STR];
        $bindings[':q_author'] = [$like, PDO::PARAM_STR];
        $bindings[':q_desc'] = [$like, PDO::PARAM_STR];
        $bindings[':q_cat'] = [$like, PDO::PARAM_STR];
    }

    if ((int) $filters['category_id'] > 0) {
        $whereParts[] = 'b.category_id = :category_id';
        $bindings[':category_id'] = [(int) $filters['category_id'], PDO::PARAM_INT];
    }

    if ($filters['author'] !== '') {
        $whereParts[] = 'TRIM(b.author) = :author';
        $bindings[':author'] = [$filters['author'], PDO::PARAM_STR];
    }

    if ((int) $filters['min_rating'] > 0) {
        $whereParts[] = 'COALESCE(r.ratings_count, 0) > 0 AND COALESCE(r.avg_rating, 0) >= :min_rating';
        $bindings[':min_rating'] = [(int) $filters['min_rating'], PDO::PARAM_INT];
    }

    if ($filters['availability'] === 'pdf') {
        $whereParts[] = "(b.pdf_file IS NOT NULL AND TRIM(b.pdf_file) != '')";
    } elseif ($filters['availability'] === 'no_pdf') {
        $whereParts[] = "(b.pdf_file IS NULL OR TRIM(b.pdf_file) = '')";
    }

    $whereSql = ' WHERE ' . implode(' AND ', $whereParts);

    $countStmt = $pdo->prepare('SELECT COUNT(*)' . $baseFrom . $whereSql);
    foreach ($bindings as $key => [$val, $type]) {
        $countStmt->bindValue($key, $val, $type);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min((int) $filters['page'], $totalPages);
    $offset = ($page - 1) * $perPage;

    $orderBy = match ($filters['sort']) {
        'newest'        => 'b.created_at DESC, b.id DESC',
        'highest_rated' => '(COALESCE(r.ratings_count, 0) > 0) DESC, COALESCE(r.avg_rating, 0) DESC, COALESCE(r.ratings_count, 0) DESC, b.id DESC',
        'most_read'       => 'b.reads_count DESC, b.id DESC',
        'most_downloaded' => 'b.downloads_count DESC, b.id DESC',
        'title_asc'       => 'b.title ASC, b.id ASC',
        'title_desc'    => 'b.title DESC, b.id DESC',
        default         => 'b.id DESC',
    };

    $selectSql = 'SELECT
                    b.id,
                    b.title,
                    b.author,
                    b.description,
                    b.cover_image,
                    b.pdf_file,
                    b.category_id,
                    b.reads_count,
                    b.downloads_count,
                    b.created_at,
                    c.name AS category_name,
                    COALESCE(r.avg_rating, 0) AS avg_rating,
                    COALESCE(r.ratings_count, 0) AS ratings_count'
        . $baseFrom
        . $whereSql
        . ' ORDER BY ' . $orderBy
        . ' LIMIT :limit OFFSET :offset';

    $listStmt = $pdo->prepare($selectSql);
    foreach ($bindings as $key => [$val, $type]) {
        $listStmt->bindValue($key, $val, $type);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();

    return [
        'books'       => $listStmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
        'per_page'    => $perPage,
    ];
}
