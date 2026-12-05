<?php
/*
 * PUERTA DE ENTRADA EN VERCEL (26/11/2026)
 * Vercel solo ejecuta PHP dentro de api/. Esta página recibe todas las
 * visitas y abre la página pedida del sistema, que vive en app/ igual que en
 * la PC del colegio (login.php, marcar.php, tableta.php…). Los estilos, los
 * scripts y las imágenes van en public/ y Vercel los entrega directo.
 */

// Los avisos de PHP no se muestran en la página (romperían las redirecciones).
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Vercel llega siempre por HTTPS: así los QR y las cookies salen con https.
if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
}
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS'])) {
    ini_set('session.cookie_secure', '1');
}

define('ASIS_APP', dirname(__DIR__) . '/app');

// Archivos que solo traen funciones o claves: nunca se abren desde el navegador.
const ASIS_PRIVADOS = ['config.php', 'auth.php', 'db.php', 'db_pdo.php', 'storage.php', 'password_reset_lib.php'];

(function () {
    $ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $pagina = ltrim(rawurldecode($ruta), '/');
    if ($pagina === '') {
        $pagina = 'index.php';
    }

    $existe = preg_match('/^[a-z0-9_]+\.php$/', $pagina) === 1
        && !in_array($pagina, ASIS_PRIVADOS, true)
        && is_file(ASIS_APP . '/' . $pagina);

    if (!$existe) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Página no encontrada</title></head>'
            . '<body style="font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:16px;text-align:center">'
            . '<div><h1 style="font-size:22px">Esta página no existe</h1><p><a href="/login.php" style="color:#1D4ED8">Ir al inicio de sesión</a></p></div>'
            . '</body></html>';
        exit;
    }

    define('ASIS_PAGINA', $pagina);
})();

// Para la página es como si la hubieran abierto directo (enlaces y QR iguales).
$_SERVER['SCRIPT_NAME'] = '/' . ASIS_PAGINA;
$_SERVER['PHP_SELF'] = '/' . ASIS_PAGINA;
$_SERVER['SCRIPT_FILENAME'] = ASIS_APP . '/' . ASIS_PAGINA;
chdir(ASIS_APP);

require ASIS_APP . '/' . ASIS_PAGINA;
