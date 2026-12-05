<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

requireLogin();

function resolveLanIp(): string
{
    $ips = @gethostbynamel(gethostname());

    if (!$ips || !is_array($ips)) {
        return '';
    }

    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            continue;
        }

        if ($ip === '127.0.0.1') {
            continue;
        }

        if (str_starts_with($ip, '10.') || str_starts_with($ip, '192.168.') || preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $ip)) {
            return $ip;
        }
    }

    return '';
}

function buildPublicBaseUrl(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $configured = trim(APP_PUBLIC_BASE_URL);

    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $hostOnly = preg_replace('/:\\d+$/', '', $host);
    $port = '';

    if (strpos($host, ':') !== false) {
        $parts = explode(':', $host);
        $port = end($parts);
    }

    if ($hostOnly === 'localhost' || $hostOnly === '127.0.0.1' || $hostOnly === '::1') {
        $lanIp = resolveLanIp();
        if ($lanIp !== '') {
            $host = $lanIp . ($port !== '' ? ':' . $port : '');
        }
    }

    return $scheme . '://' . $host . $basePath;
}

$publicBase = buildPublicBaseUrl();
$tokenTtl = defined('QR_TOKEN_TTL_SECONDS') ? (int) QR_TOKEN_TTL_SECONDS : 604800;

require_once __DIR__ . '/includes/header.php';

$horaActual = (int) date('G');
$saludo = $horaActual < 12 ? 'Buenos días' : ($horaActual < 19 ? 'Buenas tardes' : 'Buenas noches');
$diasSemana = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaLarga = ucfirst($diasSemana[(int) date('w')]) . ', ' . date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');

ui_inicio([
    'titulo'   => 'Panel',
    'activa'   => 'panel',
    'migas'    => [['Inicio', 'index.php'], ['Panel', null]],
]);
?>
            <div class="encabezado">
                <div>
                    <h1><?= ui_e($saludo) ?>, <?= ui_e((string) ($_SESSION['usuario'] ?? '')) ?></h1>
                    <p>¡Bienvenido a su panel de control! · <?= ui_e($fechaLarga) ?></p>
                </div>
            </div>

            <?php /* Las mismas 4 opciones del panel original (tesis: «Index del sistema»). */ ?>
            <section class="accesos" aria-label="Módulos del sistema">
                <a class="acceso acceso-exito" href="docentes.php">
                    <span class="acceso-icono"><?= ui_icono('usuario-mas') ?></span>
                    <span class="acceso-texto"><strong>Registrar nuevo docente</strong><span>Alta con DNI y PIN de seguridad</span></span>
                    <?= ui_icono('derecha') ?>
                </a>
                <a class="acceso" href="asistencias.php">
                    <span class="acceso-icono"><?= ui_icono('qr') ?></span>
                    <span class="acceso-texto"><strong>Gestionar asistencias</strong><span>Selecciona el nombre para mostrar su QR</span></span>
                    <?= ui_icono('derecha') ?>
                </a>
                <a class="acceso acceso-violeta" href="reporte_hoy.php">
                    <span class="acceso-icono"><?= ui_icono('reporte') ?></span>
                    <span class="acceso-texto"><strong>Ver reporte detallado</strong><span>Entradas, salidas y reportes en Excel</span></span>
                    <?= ui_icono('derecha') ?>
                </a>
                <a class="acceso acceso-peligro" href="logout.php">
                    <span class="acceso-icono"><?= ui_icono('salir') ?></span>
                    <span class="acceso-texto"><strong>Cerrar sesión</strong><span>Salir del panel administrativo</span></span>
                    <?= ui_icono('derecha') ?>
                </a>
            </section>
<?php ui_fin(); ?>
