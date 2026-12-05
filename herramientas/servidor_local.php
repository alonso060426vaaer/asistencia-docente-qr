<?php
/*
 * Para PROBAR en esta PC la carpeta de la nube tal como corre en Vercel:
 *   php -S 127.0.0.1:8091 -t public herramientas\servidor_local.php
 * Usa una base SQLite de prueba (la ruta va en ASIS_SQLITE_PRUEBA o, si no,
 * en la carpeta temporal), nunca la base real.
 */
$ruta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$estatico = dirname(__DIR__) . '/public' . $ruta;
if ($ruta !== '/' && is_file($estatico)) {
    return false; // estilos, scripts e imágenes: como en Vercel
}

$sqlite = getenv('ASIS_SQLITE_PRUEBA') ?: (sys_get_temp_dir() . '/asistencia-nube-prueba.sqlite');
putenv('DB_SQLITE=' . $sqlite);
require dirname(__DIR__) . '/api/index.php';
