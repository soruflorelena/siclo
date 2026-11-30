<?php
/** Indica si una etiqueta de inventario ya pertenece a otro equipo. */
function etiqueta_en_uso(PDO $pdo, string $etiqueta, ?int $excluir_lector_id = null): bool
{
    $stmt = $pdo->prepare("SELECT 1 FROM lectores WHERE numero_etiqueta = :etiqueta AND id <> :id LIMIT 1");
    $stmt->execute(['etiqueta' => $etiqueta, 'id' => $excluir_lector_id ?? 0]);
    return (bool) $stmt->fetchColumn();
}
