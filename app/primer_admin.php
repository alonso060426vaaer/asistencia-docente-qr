<?php
/*
 * PRIMERA CUENTA DE ADMINISTRADOR (26/11/2026)
 * Sirve una sola vez: cuando la base está vacía (recién subida a la nube) no
 * hay con qué iniciar sesión, así que aquí se crea la primera cuenta. Apenas
 * existe un usuario, esta página ya no deja crear nada y manda al login.
 * La contraseña la escribe la persona: nunca queda en el código.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/password_reset_lib.php';
require_once __DIR__ . '/includes/ui.php';

redirectIfLoggedIn();
ensureSessionStarted();
sendNoCacheHeaders();

$conn = openDatabaseConnection();
if (!$conn) {
    header('Location: login.php?error=' . urlencode('Error de conexión a la base de datos'));
    exit;
}

if (dbContarUsuarios($conn) > 0) {
    header('Location: login.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Escribe un correo válido: con él vas a iniciar sesión.';
    } elseif (!isStrongPassword($password)) {
        $error = 'Usa al menos 8 caracteres, con mayúscula, minúscula y número.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'Las dos contraseñas no coinciden.';
    } elseif (dbContarUsuarios($conn) > 0) {
        header('Location: login.php');
        exit;
    } elseif (!dbCrearUsuario($conn, $email, password_hash($password, PASSWORD_DEFAULT), 'admin')) {
        $error = 'No se pudo crear la cuenta. Intenta de nuevo.';
    } else {
        $user = dbFindActiveUserByEmail($conn, $email);
        if ($user) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = $user['id'];
            $_SESSION['usuario'] = $user['usuario'];
            $_SESSION['rol'] = $user['rol'];
            header('Location: index.php');
            exit;
        }
        header('Location: login.php?msg=' . urlencode('Cuenta creada. Ya puedes iniciar sesión.'));
        exit;
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<?php ui_head('Crear administrador'); ?>
</head>
<body>
<div class="acceso-pantalla">
    <section class="acceso-panel" aria-label="Institución">
        <img class="acceso-escudo" src="data/colegio-400.png" alt="Escudo del colegio" width="120" height="120">
        <h1>Control de Asistencia Docente</h1>
        <p class="acceso-colegio">Institución Educativa Privada «San Pedro SAC»</p>
        <p>El sistema está recién instalado. Crea la cuenta con la que vas a entrar al panel administrativo.</p>
    </section>

    <main class="acceso-formulario">
        <div class="acceso-caja">
            <h2>Crear administrador</h2>
            <p>Esta pantalla sale una sola vez: cuando ya hay una cuenta, desaparece.</p>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error" role="alert"><?= ui_icono('alerta') ?><span><?= ui_e($error) ?></span></div>
            <?php endif; ?>

            <form class="login-form" method="post" action="primer_admin.php">
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="email">Correo electrónico</label>
                    <div class="campo-con-icono">
                        <input class="campo" type="email" id="email" name="email" required autocomplete="username" placeholder="nombre@colegio.edu.pe" autocapitalize="off" spellcheck="false" value="<?= ui_e($email) ?>">
                        <?= ui_icono('correo') ?>
                    </div>
                </div>

                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="password">Contraseña</label>
                    <div class="campo-con-icono con-boton">
                        <input class="campo" type="password" id="password" name="password" required autocomplete="new-password" minlength="8">
                        <?= ui_icono('candado') ?>
                        <button type="button" class="campo-boton" data-ver-clave="password" aria-label="Mostrar contraseña" aria-pressed="false">
                            <span class="ver-si"><?= ui_icono('ojo') ?></span><span class="ver-no" style="display:none"><?= ui_icono('ojo-no') ?></span>
                        </button>
                    </div>
                </div>

                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="confirm_password">Repite la contraseña</label>
                    <div class="campo-con-icono">
                        <input class="campo" type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" minlength="8">
                        <?= ui_icono('candado') ?>
                    </div>
                </div>

                <p class="campo-ayuda" style="margin:-4px 0 16px;">Mínimo 8 caracteres, con al menos una mayúscula, una minúscula y un número.</p>

                <button type="submit" class="btn btn-primario btn-bloque btn-grande"><?= ui_icono('guardar') ?>Crear cuenta y entrar</button>
            </form>
        </div>
    </main>
</div>
<script src="<?= ui_e(ui_version('data/app.js')) ?>"></script>
</body>
</html>
