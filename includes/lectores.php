<?php
/** Indica si una etiqueta de inventario ya pertenece a otro equipo. */
function etiqueta_en_uso(PDO $pdo, string $etiqueta, ?int $excluir_lector_id = null): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM lectores WHERE numero_etiqueta = :etiqueta AND id <> :id LIMIT 1");
    $stmt->execute(['etiqueta' => $etiqueta, 'id' => $excluir_lector_id ?? 0]);
    return (bool) $stmt->fetchColumn();
}

/** Cierra la asignación vigente del equipo (si existe) y abre una nueva con el centro y responsable indicados. */
function registrar_asignacion(PDO $pdo, int $lector_id, int $centro_id, ?string $rpe, ?int $usuario_id): void
{
    $cierra = $pdo->prepare("UPDATE asignaciones SET hasta = CURRENT_TIMESTAMP WHERE lector_id = :lector_id AND hasta IS NULL");
    $cierra->execute(['lector_id' => $lector_id]);

    $abre = $pdo->prepare("INSERT INTO asignaciones (lector_id, centro_trabajo_id, rpe_asociado, usuario_id)
                           VALUES (:lector_id, :centro_id, :rpe, :usuario_id)");
    $abre->execute([
        'lector_id'  => $lector_id,
        'centro_id'  => $centro_id,
        'rpe'        => $rpe !== null && $rpe !== '' ? $rpe : null,
        'usuario_id' => $usuario_id
    ]);
}
