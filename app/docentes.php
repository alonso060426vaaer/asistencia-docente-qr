<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

requireLogin();

$error = '';
$success = '';
$dni = '';
$nombre = '';
$docenteId = '';
$pin = '';
$pinConfirm = '';

$docentesMap = loadDocentes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dni = preg_replace('/\D+/', '', trim($_POST['dni'] ?? ''));
    $nombre = trim($_POST['nombre'] ?? '');
    $docenteId = preg_replace('/[^A-Za-z0-9_-]/', '', trim($_POST['docente_id'] ?? ''));
    $pin = preg_replace('/\D+/', '', trim($_POST['pin'] ?? ''));
    $pinConfirm = preg_replace('/\D+/', '', trim($_POST['pin_confirm'] ?? ''));

    if ($dni === '' || $nombre === '' || $pin === '' || $pinConfirm === '') {
        $error = 'Completa DNI, nombre y PIN de seguridad.';
    } elseif (strlen($dni) < 8) {
        $error = 'El DNI debe tener al menos 8 digitos.';
    } elseif (strlen($pin) < 4 || strlen($pin) > 6) {
        $error = 'El PIN debe tener entre 4 y 6 digitos.';
    } elseif ($pin !== $pinConfirm) {
        $error = 'El PIN y su confirmacion no coinciden.';
    } else {
        if ($docenteId !== '') {
            foreach ($docentesMap as $existingDni => $existingDoc) {
                if ($existingDni !== $dni && (($existingDoc['id'] ?? '') === $docenteId)) {
                    $error = 'El ID ingresado ya existe para otra docente.';
                    break;
                }
            }
        }

        $existingId = $docenteId !== ''
            ? $docenteId
            : ($docentesMap[$dni]['id'] ?? generateSecureId());

        if ($error !== '') {
            // Stop save flow when ID validation fails.
        } else {
        $docentesMap[$dni] = [
            'dni' => $dni,
            'nombre' => $nombre,
            'id' => $existingId,
            'pin_hash' => password_hash($pin, PASSWORD_DEFAULT),
            'failed_attempts' => 0,
            'locked_until' => 0,
            'registrado_at' => date('Y-m-d H:i:s'),
        ];

        if (saveDocentes($docentesMap)) {
            header('Location: asistencias.php');
            exit;
        } else {
            $error = 'No se pudo guardar la docente en archivo.';
        }
        }
    }
}

$docentes = array_values($docentesMap);

require_once __DIR__ . '/includes/header.php';
ui_inicio([
    'titulo'   => 'Docentes',
    'activa'   => 'docentes',
    'migas'    => [['Inicio', 'index.php'], ['Docentes', null]],
    'acciones' => '<a class="btn btn-secundario" href="asistencias.php" aria-label="Marcación por QR">' . ui_icono('qr') . '<span class="btn-texto">Marcación por QR</span></a>',
]);
?>
            <div class="encabezado">
                <div>
                    <h1>Gestión de docentes</h1>
                    <p>Registra a cada docente con su DNI y un PIN de 4 a 6 dígitos: con ese PIN confirma cada marcación.</p>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error err" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alerta alerta-exito ok" role="status"><?= ui_icono('ok') ?><span><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <div class="rejilla-lateral">
                <section class="tarjeta panel" aria-labelledby="tituloRegistrar">
                    <div class="tarjeta-cabecera">
                        <div>
                            <h2 id="tituloRegistrar">Registrar docente</h2>
                            <p>Si el DNI ya existe, se actualiza con estos datos.</p>
                        </div>
                    </div>
                    <form method="post">
                        <div class="tarjeta-cuerpo formulario-rejilla dos">
                            <div class="campo-grupo row">
                                <label class="campo-etiqueta" for="dni">DNI</label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="dni" name="dni" type="text" inputmode="numeric" autocomplete="off" value="<?php echo htmlspecialchars($dni, ENT_QUOTES, 'UTF-8'); ?>" placeholder="70169090">
                                    <?= ui_icono('dni') ?>
                                </div>
                            </div>

                            <div class="campo-grupo row">
                                <label class="campo-etiqueta" for="docente_id">ID docente <small>(opcional)</small></label>
                                <input class="campo" id="docente_id" name="docente_id" type="text" autocomplete="off" value="<?php echo htmlspecialchars($docenteId, ENT_QUOTES, 'UTF-8'); ?>" placeholder="DOCENTE_001" maxlength="40">
                            </div>

                            <div class="campo-grupo row ancho-completo">
                                <label class="campo-etiqueta" for="nombre">Nombre docente</label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="nombre" name="nombre" type="text" autocomplete="off" value="<?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8'); ?>" placeholder="MARIA ANGELICA SOTO">
                                    <?= ui_icono('usuarios') ?>
                                </div>
                            </div>

                            <div class="campo-grupo row">
                                <label class="campo-etiqueta" for="pin">PIN <small>(4-6 dígitos)</small></label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="pin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="new-password" value="<?php echo htmlspecialchars($pin, ENT_QUOTES, 'UTF-8'); ?>" placeholder="1234">
                                    <?= ui_icono('llave') ?>
                                </div>
                            </div>

                            <div class="campo-grupo row">
                                <label class="campo-etiqueta" for="pin_confirm">Confirmar PIN</label>
                                <div class="campo-con-icono">
                                    <input class="campo" id="pin_confirm" name="pin_confirm" type="password" inputmode="numeric" maxlength="6" autocomplete="new-password" value="<?php echo htmlspecialchars($pinConfirm, ENT_QUOTES, 'UTF-8'); ?>" placeholder="1234">
                                    <?= ui_icono('llave') ?>
                                </div>
                            </div>
                        </div>
                        <div class="tarjeta-pie">
                            <button class="btn btn-primario" type="submit"><?= ui_icono('guardar', 'icono-sm') ?>Guardar docente</button>
                        </div>
                    </form>
                </section>

                <section class="tarjeta panel" aria-labelledby="tituloLista">
                    <div class="tarjeta-cabecera">
                        <div>
                            <h2 id="tituloLista">Docentes registradas</h2>
                            <p><span data-cuenta="#tablaDocentes"><?= count($docentes) ?></span> de <?= count($docentes) ?> en la lista</p>
                        </div>
                    </div>
                    <?php if (count($docentes) === 0): ?>
                        <div class="vacio">
                            <span class="vacio-icono"><?= ui_icono('usuarios', 'icono-lg') ?></span>
                            <h3>No hay docentes registradas aún</h3>
                            <p>Usa el formulario para registrar a la primera.</p>
                        </div>
                    <?php else: ?>
                        <div class="tarjeta-cuerpo" style="padding-bottom:0">
                            <div class="filtros" style="margin-bottom:12px">
                                <div class="campo-con-icono">
                                    <input class="campo" type="search" placeholder="Buscar por nombre, DNI o ID" aria-label="Buscar docente" data-filtrar="#tablaDocentes" autocomplete="off">
                                    <?= ui_icono('buscar') ?>
                                </div>
                            </div>
                        </div>
                        <div class="tabla-envoltura con-tarjetas">
                            <table class="tabla tabla-responsiva" id="tablaDocentes">
                                <thead>
                                    <tr><th>Docente</th><th>ID</th><th>PIN</th><th><span class="solo-lectores">Acciones</span></th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($docentes as $doc): ?>
                                        <tr class="doc-item" data-buscar="<?php echo htmlspecialchars($doc['nombre'] . ' ' . $doc['dni'] . ' ' . ($doc['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                            <td class="celda-principal">
                                                <div class="persona">
                                                    <?= ui_avatar((string) $doc['nombre']) ?>
                                                    <div class="persona-texto">
                                                        <strong class="persona-nombre"><?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                        <span class="persona-dato">DNI: <?php echo htmlspecialchars($doc['dni'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td data-label="ID"><span class="persona-dato" style="font-family:ui-monospace,Consolas,monospace">ID: <?php echo htmlspecialchars((string) ($doc['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                            <td data-label="PIN"><?= !empty($doc['pin_hash']) ? '<span class="badge badge-exito">Configurado</span>' : '<span class="badge badge-aviso">Sin PIN</span>' ?></td>
                                            <td class="celda-acciones">
                                                <a class="btn-icono primario" href="asistencias.php?dni=<?php echo urlencode($doc['dni']); ?>" aria-label="Ver QR de <?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Ver QR"><?= ui_icono('qr') ?></a>
                                                <a class="btn-icono" href="editar_docente.php?dni=<?php echo urlencode($doc['dni']); ?>" aria-label="Editar a <?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Editar"><?= ui_icono('lapiz') ?></a>
                                                <form method="post" action="asistencias.php">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="dni_delete" value="<?php echo htmlspecialchars($doc['dni'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <button type="button" class="btn-icono peligro"
                                                            data-confirmar-titulo="¿Eliminar docente?"
                                                            data-confirmar="Se eliminará a «<?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>» y ya no podrá marcar asistencia. Esta acción no se puede deshacer."
                                                            data-confirmar-boton="Eliminar"
                                                            aria-label="Eliminar a <?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Eliminar"><?= ui_icono('basura') ?></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <div class="vacio" data-sin-resultados="#tablaDocentes" style="display:none">
                                <h3>Ninguna docente coincide</h3>
                                <p>Revisa el nombre, DNI o ID que escribiste.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
<?php ui_fin(); ?>
