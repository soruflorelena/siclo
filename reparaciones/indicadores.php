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
$error = '';

$periodos = [
    'todo' => 'Todo el tiempo',
    'mes'  => 'Este mes',
    'd30'  => 'Últimos 30 días',
    'd90'  => 'Últimos 90 días',
    'anio' => 'Este año',
];
$periodo = $_GET['periodo'] ?? 'todo';
if (!array_key_exists($periodo, $periodos)) {
    $periodo = 'todo';
}

switch ($periodo) {
    case 'mes':  $desde = date('Y-m-01'); break;
    case 'd30':  $desde = date('Y-m-d', strtotime('-30 days')); break;
    case 'd90':  $desde = date('Y-m-d', strtotime('-90 days')); break;
    case 'anio': $desde = date('Y-01-01'); break;
    default:     $desde = null;
}

$filtro = '';
$filtro_mov = '';
$params = [];
if ($desde !== null) {
    $filtro = ' AND r.creado_en >= CAST(:desde AS date)';
    $filtro_mov = ' AND mv.creado_en >= CAST(:desde_mov AS date)';
    $params['desde'] = $desde;
}

function consultar(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Barra horizontal simple, sin librerías externas. */
function barra(float $valor, float $maximo): string
{
    $porcentaje = $maximo > 0 ? round($valor * 100 / $maximo) : 0;
    return '<div style="background:#e3f2fd; border-radius:3px;">'
        . '<div style="width:' . $porcentaje . '%; background:#0288d1; color:#fff; '
        . 'padding:2px 6px; border-radius:3px; min-width:fit-content; box-sizing:border-box;">'
        . $valor . '</div></div>';
}

$resultados = ['REPARADO' => 0, 'GARANTIA' => 0, 'IRREPARABLE' => 0];
$topMateriales = $porMarca = $porMes = $bajoMinimo = [];
$meses = 1;

try {
    $filas = consultar($pdo, "SELECT r.resultado, COUNT(*) AS total FROM reparaciones r WHERE 1=1 $filtro GROUP BY r.resultado", $params);
    foreach ($filas as $fila) {
        $resultados[$fila['resultado']] = (int) $fila['total'];
    }

    // Se ordena por reparaciones en que se usó cada material, porque las unidades difieren
    $params_top = $params;
    if ($desde !== null) {
        $params_top['desde_mov'] = $desde;
    }
    $topMateriales = consultar($pdo,
        "SELECT m.nombre, m.tipo, m.unidad, m.existencia, COUNT(DISTINCT rm.reparacion_id) AS reparaciones,
                CASE WHEN m.tipo = 'REFACCION' THEN SUM(rm.cantidad)
                     ELSE (SELECT COALESCE(SUM(mv.cantidad), 0) FROM movimientos_materiales mv
                            WHERE mv.material_id = m.id AND mv.tipo = 'SALIDA' $filtro_mov)
                END AS consumo
           FROM reparacion_materiales rm
           JOIN reparaciones r ON r.id = rm.reparacion_id
           JOIN materiales m ON m.id = rm.material_id
          WHERE 1=1 $filtro
          GROUP BY m.id, m.nombre, m.tipo, m.unidad, m.existencia
          ORDER BY reparaciones DESC, m.nombre", $params_top);

    $filasMarca = consultar($pdo,
        "SELECT COALESCE(l.marca, 'Sin marca') AS marca, m.nombre, m.tipo, m.unidad,
                SUM(rm.cantidad) AS cantidad, COUNT(DISTINCT rm.reparacion_id) AS reparaciones
           FROM reparacion_materiales rm
           JOIN reparaciones r ON r.id = rm.reparacion_id
           JOIN materiales m ON m.id = rm.material_id
           JOIN lectores l ON l.id = r.lector_id
          WHERE 1=1 $filtro
          GROUP BY COALESCE(l.marca, 'Sin marca'), m.id, m.nombre, m.tipo, m.unidad
          ORDER BY marca, reparaciones DESC, m.nombre", $params);
    foreach ($filasMarca as $fila) {
        $porMarca[$fila['marca']][] = $fila;
    }

    $porMes = consultar($pdo,
        "SELECT to_char(date_trunc('month', r.creado_en), 'YYYY-MM') AS mes, COUNT(*) AS total
           FROM reparaciones r
          WHERE 1=1 $filtro
          GROUP BY 1
          ORDER BY 1", $params);
    $porMes = array_slice($porMes, -6);

    $bajoMinimo = consultar($pdo,
        "SELECT nombre, unidad, existencia, minimo FROM materiales
          WHERE activo = TRUE AND minimo > 0 AND existencia <= minimo
          ORDER BY nombre");

    // Meses del periodo (promedio mensual)
    $inicio = $desde;
    if ($inicio === null) {
        $primera = consultar($pdo, "SELECT MIN(creado_en)::date AS primera FROM reparaciones");
        $inicio = $primera[0]['primera'] ?? null;
    }
    if ($inicio) {
        $dias = max(1, (int) floor((time() - strtotime($inicio)) / 86400));
        $meses = max(1.0, $dias / 30.4);
    }
} catch (PDOException $e) {
    $error = 'Error al calcular los indicadores: ' . $e->getMessage();
}

$totalReparaciones = array_sum($resultados);
$topRefacciones = array_values(array_filter($topMateriales, fn($t) => $t['tipo'] === 'REFACCION'));
$topConsumibles = array_values(array_filter($topMateriales, fn($t) => $t['tipo'] !== 'REFACCION'));
$maxRefacciones = $topRefacciones ? (float) $topRefacciones[0]['reparaciones'] : 0;
$maxConsumibles = $topConsumibles ? (float) $topConsumibles[0]['reparaciones'] : 0;
$maxMes = $porMes ? (float) max(array_column($porMes, 'total')) : 0;

$titulo_pagina = 'Indicadores de Materiales - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 1000px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Indicadores de Materiales y Reparaciones</h2>

    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="GET" action="indicadores.php" style="display: flex; gap: 10px; align-items: center; margin-bottom: 20px;">
        <label for="periodo" style="margin: 0;">Periodo:</label>
        <select id="periodo" name="periodo" style="width: auto;" onchange="this.form.submit()">
            <?php foreach ($periodos as $clave => $texto): ?>
                <option value="<?php echo htmlspecialchars((string) $clave); ?>" <?php echo ((string) $clave === $periodo) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($texto); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Aplicar</button></noscript>
    </form>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 24px;">
        <?php
        $tarjetas = [
            ['Reparaciones registradas', $totalReparaciones, '#333333'],
            ['Reparados en TIC', $resultados['REPARADO'], '#1b5e20'],
            ['Reparados por garantía', $resultados['GARANTIA'], '#6a1b9a'],
            ['Irreparables', $resultados['IRREPARABLE'], '#b71c1c'],
            ['Materiales distintos usados', count($topMateriales), '#0288d1'],
        ];
        foreach ($tarjetas as [$titulo, $valor, $color]): ?>
            <div style="border: 1px solid #ddd; border-left: 5px solid <?php echo $color; ?>; border-radius: 4px; padding: 12px;">
                <div style="font-size: 0.85em; color: #555;"><?php echo htmlspecialchars($titulo); ?></div>
                <div style="font-size: 1.8em; font-weight: bold; color: <?php echo $color; ?>;"><?php echo (int) $valor; ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($bajoMinimo): ?>
        <h3 style="color: #c62828;">⚠ Materiales por abastecer (existencia en el mínimo o por debajo)</h3>
        <table style="margin-bottom: 24px;">
            <thead>
                <tr><th>Material</th><th>Existencia</th><th>Mínimo</th></tr>
            </thead>
            <tbody>
                <?php foreach ($bajoMinimo as $mat): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($mat['nombre']); ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad((float) $mat['existencia'], $mat['unidad'])); ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad((float) $mat['minimo'], $mat['unidad'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Refacciones más utilizadas</h3>
    <?php if ($topRefacciones): ?>
        <table style="margin-bottom: 24px;">
            <thead>
                <tr>
                    <th style="width: 28%;">Refacción</th>
                    <th>Reparaciones</th>
                    <th style="width: 14%;">Piezas usadas</th>
                    <th style="width: 14%;">Promedio al mes</th>
                    <th style="width: 12%;">Existencia</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($topRefacciones, 0, 10) as $t): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($t['nombre']); ?></td>
                        <td><?php echo barra((float) $t['reparaciones'], $maxRefacciones); ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad((float) $t['consumo'], $t['unidad'])); ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad(((float) $t['consumo']) / $meses, $t['unidad'], 1)); ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad((float) $t['existencia'], $t['unidad'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Todavía no se han usado refacciones en este periodo.</p>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Consumibles más utilizados</h3>
    <?php if ($topConsumibles): ?>
        <table style="margin-bottom: 24px;">
            <thead>
                <tr>
                    <th style="width: 28%;">Consumible</th>
                    <th>Reparaciones</th>
                    <th style="width: 14%;">Terminados</th>
                    <th style="width: 14%;">Rinde</th>
                    <th style="width: 12%;">Existencia</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($topConsumibles, 0, 10) as $t): ?>
                    <?php $terminados = (float) $t['consumo']; ?>
                    <tr>
                        <td><?php echo htmlspecialchars($t['nombre']); ?></td>
                        <td><?php echo barra((float) $t['reparaciones'], $maxConsumibles); ?></td>
                        <td><?php echo $terminados > 0 ? htmlspecialchars(formato_cantidad($terminados, $t['unidad'])) : 'Ninguno aún'; ?></td>
                        <td><?php echo $terminados > 0 ? '≈ ' . round(((float) $t['reparaciones']) / $terminados) . ' rep. c/u' : '—'; ?></td>
                        <td><?php echo htmlspecialchars(formato_cantidad((float) $t['existencia'], $t['unidad'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Todavía no se han usado consumibles en este periodo.</p>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Materiales por marca de lector</h3>
    <?php if ($porMarca): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-bottom: 24px;">
            <?php foreach ($porMarca as $marca => $filas): ?>
                <div style="border: 1px solid #ddd; border-radius: 4px; padding: 12px;">
                    <strong><?php echo htmlspecialchars((string) $marca); ?></strong>
                    <table style="margin-top: 8px;">
                        <?php $maxMarca = (float) $filas[0]['reparaciones']; ?>
                        <?php foreach (array_slice($filas, 0, 5) as $fila): ?>
                            <tr>
                                <td style="padding: 6px; width: 38%;"><?php echo htmlspecialchars($fila['nombre']); ?></td>
                                <td style="padding: 6px;"><?php echo barra((float) $fila['reparaciones'], $maxMarca); ?></td>
                                <td style="padding: 6px; white-space: nowrap;"><?php echo $fila['tipo'] === 'CONSUMIBLE' ? 'consumible' : htmlspecialchars(formato_cantidad((float) $fila['cantidad'], $fila['unidad'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p>Sin datos en este periodo.</p>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Reparaciones por mes</h3>
    <?php if ($porMes): ?>
        <table style="margin-bottom: 24px;">
            <?php foreach ($porMes as $fila): ?>
                <tr>
                    <td style="width: 25%;"><?php echo htmlspecialchars($fila['mes']); ?></td>
                    <td><?php echo barra((float) $fila['total'], $maxMes); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php else: ?>
        <p>Sin datos en este periodo.</p>
    <?php endif; ?>
</div>

<?php require_once '../includes/pie.php'; ?>
