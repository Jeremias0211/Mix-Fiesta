<?php
// Recibe el formulario de registrar.html y crea el usuario
require __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Método no permitido.', [], 405);
}

$username = trim($_POST['username'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$telefono = trim($_POST['telefono'] ?? '');
$edad     = (int) ($_POST['edad'] ?? 0);

// Validaciones básicas (el filtro de malas palabras y dominios lo suma Juan)
if ($username === '' || $email === '' || $password === '' || $telefono === '') {
    responder(false, 'Completá todos los campos.', [], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(false, 'El correo no es válido.', [], 400);
}
if (strlen($password) < 6) {
    responder(false, 'La contraseña debe tener al menos 6 caracteres.', [], 400);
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
