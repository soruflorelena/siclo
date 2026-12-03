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
<body data-pdf="<?php echo h(nombre_pdf('Entrega_equipo_', $d)); ?>">
    <div class="barra-herramientas">
        <button type="button" onclick="sicloDescargarPDF(this)">Descargar PDF</button>
        <button type="button" class="secundario" onclick="window.print()">Imprimir</button>
        <a href="detalle.php?folio=<?php echo urlencode($d['folio']); ?>">← Volver al reporte</a>
    </div>

    <div class="hoja">
        <div class="cabecera-formato">
            <img src="../img/logo.png" alt="Gobierno de México - CFE">
            <span><strong>FECHA:</strong> <?php echo h(fecha_corta($entregado ? $d['devolucion_fecha'] : date('Y-m-d'))); ?></span>
        </div>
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

    <script src="../js/html2pdf.bundle.min.js"></script>
    <script src="../js/descargar_pdf.js"></script>
    <?php if (isset($_GET['descargar'])): ?>
        <script>
            window.addEventListener('load', function () {
                if (window.parent !== window) {
                    sicloGenerarParaPadre();
                } else {
                    sicloDescargarPDF();
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>
