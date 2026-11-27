<?php
// =====================================================================
//  Autenticación y permisos por rol
//  Uso en cualquier endpoint:
//      require __DIR__ . '/auth.php';          (o '/../auth.php' desde php/admin)
//      $usuario = requerirLogin();             -> cualquier usuario logueado
//      $usuario = requerirRol('admin');        -> solo administradores
//      $usuario = requerirRol('bartender', 'admin');
// =====================================================================

if (session_status() === PHP_SESSION_NONE) {
    // Cookie de sesión no accesible desde JavaScript y que no viaja en
    // formularios de otros sitios (protección básica contra CSRF)
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/conexion.php';

// Guarda en la sesión al usuario que acaba de iniciar sesión
function iniciarSesion(array $usuario): void
{
    session_regenerate_id(true);
    $_SESSION['usuario_id'] = (int) $usuario['id'];
}

function cerrarSesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// Devuelve el usuario logueado o null.
// Se relee de la base en cada pedido: si el admin lo desactiva o le cambia
// el rol, el cambio se aplica al instante (no queda el rol viejo en la sesión).
function usuarioActual(): ?array
{
    global $pdo;
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }

    if (empty($_SESSION['usuario_id'])) {
        return $cache = null;
    }

    $stmt = $pdo->prepare('SELECT id, username, email, telefono, rol, activo FROM usuarios WHERE id = ?');
    $stmt->execute([$_SESSION['usuario_id']]);
    $usuario = $stmt->fetch();

    if (!$usuario || !$usuario['activo']) {
        cerrarSesion();
        return $cache = null;
    }

    unset($usuario['activo']);
    $usuario['id'] = (int) $usuario['id'];
    return $cache = $usuario;
}

function requerirLogin(): array
{
    $usuario = usuarioActual();
    if (!$usuario) {
        responder(false, 'Tenés que iniciar sesión.', [], 401);
    }
    return $usuario;
}

function requerirRol(string ...$roles): array
{
    $usuario = requerirLogin();
    if (!in_array($usuario['rol'], $roles, true)) {
        responder(false, 'No tenés permiso para hacer esto.', [], 403);
    }
    return $usuario;
}

function requerirMetodo(string ...$metodos): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $metodos, true)) {
        responder(false, 'Método no permitido.', [], 405);
    }
}
