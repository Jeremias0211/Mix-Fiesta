<?php
// =====================================================================
//  Comentarios sobre bartenders o packs
//
//  GET bartender_id=N | pack_id=N   -> comentarios no ocultos
//  POST accion=crear                    -> bartender_id o pack_id, texto
//  POST accion=reportar&id=N            -> lo marca como "reportado" para el admin
//  POST accion=borrar&id=N              -> borra un comentario propio
//
//  La moderación (ocultar/borrar cualquiera) está en php/admin/moderacion.php
// =====================================================================
require __DIR__ . '/auth.php';
require __DIR__ . '/validaciones.php';
requerirMetodo('GET', 'POST');
$usuario = requerirLogin();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $bartenderId = entero('bartender_id');
    $packId  = entero('pack_id');
    if (($bartenderId === null) === ($packId === null)) {
        responder(false, 'Indicá bartender_id o pack_id.', [], 400);
    }
    $campo = $bartenderId !== null ? 'bartender_id' : 'pack_id';

    $stmt = $pdo->prepare(
        "SELECT co.id, co.texto, co.creado_en, u.username, (co.usuario_id = ?) AS es_mio
           FROM comentarios co
           JOIN usuarios u ON u.id = co.usuario_id
          WHERE co.$campo = ? AND co.estado <> 'oculto'
          ORDER BY co.creado_en DESC
          LIMIT 100"
    );
    $stmt->execute([$usuario['id'], $bartenderId ?? $packId]);
    $comentarios = array_map(function ($c) {
        $c['es_mio'] = (bool) $c['es_mio'];
        return $c;
    }, $stmt->fetchAll());

    responder(true, 'Comentarios encontrados.', ['comentarios' => $comentarios]);
}

$accion = texto('accion', 20);

if ($accion === 'reportar') {
    $stmt = $pdo->prepare(
        "UPDATE comentarios SET estado = 'reportado' WHERE id = ? AND estado = 'visible' AND usuario_id <> ?"
    );
    $stmt->execute([entero('id'), $usuario['id']]);
    responder(true, 'Gracias, un administrador lo va a revisar.');
}

if ($accion === 'borrar') {
    $stmt = $pdo->prepare('DELETE FROM comentarios WHERE id = ? AND usuario_id = ?');
    $stmt->execute([entero('id'), $usuario['id']]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'Solo podés borrar tus propios comentarios.', [], 404);
    }
    responder(true, 'Comentario borrado.');
}

if ($accion !== 'crear') {
    responder(false, 'Acción inválida.', [], 400);
}

$bartenderId = entero('bartender_id');
$packId  = entero('pack_id');
$textoCom    = texto('texto', 500);

if (($bartenderId === null) === ($packId === null)) {
    responder(false, 'El comentario tiene que ser sobre un bartender o un pack.', [], 400);
}
if (mb_strlen($textoCom) < 2) {
    responder(false, 'Escribí un comentario.', [], 400);
}

$error = validarTextoSeguro($pdo, $textoCom, 'comentario');
if ($error !== null) {
    responder(false, $error, [], 400);
}

// Límite simple anti-spam: no más de 5 comentarios por minuto por usuario.
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM comentarios WHERE usuario_id = ? AND creado_en > NOW() - INTERVAL 1 MINUTE'
);
$stmt->execute([$usuario['id']]);
if ((int) $stmt->fetchColumn() >= 5) {
    responder(false, 'Estás comentando muy rápido. Esperá un minuto y probá de nuevo.', [], 429);
}

if ($bartenderId !== null) {
    $stmt = $pdo->prepare("SELECT 1 FROM bartenders WHERE id = ? AND estado = 'aprobado'");
    $stmt->execute([$bartenderId]);
} else {
    $stmt = $pdo->prepare('SELECT 1 FROM packs WHERE id = ? AND activo = 1');
    $stmt->execute([$packId]);
}
if (!$stmt->fetch()) {
    responder(false, 'No existe lo que querés comentar.', [], 404);
}

$stmt = $pdo->prepare(
    'INSERT INTO comentarios (usuario_id, bartender_id, pack_id, texto) VALUES (?, ?, ?, ?)'
);
$stmt->execute([$usuario['id'], $bartenderId, $packId, $textoCom]);

responder(true, 'Comentario publicado.', ['id' => (int) $pdo->lastInsertId()]);
