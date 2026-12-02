<?php
// =====================================================================
//  Módulo de Bartenders (bartender.html)
//
//  GET                                    -> bartenders aprobados con su promedio
//      experiencia_min, precio_max, orden=estrellas|precio|experiencia
//  POST accion=cv  (multipart/form-data)  -> enviar CV (queda pendiente de aprobación)
//      nombre, apellido, edad, dni, experiencia, precio, cv (imagen o PDF)
//  POST accion=calificar                  -> bartender_id, estrellas (1 a 5)
//
//  La reserva de un bartender se hace en php/reservas.php (bartenders[]=ID)
// =====================================================================
require __DIR__ . '/auth.php';
require __DIR__ . '/validaciones.php';
requerirMetodo('GET', 'POST');
$usuario = requerirLogin();

const TAMANIO_MAXIMO = 5 * 1024 * 1024; // 5 MB
const TIPOS_PERMITIDOS = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/pdf' => 'pdf',
];

// ---------------------------------------------------------------------
//  GET: listado / buscador
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $where  = ['1 = 1'];
    $params = [$usuario['id'], $usuario['id']]; // para es_mio y mi_calificacion

    // Ficha individual (vista pública de la carta)
    $id = entero('id');
    if ($id !== null) {
        if ($id < 1) {
            responder(false, 'Bartender inválido.', [], 400);
        }
        $where[]  = 'v.id = ?';
        $params[] = $id;
    }

    // Búsqueda por nombre o apellido
    $buscar = texto('q', 100);
    if ($buscar !== '') {
        $where[] = '(v.nombre LIKE ? OR v.apellido LIKE ? OR CONCAT(v.nombre, " ", v.apellido) LIKE ?)';
        array_push($params, "%$buscar%", "%$buscar%", "%$buscar%");
    }

    // Experiencia
    $expMin = entero('experiencia_min');
    if ($expMin !== null) {
        if ($expMin < 0 || $expMin > 99) {
            responder(false, 'La experiencia mínima no es válida.', [], 400);
        }
        $where[]  = 'v.experiencia_anios >= ?';
        $params[] = $expMin;
    }
    $expMax = entero('experiencia_max');
    if ($expMax !== null) {
        if ($expMax < 0 || $expMax > 99) {
            responder(false, 'La experiencia máxima no es válida.', [], 400);
        }
        $where[]  = 'v.experiencia_anios <= ?';
        $params[] = $expMax;
    }

    // Precio por hora
    $precioMin = decimal('precio_min');
    if ($precioMin !== null) {
        if ($precioMin < 0 || $precioMin > 1000000) {
            responder(false, 'El precio mínimo no es válido.', [], 400);
        }
        $where[]  = 'v.precio_hora >= ?';
        $params[] = $precioMin;
    }
    $precioMax = decimal('precio_max');
    if ($precioMax !== null) {
        if ($precioMax < 0 || $precioMax > 1000000) {
            responder(false, 'El precio máximo no es válido.', [], 400);
        }
        $where[]  = 'v.precio_hora <= ?';
        $params[] = $precioMax;
    }
    if ($precioMin !== null && $precioMax !== null && $precioMin > $precioMax) {
        responder(false, 'El precio mínimo no puede ser mayor al máximo.', [], 400);
    }

    // Bartenders que tengan al menos un trago visible de esa categoría
    $categoriaId = entero('categoria_id');
    if ($categoriaId !== null) {
        if ($categoriaId < 1) {
            responder(false, 'Categoría inválida.', [], 400);
        }
        $stmt = $pdo->prepare('SELECT 1 FROM categorias WHERE id = ?');
        $stmt->execute([$categoriaId]);
        if (!$stmt->fetch()) {
            responder(false, 'Esa categoría no existe.', [], 400);
        }
        $where[]  = 'EXISTS (SELECT 1 FROM carta_tragos ct
                               WHERE ct.bartender_id = v.id AND ct.visible = 1 AND ct.categoria_id = ?)';
        $params[] = $categoriaId;
    }

    if (entero('con_carta') === 1) {
        $where[] = 'EXISTS (SELECT 1 FROM carta_tragos ct WHERE ct.bartender_id = v.id AND ct.visible = 1)';
    }

    $ordenes = [
        'estrellas'       => 'v.promedio_estrellas DESC, v.cantidad_votos DESC',
        'precio'          => 'v.precio_hora ASC',
        'precio_desc'     => 'v.precio_hora DESC',
        'experiencia'     => 'v.experiencia_anios DESC',
        'experiencia_asc' => 'v.experiencia_anios ASC',
        'nombre'          => 'v.nombre ASC, v.apellido ASC',
    ];
    $orderBy = $ordenes[texto('orden', 20)] ?? $ordenes['estrellas'];

    // vista_bartenders ya trae solo los aprobados (y no expone el DNI)
    $stmt = $pdo->prepare(
        "SELECT v.*,
                c.estrellas AS mi_calificacion,
                (b.usuario_id = ?) AS es_mio,
                (SELECT COUNT(*) FROM carta_tragos ct WHERE ct.bartender_id = v.id AND ct.visible = 1) AS cantidad_tragos,
                (SELECT COUNT(*) FROM comentarios co WHERE co.bartender_id = v.id AND co.estado <> 'oculto') AS cantidad_comentarios
           FROM vista_bartenders v
           JOIN bartenders b ON b.id = v.id
           LEFT JOIN calificaciones c ON c.bartender_id = v.id AND c.usuario_id = ?
          WHERE " . implode(' AND ', $where) . "
          ORDER BY $orderBy"
    );
    $stmt->execute($params);

    $bartenders = array_map(function ($b) {
        $b['es_mio'] = (bool) $b['es_mio'];
        return $b;
    }, $stmt->fetchAll());

    if ($id !== null && !$bartenders) {
        responder(false, 'Ese bartender no existe o no está aprobado.', [], 404);
    }

    $extra = ['bartenders' => $bartenders, 'total' => count($bartenders)];
    if ($id !== null) {
        $extra['bartender'] = $bartenders[0];
    }

    responder(true, 'Bartenders encontrados.', $extra);
}

$accion = texto('accion', 20);

// ---------------------------------------------------------------------
//  POST accion=calificar
// ---------------------------------------------------------------------
if ($accion === 'calificar') {
    $bartenderId = entero('bartender_id');
    $estrellas   = entero('estrellas');

    if ($estrellas === null || $estrellas < 1 || $estrellas > 5) {
        responder(false, 'La calificación debe ser de 1 a 5 estrellas.', [], 400);
    }

    $stmt = $pdo->prepare("SELECT usuario_id FROM bartenders WHERE id = ? AND estado = 'aprobado'");
    $stmt->execute([$bartenderId]);
    $bartender = $stmt->fetch();
    if (!$bartender) {
        responder(false, 'Ese bartender no existe.', [], 404);
    }
    if ((int) $bartender['usuario_id'] === $usuario['id']) {
        responder(false, 'No te podés calificar a vos mismo.', [], 403);
    }

    // Un voto por usuario: si ya votó, se actualiza
    $stmt = $pdo->prepare(
        'INSERT INTO calificaciones (usuario_id, bartender_id, estrellas) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE estrellas = VALUES(estrellas), creado_en = NOW()'
    );
    $stmt->execute([$usuario['id'], $bartenderId, $estrellas]);

    $stmt = $pdo->prepare('SELECT promedio_estrellas, cantidad_votos FROM vista_bartenders WHERE id = ?');
    $stmt->execute([$bartenderId]);

    responder(true, "¡Gracias por calificar con $estrellas estrella(s)!", $stmt->fetch());
}

// ---------------------------------------------------------------------
//  POST accion=cv
// ---------------------------------------------------------------------
if ($accion !== 'cv') {
    responder(false, 'Acción inválida.', [], 400);
}

$nombre      = texto('nombre', 60);
$apellido    = texto('apellido', 60);
$edad        = entero('edad');
$dni         = preg_replace('/\D/', '', texto('dni', 15)); // solo números
$experiencia = entero('experiencia');
$precio      = decimal('precio');

if ($nombre === '' || $apellido === '' || $edad === null || $dni === '' || $experiencia === null || $precio === null) {
    responder(false, 'Completá todos los campos.', [], 400);
}
$error = validarNombrePersona($pdo, $nombre, 'nombre');
if ($error !== null) {
    responder(false, $error, [], 400);
}
$error = validarNombrePersona($pdo, $apellido, 'apellido');
if ($error !== null) {
    responder(false, $error, [], 400);
}
if ($edad < 18 || $edad > 99) {
    responder(false, 'Tenés que ser mayor de 18 años.', [], 400);
}
if (strlen($dni) < 7 || strlen($dni) > 9) {
    responder(false, 'El DNI debe tener entre 7 y 9 números.', [], 400);
}
if ($experiencia < 0 || $experiencia > $edad - 14) {
    responder(false, 'Los años de experiencia no son válidos.', [], 400);
}
if ($precio <= 0 || $precio > 1000000) {
    responder(false, 'El precio por hora no es válido.', [], 400);
}

// ¿Ya mandó un CV?
$stmt = $pdo->prepare('SELECT id, estado FROM bartenders WHERE usuario_id = ?');
$stmt->execute([$usuario['id']]);
$existente = $stmt->fetch();
if ($existente && $existente['estado'] !== 'rechazado') {
    $msj = $existente['estado'] === 'pendiente'
        ? 'Ya enviaste tu CV, está pendiente de aprobación.'
        : 'Ya sos bartender de Mix Fiesta.';
    responder(false, $msj, [], 409);
}

$stmt = $pdo->prepare('SELECT id FROM bartenders WHERE dni = ? AND (usuario_id IS NULL OR usuario_id <> ?)');
$stmt->execute([$dni, $usuario['id']]);
if ($stmt->fetch()) {
    responder(false, 'Ya hay un bartender registrado con ese DNI.', [], 409);
}

// --- Archivo: imagen -> foto pública, PDF -> CV privado (solo lo ve el admin)
$archivo = $_FILES['cv'] ?? null;
if (!$archivo || $archivo['error'] === UPLOAD_ERR_NO_FILE) {
    responder(false, 'Adjuntá tu foto o tu CV.', [], 400);
}
if ($archivo['error'] !== UPLOAD_ERR_OK) {
    $msj = in_array($archivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        ? 'El archivo es demasiado grande (máximo 5 MB).'
        : 'No se pudo subir el archivo.';
    responder(false, $msj, [], 400);
}
if ($archivo['size'] > TAMANIO_MAXIMO) {
    responder(false, 'El archivo es demasiado grande (máximo 5 MB).', [], 400);
}

// El tipo se detecta por el contenido real del archivo, no por la extensión
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
if (!isset(TIPOS_PERMITIDOS[$mime])) {
    responder(false, 'Solo se aceptan imágenes (JPG, PNG, WEBP) o PDF.', [], 400);
}

$extension = TIPOS_PERMITIDOS[$mime];
$esPdf     = $extension === 'pdf';
$carpeta   = $esPdf ? 'cv' : 'fotos';
$nombreArchivo = bin2hex(random_bytes(16)) . '.' . $extension; // nombre al azar, imposible de adivinar
$rutaRelativa  = "uploads/$carpeta/$nombreArchivo";
$rutaDestino   = dirname(__DIR__) . '/' . $rutaRelativa;

if (!is_dir(dirname($rutaDestino))) {
    mkdir(dirname($rutaDestino), 0755, true);
}
if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
    responder(false, 'No se pudo guardar el archivo.', [], 500);
}

$fotoUrl = $esPdf ? null : $rutaRelativa;
$cvUrl   = $esPdf ? $rutaRelativa : null;

try {
    if ($existente) {
        // Tenía un CV rechazado: se reemplaza y vuelve a quedar pendiente
        $stmt = $pdo->prepare(
            "UPDATE bartenders
                SET nombre = ?, apellido = ?, edad = ?, dni = ?, experiencia_anios = ?, precio_hora = ?,
                    foto_url = ?, cv_url = ?, estado = 'pendiente'
              WHERE id = ?"
        );
        $stmt->execute([$nombre, $apellido, $edad, $dni, $experiencia, $precio, $fotoUrl, $cvUrl, $existente['id']]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO bartenders (usuario_id, nombre, apellido, edad, dni, experiencia_anios, precio_hora, foto_url, cv_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$usuario['id'], $nombre, $apellido, $edad, $dni, $experiencia, $precio, $fotoUrl, $cvUrl]);
    }
} catch (PDOException $e) {
    @unlink($rutaDestino);
    throw $e;
}

responder(true, 'CV enviado correctamente. Un administrador lo va a revisar.');
