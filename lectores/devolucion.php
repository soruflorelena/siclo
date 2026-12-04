<?php
// Devolución del equipo reparado.
require_once __DIR__ . '/../includes/sesion.php';
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || !in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true)) {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lector_id = $_POST['lector_id'] ?? '';
    $rpe_receptor = trim($_POST['rpe_receptor'] ?? '');
    $detalles = trim($_POST['detalles'] ?? '');
    $usuario_id = $_SESSION['usuario_id'];

    if (empty($lector_id) || empty($rpe_receptor)) {
        $error = "Por favor selecciona un equipo e ingresa el RPE de quien lo recibe.";
    } else {
        try {
            $pdo->beginTransaction();

            $sqlUpdate = "UPDATE lectores SET estado = 'ACTIVO' WHERE id = :id";
            $stmtUpdate = $pdo->prepare($sqlUpdate);
            $stmtUpdate->execute(['id' => $lector_id]);

            $stmtReporte = $pdo->prepare("UPDATE reportes_falla
                                             SET devolucion_fecha = CURRENT_TIMESTAMP,
                                                 devolucion_rpe_recibe = :rpe_recibe,
                                                 devolucion_usuario_id = :usuario_id,
                                                 devolucion_detalles = :detalles
                                           WHERE id = (SELECT x.id FROM reportes_falla x
                                                        WHERE x.lector_id = :lector_id
                                                          AND x.recepcion_fecha IS NOT NULL AND x.devolucion_fecha IS NULL
                                                        ORDER BY x.creado_en DESC, x.id DESC LIMIT 1)");
            $stmtReporte->execute([
                'rpe_recibe' => $rpe_receptor,
                'usuario_id' => $usuario_id,
                'detalles'   => $detalles !== '' ? $detalles : null,
                'lector_id'  => $lector_id
            ]);

            $descripcion = "Equipo devuelto a operación. Entregado a RPE: $rpe_receptor. Detalles: " . ($detalles ?: 'Sin detalles adicionales');
            $sqlHistorial = "INSERT INTO historial (lector_id, accion, descripcion, usuario_id) 
                             VALUES (:lector_id, 'DEVOLUCION_EQUIPO', :descripcion, :usuario_id)";
            $stmtHistorial = $pdo->prepare($sqlHistorial);
            $stmtHistorial->execute([
                'lector_id' => $lector_id,
                'descripcion' => $descripcion,
                'usuario_id' => $usuario_id
            ]);

            $pdo->commit();
            $mensaje = "El equipo ha sido devuelto a operación exitosamente y vuelve a estar ACTIVO.";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Error al devolver el equipo: " . $e->getMessage();
        }
    }
}

try {
    $stmtRevision = $pdo->query("SELECT id, numero_serie FROM lectores WHERE estado = 'REPARADO' ORDER BY numero_serie ASC");
    $en_revision = $stmtRevision->fetchAll();
} catch (PDOException $e) {
    $error = "Error al cargar equipos: " . $e->getMessage();
}

$titulo_pagina = 'Devolución de Equipos - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Devolución de Equipos</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <?php if (count($en_revision) > 0): ?>
        <form method="POST" action="devolucion.php" onsubmit="return confirm('¿Confirmas que el equipo fue reparado y se entrega correctamente?');">
            <div class="campo">
                <label for="lector_id">Equipos Reparados *</label>
                <select id="lector_id" name="lector_id" required>
                    <option value="">-- Seleccione el equipo a devolver --</option>
                    <?php foreach ($en_revision as $equipo): ?>
                        <option value="<?php echo $equipo['id']; ?>">
                            Serie: <?php echo htmlspecialchars($equipo['numero_serie']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="campo">
                <label for="rpe_receptor">RPE de quien recibe el equipo *</label>
                <input type="text" id="rpe_receptor" name="rpe_receptor" 
                       maxlength="5" minlength="5" 
                       pattern="^[A-Za-z0-9]{5}$" 
                       style="text-transform: uppercase;" 
                       onkeyup="this.value = this.value.toUpperCase();">
            </div>

            <div class="campo">
                <label for="detalles">Actividades Realizadas</label>
                <textarea id="detalles" name="detalles" placeholder="Ej: Se cambió el cable USB, se limpió el lente, etc."></textarea>
            </div>

            <button type="submit" style="background-color: #388e3c;">Confirmar Entrega</button>
        </form>
    <?php else: ?>
        <p style="padding: 15px; background-color: #e0f7fa; border-radius: 4px; color: #006064;">
            No hay equipos reparados pendientes de devolución. La reparación se registra primero en "Registrar Reparación".
        </p>
    <?php endif; ?>
</div>

<?php require_once '../includes/pie.php'; ?>