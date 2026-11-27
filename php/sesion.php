<?php
// Devuelve quién está logueado. Lo usa js/api.js para proteger cada página
// y mostrar u ocultar opciones según el rol.
require __DIR__ . '/auth.php';
requerirMetodo('GET');

$usuario = requerirLogin();

// Si es bartender, también mandamos su ficha (para "Mi carta")
$bartender = null;
$stmt = $pdo->prepare('SELECT id, estado FROM bartenders WHERE usuario_id = ?');
$stmt->execute([$usuario['id']]);
if ($fila = $stmt->fetch()) {
    $bartender = ['id' => (int) $fila['id'], 'estado' => $fila['estado']];
}

responder(true, 'Sesión activa.', [
    'usuario'   => $usuario,
    'bartender' => $bartender,
]);
