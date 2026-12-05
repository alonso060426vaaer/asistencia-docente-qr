<?php
require_once __DIR__ . '/config.php';

function ensureSessionStarted(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        /* En la nube (Vercel) cada visita puede caer en otra máquina: la sesión
           se guarda en la base de datos para que el login no se pierda. */
        if (defined('SESIONES_EN_BASE') && SESIONES_EN_BASE) {
            require_once __DIR__ . '/db.php';
            if (function_exists('dbUsarSesionesEnBase')) {
                dbUsarSesionesEnBase();
            }
        }
        session_start();
    }
}

function sendNoCacheHeaders(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
}

function requireLogin(): void
{
    ensureSessionStarted();
    sendNoCacheHeaders();

    if (empty($_SESSION['usuario_id'])) {
        header('Location: login.php?error=Inicia sesión para continuar');
        exit;
    }
}

function redirectIfLoggedIn(): void
{
    ensureSessionStarted();
    sendNoCacheHeaders();

    if (!empty($_SESSION['usuario_id'])) {
        header('Location: index.php');
        exit;
    }
}
