<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || $_SESSION['rol'] !== 'ADMINISTRADOR') {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/lectores.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';

$lector_id = $_GET['id'] ?? $_POST['id'] ?? '';

if (empty($lector_id)) {
    die("No se especificó un lector válido.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nuevo_rpe = trim($_POST['rpe_asociado'] ?? '');
    $nuevo_centro_id = $_POST['centro_trabajo_id'] ?? '';
    $nueva_etiqueta = strtoupper(trim($_POST['numero_etiqueta'] ?? ''));
    $usuario_id = $_SESSION['usuario_id'];

    if (empty($nuevo_rpe) || empty($nuevo_centro_id)) {
        $error = "El RPE y el Centro de Trabajo son obligatorios.";
    } elseif ($nueva_etiqueta !== '' && etiqueta_en_uso($pdo, $nueva_etiqueta, (int) $lector_id)) {
        $error = "La etiqueta $nueva_etiqueta ya pertenece a otro equipo.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmtLectorAnt = $pdo->prepare("SELECT rpe_asociado, centro_trabajo_id, numero_serie FROM lectores WHERE id = :id");
            $stmtLectorAnt->execute(['id' => $lector_id]);
            $lectorAnterior = $stmtLectorAnt->fetch();

            $sqlUpd = "UPDATE lectores 
                       SET rpe_asociado = :rpe, centro_trabajo_id = :centro, numero_etiqueta = :etiqueta 
                       WHERE id = :id";
            $stmtUpd = $pdo->prepare($sqlUpd);
            $stmtUpd->execute([
                'rpe' => $nuevo_rpe,
                'centro' => $nuevo_centro_id,
                'etiqueta' => $nueva_etiqueta === '' ? null : $nueva_etiqueta,
                'id' => $lector_id
            ]);

            if ((int) $lectorAnterior['centro_trabajo_id'] !== (int) $nuevo_centro_id
                || (string) $lectorAnterior['rpe_asociado'] !== $nuevo_rpe) {
                registrar_asignacion($pdo, (int) $lector_id, (int) $nuevo_centro_id, $nuevo_rpe, (int) $usuario_id);
            }

            $stmtNombreCentro = $pdo->prepare("SELECT nombre FROM centros_trabajo WHERE id = :id");
            $stmtNombreCentro->execute(['id' => $lectorAnterior['centro_trabajo_id']]);
            $centro_anterior = $stmtNombreCentro->fetchColumn() ?: 'N/D';
            $stmtNombreCentro->execute(['id' => $nuevo_centro_id]);
            $centro_nuevo = $stmtNombreCentro->fetchColumn() ?: 'N/D';
            $texto_centro = ((int) $lectorAnterior['centro_trabajo_id'] === (int) $nuevo_centro_id)
                ? "Centro de trabajo sin cambios: $centro_nuevo."
                : "Cambio de centro de trabajo: de $centro_anterior a $centro_nuevo.";

            $descripcion = "Datos actualizados. Nuevo responsable (RPE): $nuevo_rpe. (RPE anterior: " . $lectorAnterior['rpe_asociado'] . "). " . $texto_centro;
            $sqlHist = "INSERT INTO historial (lector_id, accion, descripcion, usuario_id) 
                        VALUES (:lector_id, 'EDICION_EQUIPO', :descripcion, :usuario_id)";
            $stmtHist = $pdo->prepare($sqlHist);
            $stmtHist->execute([
                'lector_id' => $lector_id,
                'descripcion' => $descripcion,
                'usuario_id' => $usuario_id
            ]);

            $pdo->commit();
            $mensaje = "El equipo " . $lectorAnterior['numero_serie'] . " ha sido actualizado correctamente.";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Error al actualizar: " . $e->getMessage();
        }
    }
}

try {
    $stmtLector = $pdo->prepare("SELECT * FROM lectores WHERE id = :id");
    $stmtLector->execute(['id' => $lector_id]);
    $lector = $stmtLector->fetch();

    if (!$lector) {
        die("Lector no encontrado.");
    }

    $stmtCentros = $pdo->query("SELECT id, nombre FROM centros_trabajo WHERE activo = true ORDER BY nombre");
    $centros = $stmtCentros->fetchAll();
} catch (PDOException $e) {
    die("Error de base de datos: " . $e->getMessage());
}

$titulo_pagina = 'Editar Lector - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="listado.php" class="boton-volver">← Volver al Inventario</a>
    <h2>Editar Datos del Equipo: <?php echo htmlspecialchars($lector['numero_serie']); ?></h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9; border-radius: 4px;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee; border-radius: 4px;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="editar.php?id=<?php echo htmlspecialchars($lector_id); ?>" onsubmit="return confirm('¿Confirmas los cambios para este equipo?');">
        <input type="hidden" name="id" value="<?php echo htmlspecialchars($lector_id); ?>">

        <!-- La serie identifica al equipo y no se edita -->
        <div class="campo">
            <label>Número de Serie (Solo lectura)</label>
            <input type="text" value="<?php echo htmlspecialchars($lector['numero_serie']); ?>" disabled style="background-color: #eee;">
        </div>

        <div class="campo">
            <label for="numero_etiqueta">Número de Etiqueta / Inventario</label>
            <input type="text" id="numero_etiqueta" name="numero_etiqueta" value="<?php echo htmlspecialchars($lector['numero_etiqueta'] ?? ''); ?>" autocapitalize="characters" oninput="var s = this.selectionStart, e = this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e);">
        </div>

        <div class="campo">
            <label for="rpe_asociado">RPE del Trabajador Responsable *</label>
            <input type="text" id="rpe_asociado" name="rpe_asociado" 
                   value="<?php echo htmlspecialchars($lector['rpe_asociado'] ?? ''); ?>" 
                   maxlength="5" minlength="5" 
                   pattern="^[A-Za-z0-9]{5}$" 
                   style="text-transform: uppercase;" 
                   onkeyup="this.value = this.value.toUpperCase();" 
                   required>
        </div>

        <div class="campo">
            <label for="centro_trabajo_id">Centro de Trabajo *</label>
            <select id="centro_trabajo_id" name="centro_trabajo_id" required>
                <option value="">-- Seleccione --</option>
                <?php foreach ($centros as $centro): ?>
                    <option value="<?php echo $centro['id']; ?>" <?php echo ($lector['centro_trabajo_id'] == $centro['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($centro['nombre']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" style="background-color: #0288d1; margin-top: 15px;">Guardar Cambios</button>
    </form>
</div>

<?php require_once '../includes/pie.php'; ?>