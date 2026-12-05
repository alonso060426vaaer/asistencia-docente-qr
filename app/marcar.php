<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage.php';

function getOrCreateDeviceKey(): string
{
    $cookieName = 'asistencia_device_key';
    $existing = trim((string) ($_COOKIE[$cookieName] ?? ''));

    if ($existing !== '' && preg_match('/^[a-f0-9]{32}$/', $existing)) {
        return $existing;
    }

    try {
        $key = bin2hex(random_bytes(16));
    } catch (Exception $exception) {
        $key = md5((string) microtime(true) . '|' . mt_rand());
    }

    setcookie($cookieName, $key, [
        'expires' => time() + (86400 * 180),
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $_COOKIE[$cookieName] = $key;

    return $key;
}

// extractDatePart() viene de storage.php (estaba repetida aqui y PHP se caia con
// «Cannot redeclare»: la pagina de marcar quedaba en blanco). 26/11/2026.

function getTodayDeviceStats(array $marcaciones, string $deviceKey): array
{
    $today = date('Y-m-d');
    $count = 0;
    $ownerDni = '';

    foreach ($marcaciones as $row) {
        if (!is_array($row)) {
            continue;
        }

        if ((string) ($row['device_key'] ?? '') !== $deviceKey) {
            continue;
        }

        if (extractDatePart($row) !== $today) {
            continue;
        }

        $count++;

        if ($ownerDni === '') {
            $ownerDni = (string) ($row['dni'] ?? '');
        }
    }

    return [
        'count' => $count,
        'owner_dni' => $ownerDni,
        'date' => $today,
    ];
}

function saveAttendanceMessage(string $line): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $file = $dir . '/mensajes_marcacion.log';
    @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function formatMarcacionFecha(array $registro): string
{
    $raw = trim((string) ($registro['fecha_hora'] ?? ''));

    if ($raw === '') {
        $fecha = trim((string) ($registro['fecha'] ?? ''));
        $hora = trim((string) ($registro['hora'] ?? ''));
        $raw = trim($fecha . ' ' . $hora);
    }

    if ($raw === '') {
        return 'Sin fecha';
    }

    try {
        $dateTime = new DateTime($raw);
        return $dateTime->format('d/m/Y, H:i:s');
    } catch (Exception $exception) {
        return $raw;
    }
}

function findSameDayMarcacion(array $marcaciones, string $dni, string $tipo, string $fecha): ?array
{
    for ($i = count($marcaciones) - 1; $i >= 0; $i--) {
        $row = $marcaciones[$i];
        if ((string) ($row['dni'] ?? '') !== $dni) {
            continue;
        }

        if (strtoupper(trim((string) ($row['tipo'] ?? ''))) !== strtoupper($tipo)) {
            continue;
        }

        if (extractDatePart($row) !== $fecha) {
            continue;
        }

        return $row;
    }

    return null;
}

function findLastSameDayMarcacion(array $marcaciones, string $dni, string $fecha): ?array
{
    $lastRecord = null;
    $lastTimestamp = 0;

    foreach ($marcaciones as $row) {
        if ((string) ($row['dni'] ?? '') !== $dni) {
            continue;
        }

        if (extractDatePart($row) !== $fecha) {
            continue;
        }

        $fechaHora = trim((string) ($row['fecha_hora'] ?? ''));
        if ($fechaHora === '') {
            $rawFecha = trim((string) ($row['fecha'] ?? ''));
            $rawHora = trim((string) ($row['hora'] ?? ''));
            $fechaHora = trim($rawFecha . ' ' . $rawHora);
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

        if ($timestamp >= $lastTimestamp) {
            $lastTimestamp = $timestamp;
            $lastRecord = $row;
        }
    }

    return $lastRecord;
}

$tokenInput = trim($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['t'] ?? '') : ($_GET['t'] ?? ''));
$mensaje = '';
$tipoMarcado = '';
$persona = null;
$error = '';
$mostrarAcciones = false;
$pinValue = '';
$estadoActual = 'NO INICIADO';
$estadoDetalle = 'Aun no se registra una entrada.';
$ultimoRegistro = null;
$siguienteAccion = 'ENTRADA';
$accionSubtitulo = 'Registrar inicio de jornada';
$accionColor = 'entry';
$accionIcono = '&#8593;';
$deviceKey = getOrCreateDeviceKey();

$docentesMap = loadDocentes();

if ($tokenInput === '') {
    $error = 'QR invalido: token ausente. Regenera el QR desde Asistencias.';
} else {
    $verify = verifyQrToken($tokenInput);

    if (!($verify['ok'] ?? false)) {
        $error = 'QR invalido: ' . ($verify['reason'] ?? 'no autorizado');
    } else {
        $found = findDocenteById($docentesMap, (string) $verify['docente_id']);

        if ($found === null) {
            $error = 'La docente del QR no existe en registros.';
        } else {
            $dni = (string) $found['dni'];
            $docente = $found['docente'];

            if (empty($docente['pin_hash'])) {
                $error = 'La docente no tiene PIN configurado. Actualiza su registro.';
            } else {
                $lockUntil = (int) ($docente['locked_until'] ?? 0);
                $failedAttempts = (int) ($docente['failed_attempts'] ?? 0);
                $isLocked = $lockUntil > time();

                if ($isLocked) {
                    $mins = (int) ceil(($lockUntil - time()) / 60);
                    $error = 'PIN bloqueado temporalmente. Intenta en ' . max(1, $mins) . ' minuto(s).';
                }

                $persona = [
                    'dni' => $docente['dni'],
                    'nombres' => $docente['nombre'],
                ];

                $marcaciones = loadMarcaciones();
                $deviceStats = getTodayDeviceStats($marcaciones, $deviceKey);
                $deviceCountToday = (int) ($deviceStats['count'] ?? 0);
                $deviceOwnerDni = (string) ($deviceStats['owner_dni'] ?? '');
                $fechaHoy = date('Y-m-d');

                if ($deviceOwnerDni !== '' && $deviceOwnerDni !== $persona['dni']) {
                    $error = 'Este dispositivo ya marco hoy para otro usuario. Este QR no corresponde a tu usuario.';
                    $mostrarAcciones = false;
                }

                $ultimoRegistro = findLastSameDayMarcacion($marcaciones, $persona['dni'], $fechaHoy);

                if ($ultimoRegistro !== null) {
                    $ultimoTipo = strtoupper((string) ($ultimoRegistro['tipo'] ?? ''));
                    if ($ultimoTipo === 'ENTRADA') {
                        $estadoActual = 'EN JORNADA';
                        $estadoDetalle = 'Ya registraste tu entrada. Ahora corresponde la salida.';
                        $siguienteAccion = 'SALIDA';
                        $accionSubtitulo = 'Registrar cierre de jornada';
                        $accionColor = 'exit';
                        $accionIcono = '&#8595;';
                    } else {
                        $estadoActual = 'JORNADA FINALIZADA';
                        $estadoDetalle = 'Tu ultimo registro fue la salida. La siguiente jornada comienza con entrada.';
                    }
                }

                if ($error === '') {
                    $mostrarAcciones = true;
                }

                if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
                    $tipoSeleccionado = strtoupper(trim($_POST['tipo'] ?? ''));
                    $pinValue = preg_replace('/\D+/', '', trim($_POST['pin'] ?? ''));
                    $maxScansPerDay = defined('DEVICE_MAX_SCANS_PER_DAY') ? (int) DEVICE_MAX_SCANS_PER_DAY : 2;

                    if ($tipoSeleccionado !== 'ENTRADA' && $tipoSeleccionado !== 'SALIDA') {
                        $error = 'Selecciona un tipo de marcado valido.';
                    } elseif ($tipoSeleccionado === 'ENTRADA' && $ultimoRegistro !== null && strtoupper((string) ($ultimoRegistro['tipo'] ?? '')) === 'ENTRADA') {
                        $error = 'No puedes marcar entrada. Ya tienes una entrada activa. Registra la SALIDA primero.';
                    } elseif ($pinValue === '') {
                        $error = 'Ingresa tu PIN para confirmar el marcado.';
                    } elseif ($deviceOwnerDni !== '' && $deviceOwnerDni !== $persona['dni']) {
                        $error = 'Este dispositivo ya marco hoy para otro usuario. Este QR no corresponde a tu usuario.';
                    // Validación deshabilitada: límite de 2 marcaciones por dispositivo
                    // } elseif ($deviceCountToday >= $maxScansPerDay) {
                    //     $error = 'Este dispositivo ya alcanzo el maximo de ' . $maxScansPerDay . ' marcaciones por hoy.';
                    // }
                    } elseif (!password_verify($pinValue, (string) $docente['pin_hash'])) {
                        $failedAttempts++;

                        $maxAttempts = defined('MAX_PIN_ATTEMPTS') ? (int) MAX_PIN_ATTEMPTS : 3;
                        $lockMinutes = defined('PIN_LOCK_MINUTES') ? (int) PIN_LOCK_MINUTES : 5;

                        if ($failedAttempts >= $maxAttempts) {
                            $docente['failed_attempts'] = 0;
                            $docente['locked_until'] = time() + ($lockMinutes * 60);
                            $error = 'PIN incorrecto. Registro bloqueado por ' . $lockMinutes . ' minutos.';
                        } else {
                            $docente['failed_attempts'] = $failedAttempts;
                            $docente['locked_until'] = 0;
                            $pendientes = $maxAttempts - $failedAttempts;
                            $error = 'PIN incorrecto. Intentos restantes: ' . $pendientes . '.';
                        }

                        $docentesMap[$dni] = $docente;
                        saveDocentes($docentesMap);
                    } else {
                        $docente['failed_attempts'] = 0;
                        $docente['locked_until'] = 0;
                        $docentesMap[$dni] = $docente;
                        saveDocentes($docentesMap);

                        $tipoMarcado = $tipoSeleccionado;
                        $origen = 'QR-FIRMADO-PIN';
                        $momento = date('Y-m-d H:i:s');
                        $fechaHoy = date('Y-m-d');

                        $existingMarcacion = findSameDayMarcacion($marcaciones, $persona['dni'], $tipoMarcado, $fechaHoy);
                        if ($existingMarcacion !== null && isset($existingMarcacion['id'])) {
                            $saved = updateMarcacion((int) $existingMarcacion['id'], [
                                'dni' => $persona['dni'],
                                'nombres' => $persona['nombres'],
                                'tipo' => $tipoMarcado,
                                'fecha_hora' => $momento,
                                'origen' => $origen,
                            ]);
                        } else {
                            $saved = appendMarcacion([
                                'dni' => $persona['dni'],
                                'nombres' => $persona['nombres'],
                                'tipo' => $tipoMarcado,
                                'fecha_hora' => $momento,
                                'origen' => $origen,
                                'device_key' => $deviceKey,
                            ]);
                        }

                        if (!$saved) {
                            $error = 'No se pudo guardar la marcacion en archivo.';
                            $tipoMarcado = '';
                        } else {
                            $ultimoRegistro = [
                                'id' => isset($existingMarcacion['id']) ? $existingMarcacion['id'] : null,
                                'dni' => $persona['dni'],
                                'nombres' => $persona['nombres'],
                                'tipo' => $tipoMarcado,
                                'fecha_hora' => $momento,
                                'origen' => $origen,
                            ];

                            if ($tipoMarcado === 'ENTRADA') {
                                $estadoActual = 'EN JORNADA';
                                $estadoDetalle = 'Ya registraste tu entrada. Ahora corresponde la salida.';
                                $siguienteAccion = 'SALIDA';
                                $accionSubtitulo = 'Registrar cierre de jornada';
                                $accionColor = 'exit';
                                $accionIcono = '&#8595;';
                            } else {
                                $estadoActual = 'JORNADA FINALIZADA';
                                $estadoDetalle = 'Tu ultimo registro fue la salida. La siguiente jornada comienza con entrada.';
                                $siguienteAccion = 'ENTRADA';
                                $accionSubtitulo = 'Registrar inicio de jornada';
                                $accionColor = 'entry';
                                $accionIcono = '&#8593;';
                            }

                            $mensaje = 'Marcado ' . strtolower($tipoMarcado) . ' registrado correctamente en tu telefono.';
                            $logLine = sprintf(
                                '[%s] %s | DNI:%s | NOMBRE:%s | ORIGEN:%s',
                                $momento,
                                $tipoMarcado,
                                $persona['dni'],
                                $persona['nombres'],
                                $origen
                            );
                            saveAttendanceMessage($logLine);
                        }
                    }
                } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST' && $error === '') {
                    $mensaje = 'Listo para registrar tu ' . strtolower($siguienteAccion) . '. Confirma con tu PIN.';
                }
            }
        }
    }
}
?>
<?php
require_once __DIR__ . '/includes/ui.php';
$claseEstado = $estadoActual === 'EN JORNADA' ? 'badge-exito' : ($estadoActual === 'JORNADA FINALIZADA' ? 'badge-info' : 'badge-neutro');
?>
<!doctype html>
<html lang="es">
<head>
<?php ui_head('Marcación de asistencia'); ?>
</head>
<body>
    <main class="terminal phone-view">
        <header class="terminal-barra topbar">
            <div class="terminal-marca title-row">
                <img src="data/colegio-96.png" alt="" width="38" height="38">
                <div>
                    <strong>Marcación de asistencia</strong>
                    <span>I.E.P. «San Pedro SAC»</span>
                </div>
            </div>
            <a class="terminal-panel" href="index.php" aria-label="Ir al panel administrativo" title="Panel administrativo"><?= ui_icono('panel') ?></a>
        </header>

        <div class="terminal-cuerpo mobile-content">
            <div class="reloj" data-reloj>
                <div class="reloj-hora"><span data-reloj-hora><?= date('H:i') ?></span><span class="reloj-seg" data-reloj-seg><?= date('s') ?></span></div>
                <div class="reloj-fecha" data-reloj-fecha><?= date('d/m/Y') ?></div>
            </div>

            <?php if ($error !== ''): ?>
                <section class="tarjeta terminal-error err" role="alert">
                    <span class="vacio-icono"><?= ui_icono('alerta', 'icono-lg') ?></span>
                    <h2>No se pudo marcar</h2>
                    <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php if ($persona !== null): ?>
                        <p style="margin-top:12px"><span class="badge badge-neutro"><?php echo htmlspecialchars($persona['nombres'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span></p>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="tarjeta terminal-tarjeta status-card">
                    <div class="terminal-persona status-card-top">
                        <?= ui_avatar((string) ($persona['nombres'] ?? ''), 'avatar-lg') ?>
                        <div class="persona-texto">
                            <span class="persona-dato status-label">Docente</span>
                            <span class="persona-nombre status-name"><?php echo htmlspecialchars($persona['nombres'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="persona-dato">DNI: <?php echo htmlspecialchars($persona['dni'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    </div>
                    <div class="terminal-estado status-grid">
                        <div class="terminal-dato status-row">
                            <small class="status-caption">Estado actual</small>
                            <span class="badge <?= $claseEstado ?> status-value"><?php echo htmlspecialchars($estadoActual, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="terminal-dato status-row">
                            <small class="status-caption">Último registro</small>
                            <strong class="status-value"><?php echo htmlspecialchars($ultimoRegistro !== null ? formatMarcacionFecha($ultimoRegistro) : 'Sin registros', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                    <p class="terminal-detalle status-detail"><?php echo htmlspecialchars($estadoDetalle, ENT_QUOTES, 'UTF-8'); ?></p>
                </section>

                <?php if ($mostrarAcciones): ?>
                    <button class="boton-marcar btn-mark <?php echo htmlspecialchars($accionColor, ENT_QUOTES, 'UTF-8'); ?> single-action" type="button" onclick="showPinModal('<?php echo htmlspecialchars($siguienteAccion, ENT_QUOTES, 'UTF-8'); ?>')">
                        <span class="boton-marcar-icono mark-icon"><?= ui_icono($siguienteAccion === 'SALIDA' ? 'abajo' : 'arriba') ?></span>
                        <span class="boton-marcar-texto">
                            <small>Próxima acción</small>
                            <strong class="mark-title"><?php echo htmlspecialchars($siguienteAccion, ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span class="mark-subtitle"><?php echo htmlspecialchars($accionSubtitulo, ENT_QUOTES, 'UTF-8'); ?></span>
                        </span>
                    </button>
                    <?php if ($tipoMarcado === '' && $mensaje !== ''): ?>
                        <p class="terminal-detalle" style="text-align:center"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php endif; ?>

                    <!-- Modal para PIN -->
                    <div id="pinModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="pinTitulo">
                        <div class="modal-caja" style="text-align:center">
                            <div class="modal-icono"><?= ui_icono('candado') ?></div>
                            <h3 id="pinTitulo">Confirma con tu PIN</h3>
                            <p>Para registrar tu <strong id="pinTipo"><?php echo htmlspecialchars(strtolower($siguienteAccion), ENT_QUOTES, 'UTF-8'); ?></strong> ingresa tu PIN de seguridad.</p>
                            <form id="pinForm" method="post">
                                <input type="hidden" name="t" value="<?php echo htmlspecialchars($tokenInput, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="tipo" id="tipoInput">
                                <input class="pin-campo pin-input" id="pinInput" name="pin" type="password" inputmode="numeric" maxlength="6" placeholder="••••" required autofocus autocomplete="off" aria-label="PIN">
                                <div class="modal-acciones" style="margin-top:18px">
                                    <button type="button" class="btn btn-secundario" onclick="hidePinModal()">Cancelar</button>
                                    <button type="submit" class="btn btn-primario"><?= ui_icono('check', 'icono-sm') ?>Aceptar</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <script>
                    function showPinModal(tipo) {
                        document.getElementById('tipoInput').value = tipo;
                        document.getElementById('pinInput').value = '';
                        var t = document.getElementById('pinTipo');
                        if (t) { t.textContent = String(tipo).toLowerCase(); }
                        document.getElementById('pinModal').classList.add('show');
                        setTimeout(function(){ document.getElementById('pinInput').focus(); }, 100);
                    }
                    function hidePinModal() {
                        document.getElementById('pinModal').classList.remove('show');
                    }
                    document.addEventListener('keydown', function(e){
                        if(e.key === 'Escape') hidePinModal();
                    });
                    document.getElementById('pinForm').addEventListener('submit', function(){
                        hidePinModal();
                    });
                    </script>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <p class="terminal-pie footer-copy">Sistema seguro · QR firmado y PIN personal<br>&copy; <?= date('Y') ?> - Todos los derechos reservados</p>
    </main>

    <?php if ($error === '' && $tipoMarcado !== ''): ?>
        <div id="resultOverlay" class="result-overlay visible" role="alert" aria-live="assertive">
            <div class="result-card <?php echo $tipoMarcado === 'ENTRADA' ? 'entry' : 'exit'; ?>">
                <div class="result-icon"><?= ui_icono($tipoMarcado === 'ENTRADA' ? 'check' : 'salir') ?></div>
                <h3 class="result-title"><?php echo htmlspecialchars(ucfirst(strtolower($tipoMarcado)), ENT_QUOTES, 'UTF-8'); ?> registrada</h3>
                <p class="result-text"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></p>
                <button type="button" class="btn btn-secundario btn-bloque" style="margin-top:18px" onclick="document.getElementById('resultOverlay').classList.remove('visible')">Listo</button>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($error === '' && $tipoMarcado !== ''): ?>
        <script>
            if (navigator.vibrate) {
                navigator.vibrate([120, 80, 120]);
            }

            setTimeout(function () {
                var overlay = document.getElementById('resultOverlay');
                if (overlay) {
                    overlay.classList.remove('visible');
                }
            }, 4000);

            document.addEventListener('click', function (e) {
                var overlay = document.getElementById('resultOverlay');
                if (overlay && e.target === overlay) {
                    overlay.classList.remove('visible');
                }
            });
        </script>
    <?php endif; ?>
    <script src="<?= ui_e(ui_version('data/app.js')) ?>"></script>
    <script>
    function goBack() {
        window.history.back();
    }
    </script>
</body>
</html>
