<?php
// Roles y validaciones de usuarios.
function roles_usuario(): array
{
    return [
        'USUARIO'       => 'Usuario',
        'TECNICO'       => 'Técnico',
        'ADMINISTRADOR' => 'Administrador',
    ];
}

function rpe_valido(string $rpe): bool
{
    return (bool) preg_match('/^[A-Z0-9]{5}$/', $rpe);
}

function error_contrasena(string $contrasena, string $confirmacion): ?string
{
    if (strlen($contrasena) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }
    if ($contrasena !== $confirmacion) {
        return 'La contraseña y su confirmación no coinciden.';
    }
    return null;
}

/** Administradores activos distintos al usuario indicado; evita dejar el sistema sin administrador. */
function otros_administradores_activos(PDO $pdo, int $excluir_id): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE rol = 'ADMINISTRADOR' AND activo = TRUE AND id <> :id");
    $stmt->execute(['id' => $excluir_id]);
    return (int) $stmt->fetchColumn();
}
