<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

requireLogin();

$docentesMap = loadDocentes();

// Manejo de eliminación de docente
$deleteMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $dniToDelete = preg_replace('/\D+/', '', trim($_POST['dni_delete'] ?? ''));
    if ($dniToDelete !== '' && isset($docentesMap[$dniToDelete])) {
        unset($docentesMap[$dniToDelete]);
        saveDocentes($docentesMap);
        $deleteMessage = 'Docente eliminada correctamente.';
    }
}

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
$selectedDni = preg_replace('/\D+/', '', trim($_GET['dni'] ?? ''));
$success = '';
$error = '';
$emergencySuccess = '';
$emergencyError = '';
$emergencyDni = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'emergency_mark') {
    $emergencyDni = preg_replace('/\D+/', '', trim($_POST['emergency_dni'] ?? ''));
    $emergencyPin = preg_replace('/\D+/', '', trim($_POST['emergency_pin'] ?? ''));

    if ($emergencyDni === '') {
        $emergencyError = 'Ingresa el DNI del docente.';
    } elseif ($emergencyPin === '') {
        $emergencyError = 'Ingresa el PIN de seguridad.';
    } elseif (!isset($docentesMap[$emergencyDni])) {
        $emergencyError = 'No se encontró ninguna docente con ese DNI.';
    } else {
        $docente = $docentesMap[$emergencyDni];
        if (empty($docente['pin_hash'])) {
            $emergencyError = 'La docente no tiene PIN configurado. Actualiza su registro primero.';
        } elseif (!password_verify($emergencyPin, (string) $docente['pin_hash'])) {
            $emergencyError = 'PIN incorrecto. Verifica el código e intenta nuevamente.';
        } else {
            $marcaciones = loadMarcaciones();
            $fechaHoy = date('Y-m-d');
            $ultimoRegistroDia = null;
            $ultimoTimestamp = 0;

            foreach ($marcaciones as $row) {
                if ((string) ($row['dni'] ?? '') !== $emergencyDni) {
                    continue;
                }

                if (extractDatePart($row) !== $fechaHoy) {
                    continue;
                }

                $fechaHora = trim((string) ($row['fecha_hora'] ?? ''));
                if ($fechaHora === '') {
                    $rawDate = trim((string) ($row['fecha'] ?? ''));
                    $rawTime = trim((string) ($row['hora'] ?? ''));
                    $fechaHora = trim($rawDate . ' ' . $rawTime);
                }

                if ($fechaHora === '') {
                    continue;
                }

                try {
                    $dt = new DateTime($fechaHora);
                    $timestamp = $dt->getTimestamp();
                } catch (Exception $exception) {
                    continue;
                }

                if ($timestamp >= $ultimoTimestamp) {
                    $ultimoTimestamp = $timestamp;
                    $ultimoRegistroDia = $row;
                }
            }

            $tipoMarcado = 'ENTRADA';
            if ($ultimoRegistroDia !== null && strtoupper(trim((string) ($ultimoRegistroDia['tipo'] ?? ''))) === 'ENTRADA') {
                $tipoMarcado = 'SALIDA';
            }

            $momento = date('Y-m-d H:i:s');
            $existingSameType = null;
            foreach ($marcaciones as $row) {
                if ((string) ($row['dni'] ?? '') !== $emergencyDni) {
                    continue;
                }
                if (strtoupper(trim((string) ($row['tipo'] ?? ''))) !== $tipoMarcado) {
                    continue;
                }
                if (extractDatePart($row) !== $fechaHoy) {
                    continue;
                }
                $existingSameType = $row;
                break;
            }

            if ($existingSameType !== null && isset($existingSameType['id'])) {
                $saved = updateMarcacion((int) $existingSameType['id'], [
                    'dni' => $docente['dni'],
                    'nombres' => $docente['nombre'],
                    'tipo' => $tipoMarcado,
                    'fecha_hora' => $momento,
                    'origen' => 'EMERGENCIA-PIN (Uso de emergencia)',
                ]);
            } else {
                $saved = appendMarcacion([
                    'dni' => $docente['dni'],
                    'nombres' => $docente['nombre'],
                    'tipo' => $tipoMarcado,
                    'fecha_hora' => $momento,
                    'origen' => 'EMERGENCIA-PIN (Uso de emergencia)',
                ]);
            }

            if ($saved) {
                $emergencySuccess = 'Registro de ' . strtolower($tipoMarcado) . ' guardado correctamente.';
            } else {
                $emergencyError = 'No se pudo guardar el registro de emergencia. Intenta de nuevo.';
            }
        }
    }
}

$docentes = array_values($docentesMap);
$docentesCount = count($docentes);
$selected = null;
if ($selectedDni !== '' && isset($docentesMap[$selectedDni])) {
    $selected = $docentesMap[$selectedDni];
}

$tokenTtl = defined('QR_TOKEN_TTL_SECONDS') ? (int) QR_TOKEN_TTL_SECONDS : 604800;
?>
<?php
require_once __DIR__ . '/includes/header.php';

if ($selected === null) {
    ui_inicio([
        'titulo'   => 'Marcación por QR',
        'activa'   => 'marcacion',
        'migas'    => [['Inicio', 'index.php'], ['Marcación por QR', null]],
        'acciones' => '<button type="button" class="btn btn-peligro-suave emergency-button" onclick="showEmergencyModal(event)" aria-label="Acceso con PIN">' . ui_icono('escudo') . '<span class="btn-texto">Acceso con PIN</span></button>'
                    . '<a class="btn btn-primario" href="docentes.php" aria-label="Nueva docente">' . ui_icono('usuario-mas') . '<span class="btn-texto">Nueva docente</span></a>',
    ]);
} else {
    ui_inicio([
        'titulo'   => 'QR de ' . $selected['nombre'],
        'activa'   => 'marcacion',
        'migas'    => [['Inicio', 'index.php'], ['Marcación por QR', 'asistencias.php'], [(string) $selected['nombre'], null]],
        'acciones' => '<a class="btn btn-secundario" href="editar_docente.php?dni=' . urlencode($selected['dni']) . '" aria-label="Editar docente">' . ui_icono('lapiz') . '<span class="btn-texto">Editar docente</span></a>',
    ]);
}
?>
    <?php if ($selected === null): ?>
        <!-- Vista Grid de Docentes -->
        <div class="main-grid-view">
            <div class="encabezado grid-header">
                <div>
                    <h1>Selecciona una docente</h1>
                    <p class="lead">Toca su nombre para mostrar el QR con el que marca entrada y salida desde su celular.</p>
                </div>
            </div>

            <?php if ($emergencySuccess !== ''): ?>
                <div class="alerta alerta-exito emergency-message emergency-success" role="status"><?= ui_icono('ok') ?><span><?php echo htmlspecialchars($emergencySuccess, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php elseif ($emergencyError !== ''): ?>
                <div class="alerta alerta-error emergency-message emergency-error" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($emergencyError, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error err" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if ($deleteMessage !== ''): ?>
                <div class="alerta alerta-exito ok" role="status"><?= ui_icono('ok') ?><span><?php echo htmlspecialchars($deleteMessage, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if (count($docentes) === 0): ?>
                <div class="tarjeta">
                    <div class="vacio empty-grid">
                        <span class="vacio-icono"><?= ui_icono('usuarios', 'icono-lg') ?></span>
                        <h3>No hay docentes registradas aún</h3>
                        <p>Registra a la primera docente para generar su QR de marcación.</p>
                        <a href="docentes.php" class="btn btn-primario btn-link"><?= ui_icono('usuario-mas') ?>Agregar la primera docente</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="filtros">
                    <div class="campo-con-icono">
                        <input class="campo" type="search" placeholder="Buscar por nombre o DNI" aria-label="Buscar docente" data-filtrar="#listaDocentes" autocomplete="off">
                        <?= ui_icono('buscar') ?>
                    </div>
                    <span class="badge badge-neutro"><span data-cuenta="#listaDocentes"><?= $docentesCount ?></span>&nbsp;docentes</span>
                </div>

                <section class="docentes-tarjetas docentes-grid" id="listaDocentes">
                    <?php foreach ($docentes as $doc): ?>
                        <div class="docente-tarjeta docente-btn-wrapper" data-buscar="<?php echo htmlspecialchars($doc['nombre'] . ' ' . $doc['dni'], ENT_QUOTES, 'UTF-8'); ?>">
                            <a href="asistencias.php?dni=<?php echo urlencode($doc['dni']); ?>" class="persona docente-btn" title="Ver QR de <?php echo htmlspecialchars($doc['nombre']); ?>" style="text-decoration:none">
                                <?= ui_avatar((string) $doc['nombre']) ?>
                                <span class="persona-texto">
                                    <span class="persona-nombre docente-name"><?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="persona-dato docente-dni">DNI: <?php echo htmlspecialchars($doc['dni'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (empty($doc['pin_hash'])): ?><span class="badge badge-aviso" style="margin-top:4px">Sin PIN</span><?php endif; ?>
                                </span>
                            </a>
                            <div class="docente-tarjeta-acciones">
                                <a class="btn-icono primario" href="asistencias.php?dni=<?php echo urlencode($doc['dni']); ?>" aria-label="Ver QR de <?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Ver QR"><?= ui_icono('qr') ?></a>
                                <form method="post" class="docente-delete-form">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="dni_delete" value="<?php echo htmlspecialchars($doc['dni'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="button" class="btn-icono peligro btn-delete-docente"
                                            data-confirmar-titulo="¿Eliminar docente?"
                                            data-confirmar="Se eliminará a «<?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>» y ya no podrá marcar asistencia. Esta acción no se puede deshacer."
                                            data-confirmar-boton="Eliminar"
                                            aria-label="Eliminar a <?php echo htmlspecialchars($doc['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-tip="Eliminar"><?= ui_icono('basura') ?></button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </section>
                <div class="tarjeta" data-sin-resultados="#listaDocentes" style="display:none">
                    <div class="vacio">
                        <span class="vacio-icono"><?= ui_icono('buscar', 'icono-lg') ?></span>
                        <h3>Ninguna docente coincide</h3>
                        <p>Revisa el nombre o el DNI que escribiste.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Vista del QR -->
        <?php
        $token = createQrToken((string) ($selected['id'] ?? ''), $tokenTtl);
        $marcarUrl = $publicBase . '/marcar.php?t=' . rawurlencode($token);
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=400x400&data=' . rawurlencode($marcarUrl);
        $diasVigencia = max(1, (int) round($tokenTtl / 86400));
        ?>
        <div class="qr-fullscreen">
            <div class="tarjeta qr-tarjeta qr-container">
                <div class="tarjeta-cuerpo qr-content">
                    <?= ui_avatar((string) $selected['nombre'], 'avatar-xl') ?>
                    <h1 class="qr-title" style="margin-top:12px;font-size:22px"><?php echo htmlspecialchars($selected['nombre'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p class="qr-meta" style="margin-top:6px"><span class="badge badge-neutro">DNI: <?php echo htmlspecialchars($selected['dni'], ENT_QUOTES, 'UTF-8'); ?></span></p>

                    <?php if (empty($selected['pin_hash'])): ?>
                        <div class="alerta alerta-aviso err" style="margin:16px 0 0;text-align:left" role="alert"><?= ui_icono('alerta') ?><span>Esta docente no tiene PIN configurado. Actualiza su registro en <a href="editar_docente.php?dni=<?php echo urlencode($selected['dni']); ?>">Editar docente</a>.</span></div>
                    <?php endif; ?>

                    <div class="qr-marco qr-display">
                        <img src="<?php echo htmlspecialchars($qrUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="QR de <?php echo htmlspecialchars($selected['nombre']); ?>" class="qr-image" width="280" height="280">
                    </div>

                    <p class="qr-pista qr-hint"><?= ui_icono('telefono', 'icono-sm') ?>Escanea este QR desde el celular para marcar entrada o salida.</p>
                    <p class="campo-ayuda" style="margin-top:6px">Válido por <?= $diasVigencia ?> <?= $diasVigencia === 1 ? 'día' : 'días' ?> · cada marcación se confirma con el PIN de la docente.</p>
                </div>
                <div class="tarjeta-pie qr-actions">
                    <a href="asistencias.php" class="btn btn-secundario btn-secondary"><?= ui_icono('izquierda', 'icono-sm') ?>Volver a la lista</a>
                    <a href="editar_docente.php?dni=<?php echo urlencode($selected['dni']); ?>" class="btn btn-primario btn-secondary"><?= ui_icono('lapiz', 'icono-sm') ?>Editar docente</a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div id="emergencyLoginModal" class="modal emergency-modal" role="dialog" aria-modal="true" aria-labelledby="emergencyLoginTitle">
        <div class="modal-caja emergency-card">
            <div class="modal-icono"><?= ui_icono('candado') ?></div>
            <h3 id="emergencyLoginTitle">Acceso seguro</h3>
            <p>Ingresa tu usuario y contraseña del panel para habilitar el registro de emergencia.</p>
            <form id="emergencyLoginForm" onsubmit="return submitEmergencyLogin(event);">
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="emergencyUser">Usuario (email)</label>
                    <div class="campo-con-icono">
                        <input class="campo" id="emergencyUser" name="email" type="text" placeholder="ejemplo@colegio.edu" required autocomplete="username" autocapitalize="off">
                        <?= ui_icono('correo') ?>
                    </div>
                </div>
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="emergencyPass">Contraseña</label>
                    <div class="campo-con-icono con-boton">
                        <input class="campo" id="emergencyPass" name="password" type="password" placeholder="Contraseña" required autocomplete="current-password">
                        <?= ui_icono('candado') ?>
                        <button type="button" class="campo-boton" data-ver-clave="emergencyPass" aria-label="Mostrar contraseña" aria-pressed="false">
                            <span class="ver-si"><?= ui_icono('ojo') ?></span><span class="ver-no" style="display:none"><?= ui_icono('ojo-no') ?></span>
                        </button>
                    </div>
                </div>
                <div class="modal-acciones">
                    <button type="button" class="btn btn-secundario btn-emergency-cancel" onclick="hideEmergencyLoginModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primario btn-emergency-submit"><?= ui_icono('entrar', 'icono-sm') ?>Entrar</button>
                </div>
            </form>
            <div id="emergencyLoginError" class="alerta alerta-error" style="display:none;margin:14px 0 0;" role="alert"></div>
        </div>
    </div>

    <div id="emergencyModal" class="modal emergency-modal" role="dialog" aria-modal="true" aria-labelledby="emergencyTitle">
        <div class="modal-caja emergency-card">
            <div class="modal-icono peligro"><?= ui_icono('escudo') ?></div>
            <h3 id="emergencyTitle">Asistencia con PIN de emergencia</h3>
            <p>Ingresa DNI y PIN cuando el docente no tenga el teléfono disponible.</p>
            <form method="post">
                <input type="hidden" name="action" value="emergency_mark">
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="emergencyDni">DNI</label>
                    <div class="campo-con-icono">
                        <input class="campo" id="emergencyDni" name="emergency_dni" type="text" inputmode="numeric" pattern="\d*" value="<?php echo htmlspecialchars($emergencyDni, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej. 12345678" required autocomplete="off">
                        <?= ui_icono('dni') ?>
                    </div>
                </div>
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="emergencyPin">PIN</label>
                    <input class="pin-campo" id="emergencyPin" name="emergency_pin" type="password" inputmode="numeric" maxlength="6" placeholder="••••••" required autocomplete="off">
                </div>
                <div class="modal-acciones">
                    <button type="button" class="btn btn-secundario btn-emergency-cancel" onclick="hideEmergencyModal()">Cancelar</button>
                    <button type="submit" class="btn btn-peligro btn-emergency-submit"><?= ui_icono('check', 'icono-sm') ?>Registrar asistencia</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showEmergencyModal(event) {
            event.preventDefault();
            // Primero mostrar mini-login
            document.getElementById('emergencyLoginModal').classList.add('show');
            document.getElementById('emergencyLoginError').style.display = 'none';
            setTimeout(function () { var u = document.getElementById('emergencyUser'); if (u) { u.focus(); } }, 80);
        }

        function hideEmergencyLoginModal() {
            document.getElementById('emergencyLoginModal').classList.remove('show');
        }

        async function submitEmergencyLogin(e) {
            e.preventDefault();
            const email = document.getElementById('emergencyUser').value.trim();
            const password = document.getElementById('emergencyPass').value;

            try {
                const fd = new FormData();
                fd.append('email', email);
                fd.append('password', password);

                const res = await fetch('emergency_login.php', { method: 'POST', body: fd });
                const json = await res.json();
                if (json.ok) {
                    hideEmergencyLoginModal();
                    // Mostrar modal de emergencia para PIN
                    document.getElementById('emergencyModal').classList.add('show');
                    setTimeout(function () { var d = document.getElementById('emergencyDni'); if (d) { d.focus(); } }, 80);
                } else {
                    const el = document.getElementById('emergencyLoginError');
                    el.textContent = json.error || 'Credenciales inválidas';
                    el.style.display = 'flex';
                }
            } catch (err) {
                const el = document.getElementById('emergencyLoginError');
                el.textContent = 'Error de conexión';
                el.style.display = 'flex';
            }

            return false;
        }

        function hideEmergencyModal() {
            document.getElementById('emergencyModal').classList.remove('show');
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                hideEmergencyModal();
            }
        });

        /* Desde el panel: «Marcación de emergencia» abre directo el acceso con PIN. */
        if (window.location.hash === '#pin' && document.getElementById('emergencyLoginModal')) {
            showEmergencyModal({ preventDefault: function () {} });
        }
    </script>
<?php ui_fin(); ?>
