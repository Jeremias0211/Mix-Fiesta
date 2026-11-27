<?php
// =====================================================================
//  Conexión a la base de datos mix_fiesta (XAMPP)
//  Uso en otro archivo:  require __DIR__ . '/conexion.php';  -> $pdo
// =====================================================================

$DB_HOST = 'localhost';
$DB_NAME = 'mix_fiesta';
$DB_USER = 'root';   // usuario por defecto de XAMPP
$DB_PASS = '';       // XAMPP viene sin contraseña para root

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // los errores tiran excepción
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // filas como array asociativo
            PDO::ATTR_EMULATE_PREPARES   => false,                  // consultas preparadas reales
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'mensaje' => 'No se pudo conectar a la base de datos.']);
    exit;
}

// Si algo falla sin que lo atrapemos, respondemos JSON (no una página de error
// de PHP) y el detalle queda solo en el log de Apache, no se le muestra al usuario
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e): void {
    error_log('[Mix Fiesta] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'mensaje' => 'Ocurrió un error en el servidor. Probá de nuevo.']);
});

// Devuelve una respuesta JSON y corta la ejecución
function responder(bool $ok, string $mensaje, array $extra = [], int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => $ok, 'mensaje' => $mensaje], $extra));
    exit;
}

// ---------------------------------------------------------------------
//  Lectura de datos que llegan del formulario (POST) o de la URL (GET)
// ---------------------------------------------------------------------

// Texto sin espacios de más. Busca primero en POST y después en GET.
function texto(string $campo, int $maximo = 255): string
{
    $valor = $_POST[$campo] ?? $_GET[$campo] ?? '';
    if (!is_string($valor)) {
        return '';
    }
    return mb_substr(trim($valor), 0, $maximo);
}

// Número entero, o null si no vino o no es un número
function entero(string $campo): ?int
{
    $valor = $_POST[$campo] ?? $_GET[$campo] ?? null;
    if ($valor === null || $valor === '' || filter_var($valor, FILTER_VALIDATE_INT) === false) {
        return null;
    }
    return (int) $valor;
}

// Número con decimales, o null
function decimal(string $campo): ?float
{
    $valor = $_POST[$campo] ?? $_GET[$campo] ?? null;
    if ($valor === null || $valor === '' || !is_numeric($valor)) {
        return null;
    }
    return (float) $valor;
}

// Lista de enteros (ej: bartenders[]=1&bartenders[]=3)
function listaEnteros(string $campo): array
{
    $valores = $_POST[$campo] ?? $_GET[$campo] ?? [];
    if (!is_array($valores)) {
        $valores = [$valores];
    }
    $ids = [];
    foreach ($valores as $v) {
        if (filter_var($v, FILTER_VALIDATE_INT) !== false && (int) $v > 0) {
            $ids[] = (int) $v;
        }
    }
    return array_values(array_unique($ids));
}

// true si la fecha existe y tiene formato AAAA-MM-DD
function fechaValida(string $fecha): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    return $d && $d->format('Y-m-d') === $fecha;
}

// true si el valor está dentro de la lista permitida
function enLista(string $valor, array $permitidos): bool
{
    return in_array($valor, $permitidos, true);
}
