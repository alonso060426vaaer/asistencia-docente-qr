<?php
require_once __DIR__ . '/config.php';

/*
 * DATOS EN LA NUBE (Vercel + Neon PostgreSQL), 26/11/2026.
 * Las MISMAS 27 funciones que db_mysql.php, con lo mismo que devuelven, pero
 * con PDO: en la nube habla con PostgreSQL (Neon) y en las pruebas de esta PC
 * con SQLite. El SQL es el que entienden los dos (las horas se calculan en
 * PHP, no con NOW()), así lo que se prueba aquí es lo que corre allá.
 *
 * La conexión sale sola de las variables que pone Vercel al conectar Neon
 * (DATABASE_URL_UNPOOLED o DATABASE_URL): no hay ninguna clave en el código.
 * Las tablas se crean solas la primera vez.
 * También guarda las SESIONES en la base: en Vercel cada visita puede caer en
 * otra máquina y los archivos de sesión se pierden (el login se caería).
 */

function setDatabaseLastError(string $message): void
{
    $GLOBALS['DB_LAST_ERROR'] = $message;
}

function getDatabaseLastError(): string
{
    return $GLOBALS['DB_LAST_ERROR'] ?? '';
}

/** [dsn, usuario, clave] según dónde corre. */
function dbPdoConexionDatos(): array
{
    $sqlite = defined('DB_SQLITE') ? (string) DB_SQLITE : (string) (getenv('DB_SQLITE') ?: '');
    if ($sqlite !== '') {
        return ['sqlite:' . $sqlite, null, null];
    }

    $url = '';
    foreach (['DATABASE_URL_UNPOOLED', 'POSTGRES_URL_NON_POOLING', 'DATABASE_URL', 'POSTGRES_URL'] as $variable) {
        $valor = getenv($variable);
        if (is_string($valor) && $valor !== '') {
            $url = $valor;
            break;
        }
    }
    if ($url === '') {
        return [null, null, null];
    }

    $p = parse_url($url);
    $q = [];
    parse_str((string) ($p['query'] ?? ''), $q);
    $host = (string) ($p['host'] ?? '');
    $dsn = 'pgsql:host=' . $host . ';port=' . (int) ($p['port'] ?? 5432)
         . ';dbname=' . ltrim((string) ($p['path'] ?? '/neondb'), '/')
         . ';sslmode=' . (string) ($q['sslmode'] ?? 'require');
    /* Neon reconoce la base por el nombre del servidor; si la librería de
       PostgreSQL es vieja y no lo envía, se le dice aparte (endpoint=…). */
    if (substr($host, -10) === '.neon.tech') {
        $endpoint = preg_replace('/-pooler$/', '', explode('.', $host)[0]);
        $dsn .= ";options='endpoint=" . $endpoint . "'";
    }
    return [$dsn, rawurldecode((string) ($p['user'] ?? '')), rawurldecode((string) ($p['pass'] ?? ''))];
}

/** Una sola conexión por visita (todas las funciones la reutilizan). */
function openDatabaseConnection(): ?PDO
{
    static $conexion = null;
    setDatabaseLastError('');

    if ($conexion instanceof PDO) {
        return $conexion;
    }

    [$dsn, $user, $pass] = dbPdoConexionDatos();
    if ($dsn === null) {
        setDatabaseLastError('Falta la base de datos: conecta Neon al proyecto en Vercel (Storage).');
        return null;
    }

    try {
        $c = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_TIMEOUT => 10,
        ]);
        if ($c->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $c->exec("SET TIME ZONE 'America/Lima'");
        }
        dbAsegurarTablas($c);
    } catch (Throwable $e) {
        setDatabaseLastError('No se pudo conectar a la base de datos: ' . $e->getMessage());
        return null;
    }

    $conexion = $c;
    return $conexion;
}

/** Crea las tablas si no están (la primera vez). */
function dbAsegurarTablas(PDO $c): void
{
    $pg = $c->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';

    /* Si ya están las 5 tablas no se hace nada más (una sola consulta por visita). */
    $nombres = "'usuarios', 'docentes', 'marcaciones', 'password_resets', 'sesiones'";
    $hay = $pg
        ? $c->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_name IN ($nombres)")
        : $c->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($nombres)");
    if ($hay !== false && (int) $hay->fetchColumn() === 5) {
        return;
    }

    $id = $pg ? 'SERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $idGrande = $pg ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fechaHora = $pg ? 'TIMESTAMP' : 'TEXT';
    $fecha = $pg ? 'DATE' : 'TEXT';
    $hora = $pg ? 'TIME' : 'TEXT';

    $sql = [
        "CREATE TABLE IF NOT EXISTS usuarios (
            id $id,
            usuario VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            rol VARCHAR(20) NOT NULL DEFAULT 'usuario',
            activo SMALLINT NOT NULL DEFAULT 1
        )",
        "CREATE TABLE IF NOT EXISTS docentes (
            id $id,
            docente_uid VARCHAR(40) UNIQUE,
            nombre VARCHAR(100) NOT NULL,
            dni VARCHAR(20) NOT NULL UNIQUE,
            correo VARCHAR(100),
            pin_hash VARCHAR(255),
            failed_attempts INTEGER NOT NULL DEFAULT 0,
            locked_until BIGINT NOT NULL DEFAULT 0,
            activo SMALLINT NOT NULL DEFAULT 1,
            registrado_at $fechaHora NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS marcaciones (
            id $id,
            docente_id INTEGER NULL,
            dni VARCHAR(20) NOT NULL,
            nombres VARCHAR(180) NOT NULL,
            fecha $fecha NOT NULL,
            hora $hora NOT NULL,
            tipo VARCHAR(10) NOT NULL,
            fecha_hora $fechaHora NOT NULL,
            origen VARCHAR(60) NOT NULL DEFAULT 'QR-FIRMADO-PIN'
        )",
        'CREATE INDEX IF NOT EXISTS idx_marcaciones_dni_fecha ON marcaciones (dni, fecha_hora)',
        "CREATE TABLE IF NOT EXISTS password_resets (
            id $idGrande,
            user_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            selector CHAR(20) UNIQUE,
            validator_hash CHAR(64),
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at $fechaHora NOT NULL,
            requested_email VARCHAR(100) NOT NULL DEFAULT '',
            requested_ip VARCHAR(45) DEFAULT '',
            user_agent VARCHAR(255) DEFAULT '',
            used_at $fechaHora NULL,
            created_at $fechaHora NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS sesiones (
            id VARCHAR(128) PRIMARY KEY,
            datos TEXT NOT NULL,
            actualizado $fechaHora NOT NULL
        )",
    ];
    foreach ($sql as $s) {
        $c->exec($s);
    }
}

/* ---------- Ayudantes (consultas preparadas; un error devuelve vacío, como en MySQL) ---------- */

function dbFilas(PDO $conn, string $sql, array $valores = []): array
{
    try {
        $st = $conn->prepare($sql);
        $st->execute($valores);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        setDatabaseLastError('Base de datos: ' . $e->getMessage());
        return [];
    }
}

function dbFila(PDO $conn, string $sql, array $valores = []): ?array
{
    $filas = dbFilas($conn, $sql, $valores);
    return $filas[0] ?? null;
}

function dbEjecutar(PDO $conn, string $sql, array $valores = []): bool
{
    try {
        $st = $conn->prepare($sql);
        return $st->execute($valores);
    } catch (Throwable $e) {
        setDatabaseLastError('Base de datos: ' . $e->getMessage());
        return false;
    }
}

function dbAhora(int $mas = 0): string
{
    return date('Y-m-d H:i:s', time() + $mas);
}

/** Fecha y hora para la base; si viene vacía o rara, la de ahora. */
function dbFechaHora(string $valor): string
{
    $ts = $valor !== '' ? strtotime($valor) : false;
    return date('Y-m-d H:i:s', $ts !== false ? $ts : time());
}

/** Las fechas salen de PostgreSQL con milésimas: se dejan como en MySQL. */
function dbSinFraccion(?string $valor, int $largo = 19): string
{
    return substr((string) $valor, 0, $largo);
}

function dbTablasFaltantes(PDO $conn, array $tablas): array
{
    $pg = $conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    $faltan = [];
    foreach ($tablas as $t) {
        $fila = $pg
            ? dbFila($conn, "SELECT 1 AS x FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?", [$t])
            : dbFila($conn, "SELECT 1 AS x FROM sqlite_master WHERE type = 'table' AND name = ?", [$t]);
        if ($fila === null) {
            $faltan[] = $t;
        }
    }
    return $faltan;
}

/* ---------- Sesiones en la base ---------- */

class SesionEnBase implements SessionHandlerInterface
{
    private PDO $c;

    public function __construct(PDO $c)
    {
        $this->c = $c;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $fila = dbFila($this->c, 'SELECT datos FROM sesiones WHERE id = ?', [$id]);
        return $fila !== null ? (string) $fila['datos'] : '';
    }

    public function write(string $id, string $data): bool
    {
        return dbEjecutar(
            $this->c,
            'INSERT INTO sesiones (id, datos, actualizado) VALUES (?, ?, ?)
             ON CONFLICT (id) DO UPDATE SET datos = excluded.datos, actualizado = excluded.actualizado',
            [$id, $data, dbAhora()]
        );
    }

    public function destroy(string $id): bool
    {
        return dbEjecutar($this->c, 'DELETE FROM sesiones WHERE id = ?', [$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $st = $this->c->prepare('DELETE FROM sesiones WHERE actualizado < ?');
            $st->execute([dbAhora(-$max_lifetime)]);
            return $st->rowCount();
        } catch (Throwable $e) {
            return false;
        }
    }
}

function dbUsarSesionesEnBase(): void
{
    $c = openDatabaseConnection();
    if ($c !== null) {
        session_set_save_handler(new SesionEnBase($c), true);
    }
}

/* ---------- Usuarios y recuperación de contraseña ---------- */

function dbDeleteExpiredPasswordResets(PDO $conn): void
{
    dbEjecutar($conn, 'DELETE FROM password_resets WHERE expires_at < ? OR used_at IS NOT NULL', [dbAhora()]);
}

function dbFindActiveUserByEmail(PDO $conn, string $email): ?array
{
    return dbFila($conn, 'SELECT id, usuario, password, rol, activo FROM usuarios WHERE LOWER(usuario) = LOWER(?) AND activo = 1 LIMIT 1', [$email]);
}

function dbFindActiveUserById(PDO $conn, int $userId): ?array
{
    return dbFila($conn, 'SELECT id, usuario, activo FROM usuarios WHERE id = ? AND activo = 1 LIMIT 1', [$userId]);
}

function dbUpdateUserPassword(PDO $conn, int $userId, string $passwordHash): bool
{
    return dbEjecutar($conn, 'UPDATE usuarios SET password = ? WHERE id = ?', [$passwordHash, $userId]);
}

function dbInvalidatePasswordResetsByUser(PDO $conn, int $userId): void
{
    $ahora = dbAhora();
    dbEjecutar($conn, 'UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL AND expires_at >= ?', [$ahora, $userId, $ahora]);
}

function dbInsertPasswordReset(PDO $conn, array $data): bool
{
    $validatorHash = (string) ($data['validator_hash'] ?? '');
    // La tabla exige token_hash (único): es el mismo hash del validador.
    $tokenHash = (string) ($data['token_hash'] ?? ($validatorHash !== '' ? $validatorHash : hash('sha256', random_bytes(32))));
    return dbEjecutar(
        $conn,
        'INSERT INTO password_resets (user_id, selector, validator_hash, token_hash, expires_at, requested_email, requested_ip, user_agent, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            (int) ($data['user_id'] ?? 0),
            (string) ($data['selector'] ?? ''),
            $validatorHash,
            $tokenHash,
            dbFechaHora((string) ($data['expires_at'] ?? '')),
            substr((string) ($data['requested_email'] ?? ''), 0, 100),
            substr((string) ($data['requested_ip'] ?? ''), 0, 45),
            substr((string) ($data['user_agent'] ?? ''), 0, 255),
            dbAhora(),
        ]
    );
}

function dbCountPasswordResetsByEmailLastHour(PDO $conn, string $email): int
{
    $fila = dbFila($conn, 'SELECT COUNT(*) AS c FROM password_resets WHERE requested_email = ? AND created_at >= ?', [$email, dbAhora(-3600)]);
    return (int) ($fila['c'] ?? 0);
}

function dbCountPasswordResetsByIpLastHour(PDO $conn, string $ip): int
{
    $fila = dbFila($conn, 'SELECT COUNT(*) AS c FROM password_resets WHERE requested_ip = ? AND created_at >= ?', [$ip, dbAhora(-3600)]);
    return (int) ($fila['c'] ?? 0);
}

function dbLastPasswordResetByEmail(PDO $conn, string $email): ?array
{
    $fila = dbFila($conn, 'SELECT id, created_at FROM password_resets WHERE requested_email = ? ORDER BY id DESC LIMIT 1', [$email]);
    if ($fila !== null) {
        $fila['created_at'] = dbSinFraccion($fila['created_at']);
    }
    return $fila;
}

function dbFindValidResetToken(PDO $conn, string $selector): ?array
{
    $row = dbFila(
        $conn,
        'SELECT id, user_id, validator_hash, expires_at, used_at FROM password_resets
          WHERE selector = ? AND used_at IS NULL AND expires_at >= ? LIMIT 1',
        [$selector, dbAhora()]
    );
    if ($row === null) {
        return null;
    }

    $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;
    if ($userId <= 0 || !dbFindActiveUserById($conn, $userId)) {
        return null;
    }

    return $row;
}

function dbMarkResetUsedById(PDO $conn, int $resetId): bool
{
    return dbEjecutar($conn, 'UPDATE password_resets SET used_at = ? WHERE id = ?', [dbAhora(), $resetId]);
}

function dbCloseOtherResetTokens(PDO $conn, int $userId, int $exceptId): void
{
    dbEjecutar($conn, 'UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL AND id <> ?', [dbAhora(), $userId, $exceptId]);
}

/* ---------- Docentes ---------- */
/* El «id» que usa el sistema (el que va dentro del QR) es la columna
   docente_uid; «id» de la tabla es solo un número interno. */

function dbDocenteDesdeFila(array $row): array
{
    $dni = (string) $row['dni'];
    return [
        'id' => (string) ($row['id'] ?? ''),
        'dni' => $dni,
        'nombre' => (string) ($row['nombre'] ?? ''),
        'pin_hash' => (string) ($row['pin_hash'] ?? ''),
        'failed_attempts' => isset($row['failed_attempts']) ? (int) $row['failed_attempts'] : 0,
        'locked_until' => isset($row['locked_until']) ? (int) $row['locked_until'] : 0,
        'registrado_at' => dbSinFraccion($row['registrado_at'] ?? ''),
    ];
}

function dbLoadDocentes(PDO $conn): array
{
    $filas = dbFilas(
        $conn,
        'SELECT docente_uid AS id, dni, nombre, pin_hash, failed_attempts, locked_until, registrado_at
           FROM docentes ORDER BY dni ASC'
    );

    $map = [];
    foreach ($filas as $row) {
        if (empty($row['dni'])) {
            continue;
        }
        $map[(string) $row['dni']] = dbDocenteDesdeFila($row);
    }

    return $map;
}

function dbFindDocenteByDni(PDO $conn, string $dni): ?array
{
    $row = dbFila(
        $conn,
        'SELECT docente_uid AS id, dni, nombre, pin_hash, failed_attempts, locked_until, registrado_at
           FROM docentes WHERE dni = ? LIMIT 1',
        [$dni]
    );

    if ($row === null || empty($row['dni'])) {
        return null;
    }

    return dbDocenteDesdeFila($row);
}

function dbUpsertDocente(PDO $conn, array $docente): bool
{
    $allowed = [
        'id' => (string) ($docente['id'] ?? ''),
        'dni' => (string) ($docente['dni'] ?? ''),
        'nombre' => (string) ($docente['nombre'] ?? ''),
        'pin_hash' => (string) ($docente['pin_hash'] ?? ''),
        'failed_attempts' => isset($docente['failed_attempts']) ? (int) $docente['failed_attempts'] : 0,
        'locked_until' => isset($docente['locked_until']) ? (int) $docente['locked_until'] : 0,
        'registrado_at' => dbFechaHora((string) ($docente['registrado_at'] ?? '')),
    ];

    if ($allowed['id'] === '') {
        $allowed['id'] = bin2hex(random_bytes(16));
    }

    if ($allowed['dni'] === '') {
        return false;
    }

    $valores = [$allowed['id'], $allowed['nombre'], $allowed['pin_hash'], $allowed['failed_attempts'], $allowed['locked_until'], $allowed['registrado_at'], $allowed['dni']];

    if (dbFindDocenteByDni($conn, $allowed['dni'])) {
        return dbEjecutar(
            $conn,
            'UPDATE docentes SET docente_uid = ?, nombre = ?, pin_hash = ?, failed_attempts = ?, locked_until = ?, registrado_at = ? WHERE dni = ?',
            $valores
        );
    }

    return dbEjecutar(
        $conn,
        'INSERT INTO docentes (docente_uid, nombre, pin_hash, failed_attempts, locked_until, registrado_at, dni) VALUES (?, ?, ?, ?, ?, ?, ?)',
        $valores
    );
}

function dbDeleteDocenteByDni(PDO $conn, string $dni): bool
{
    if ($dni === '') {
        return false;
    }

    return dbEjecutar($conn, 'DELETE FROM docentes WHERE dni = ?', [$dni]);
}

function dbSaveDocentes(PDO $conn, array $docentesMap): bool
{
    $existing = dbLoadDocentes($conn);
    $success = true;

    try {
        $conn->beginTransaction();
    } catch (Throwable $e) {
        // sin transacción también funciona
    }

    foreach (array_diff(array_keys($existing), array_keys($docentesMap)) as $missingDni) {
        if (!dbDeleteDocenteByDni($conn, (string) $missingDni)) {
            $success = false;
        }
    }

    foreach ($docentesMap as $docente) {
        if (!dbUpsertDocente($conn, $docente)) {
            $success = false;
        }
    }

    try {
        if ($conn->inTransaction()) {
            $conn->commit();
        }
    } catch (Throwable $e) {
        $success = false;
    }
    return $success;
}

/* ---------- Marcaciones ---------- */

function dbLoadMarcaciones(PDO $conn): array
{
    $filas = dbFilas($conn, 'SELECT id, dni, nombres, tipo, fecha_hora, origen, fecha, hora FROM marcaciones ORDER BY id ASC');
    foreach ($filas as &$f) {
        $f['fecha_hora'] = dbSinFraccion($f['fecha_hora']);
        $f['fecha'] = dbSinFraccion($f['fecha'], 10);
        $f['hora'] = dbSinFraccion($f['hora'], 8);
    }
    unset($f);
    return $filas;
}

/** Lo mismo que aceptaba la versión de Supabase (el aparato no se guardaba). */
function dbMarcacionPermitida(array $marcacion): ?array
{
    $allowed = [
        'dni' => (string) ($marcacion['dni'] ?? ''),
        'nombres' => (string) ($marcacion['nombres'] ?? ''),
        'tipo' => (string) ($marcacion['tipo'] ?? ''),
        'fecha_hora' => (string) ($marcacion['fecha_hora'] ?? ''),
        'origen' => (string) ($marcacion['origen'] ?? ''),
    ];

    if ($allowed['dni'] === '' || $allowed['tipo'] === '' || $allowed['fecha_hora'] === '') {
        return null;
    }

    try {
        $dt = new DateTime($allowed['fecha_hora']);
        $allowed['fecha_hora'] = $dt->format('Y-m-d H:i:s');
        $allowed['fecha'] = $dt->format('Y-m-d');
        $allowed['hora'] = $dt->format('H:i:s');
    } catch (Exception $exception) {
        return null;
    }

    return $allowed;
}

function dbInsertMarcacion(PDO $conn, array $marcacion): bool
{
    $m = dbMarcacionPermitida($marcacion);
    if ($m === null) {
        return false;
    }

    return dbEjecutar(
        $conn,
        'INSERT INTO marcaciones (dni, nombres, tipo, fecha_hora, origen, fecha, hora) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$m['dni'], $m['nombres'], $m['tipo'], $m['fecha_hora'], $m['origen'], $m['fecha'], $m['hora']]
    );
}

function dbUpdateMarcacion(PDO $conn, int $marcacionId, array $marcacion): bool
{
    if ($marcacionId <= 0) {
        return false;
    }

    $m = dbMarcacionPermitida($marcacion);
    if ($m === null) {
        return false;
    }

    return dbEjecutar(
        $conn,
        'UPDATE marcaciones SET dni = ?, nombres = ?, tipo = ?, fecha_hora = ?, origen = ?, fecha = ?, hora = ? WHERE id = ?',
        [$m['dni'], $m['nombres'], $m['tipo'], $m['fecha_hora'], $m['origen'], $m['fecha'], $m['hora'], $marcacionId]
    );
}

function dbSaveMarcaciones(PDO $conn, array $marcaciones): bool
{
    if (!dbEjecutar($conn, 'DELETE FROM marcaciones')) {
        return false;
    }

    $success = true;
    foreach ($marcaciones as $row) {
        if (!dbInsertMarcacion($conn, $row)) {
            $success = false;
        }
    }

    return $success;
}

/* ---------- Primera cuenta de administrador (26/11/2026) ---------- */

function dbContarUsuarios(PDO $conn): int
{
    $fila = dbFila($conn, 'SELECT COUNT(*) AS c FROM usuarios');
    return (int) ($fila['c'] ?? 0);
}

function dbCrearUsuario(PDO $conn, string $usuario, string $passwordHash, string $rol = 'admin'): bool
{
    return dbEjecutar(
        $conn,
        'INSERT INTO usuarios (usuario, password, rol, activo) VALUES (?, ?, ?, 1)',
        [$usuario, $passwordHash, $rol === 'admin' ? 'admin' : 'usuario']
    );
}
