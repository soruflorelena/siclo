<?php
function h(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function fecha_corta(?string $fecha, bool $con_hora = false): string
{
    return $fecha ? date($con_hora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($fecha)) : '';
}

function nombre_o_rpe(?string $nombre, ?string $rpe): string
{
    return trim((string) $nombre) !== '' ? (string) $nombre : (string) $rpe;
}

/** Carga un reporte con los datos del equipo, la recepción, las reparaciones y la devolución. */
function cargar_reporte(PDO $pdo, string $folio): ?array
{
    $stmt = $pdo->prepare("SELECT r.id, r.folio, r.numero_ticket, r.falla, r.observaciones, r.fecha_falla, r.creado_en,
                                  r.usuario_id, r.lector_id,
                                  r.recepcion_fecha, r.recepcion_rpe_entrega,
                                  r.devolucion_fecha, r.devolucion_rpe_recibe, r.devolucion_detalles,
                                  l.numero_serie, l.numero_etiqueta, l.marca, l.tipo_conector,
                                  c.nombre AS centro,
                                  u.rpe AS rpe_reporta, u.nombre AS nombre_reporta,
                                  ur.rpe AS rpe_recibe_tic, ur.nombre AS nombre_recibe_tic,
                                  ud.rpe AS rpe_devuelve_tic, ud.nombre AS nombre_devuelve_tic,
                                  ue.nombre AS nombre_entrega,
                                  uc.nombre AS nombre_receptor
                             FROM reportes_falla r
                             JOIN lectores l ON l.id = r.lector_id
                             JOIN centros_trabajo c ON c.id = r.centro_trabajo_id
                             JOIN usuarios u ON u.id = r.usuario_id
                             LEFT JOIN usuarios ur ON ur.id = r.recepcion_usuario_id
                             LEFT JOIN usuarios ud ON ud.id = r.devolucion_usuario_id
                             LEFT JOIN usuarios ue ON UPPER(ue.rpe) = UPPER(r.recepcion_rpe_entrega)
                             LEFT JOIN usuarios uc ON uc.rpe = r.devolucion_rpe_recibe
                            WHERE r.folio = :folio");
    $stmt->execute(['folio' => $folio]);
    $datos = $stmt->fetch();
    if (!$datos) {
        return null;
    }

    $stmtMarcas = $pdo->prepare("SELECT coordenada_x, coordenada_y FROM reporte_marcas WHERE reporte_id = :id ORDER BY orden, id");
    $stmtMarcas->execute(['id' => $datos['id']]);

    $stmtRep = $pdo->prepare("SELECT p.id, p.creado_en, p.resultado, p.diagnostico, p.trabajo_realizado,
                                     p.proveedor, p.folio_garantia, COALESCE(NULLIF(u.nombre, ''), u.rpe) AS tecnico
                                FROM reparaciones p
                                JOIN usuarios u ON u.id = p.tecnico_id
                               WHERE p.reporte_id = :id
                               ORDER BY p.creado_en, p.id");
    $stmtRep->execute(['id' => $datos['id']]);
    $reparaciones = $stmtRep->fetchAll();

    $stmtMat = $pdo->prepare("SELECT m.nombre, m.tipo, m.unidad, rm.cantidad
                                FROM reparacion_materiales rm
                                JOIN materiales m ON m.id = rm.material_id
                               WHERE rm.reparacion_id = :id
                               ORDER BY m.nombre");
    foreach ($reparaciones as $i => $rep) {
        $stmtMat->execute(['id' => $rep['id']]);
        $lista = [];
        foreach ($stmtMat->fetchAll() as $mat) {
            $lista[] = $mat['tipo'] === 'CONSUMIBLE'
                ? $mat['nombre']
                : $mat['nombre'] . ' (' . formato_cantidad((float) $mat['cantidad'], $mat['unidad']) . ')';
        }
        $reparaciones[$i]['materiales'] = $lista;
    }

    return ['datos' => $datos, 'marcas' => $stmtMarcas->fetchAll(), 'reparaciones' => $reparaciones];
}

/** El personal de TIC ve todos los reportes; un usuario solo los suyos. */
function puede_ver_reporte(array $datos): bool
{
    if (in_array($_SESSION['rol'] ?? '', ['ADMINISTRADOR', 'TECNICO'], true)) {
        return true;
    }
    return (int) $datos['usuario_id'] === (int) ($_SESSION['usuario_id'] ?? 0);
}

/** Nombre del archivo PDF de un formato, por ejemplo "Reporte_falla_RF-2026-0001_ABC123.pdf". */
function nombre_pdf(string $prefijo, array $datos): string
{
    $partes = $prefijo . $datos['folio'] . '_' . $datos['numero_serie'];
    return (preg_replace('/[^A-Za-z0-9_-]+/', '-', $partes) ?? 'formato') . '.pdf';
}

function imagen_conector(string $tipo): string
{
    return $tipo === 'DB17' ? '../img/db17.png' : '../img/usb.png';
}

function texto_resultado_reparacion(string $resultado): string
{
    switch ($resultado) {
        case 'REPARADO':    return 'Reparado en TIC';
        case 'GARANTIA':    return 'Garantía';
        case 'IRREPARABLE': return 'Irreparable';
        default:            return $resultado;
    }
}

/** Texto de "Actividades realizadas" del formato de entrega. */
function actividades_realizadas(array $reparaciones, ?string $detalles): string
{
    $partes = [];
    foreach ($reparaciones as $rep) {
        $linea = 'Diagnóstico: ' . $rep['diagnostico'];
        if ($rep['resultado'] === 'GARANTIA') {
            $linea .= "\nReparado por garantía"
                . (!empty($rep['proveedor']) ? ' del proveedor ' . $rep['proveedor'] : '')
                . (!empty($rep['folio_garantia']) ? ' (folio ' . $rep['folio_garantia'] . ')' : '') . '.';
        } elseif ($rep['resultado'] === 'IRREPARABLE') {
            $linea .= "\nEl equipo se dictaminó como irreparable.";
        }
        if (!empty($rep['trabajo_realizado'])) {
            $linea .= "\nTrabajo realizado: " . $rep['trabajo_realizado'];
        }
        if (count($rep['materiales']) > 0) {
            $linea .= "\nMateriales: " . implode(', ', $rep['materiales']) . '.';
        }
        $partes[] = $linea;
    }
    if (trim((string) $detalles) !== '') {
        $partes[] = 'Detalles de la entrega: ' . $detalles;
    }
    return implode("\n\n", $partes);
}
