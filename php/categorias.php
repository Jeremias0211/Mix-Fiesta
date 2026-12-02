<?php
// =====================================================================
//  Categorías de tragos y productos
//
//  GET -> lista de categorías con cuántos tragos visibles tiene cada una
// =====================================================================
require __DIR__ . '/auth.php';
requerirMetodo('GET');
requerirLogin();

$categorias = $pdo->query(
    "SELECT c.id, c.nombre,
            (SELECT COUNT(*) FROM carta_tragos ct
              JOIN bartenders b ON b.id = ct.bartender_id
             WHERE ct.categoria_id = c.id AND ct.visible = 1 AND b.estado = 'aprobado') AS tragos
       FROM categorias c
      ORDER BY c.nombre"
)->fetchAll();

responder(true, 'Categorías.', ['categorias' => $categorias]);
