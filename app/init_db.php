<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/* Revisa que la base MySQL (phpMyAdmin) esté conectada y tenga sus tablas.
   Desde el 26/11/2026 el sistema guarda en MySQL, ya no en Supabase. */
$ok = true;
$conn = openDatabaseConnection();
if ($conn === null) {
    $ok = false;
    $message = 'No se pudo conectar a la base de datos. ' . getDatabaseLastError();
} else {
    $faltan = dbTablasFaltantes($conn, ['usuarios', 'docentes', 'marcaciones', 'password_resets']);
    $nombreBase = ($conn instanceof mysqli) ? 'MySQL «' . (defined('DB_NAME') ? DB_NAME : '') . '»' : 'PostgreSQL de la nube (Neon)';
    if ($faltan) {
        $ok = false;
        $message = 'Conectado a la base ' . $nombreBase . ', pero faltan las tablas: ' . implode(', ', $faltan) . '.';
    } else {
        $message = 'La base ' . $nombreBase . ' está conectada y tiene sus tablas. No hace falta inicializar nada.';
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inicializar Base de Datos</title>
    <style>
        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, sans-serif;
            background: #f5f7fb;
            color: #1f2430;
            padding: 40px 16px;
        }

        .box {
            max-width: 720px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #d9dfea;
            border-radius: 8px;
            padding: 22px;
        }

        .ok {
            background: #eaf8ec;
            color: #276738;
            border: 1px solid #c5e6cc;
            padding: 10px 12px;
            border-radius: 6px;
        }

        .err {
            background: #ffecec;
            color: #8a2f2f;
            border: 1px solid #f2c7c7;
            padding: 10px 12px;
            border-radius: 6px;
        }

        a {
            color: #305db8;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="box">
        <h2>Inicializacion de base de datos</h2>
        <p class="<?php echo $ok ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
        <p><a href="index.php">Volver al modulo de carnet</a></p>
    </div>
</body>
</html>
