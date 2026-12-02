<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || !in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true)) {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/estado.php';
require_once '../includes/reportes.php';
$pdo = obtener_conexion();

$reporte = cargar_reporte($pdo, trim($_GET['folio'] ?? ''));
if (!$reporte || !puede_ver_reporte($reporte['datos'])) {
    die("Reporte no encontrado.");
}
$d = $reporte['datos'];

$entregado = !empty($d['devolucion_fecha']);
$actividades = actividades_realizadas($reporte['reparaciones'], $d['devolucion_detalles']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Entrega de equipo reparado <?php echo h($d['folio']); ?></title>
    <link rel="stylesheet" href="../includes/formatos.css">
</head>
<body>
    <div class="barra-herramientas">
        <button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button>
        <a href="detalle.php?folio=<?php echo urlencode($d['folio']); ?>">← Volver al reporte</a>
        <span>En la ventana de impresión elige "Guardar como PDF" como destino.</span>
    </div>

    <div class="hoja">
        <p class="identificacion">
            Folio <?php echo h($d['folio']); ?> · Serie <?php echo h($d['numero_serie']); ?>
            <?php if (!empty($d['numero_etiqueta'])): ?> · Inventario <?php echo h($d['numero_etiqueta']); ?><?php endif; ?>
        </p>

        <table class="cabecera-entrega">
            <tr><td>PARA LLENADO EXCLUSIVO POR PARTE DE PERSONAL DE TIC’S<br>ENTREGA DEL EQUIPO REPARADO AL ÁREA RESPONSABLE</td></tr>
            <tr>
                <td class="actividades" style="text-align: left; font-weight: normal;">
                    <span class="etiqueta">ACTIVIDADES REALIZADAS:</span><br>
                    <?php echo nl2br(h($actividades)); ?>
                </td>
            </tr>
        </table>

        <p class="sec">RECIBÍ EQUIPO REPARADO:</p>
        <div class="caja-dato"><span class="etiqueta">FECHA:</span> <?php echo h(fecha_corta($d['devolucion_fecha'])); ?></div>
        <div class="caja-dato"><span class="etiqueta">RPE:</span> <?php echo h($d['devolucion_rpe_recibe']); ?></div>
        <div class="caja-dato"><span class="etiqueta">NOMBRE:</span> <?php echo h($d['nombre_receptor']); ?></div>
        <div class="caja-dato caja-firma"><span class="etiqueta">FIRMA:</span></div>

        <p class="sec">ENTREGA EN TIC’S:</p>
        <div class="campo-linea"><span>FECHA:</span><span><?php echo h(fecha_corta($d['devolucion_fecha'])); ?></span></div>
        <div class="campo-linea"><span>NOMBRE:</span><span><?php echo h($entregado ? nombre_o_rpe($d['nombre_devuelve_tic'], $d['rpe_devuelve_tic']) : ''); ?></span></div>
        <div class="campo-linea"><span>FIRMA:</span><span></span></div>
    </div>

    <?php if (isset($_GET['imprimir'])): ?>
        <script>window.addEventListener('load', function () { window.print(); });</script>
    <?php endif; ?>
</body>
</html>
