<?php
require_once __DIR__ . '/config.php';

/*
 * QUÉ BASE DE DATOS USA EL SISTEMA (26/11/2026)
 *   - En esta PC / el colegio: MySQL de XAMPP (phpMyAdmin) → db_mysql.php
 *   - En la nube (Vercel + Neon): PostgreSQL con PDO   → db_pdo.php
 * Se elige con DB_MOTOR en config.php ('mysql' o 'pdo'). Las dos versiones
 * tienen las mismas funciones y devuelven lo mismo: las pantallas no cambian.
 * (La versión vieja con Supabase quedó en db_supabase.php.)
 */
if (defined('DB_MOTOR') && DB_MOTOR === 'pdo') {
    require_once __DIR__ . '/db_pdo.php';
} else {
    require_once __DIR__ . '/db_mysql.php';
}
