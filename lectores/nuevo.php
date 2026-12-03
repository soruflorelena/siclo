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

try {
    $stmtCentros = $pdo->query("SELECT id, nombre FROM centros_trabajo WHERE activo = true ORDER BY nombre");
    $centros = $stmtCentros->fetchAll();
} catch (PDOException $e) {
    $error = "Error al cargar centros: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $numero_serie = strtoupper(trim($_POST['numero_serie']));
    $centro_trabajo_id = $_POST['centro_trabajo_id'];
    $rpe_asociado = trim($_POST['rpe_asociado']);
    $tipo_conector = $_POST['tipo_conector'];
    $numero_etiqueta = strtoupper(trim($_POST['numero_etiqueta']));
    $marca = trim($_POST['marca']);

    if (empty($numero_serie) || empty($centro_trabajo_id) || empty($tipo_conector)) {
        $error = 'Por favor, llena los campos obligatorios.';
    } elseif ($numero_etiqueta !== '' && etiqueta_en_uso($pdo, $numero_etiqueta)) {
        $error = "La etiqueta $numero_etiqueta ya pertenece a otro equipo.";
    } else {
        try {
            $pdo->beginTransaction();
            $sql = "INSERT INTO lectores (numero_serie, foto_url, centro_trabajo_id, rpe_asociado, tipo_conector, numero_etiqueta, marca) 
                    VALUES (:numero_serie, :foto_url, :centro_trabajo_id, :rpe_asociado, :tipo_conector, :numero_etiqueta, :marca) RETURNING id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'numero_serie' => $numero_serie,
                'foto_url' => empty($foto_url) ? null : $foto_url,
                'centro_trabajo_id' => $centro_trabajo_id,
                'rpe_asociado' => empty($rpe_asociado) ? null : $rpe_asociado,
                'tipo_conector' => $tipo_conector,
                'numero_etiqueta' => empty($numero_etiqueta) ? null : $numero_etiqueta,
                'marca' => empty($marca) ? null : $marca
            ]);
            registrar_asignacion($pdo, (int) $stmt->fetchColumn(), (int) $centro_trabajo_id, $rpe_asociado, (int) $_SESSION['usuario_id']);
            $pdo->commit();
            $mensaje = 'Lector óptico registrado exitosamente.';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = ((string) $e->getCode() === '23505')
                ? 'Ya existe un equipo con esa serie o etiqueta.'
                : 'Error al registrar: ' . $e->getMessage();
        }
    }
}

$titulo_pagina = 'Alta de Lector - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    
    <h2>Alta de Lector Óptico</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="nuevo.php">
        <div class="campo">
            <label for="numero_serie">Número de Serie *</label>
            <input type="text" id="numero_serie" name="numero_serie" 
                   value="<?php echo htmlspecialchars($lector['numero_serie'] ?? ''); ?>"  
                   style="text-transform: uppercase;" 
                   onkeyup="this.value = this.value.toUpperCase();" 
                   required>
        </div>
        <div class="campo">
            <label for="marca">Marca del equipo *</label>
            <select id="marca" name="marca" onchange="mostrarCajaOtraMarca(this.value)">
                <option value="Jeda TTR">Jeda TTR</option>
                <option value="Microtex/Electronics">Microtex/Electronics</option>
                <option value="Davad">Davad</option>
                <option value="Intelliprobe">Intelliprobe</option>
                <option value="Otro">Otro (Especificar)</option>
            </select>
        </div>

        <div class="campo" id="div_otra_marca" style="display: none;">
            <label for="otra_marca">Especifique la marca *</label>
            <input type="text" id="otra_marca" name="otra_marca" placeholder="Escriba el nombre de la marca">
        </div>

        <script>
        function mostrarCajaOtraMarca(valorSeleccionado) {
            var divOculto = document.getElementById('div_otra_marca');
            var inputOtra = document.getElementById('otra_marca');
            if (valorSeleccionado === 'Otro') {
                divOculto.style.display = 'block';
                inputOtra.required = true;
            } else {
                divOculto.style.display = 'none';
                inputOtra.required = false;
                inputOtra.value = '';
            }
        }
        </script>
        <div class="campo">
            <label for="tipo_conector">Tipo de Conector *</label>
            <select id="tipo_conector" name="tipo_conector" required>
                <option value="">-- Seleccione --</option>
                <option value="USB">USB</option>
                <option value="DB17">DB17</option>
            </select>
        </div>
        <div class="campo">
            <label for="centro_trabajo_id">Centro de Trabajo *</label>
            <select id="centro_trabajo_id" name="centro_trabajo_id" required>
                <option value="">-- Seleccione --</option>
                <?php foreach ($centros as $centro): ?>
                    <option value="<?php echo $centro['id']; ?>"><?php echo htmlspecialchars($centro['nombre']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="rpe_asociado">RPE del Trabajador Asociado</label>
            <input type="text" id="rpe_asociado" name="rpe_asociado" 
                   value="<?php echo htmlspecialchars($lector['rpe_asociado'] ?? ''); ?>" 
                   maxlength="5" minlength="5" 
                   pattern="^[A-Za-z0-9]{5}$" 
                   style="text-transform: uppercase;" 
                   onkeyup="this.value = this.value.toUpperCase();" 
                   required>
        </div>
        <div class="campo">
            <label for="numero_etiqueta">Número de Etiqueta / Inventario</label>
            <input type="text" id="numero_etiqueta" name="numero_etiqueta">
        </div>
        <button type="submit">Guardar Lector</button>
    </form>
</div>

<?php require_once '../includes/pie.php'; ?>