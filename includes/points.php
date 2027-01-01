<?php

declare(strict_types=1);

const POINTS_FOR_COMMENT            = 10;
const POINTS_FOR_RATING             = 2;
const POINTS_FOR_COMMUNITY_POST     = 5;
const POINTS_FOR_COMMUNITY_COMMENT  = 2;
const POINTS_FOR_COMMUNITY_REACTION = 1;

const POINTS_ACTIVITY_COMMENT            = 'comment';
const POINTS_ACTIVITY_RATING             = 'rating';
const POINTS_ACTIVITY_COMMUNITY_POST     = 'community_post';
const POINTS_ACTIVITY_COMMUNITY_COMMENT  = 'community_comment';
const POINTS_ACTIVITY_COMMUNITY_REACTION = 'community_reaction';

function getPointsForActivity(string $activityType): int
{
    return match ($activityType) {
        POINTS_ACTIVITY_COMMENT            => POINTS_FOR_COMMENT,
        POINTS_ACTIVITY_RATING             => POINTS_FOR_RATING,
        POINTS_ACTIVITY_COMMUNITY_POST     => POINTS_FOR_COMMUNITY_POST,
        POINTS_ACTIVITY_COMMUNITY_COMMENT  => POINTS_FOR_COMMUNITY_COMMENT,
        POINTS_ACTIVITY_COMMUNITY_REACTION => POINTS_FOR_COMMUNITY_REACTION,
        default                            => 0,
    };
}

function awardUserPoints(PDO $pdo, int $userId, string $activityType, int $referenceId): array
{
    $points = getPointsForActivity($activityType);

    if ($userId <= 0 || $referenceId <= 0 || $points <= 0) {
        return [
            'awarded' => false,
            'points'  => 0,
            'reason'  => 'invalid_input',
        ];
    }

    $startedTransaction = false;

    try {
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        $checkStmt = $pdo->prepare(
            'SELECT id
             FROM points_transactions
             WHERE user_id = :user_id
               AND activity_type = :activity_type
               AND reference_id = :reference_id
             LIMIT 1'
        );
        $checkStmt->execute([
            ':user_id'       => $userId,
            ':activity_type' => $activityType,
            ':reference_id'  => $referenceId,
        ]);

        if ($checkStmt->fetchColumn() !== false) {
            if ($startedTransaction) {
                $pdo->rollBack();
            }
            return [
                'awarded' => false,
                'points'  => 0,
                'reason'  => 'duplicate',
            ];
        }

        $insertStmt = $pdo->prepare(
            'INSERT INTO points_transactions (user_id, points, activity_type, reference_id)
             VALUES (:user_id, :points, :activity_type, :reference_id)'
        );
        $insertStmt->execute([
            ':user_id'       => $userId,
            ':points'        => $points,
            ':activity_type' => $activityType,
            ':reference_id'  => $referenceId,
        ]);

        $updateStmt = $pdo->prepare(
            'UPDATE users
             SET total_points = total_points + :points
             WHERE id = :user_id'
        );
        $updateStmt->execute([
            ':points'  => $points,
            ':user_id' => $userId,
        ]);

        if ($updateStmt->rowCount() !== 1) {

            $existsStmt = $pdo->prepare('SELECT 1 FROM users WHERE id = :user_id LIMIT 1');
            $existsStmt->execute([':user_id' => $userId]);
            if ($existsStmt->fetchColumn() === false) {
                if ($startedTransaction) {
                    $pdo->rollBack();
                }
                return [
                    'awarded' => false,
                    'points'  => 0,
                    'reason'  => 'user_not_found',
                ];
            }
        }

        if ($startedTransaction) {
            $pdo->commit();
        }

        return [
            'awarded' => true,
            'points'  => $points,
            'reason'  => 'awarded',
        ];
    } catch (PDOException $e) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $mysqlErrCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
        if ($mysqlErrCode === 1062) {
            return [
                'awarded' => false,
                'points'  => 0,
                'reason'  => 'duplicate',
            ];
        }

        error_log('Points award error: ' . $e->getMessage());
        return [
            'awarded' => false,
            'points'  => 0,
            'reason'  => 'error',
        ];
    }
}

function awardCommentPoints(PDO $pdo, int $userId, int $commentId): array
{
    return awardUserPoints($pdo, $userId, POINTS_ACTIVITY_COMMENT, $commentId);
}

function awardRatingPoints(PDO $pdo, int $userId, int $bookId): array
{
    return awardUserPoints($pdo, $userId, POINTS_ACTIVITY_RATING, $bookId);
}

function awardCommunityPostPoints(PDO $pdo, int $userId, int $postId): array
{
    return awardUserPoints($pdo, $userId, POINTS_ACTIVITY_COMMUNITY_POST, $postId);
}

function awardCommunityCommentPoints(PDO $pdo, int $userId, int $commentId): array
{
    return awardUserPoints($pdo, $userId, POINTS_ACTIVITY_COMMUNITY_COMMENT, $commentId);
}

function awardCommunityReactionPoints(PDO $pdo, int $userId, int $postId): array
{
    return awardUserPoints($pdo, $userId, POINTS_ACTIVITY_COMMUNITY_REACTION, $postId);
}

function hasEarnedBookRatingPoints(PDO $pdo, int $userId, int $bookId): bool
{
    if ($userId <= 0 || $bookId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1
         FROM points_transactions
         WHERE user_id = :user_id
           AND activity_type = :activity_type
           AND reference_id = :reference_id
         LIMIT 1'
    );
    $stmt->execute([
        ':user_id'       => $userId,
        ':activity_type' => POINTS_ACTIVITY_RATING,
        ':reference_id'  => $bookId,
    ]);

    return $stmt->fetchColumn() !== false;
}

function getUserPointsSummary(PDO $pdo, int $userId): array
{
    $default = [
        'total_points'   => 0,
        'comments_count' => 0,
        'ratings_count'  => 0,
        'rank'           => 0,
    ];

    if ($userId <= 0) {
        return $default;
    }

    $userStmt = $pdo->prepare('SELECT total_points FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $userId]);
    $totalPoints = $userStmt->fetchColumn();

    if ($totalPoints === false) {
        return $default;
    }
    $totalPoints = (int) $totalPoints;

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM book_comments WHERE user_id = :id AND status = 'approved'");
    $cStmt->execute([':id' => $userId]);
    $commentsCount = (int) $cStmt->fetchColumn();

    $rStmt = $pdo->prepare('SELECT COUNT(*) FROM book_ratings WHERE user_id = :id');
    $rStmt->execute([':id' => $userId]);
    $ratingsCount = (int) $rStmt->fetchColumn();

    $rankStmt = $pdo->prepare(
        'SELECT COUNT(*) + 1
         FROM users
         WHERE total_points > :points
            OR (total_points = :points_tie AND id < :id)'
    );
    $rankStmt->execute([
        ':points'     => $totalPoints,
        ':points_tie' => $totalPoints,
        ':id'         => $userId,
    ]);
    $rank = (int) $rankStmt->fetchColumn();

    return [
        'total_points'   => $totalPoints,
        'comments_count' => $commentsCount,
        'ratings_count'  => $ratingsCount,
        'rank'           => $rank,
    ];
}

function getUserPointsHistory(PDO $pdo, int $userId, int $limit = 20): array
{
    if ($userId <= 0) {
        return [];
    }

    $limit = max(1, min(100, $limit));

    $stmt = $pdo->prepare(
        'SELECT id, user_id, points, activity_type, reference_id, created_at
         FROM points_transactions
         WHERE user_id = :user_id
         ORDER BY created_at DESC, id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
