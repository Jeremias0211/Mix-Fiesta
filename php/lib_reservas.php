<?php
// =====================================================================
//  Funciones compartidas de reservas (las usan reservas.php,
//  solicitudes.php y admin/reservas.php)
// =====================================================================

const TIPOS_EVENTO = ['cumple', 'aniversario', 'empresa', 'casamiento', 'otros'];

// ---------------------------------------------------------------------
//  Stock: un pack se arma con productos del inventario
// ---------------------------------------------------------------------

// Descuenta del inventario lo que llevan los packs pedidos.
// $packs = [pack_id => cantidad]. Debe llamarse dentro de una transacción.
// Si no alcanza el stock tira RuntimeException con un mensaje para el cliente.
function descontarStockPacks(PDO $pdo, array $packs): void
{
    if (!$packs) {
        return;
    }

    $marcas = implode(',', array_fill(0, count($packs), '?'));
    $stmt = $pdo->prepare(
        "SELECT pp.pack_id, pp.producto_id, pp.cantidad FROM pack_productos pp WHERE pp.pack_id IN ($marcas)"
    );
    $stmt->execute(array_keys($packs));

    // Cuánto hace falta de cada producto en total
    $necesario = [];
    foreach ($stmt->fetchAll() as $fila) {
        $id = (int) $fila['producto_id'];
        $necesario[$id] = ($necesario[$id] ?? 0) + $fila['cantidad'] * $packs[(int) $fila['pack_id']];
    }
    if (!$necesario) {
        return;
    }

    // FOR UPDATE: si dos clientes reservan a la vez, el segundo espera
    // y ve el stock ya descontado
    $marcas = implode(',', array_fill(0, count($necesario), '?'));
    $stmt = $pdo->prepare("SELECT id, nombre, stock, activo FROM productos WHERE id IN ($marcas) FOR UPDATE");
    $stmt->execute(array_keys($necesario));
    foreach ($stmt->fetchAll() as $p) {
        if (!$p['activo'] || $p['stock'] < $necesario[(int) $p['id']]) {
            throw new RuntimeException('No hay stock suficiente para esa cantidad de packs (falta ' . $p['nombre'] . ').');
        }
    }

    $upd = $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id = ?');
    foreach ($necesario as $id => $cantidad) {
        $upd->execute([$cantidad, $id]);
    }
}

// Devuelve al inventario lo que se había descontado por una reserva (al cancelarla)
function devolverStockReserva(PDO $pdo, int $reservaId): void
{
    $stmt = $pdo->prepare(
        'UPDATE productos pr
           JOIN (SELECT pp.producto_id, SUM(pp.cantidad * rp.cantidad) AS total
                   FROM reserva_packs rp
                   JOIN pack_productos pp ON pp.pack_id = rp.pack_id
                  WHERE rp.reserva_id = ?
                  GROUP BY pp.producto_id) t ON t.producto_id = pr.id
            SET pr.stock = pr.stock + t.total'
    );
    $stmt->execute([$reservaId]);
}

// Cancela una reserva y devuelve el stock. Debe llamarse dentro de una transacción.
function cancelarReserva(PDO $pdo, int $reservaId): void
{
    $pdo->prepare("UPDATE reservas SET estado = 'cancelada' WHERE id = ?")->execute([$reservaId]);
    devolverStockReserva($pdo, $reservaId);
}

// ---------------------------------------------------------------------
//  ¿El bartender ya tiene un evento aceptado ese día?
// ---------------------------------------------------------------------
function bartenderOcupado(PDO $pdo, int $bartenderId, string $fecha, int $excepto = 0): bool
{
    $stmt = $pdo->prepare(
        "SELECT 1 FROM reserva_bartenders rb
           JOIN reservas r ON r.id = rb.reserva_id
          WHERE rb.bartender_id = ? AND r.fecha = ? AND rb.estado = 'aceptada'
            AND r.estado IN ('pendiente', 'confirmada') AND r.id <> ?
          LIMIT 1"
    );
    $stmt->execute([$bartenderId, $fecha, $excepto]);
    return (bool) $stmt->fetch();
}

// ---------------------------------------------------------------------
//  El bartender (o el admin, si el bartender no tiene cuenta) responde
//  una solicitud. $estado: aceptada | rechazada
// ---------------------------------------------------------------------
function responderSolicitud(PDO $pdo, int $reservaId, int $bartenderId, string $estado): string
{
    if (!in_array($estado, ['aceptada', 'rechazada'], true)) {
        throw new RuntimeException('Respuesta inválida.');
    }

    $pdo->beginTransaction();
    try {
        // Bloquea la ficha del bartender: dos aceptaciones a la vez se hacen de a una
        $pdo->prepare('SELECT id FROM bartenders WHERE id = ? FOR UPDATE')->execute([$bartenderId]);

        $stmt = $pdo->prepare(
            'SELECT rb.estado, r.fecha, r.estado AS estado_reserva
               FROM reserva_bartenders rb JOIN reservas r ON r.id = rb.reserva_id
              WHERE rb.reserva_id = ? AND rb.bartender_id = ?
              FOR UPDATE'
        );
        $stmt->execute([$reservaId, $bartenderId]);
        $s = $stmt->fetch();

        if (!$s) {
            throw new RuntimeException('La solicitud no existe.');
        }
        if ($s['estado'] !== 'pendiente') {
            throw new RuntimeException("Esta solicitud ya fue {$s['estado']}.");
        }
        if (!in_array($s['estado_reserva'], ['pendiente', 'confirmada'], true)) {
            throw new RuntimeException("La reserva está {$s['estado_reserva']}.");
        }
        if ($s['fecha'] < date('Y-m-d')) {
            throw new RuntimeException('El evento ya pasó.');
        }
        if ($estado === 'aceptada' && bartenderOcupado($pdo, $bartenderId, $s['fecha'], $reservaId)) {
            throw new RuntimeException('Ya tenés otro evento aceptado ese día.');
        }

        $pdo->prepare('UPDATE reserva_bartenders SET estado = ?, respondido_en = NOW() WHERE reserva_id = ? AND bartender_id = ?')
            ->execute([$estado, $reservaId, $bartenderId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $estado === 'aceptada' ? 'Solicitud aceptada. ¡A preparar la barra!' : 'Solicitud rechazada.';
}

// ---------------------------------------------------------------------
//  Agrega a cada reserva sus packs, bartenders (con tragos) y el total.
//  Los bartenders rechazados no suman al total.
// ---------------------------------------------------------------------
function completarReservas(PDO $pdo, array $reservas): array
{
    $stmtP = $pdo->prepare(
        'SELECT rp.pack_id, p.nombre, rp.cantidad, rp.precio_unitario
           FROM reserva_packs rp JOIN packs p ON p.id = rp.pack_id
          WHERE rp.reserva_id = ?'
    );
    $stmtB = $pdo->prepare(
        'SELECT b.id, b.nombre, b.apellido, (b.usuario_id IS NOT NULL) AS tiene_cuenta,
                rb.horas, rb.precio_hora, rb.estado, rb.respondido_en
           FROM reserva_bartenders rb JOIN bartenders b ON b.id = rb.bartender_id
          WHERE rb.reserva_id = ?'
    );
    $stmtT = $pdo->prepare(
        'SELECT nombre, cantidad, precio_unitario FROM reserva_tragos WHERE reserva_id = ? AND bartender_id = ?'
    );

    foreach ($reservas as &$r) {
        $total = 0;

        $stmtP->execute([$r['id']]);
        $r['packs'] = $stmtP->fetchAll();
        foreach ($r['packs'] as $p) {
            $total += $p['cantidad'] * $p['precio_unitario'];
        }

        $stmtB->execute([$r['id']]);
        $r['bartenders'] = $stmtB->fetchAll();
        foreach ($r['bartenders'] as &$b) {
            $b['tiene_cuenta'] = (bool) $b['tiene_cuenta'];
            $stmtT->execute([$r['id'], $b['id']]);
            $b['tragos'] = $stmtT->fetchAll();
            $b['subtotal'] = $b['horas'] * $b['precio_hora'];
            foreach ($b['tragos'] as $t) {
                $b['subtotal'] += $t['cantidad'] * $t['precio_unitario'];
            }
            $b['subtotal'] = round($b['subtotal'], 2);
            if ($b['estado'] !== 'rechazada') {
                $total += $b['subtotal'];
            }
        }
        unset($b);

        $r['total'] = round($total, 2);
    }
    unset($r);

    return $reservas;
}
