<?php
// procesar_login.php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

ensureSessionStarted();
sendNoCacheHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$email = trim($_POST['login_email'] ?? ($_POST['email'] ?? ''));
$password = $_POST['login_password'] ?? ($_POST['password'] ?? '');
$remember = isset($_POST['remember']);

if ($email === '' || $password === '') {
    header('Location: login.php?error=Completa todos los campos');
    exit;
}

$conn = openDatabaseConnection();
if (!$conn) {
    header('Location: login.php?error=Error de conexión a la base de datos');
    exit;
}

$user = dbFindActiveUserByEmail($conn, $email);

if ($user) {
    $storedPassword = (string) ($user['password'] ?? '');
    $isValid = password_verify($password, $storedPassword);

    // Compatibilidad con contraseñas antiguas guardadas en texto plano.
    if (!$isValid && hash_equals($storedPassword, $password)) {
        $isValid = true;
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        dbUpdateUserPassword($conn, (int) $user['id'], $newHash);
    }

    if ($isValid) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $user['id'];
        $_SESSION['usuario'] = $user['usuario'];
        $_SESSION['rol'] = $user['rol'];
        header('Location: index.php');
        exit;
    }
}

if (!$user || !isset($isValid) || !$isValid) {
    header('Location: login.php?error=Correo o contraseña incorrectos');
    exit;
}
