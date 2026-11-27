<?php
// =====================================================================
//  Panel admin - Control de inventario (productos con los que se arman los packs)
//
//  GET                                  -> todos los productos + categorías
//       bajo_stock=1                    -> solo los que están en o debajo del mínimo
//  POST accion=crear                    -> nombre, unidad, categoria_id, stock, stock_minimo
//  POST accion=editar&id=N              -> nombre, unidad, categoria_id, stock_minimo
//  POST accion=stock&id=N&modo=sumar|fijar&cantidad=X
//                                       -> sumar acepta negativos (ej: -3 por rotura)
//  POST accion=activar|desactivar&id=N  -> un producto inactivo deja sin stock a sus packs
//      (no se borran productos porque los packs los usan)
// =====================================================================
require __DIR__ . '/../auth.php';
requerirMetodo('GET', 'POST');
requerirRol('admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $where = entero('bajo_stock') === 1 ? 'WHERE p.stock <= p.stock_minimo AND p.activo = 1' : '';
    $productos = $pdo->query(
        "SELECT p.*, c.nombre AS categoria, (p.stock <= p.stock_minimo) AS bajo_stock,
                (SELECT COUNT(*) FROM pack_productos pp WHERE pp.producto_id = p.id) AS en_packs
           FROM productos p
           LEFT JOIN categorias c ON c.id = p.categoria_id
           $where
          ORDER BY bajo_stock DESC, p.activo DESC, p.nombre"
    )->fetchAll();
    foreach ($productos as &$p) {
        $p['bajo_stock'] = (bool) $p['bajo_stock'];
    }
    unset($p);

    $categorias = $pdo->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();

    responder(true, 'Inventario.', ['productos' => $productos, 'categorias' => $categorias]);
}

$accion = texto('accion', 20);
$id     = entero('id');

function productoExistente(PDO $pdo, ?int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM productos WHERE id = ?');
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) {
        responder(false, 'El producto no existe.', [], 404);
    }
    return $p;
}

if ($accion === 'activar' || $accion === 'desactivar') {
    productoExistente($pdo, $id);
    $pdo->prepare('UPDATE productos SET activo = ? WHERE id = ?')->execute([$accion === 'activar' ? 1 : 0, $id]);
    responder(true, $accion === 'activar' ? 'Producto activado.' : 'Producto desactivado: los packs que lo usan quedan sin stock.');
}

if ($accion === 'stock') {
    $modo     = texto('modo', 10);
    $cantidad = entero('cantidad');
    if (!enLista($modo, ['sumar', 'fijar']) || $cantidad === null) {
        responder(false, 'Indicá modo (sumar o fijar) y cantidad.', [], 400);
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT nombre, stock FROM productos WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) {
        $pdo->rollBack();
        responder(false, 'El producto no existe.', [], 404);
    }
    $nuevo = $modo === 'sumar' ? $p['stock'] + $cantidad : $cantidad;
    if ($nuevo < 0 || $nuevo > 1000000) {
        $pdo->rollBack();
        responder(false, "El stock no puede quedar en $nuevo.", [], 400);
    }
    $pdo->prepare('UPDATE productos SET stock = ? WHERE id = ?')->execute([$nuevo, $id]);
    $pdo->commit();

    responder(true, "Stock de {$p['nombre']}: $nuevo.", ['stock' => $nuevo]);
}

if (!enLista($accion, ['crear', 'editar'])) {
    responder(false, 'Acción inválida.', [], 400);
}

$nombre      = texto('nombre', 100);
$unidad      = texto('unidad', 30);
$categoriaId = entero('categoria_id');
$stockMinimo = entero('stock_minimo') ?? 5;

if ($nombre === '') {
    responder(false, 'Completá el nombre del producto.', [], 400);
}
if ($unidad === '') {
    $unidad = 'unidad';
}
if ($stockMinimo < 0) {
    responder(false, 'El stock mínimo no puede ser negativo.', [], 400);
}
if ($categoriaId !== null) {
    $stmt = $pdo->prepare('SELECT 1 FROM categorias WHERE id = ?');
    $stmt->execute([$categoriaId]);
    if (!$stmt->fetch()) {
        responder(false, 'Esa categoría no existe.', [], 400);
    }
}

if ($accion === 'crear') {
    $stock = entero('stock') ?? 0;
    if ($stock < 0) {
        responder(false, 'El stock no puede ser negativo.', [], 400);
    }
    $pdo->prepare('INSERT INTO productos (categoria_id, nombre, unidad, stock, stock_minimo) VALUES (?, ?, ?, ?, ?)')
        ->execute([$categoriaId, $nombre, $unidad, $stock, $stockMinimo]);
    responder(true, 'Producto creado.', ['id' => (int) $pdo->lastInsertId()]);
}

productoExistente($pdo, $id);
$pdo->prepare('UPDATE productos SET categoria_id = ?, nombre = ?, unidad = ?, stock_minimo = ? WHERE id = ?')
    ->execute([$categoriaId, $nombre, $unidad, $stockMinimo, $id]);
responder(true, 'Producto actualizado.');
