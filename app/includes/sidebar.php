<?php
/*
 * BARRA LATERAL: logo del colegio, menú con la página activa marcada y
 * «Cerrar sesión» al pie. En PC está fija (y se puede plegar a solo
 * íconos); en tablet y teléfono se abre con el botón ☰ de la barra superior.
 */
require_once __DIR__ . '/ui.php';

if (!function_exists('ui_sidebar')) {
    function ui_sidebar(string $activa): void
    {
        $menu = [
            'General' => [
                ['panel', 'index.php', 'panel', 'Panel'],
            ],
            'Asistencia' => [
                ['marcacion', 'asistencias.php', 'qr', 'Marcación por QR'],
                ['reporte', 'reporte_hoy.php', 'reporte', 'Reporte del día'],
                ['excel', 'exportar_excel.php', 'hoja', 'Exportar a Excel'],
            ],
            'Personal' => [
                ['docentes', 'docentes.php', 'usuarios', 'Docentes'],
            ],
        ];
        $usuario = (string) ($_SESSION['usuario'] ?? 'Administrador');
        $rol = (string) ($_SESSION['rol'] ?? '');
        ?>
    <aside class="lateral" id="lateral" aria-label="Menú principal">
        <a class="lateral-marca" href="index.php">
            <img src="data/colegio-96.png" alt="" width="40" height="40">
            <span class="lateral-marca-texto">
                <strong>Asistencia Docente</strong>
                <span>I.E.P. «San Pedro SAC»</span>
            </span>
        </a>
        <nav class="lateral-nav">
            <?php foreach ($menu as $seccion => $enlaces): ?>
                <div class="lateral-seccion"><?= ui_e($seccion) ?></div>
                <?php foreach ($enlaces as [$clave, $url, $icono, $texto]): ?>
                    <a class="lateral-enlace<?= $clave === $activa ? ' activo' : '' ?>" href="<?= ui_e($url) ?>"<?= $clave === $activa ? ' aria-current="page"' : '' ?> title="<?= ui_e($texto) ?>">
                        <?= ui_icono($icono) ?>
                        <span class="lateral-texto"><?= ui_e($texto) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="lateral-pie">
            <div class="lateral-usuario">
                <?= ui_avatar($usuario) ?>
                <div>
                    <strong><?= ui_e($usuario) ?></strong>
                    <span><?= ui_e($rol !== '' ? $rol : 'Sesión activa') ?></span>
                </div>
            </div>
            <a class="lateral-enlace lateral-salir" href="logout.php" title="Cerrar sesión">
                <?= ui_icono('salir') ?>
                <span class="lateral-texto">Cerrar sesión</span>
            </a>
        </div>
    </aside>
    <div class="lateral-fondo-oscuro" data-cerrar-menu></div>
<?php
    }
}
