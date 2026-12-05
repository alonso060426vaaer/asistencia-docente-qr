<?php
/*
 * ESQUELETO DE LAS VISTAS INTERNAS
 *   ui_inicio([...])  → <head>, barra lateral y barra superior con migas de pan
 *   ...contenido de la página...
 *   ui_fin()          → cierra todo, ventana de confirmación y data/app.js
 *
 * ui_inicio recibe:
 *   'titulo'   => título de la pestaña
 *   'activa'   => clave del menú (panel, marcacion, reporte, docentes)
 *   'migas'    => [['Inicio', 'index.php'], ['Docentes', 'docentes.php'], ['Editar', null]]
 *   'acciones' => HTML de los botones rápidos de la derecha (opcional)
 * Va dentro de funciones para no pisar ninguna variable de la página.
 */
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/sidebar.php';

if (!function_exists('ui_inicio')) {
    function ui_inicio(array $p): void
    {
        $titulo = (string) ($p['titulo'] ?? 'Panel');
        $migas = $p['migas'] ?? [['Inicio', 'index.php']];
        $usuario = (string) ($_SESSION['usuario'] ?? 'Administrador');
        $rol = (string) ($_SESSION['rol'] ?? '');
        ?>
<!doctype html>
<html lang="es">
<head>
<?php ui_head($titulo); ?>
    <script>
        /* La barra lateral recuerda si la dejaste plegada (solo en este navegador). */
        try { if (localStorage.getItem('asistencia_lateral') === 'plegada') { document.documentElement.className += ' lateral-plegada'; } } catch (e) {}
    </script>
</head>
<body>
<div class="app">
<?php ui_sidebar((string) ($p['activa'] ?? '')); ?>
    <div class="principal">
        <header class="barra">
            <div class="barra-izquierda">
                <button type="button" class="boton-menu abrir" data-abrir-menu aria-controls="lateral" aria-label="Abrir el menú"><?= ui_icono('menu') ?></button>
                <button type="button" class="boton-menu boton-plegar" data-plegar aria-label="Plegar o desplegar el menú" title="Plegar menú"><?= ui_icono('plegar') ?></button>
                <nav class="migas" aria-label="Ruta de navegación">
                    <ol>
                        <?php foreach ($migas as $i => $miga):
                            $texto = (string) ($miga[0] ?? '');
                            $url = $miga[1] ?? null;
                            $ultima = $i === count($migas) - 1; ?>
                            <li>
                                <?php if ($ultima || $url === null): ?>
                                    <span<?= $ultima ? ' aria-current="page"' : '' ?>><?= ui_e($texto) ?></span>
                                <?php else: ?>
                                    <a href="<?= ui_e($url) ?>"><?= $i === 0 ? ui_icono('inicio', 'icono-sm') : '' ?><?= ui_e($texto) ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            </div>
            <div class="barra-derecha">
                <?= $p['acciones'] ?? '' ?>
                <div class="chip-usuario">
                    <?= ui_avatar($usuario) ?>
                    <div>
                        <strong><?= ui_e($usuario) ?></strong>
                        <span><?= ui_e($rol !== '' ? $rol : 'Sesión activa') ?></span>
                    </div>
                </div>
            </div>
        </header>
        <main class="contenido" id="contenido">
<?php
    }

    function ui_fin(): void
    {
        ?>
        </main>
    </div>
</div>

<div id="uiConfirmar" class="modal" role="dialog" aria-modal="true" aria-labelledby="uiConfirmarTitulo">
    <div class="modal-caja">
        <div class="modal-icono peligro"><?= ui_icono('alerta') ?></div>
        <h3 id="uiConfirmarTitulo">¿Estás seguro?</h3>
        <p id="uiConfirmarTexto">Esta acción no se puede deshacer.</p>
        <div class="modal-acciones">
            <button type="button" class="btn btn-secundario" data-cerrar-modal>Cancelar</button>
            <button type="button" class="btn btn-peligro" id="uiConfirmarAceptar">Eliminar</button>
        </div>
    </div>
</div>
<script src="<?= ui_e(ui_version('data/app.js')) ?>"></script>
</body>
</html>
<?php
    }
}
