<?php
// =====================================================================
//  Panel admin - Filtros de seguridad
//
//  GET  -> palabras prohibidas + dominios de correo permitidos
//  POST accion=palabra_crear   palabra
//  POST accion=palabra_borrar  id
//  POST accion=dominio_crear   dominio
//  POST accion=dominio_borrar  id
// =====================================================================
require __DIR__ . '/../auth.php';
require __DIR__ . '/../validaciones.php';
requerirMetodo('GET', 'POST');
requerirRol('admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $palabras = $pdo->query('SELECT id, palabra FROM palabras_prohibidas ORDER BY palabra')->fetchAll();
    $dominios = $pdo->query('SELECT id, dominio FROM dominios_permitidos ORDER BY dominio')->fetchAll();

    responder(true, 'Filtros de seguridad.', [
        'palabras' => $palabras,
        'dominios' => $dominios,
    ]);
}

$accion = texto('accion', 30);
$id     = entero('id');

if ($accion === 'palabra_crear') {
    $palabra = mb_strtolower(texto('palabra', 60), 'UTF-8');
    if (mb_strlen($palabra) < 2) {
        responder(false, 'La palabra debe tener al menos 2 caracteres.', [], 400);
    }
    if (!preg_match('/^[\p{L}\p{N} .\'_-]+$/u', $palabra)) {
        responder(false, 'La palabra solo puede tener letras, números, espacios, puntos y guiones.', [], 400);
    }

    $stmt = $pdo->prepare('SELECT 1 FROM palabras_prohibidas WHERE palabra = ?');
    $stmt->execute([$palabra]);
    if ($stmt->fetch()) {
        responder(false, 'Esa palabra ya está en la lista.', [], 409);
    }

    $pdo->prepare('INSERT INTO palabras_prohibidas (palabra) VALUES (?)')->execute([$palabra]);
    responder(true, 'Palabra agregada al filtro.', ['id' => (int) $pdo->lastInsertId()]);
}

if ($accion === 'palabra_borrar') {
    $stmt = $pdo->prepare('DELETE FROM palabras_prohibidas WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'Esa palabra no existe.', [], 404);
    }
    responder(true, 'Palabra quitada del filtro.');
}

if ($accion === 'dominio_crear') {
    $dominio = mb_strtolower(texto('dominio', 100), 'UTF-8');
    $dominio = ltrim($dominio, '@');
    $dominio = preg_replace('#^https?://#', '', $dominio) ?? $dominio;
    $dominio = rtrim($dominio, '/');

    if (!dominioValido($dominio)) {
        responder(false, 'El dominio no es válido. Ejemplo: escuela.edu.ar', [], 400);
    }

    $stmt = $pdo->prepare('SELECT 1 FROM dominios_permitidos WHERE dominio = ?');
    $stmt->execute([$dominio]);
    if ($stmt->fetch()) {
        responder(false, 'Ese dominio ya está permitido.', [], 409);
    }

    $pdo->prepare('INSERT INTO dominios_permitidos (dominio) VALUES (?)')->execute([$dominio]);
    responder(true, "Dominio @$dominio agregado.", ['id' => (int) $pdo->lastInsertId()]);
}

if ($accion === 'dominio_borrar') {
    $stmt = $pdo->prepare('DELETE FROM dominios_permitidos WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        responder(false, 'Ese dominio no existe.', [], 404);
    }
    responder(true, 'Dominio quitado de la lista.');
}

responder(false, 'Acción inválida.', [], 400);
