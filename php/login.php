<?php
// Recibe el formulario de index.html y abre la sesión
require __DIR__ . '/auth.php';
requerirMetodo('POST');

$username = texto('username', 50);
$password = $_POST['password'] ?? '';

if ($username === '' || !is_string($password) || $password === '') {
    responder(false, 'Completá usuario y contraseña.', [], 400);
}

$stmt = $pdo->prepare('SELECT id, username, password_hash, rol, activo FROM usuarios WHERE username = ?');
$stmt->execute([$username]);
$usuario = $stmt->fetch();

// Mismo mensaje si no existe o si la contraseña está mal (no damos pistas)
if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
    responder(false, 'Usuario o contraseña incorrectos.', [], 401);
}
if (!$usuario['activo']) {
    responder(false, 'Tu cuenta está desactivada.', [], 403);
}

iniciarSesion($usuario);

responder(true, '¡Bienvenido, ' . $usuario['username'] . '!', [
    'rol' => $usuario['rol'],
]);
