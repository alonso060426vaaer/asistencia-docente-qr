<?php
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    echo json_encode(['ok' => false, 'error' => 'Completa usuario y contraseña']);
    exit;
}

$conn = openDatabaseConnection();
if ($conn === null) {
    echo json_encode(['ok' => false, 'error' => 'Error de conexión a la base de datos']);
    exit;
}

$user = dbFindActiveUserByEmail($conn, $email);
if (!$user) {
    echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado']);
    exit;
}

$stored = (string) ($user['password'] ?? '');
$isValid = password_verify($password, $stored);
if (!$isValid && hash_equals($stored, $password)) {
    $isValid = true;
}

if (!$isValid) {
    echo json_encode(['ok' => false, 'error' => 'Credenciales inválidas']);
    exit;
}

// OK
echo json_encode(['ok' => true, 'user' => ['id' => $user['id'], 'usuario' => $user['usuario'] ?? '']]);
exit;
