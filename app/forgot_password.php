<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/password_reset_lib.php';

redirectIfLoggedIn();
ensureSessionStarted();
sendNoCacheHeaders();

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $genericSuccess = 'Si el correo existe, recibira un enlace de recuperacion.';

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo valido.';
    } else {
        $conn = openDatabaseConnection();
        if (!$conn) {
            $error = 'No se pudo procesar la solicitud. Intenta nuevamente.';
        } else {
            dbDeleteExpiredPasswordResets($conn);

            $ip = getRequestIp();
            $cooldownSeconds = defined('PASSWORD_RESET_REQUEST_COOLDOWN_SECONDS') ? (int) PASSWORD_RESET_REQUEST_COOLDOWN_SECONDS : 90;
            $isLimited = isPasswordResetRateLimited($conn, $email, $ip) || isInResetCooldown($conn, $email, $cooldownSeconds);

            if (!$isLimited) {
                $user = dbFindActiveUserByEmail($conn, $email);

                if ($user) {
                    $selector = generatePasswordResetSelector();
                    $validator = generatePasswordResetValidator();
                    $validatorHash = hashPasswordResetValidator($validator);
                    $ttl = defined('PASSWORD_RESET_TTL_MINUTES') ? (int) PASSWORD_RESET_TTL_MINUTES : 30;
                    $expiresAt = passwordResetExpiresAt($ttl);
                    $ua = getUserAgent();
                    $userId = (int) $user['id'];

                    dbInvalidatePasswordResetsByUser($conn, $userId);
                    dbInsertPasswordReset($conn, [
                        'user_id' => $userId,
                        'selector' => $selector,
                        'validator_hash' => $validatorHash,
                        'expires_at' => $expiresAt,
                        'requested_email' => $email,
                        'requested_ip' => $ip,
                        'user_agent' => $ua,
                    ]);

                    $link = buildResetLink($selector, $validator);
                    sendPasswordResetMessage($email, $link);
                }
            }

            $success = $genericSuccess;
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<?php require_once __DIR__ . '/includes/ui.php'; ui_head('Recuperar contraseña'); ?>
</head>
<body>
<div class="acceso-pantalla">
    <section class="acceso-panel" aria-label="Institución">
        <img class="acceso-escudo" src="data/colegio-400.png" alt="Escudo del colegio" width="120" height="120">
        <h1>Control de Asistencia Docente</h1>
        <p class="acceso-colegio">Institución Educativa Privada «San Pedro SAC»</p>
        <p>Te enviaremos un enlace temporal para que definas una contraseña nueva.</p>
    </section>

    <main class="acceso-formulario">
        <div class="acceso-caja">
            <h2>Recuperar contraseña</h2>
            <p>Ingresa tu correo y te enviaremos un enlace temporal para restablecer tu clave.</p>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error error" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alerta alerta-exito notice" role="status"><?= ui_icono('ok') ?><span><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></span></div>
                <p class="campo-ayuda hint" style="margin:-6px 0 16px;">En desarrollo: revisa logs/password_reset_links.log. En produccion: configura PASSWORD_RESET_DELIVERY_MODE = 'mail'.</p>
            <?php endif; ?>

            <form class="login-form" method="post" action="forgot_password.php">
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="email">Correo electrónico</label>
                    <div class="campo-con-icono">
                        <input class="campo" type="email" id="email" name="email" required autocomplete="email" placeholder="nombre@colegio.edu.pe" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <?= ui_icono('correo') ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primario btn-bloque btn-grande"><?= ui_icono('correo') ?>Generar enlace</button>
            </form>
            <a class="enlace-suave forgot" href="login.php" style="margin-top:12px;"><?= ui_icono('izquierda', 'icono-sm') ?>Volver al inicio de sesión</a>
        </div>
    </main>
</div>
</body>
</html>
