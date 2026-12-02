<?php
// Crea el primer administrador desde la terminal: php crear_admin.php RPE "NOMBRE COMPLETO" CONTRASEÑA
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo se puede ejecutar desde la terminal.');
}
if ($argc !== 4) {
    fwrite(STDERR, "Uso: php crear_admin.php RPE \"NOMBRE COMPLETO\" CONTRASEÑA\n");
    exit(1);
}

require_once __DIR__ . '/config/base_datos.php';
require_once __DIR__ . '/includes/nombres.php';
require_once __DIR__ . '/includes/usuarios.php';

[, $rpe, $nombre, $contrasena] = $argv;
$rpe = strtoupper(trim($rpe));

try {
    if (!rpe_valido($rpe)) {
        throw new InvalidArgumentException('El RPE debe tener 5 caracteres (letras o números).');
    }
    $nombre = normalizar_nombre($nombre);
    if (($error = error_contrasena($contrasena, $contrasena)) !== null) {
        throw new InvalidArgumentException($error);
    }

    $pdo = obtener_conexion();
    $stmt = $pdo->prepare("INSERT INTO usuarios (rpe, nombre, contrasena_hash, rol) VALUES (:rpe, :nombre, :hash, 'ADMINISTRADOR')");
    $stmt->execute(['rpe' => $rpe, 'nombre' => $nombre, 'hash' => password_hash($contrasena, PASSWORD_DEFAULT)]);
    echo "Administrador $rpe creado. Ya puedes iniciar sesión y crear más usuarios desde el sistema.\n";
} catch (PDOException $e) {
    fwrite(STDERR, ((string) $e->getCode() === '23505' ? "Ya existe un usuario con el RPE $rpe.\n" : 'Error: ' . $e->getMessage() . "\n"));
    exit(1);
} catch (InvalidArgumentException | RuntimeException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
