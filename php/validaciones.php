<?php
// =====================================================================
//  Validaciones compartidas de seguridad
//
//  - Filtro de malas palabras (usuarios, comentarios, cartas, etc.)
//  - Validación de correos contra la tabla dominios_permitidos
//
//  Las listas se administran desde el Panel Admin > Seguridad.
//  Este archivo no abre sesión ni responde: solo devuelve datos o
//  mensajes de error para que cada endpoint decida qué hacer.
// =====================================================================

// Deja un texto en una forma comparable: minúsculas, sin acentos, sin
// signos y con los reemplazos típicos que se usan para disfrazar palabras
// (4 = a, 3 = e, 0 = o, $ = s, etc.).
function normalizarTexto(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');

    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        if ($ascii !== false) {
            $texto = $ascii;
        }
    }

    $texto = mb_strtolower($texto, 'UTF-8');
    $texto = strtr($texto, [
        '4' => 'a', '@' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'å' => 'a',
        '3' => 'e', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        '1' => 'i', '!' => 'i', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        '0' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
        '5' => 's', '$' => 's', '7' => 't', '8' => 'b', '9' => 'g', '2' => 'z', '€' => 'e',
        'ñ' => 'n', 'ç' => 'c', 'ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
    ]);

    // Todo lo que no sea letra o número pasa a ser un espacio.
    $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '';
    $texto = preg_replace('/\s+/', ' ', $texto) ?? '';

    return trim($texto);
}

// Devuelve la lista de palabras prohibidas (una sola consulta por request).
function palabrasProhibidas(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = $pdo->query('SELECT palabra FROM palabras_prohibidas ORDER BY palabra')
                     ->fetchAll(PDO::FETCH_COLUMN);
    }
    return $cache;
}

// Arma un patrón que tolera letras repetidas y espacios entre ellas:
// "boludooo", "b o l u d o" y "b0lud0" caen todos en la misma regla.
// Los límites evitan falsos positivos dentro de palabras normales
// (por ejemplo "disputa" no debería coincidir con "puta").
function patronPalabraProhibida(string $palabra): string
{
    $partes = [];
    foreach (preg_split('/\s+/', $palabra, -1, PREG_SPLIT_NO_EMPTY) as $bloque) {
        $letras = preg_split('//u', $bloque, -1, PREG_SPLIT_NO_EMPTY);
        $partes[] = implode('\s*', array_map(
            fn(string $letra): string => preg_quote($letra, '/') . '+',
            $letras
        ));
    }
    if (!$partes) {
        return '';
    }
    return '/(?<![a-z0-9])' . implode('\s*', $partes) . '(?![a-z0-9])/';
}

// Devuelve la palabra prohibida encontrada, o null si el texto está limpio.
function contienePalabraProhibida(PDO $pdo, string $texto): ?string
{
    $normalizado = normalizarTexto($texto);
    if ($normalizado === '') {
        return null;
    }

    foreach (palabrasProhibidas($pdo) as $palabra) {
        $normalizada = normalizarTexto($palabra);
        $patron = patronPalabraProhibida($normalizada);
        if ($patron !== '' && preg_match($patron, $normalizado)) {
            return $palabra;
        }
    }
    return null;
}

// Valida un texto libre y devuelve el mensaje de error (o null si está bien).
function validarTextoSeguro(PDO $pdo, string $texto, string $campo): ?string
{
    if (contienePalabraProhibida($pdo, $texto) !== null) {
        return "El campo $campo contiene una palabra no permitida.";
    }
    return null;
}

// Lista de dominios habilitados (en minúsculas).
function dominiosPermitidos(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = $pdo->query('SELECT LOWER(dominio) FROM dominios_permitidos ORDER BY dominio')
                     ->fetchAll(PDO::FETCH_COLUMN);
    }
    return $cache;
}

// Valida el formato de un dominio (ej: gmail.com, escuela.edu.ar).
function dominioValido(string $dominio): bool
{
    return (bool) preg_match(
        '/^(?=.{3,100}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
        strtolower(trim($dominio))
    );
}

// Valida un correo: formato + dominio permitido + filtro de palabras.
// Devuelve el mensaje de error, o null si el correo es aceptable.
function validarEmailPermitido(PDO $pdo, string $email): ?string
{
    $email = mb_strtolower(trim($email));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'El correo no es válido.';
    }

    $arroba = strrchr($email, '@');
    $dominio = $arroba !== false ? substr($arroba, 1) : '';
    $local   = $arroba !== false ? substr($email, 0, -strlen($arroba)) : $email;

    if (contienePalabraProhibida($pdo, $local) !== null) {
        return 'El correo contiene una palabra no permitida.';
    }

    $permitidos = dominiosPermitidos($pdo);
    if (!$permitidos) {
        return 'No hay dominios de correo habilitados. Contactá al administrador.';
    }
    if (!in_array($dominio, $permitidos, true)) {
        $ejemplos = implode(', ', array_slice($permitidos, 0, 4));
        return "El correo debe ser de un dominio permitido ($ejemplos).";
    }

    return null;
}

// Valida el nombre de usuario: largo, caracteres permitidos y palabras.
function validarNombreUsuario(PDO $pdo, string $username): ?string
{
    $largo = mb_strlen($username, 'UTF-8');
    if ($largo < 3 || $largo > 50) {
        return 'El nombre de usuario debe tener entre 3 y 50 caracteres.';
    }
    if (!preg_match('/^[\p{L}\p{N}._-]+$/u', $username)) {
        return 'El nombre de usuario solo puede tener letras, números, puntos, guiones y guiones bajos.';
    }
    if (contienePalabraProhibida($pdo, $username) !== null) {
        return 'El nombre de usuario contiene una palabra no permitida.';
    }
    return null;
}

// Valida nombres y apellidos de personas.
function validarNombrePersona(PDO $pdo, string $nombre, string $campo): ?string
{
    $largo = mb_strlen($nombre, 'UTF-8');
    if ($largo < 2 || $largo > 60) {
        return "El campo $campo debe tener entre 2 y 60 caracteres.";
    }
    if (!preg_match('/^[\p{L} .\'-]+$/u', $nombre)) {
        return "El campo $campo solo puede tener letras, espacios, puntos, apóstrofes y guiones.";
    }
    if (contienePalabraProhibida($pdo, $nombre) !== null) {
        return "El campo $campo contiene una palabra no permitida.";
    }
    return null;
}
