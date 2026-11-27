<?php
// =====================================================================
//  Carta de tragos de cada bartender
//
//  GET bartender_id=N         -> tragos visibles de ese bartender (cualquier usuario)
//  GET mia=1                  -> todos mis tragos (solo bartender)
//  POST accion=crear          -> nombre, descripcion, precio, categoria_id (opcional)
//  POST accion=editar&id=N    -> mismos campos
//  POST accion=borrar&id=N
//
//  La moderación (ocultar/borrar tragos de cualquiera) está en php/admin/moderacion.php
// =====================================================================
require __DIR__ . '/auth.php';
requerirMetodo('GET', 'POST');
$usuario = requerirLogin();

// Ficha de bartender aprobado del usuario logueado (o corta con 403)
function miBartender(PDO $pdo, array $usuario): int
{
    $stmt = $pdo->prepare("SELECT id FROM bartenders WHERE usuario_id = ? AND estado = 'aprobado'");
    $stmt->execute([$usuario['id']]);
    $fila = $stmt->fetch();
    if ($usuario['rol'] !== 'bartender' || !$fila) {
        responder(false, 'Solo los bartenders aprobados pueden armar una carta.', [], 403);
    }
    return (int) $fila['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = 'SELECT ct.id, ct.bartender_id, ct.nombre, ct.descripcion, ct.precio, ct.imagen_url,
                   ct.visible, ct.categoria_id, c.nombre AS categoria
              FROM carta_tragos ct
              LEFT JOIN categorias c ON c.id = ct.categoria_id';

    if (entero('mia') === 1) {
        $stmt = $pdo->prepare("$sql WHERE ct.bartender_id = ? ORDER BY ct.id");
        $stmt->execute([miBartender($pdo, $usuario)]);
    } else {
        $stmt = $pdo->prepare(
            "$sql JOIN bartenders b ON b.id = ct.bartender_id
             WHERE ct.bartender_id = ? AND ct.visible = 1 AND b.estado = 'aprobado'
             ORDER BY ct.id"
        );
        $stmt->execute([entero('bartender_id')]);
    }
    responder(true, 'Carta encontrada.', ['tragos' => $stmt->fetchAll()]);
}

$bartenderId = miBartender($pdo, $usuario);
$accion      = texto('accion', 20);

if ($accion === 'borrar') {
    $stmt = $pdo->prepare('DELETE FROM carta_tragos WHERE id = ? AND bartender_id = ?');
    $stmt->execute([entero('id'), $bartenderId]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'Ese trago no está en tu carta.', [], 404);
    }
    responder(true, 'Trago borrado de tu carta.');
}

if (!enLista($accion, ['crear', 'editar'])) {
    responder(false, 'Acción inválida.', [], 400);
}

$nombre      = texto('nombre', 100);
$descripcion = texto('descripcion', 255);
$precio      = decimal('precio');
$categoriaId = entero('categoria_id');

if ($nombre === '' || $precio === null) {
    responder(false, 'Completá el nombre y el precio del trago.', [], 400);
}
if ($precio < 0 || $precio > 1000000) {
    responder(false, 'El precio no es válido.', [], 400);
}
if ($categoriaId !== null) {
    $stmt = $pdo->prepare('SELECT 1 FROM categorias WHERE id = ?');
    $stmt->execute([$categoriaId]);
    if (!$stmt->fetch()) {
        responder(false, 'Esa categoría no existe.', [], 400);
    }
}
$descripcion = $descripcion !== '' ? $descripcion : null;

if ($accion === 'crear') {
    $stmt = $pdo->prepare(
        'INSERT INTO carta_tragos (bartender_id, categoria_id, nombre, descripcion, precio) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$bartenderId, $categoriaId, $nombre, $descripcion, $precio]);
    responder(true, 'Trago agregado a tu carta.', ['id' => (int) $pdo->lastInsertId()]);
}

// editar
$stmt = $pdo->prepare('SELECT 1 FROM carta_tragos WHERE id = ? AND bartender_id = ?');
$stmt->execute([entero('id'), $bartenderId]);
if (!$stmt->fetch()) {
    responder(false, 'Ese trago no está en tu carta.', [], 404);
}
$stmt = $pdo->prepare(
    'UPDATE carta_tragos SET categoria_id = ?, nombre = ?, descripcion = ?, precio = ? WHERE id = ?'
);
$stmt->execute([$categoriaId, $nombre, $descripcion, $precio, entero('id')]);
responder(true, 'Trago actualizado.');
