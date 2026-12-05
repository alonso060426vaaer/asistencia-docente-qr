<?php
require_once __DIR__ . '/config.php';

function prBase64UrlEncode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function generatePasswordResetSelector(): string
{
    return bin2hex(random_bytes(10));
}

function generatePasswordResetValidator(): string
{
    return prBase64UrlEncode(random_bytes(32));
}

function hashPasswordResetValidator(string $validator): string
{
    return hash('sha256', $validator);
}

function getRequestIp(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return substr($ip, 0, 45);
}

function getUserAgent(): string
{
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    return substr($ua, 0, 255);
}

function buildAppBaseUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

    return $scheme . '://' . $host . $basePath;
}

function passwordResetExpiresAt(int $ttlMinutes = 30): string
{
    $ttl = max(5, $ttlMinutes);
    return date('Y-m-d H:i:s', time() + ($ttl * 60));
}

function isPasswordResetRateLimited($conn, string $email, string $ip): bool
{
    $maxEmail = defined('PASSWORD_RESET_MAX_PER_HOUR_PER_EMAIL') ? (int) PASSWORD_RESET_MAX_PER_HOUR_PER_EMAIL : 5;
    $maxIp = defined('PASSWORD_RESET_MAX_PER_HOUR_PER_IP') ? (int) PASSWORD_RESET_MAX_PER_HOUR_PER_IP : 10;

    /* Con las funciones de db.php: sirve igual con MySQL y con PostgreSQL. */
    if (!($conn instanceof mysqli)) {
        return dbCountPasswordResetsByEmailLastHour($conn, $email) >= $maxEmail
            || dbCountPasswordResetsByIpLastHour($conn, $ip) >= $maxIp;
    }

    $stmtEmail = $conn->prepare(
        'SELECT COUNT(*) AS c
         FROM password_resets
         WHERE requested_email = ?
           AND created_at >= (NOW() - INTERVAL 1 HOUR)'
    );
    if ($stmtEmail) {
        $stmtEmail->bind_param('s', $email);
        $stmtEmail->execute();
        $res = $stmtEmail->get_result();
        $row = $res ? $res->fetch_assoc() : ['c' => 0];
        $stmtEmail->close();
        if ((int) ($row['c'] ?? 0) >= $maxEmail) {
            return true;
        }
    }

    $stmtIp = $conn->prepare(
        'SELECT COUNT(*) AS c
         FROM password_resets
         WHERE requested_ip = ?
           AND created_at >= (NOW() - INTERVAL 1 HOUR)'
    );
    if ($stmtIp) {
        $stmtIp->bind_param('s', $ip);
        $stmtIp->execute();
        $res = $stmtIp->get_result();
        $row = $res ? $res->fetch_assoc() : ['c' => 0];
        $stmtIp->close();
        if ((int) ($row['c'] ?? 0) >= $maxIp) {
            return true;
        }
    }

    return false;
}

function isInResetCooldown($conn, string $email, int $cooldownSeconds): bool
{
    $cooldown = max(10, $cooldownSeconds);

    if (!($conn instanceof mysqli)) {
        $ultimo = dbLastPasswordResetByEmail($conn, $email);
        $lastTs = $ultimo ? strtotime((string) $ultimo['created_at']) : false;
        return $lastTs !== false && (time() - $lastTs) < $cooldown;
    }
    $stmt = $conn->prepare(
        'SELECT created_at
         FROM password_resets
         WHERE requested_email = ?
         ORDER BY id DESC
         LIMIT 1'
    );

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row || empty($row['created_at'])) {
        return false;
    }

    $lastTs = strtotime((string) $row['created_at']);
    if ($lastTs === false) {
        return false;
    }

    return (time() - $lastTs) < $cooldown;
}

function buildResetLink(string $selector, string $validator): string
{
    return buildAppBaseUrl()
        . '/reset_password.php?s=' . urlencode($selector)
        . '&v=' . urlencode($validator);
}

function sendPasswordResetMessage(string $email, string $resetUrl): bool
{
    $mode = defined('PASSWORD_RESET_DELIVERY_MODE') ? (string) PASSWORD_RESET_DELIVERY_MODE : 'log';
    $subject = 'Recuperacion de contraseña';
    $body = "Se solicito restablecer tu contraseña.\n\n"
        . "Abre este enlace (valido por tiempo limitado):\n"
        . $resetUrl . "\n\n"
        . "Si no fuiste tu, ignora este mensaje.";

    if ($mode === 'mail') {
        $fromEmail = defined('PASSWORD_RESET_FROM_EMAIL') ? (string) PASSWORD_RESET_FROM_EMAIL : 'no-reply@localhost';
        $fromName = defined('PASSWORD_RESET_FROM_NAME') ? (string) PASSWORD_RESET_FROM_NAME : 'Sistema';
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
        ];

        $sent = @mail($email, $subject, $body, implode("\r\n", $headers));
        if (defined('PASSWORD_RESET_MAIL_DIAGNOSTIC_LOG') && PASSWORD_RESET_MAIL_DIAGNOSTIC_LOG) {
            logMailerDiagnostic($email, $sent ? 'MAIL_OK' : 'MAIL_FAIL');
        }
        if ($sent) {
            return true;
        }
    }

    if (defined('PASSWORD_RESET_MAIL_DIAGNOSTIC_LOG') && PASSWORD_RESET_MAIL_DIAGNOSTIC_LOG) {
        logMailerDiagnostic($email, 'FALLBACK_LOG_LINK');
    }
    logPasswordResetLink($email, $resetUrl);
    return false;
}

function isStrongPassword(string $password): bool
{
    if (strlen($password) < 8) {
        return false;
    }

    $hasUpper = preg_match('/[A-Z]/', $password) === 1;
    $hasLower = preg_match('/[a-z]/', $password) === 1;
    $hasDigit = preg_match('/\d/', $password) === 1;

    return $hasUpper && $hasLower && $hasDigit;
}

function isSelectorFormatValid(string $selector): bool
{
    return preg_match('/^[a-f0-9]{20}$/', $selector) === 1;
}

function isValidatorFormatValid(string $validator): bool
{
    return preg_match('/^[A-Za-z0-9\-_]{30,120}$/', $validator) === 1;
}

function logPasswordResetLink(string $email, string $url): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $line = sprintf(
        "[%s] reset para %s => %s\n",
        date('Y-m-d H:i:s'),
        $email,
        $url
    );

    @file_put_contents($dir . '/password_reset_links.log', $line, FILE_APPEND | LOCK_EX);
}

function logMailerDiagnostic(string $email, string $status): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $line = sprintf(
        "[%s] %s para %s\n",
        date('Y-m-d H:i:s'),
        $status,
        $email
    );

    @file_put_contents($dir . '/mailer_diagnostic.log', $line, FILE_APPEND | LOCK_EX);
}
