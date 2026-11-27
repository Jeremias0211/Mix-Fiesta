<?php
// =====================================================================
//  Panel admin - Descargar el CV en PDF de un bartender
//  GET bartender_id=N
//  (los PDF están en uploads/cv, que bloquea el acceso directo)
// =====================================================================
require __DIR__ . '/../auth.php';
requerirMetodo('GET');
requerirRol('admin');

$stmt = $pdo->prepare('SELECT nombre, apellido, cv_url FROM bartenders WHERE id = ?');
$stmt->execute([entero('bartender_id')]);
$b = $stmt->fetch();

if (!$b || !$b['cv_url']) {
    responder(false, 'Ese bartender no tiene CV en PDF.', [], 404);
}

// Solo se aceptan archivos de uploads/cv con el nombre que genera el sistema
$archivo = basename($b['cv_url']);
$ruta    = dirname(__DIR__, 2) . '/uploads/cv/' . $archivo;
if (!preg_match('/^[a-f0-9]{32}\.pdf$/', $archivo) || !is_file($ruta)) {
    responder(false, 'No se encontró el archivo.', [], 404);
}

$nombreDescarga = preg_replace('/[^A-Za-z0-9_-]/', '_', "CV_{$b['nombre']}_{$b['apellido']}") . '.pdf';

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: inline; filename="' . $nombreDescarga . '"');
header('X-Content-Type-Options: nosniff');
readfile($ruta);
