<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || !in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true)) {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/estado.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';
$unidades = unidades_material();
$tipos = tipos_material();

function leer_cantidad($valor): float
{
    return round((float) str_replace(',', '.', (string) $valor), 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $usuario_id = $_SESSION['usuario_id'];

    try {
        if ($accion === 'agregar') {
            $nombre = trim(preg_replace('/\s+/u', ' ', trim($_POST['nombre'] ?? '')) ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $tipo = $_POST['tipo'] ?? '';
            $unidad = $_POST['unidad'] ?? '';
            $existencia = leer_cantidad($_POST['existencia'] ?? 0);
            $minimo = leer_cantidad($_POST['minimo'] ?? 0);

            if ($nombre === '') {
                $error = 'Escribe el nombre del material.';
            } elseif (strlen($nombre) > 120) {
                $error = 'El nombre del material es demasiado largo (máximo 120 caracteres).';
            } elseif (!isset($tipos[$tipo])) {
                $error = 'Selecciona el tipo de material.';
            } elseif (!isset($unidades[$unidad])) {
                $error = 'Selecciona la unidad de medida del material.';
            } elseif ($existencia < 0 || $existencia > 99999 || (unidad_es_entera($unidad) && fmod($existencia, 1.0) !== 0.0)) {
                $error = 'La existencia inicial no es válida para esa unidad.';
            } elseif ($minimo < 0 || $minimo > 99999 || (unidad_es_entera($unidad) && fmod($minimo, 1.0) !== 0.0)) {
                $error = 'El mínimo no es válido para esa unidad.';
            } else {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO materiales (nombre, descripcion, tipo, unidad, existencia, minimo)
                                       VALUES (:nombre, :descripcion, :tipo, :unidad, :existencia, :minimo) RETURNING id");
                $stmt->execute([
                    'nombre'      => $nombre,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'tipo'        => $tipo,
                    'unidad'      => $unidad,
                    'existencia'  => $existencia,
                    'minimo'      => $minimo
                ]);
                $material_id = (int) $stmt->fetchColumn();
                if ($existencia > 0) {
                    $stmtMov = $pdo->prepare("INSERT INTO movimientos_materiales (material_id, tipo, cantidad, nota, usuario_id)
                                              VALUES (:material_id, 'ENTRADA', :cantidad, 'Existencia inicial', :usuario_id)");
                    $stmtMov->execute(['material_id' => $material_id, 'cantidad' => $existencia, 'usuario_id' => $usuario_id]);
                }
                $pdo->commit();
                $mensaje = 'Material agregado al catálogo.';
            }
        } elseif ($accion === 'estado') {
            $id = (int) ($_POST['id'] ?? 0);
            $activar = ($_POST['activo'] ?? '') === '1';
            if ($id > 0) {
                $stmt = $pdo->prepare($activar
                    ? "UPDATE materiales SET activo = TRUE WHERE id = :id"
                    : "UPDATE materiales SET activo = FALSE WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $mensaje = $activar ? 'Material activado.' : 'Material desactivado. Ya no aparecerá al registrar reparaciones.';
            }
        } elseif ($accion === 'minimo') {
            $id = (int) ($_POST['id'] ?? 0);
            $minimo = leer_cantidad($_POST['minimo'] ?? 0);
            $stmt = $pdo->prepare("SELECT unidad FROM materiales WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $unidad = $stmt->fetchColumn();

            if ($unidad === false) {
                $error = 'El material no existe.';
            } elseif ($minimo < 0 || $minimo > 99999 || (unidad_es_entera($unidad) && fmod($minimo, 1.0) !== 0.0)) {
                $error = 'El mínimo no es válido para esa unidad.';
            } else {
                $stmt = $pdo->prepare("UPDATE materiales SET minimo = :minimo WHERE id = :id");
                $stmt->execute(['minimo' => $minimo, 'id' => $id]);
                $mensaje = 'Mínimo actualizado.';
            }
        } elseif ($accion === 'entrada' || $accion === 'salida') {
            $id = (int) ($_POST['id'] ?? 0);
            $cantidad = leer_cantidad($_POST['cantidad'] ?? 0);
            $nota = trim($_POST['nota'] ?? '');

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT nombre, unidad, existencia FROM materiales WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $id]);
            $material = $stmt->fetch();

            if (!$material) {
                $error = 'El material no existe.';
            } elseif ($cantidad <= 0 || $cantidad > 99999 || (unidad_es_entera($material['unidad']) && fmod($cantidad, 1.0) !== 0.0)) {
                $error = 'Escribe una cantidad válida (mayor a 0' . (unidad_es_entera($material['unidad']) ? ' y en enteros' : '') . ').';
            } elseif ($accion === 'salida' && $cantidad > (float) $material['existencia']) {
                $error = 'No hay existencia suficiente de "' . $material['nombre'] . '" (hay '
                    . formato_cantidad((float) $material['existencia'], $material['unidad']) . ').';
            } else {
                $signo = $accion === 'entrada' ? '+' : '-';
                $stmtUpd = $pdo->prepare("UPDATE materiales SET existencia = existencia $signo :cantidad WHERE id = :id");
                $stmtUpd->execute(['cantidad' => $cantidad, 'id' => $id]);

                $stmtMov = $pdo->prepare("INSERT INTO movimientos_materiales (material_id, tipo, cantidad, nota, usuario_id)
                                          VALUES (:material_id, :tipo, :cantidad, :nota, :usuario_id)");
                $stmtMov->execute([
                    'material_id' => $id,
                    'tipo'        => strtoupper($accion),
                    'cantidad'    => $cantidad,
                    'nota'        => $nota !== '' ? $nota : null,
                    'usuario_id'  => $usuario_id
                ]);
                $mensaje = ($accion === 'entrada' ? 'Entrada' : 'Salida') . ' registrada: '
                    . formato_cantidad($cantidad, $material['unidad']) . ' de ' . $material['nombre'] . '.';
            }
            if ($error !== '') {
                $pdo->rollBack();
            } else {
                $pdo->commit();
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23505') {
            $error = 'Ya existe un material con ese nombre.';
        } else {
            $error = 'Error en el catálogo: ' . $e->getMessage();
        }
    }
}

$columnas_orden = [
    'nombre'       => 'LOWER(m.nombre)',
    'tipo'         => 'm.tipo',
    'existencia'   => 'm.existencia',
    'alerta'       => 'bajo_minimo',
    'usado'        => 'usado',
    'reparaciones' => 'reparaciones',
];
$orden = $_GET['orden'] ?? 'nombre';
if (!isset($columnas_orden[$orden])) {
    $orden = 'nombre';
}
$direccion = (($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';

function enlace_orden(string $columna, string $titulo, string $orden, string $direccion): string
{
    $nueva = ($orden === $columna && $direccion === 'asc') ? 'desc' : 'asc';
    $flecha = $orden === $columna ? ($direccion === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="materiales.php?orden=' . $columna . '&dir=' . $nueva . '" style="color: inherit;">'
        . htmlspecialchars($titulo) . $flecha . '</a>';
}

$materiales = [];
try {
    $sql = "SELECT m.id, m.nombre, m.descripcion, m.tipo, m.unidad, m.existencia, m.minimo, m.activo,
                   (m.minimo > 0 AND m.existencia <= m.minimo) AS bajo_minimo,
                   CASE WHEN m.tipo = 'REFACCION'
                        THEN COALESCE((SELECT SUM(rm.cantidad) FROM reparacion_materiales rm WHERE rm.material_id = m.id), 0)
                        ELSE COALESCE((SELECT SUM(mv.cantidad) FROM movimientos_materiales mv
                                        WHERE mv.material_id = m.id AND mv.tipo = 'SALIDA'), 0)
                   END AS usado,
                   (SELECT COUNT(DISTINCT rm.reparacion_id) FROM reparacion_materiales rm WHERE rm.material_id = m.id) AS reparaciones
              FROM materiales m
             ORDER BY m.activo DESC, " . $columnas_orden[$orden] . " $direccion, LOWER(m.nombre)";
    $materiales = $pdo->query($sql)->fetchAll();
} catch (PDOException $e) {
    $error = 'Error al cargar el catálogo: ' . $e->getMessage();
}

$titulo_pagina = 'Catálogo de Materiales - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 1100px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Catálogo de Materiales</h2>
    <p>
        <strong>Refacción:</strong> parte que se cambia en la reparación; se registra la cantidad usada y se descuenta de la existencia.<br>
        <strong>Consumible:</strong> insumo que rinde para varias reparaciones (alcohol, aire comprimido, paños); en la reparación solo se marca como usado y la existencia se baja con una <em>salida</em> cuando se termina un envase o se desecha una pieza.
    </p>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="materiales.php" autocomplete="off"
          style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 10px;">
        <input type="hidden" name="accion" value="agregar">
        <div class="campo" style="flex: 2; min-width: 170px; margin-bottom: 0;">
            <label for="nombre">Nuevo material *</label>
            <input type="text" id="nombre" name="nombre" maxlength="120" required>
        </div>
        <div class="campo" style="flex: 1; min-width: 150px; margin-bottom: 0;">
            <label for="tipo">Tipo *</label>
            <select id="tipo" name="tipo" required>
                <?php foreach ($tipos as $clave => $texto): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>"><?php echo htmlspecialchars($texto); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo" style="flex: 1; min-width: 150px; margin-bottom: 0;">
            <label for="unidad">Unidad de existencia *</label>
            <select id="unidad" name="unidad" required>
                <?php foreach ($unidades as $clave => $datos): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>"><?php echo htmlspecialchars($datos[0] . ' (' . $datos[1] . ')'); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo" style="width: 110px; margin-bottom: 0;">
            <label for="existencia">Existencia</label>
            <input type="number" id="existencia" name="existencia" min="0" step="0.01" value="0" style="width: 100%; padding: 8px; box-sizing: border-box;">
        </div>
        <div class="campo" style="width: 110px; margin-bottom: 0;">
            <label for="minimo">Mínimo</label>
            <input type="number" id="minimo" name="minimo" min="0" step="0.01" value="0" style="width: 100%; padding: 8px; box-sizing: border-box;">
        </div>
        <div class="campo" style="flex: 2; min-width: 170px; margin-bottom: 0;">
            <label for="descripcion">Descripción (Opcional)</label>
            <input type="text" id="descripcion" name="descripcion">
        </div>
        <button type="submit" style="background-color: #00897b;">Agregar</button>
    </form>

    <table>
        <thead>
            <tr>
                <th><?php echo enlace_orden('nombre', 'Material', $orden, $direccion); ?></th>
                <th><?php echo enlace_orden('tipo', 'Tipo', $orden, $direccion); ?></th>
                <th><?php echo enlace_orden('existencia', 'Existencia actual', $orden, $direccion); ?></th>
                <th>Mínimo</th>
                <th><?php echo enlace_orden('alerta', 'Alerta', $orden, $direccion); ?></th>
                <th title="Refacciones: cantidad usada en reparaciones. Consumibles: salidas registradas.">
                    <?php echo enlace_orden('usado', 'Cantidad usada', $orden, $direccion); ?>
                </th>
                <th><?php echo enlace_orden('reparaciones', 'En reparaciones', $orden, $direccion); ?></th>
                <th>Entrada / Salida</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($materiales) > 0): ?>
                <?php foreach ($materiales as $mat): ?>
                    <tr style="<?php echo ($mat['activo'] ? '' : 'opacity: 0.55;') . (($mat['activo'] && $mat['bajo_minimo']) ? ' background: #fff3e0;' : ''); ?>">
                        <td style="vertical-align: top;">
                            <strong><?php echo htmlspecialchars($mat['nombre']); ?></strong>
                            <?php if (!empty($mat['descripcion'])): ?><br><small><?php echo htmlspecialchars($mat['descripcion']); ?></small><?php endif; ?>
                        </td>
                        <td style="vertical-align: top;"><?php echo htmlspecialchars($tipos[$mat['tipo']] ?? $mat['tipo']); ?></td>
                        <td style="vertical-align: top; white-space: nowrap;"><strong><?php echo htmlspecialchars(formato_cantidad((float) $mat['existencia'], $mat['unidad'])); ?></strong></td>
                        <td style="vertical-align: top;">
                            <form method="POST" action="materiales.php" style="margin: 0; display: flex; gap: 4px;">
                                <input type="hidden" name="accion" value="minimo">
                                <input type="hidden" name="id" value="<?php echo (int) $mat['id']; ?>">
                                <input type="number" name="minimo" min="0" step="<?php echo unidad_es_entera($mat['unidad']) ? '1' : '0.01'; ?>"
                                       value="<?php echo rtrim(rtrim(number_format((float) $mat['minimo'], 2, '.', ''), '0'), '.'); ?>"
                                       style="width: 65px; padding: 4px; box-sizing: border-box;">
                                <button type="submit" style="background: #455a64; padding: 4px 8px; font-size: 0.85em;">Guardar</button>
                            </form>
                        </td>
                        <td style="vertical-align: top; white-space: nowrap;">
                            <?php if ((float) $mat['minimo'] <= 0): ?>
                                —
                            <?php elseif ($mat['bajo_minimo']): ?>
                                <strong style="color: #c62828;">⚠ Bajo mínimo</strong>
                            <?php else: ?>
                                <span style="color: #2e7d32;">OK</span>
                            <?php endif; ?>
                        </td>
                        <td style="vertical-align: top; white-space: nowrap;"><?php echo htmlspecialchars(formato_cantidad((float) $mat['usado'], $mat['unidad'])); ?></td>
                        <td style="vertical-align: top;"><?php echo (int) $mat['reparaciones']; ?></td>
                        <td style="vertical-align: top;">
                            <form method="POST" action="materiales.php?orden=<?php echo htmlspecialchars($orden); ?>&dir=<?php echo htmlspecialchars($direccion); ?>"
                                  style="margin: 0; display: flex; gap: 4px; flex-wrap: wrap;">
                                <input type="hidden" name="id" value="<?php echo (int) $mat['id']; ?>">
                                <input type="number" name="cantidad" min="0.01" step="<?php echo unidad_es_entera($mat['unidad']) ? '1' : '0.01'; ?>"
                                       placeholder="Cant." required style="width: 70px; padding: 4px; box-sizing: border-box;">
                                <input type="text" name="nota" placeholder="Nota" maxlength="120" style="width: 90px; padding: 4px; box-sizing: border-box;">
                                <button type="submit" name="accion" value="entrada" style="background: #388e3c; padding: 4px 8px; font-size: 0.85em;">+ Entrada</button>
                                <button type="submit" name="accion" value="salida" style="background: #e65100; padding: 4px 8px; font-size: 0.85em;">− Salida</button>
                            </form>
                        </td>
                        <td style="vertical-align: top;">
                            <form method="POST" action="materiales.php" style="margin: 0;">
                                <input type="hidden" name="accion" value="estado">
                                <input type="hidden" name="id" value="<?php echo (int) $mat['id']; ?>">
                                <input type="hidden" name="activo" value="<?php echo $mat['activo'] ? '0' : '1'; ?>">
                                <button type="submit" style="background: <?php echo $mat['activo'] ? '#757575' : '#388e3c'; ?>; padding: 4px 8px; font-size: 0.85em;">
                                    <?php echo $mat['activo'] ? 'Desactivar' : 'Activar'; ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="9" style="text-align: center;">El catálogo está vacío. Agrega el primer material arriba.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/pie.php'; ?>
