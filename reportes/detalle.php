<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php");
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
$es_personal = in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true);
$url_volver = $es_personal ? '../historial/lector.php?id=' . (int) $d['lector_id'] : 'historial.php';
$folio_url = urlencode($d['folio']);

$titulo_pagina = 'Reporte ' . $d['folio'] . ' - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 900px; margin: 0 auto;">
    <a href="<?php echo $url_volver; ?>" class="boton-volver">← Volver</a>
    <h2>Reporte de falla <?php echo h($d['folio']); ?></h2>

    <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
        <button type="button" data-formato="formato_recepcion.php?folio=<?php echo $folio_url; ?>"
                style="background: #0288d1; padding: 8px 14px;">Descargar reporte de falla (PDF)</button>
        <?php if ($es_personal): ?>
            <button type="button" data-formato="formato_entrega.php?folio=<?php echo $folio_url; ?>"
                    style="background: #388e3c; padding: 8px 14px;">Descargar formato de entrega (PDF)</button>
        <?php endif; ?>
    </div>

    <h3 style="color: #1a237e;">Datos del reporte</h3>
    <table>
        <tr><th style="width: 30%; text-align: left;">Equipo (serie)</th><td><?php echo h($d['numero_serie']); ?></td></tr>
        <tr><th style="text-align: left;">Inventario / etiqueta</th><td><?php echo h($d['numero_etiqueta'] ?? 'N/A'); ?></td></tr>
        <tr><th style="text-align: left;">Marca y conector</th><td><?php echo h(trim(($d['marca'] ?? '') . ' · ' . $d['tipo_conector'], ' ·')); ?></td></tr>
        <tr><th style="text-align: left;">Centro de trabajo</th><td><?php echo h($d['centro']); ?></td></tr>
        <tr><th style="text-align: left;">Ticket en mesa de servicio</th><td><?php echo h($d['numero_ticket'] ?? 'N/A'); ?></td></tr>
        <tr><th style="text-align: left;">Fecha de la falla</th><td><?php echo h(fecha_corta($d['fecha_falla'])); ?></td></tr>
        <tr><th style="text-align: left;">Registrado el</th><td><?php echo h(fecha_corta($d['creado_en'], true)); ?></td></tr>
        <tr><th style="text-align: left;">Reportó</th><td><?php echo h(nombre_o_rpe($d['nombre_reporta'], $d['rpe_reporta'])); ?> (RPE <?php echo h($d['rpe_reporta']); ?>)</td></tr>
        <tr><th style="text-align: left;">Falla reportada</th><td><?php echo nl2br(h($d['falla'])); ?></td></tr>
        <tr><th style="text-align: left;">Observaciones</th><td><?php echo nl2br(h($d['observaciones'] ?? 'Sin observaciones')); ?></td></tr>
    </table>

    <h3 style="color: #1a237e;">Daño marcado en el equipo</h3>
    <div style="position: relative; display: inline-block; border: 1px solid #ccc; line-height: 0; max-width: 100%;">
        <img src="<?php echo imagen_conector($d['tipo_conector']); ?>" alt="Lector" style="max-width: 360px; display: block;">
        <?php foreach ($reporte['marcas'] as $marca): ?>
            <div style="position: absolute; left: <?php echo (float) $marca['coordenada_x']; ?>%; top: <?php echo (float) $marca['coordenada_y']; ?>%; color: red; font-weight: bold; font-size: 28px; line-height: 1; transform: translate(-50%, -50%); text-shadow: 1px 1px 2px black;">❌</div>
        <?php endforeach; ?>
    </div>
    <p><?php echo count($reporte['marcas']) === 0 ? 'No se marcaron áreas dañadas.' : count($reporte['marcas']) . (count($reporte['marcas']) === 1 ? ' área marcada.' : ' áreas marcadas.'); ?></p>

    <h3 style="color: #1a237e;">Recepción en TIC</h3>
    <?php if (!empty($d['recepcion_fecha'])): ?>
        <table>
            <tr><th style="width: 30%; text-align: left;">Fecha de recepción</th><td><?php echo h(fecha_corta($d['recepcion_fecha'], true)); ?></td></tr>
            <tr><th style="text-align: left;">Recibió en TIC</th><td><?php echo h(nombre_o_rpe($d['nombre_entrega'], $d['recepcion_rpe_entrega'])); ?> (RPE <?php echo h($d['recepcion_rpe_entrega']); ?>)</td></tr>
            <tr><th style="text-align: left;">Registró en el sistema</th><td><?php echo h(nombre_o_rpe($d['nombre_recibe_tic'], $d['rpe_recibe_tic'])); ?></td></tr>
        </table>
    <?php else: ?>
        <p>Pendiente de recepción.</p>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Reparación</h3>
    <?php if (count($reporte['reparaciones']) > 0): ?>
        <?php foreach ($reporte['reparaciones'] as $rep): ?>
            <table style="margin-bottom: 12px;">
                <tr><th style="width: 30%; text-align: left;">Fecha y técnico</th><td><?php echo h(fecha_corta($rep['creado_en'], true)); ?> · <?php echo h($rep['tecnico']); ?></td></tr>
                <tr><th style="text-align: left;">Resultado</th><td><?php echo h(texto_resultado_reparacion($rep['resultado'])); ?></td></tr>
                <tr><th style="text-align: left;">Diagnóstico</th><td><?php echo nl2br(h($rep['diagnostico'])); ?></td></tr>
                <?php if (!empty($rep['trabajo_realizado'])): ?>
                    <tr><th style="text-align: left;">Trabajo realizado</th><td><?php echo nl2br(h($rep['trabajo_realizado'])); ?></td></tr>
                <?php endif; ?>
                <?php if ($rep['resultado'] === 'GARANTIA' && !empty($rep['proveedor'])): ?>
                    <tr><th style="text-align: left;">Proveedor</th><td><?php echo h($rep['proveedor']); ?><?php echo !empty($rep['folio_garantia']) ? ' · Folio ' . h($rep['folio_garantia']) : ''; ?></td></tr>
                <?php endif; ?>
                <?php if (count($rep['materiales']) > 0): ?>
                    <tr><th style="text-align: left;">Materiales</th><td><?php echo h(implode(', ', $rep['materiales'])); ?></td></tr>
                <?php endif; ?>
            </table>
        <?php endforeach; ?>
    <?php else: ?>
        <p>Sin reparación registrada.</p>
    <?php endif; ?>

    <h3 style="color: #1a237e;">Entrega del equipo reparado</h3>
    <?php if (!empty($d['devolucion_fecha'])): ?>
        <table>
            <tr><th style="width: 30%; text-align: left;">Fecha de entrega</th><td><?php echo h(fecha_corta($d['devolucion_fecha'], true)); ?></td></tr>
            <tr><th style="text-align: left;">Recibió el equipo</th><td><?php echo h(nombre_o_rpe($d['nombre_receptor'], $d['devolucion_rpe_recibe'])); ?> (RPE <?php echo h($d['devolucion_rpe_recibe']); ?>)</td></tr>
            <tr><th style="text-align: left;">Entregó en TIC</th><td><?php echo h(nombre_o_rpe($d['nombre_devuelve_tic'], $d['rpe_devuelve_tic'])); ?></td></tr>
            <?php if (!empty($d['devolucion_detalles'])): ?>
                <tr><th style="text-align: left;">Detalles</th><td><?php echo nl2br(h($d['devolucion_detalles'])); ?></td></tr>
            <?php endif; ?>
        </table>
    <?php else: ?>
        <p>Pendiente de entrega.</p>
    <?php endif; ?>
</div>

<script src="../js/descargar_pdf.js"></script>
<script>sicloBotonesPDF();</script>

<?php require_once '../includes/pie.php'; ?>
