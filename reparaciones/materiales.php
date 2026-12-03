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
$maximo = 99999;

/** Valida los datos comunes de alta y edición. Devuelve el texto del error o '' si todo está bien. */
function validar_material(string $nombre, string $tipo, string $unidad, ?int $minimo, array $tipos, array $unidades): string
{
    if ($nombre === '') {
        return 'Escribe el nombre del material.';
    }
    if (strlen($nombre) > 120) {
        return 'El nombre del material es demasiado largo (máximo 120 caracteres).';
    }
    if (!isset($tipos[$tipo])) {
        return 'Selecciona el tipo de material.';
    }
    if (!isset($unidades[$unidad])) {
        return 'Selecciona la unidad del material.';
    }
    if ($minimo === null) {
        return 'El mínimo debe ser un número entero (0 o más).';
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $usuario_id = $_SESSION['usuario_id'];

    try {
        if ($accion === 'agregar' || $accion === 'editar') {
            $nombre = trim(preg_replace('/\s+/u', ' ', trim($_POST['nombre'] ?? '')) ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $tipo = $_POST['tipo'] ?? '';
            $unidad = $_POST['unidad'] ?? '';
            $minimo = leer_entero($_POST['minimo'] ?? '0');
            $error = validar_material($nombre, $tipo, $unidad, $minimo, $tipos, $unidades);

            if ($error === '' && $accion === 'agregar') {
                $existencia = leer_entero($_POST['existencia'] ?? '0');
                if ($existencia === null) {
                    $error = 'La existencia inicial debe ser un número entero (0 o más).';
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
            } elseif ($error === '') {
                $id = (int) ($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE materiales
                                          SET nombre = :nombre, descripcion = :descripcion, tipo = :tipo, unidad = :unidad, minimo = :minimo
                                        WHERE id = :id");
                $stmt->execute([
                    'nombre'      => $nombre,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'tipo'        => $tipo,
                    'unidad'      => $unidad,
                    'minimo'      => $minimo,
                    'id'          => $id
                ]);
                $mensaje = $stmt->rowCount() > 0 ? 'Material actualizado.' : '';
                $error = $stmt->rowCount() > 0 ? '' : 'El material no existe.';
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
        } elseif ($accion === 'eliminar') {
            // Solo se elimina si nunca se usó en una reparación; si ya se usó, se desactiva para conservar el historial
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT nombre FROM materiales WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $id]);
            $nombre = $stmt->fetchColumn();
            $stmtUso = $pdo->prepare("SELECT COUNT(*) FROM reparacion_materiales WHERE material_id = :id");
            $stmtUso->execute(['id' => $id]);

            if ($nombre === false) {
                $error = 'El material no existe.';
            } elseif ((int) $stmtUso->fetchColumn() > 0) {
                $error = '"' . $nombre . '" ya se usó en reparaciones y no se puede eliminar; puedes desactivarlo.';
            } else {
                $pdo->prepare("DELETE FROM movimientos_materiales WHERE material_id = :id")->execute(['id' => $id]);
                $pdo->prepare("DELETE FROM materiales WHERE id = :id")->execute(['id' => $id]);
                $mensaje = 'Material "' . $nombre . '" eliminado del catálogo.';
            }
            if ($error !== '') {
                $pdo->rollBack();
            } else {
                $pdo->commit();
            }
        } elseif (in_array($accion, ['entrada', 'salida', 'terminado'], true)) {
            $id = (int) ($_POST['id'] ?? 0);
            $nota = trim($_POST['nota'] ?? '');
            // "terminado": se acabó un envase (lata, frasco, rollo) de un consumible
            $cantidad = $accion === 'terminado' ? 1 : leer_entero($_POST['cantidad'] ?? '');
            if ($accion === 'terminado' && $nota === '') {
                $nota = 'Envase terminado';
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT nombre, unidad, existencia FROM materiales WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $id]);
            $material = $stmt->fetch();

            if (!$material) {
                $error = 'El material no existe.';
            } elseif ($cantidad === null || $cantidad <= 0 || $cantidad > $maximo) {
                $error = 'Escribe una cantidad entera mayor a 0.';
            } elseif ($accion !== 'entrada' && $cantidad > (int) $material['existencia']) {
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
                    'tipo'        => $accion === 'entrada' ? 'ENTRADA' : 'SALIDA',
                    'cantidad'    => $cantidad,
                    'nota'        => $nota !== '' ? $nota : null,
                    'usuario_id'  => $usuario_id
                ]);
                if ($accion === 'terminado') {
                    $mensaje = 'Se registró que se terminó 1 ' . abreviatura_unidad($material['unidad']) . ' de ' . $material['nombre'] . '.';
                } else {
                    $mensaje = ($accion === 'entrada' ? 'Entrada' : 'Salida') . ' registrada: '
                        . formato_cantidad($cantidad, $material['unidad']) . ' de ' . $material['nombre'] . '.';
                }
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
$url_actual = 'materiales.php?orden=' . urlencode($orden) . '&dir=' . $direccion;

function enlace_orden(string $columna, string $titulo, string $orden, string $direccion): string
{
    $nueva = ($orden === $columna && $direccion === 'asc') ? 'desc' : 'asc';
    $flecha = $orden === $columna ? ($direccion === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="materiales.php?orden=' . $columna . '&dir=' . $nueva . '" style="color: inherit;">'
        . htmlspecialchars($titulo) . $flecha . '</a>';
}

$grupos = ['REFACCION' => [], 'CONSUMIBLE' => []];
try {
    // usado: refacciones = piezas puestas en reparaciones; consumibles = envases terminados (salidas)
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
    foreach ($pdo->query($sql)->fetchAll() as $mat) {
        $grupos[$mat['tipo'] === 'CONSUMIBLE' ? 'CONSUMIBLE' : 'REFACCION'][] = $mat;
    }
} catch (PDOException $e) {
    $error = 'Error al cargar el catálogo: ' . $e->getMessage();
}

$titulo_pagina = 'Catálogo de Materiales - SICLO';
require_once '../includes/encabezado.php';
?>

<style>
    .materiales td { vertical-align: top; }
    .materiales input[type="number"] { padding: 4px; box-sizing: border-box; }
    .materiales .boton-chico { padding: 4px 8px; font-size: 0.85em; white-space: nowrap; }
    .materiales th, .materiales td { padding: 10px 8px; }
    .materiales details summary { cursor: pointer; color: #0277bd; font-size: 0.85em; margin-top: 4px; }
    .materiales details form { display: grid; gap: 6px; margin-top: 6px; min-width: 220px; }
    .materiales details label { font-size: 0.85em; margin: 0; }
    .ayuda { color: #555; font-size: 0.85em; margin: 4px 0 0; }
</style>

<div class="contenedor materiales" style="max-width: 1100px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Catálogo de Materiales</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="<?php echo $url_actual; ?>" autocomplete="off"
          style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 4px;">
        <input type="hidden" name="accion" value="agregar">
        <div class="campo" style="flex: 2; min-width: 170px; margin-bottom: 0;">
            <label for="nombre">Nuevo material *</label>
            <input type="text" id="nombre" name="nombre" maxlength="120" required>
        </div>
        <div class="campo" style="flex: 1; min-width: 140px; margin-bottom: 0;">
            <label for="tipo">Tipo *</label>
            <select id="tipo" name="tipo" required>
                <?php foreach ($tipos as $clave => $texto): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>"><?php echo htmlspecialchars($texto); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo" style="flex: 1; min-width: 150px; margin-bottom: 0;">
            <label for="unidad">Unidad *</label>
            <select id="unidad" name="unidad" required>
                <?php foreach ($unidades as $clave => $datos): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>"><?php echo htmlspecialchars($datos[0]); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo" style="width: 95px; margin-bottom: 0;">
            <label for="existencia">Existencia</label>
            <input type="number" id="existencia" name="existencia" min="0" max="<?php echo $maximo; ?>" step="1" value="0" style="width: 100%;">
        </div>
        <div class="campo" style="width: 95px; margin-bottom: 0;">
            <label for="minimo">Mínimo</label>
            <input type="number" id="minimo" name="minimo" min="0" max="<?php echo $maximo; ?>" step="1" value="0" style="width: 100%;">
        </div>
        <div class="campo" style="flex: 2; min-width: 170px; margin-bottom: 0;">
            <label for="descripcion">Descripción (Opcional)</label>
            <input type="text" id="descripcion" name="descripcion">
        </div>
        <button type="submit" style="background-color: #00897b;">Agregar</button>
    </form>
    <p class="ayuda" id="ayuda_tipo"></p>

    <?php foreach ($grupos as $tipo_grupo => $lista): ?>
        <?php $es_consumible = $tipo_grupo === 'CONSUMIBLE'; ?>
        <h3 style="color: #1a237e; margin: 28px 0 0;">
            <?php echo $es_consumible ? 'Consumibles' : 'Refacciones'; ?>
            <small style="font-weight: normal; color: #555; font-size: 0.7em;">
                <?php echo $es_consumible
                    ? '— en la reparación solo se marcan como usados; usa "Se terminó 1" cuando se acabe una lata, frasco o rollo.'
                    : '— piezas que se cambian; se descuentan solas al registrar la reparación.'; ?>
            </small>
        </h3>
        <table>
            <thead>
                <tr>
                    <th><?php echo enlace_orden('nombre', 'Material', $orden, $direccion); ?></th>
                    <th><?php echo enlace_orden('existencia', 'Existencia', $orden, $direccion); ?></th>
                    <th>Mínimo</th>
                    <th><?php echo enlace_orden('alerta', 'Alerta', $orden, $direccion); ?></th>
                    <th><?php echo enlace_orden('usado', $es_consumible ? 'Terminados' : 'Usadas', $orden, $direccion); ?></th>
                    <th><?php echo enlace_orden('reparaciones', 'Reparaciones', $orden, $direccion); ?></th>
                    <th>Movimiento</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($lista) === 0): ?>
                    <tr><td colspan="8" style="text-align: center; color: #777;">
                        Sin <?php echo $es_consumible ? 'consumibles' : 'refacciones'; ?> en el catálogo.
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($lista as $mat): ?>
                    <?php
                    $id = (int) $mat['id'];
                    $abrev = abreviatura_unidad($mat['unidad']);
                    $usado = (int) $mat['usado'];
                    $reparaciones = (int) $mat['reparaciones'];
                    ?>
                    <tr style="<?php echo ($mat['activo'] ? '' : 'opacity: 0.55;') . (($mat['activo'] && $mat['bajo_minimo']) ? ' background: #fff3e0;' : ''); ?>">
                        <td>
                            <strong><?php echo htmlspecialchars($mat['nombre']); ?></strong>
                            <?php if (!empty($mat['descripcion'])): ?><br><small><?php echo htmlspecialchars($mat['descripcion']); ?></small><?php endif; ?>
                            <details>
                                <summary>Editar</summary>
                                <form method="POST" action="<?php echo $url_actual; ?>" autocomplete="off">
                                    <input type="hidden" name="accion" value="editar">
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                    <label>Nombre <input type="text" name="nombre" maxlength="120" required value="<?php echo htmlspecialchars($mat['nombre']); ?>"></label>
                                    <label>Tipo
                                        <select name="tipo">
                                            <?php foreach ($tipos as $clave => $texto): ?>
                                                <option value="<?php echo $clave; ?>" <?php echo $mat['tipo'] === $clave ? 'selected' : ''; ?>><?php echo htmlspecialchars($texto); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>Unidad
                                        <select name="unidad">
                                            <?php foreach ($unidades as $clave => $datos): ?>
                                                <option value="<?php echo $clave; ?>" <?php echo $mat['unidad'] === $clave ? 'selected' : ''; ?>><?php echo htmlspecialchars($datos[0]); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>Mínimo <input type="number" name="minimo" min="0" max="<?php echo $maximo; ?>" step="1" value="<?php echo (int) $mat['minimo']; ?>" style="width: 100%;"></label>
                                    <label>Descripción <input type="text" name="descripcion" value="<?php echo htmlspecialchars((string) $mat['descripcion']); ?>"></label>
                                    <button type="submit" class="boton-chico" style="background: #455a64;">Guardar cambios</button>
                                </form>
                            </details>
                        </td>
                        <td style="white-space: nowrap;"><strong><?php echo (int) $mat['existencia'] . ' ' . htmlspecialchars($abrev); ?></strong></td>
                        <td style="white-space: nowrap;"><?php echo (int) $mat['minimo'] > 0 ? (int) $mat['minimo'] . ' ' . htmlspecialchars($abrev) : '—'; ?></td>
                        <td style="white-space: nowrap;">
                            <?php if ((int) $mat['minimo'] <= 0): ?>
                                —
                            <?php elseif ($mat['bajo_minimo']): ?>
                                <strong style="color: #c62828;">⚠ Bajo mínimo</strong>
                            <?php else: ?>
                                <span style="color: #2e7d32;">OK</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <?php echo $usado . ' ' . htmlspecialchars($abrev); ?>
                            <?php if ($es_consumible && $usado > 0 && $reparaciones > 0): ?>
                                <br><small style="color: #555;" title="Reparaciones en que se usó entre envases terminados">rinde ≈ <?php echo round($reparaciones / $usado, 1); ?> rep. c/u</small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $reparaciones; ?></td>
                        <td>
                            <form method="POST" action="<?php echo $url_actual; ?>" autocomplete="off"
                                  style="margin: 0; display: flex; gap: 4px; flex-wrap: wrap;">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <input type="number" name="cantidad" min="1" max="<?php echo $maximo; ?>" step="1"
                                       placeholder="Cant." required style="width: 65px;">
                                <input type="text" name="nota" placeholder="Nota" maxlength="120" style="width: 80px; padding: 4px; box-sizing: border-box;">
                                <button type="submit" name="accion" value="entrada" class="boton-chico" style="background: #388e3c;">+ Entrada</button>
                                <?php if ($es_consumible): ?>
                                    <button type="submit" name="accion" value="terminado" formnovalidate class="boton-chico" style="background: #e65100;"
                                            title="Descuenta 1 <?php echo htmlspecialchars($abrev); ?> de la existencia"
                                            <?php echo (int) $mat['existencia'] <= 0 ? 'disabled' : ''; ?>>Se terminó 1</button>
                                <?php else: ?>
                                    <button type="submit" name="accion" value="salida" class="boton-chico" style="background: #e65100;"
                                            title="Pieza dañada, prestada o desechada fuera de una reparación">− Salida</button>
                                <?php endif; ?>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="<?php echo $url_actual; ?>" style="margin: 0;">
                                <input type="hidden" name="accion" value="estado">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <input type="hidden" name="activo" value="<?php echo $mat['activo'] ? '0' : '1'; ?>">
                                <button type="submit" class="boton-chico" style="background: <?php echo $mat['activo'] ? '#757575' : '#388e3c'; ?>;">
                                    <?php echo $mat['activo'] ? 'Desactivar' : 'Activar'; ?>
                                </button>
                            </form>
                            <?php if ($reparaciones === 0): ?>
                                <form method="POST" action="<?php echo $url_actual; ?>" style="margin: 4px 0 0;"
                                      onsubmit="return confirm('¿Eliminar &quot;<?php echo htmlspecialchars(addslashes($mat['nombre'])); ?>&quot; del catálogo? Esta acción no se puede deshacer.');">
                                    <input type="hidden" name="accion" value="eliminar">
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                    <button type="submit" class="boton-chico" style="background: #c62828;">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</div>

<script>
    // Sugerencia breve según el tipo elegido y unidad por defecto (pieza para refacción, envase para consumible)
    (function () {
        const tipo = document.getElementById('tipo');
        const unidad = document.getElementById('unidad');
        const ayuda = document.getElementById('ayuda_tipo');
        const textos = {
            REFACCION: 'Refacción: pieza que se cambia en el equipo (cable, conector, botón).',
            CONSUMIBLE: 'Consumible: alcohol, aire comprimido, cinta, toallas. Se registra la existencia en latas, frascos o rollos.'
        };
        let unidadTocada = false;
        unidad.addEventListener('change', function () { unidadTocada = true; });
        function actualizar() {
            ayuda.textContent = textos[tipo.value] || '';
            if (!unidadTocada) {
                unidad.value = tipo.value === 'CONSUMIBLE' ? 'ENV' : 'PZA';
            }
        }
        tipo.addEventListener('change', actualizar);
        actualizar();
    })();
</script>

<?php require_once '../includes/pie.php'; ?>
