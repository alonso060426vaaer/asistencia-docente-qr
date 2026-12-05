<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/password_reset_lib.php';

redirectIfLoggedIn();
ensureSessionStarted();
sendNoCacheHeaders();

$selector = trim((string) ($_GET['s'] ?? ($_POST['s'] ?? '')));
$validator = trim((string) ($_GET['v'] ?? ($_POST['v'] ?? '')));
$error = '';
$success = '';
$tokenValid = false;
$resetRow = null;

if ($selector === '' || $validator === '') {
    $error = 'Token de recuperacion no encontrado.';
} elseif (!isSelectorFormatValid($selector) || !isValidatorFormatValid($validator)) {
    $error = 'El enlace no es valido o ya vencio.';
} else {
    $connCheck = openDatabaseConnection();
    if ($connCheck) {
        $tokenRow = dbFindValidResetToken($connCheck, $selector);
        if ($tokenRow) {
            $validatorHash = hashPasswordResetValidator($validator);
            $tokenValid = hash_equals((string) $tokenRow['validator_hash'], $validatorHash);
            $resetRow = $tokenRow;
        }
    }

    if (!$tokenValid) {
        $error = 'El enlace no es valido o ya vencio.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!isStrongPassword($newPassword)) {
        $error = 'Usa al menos 8 caracteres, con mayuscula, minuscula y numero.';
    } elseif (!hash_equals($newPassword, $confirmPassword)) {
        $error = 'La confirmacion no coincide.';
    } else {
        $conn = openDatabaseConnection();
        if (!$conn) {
            $error = 'No se pudo actualizar la contraseña. Intenta nuevamente.';
        } else {
            try {
                $validatorHash = hashPasswordResetValidator($validator);
                $resetRow = dbFindValidResetToken($conn, $selector);

                if (!$resetRow) {
                    throw new RuntimeException('El enlace no es valido o ya fue utilizado.');
                }

                if (!hash_equals((string) $resetRow['validator_hash'], $validatorHash)) {
                    throw new RuntimeException('El enlace no es valido o ya fue utilizado.');
                }

                $userId = (int) $resetRow['user_id'];
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

                if (!dbUpdateUserPassword($conn, $userId, $passwordHash)) {
                    throw new RuntimeException('No se pudo actualizar el usuario.');
                }

                $resetId = (int) $resetRow['id'];
                if (!dbMarkResetUsedById($conn, $resetId)) {
                    throw new RuntimeException('No se pudo cerrar el token.');
                }

                dbCloseOtherResetTokens($conn, $userId, $resetId);

                header('Location: login.php?msg=' . urlencode('Contraseña actualizada. Ya puedes iniciar sesión.'));
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<?php require_once __DIR__ . '/includes/ui.php'; ui_head('Nueva contraseña'); ?>
</head>
<body>
<div class="acceso-pantalla">
    <section class="acceso-panel" aria-label="Institución">
        <img class="acceso-escudo" src="data/colegio-400.png" alt="Escudo del colegio" width="120" height="120">
        <h1>Control de Asistencia Docente</h1>
        <p class="acceso-colegio">Institución Educativa Privada «San Pedro SAC»</p>
        <p>Define una contraseña segura: así nadie más entra al panel administrativo.</p>
    </section>

    <main class="acceso-formulario">
        <div class="acceso-caja">
            <h2>Nueva contraseña</h2>
            <p>Define una contraseña nueva para tu cuenta.</p>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error error" role="alert"><?= ui_icono('alerta') ?><span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alerta alerta-exito notice" role="status"><?= ui_icono('ok') ?><span><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></span></div>
            <?php endif; ?>

            <form class="login-form" method="post" action="reset_password.php">
                <?php if ($tokenValid): ?>
                    <input type="hidden" name="s" value="<?php echo htmlspecialchars($selector, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="v" value="<?php echo htmlspecialchars($validator, ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="campo-grupo">
                        <label class="campo-etiqueta" for="new_password">Nueva contraseña</label>
                        <div class="campo-con-icono con-boton">
                            <input class="campo" type="password" id="new_password" name="new_password" required autocomplete="new-password" minlength="8">
                            <?= ui_icono('candado') ?>
                            <button type="button" class="campo-boton" data-ver-clave="new_password" aria-label="Mostrar contraseña" aria-pressed="false">
                                <span class="ver-si"><?= ui_icono('ojo') ?></span><span class="ver-no" style="display:none"><?= ui_icono('ojo-no') ?></span>
                            </button>
                        </div>
                    </div>

                    <div class="campo-grupo">
                        <label class="campo-etiqueta" for="confirm_password">Confirmar contraseña</label>
                        <div class="campo-con-icono">
                            <input class="campo" type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" minlength="8">
                            <?= ui_icono('candado') ?>
                        </div>
                    </div>

                    <p class="campo-ayuda hint" style="margin:-4px 0 16px;">Debe tener minimo 8 caracteres, al menos una mayuscula, una minuscula y un numero.</p>

                    <button type="submit" class="btn btn-primario btn-bloque btn-grande"><?= ui_icono('guardar') ?>Guardar contraseña</button>
                <?php endif; ?>
            </form>
            <a class="enlace-suave forgot" href="login.php" style="margin-top:12px;"><?= ui_icono('izquierda', 'icono-sm') ?>Volver al inicio de sesión</a>
        </div>
    </main>
</div>
<script src="<?= ui_e(ui_version('data/app.js')) ?>"></script>
</body>
</html>
