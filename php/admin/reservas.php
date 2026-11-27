<?php
// =====================================================================
//  Panel admin - Gestión de reservas de eventos
//
//  GET  estado, desde, hasta (AAAA-MM-DD), buscar     -> listado filtrado
//  POST accion=estado&id=N&estado=confirmada|cancelada|finalizada
//       (al cancelar se devuelve el stock de los packs)
//  POST accion=solicitud&reserva_id=N&bartender_id=N&estado=aceptada|rechazada
//       Solo para bartenders SIN cuenta (los de ejemplo): los demás
//       responden ellos mismos desde bartender.html
// =====================================================================
require __DIR__ . '/../auth.php';
require __DIR__ . '/../lib_reservas.php';
requerirMetodo('GET', 'POST');
requerirRol('admin');

const ESTADOS_RESERVA = ['pendiente', 'confirmada', 'cancelada', 'finalizada'];

// A qué estados se puede pasar desde cada uno (cancelada y finalizada son finales)
const TRANSICIONES_RESERVA = [
    'pendiente'  => ['confirmada', 'cancelada'],
    'confirmada' => ['finalizada', 'cancelada'],
    'cancelada'  => [],
    'finalizada' => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $where  = ['1 = 1'];
    $params = [];

    $estado = texto('estado', 20);
    if ($estado !== '') {
        if (!enLista($estado, ESTADOS_RESERVA)) {
            responder(false, 'Estado inválido.', [], 400);
        }
        $where[]  = 'r.estado = ?';
        $params[] = $estado;
    }
    foreach (['desde' => '>=', 'hasta' => '<='] as $campo => $op) {
        $f = texto($campo, 10);
        if ($f !== '') {
            if (!fechaValida($f)) {
                responder(false, 'Fecha inválida.', [], 400);
            }
            $where[]  = "r.fecha $op ?";
            $params[] = $f;
        }
    }
    $buscar = texto('buscar', 100);
    if ($buscar !== '') {
        $where[]  = '(r.nombre_completo LIKE ? OR r.email LIKE ? OR r.direccion LIKE ?)';
        array_push($params, "%$buscar%", "%$buscar%", "%$buscar%");
    }

    $stmt = $pdo->prepare(
        'SELECT r.*, u.username
           FROM reservas r
           LEFT JOIN usuarios u ON u.id = r.usuario_id
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY r.fecha ASC, r.hora ASC
          LIMIT 500'
    );
    $stmt->execute($params);
    $reservas = completarReservas($pdo, $stmt->fetchAll());
    foreach ($reservas as &$r) {
        $r['transiciones'] = TRANSICIONES_RESERVA[$r['estado']];
    }
    unset($r);

    responder(true, 'Reservas encontradas.', ['reservas' => $reservas]);
}

$accion = texto('accion', 20);

// ---------------------------------------------------------------------
//  POST accion=solicitud (bartenders sin cuenta)
// ---------------------------------------------------------------------
if ($accion === 'solicitud') {
    $bartenderId = entero('bartender_id') ?? 0;
    $stmt = $pdo->prepare('SELECT usuario_id FROM bartenders WHERE id = ?');
    $stmt->execute([$bartenderId]);
    $fila = $stmt->fetch();
    if (!$fila) {
        responder(false, 'El bartender no existe.', [], 404);
    }
    if ($fila['usuario_id'] !== null) {
        responder(false, 'Este bartender tiene cuenta: la solicitud la responde él.', [], 403);
    }
    try {
        $msj = responderSolicitud($pdo, entero('reserva_id') ?? 0, $bartenderId, texto('estado', 20));
    } catch (RuntimeException $e) {
        responder(false, $e->getMessage(), [], 409);
    }
    responder(true, $msj);
}

// ---------------------------------------------------------------------
//  POST accion=estado
// ---------------------------------------------------------------------
if ($accion !== 'estado') {
    responder(false, 'Acción inválida.', [], 400);
}

$id    = entero('id') ?? 0;
$nuevo = texto('estado', 20);

$pdo->beginTransaction();
$stmt = $pdo->prepare('SELECT estado FROM reservas WHERE id = ? FOR UPDATE');
$stmt->execute([$id]);
$actual = $stmt->fetchColumn();
if ($actual === false) {
    $pdo->rollBack();
    responder(false, 'La reserva no existe.', [], 404);
}
if (!in_array($nuevo, TRANSICIONES_RESERVA[$actual], true)) {
    $pdo->rollBack();
    responder(false, "No se puede pasar una reserva $actual a $nuevo.", [], 409);
}

if ($nuevo === 'cancelada') {
    cancelarReserva($pdo, $id);
} else {
    $pdo->prepare('UPDATE reservas SET estado = ? WHERE id = ?')->execute([$nuevo, $id]);
}
$pdo->commit();

responder(true, "Reserva #$id: $nuevo." . ($nuevo === 'cancelada' ? ' El stock de los packs se devolvió.' : ''));
