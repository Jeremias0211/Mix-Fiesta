<?php
// Cierra la sesión y vuelve al login
require __DIR__ . '/auth.php';
cerrarSesion();
header('Location: ../html/index.html');
exit;
