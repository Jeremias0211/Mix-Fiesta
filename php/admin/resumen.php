<?php
// =====================================================================
//  Panel admin - números para la pantalla de inicio del panel
//  GET -> pendientes de cada sección
// =====================================================================
require __DIR__ . '/../auth.php';
requerirMetodo('GET');
requerirRol('admin');

$contar = fn(string $sql) => (int) $pdo->query($sql)->fetchColumn();

responder(true, 'Resumen.', ['resumen' => [
    'reservas_pendientes'    => $contar("SELECT COUNT(*) FROM reservas WHERE estado = 'pendiente'"),
    'eventos_proximos'       => $contar("SELECT COUNT(*) FROM reservas WHERE estado = 'confirmada' AND fecha BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY"),
    'solicitudes_sin_cuenta' => $contar("SELECT COUNT(*) FROM reserva_bartenders rb JOIN bartenders b ON b.id = rb.bartender_id
                                          JOIN reservas r ON r.id = rb.reserva_id
                                         WHERE rb.estado = 'pendiente' AND b.usuario_id IS NULL AND r.estado IN ('pendiente','confirmada')"),
    'productos_bajo_stock'   => $contar('SELECT COUNT(*) FROM productos WHERE activo = 1 AND stock <= stock_minimo'),
    'packs_sin_stock'        => $contar('SELECT COUNT(*) FROM packs p JOIN vista_packs v ON v.id = p.id WHERE p.activo = 1 AND v.disponibles = 0'),
    'cv_pendientes'          => $contar("SELECT COUNT(*) FROM bartenders WHERE estado = 'pendiente'"),
    'bartenders_aprobados'   => $contar("SELECT COUNT(*) FROM bartenders WHERE estado = 'aprobado'"),
    'tragos_visibles'        => $contar("SELECT COUNT(*) FROM carta_tragos ct JOIN bartenders b ON b.id = ct.bartender_id
                                          WHERE ct.visible = 1 AND b.estado = 'aprobado'"),
    'comentarios_reportados' => $contar("SELECT COUNT(*) FROM comentarios WHERE estado = 'reportado'"),
    'palabras_prohibidas'    => $contar('SELECT COUNT(*) FROM palabras_prohibidas'),
    'dominios_permitidos'    => $contar('SELECT COUNT(*) FROM dominios_permitidos'),
    'usuarios'               => $contar('SELECT COUNT(*) FROM usuarios'),
]]);
