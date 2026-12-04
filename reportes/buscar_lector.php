<?php
// Busca un equipo por serie o etiqueta y responde en JSON.
require_once __DIR__ . '/../includes/sesion.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(403);
    echo json_encode(['encontrado' => false]);
    exit;
}

require_once '../config/base_datos.php';
$pdo = obtener_conexion();

$serie = strtoupper(trim($_GET['serie'] ?? ''));
$etiqueta = strtoupper(trim($_GET['etiqueta'] ?? ''));
$lector = false;

if ($serie !== '' || $etiqueta !== '') {
    $campo = $serie !== '' ? 'UPPER(l.numero_serie)' : 'UPPER(l.numero_etiqueta)';
    $stmt = $pdo->prepare("SELECT l.numero_serie, l.numero_etiqueta, l.marca, l.tipo_conector, l.estado,
                                  l.centro_trabajo_id, c.nombre AS centro
                             FROM lectores l
                             JOIN centros_trabajo c ON c.id = l.centro_trabajo_id
                            WHERE $campo = :valor
                            LIMIT 1");
    $stmt->execute(['valor' => $serie !== '' ? $serie : $etiqueta]);
    $lector = $stmt->fetch();
}

echo json_encode($lector ? ['encontrado' => true] + $lector : ['encontrado' => false], JSON_UNESCAPED_UNICODE);
