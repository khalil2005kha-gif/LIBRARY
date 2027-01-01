<?php

declare(strict_types=1);

function loadLocalEnvFile(string $envPath): void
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

loadLocalEnvFile(__DIR__ . '/../.env');

return [
    'driver'       => (string) (getenv('MAIL_DRIVER') ?: 'auto'),
    'host'         => (string) (getenv('MAIL_HOST') ?: ''),
    'port'         => (int) (getenv('MAIL_PORT') ?: 587),
    'encryption'   => strtolower((string) (getenv('MAIL_ENCRYPTION') ?: 'tls')),
    'username'     => (string) (getenv('MAIL_USERNAME') ?: ''),
    'password'     => (string) (getenv('MAIL_PASSWORD') ?: ''),
    'from_address' => (string) (getenv('MAIL_FROM_ADDRESS') ?: 'no-reply@khalil-library.local'),
    'from_name'    => (string) (getenv('MAIL_FROM_NAME') ?: 'KHALIL LIBRARY'),
];
