<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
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

$recibido = !empty($d['recepcion_fecha']);
if ($recibido) {
    $entrega_fecha = fecha_corta($d['recepcion_fecha']);
    $entrega_rpe = (string) $d['recepcion_rpe_entrega'];
    $entrega_nombre = (string) $d['nombre_entrega'];
} else {
    $entrega_fecha = '';
    $entrega_rpe = $d['rpe_reporta'];
    $entrega_nombre = (string) $d['nombre_reporta'];
}

$marcas_por_conector = [
    'USB'  => ['Jeda TTR', 'Microtex/Electronics'],
    'DB17' => ['Davad', 'Intelliprobe'],
];
$marca_equipo = trim((string) $d['marca']);

function casilla(bool $marcada, string $texto): string
{
    return '( ' . ($marcada ? 'X' : '&nbsp;&nbsp;') . ' ) ' . $texto;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de falla <?php echo h($d['folio']); ?></title>
    <link rel="stylesheet" href="../includes/formatos.css">
</head>
<body data-pdf="<?php echo h(nombre_pdf('Reporte_falla_', $d)); ?>">
    <div class="barra-herramientas">
        <button type="button" onclick="sicloDescargarPDF(this)">Descargar PDF</button>
        <button type="button" class="secundario" onclick="window.print()">Imprimir</button>
        <a href="detalle.php?folio=<?php echo urlencode($d['folio']); ?>">← Volver al reporte</a>
    </div>

    <div class="hoja">
        <div class="cabecera-formato">
            <img src="../img/logo.png" alt="Gobierno de México - CFE">
            <span><strong>FECHA:</strong> <?php echo h(fecha_corta($d['creado_en'])); ?></span>
        </div>
        <p class="titulo">REPORTE DE FALLA DE LECTOR ÓPTICO PARA TERMINAL PORTÁTIL / TABLET</p>
        <p class="subtitulo">FORMATO DE ENTREGA DE EQUIPO PARA INGRESO A LABORATORIO DE TIC’S</p>

        <table>
            <tr>
                <th style="width: 12%;">SERIE</th>
                <th style="width: 17%;">INVENTARIO</th>
                <th style="width: 24%;">AGENCIA / OFICINA</th>
                <th>NÚMERO DE TICKET EN MESA DE SERVICIO</th>
            </tr>
            <tr>
                <td class="dato"><?php echo h($d['numero_serie']); ?></td>
                <td class="dato"><?php echo h($d['numero_etiqueta']); ?></td>
                <td class="dato"><?php echo h($d['centro']); ?></td>
                <td class="dato"><?php echo h($d['numero_ticket']); ?></td>
            </tr>
        </table>

        <div class="barra">ESTATUS DEL EQUIPO</div>
        <div class="caja"><span class="etiqueta">FALLA REPORTADA:</span> <?php echo nl2br(h($d['falla'])); ?></div>

        <p class="sec">ESTATUS DEL EQUIPO:</p>
        <p class="centro" style="margin: 0 0 6px;">Marque con X en la siguiente imagen, las áreas dañadas del equipo (rotas o deterioradas)</p>

        <table class="conectores">
            <tr><th>USB</th><th>DB17</th></tr>
            <tr>
                <?php foreach ($marcas_por_conector as $tipo => $lista): ?>
                    <?php
                    $es_este = $d['tipo_conector'] === $tipo;
                    $marcada = null;
                    foreach ($lista as $nombre_marca) {
                        if ($es_este && strcasecmp($nombre_marca, $marca_equipo) === 0) {
                            $marcada = $nombre_marca;
                        }
                    }
                    $otra = ($es_este && $marca_equipo !== '' && $marcada === null) ? $marca_equipo : '';
                    ?>
                    <td class="marcas">
                        <?php foreach ($lista as $nombre_marca): ?>
                            <?php echo casilla($marcada === $nombre_marca, h($nombre_marca)); ?><br>
                        <?php endforeach; ?>
                        <?php echo casilla($otra !== '', 'Otro: ' . ($otra !== '' ? '<u>' . h($otra) . '</u>' : '______________')); ?>
                    </td>
                <?php endforeach; ?>
            </tr>
            <tr>
                <?php foreach ($marcas_por_conector as $tipo => $lista): ?>
                    <td class="imagen">
                        <div class="lienzo">
                            <img src="<?php echo imagen_conector($tipo); ?>" alt="<?php echo h($tipo); ?>">
                            <?php if ($d['tipo_conector'] === $tipo): ?>
                                <?php foreach ($reporte['marcas'] as $marca): ?>
                                    <span class="equis" style="left: <?php echo (float) $marca['coordenada_x']; ?>%; top: <?php echo (float) $marca['coordenada_y']; ?>%;">X</span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                <?php endforeach; ?>
            </tr>
        </table>

        <p style="margin: 14px 0 4px;">Observaciones:</p>
        <div class="lineas">
            <div><?php echo nl2br(h($d['observaciones'])); ?></div>
            <div></div>
        </div>

        <div class="barra">RESPONSABLE DE ENTREGA</div>
        <table class="firmas" style="margin-top: 12px;">
            <tr><th>FECHA</th><th>RPE</th><th>NOMBRE</th><th>FIRMA</th></tr>
            <tr>
                <td class="centro"><?php echo h($entrega_fecha); ?></td>
                <td class="centro"><?php echo h($entrega_rpe); ?></td>
                <td class="centro"><?php echo h($entrega_nombre); ?></td>
                <td></td>
            </tr>
        </table>

        <div class="barra">RECEPCIÓN EN TIC’S</div>
        <div class="campo-linea"><span>FECHA:</span><span><?php echo h(fecha_corta($d['recepcion_fecha'])); ?></span></div>
        <div class="campo-linea"><span>NOMBRE:</span><span><?php echo h($recibido ? nombre_o_rpe($d['nombre_recibe_tic'], $d['rpe_recibe_tic']) : ''); ?></span></div>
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
