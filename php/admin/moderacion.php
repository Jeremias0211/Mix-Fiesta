<?php
// =====================================================================
//  Panel admin - Moderación de contenido
//
//  GET seccion=bartenders  [estado=pendiente|aprobado|rechazado]  -> CVs
//  GET seccion=cartas                                             -> tragos de todas las cartas
//  GET seccion=comentarios [estado=visible|oculto|reportado]
//  GET seccion=usuarios    [buscar=texto]
//
//  POST accion=bartender_estado  id, estado=aprobado|rechazado|pendiente
//  POST accion=bartender_borrar  id
//  POST accion=carta_visible     id, visible=0|1
//  POST accion=carta_borrar      id
//  POST accion=comentario_estado id, estado=visible|oculto
//  POST accion=comentario_borrar id
//  POST accion=usuario_activo    id, activo=0|1
//  POST accion=usuario_rol       id, rol=cliente|admin
//  POST accion=usuario_borrar    id
// =====================================================================
require __DIR__ . '/../auth.php';
requerirMetodo('GET', 'POST');
$admin = requerirRol('admin');

// ---------------------------------------------------------------------
//  GET
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $seccion = texto('seccion', 20);
    $estado  = texto('estado', 20);

    switch ($seccion) {
        case 'bartenders':
            $where  = '';
            $params = [];
            if ($estado !== '') {
                if (!enLista($estado, ['pendiente', 'aprobado', 'rechazado'])) {
                    responder(false, 'Estado inválido.', [], 400);
                }
                $where    = 'WHERE b.estado = ?';
                $params[] = $estado;
            }
            $stmt = $pdo->prepare(
                "SELECT b.id, b.nombre, b.apellido, b.edad, b.dni, b.experiencia_anios, b.precio_hora,
                        b.foto_url, (b.cv_url IS NOT NULL) AS tiene_cv, b.estado, b.creado_en,
                        u.username, u.email
                   FROM bartenders b
                   LEFT JOIN usuarios u ON u.id = b.usuario_id
                   $where
                  ORDER BY FIELD(b.estado, 'pendiente', 'aprobado', 'rechazado'), b.creado_en DESC"
            );
            $stmt->execute($params);
            responder(true, 'Bartenders.', ['bartenders' => $stmt->fetchAll()]);

        case 'cartas':
            $where  = [];
            $params = [];
            if ($estado !== '') {
                if (!enLista($estado, ['visible', 'oculto'])) {
                    responder(false, 'Estado inválido.', [], 400);
                }
                $where[]  = 'ct.visible = ?';
                $params[] = $estado === 'visible' ? 1 : 0;
            }
            $buscar = texto('buscar', 100);
            if ($buscar !== '') {
                $where[] = '(ct.nombre LIKE ? OR ct.descripcion LIKE ? OR CONCAT(b.nombre, " ", b.apellido) LIKE ?)';
                array_push($params, "%$buscar%", "%$buscar%", "%$buscar%");
            }
            $stmt = $pdo->prepare(
                'SELECT ct.id, ct.nombre, ct.descripcion, ct.precio, ct.imagen_url, ct.visible, ct.creado_en,
                        ct.categoria_id, c.nombre AS categoria,
                        b.id AS bartender_id, CONCAT(b.nombre, " ", b.apellido) AS bartender
                   FROM carta_tragos ct
                   JOIN bartenders b ON b.id = ct.bartender_id
                   LEFT JOIN categorias c ON c.id = ct.categoria_id
                  ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
                  ORDER BY ct.creado_en DESC
                  LIMIT 500'
            );
            $stmt->execute($params);
            responder(true, 'Cartas.', ['tragos' => $stmt->fetchAll()]);

        case 'comentarios':
            $where  = '';
            $params = [];
            if ($estado !== '') {
                if (!enLista($estado, ['visible', 'oculto', 'reportado'])) {
                    responder(false, 'Estado inválido.', [], 400);
                }
                $where    = 'WHERE co.estado = ?';
                $params[] = $estado;
            }
            $stmt = $pdo->prepare(
                "SELECT co.id, co.texto, co.estado, co.creado_en, u.username,
                        CONCAT(b.nombre, ' ', b.apellido) AS bartender, p.nombre AS pack
                   FROM comentarios co
                   JOIN usuarios u ON u.id = co.usuario_id
                   LEFT JOIN bartenders b ON b.id = co.bartender_id
                   LEFT JOIN packs      p ON p.id = co.pack_id
                   $where
                  ORDER BY FIELD(co.estado, 'reportado', 'visible', 'oculto'), co.creado_en DESC
                  LIMIT 500"
            );
            $stmt->execute($params);
            responder(true, 'Comentarios.', ['comentarios' => $stmt->fetchAll()]);

        case 'usuarios':
            $buscar = texto('buscar', 100);
            $stmt = $pdo->prepare(
                'SELECT id, username, email, telefono, edad, rol, activo, creado_en
                   FROM usuarios
                  WHERE ? = \'\' OR username LIKE ? OR email LIKE ?
                  ORDER BY creado_en DESC
                  LIMIT 500'
            );
            $stmt->execute([$buscar, "%$buscar%", "%$buscar%"]);
            responder(true, 'Usuarios.', ['usuarios' => $stmt->fetchAll(), 'yo' => $admin['id']]);

        default:
            responder(false, 'Sección inválida.', [], 400);
    }
}

// ---------------------------------------------------------------------
//  POST
// ---------------------------------------------------------------------
$accion = texto('accion', 30);
$id     = entero('id');

// Si el UPDATE/DELETE no tocó ninguna fila es porque el id no existe
function verificarFila(PDOStatement $stmt, string $que): void
{
    if ($stmt->rowCount() === 0) {
        responder(false, "No se encontró $que (o ya estaba así).", [], 404);
    }
}

// Borra un archivo subido (solo dentro de uploads/)
function borrarArchivo(?string $ruta): void
{
    if (!$ruta || !str_starts_with($ruta, 'uploads/')) {
        return;
    }
    $base = realpath(dirname(__DIR__, 2) . '/uploads');
    $completa = realpath(dirname(__DIR__, 2) . '/' . $ruta);
    if ($base !== false && $completa !== false
        && str_starts_with($completa, $base . DIRECTORY_SEPARATOR)
        && is_file($completa)) {
        unlink($completa);
    }
}

switch ($accion) {
    // ----------------------------------------------------------- CVs
    case 'bartender_estado':
        $estado = texto('estado', 20);
        if (!enLista($estado, ['aprobado', 'rechazado', 'pendiente'])) {
            responder(false, 'Estado inválido.', [], 400);
        }
        $stmt = $pdo->prepare('SELECT usuario_id FROM bartenders WHERE id = ?');
        $stmt->execute([$id]);
        $bartender = $stmt->fetch();
        if (!$bartender) {
            responder(false, 'El bartender no existe.', [], 404);
        }

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE bartenders SET estado = ? WHERE id = ?')->execute([$estado, $id]);
        // Si tiene cuenta, el rol acompaña al estado (los admin no se tocan)
        if ($bartender['usuario_id']) {
            $nuevoRol = $estado === 'aprobado' ? 'bartender' : 'cliente';
            $pdo->prepare("UPDATE usuarios SET rol = ? WHERE id = ? AND rol <> 'admin'")
                ->execute([$nuevoRol, $bartender['usuario_id']]);
        }
        $pdo->commit();

        $msj = ['aprobado' => 'CV aprobado: ya aparece en el listado.',
                'rechazado' => 'CV rechazado.',
                'pendiente' => 'CV vuelto a pendiente.'][$estado];
        responder(true, $msj);

    case 'bartender_borrar':
        $stmt = $pdo->prepare('SELECT usuario_id, foto_url, cv_url FROM bartenders WHERE id = ?');
        $stmt->execute([$id]);
        $bartender = $stmt->fetch();
        if (!$bartender) {
            responder(false, 'El bartender no existe.', [], 404);
        }
        $stmt = $pdo->prepare('SELECT imagen_url FROM carta_tragos WHERE bartender_id = ? AND imagen_url IS NOT NULL');
        $stmt->execute([$id]);
        $imagenesCarta = $stmt->fetchAll(PDO::FETCH_COLUMN);
        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM bartenders WHERE id = ?')->execute([$id]);
            if ($bartender['usuario_id']) {
                $pdo->prepare("UPDATE usuarios SET rol = 'cliente' WHERE id = ? AND rol = 'bartender'")
                    ->execute([$bartender['usuario_id']]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() === '23000') {
                responder(false, 'Tiene reservas asignadas: rechazalo en vez de borrarlo.', [], 409);
            }
            throw $e;
        }
        borrarArchivo($bartender['foto_url']);
        borrarArchivo($bartender['cv_url']);
        foreach ($imagenesCarta as $imagen) {
            borrarArchivo($imagen);
        }
        responder(true, 'Bartender borrado (con su carta, calificaciones y comentarios).');

    // ----------------------------------------------------------- Cartas
    case 'carta_visible':
        $visible = entero('visible');
        if (!in_array($visible, [0, 1], true)) {
            responder(false, 'visible debe ser 0 o 1.', [], 400);
        }
        $stmt = $pdo->prepare('UPDATE carta_tragos SET visible = ? WHERE id = ?');
        $stmt->execute([$visible, $id]);
        verificarFila($stmt, 'el trago');
        responder(true, $visible ? 'Trago visible.' : 'Trago oculto.');

    case 'carta_borrar':
        $stmt = $pdo->prepare('SELECT imagen_url FROM carta_tragos WHERE id = ?');
        $stmt->execute([$id]);
        $imagen = $stmt->fetchColumn();
        $stmt = $pdo->prepare('DELETE FROM carta_tragos WHERE id = ?');
        $stmt->execute([$id]);
        verificarFila($stmt, 'el trago');
        borrarArchivo($imagen ?: null);
        responder(true, 'Trago borrado.');

    // ----------------------------------------------------------- Comentarios
    case 'comentario_estado':
        $estado = texto('estado', 20);
        if (!enLista($estado, ['visible', 'oculto'])) {
            responder(false, 'Estado inválido.', [], 400);
        }
        $stmt = $pdo->prepare('UPDATE comentarios SET estado = ? WHERE id = ?');
        $stmt->execute([$estado, $id]);
        verificarFila($stmt, 'el comentario');
        responder(true, $estado === 'visible' ? 'Comentario aprobado.' : 'Comentario oculto.');

    case 'comentario_borrar':
        $stmt = $pdo->prepare('DELETE FROM comentarios WHERE id = ?');
        $stmt->execute([$id]);
        verificarFila($stmt, 'el comentario');
        responder(true, 'Comentario borrado.');

    // ----------------------------------------------------------- Usuarios
    case 'usuario_activo':
    case 'usuario_rol':
    case 'usuario_borrar':
        if ($id === $admin['id']) {
            responder(false, 'No podés modificar tu propia cuenta desde acá.', [], 403);
        }
        $stmt = $pdo->prepare('SELECT rol FROM usuarios WHERE id = ?');
        $stmt->execute([$id]);
        $rolActual = $stmt->fetchColumn();
        if ($rolActual === false) {
            responder(false, 'El usuario no existe.', [], 404);
        }

        if ($accion === 'usuario_activo') {
            $activo = entero('activo');
            if (!in_array($activo, [0, 1], true)) {
                responder(false, 'activo debe ser 0 o 1.', [], 400);
            }
            $pdo->prepare('UPDATE usuarios SET activo = ? WHERE id = ?')->execute([$activo, $id]);
            responder(true, $activo ? 'Usuario activado.' : 'Usuario desactivado: ya no puede entrar.');
        }

        if ($accion === 'usuario_rol') {
            $rol = texto('rol', 20);
            if (!enLista($rol, ['cliente', 'admin'])) {
                responder(false, 'El rol bartender se da aprobando su CV.', [], 400);
            }
            if ($rolActual === 'bartender') {
                responder(false, 'Es bartender: primero rechazá o borrá su CV.', [], 409);
            }
            $pdo->prepare('UPDATE usuarios SET rol = ? WHERE id = ?')->execute([$rol, $id]);
            responder(true, "Rol cambiado a $rol.");
        }

        // usuario_borrar
        try {
            $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                responder(false, 'Tiene datos asociados: desactivalo en vez de borrarlo.', [], 409);
            }
            throw $e;
        }
        responder(true, 'Usuario borrado.');

    default:
        responder(false, 'Acción inválida.', [], 400);
}
