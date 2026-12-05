<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/storage.php';

requireLogin();

$docentesMap = loadDocentes();
$dni = preg_replace('/\D+/', '', trim($_GET['dni'] ?? ''));

if ($dni === '' || !isset($docentesMap[$dni])) {
    require_once __DIR__ . '/includes/header.php';
    ui_inicio([
        'titulo' => 'Docente no encontrada',
        'activa' => 'docentes',
        'migas'  => [['Inicio', 'index.php'], ['Docentes', 'docentes.php'], ['Editar docente', null]],
    ]);
    echo '<div class="tarjeta" style="max-width:560px;margin:0 auto"><div class="vacio">'
        . '<span class="vacio-icono">' . ui_icono('usuario-x', 'icono-lg') . '</span>'
        . '<h3>No se encontró el docente.</h3>'
        . '<p>Puede que se haya eliminado o que el enlace esté incompleto.</p>'
        . '<a class="btn btn-primario" href="asistencias.php">' . ui_icono('izquierda', 'icono-sm') . 'Volver</a>'
        . '</div></div>';
    ui_fin();
    exit;
}

$docente = $docentesMap[$dni];
$nombre = $docente['nombre'] ?? '';
$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nuevoNombre = trim($_POST['nombre'] ?? '');
    $nuevoPin = trim($_POST['pin'] ?? '');
    if ($nuevoNombre === '') {
        $mensaje = 'El nombre no puede estar vacío.';
    } else {
        $docentesMap[$dni]['nombre'] = $nuevoNombre;
        if ($nuevoPin !== '') {
            $docentesMap[$dni]['pin_hash'] = password_hash($nuevoPin, PASSWORD_DEFAULT);
        }
        saveDocentes($docentesMap);
        header('Location: asistencias.php');
        exit;
    }
}
?>
<?php
require_once __DIR__ . '/includes/header.php';
ui_inicio([
    'titulo'   => 'Editar docente',
    'activa'   => 'docentes',
    'migas'    => [['Inicio', 'index.php'], ['Docentes', 'docentes.php'], ['Editar docente', null]],
    'acciones' => '<a class="btn btn-secundario" href="asistencias.php?dni=' . urlencode($dni) . '" aria-label="Ver QR">' . ui_icono('qr') . '<span class="btn-texto">Ver QR</span></a>',
]);
?>
            <div class="tarjeta form-box" style="max-width:760px;margin:0 auto">
                <div class="tarjeta-cabecera">
                    <div class="persona">
                        <?= ui_avatar((string) $nombre, 'avatar-lg') ?>
                        <div class="persona-texto">
                            <h1 style="font-size:20px">Editar docente</h1>
                            <span class="persona-dato"><?= ui_e($nombre) ?></span>
                        </div>
                    </div>
                </div>
                <form method="post">
                    <div class="tarjeta-cuerpo">
                        <?php if ($mensaje): ?>
                            <div class="alerta alerta-error msg" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></span></div>
                        <?php endif; ?>

                        <div class="formulario-rejilla dos">
                            <div class="campo-grupo">
                                <label class="campo-etiqueta" for="dniVista">DNI</label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="dniVista" type="text" value="<?= ui_e($dni) ?>" readonly tabindex="-1">
                                    <?= ui_icono('dni') ?>
                                </div>
                                <p class="campo-ayuda">El DNI no se cambia: identifica a la docente.</p>
                            </div>

                            <div class="campo-grupo">
                                <label class="campo-etiqueta" for="idVista">ID docente</label>
                                <input class="campo" id="idVista" type="text" value="<?= ui_e((string) ($docente['id'] ?? '')) ?>" readonly tabindex="-1">
                                <p class="campo-ayuda">Va dentro de su QR de marcación.</p>
                            </div>

                            <div class="campo-grupo ancho-completo">
                                <label class="campo-etiqueta" for="nombreDocente">Nombre</label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="nombreDocente" type="text" name="nombre" value="<?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?>" required autocomplete="off">
                                    <?= ui_icono('usuarios') ?>
                                </div>
                            </div>

                            <div class="campo-grupo ancho-completo">
                                <label class="campo-etiqueta" for="pinNuevo">Nuevo PIN <small>(opcional)</small></label>
                                <div class="campo-con-icono con-boton">
                                    <input class="campo" id="pinNuevo" type="password" name="pin" inputmode="numeric" maxlength="6" placeholder="Dejar vacío para no cambiar" autocomplete="new-password">
                                    <?= ui_icono('llave') ?>
                                    <button type="button" class="campo-boton" data-ver-clave="pinNuevo" aria-label="Mostrar PIN" aria-pressed="false">
                                        <span class="ver-si"><?= ui_icono('ojo') ?></span><span class="ver-no" style="display:none"><?= ui_icono('ojo-no') ?></span>
                                    </button>
                                </div>
                                <p class="campo-ayuda">Si lo dejas vacío, la docente sigue con su PIN de siempre.</p>
                            </div>
                        </div>
                    </div>
                    <div class="tarjeta-pie">
                        <a class="btn btn-secundario" href="asistencias.php">Cancelar</a>
                        <button type="submit" class="btn btn-primario"><?= ui_icono('guardar', 'icono-sm') ?>Guardar cambios</button>
                    </div>
                </form>
            </div>
<?php ui_fin(); ?>
