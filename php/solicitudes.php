<?php
// =====================================================================
//  Solicitudes de eventos que le llegan a un bartender (bartender.html)
//
//  GET                                     -> mis solicitudes (pendientes primero)
//  POST accion=aceptar|rechazar&reserva_id=N
//
//  Los datos de contacto del cliente (email y teléfono) se ven recién
//  cuando el bartender acepta.
// =====================================================================
require __DIR__ . '/auth.php';
require __DIR__ . '/lib_reservas.php';
requerirMetodo('GET', 'POST');
$usuario = requerirRol('bartender');

$stmt = $pdo->prepare('SELECT id FROM bartenders WHERE usuario_id = ?');
$stmt->execute([$usuario['id']]);
$bartenderId = (int) $stmt->fetchColumn();
if (!$bartenderId) {
    responder(false, 'No tenés una ficha de bartender.', [], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare(
        "SELECT r.id AS reserva_id, r.fecha, r.hora, r.direccion, r.cantidad_personas, r.tipo_evento,
                r.comentarios, r.estado AS estado_reserva, r.nombre_completo, r.email, r.telefono,
                rb.horas, rb.precio_hora, rb.estado, rb.respondido_en
           FROM reserva_bartenders rb
           JOIN reservas r ON r.id = rb.reserva_id
          WHERE rb.bartender_id = ?
          ORDER BY (r.estado IN ('cancelada', 'finalizada')), FIELD(rb.estado, 'pendiente', 'aceptada', 'rechazada'), r.fecha"
    );
    $stmt->execute([$bartenderId]);
    $solicitudes = $stmt->fetchAll();

    $stmtT = $pdo->prepare(
        'SELECT nombre, cantidad, precio_unitario FROM reserva_tragos WHERE reserva_id = ? AND bartender_id = ?'
    );
    foreach ($solicitudes as &$s) {
        $stmtT->execute([$s['reserva_id'], $bartenderId]);
        $s['tragos'] = $stmtT->fetchAll();
        $s['cobro'] = $s['horas'] * $s['precio_hora'];
        foreach ($s['tragos'] as $t) {
            $s['cobro'] += $t['cantidad'] * $t['precio_unitario'];
        }
        $s['cobro'] = round($s['cobro'], 2);
        if ($s['estado'] !== 'aceptada') {
            unset($s['email'], $s['telefono']);
        }
    }
    unset($s);

    responder(true, 'Solicitudes.', ['solicitudes' => $solicitudes]);
}

$accion = texto('accion', 20);
if (!enLista($accion, ['aceptar', 'rechazar'])) {
    responder(false, 'Acción inválida.', [], 400);
}

try {
    $msj = responderSolicitud($pdo, entero('reserva_id') ?? 0, $bartenderId,
                              $accion === 'aceptar' ? 'aceptada' : 'rechazada');
} catch (RuntimeException $e) {
    responder(false, $e->getMessage(), [], 409);
}
responder(true, $msj);
