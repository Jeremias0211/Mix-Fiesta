<?php
// =====================================================================
//  Carta de tragos de cada bartender
//
//  GET bartender_id=N         -> tragos visibles de ese bartender (cualquier usuario)
//      categoria_id, q, precio_min, precio_max, orden=precio_asc|precio_desc|nombre
//  GET mia=1                  -> todos mis tragos (solo bartender)
//  POST accion=crear          -> nombre, descripcion, precio, categoria_id, imagen (opcional)
//  POST accion=editar&id=N    -> mismos campos + quitar_imagen=1 (opcional)
//  POST accion=visible&id=N&visible=0|1
//  POST accion=borrar&id=N
//
//  La moderación (ocultar/borrar tragos de cualquiera) está en php/admin/moderacion.php
// =====================================================================
require __DIR__ . '/auth.php';
require __DIR__ . '/validaciones.php';
require __DIR__ . '/archivos.php';
requerirMetodo('GET', 'POST');
$usuario = requerirLogin();

// Ficha de bartender aprobado del usuario logueado (o corta con 403)
function miBartender(PDO $pdo, array $usuario): int
{
    $stmt = $pdo->prepare("SELECT id FROM bartenders WHERE usuario_id = ? AND estado = 'aprobado'");
    $stmt->execute([$usuario['id']]);
    $fila = $stmt->fetch();
    if ($usuario['rol'] !== 'bartender' || !$fila) {
        responder(false, 'Solo los bartenders aprobados pueden armar una carta.', [], 403);
    }
    return (int) $fila['id'];
}

// ---------------------------------------------------------------------
//  GET
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $categorias = $pdo->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();

    $sql = 'SELECT ct.id, ct.bartender_id, ct.nombre, ct.descripcion, ct.precio, ct.imagen_url,
                   ct.visible, ct.categoria_id, c.nombre AS categoria,
                   b.nombre AS bartender_nombre, b.apellido AS bartender_apellido,
                   b.foto_url AS bartender_foto
              FROM carta_tragos ct
              JOIN bartenders b ON b.id = ct.bartender_id
              LEFT JOIN categorias c ON c.id = ct.categoria_id';

    if (entero('mia') === 1) {
        $stmt = $pdo->prepare("$sql WHERE ct.bartender_id = ? ORDER BY ct.id");
        $stmt->execute([miBartender($pdo, $usuario)]);
        responder(true, 'Carta encontrada.', ['tragos' => $stmt->fetchAll(), 'categorias' => $categorias]);
    }

    $bartenderId = entero('bartender_id');
    if ($bartenderId === null || $bartenderId < 1) {
        responder(false, 'Indicá el bartender.', [], 400);
    }

    $where  = ['ct.bartender_id = ?', 'ct.visible = 1', "b.estado = 'aprobado'"];
    $params = [$bartenderId];

    $buscar = texto('q', 100);
    if ($buscar !== '') {
        $where[] = '(ct.nombre LIKE ? OR ct.descripcion LIKE ?)';
        array_push($params, "%$buscar%", "%$buscar%");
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

    $ordenes = [
        'precio_asc'  => 'ct.precio ASC, ct.nombre ASC',
        'precio_desc' => 'ct.precio DESC, ct.nombre ASC',
        'nombre'      => 'ct.nombre ASC',
        'nuevo'       => 'ct.id DESC',
    ];
    $orderBy = $ordenes[texto('orden', 20)] ?? 'ct.id ASC';

    $stmt = $pdo->prepare(
        "$sql WHERE " . implode(' AND ', $where) . " ORDER BY $orderBy"
    );
    $stmt->execute($params);
    $tragos = $stmt->fetchAll();

    responder(true, 'Carta encontrada.', [
        'tragos'     => $tragos,
        'total'      => count($tragos),
        'categorias' => $categorias,
    ]);
}

// ---------------------------------------------------------------------
//  POST: a partir de acá solo el bartender dueño de la carta
// ---------------------------------------------------------------------
$bartenderId = miBartender($pdo, $usuario);
$accion      = texto('accion', 20);

if ($accion === 'borrar') {
    $id = entero('id');
    $stmt = $pdo->prepare('SELECT imagen_url FROM carta_tragos WHERE id = ? AND bartender_id = ?');
    $stmt->execute([$id, $bartenderId]);
    $imagen = $stmt->fetchColumn();

    $stmt = $pdo->prepare('DELETE FROM carta_tragos WHERE id = ? AND bartender_id = ?');
    $stmt->execute([$id, $bartenderId]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'Ese trago no está en tu carta.', [], 404);
    }
    borrarImagenCarta($imagen ?: null);
    responder(true, 'Trago borrado de tu carta.');
}

if ($accion === 'visible') {
    $id = entero('id');
    $visible = entero('visible');
    if (!in_array($visible, [0, 1], true)) {
        responder(false, 'visible debe ser 0 o 1.', [], 400);
    }
    $stmt = $pdo->prepare('SELECT id FROM carta_tragos WHERE id = ? AND bartender_id = ?');
    $stmt->execute([$id, $bartenderId]);
    if (!$stmt->fetchColumn()) {
        responder(false, 'Ese trago no está en tu carta.', [], 404);
    }
    $stmt = $pdo->prepare('UPDATE carta_tragos SET visible = ? WHERE id = ? AND bartender_id = ?');
    $stmt->execute([$visible, $id, $bartenderId]);
    responder(true, $visible ? 'Trago visible en tu carta pública.' : 'Trago oculto de tu carta pública.');
}

if (!enLista($accion, ['crear', 'editar'])) {
    responder(false, 'Acción inválida.', [], 400);
}

$nombre      = texto('nombre', 100);
$descripcion = texto('descripcion', 255);
$precio      = decimal('precio');
$categoriaId = entero('categoria_id');
$quitarImagen = entero('quitar_imagen') === 1;
$archivo     = $_FILES['imagen'] ?? [];

if ($nombre === '' || $precio === null) {
    responder(false, 'Completá el nombre y el precio del trago.', [], 400);
}
if ($precio < 0 || $precio > 1000000) {
    responder(false, 'El precio no es válido.', [], 400);
}
$error = validarTextoSeguro($pdo, $nombre, 'nombre');
if ($error !== null) {
    responder(false, $error, [], 400);
}
if ($descripcion !== '') {
    $error = validarTextoSeguro($pdo, $descripcion, 'descripción');
    if ($error !== null) {
        responder(false, $error, [], 400);
    }
}
if ($categoriaId !== null) {
    $stmt = $pdo->prepare('SELECT 1 FROM categorias WHERE id = ?');
    $stmt->execute([$categoriaId]);
    if (!$stmt->fetch()) {
        responder(false, 'Esa categoría no existe.', [], 400);
    }
}
$descripcion = $descripcion !== '' ? $descripcion : null;

// Imagen nueva (si mandaron una). Si no, queda la actual o se quita.
try {
    $nuevaImagen = guardarImagenCarta($archivo);
} catch (RuntimeException $e) {
    responder(false, $e->getMessage(), [], 400);
}

if ($accion === 'crear') {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO carta_tragos (bartender_id, categoria_id, nombre, descripcion, precio, imagen_url)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$bartenderId, $categoriaId, $nombre, $descripcion, $precio, $nuevaImagen]);
    } catch (Throwable $e) {
        borrarImagenCarta($nuevaImagen);
        throw $e;
    }
    responder(true, 'Trago agregado a tu carta.', [
        'id'          => (int) $pdo->lastInsertId(),
        'imagen_url'  => $nuevaImagen,
    ]);
}

// editar
$id = entero('id');
$stmt = $pdo->prepare('SELECT imagen_url FROM carta_tragos WHERE id = ? AND bartender_id = ?');
$stmt->execute([$id, $bartenderId]);
$imagenActual = $stmt->fetchColumn();
if ($imagenActual === false) {
    borrarImagenCarta($nuevaImagen);
    responder(false, 'Ese trago no está en tu carta.', [], 404);
}

$imagenFinal = $nuevaImagen ?? ($quitarImagen ? null : ($imagenActual ?: null));

try {
    $stmt = $pdo->prepare(
        'UPDATE carta_tragos
            SET categoria_id = ?, nombre = ?, descripcion = ?, precio = ?, imagen_url = ?
          WHERE id = ? AND bartender_id = ?'
    );
    $stmt->execute([$categoriaId, $nombre, $descripcion, $precio, $imagenFinal, $id, $bartenderId]);
} catch (Throwable $e) {
    borrarImagenCarta($nuevaImagen);
    throw $e;
}

if (($imagenActual ?: null) !== $imagenFinal) {
    borrarImagenCarta($imagenActual ?: null);
}

responder(true, 'Trago actualizado.', [
    'id'         => $id,
    'imagen_url' => $imagenFinal,
]);
