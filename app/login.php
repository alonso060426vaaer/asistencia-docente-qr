<?php
// login.php
// Página de inicio de sesión visual estilo profesional
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/includes/ui.php';
redirectIfLoggedIn();

$login_error = $_GET['error'] ?? '';
$login_msg = $_GET['msg'] ?? '';
// logout.php avisa por «error» que la sesión se cerró: eso no es un error.
$login_info = (stripos((string) $login_error, 'cerrada') !== false);

/* Base recién instalada (en la nube): todavía no hay ninguna cuenta, así que
   primero se crea la del administrador. */
require_once __DIR__ . '/db.php';
$connLogin = openDatabaseConnection();
if ($connLogin && function_exists('dbContarUsuarios') && dbContarUsuarios($connLogin) === 0 && getDatabaseLastError() === '') {
    header('Location: primer_admin.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<?php ui_head('Iniciar sesión'); ?>
</head>
<body>
<div class="acceso-pantalla">
    <section class="acceso-panel" aria-label="Institución">
        <img class="acceso-escudo" src="data/colegio-400.png" alt="Escudo del colegio" width="120" height="120">
        <h1>Control de Asistencia Docente</h1>
        <p class="acceso-colegio">Institución Educativa Privada «San Pedro SAC»</p>
        <p>Entradas y salidas del personal docente con QR y PIN, y la puntualidad del día en un solo lugar.</p>
        <ul class="acceso-ventajas">
            <li><?= ui_icono('qr') ?>Marcación por QR desde el celular de cada docente</li>
            <li><?= ui_icono('escudo-ok') ?>QR firmado y PIN personal de seguridad</li>
            <li><?= ui_icono('reporte') ?>Reporte del día y exportación a Excel</li>
        </ul>
    </section>

    <main class="acceso-formulario">
        <div class="acceso-caja">
            <h2>Bienvenido</h2>
            <p>Inicia sesión para acceder al panel administrativo.</p>

            <?php if ($login_error): ?>
                <div class="alerta <?= $login_info ? 'alerta-info' : 'alerta-error' ?>" role="alert"><?= ui_icono($login_info ? 'info' : 'alerta') ?><span><?= htmlspecialchars($login_error) ?></span></div>
            <?php endif; ?>
            <?php if ($login_msg): ?>
                <div class="alerta alerta-exito" role="status"><?= ui_icono('ok') ?><span><?= htmlspecialchars($login_msg) ?></span></div>
            <?php endif; ?>

            <form class="login-form" method="post" action="procesar_login.php">
                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="email">Correo electrónico</label>
                    <div class="campo-con-icono">
                        <input class="campo" type="email" id="email" name="email" required autocomplete="username" placeholder="nombre@colegio.edu.pe" autocapitalize="off" spellcheck="false">
                        <?= ui_icono('correo') ?>
                    </div>
                </div>

                <div class="campo-grupo">
                    <label class="campo-etiqueta" for="password">Contraseña</label>
                    <div class="campo-con-icono con-boton input-group">
                        <input class="campo" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Tu contraseña">
                        <?= ui_icono('candado') ?>
                        <button type="button" class="campo-boton" data-ver-clave="password" aria-label="Mostrar contraseña" aria-pressed="false">
                            <span class="ver-si"><?= ui_icono('ojo') ?></span><span class="ver-no" style="display:none"><?= ui_icono('ojo-no') ?></span>
                        </button>
                    </div>
                </div>

                <div class="acceso-fila remember">
                    <label class="casilla" for="remember">
                        <input type="checkbox" id="remember" name="remember">
                        Recordarme
                    </label>
                    <a href="forgot_password.php" class="enlace-suave forgot">¿Olvidaste tu contraseña?</a>
                </div>

                <button type="submit" class="btn btn-primario btn-bloque btn-grande"><?= ui_icono('entrar') ?>Iniciar sesión</button>
            </form>

            <p class="acceso-pie">© <?= date('Y') ?> · I.E.P. «San Pedro SAC» · Acceso solo para personal autorizado</p>
        </div>
    </main>
</div>

<?php /* Formulario anterior (siempre estuvo oculto). Se conserva tal cual: procesar_login.php acepta sus campos. */ ?>
<div class="form-section" hidden aria-hidden="true">
    <form class="login-form" method="post" action="procesar_login.php" autocomplete="off">
        <input type="email" id="login_email" name="login_email" autocomplete="off" tabindex="-1">
        <input type="password" id="login_password" name="login_password" autocomplete="new-password" tabindex="-1">
        <input type="checkbox" name="remember" tabindex="-1">
    </form>
</div>

<script src="<?= ui_e(ui_version('data/app.js')) ?>"></script>
<script>
function togglePassword() {
    const pwd = document.getElementById('password');
    pwd.type = pwd.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>
