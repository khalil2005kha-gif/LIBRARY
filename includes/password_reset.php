<?php

declare(strict_types=1);

const PASSWORD_RESET_TOKEN_BYTES        = 32;
const PASSWORD_RESET_EXPIRY_MINUTES     = 30;
const PASSWORD_RESET_COOLDOWN_SECONDS   = 60;
const PASSWORD_RESET_MAX_PER_WINDOW     = 3;
const PASSWORD_RESET_WINDOW_MINUTES     = 15;
const PASSWORD_RESET_SESSION_MAX_WINDOW = 5;
const PASSWORD_RESET_MIN_PASSWORD_LEN   = 6;

function hashPasswordResetToken(string $rawToken): string
{
    return hash('sha256', $rawToken);
}

function isValidResetTokenFormat(string $rawToken): bool
{
    return preg_match('/^[a-f0-9]{64}$/i', $rawToken) === 1;
}

function isSessionResetRateLimited(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }

    $now = time();
    $windowStart = $now - (PASSWORD_RESET_WINDOW_MINUTES * 60);
    $attempts = $_SESSION['password_reset_attempts'] ?? [];

    if (!is_array($attempts)) {
        $attempts = [];
    }

    $attempts = array_values(array_filter(
        $attempts,
        static fn($ts): bool => is_int($ts) && $ts >= $windowStart
    ));

    $_SESSION['password_reset_attempts'] = $attempts;

    return count($attempts) >= PASSWORD_RESET_SESSION_MAX_WINDOW;
}

function recordSessionResetAttempt(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $now = time();
    $windowStart = $now - (PASSWORD_RESET_WINDOW_MINUTES * 60);
    $attempts = $_SESSION['password_reset_attempts'] ?? [];

    if (!is_array($attempts)) {
        $attempts = [];
    }

    $attempts = array_values(array_filter(
        $attempts,
        static fn($ts): bool => is_int($ts) && $ts >= $windowStart
    ));
    $attempts[] = $now;

    $_SESSION['password_reset_attempts'] = $attempts;
}

function isUserResetRateLimited(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS recent_count,
            MAX(created_at) AS last_created_at
         FROM password_resets
         WHERE user_id = :user_id
           AND created_at >= DATE_SUB(NOW(), INTERVAL :window_minutes MINUTE)'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':window_minutes', PASSWORD_RESET_WINDOW_MINUTES, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch();
    if (!$row) {
        return false;
    }

    if ((int) $row['recent_count'] >= PASSWORD_RESET_MAX_PER_WINDOW) {
        return true;
    }

    if (!empty($row['last_created_at'])) {
        $cooldownStmt = $pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, :last_created, NOW()) AS elapsed_seconds'
        );
        $cooldownStmt->execute([':last_created' => $row['last_created_at']]);
        $elapsed = (int) $cooldownStmt->fetchColumn();
        if ($elapsed < PASSWORD_RESET_COOLDOWN_SECONDS) {
            return true;
        }
    }

    return false;
}

function createPasswordResetToken(PDO $pdo, string $email): ?array
{
    $userStmt = $pdo->prepare(
        'SELECT id, name, email FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1'
    );
    $userStmt->execute([':email' => trim($email)]);
    $user = $userStmt->fetch();

    if (!$user) {
        return null;
    }

    $userId = (int) $user['id'];

    if (isUserResetRateLimited($pdo, $userId)) {
        return null;
    }

    $rawToken = bin2hex(random_bytes(PASSWORD_RESET_TOKEN_BYTES));
    $tokenHash = hashPasswordResetToken($rawToken);

    try {
        $pdo->beginTransaction();

        $invalidateStmt = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL'
        );
        $invalidateStmt->execute([':user_id' => $userId]);

        $insertStmt = $pdo->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at, created_at)
             VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL :expiry_minutes MINUTE), NOW())'
        );
        $insertStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $insertStmt->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $insertStmt->bindValue(':expiry_minutes', PASSWORD_RESET_EXPIRY_MINUTES, PDO::PARAM_INT);
        $insertStmt->execute();

        $pdo->commit();

        return [
            'user' => [
                'id'    => $userId,
                'name'  => (string) $user['name'],
                'email' => (string) $user['email'],
            ],
            'token'           => $rawToken,
            'expires_minutes' => PASSWORD_RESET_EXPIRY_MINUTES,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Password reset token creation failed: ' . $e->getMessage());
        return null;
    }
}

function validatePasswordResetToken(PDO $pdo, string $rawToken): ?array
{
    $rawToken = trim($rawToken);
    if (!isValidResetTokenFormat($rawToken)) {
        return null;
    }

    $tokenHash = hashPasswordResetToken($rawToken);

    $stmt = $pdo->prepare(
        'SELECT pr.id, pr.user_id, u.name, u.email
         FROM password_resets pr
         INNER JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = :token_hash
           AND pr.used_at IS NULL
           AND pr.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([':token_hash' => $tokenHash]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id'      => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'name'    => (string) $row['name'],
        'email'   => (string) $row['email'],
    ];
}

function completePasswordReset(PDO $pdo, string $rawToken, string $newPassword): bool
{
    $rawToken = trim($rawToken);
    if (!isValidResetTokenFormat($rawToken)) {
        return false;
    }

    $tokenHash = hashPasswordResetToken($rawToken);

    try {
        $pdo->beginTransaction();

        $selectStmt = $pdo->prepare(
            'SELECT id, user_id
             FROM password_resets
             WHERE token_hash = :token_hash
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1
             FOR UPDATE'
        );
        $selectStmt->execute([':token_hash' => $tokenHash]);
        $resetRow = $selectStmt->fetch();

        if (!$resetRow) {
            $pdo->rollBack();
            return false;
        }

        $resetId = (int) $resetRow['id'];
        $userId = (int) $resetRow['user_id'];

        $consumeStmt = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = NOW()
             WHERE id = :id AND used_at IS NULL'
        );
        $consumeStmt->execute([':id' => $resetId]);

        if ($consumeStmt->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }

        $cleanupStmt = $pdo->prepare(
            'UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL'
        );
        $cleanupStmt->execute([':user_id' => $userId]);

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $updateUserStmt = $pdo->prepare(
            'UPDATE users SET password = :password WHERE id = :user_id'
        );
        $updateUserStmt->execute([
            ':password' => $passwordHash,
            ':user_id'  => $userId,
        ]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Password reset completion failed: ' . $e->getMessage());
        return false;
    }
}

function buildPasswordResetUrl(string $rawToken): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $isLocalHost = in_array($host, ['localhost', '127.0.0.1'], true)
        || str_starts_with($host, 'localhost:')
        || str_starts_with($host, '127.0.0.1:');

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || !$isLocalHost
    );

    $scheme = $isHttps ? 'https' : 'http';
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $basePath = $scriptDir === '/' ? '' : rtrim($scriptDir, '/');

    return sprintf(
        '%s://%s%s/reset-password.php?token=%s',
        $scheme,
        $host,
        $basePath,
        urlencode($rawToken)
    );
}
