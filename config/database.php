<?php

if (!function_exists('loadDbEnvFile')) {
    function loadDbEnvFile(string $envPath): void
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            if ($key === '' || preg_match('/^[A-Z0-9_]+$/i', $key) !== 1) {
                continue;
            }
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"') && strlen($val) >= 2)
                || (str_starts_with($val, "'") && str_ends_with($val, "'") && strlen($val) >= 2)
            ) {
                $val = substr($val, 1, -1);
            }
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

loadDbEnvFile(__DIR__ . '/../.env');

define('DB_HOST', getenv('DB_HOST') !== false ? (string) getenv('DB_HOST') : 'localhost');
define('DB_NAME', getenv('DB_NAME') !== false ? (string) getenv('DB_NAME') : 'khalil_library');
define('DB_USER', getenv('DB_USER') !== false ? (string) getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');
define('DB_CHARSET', getenv('DB_CHARSET') !== false ? (string) getenv('DB_CHARSET') : 'utf8mb4');

function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {

        error_log('Database connection error: ' . $e->getMessage());
        http_response_code(500);
        exit('حدث خطأ في الاتصال بقاعدة البيانات. يرجى المحاولة لاحقاً.');
    }
}
