<?php

declare(strict_types=1);

function getMailConfig(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $file = __DIR__ . '/../config/mail.php';
    $loaded = is_file($file) ? (array) require $file : [];

    $config = [
        'driver'       => (string) ($loaded['driver'] ?? 'auto'),
        'host'         => (string) ($loaded['host'] ?? ''),
        'port'         => (int) ($loaded['port'] ?? 587),
        'encryption'   => strtolower((string) ($loaded['encryption'] ?? 'tls')),
        'username'     => (string) ($loaded['username'] ?? ''),
        'password'     => (string) ($loaded['password'] ?? ''),
        'from_address' => (string) ($loaded['from_address'] ?? 'no-reply@khalil-library.local'),
        'from_name'    => (string) ($loaded['from_name'] ?? 'KHALIL LIBRARY'),
    ];

    return $config;
}

function isSmtpConfigured(array $config): bool
{
    return $config['host'] !== ''
        && $config['username'] !== ''
        && $config['password'] !== '';
}

function isPhpMailConfigured(): bool
{
    $sendmailPath = trim((string) ini_get('sendmail_path'));
    if ($sendmailPath !== '') {
        return true;
    }

    $smtp = trim((string) ini_get('SMTP'));
    $from = trim((string) ini_get('sendmail_from'));
    return $smtp !== '' && $smtp !== 'localhost' && $from !== '';
}

function encodeMimeHeader(string $value): string
{
    $clean = str_replace(["\r", "\n"], '', $value);
    return '=?UTF-8?B?' . base64_encode($clean) . '?=';
}

function smtpExpect($socket, array $expectedCodes): bool
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }

    if ($response === '') {
        return false;
    }

    $code = (int) substr($response, 0, 3);
    return in_array($code, $expectedCodes, true);
}

function smtpCommand($socket, string $command, array $expectedCodes): bool
{
    if (fwrite($socket, $command . "\r\n") === false) {
        return false;
    }
    return smtpExpect($socket, $expectedCodes);
}

function sendViaSmtp(
    array $config,
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody
): bool {
    $host = $config['host'];
    $port = $config['port'] > 0 ? $config['port'] : 587;
    $encryption = $config['encryption'];

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';

    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!is_resource($socket)) {
        error_log("SMTP connection failed ({$errno}): {$errstr}");
        return false;
    }

    stream_set_timeout($socket, 15);

    try {
        if (!smtpExpect($socket, [220])) {
            return false;
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9\.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        if (!smtpCommand($socket, "EHLO {$ehloHost}", [250])) {
            return false;
        }

        if ($encryption === 'tls') {
            if (!smtpCommand($socket, 'STARTTLS', [220])) {
                return false;
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                error_log('SMTP STARTTLS negotiation failed.');
                return false;
            }
            if (!smtpCommand($socket, "EHLO {$ehloHost}", [250])) {
                return false;
            }
        }

        if (!smtpCommand($socket, 'AUTH LOGIN', [334])) {
            return false;
        }
        if (!smtpCommand($socket, base64_encode($config['username']), [334])) {
            return false;
        }
        if (!smtpCommand($socket, base64_encode($config['password']), [235])) {
            error_log('SMTP authentication failed.');
            return false;
        }

        $fromAddress = str_replace(["\r", "\n"], '', $config['from_address']);
        $safeToEmail = str_replace(["\r", "\n"], '', $toEmail);

        if (!smtpCommand($socket, "MAIL FROM:<{$fromAddress}>", [250])) {
            return false;
        }
        if (!smtpCommand($socket, "RCPT TO:<{$safeToEmail}>", [250, 251])) {
            return false;
        }
        if (!smtpCommand($socket, 'DATA', [354])) {
            return false;
        }

        $headers = [
            'Date: ' . date('r'),
            'From: ' . encodeMimeHeader($config['from_name']) . " <{$fromAddress}>",
            'To: ' . ($toName !== '' ? encodeMimeHeader($toName) . " <{$safeToEmail}>" : "<{$safeToEmail}>"),
            'Subject: ' . encodeMimeHeader($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];

        $bodyEncoded = chunk_split(base64_encode($htmlBody));

        $message = implode("\r\n", $headers) . "\r\n\r\n" . $bodyEncoded . "\r\n.";

        if (!smtpCommand($socket, $message, [250])) {
            return false;
        }

        smtpCommand($socket, 'QUIT', [221]);
        return true;
    } finally {
        fclose($socket);
    }
}

function sendHtmlEmail(string $toEmail, string $toName, string $subject, string $htmlBody): bool
{
    $config = getMailConfig();
    $driver = $config['driver'];

    if ($driver === 'smtp' || ($driver === 'auto' && isSmtpConfigured($config))) {
        return sendViaSmtp($config, $toEmail, $toName, $subject, $htmlBody);
    }

    if ($driver === 'mail' || ($driver === 'auto' && isPhpMailConfigured())) {
        $fromAddress = str_replace(["\r", "\n"], '', $config['from_address']);
        $safeToEmail = str_replace(["\r", "\n"], '', $toEmail);
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . encodeMimeHeader($config['from_name']) . " <{$fromAddress}>",
        ];
        return @mail($safeToEmail, encodeMimeHeader($subject), $htmlBody, implode("\r\n", $headers));
    }

    error_log('KHALIL LIBRARY mail transport is not configured; password reset email was not dispatched.');
    return false;
}

function buildPasswordResetEmailHtml(
    string $userName,
    string $resetUrl,
    int $expiresMinutes,
    string $lang = 'ar'
): string {
    $isRtl = $lang === 'ar';
    $dir = $isRtl ? 'rtl' : 'ltr';
    $align = $isRtl ? 'right' : 'left';
    $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

    if ($isRtl) {
        $title = 'إعادة تعيين كلمة المرور - KHALIL LIBRARY';
        $greeting = "مرحباً {$safeName}،";
        $intro = 'تلقينا طلباً لإعادة تعيين كلمة المرور الخاصة بحسابك في <strong>KHALIL LIBRARY</strong>.';
        $ctaLabel = 'إعادة تعيين كلمة المرور';
        $expiryNote = "ينتهي هذا الرابط تلقائياً بعد <strong>{$expiresMinutes} دقيقة</strong> ولا يمكن استخدامه إلا مرة واحدة.";
        $fallbackNote = 'إذا لم يعمل الزر أعلاه، انسخ الرابط التالي والصقه في متصفحك:';
        $ignoreNote = 'إذا لم تطلب إعادة تعيين كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان ولن يتم إجراء أي تغيير على حسابك.';
        $footerNote = '© ' . date('Y') . ' KHALIL LIBRARY. جميع الحقوق محفوظة.';
    } else {
        $title = 'Reset Your Password - KHALIL LIBRARY';
        $greeting = "Hello {$safeName},";
        $intro = 'We received a request to reset the password for your <strong>KHALIL LIBRARY</strong> account.';
        $ctaLabel = 'Reset Password';
        $expiryNote = "This link will expire automatically in <strong>{$expiresMinutes} minutes</strong> and can only be used once.";
        $fallbackNote = 'If the button above does not work, copy and paste the following link into your browser:';
        $ignoreNote = 'If you did not request a password reset, you can safely ignore this email and no changes will be made to your account.';
        $footerNote = '© ' . date('Y') . ' KHALIL LIBRARY. All rights reserved.';
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" dir="{$dir}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$title}</title>
</head>
<body style="margin:0;padding:0;background-color:#FDFBF7;font-family:'Cairo',Tahoma,Arial,sans-serif;color:#2A181D;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F0F9FF;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;background-color:#FFFFFF;border:1px solid #E2E8F0;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="background:linear-gradient(135deg,#6B2135,#531828);padding:24px 28px;text-align:center;">
                            <h1 style="margin:0;color:#FFFFFF;font-size:22px;font-weight:800;letter-spacing:0.5px;">KHALIL LIBRARY</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px 28px;text-align:{$align};line-height:1.75;font-size:15px;color:#334155;">
                            <p style="margin:0 0 14px;font-size:17px;font-weight:700;color:#2A181D;">{$greeting}</p>
                            <p style="margin:0 0 22px;">{$intro}</p>
                            <div style="text-align:center;margin:28px 0;">
                                <a href="{$safeUrl}" style="display:inline-block;background-color:#6B2135;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:15px;padding:13px 28px;border-radius:10px;">
                                    {$ctaLabel}
                                </a>
                            </div>
                            <p style="margin:0 0 16px;padding:12px 16px;background-color:#F9F2F4;border:1px solid #DFCBB5;border-radius:10px;color:#6B2135;font-size:14px;">
                                {$expiryNote}
                            </p>
                            <p style="margin:0 0 8px;font-size:13px;color:#64748B;">{$fallbackNote}</p>
                            <p style="margin:0 0 20px;font-size:12px;word-break:break-all;direction:ltr;text-align:left;color:#6B2135;">{$safeUrl}</p>
                            <p style="margin:0;font-size:13px;color:#64748B;border-top:1px solid #E2E8F0;padding-top:16px;">{$ignoreNote}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#F8FAFC;padding:16px 28px;text-align:center;font-size:12px;color:#64748B;border-top:1px solid #E2E8F0;">
                            {$footerNote}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

function sendPasswordResetEmail(
    string $toEmail,
    string $userName,
    string $resetUrl,
    int $expiresMinutes = 30,
    string $lang = 'ar'
): bool {
    $subject = $lang === 'ar'
        ? 'إعادة تعيين كلمة المرور - KHALIL LIBRARY'
        : 'Password Reset Request - KHALIL LIBRARY';

    $htmlBody = buildPasswordResetEmailHtml($userName, $resetUrl, $expiresMinutes, $lang);
    return sendHtmlEmail($toEmail, $userName, $subject, $htmlBody);
}
