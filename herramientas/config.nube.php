<?php
/*
 * CONFIGURACIÓN EN LA NUBE (Vercel + Neon PostgreSQL), 26/11/2026.
 * Este archivo reemplaza al config.php de la PC cuando se arma la carpeta de
 * la nube (herramientas/armar.py). Aquí NO hay ninguna clave escrita: todo
 * sale de las variables de entorno que pone Vercel. La base Neon trae sola
 * DATABASE_URL al conectarla al proyecto (Storage).
 */

// Hora del Perú en todo el sistema (Vercel corre en hora UTC).
date_default_timezone_set('America/Lima');

function configNube(string $nombre, string $porDefecto = ''): string
{
    $valor = getenv($nombre);
    return (is_string($valor) && $valor !== '') ? $valor : $porDefecto;
}

// Base de datos: PostgreSQL de Neon con PDO (db_pdo.php) y las sesiones del
// login guardadas en la base (en Vercel cada visita puede caer en otra máquina).
define('DB_MOTOR', 'pdo');
define('SESIONES_EN_BASE', true);

// Dirección pública que va dentro de los QR: el dominio principal del proyecto.
$asisProduccion = configNube('VERCEL_PROJECT_PRODUCTION_URL');
define('APP_PUBLIC_BASE_URL', configNube('APP_PUBLIC_BASE_URL', $asisProduccion !== '' ? 'https://' . $asisProduccion : ''));

// Clave para firmar los QR y el enlace de la tableta. Si en Vercel no se puso
// una propia (APP_SECURITY_KEY), sale de la conexión a la base: es secreta y
// no cambia. (Si algún día se cambia la clave de la base, el enlace de la
// tableta cambia: se vuelve a copiar desde Marcación por QR → «Abrir en tableta».)
$asisBase = configNube('DATABASE_URL_UNPOOLED', configNube('DATABASE_URL', configNube('POSTGRES_URL')));
define('APP_SECURITY_KEY', configNube('APP_SECURITY_KEY', $asisBase !== '' ? hash('sha256', 'asistencia-docente|' . $asisBase) : 'sin-base-configurada'));
unset($asisProduccion, $asisBase);

// Vigencia del QR firmado en segundos (7 días).
const QR_TOKEN_TTL_SECONDS = 604800;

// Política de bloqueo para PIN.
const MAX_PIN_ATTEMPTS = 3;
const PIN_LOCK_MINUTES = 5;

// Límite de marcaciones por dispositivo (por día).
const DEVICE_MAX_SCANS_PER_DAY = 2;

// Recuperación de contraseñas. En Vercel no hay servidor de correo (mail()),
// así que el enlace todavía no llega: si se olvida la clave, se cambia desde
// la base. (Pendiente: un servicio de correo.)
const PASSWORD_RESET_TTL_MINUTES = 30;
const PASSWORD_RESET_REQUEST_COOLDOWN_SECONDS = 90;
const PASSWORD_RESET_MAX_PER_HOUR_PER_EMAIL = 5;
const PASSWORD_RESET_MAX_PER_HOUR_PER_IP = 10;
const PASSWORD_RESET_DELIVERY_MODE = 'mail';
const PASSWORD_RESET_FROM_EMAIL = 'no-reply@localhost';
const PASSWORD_RESET_FROM_NAME = 'Sistema de Asistencia';
const PASSWORD_RESET_MAIL_DIAGNOSTIC_LOG = false;
