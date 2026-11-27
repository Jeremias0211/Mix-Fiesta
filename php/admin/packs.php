<?php
// =====================================================================
//  Panel admin - Packs y promos
//
//  GET                                  -> todos los packs (también inactivos) con
//                                          sus productos y cuántos se pueden armar
//  POST accion=crear | editar&id=N      -> nombre, descripcion, precio, precio_antes (promo),
//                                          personas, imagen_url,
//                                          componentes[ID_PRODUCTO]=CANTIDAD (al menos uno)
//  POST accion=activar|desactivar&id=N  -> mostrar u ocultar del catálogo
// =====================================================================
require __DIR__ . '/../auth.php';
requerirMetodo('GET', 'POST');
requerirRol('admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $packs = $pdo->query(
        'SELECT p.*, v.disponibles,
                (p.precio_antes IS NOT NULL AND p.precio_antes > p.precio) AS es_promo,
                COALESCE((SELECT SUM(rp.cantidad) FROM reserva_packs rp JOIN reservas r ON r.id = rp.reserva_id
                           WHERE rp.pack_id = p.id AND r.estado <> \'cancelada\'), 0) AS vendidos
           FROM packs p JOIN vista_packs v ON v.id = p.id
          ORDER BY p.activo DESC, p.nombre'
    )->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT pp.producto_id, pp.cantidad, pr.nombre, pr.unidad, pr.stock
           FROM pack_productos pp JOIN productos pr ON pr.id = pp.producto_id
          WHERE pp.pack_id = ?'
    );
    foreach ($packs as &$p) {
        $p['es_promo'] = (bool) $p['es_promo'];
        $stmt->execute([$p['id']]);
        $p['componentes'] = $stmt->fetchAll();
    }
    unset($p);

    responder(true, 'Packs.', ['packs' => $packs]);
}

$accion = texto('accion', 20);
$id     = entero('id');

if ($accion === 'activar' || $accion === 'desactivar') {
    $stmt = $pdo->prepare('UPDATE packs SET activo = ? WHERE id = ?');
    $stmt->execute([$accion === 'activar' ? 1 : 0, $id]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'El pack no existe (o ya estaba así).', [], 404);
    }
    responder(true, $accion === 'activar' ? 'Pack visible en el catálogo.' : 'Pack oculto del catálogo.');
}

if (!enLista($accion, ['crear', 'editar'])) {
    responder(false, 'Acción inválida.', [], 400);
}

$nombre      = texto('nombre', 100);
$descripcion = texto('descripcion', 255);
$precio      = decimal('precio');
$precioAntes = decimal('precio_antes');
$personas    = entero('personas');
$imagenUrl   = texto('imagen_url', 255);
$componentes = $_POST['componentes'] ?? [];

if ($nombre === '' || $precio === null) {
    responder(false, 'Completá nombre y precio.', [], 400);
}
if ($precio < 0 || $precio > 100000000) {
    responder(false, 'El precio no es válido.', [], 400);
}
if ($precioAntes !== null && $precioAntes <= $precio) {
    responder(false, 'Para que sea promo, el precio anterior tiene que ser mayor al precio actual.', [], 400);
}
if ($personas !== null && ($personas < 1 || $personas > 5000)) {
    responder(false, 'La cantidad de personas no es válida.', [], 400);
}
if ($imagenUrl !== '' && !preg_match('#^(https?://|uploads/)#', $imagenUrl)) {
    responder(false, 'La URL de la imagen no es válida.', [], 400);
}

// Componentes: [producto_id => cantidad]
$lista = [];
if (is_array($componentes)) {
    foreach ($componentes as $pid => $cant) {
        if (filter_var($pid, FILTER_VALIDATE_INT) === false || filter_var($cant, FILTER_VALIDATE_INT) === false
            || (int) $cant < 1 || (int) $cant > 1000) {
            responder(false, 'Las cantidades de los productos van de 1 a 1000.', [], 400);
        }
        $lista[(int) $pid] = (int) $cant;
    }
}
if (!$lista) {
    responder(false, 'Un pack tiene que tener al menos un producto.', [], 400);
}
$marcas = implode(',', array_fill(0, count($lista), '?'));
$stmt = $pdo->prepare("SELECT COUNT(*) FROM productos WHERE id IN ($marcas)");
$stmt->execute(array_keys($lista));
if ((int) $stmt->fetchColumn() !== count($lista)) {
    responder(false, 'Alguno de los productos no existe.', [], 400);
}

$datos = [
    $nombre,
    $descripcion !== '' ? $descripcion : null,
    $precio,
    $precioAntes,
    $personas,
    $imagenUrl !== '' ? $imagenUrl : null,
];

$pdo->beginTransaction();
if ($accion === 'crear') {
    $pdo->prepare('INSERT INTO packs (nombre, descripcion, precio, precio_antes, personas, imagen_url) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute($datos);
    $id = (int) $pdo->lastInsertId();
} else {
    $stmt = $pdo->prepare('SELECT 1 FROM packs WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        $pdo->rollBack();
        responder(false, 'El pack no existe.', [], 404);
    }

    // Si cambia lo que trae el pack y hay reservas activas, al cancelarlas se
    // devolvería stock equivocado: en ese caso hay que crear un pack nuevo
    $stmt = $pdo->prepare('SELECT producto_id, cantidad FROM pack_productos WHERE pack_id = ?');
    $stmt->execute([$id]);
    $actual = [];
    foreach ($stmt->fetchAll() as $c) {
        $actual[(int) $c['producto_id']] = (int) $c['cantidad'];
    }
    ksort($actual);
    $nueva = $lista;
    ksort($nueva);
    if ($actual !== $nueva) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM reserva_packs rp JOIN reservas r ON r.id = rp.reserva_id
              WHERE rp.pack_id = ? AND r.estado IN ('pendiente', 'confirmada')"
        );
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            responder(false, 'Este pack tiene reservas activas: no se puede cambiar lo que trae. Creá un pack nuevo y desactivá este.', [], 409);
        }
    }
    $pdo->prepare('UPDATE packs SET nombre = ?, descripcion = ?, precio = ?, precio_antes = ?, personas = ?, imagen_url = ? WHERE id = ?')
        ->execute(array_merge($datos, [$id]));
    $pdo->prepare('DELETE FROM pack_productos WHERE pack_id = ?')->execute([$id]);
}

$stmt = $pdo->prepare('INSERT INTO pack_productos (pack_id, producto_id, cantidad) VALUES (?, ?, ?)');
foreach ($lista as $pid => $cant) {
    $stmt->execute([$id, $pid, $cant]);
}
$pdo->commit();

responder(true, $accion === 'crear' ? 'Pack creado.' : 'Pack actualizado.', ['id' => $id]);
