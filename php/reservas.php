<?php
// =====================================================================
//  Reservas de eventos del cliente (reservas.html)
//
//  GET                          -> mis reservas con packs, bartenders y total
//  POST                         -> crear reserva:
//      nombre_completo, email, telefono, fecha, hora, direccion,
//      cantidad_personas, tipo_evento, comentarios
//      packs[ID_PACK]=CANTIDAD                       (opcional)
//      bartenders[]=ID                               (opcional)
//      horas[ID_BARTENDER]=HORAS
//      tragos[ID_BARTENDER][ID_TRAGO]=CANTIDAD       (tragos de su carta)
//      Tiene que haber al menos un pack o un bartender.
//  POST accion=cancelar&id=N    -> cancelar una reserva propia pendiente
// =====================================================================
require __DIR__ . '/auth.php';
require __DIR__ . '/lib_reservas.php';
require __DIR__ . '/validaciones.php';
requerirMetodo('GET', 'POST');
$usuario = requerirLogin();

// ---------------------------------------------------------------------
//  GET: mis reservas
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT id, nombre_completo, email, telefono, fecha, hora, direccion, cantidad_personas,
                tipo_evento, comentarios, estado, creado_en
           FROM reservas
          WHERE usuario_id = ?
          ORDER BY fecha DESC, hora DESC'
    );
    $stmt->execute([$usuario['id']]);
    responder(true, 'Reservas encontradas.', ['reservas' => completarReservas($pdo, $stmt->fetchAll())]);
}

// ---------------------------------------------------------------------
//  POST accion=cancelar
// ---------------------------------------------------------------------
if (texto('accion') === 'cancelar') {
    $id = entero('id') ?? 0;
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT estado FROM reservas WHERE id = ? AND usuario_id = ? FOR UPDATE');
    $stmt->execute([$id, $usuario['id']]);
    if ($stmt->fetchColumn() !== 'pendiente') {
        $pdo->rollBack();
        responder(false, 'Solo podés cancelar tus reservas que están pendientes.', [], 409);
    }
    cancelarReserva($pdo, $id);
    $pdo->commit();
    responder(true, 'Reserva cancelada.');
}

// ---------------------------------------------------------------------
//  POST: crear reserva
// ---------------------------------------------------------------------

// Convierte campo[ID]=N en [ID => N] (solo enteros positivos)
function mapaEnteros($valores, int $maximo): array
{
    $mapa = [];
    if (!is_array($valores)) {
        return $mapa;
    }
    foreach ($valores as $id => $cantidad) {
        if (filter_var($id, FILTER_VALIDATE_INT) === false || filter_var($cantidad, FILTER_VALIDATE_INT) === false) {
            responder(false, 'Cantidad inválida.', [], 400);
        }
        $cantidad = (int) $cantidad;
        if ($cantidad < 0 || $cantidad > $maximo) {
            responder(false, "Las cantidades van de 1 a $maximo.", [], 400);
        }
        if ($cantidad > 0) {
            $mapa[(int) $id] = $cantidad;
        }
    }
    return $mapa;
}

$nombre      = texto('nombre_completo', 120);
$email       = mb_strtolower(texto('email', 120));
$telefono    = texto('telefono', 25);
$fecha       = texto('fecha', 10);
$hora        = texto('hora', 5);
$direccion   = texto('direccion', 200);
$personas    = entero('cantidad_personas');
$tipoEvento  = texto('tipo_evento', 20);
$comentarios = texto('comentarios', 1000);
$packs       = mapaEnteros($_POST['packs'] ?? [], 50);
$bartenders  = listaEnteros('bartenders');
$horasPorB   = $_POST['horas'] ?? [];
$tragosPorB  = $_POST['tragos'] ?? [];

if ($nombre === '' || $email === '' || $telefono === '' || $fecha === '' || $hora === ''
    || $direccion === '' || $personas === null || $tipoEvento === '') {
    responder(false, 'Completá todos los datos del evento.', [], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(false, 'El email no es válido.', [], 400);
}
$error = validarEmailPermitido($pdo, $email);
if ($error !== null) {
    responder(false, $error, [], 400);
}
if (!preg_match('/^[0-9 +()-]{6,25}$/', $telefono)) {
    responder(false, 'El teléfono no es válido.', [], 400);
}
if (!fechaValida($fecha)) {
    responder(false, 'La fecha no es válida.', [], 400);
}
if ($fecha < date('Y-m-d')) {
    responder(false, 'No podés reservar para una fecha que ya pasó.', [], 400);
}
if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
    responder(false, 'La hora no es válida.', [], 400);
}
if ($personas < 1 || $personas > 2000) {
    responder(false, 'La cantidad de invitados debe estar entre 1 y 2000.', [], 400);
}
if (!enLista($tipoEvento, TIPOS_EVENTO)) {
    responder(false, 'Tipo de evento inválido.', [], 400);
}
if ($comentarios !== '') {
    $error = validarTextoSeguro($pdo, $comentarios, 'comentarios');
    if ($error !== null) {
        responder(false, $error, [], 400);
    }
}
if (!$packs && !$bartenders) {
    responder(false, 'Elegí al menos un pack o un bartender para tu evento.', [], 400);
}
if (count($packs) > 20 || count($bartenders) > 10) {
    responder(false, 'Demasiados packs o bartenders en una sola reserva.', [], 400);
}

// Horas y tragos de cada bartender
$horas  = [];
$tragos = [];
foreach ($bartenders as $bid) {
    $h = $horasPorB[$bid] ?? 4;
    if (!is_numeric($h) || $h < 1 || $h > 24) {
        responder(false, 'Las horas de cada bartender deben estar entre 1 y 24.', [], 400);
    }
    $horas[$bid]  = round((float) $h * 2) / 2; // de a media hora
    $tragos[$bid] = mapaEnteros($tragosPorB[$bid] ?? [], 5000);
}

$pdo->beginTransaction();
try {
    // --- Packs: activos y con stock
    $preciosPacks = [];
    if ($packs) {
        $marcas = implode(',', array_fill(0, count($packs), '?'));
        $stmt = $pdo->prepare("SELECT id, precio FROM packs WHERE id IN ($marcas) AND activo = 1");
        $stmt->execute(array_keys($packs));
        foreach ($stmt->fetchAll() as $p) {
            $preciosPacks[(int) $p['id']] = $p['precio'];
        }
        if (count($preciosPacks) !== count($packs)) {
            throw new RuntimeException('Alguno de los packs elegidos ya no está disponible.');
        }
        descontarStockPacks($pdo, $packs);
    }

    // --- Bartenders: aprobados, libres ese día, y tragos de su propia carta
    $fichas = [];
    $cartas = [];
    if ($bartenders) {
        $marcas = implode(',', array_fill(0, count($bartenders), '?'));
        $stmt = $pdo->prepare(
            "SELECT id, nombre, apellido, precio_hora, usuario_id FROM bartenders
              WHERE id IN ($marcas) AND estado = 'aprobado' FOR UPDATE"
        );
        $stmt->execute($bartenders);
        foreach ($stmt->fetchAll() as $b) {
            $fichas[(int) $b['id']] = $b;
        }
        if (count($fichas) !== count($bartenders)) {
            throw new RuntimeException('Alguno de los bartenders elegidos no está disponible.');
        }

        $stmtCarta = $pdo->prepare('SELECT id, nombre, precio FROM carta_tragos WHERE bartender_id = ? AND visible = 1');
        foreach ($fichas as $bid => $b) {
            if ($b['usuario_id'] !== null && (int) $b['usuario_id'] === $usuario['id']) {
                throw new RuntimeException('No podés contratarte a vos mismo.');
            }
            if (bartenderOcupado($pdo, $bid, $fecha)) {
                throw new RuntimeException("{$b['nombre']} {$b['apellido']} ya tiene un evento ese día.");
            }
            $stmtCarta->execute([$bid]);
            $cartas[$bid] = [];
            foreach ($stmtCarta->fetchAll() as $t) {
                $cartas[$bid][(int) $t['id']] = $t;
            }
            foreach (array_keys($tragos[$bid]) as $tid) {
                if (!isset($cartas[$bid][$tid])) {
                    throw new RuntimeException("Uno de los tragos elegidos no está en la carta de {$b['nombre']}.");
                }
            }
        }
    }

    // --- Guardar
    $stmt = $pdo->prepare(
        'INSERT INTO reservas (usuario_id, nombre_completo, email, telefono, fecha, hora, direccion,
                               cantidad_personas, tipo_evento, comentarios)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $usuario['id'], $nombre, $email, $telefono, $fecha, $hora, $direccion,
        $personas, $tipoEvento, $comentarios !== '' ? $comentarios : null,
    ]);
    $reservaId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('INSERT INTO reserva_packs (reserva_id, pack_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)');
    foreach ($packs as $pid => $cantidad) {
        $stmt->execute([$reservaId, $pid, $cantidad, $preciosPacks[$pid]]);
    }

    $stmtB = $pdo->prepare('INSERT INTO reserva_bartenders (reserva_id, bartender_id, horas, precio_hora) VALUES (?, ?, ?, ?)');
    $stmtT = $pdo->prepare(
        'INSERT INTO reserva_tragos (reserva_id, bartender_id, carta_trago_id, nombre, cantidad, precio_unitario)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($fichas as $bid => $b) {
        $stmtB->execute([$reservaId, $bid, $horas[$bid], $b['precio_hora']]);
        foreach ($tragos[$bid] as $tid => $cantidad) {
            $t = $cartas[$bid][$tid];
            $stmtT->execute([$reservaId, $bid, $tid, $t['nombre'], $cantidad, $t['precio']]);
        }
    }

    $pdo->commit();
} catch (RuntimeException $e) {
    $pdo->rollBack();
    responder(false, $e->getMessage(), [], 409);
}

$total = completarReservas($pdo, [['id' => $reservaId]])[0]['total'];
$msj = '¡Evento reservado! Total estimado: $' . number_format($total, 2, ',', '.') . '.';
if ($bartenders) {
    $msj .= ' Cada bartender tiene que aceptar tu solicitud: lo ves en "Mis reservas".';
}
responder(true, $msj, ['id' => $reservaId, 'total' => $total]);
