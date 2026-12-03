<?php
session_start();

if (!isset($_SESSION['usuario_id']) || !in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true)) {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/estado.php';
$pdo = obtener_conexion();

$lector_id = $_GET['id'] ?? '';

if (empty($lector_id)) {
    die("No se especificó un lector válido.");
}

try {
    $stmtLector = $pdo->prepare("SELECT numero_serie, estado FROM lectores WHERE id = :id");
    $stmtLector->execute(['id' => $lector_id]);
    $lector = $stmtLector->fetch();

    if (!$lector) {
        die("El lector no existe en la base de datos.");
    }

    $sqlHistorial = "SELECT h.accion, h.descripcion, h.creado_en, u.rpe AS usuario 
                     FROM historial h 
                     JOIN usuarios u ON h.usuario_id = u.id 
                     WHERE h.lector_id = :lector_id 
                     ORDER BY h.creado_en DESC";
    
    $stmtHistorial = $pdo->prepare($sqlHistorial);
    $stmtHistorial->execute(['lector_id' => $lector_id]);
    $movimientos = $stmtHistorial->fetchAll();

    $stmtAsignaciones = $pdo->prepare("SELECT a.desde, a.hasta, c.nombre AS centro, a.rpe_asociado,
                                              uu.nombre AS nombre_responsable, ur.rpe AS registro
                                         FROM asignaciones a
                                         JOIN centros_trabajo c ON c.id = a.centro_trabajo_id
                                         LEFT JOIN usuarios uu ON uu.rpe = a.rpe_asociado
                                         LEFT JOIN usuarios ur ON ur.id = a.usuario_id
                                        WHERE a.lector_id = :lector_id
                                        ORDER BY a.desde DESC, a.id DESC");
    $stmtAsignaciones->execute(['lector_id' => $lector_id]);
    $asignaciones = $stmtAsignaciones->fetchAll();

} catch (PDOException $e) {
    die("Error en la base de datos: " . $e->getMessage());
}

$titulo_pagina = 'Historial de Lector - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 800px; margin: 0 auto;">
    <a href="../lectores/listado.php" class="boton-volver">← Volver al Inventario</a>
    
    <div style="background-color: #455a64; color: white; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
        <h2 style="margin: 0; color: white;">Historial del Equipo: <?php echo htmlspecialchars($lector['numero_serie']); ?></h2>
        <p style="margin: 5px 0 0 0;">Estado Actual: <strong><?php echo htmlspecialchars(ucwords(strtolower(str_replace('_', ' ', $lector['estado'])))); ?></strong></p>
    </div>

    <h3 style="color: #1a237e;">Asignaciones del equipo</h3>
    <table style="margin-bottom: 24px;">
        <thead>
            <tr>
                <th>Centro de trabajo</th>
                <th>Responsable (RPE)</th>
                <th>Desde</th>
                <th>Hasta</th>
                <th>Registró</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($asignaciones) > 0): ?>
                <?php foreach ($asignaciones as $asig): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($asig['centro']); ?></td>
                        <td>
                            <?php if (!empty($asig['rpe_asociado'])): ?>
                                <?php echo htmlspecialchars($asig['rpe_asociado']); ?>
                                <?php if (!empty($asig['nombre_responsable'])): ?><br><small><?php echo htmlspecialchars($asig['nombre_responsable']); ?></small><?php endif; ?>
                            <?php else: ?>
                                Sin responsable
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap;"><?php echo date('d/m/Y H:i', strtotime($asig['desde'])); ?></td>
                        <td style="white-space: nowrap;"><?php echo $asig['hasta'] ? date('d/m/Y H:i', strtotime($asig['hasta'])) : '<strong>Vigente</strong>'; ?></td>
                        <td><?php echo htmlspecialchars($asig['registro'] ?? 'Sistema'); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5" style="text-align: center;">Sin asignaciones registradas.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <h3 style="color: #1a237e;">Movimientos del equipo</h3>
    <table>
        <thead>
            <tr>
                <th>Fecha y Hora</th>
                <th>Acción Realizada</th>
                <th>Descripción / Detalles</th>
                <th>Usuario responsable</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($movimientos) > 0): ?>
                <?php foreach ($movimientos as $mov): ?>
                    <tr>
                        <td><?php echo htmlspecialchars(date('d/m/Y H:i:s', strtotime($mov['creado_en']))); ?></td>
                        <td style="white-space: nowrap; vertical-align: top;">
                            <span class="etiqueta-accion"><?php echo htmlspecialchars(formato_accion($mov['accion'])); ?></span>
                        </td>
                        <td>
                            <?php echo htmlspecialchars($mov['descripcion']); ?>
                            
                            <?php if ($mov['accion'] === 'REPORTE_FALLA'): ?>
                                <?php 
                                    // Folio del reporte extraído de la descripción
                                    preg_match('/R-\d+/', $mov['descripcion'], $matches);
                                    $folioEncontrado = $matches[0] ?? '';
                                ?>
                                <?php if (!empty($folioEncontrado)): ?>
                                    <br><a href="../reportes/detalle.php?folio=<?php echo urlencode($folioEncontrado); ?>" style="color: #0288d1; font-weight: bold; font-size: 0.9em; text-decoration: none;">🔍 Ver reporte completo</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($mov['usuario']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align: center; padding: 20px;">Este equipo aún no tiene movimientos registrados.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/pie.php'; ?>