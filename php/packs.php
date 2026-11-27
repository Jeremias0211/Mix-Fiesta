<?php
// =====================================================================
//  Catálogo de packs y promos (inicio.html, botellas.html, reservas.html)
//
//  GET                        -> packs activos con lo que incluyen y cuántos quedan
//  GET tipo=promo|pack        -> solo promos / solo packs comunes
//  GET orden=mas_pedidos      -> ordenados por cantidad reservada
//  GET limite=N
// =====================================================================
require __DIR__ . '/auth.php';
requerirMetodo('GET');
requerirLogin();

$tipo   = texto('tipo', 10);
$limite = entero('limite');

$where = ['p.activo = 1'];
if ($tipo === 'promo') {
    $where[] = 'p.precio_antes > p.precio';
} elseif ($tipo === 'pack') {
    $where[] = '(p.precio_antes IS NULL OR p.precio_antes <= p.precio)';
} elseif ($tipo !== '') {
    responder(false, 'Tipo inválido.', [], 400);
}

$orderBy = texto('orden', 20) === 'mas_pedidos' ? 'vendidos DESC, p.id' : 'p.id';
$limit   = ($limite !== null && $limite > 0) ? 'LIMIT ' . min($limite, 100) : '';

$packs = $pdo->query(
    "SELECT p.id, p.nombre, p.descripcion, p.precio, p.precio_antes, p.personas, p.imagen_url,
            v.disponibles,
            (p.precio_antes IS NOT NULL AND p.precio_antes > p.precio) AS es_promo,
            COALESCE((SELECT SUM(rp.cantidad)
                        FROM reserva_packs rp JOIN reservas r ON r.id = rp.reserva_id
                       WHERE rp.pack_id = p.id AND r.estado <> 'cancelada'), 0) AS vendidos
       FROM packs p
       JOIN vista_packs v ON v.id = p.id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY $orderBy
      $limit"
)->fetchAll();

// Qué trae cada pack
$stmt = $pdo->prepare(
    'SELECT pp.cantidad, pr.nombre, pr.unidad
       FROM pack_productos pp JOIN productos pr ON pr.id = pp.producto_id
      WHERE pp.pack_id = ?
      ORDER BY pr.categoria_id, pr.nombre'
);
foreach ($packs as &$p) {
    $p['es_promo'] = (bool) $p['es_promo'];
    $p['disponibles'] = (int) $p['disponibles'];
    $stmt->execute([$p['id']]);
    $p['incluye'] = $stmt->fetchAll();
}
unset($p);

responder(true, 'Packs encontrados.', ['packs' => $packs]);
