<?php
// Recibe el formulario de registrar.html y crea el usuario
require __DIR__ . '/conexion.php';
require __DIR__ . '/validaciones.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Método no permitido.', [], 405);
}

$username = texto('username', 50);
$email    = mb_strtolower(texto('email', 120));
$password = $_POST['password'] ?? '';
$telefono = texto('telefono', 25);
$edad     = (int) ($_POST['edad'] ?? 0);

// Validaciones básicas
if ($username === '' || $email === '' || $password === '' || $telefono === '') {
    responder(false, 'Completá todos los campos.', [], 400);
}

$error = validarNombreUsuario($pdo, $username);
if ($error !== null) {
    responder(false, $error, [], 400);
}

$error = validarEmailPermitido($pdo, $email);
if ($error !== null) {
    responder(false, $error, [], 400);
}

if (!is_string($password) || strlen($password) < 6) {
    responder(false, 'La contraseña debe tener al menos 6 caracteres.', [], 400);
}
if (!preg_match('/^[0-9 +()-]{6,25}$/', $telefono)) {
    responder(false, 'El teléfono no es válido.', [], 400);
}
if ($edad < 18 || $edad > 120) {
    responder(false, 'Tenés que ser mayor de 18 años.', [], 400);
}

// ¿Ya existe el usuario o el correo?
$stmt = $pdo->prepare('SELECT username, email FROM usuarios WHERE username = ? OR email = ?');
$stmt->execute([$username, $email]);
$existente = $stmt->fetch();
if ($existente) {
    $campo = strcasecmp($existente['username'], $username) === 0 ? 'nombre de usuario' : 'correo';
    responder(false, "Ese $campo ya está registrado.", [], 409);
}

// Guardar con la contraseña encriptada
$stmt = $pdo->prepare(
    'INSERT INTO usuarios (username, email, password_hash, telefono, edad) VALUES (?, ?, ?, ?, ?)'
);
$stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $telefono, $edad]);

responder(true, '¡Cuenta creada con éxito!');
