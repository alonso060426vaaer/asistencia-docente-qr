<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

function appSecurityKey(): string
{
    return defined('APP_SECURITY_KEY') ? (string) APP_SECURITY_KEY : 'fallback-inseguro';
}

function base64UrlEncode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function base64UrlDecode(string $value): string|false
{
    $padding = strlen($value) % 4;
    if ($padding > 0) {
        $value .= str_repeat('=', 4 - $padding);
    }
    return base64_decode(strtr($value, '-_', '+/'), true);
}

function generateSecureId(): string
{
    return base64UrlEncode(random_bytes(16));
}

function signPayload(string $payload): string
{
    return base64UrlEncode(hash_hmac('sha256', $payload, appSecurityKey(), true));
}

function createQrToken(string $docenteId, int $ttlSeconds): string
{
    $exp = time() + max(60, $ttlSeconds);
    $payload = $docenteId . '|' . $exp;
    $signature = signPayload($payload);
    return base64UrlEncode($payload) . '.' . $signature;
}

function verifyQrToken(string $token): array
{
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return ['ok' => false, 'reason' => 'Formato invalido'];
    }

    $payloadRaw = base64UrlDecode($parts[0]);
    if ($payloadRaw === false) {
        return ['ok' => false, 'reason' => 'Payload invalido'];
    }

    $expected = signPayload($payloadRaw);
    if (!hash_equals($expected, $parts[1])) {
        return ['ok' => false, 'reason' => 'Firma invalida'];
    }

    $pieces = explode('|', $payloadRaw);
    if (count($pieces) !== 2) {
        return ['ok' => false, 'reason' => 'Datos incompletos'];
    }

    $docenteId = $pieces[0];
    $exp = (int) $pieces[1];
    if ($exp < time()) {
        return ['ok' => false, 'reason' => 'QR vencido'];
    }

    return ['ok' => true, 'docente_id' => $docenteId, 'exp' => $exp];
}

function loadDocentes(): array
{
    $conn = openDatabaseConnection();
    if ($conn === null) {
        return [];
    }

    return dbLoadDocentes($conn);
}

function saveDocentes(array $docentes): bool
{
    $conn = openDatabaseConnection();
    if ($conn === null) {
        return false;
    }

    return dbSaveDocentes($conn, $docentes);
}

function loadMarcaciones(): array
{
    $conn = openDatabaseConnection();
    if ($conn === null) {
        return [];
    }

    return dbLoadMarcaciones($conn);
}

function saveMarcaciones(array $marcaciones): bool
{
    $conn = openDatabaseConnection();
    if ($conn === null) {
        return false;
    }

    return dbSaveMarcaciones($conn, $marcaciones);
}

function appendMarcacion(array $entry): bool
{
    $conn = openDatabaseConnection();
    if ($conn === null) {
        return false;
    }

    return dbInsertMarcacion($conn, $entry);
}

function updateMarcacion(int $id, array $entry): bool
{
    if ($id <= 0) {
        return false;
    }

    $conn = openDatabaseConnection();
    if ($conn === null) {
        return false;
    }

    return dbUpdateMarcacion($conn, $id, $entry);
}

function extractDatePart(array $registro): string
{
    $raw = trim((string) ($registro['fecha_hora'] ?? ''));

    if ($raw === '') {
        $rawDate = trim((string) ($registro['fecha'] ?? ''));
        if ($rawDate !== '') {
            return $rawDate;
        }
        return '';
    }

    try {
        $dateTime = new DateTime($raw);
        return $dateTime->format('Y-m-d');
    } catch (Exception $exception) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw, $matches)) {
            return $matches[0];
        }
        return '';
    }
}

function findDocenteById(array $docentes, string $docenteId): ?array
{
    foreach ($docentes as $dni => $doc) {
        if (is_array($doc) && ($doc['id'] ?? '') === $docenteId) {
            return ['dni' => $dni, 'docente' => $doc];
        }
    }
    return null;
}
