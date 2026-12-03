<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || $_SESSION['rol'] !== 'TECNICO') {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/estado.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lector_id = (int) ($_POST['lector_id'] ?? 0);
    $resultado = $_POST['resultado'] ?? '';
    $diagnostico = trim($_POST['diagnostico'] ?? '');
    $trabajo = trim($_POST['trabajo_realizado'] ?? '');
    $proveedor = trim($_POST['proveedor'] ?? '');
    $folio_garantia = trim($_POST['folio_garantia'] ?? '');
    $usuario_id = $_SESSION['usuario_id'];

    // material_id => cantidad (refacciones, en enteros) o 1 (consumibles marcados como usados)
    $materiales = [];
    $error_materiales = '';
    if ($resultado === 'REPARADO') {
        $ids_material = $_POST['material_id'] ?? [];
        $cantidades = $_POST['cantidad'] ?? [];
        if (is_array($ids_material) && is_array($cantidades)) {
            foreach ($ids_material as $i => $id_material) {
                $id_material = (int) $id_material;
                if ($id_material <= 0) {
                    continue;
                }
                $cantidad = leer_entero($cantidades[$i] ?? '');
                if ($cantidad === null || $cantidad <= 0 || $cantidad > 9999) {
                    $error_materiales = 'La cantidad de cada refacción debe ser un número entero mayor a 0.';
                    break;
                }
                $materiales[$id_material] = ($materiales[$id_material] ?? 0) + $cantidad;
            }
        }
        $consumibles = $_POST['consumible'] ?? [];
        if (is_array($consumibles)) {
            foreach ($consumibles as $id_material) {
                $id_material = (int) $id_material;
                if ($id_material > 0) {
                    $materiales[$id_material] = 1;
                }
            }
        }
    }

    if ($lector_id <= 0 || !in_array($resultado, ['REPARADO', 'GARANTIA', 'IRREPARABLE'], true) || $diagnostico === '') {
        $error = 'Selecciona el equipo, el resultado y escribe el diagnóstico.';
    } elseif ($resultado === 'GARANTIA' && $proveedor === '') {
        $error = 'Indica el proveedor que reparó el equipo en garantía.';
    } elseif ($error_materiales !== '') {
        $error = $error_materiales;
    } else {
        try {
            $pdo->beginTransaction();

            // Bloqueo de fila para evitar registrar dos veces el mismo equipo
            $stmtLector = $pdo->prepare("SELECT estado FROM lectores WHERE id = :id FOR UPDATE");
            $stmtLector->execute(['id' => $lector_id]);
            $lector = $stmtLector->fetch();
            if (!$lector || $lector['estado'] !== 'EN REVISION') {
                throw new RuntimeException('El equipo ya no está en revisión.');
            }

            $stmtCiclo = $pdo->prepare("SELECT id FROM reportes_falla
                                         WHERE lector_id = :id AND recepcion_fecha IS NOT NULL AND devolucion_fecha IS NULL
                                         ORDER BY creado_en DESC, id DESC LIMIT 1");
            $stmtCiclo->execute(['id' => $lector_id]);
            $reporte_id = $stmtCiclo->fetchColumn() ?: null;

            $lista_materiales = [];
            $stmtMat = $pdo->prepare("SELECT nombre, unidad, tipo, existencia FROM materiales
                                       WHERE id = :id AND activo = TRUE FOR UPDATE");
            $stmtDescuento = $pdo->prepare("UPDATE materiales SET existencia = existencia - :cantidad WHERE id = :id");
            foreach ($materiales as $id_material => $cantidad) {
                $stmtMat->execute(['id' => $id_material]);
                $material = $stmtMat->fetch();
                if (!$material) {
                    throw new RuntimeException('Uno de los materiales elegidos ya no está disponible en el catálogo.');
                }
                if ($material['tipo'] === 'CONSUMIBLE') {
                    $materiales[$id_material] = 1;
                    $lista_materiales[] = $material['nombre'];
                    continue;
                }
                if ($cantidad > (int) $material['existencia']) {
                    throw new RuntimeException('No hay existencia suficiente de "' . $material['nombre'] . '" (hay '
                        . formato_cantidad((float) $material['existencia'], $material['unidad'])
                        . '). Registra la entrada en el catálogo de materiales.');
                }
                $stmtDescuento->execute(['cantidad' => $cantidad, 'id' => $id_material]);
                $lista_materiales[] = $material['nombre'] . ' (' . formato_cantidad($cantidad, $material['unidad']) . ')';
            }

            $stmtRep = $pdo->prepare("INSERT INTO reparaciones
                    (lector_id, reporte_id, tecnico_id, resultado, diagnostico, trabajo_realizado, proveedor, folio_garantia)
                    VALUES (:lector_id, :reporte_id, :tecnico_id, :resultado, :diagnostico, :trabajo, :proveedor, :folio)
                    RETURNING id");
            $stmtRep->execute([
                'lector_id'   => $lector_id,
                'reporte_id'  => $reporte_id,
                'tecnico_id'  => $usuario_id,
                'resultado'   => $resultado,
                'diagnostico' => $diagnostico,
                'trabajo'     => $trabajo !== '' ? $trabajo : null,
                'proveedor'   => $resultado === 'GARANTIA' ? $proveedor : null,
                'folio'       => ($resultado === 'GARANTIA' && $folio_garantia !== '') ? $folio_garantia : null
            ]);
            $reparacion_id = (int) $stmtRep->fetchColumn();

            $stmtMatIns = $pdo->prepare("INSERT INTO reparacion_materiales (reparacion_id, material_id, cantidad)
                                         VALUES (:reparacion_id, :material_id, :cantidad)");
            foreach ($materiales as $id_material => $cantidad) {
                $stmtMatIns->execute([
                    'reparacion_id' => $reparacion_id,
                    'material_id'   => $id_material,
                    'cantidad'      => $cantidad
                ]);
            }

            if ($resultado === 'IRREPARABLE') {
                $descripcion = "Reparación registrada. Resultado: Irreparable (se propone la baja). Diagnóstico: $diagnostico";
                $mensaje = 'Se registró que el equipo es irreparable. El administrador verá la propuesta de baja.';
            } else {
                $stmtEstado = $pdo->prepare("UPDATE lectores SET estado = 'REPARADO' WHERE id = :id");
                $stmtEstado->execute(['id' => $lector_id]);

                if ($resultado === 'GARANTIA') {
                    $descripcion = "Reparación registrada. Resultado: Reparado por garantía del proveedor $proveedor."
                        . ($folio_garantia !== '' ? " Folio: $folio_garantia." : '')
                        . " Diagnóstico: $diagnostico";
                } else {
                    $descripcion = "Reparación registrada. Resultado: Reparado. Diagnóstico: $diagnostico"
                        . (count($lista_materiales) > 0 ? ' Materiales: ' . implode(', ', $lista_materiales) . '.' : ' Sin materiales.');
                }
                $mensaje = 'Reparación registrada. El equipo ya puede devolverse desde "Devolver Equipo Reparado".';
            }

            $stmtHist = $pdo->prepare("INSERT INTO historial (lector_id, accion, descripcion, usuario_id)
                                       VALUES (:lector_id, 'REPARACION_EQUIPO', :descripcion, :usuario_id)");
            $stmtHist->execute([
                'lector_id'   => $lector_id,
                'descripcion' => $descripcion,
                'usuario_id'  => $usuario_id
            ]);

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = '';
            $error = 'Error al registrar la reparación: ' . $e->getMessage();
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = '';
            $error = $e->getMessage();
        }
    }
}

$equipos = [];
$catalogo = [];
try {
    $equipos = $pdo->query("SELECT l.id, l.numero_serie, l.marca,
                                   (SELECT r.falla FROM reportes_falla r
                                     WHERE r.lector_id = l.id
                                     ORDER BY r.creado_en DESC, r.id DESC LIMIT 1) AS falla
                              FROM lectores l
                             WHERE l.estado = 'EN REVISION'
                             ORDER BY l.numero_serie")->fetchAll();
    $catalogo = $pdo->query("SELECT id, nombre, unidad, tipo, existencia FROM materiales WHERE activo = TRUE ORDER BY nombre")->fetchAll();
} catch (PDOException $e) {
    $error = 'Error al cargar los datos: ' . $e->getMessage();
}

$abreviaturas = [];
foreach (unidades_material() as $clave => $datos) {
    $abreviaturas[$clave] = $datos[1];
}
$refacciones = array_values(array_filter($catalogo, fn($m) => $m['tipo'] !== 'CONSUMIBLE'));
$consumibles = array_values(array_filter($catalogo, fn($m) => $m['tipo'] === 'CONSUMIBLE'));

$titulo_pagina = 'Registrar Reparación - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 700px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Registrar Reparación</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <?php if (count($equipos) > 0): ?>
        <form method="POST" action="nueva.php" id="form_reparacion" autocomplete="off">
            <div class="campo">
                <label for="lector_id">Equipo en revisión *</label>
                <select id="lector_id" name="lector_id" required>
                    <option value="">-- Seleccione el equipo --</option>
                    <?php foreach ($equipos as $equipo): ?>
                        <option value="<?php echo (int) $equipo['id']; ?>">
                            Serie: <?php echo htmlspecialchars($equipo['numero_serie']); ?>
                            <?php if (!empty($equipo['marca'])): ?>(<?php echo htmlspecialchars($equipo['marca']); ?>)<?php endif; ?>
                            <?php if (!empty($equipo['falla'])): ?> — Falla: <?php echo htmlspecialchars(recortar_texto($equipo['falla'], 60)); ?><?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo">
                <label for="diagnostico">Diagnóstico *</label>
                <textarea id="diagnostico" name="diagnostico" rows="3" required></textarea>
            </div>

            <div class="campo">
                <label for="resultado">Resultado *</label>
                <select id="resultado" name="resultado" required>
                    <option value="">-- Seleccione --</option>
                    <option value="REPARADO">Reparado en TIC's</option>
                    <option value="GARANTIA">Reparado por garantía (ya regresó del proveedor)</option>
                    <option value="IRREPARABLE">Irreparable (proponer baja)</option>
                </select>
            </div>

            <div id="seccion_materiales" style="display: none;">
                <?php if (count($catalogo) === 0): ?>
                    <p style="color: #bf360c;">El catálogo está vacío. <a href="materiales.php">Agrega materiales aquí</a> y vuelve a esta pantalla.</p>
                <?php endif; ?>
                <?php if (count($refacciones) > 0): ?>
                    <div class="campo">
                        <label>Refacciones utilizadas</label>
                        <div id="lista_materiales"></div>
                        <button type="button" id="btn_agregar_material" style="background: #0288d1; padding: 6px 12px; font-size: 0.9em;">+ Agregar refacción</button>
                    </div>
                <?php endif; ?>
                <?php if (count($consumibles) > 0): ?>
                    <div class="campo">
                        <label>Consumibles utilizados</label>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px 18px;">
                            <?php foreach ($consumibles as $c): ?>
                                <label style="font-weight: normal; display: inline-flex; align-items: center; gap: 6px; margin: 0;">
                                    <input type="checkbox" name="consumible[]" value="<?php echo (int) $c['id']; ?>">
                                    <?php echo htmlspecialchars($c['nombre']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div id="seccion_garantia" style="display: none;">
                <div class="campo">
                    <label for="proveedor">Proveedor *</label>
                    <input type="text" id="proveedor" name="proveedor" maxlength="150">
                </div>
                <div class="campo">
                    <label for="folio_garantia">Folio o guía del proveedor (Opcional)</label>
                    <input type="text" id="folio_garantia" name="folio_garantia" maxlength="100">
                </div>
            </div>

            <div class="campo" id="seccion_trabajo" style="display: none;">
                <label for="trabajo_realizado">Trabajo realizado (Opcional)</label>
                <textarea id="trabajo_realizado" name="trabajo_realizado" rows="2"></textarea>
            </div>

            <button type="submit" style="background-color: #0288d1;">Registrar</button>
        </form>
    <?php else: ?>
        <p style="padding: 15px; background-color: #e0f7fa; border-radius: 4px; color: #006064;">
            No hay equipos en revisión en este momento. Primero hay que recibirlos en "Recibir Equipo Dañado".
        </p>
    <?php endif; ?>
</div>

<script>
    const catalogo = <?php echo json_encode($refacciones, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const abreviaturas = <?php echo json_encode($abreviaturas, JSON_UNESCAPED_UNICODE); ?>;
    const formulario = document.getElementById('form_reparacion');

    if (formulario) {
        const selResultado = document.getElementById('resultado');
        const secMateriales = document.getElementById('seccion_materiales');
        const secGarantia = document.getElementById('seccion_garantia');
        const secTrabajo = document.getElementById('seccion_trabajo');
        const lista = document.getElementById('lista_materiales');
        const btnAgregar = document.getElementById('btn_agregar_material');
        const inputProveedor = document.getElementById('proveedor');

        function agregarFila() {
            const fila = document.createElement('div');
            fila.style.cssText = 'display: flex; gap: 8px; margin-bottom: 8px; align-items: center;';

            const sel = document.createElement('select');
            sel.name = 'material_id[]';
            sel.style.flex = '3';
            sel.add(new Option('-- Refacción --', ''));
            catalogo.forEach(function (m) {
                sel.add(new Option(m.nombre + ' (hay ' + parseInt(m.existencia, 10) + ' ' + abreviaturas[m.unidad] + ')', m.id));
            });

            const cant = document.createElement('input');
            cant.type = 'number';
            cant.name = 'cantidad[]';
            cant.min = '1';
            cant.step = '1';
            cant.value = '1';
            cant.style.cssText = 'width: 90px; padding: 8px; box-sizing: border-box;';

            const unidad = document.createElement('span');
            unidad.style.cssText = 'min-width: 60px; color: #555; font-size: 0.85em;';

            sel.addEventListener('change', function () {
                const m = catalogo.find(function (x) { return String(x.id) === sel.value; });
                cant.value = '1';
                cant.max = m ? String(parseInt(m.existencia, 10)) : '';
                unidad.textContent = m ? abreviaturas[m.unidad] : '';
            });

            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.textContent = 'Quitar';
            quitar.style.cssText = 'background: #d32f2f; padding: 6px 10px; font-size: 0.85em;';
            quitar.addEventListener('click', function () { fila.remove(); });

            fila.appendChild(sel);
            fila.appendChild(cant);
            fila.appendChild(unidad);
            fila.appendChild(quitar);
            lista.appendChild(fila);
        }

        if (btnAgregar) {
            btnAgregar.addEventListener('click', agregarFila);
        }

        selResultado.addEventListener('change', function () {
            secMateriales.style.display = (this.value === 'REPARADO') ? 'block' : 'none';
            const conMateriales = this.value === 'REPARADO';
            secMateriales.querySelectorAll('input, select').forEach(function (el) { el.disabled = !conMateriales; });
            secGarantia.style.display = (this.value === 'GARANTIA') ? 'block' : 'none';
            secTrabajo.style.display = (this.value === 'REPARADO' || this.value === 'GARANTIA') ? 'block' : 'none';
            inputProveedor.required = (this.value === 'GARANTIA');
            if (this.value === 'REPARADO' && lista && lista.children.length === 0 && catalogo.length > 0) {
                agregarFila();
            }
        });

        formulario.addEventListener('submit', function (e) {
            let pregunta = '';
            if (selResultado.value === 'GARANTIA') {
                pregunta = '¿Confirmas que el equipo ya regresó reparado del proveedor?';
            } else if (selResultado.value === 'IRREPARABLE') {
                pregunta = '¿Confirmas que el equipo es irreparable y se propone su baja?';
            }
            if (pregunta !== '' && !confirm(pregunta)) {
                e.preventDefault();
            }
        });
    }
</script>

<?php require_once '../includes/pie.php'; ?>
