<?php
// =====================================================================
//  Subida y borrado de imágenes de las cartas de tragos
//
//  Las imágenes se guardan en uploads/tragos con un nombre al azar.
//  El tipo se detecta por el contenido real del archivo (finfo), nunca
//  por la extensión que manda el navegador.
// =====================================================================

const IMAGEN_TAMANIO_MAXIMO = 5 * 1024 * 1024; // 5 MB

const IMAGEN_TIPOS_PERMITIDOS = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Guarda una imagen subida y devuelve su ruta relativa ("uploads/...").
// Si no se subió ningún archivo devuelve null. Si hay un error tira
// RuntimeException con un mensaje listo para mostrar al usuario.
function guardarImagenCarta(array $archivo): ?string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $mensaje = in_array($archivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'La imagen es demasiado grande (máximo 5 MB).'
            : 'No se pudo subir la imagen.';
        throw new RuntimeException($mensaje);
    }
    if (($archivo['size'] ?? 0) > IMAGEN_TAMANIO_MAXIMO) {
        throw new RuntimeException('La imagen es demasiado grande (máximo 5 MB).');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset(IMAGEN_TIPOS_PERMITIDOS[$mime])) {
        throw new RuntimeException('La imagen debe ser JPG, PNG o WEBP.');
    }

    $extension = IMAGEN_TIPOS_PERMITIDOS[$mime];
    $nombreArchivo = bin2hex(random_bytes(16)) . '.' . $extension;
    $rutaRelativa = "uploads/tragos/$nombreArchivo";
    $rutaDestino = dirname(__DIR__) . '/' . $rutaRelativa;

    if (!is_dir(dirname($rutaDestino)) && !mkdir(dirname($rutaDestino), 0755, true)) {
        throw new RuntimeException('No se pudo preparar la carpeta de imágenes.');
    }
    if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        throw new RuntimeException('No se pudo guardar la imagen.');
    }

    return $rutaRelativa;
}

// Borra una imagen subida (solo si está dentro de uploads/).
function borrarImagenCarta(?string $ruta): void
{
    if (!$ruta || !str_starts_with($ruta, 'uploads/')) {
        return;
    }
    $base = realpath(dirname(__DIR__) . '/uploads');
    $completa = realpath(dirname(__DIR__) . '/' . $ruta);
    if ($base !== false && $completa !== false
        && str_starts_with($completa, $base . DIRECTORY_SEPARATOR)
        && is_file($completa)) {
        @unlink($completa);
    }
}
