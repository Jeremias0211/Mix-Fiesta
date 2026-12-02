<?php
// =====================================================================
//  Buscador público de tragos de todas las cartas
//
//  GET q=texto                 -> nombre, descripción, bartender o categoría
//      categoria_id=N
//      precio_min=X, precio_max=X
//      bartender_id=N
//      con_imagen=1
//      orden=relevancia|precio_asc|precio_desc|nombre|nuevo
//      limite=N (máximo 100)
// =====================================================================
require __DIR__ . '/auth.php';
requerirMetodo('GET');
requerirLogin();

$where  = ['ct.visible = 1', "b.estado = 'aprobado'"];
$params = [];

$buscar = texto('q', 100);
if ($buscar !== '') {
    $where[] = '(ct.nombre LIKE ? OR ct.descripcion LIKE ? OR c.nombre LIKE ?
                 OR CONCAT(b.nombre, " ", b.apellido) LIKE ?)';
    array_push($params, "%$buscar%", "%$buscar%", "%$buscar%", "%$buscar%");
}

$categoriaId = entero('categoria_id');
if ($categoriaId !== null) {
    if ($categoriaId < 1) {
        responder(false, 'Categoría inválida.', [], 400);
    }
    $where[]  = 'ct.categoria_id = ?';
    $params[] = $categoriaId;
}

$precioMin = decimal('precio_min');
if ($precioMin !== null) {
    if ($precioMin < 0 || $precioMin > 1000000) {
        responder(false, 'El precio mínimo no es válido.', [], 400);
    }
    $where[]  = 'ct.precio >= ?';
    $params[] = $precioMin;
}
$precioMax = decimal('precio_max');
if ($precioMax !== null) {
    if ($precioMax < 0 || $precioMax > 1000000) {
        responder(false, 'El precio máximo no es válido.', [], 400);
    }
    $where[]  = 'ct.precio <= ?';
    $params[] = $precioMax;
}
if ($precioMin !== null && $precioMax !== null && $precioMin > $precioMax) {
    responder(false, 'El precio mínimo no puede ser mayor al máximo.', [], 400);
}

$bartenderId = entero('bartender_id');
if ($bartenderId !== null) {
    if ($bartenderId < 1) {
        responder(false, 'Bartender inválido.', [], 400);
    }
    $where[]  = 'ct.bartender_id = ?';
    $params[] = $bartenderId;
}

if (entero('con_imagen') === 1) {
    $where[] = 'ct.imagen_url IS NOT NULL';
}

$ordenes = [
    'relevancia'  => 'v.promedio_estrellas DESC, v.cantidad_votos DESC, ct.nombre ASC',
    'precio_asc'  => 'ct.precio ASC, ct.nombre ASC',
    'precio_desc' => 'ct.precio DESC, ct.nombre ASC',
    'nombre'      => 'ct.nombre ASC',
    'nuevo'       => 'ct.id DESC',
];
$orderBy = $ordenes[texto('orden', 20)] ?? $ordenes['relevancia'];

$limite = entero('limite');
$limite = $limite !== null ? max(1, min($limite, 100)) : 60;

$stmt = $pdo->prepare(
    "SELECT ct.id, ct.nombre, ct.descripcion, ct.precio, ct.imagen_url, ct.categoria_id,
            c.nombre AS categoria,
            b.id AS bartender_id, b.nombre AS bartender_nombre, b.apellido AS bartender_apellido,
            b.foto_url AS bartender_foto, b.experiencia_anios, b.precio_hora,
            v.promedio_estrellas, v.cantidad_votos
       FROM carta_tragos ct
       JOIN bartenders b ON b.id = ct.bartender_id
       JOIN vista_bartenders v ON v.id = b.id
       LEFT JOIN categorias c ON c.id = ct.categoria_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY $orderBy
      LIMIT $limite"
);
$stmt->execute($params);
$tragos = $stmt->fetchAll();

$categorias = $pdo->query(
    "SELECT c.id, c.nombre,
            (SELECT COUNT(*) FROM carta_tragos ct
              JOIN bartenders b ON b.id = ct.bartender_id
             WHERE ct.categoria_id = c.id AND ct.visible = 1 AND b.estado = 'aprobado') AS tragos
       FROM categorias c
      ORDER BY c.nombre"
)->fetchAll();

$rango = $pdo->query(
    "SELECT MIN(ct.precio) AS minimo, MAX(ct.precio) AS maximo
       FROM carta_tragos ct
       JOIN bartenders b ON b.id = ct.bartender_id
      WHERE ct.visible = 1 AND b.estado = 'aprobado'"
)->fetch();

responder(true, 'Tragos encontrados.', [
    'tragos'     => $tragos,
    'total'      => count($tragos),
    'categorias' => $categorias,
    'rango'      => [
        'minimo' => $rango['minimo'] !== null ? (float) $rango['minimo'] : null,
        'maximo' => $rango['maximo'] !== null ? (float) $rango['maximo'] : null,
    ],
]);
