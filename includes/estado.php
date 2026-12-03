<?php
// Textos y colores de estados, acciones, resultados y materiales.
function formato_estado(string $estado): string
{
    return ucwords(strtolower(str_replace('_', ' ', $estado)));
}

function color_estado(string $estado): string
{
    switch (str_replace('_', ' ', $estado)) {
        case 'ACTIVO':              return '#1b5e20';
        case 'PENDIENTE RECEPCION': return '#bf360c';
        case 'EN REVISION':         return '#01579b';
        case 'REPARADO':            return '#00695c';
        case 'BAJA':                return '#b71c1c';
        default:                    return '#333333';
    }
}

function formato_accion(string $accion): string
{
    $nombres = [
        'ALTA_AUTOMATICA'   => 'Alta automática',
        'REPORTE_FALLA'     => 'Reporte de falla',
        'RECEPCION_EQUIPO'  => 'Recepción de equipo',
        'REPARACION_EQUIPO' => 'Reparación de equipo',
        'DEVOLUCION_EQUIPO' => 'Devolución de equipo',
        'EDICION_EQUIPO'    => 'Edición de equipo',
        'BAJA_EQUIPO'       => 'Baja de equipo',
    ];
    return $nombres[strtoupper(trim($accion))] ?? ucfirst(strtolower(str_replace('_', ' ', $accion)));
}

/** Unidades de medida de los materiales: clave => [nombre, abreviatura]. */
function unidades_material(): array
{
    return [
        'PZA' => ['Pieza', 'pza'],
        'ENV' => ['Envase (lata, frasco)', 'env'],
        'PAQ' => ['Paquete', 'paq'],
        'ROL' => ['Rollo', 'rollo'],
    ];
}

/** Tipos de material: las refacciones se descuentan al usarse y los consumibles cuando se terminan. */
function tipos_material(): array
{
    return [
        'REFACCION'  => 'Refacción',
        'CONSUMIBLE' => 'Consumible',
    ];
}

/** Lee una cantidad entera (solo dígitos). Devuelve null si el texto no es un entero válido. */
function leer_entero($valor): ?int
{
    $texto = trim((string) $valor);
    if ($texto === '' || !ctype_digit($texto) || strlen($texto) > 5) {
        return null;
    }
    return (int) $texto;
}

function abreviatura_unidad(string $unidad): string
{
    return unidades_material()[$unidad][1] ?? strtolower($unidad);
}

/** Cantidad con su unidad, por ejemplo "2 pza". */
function formato_cantidad(float $cantidad, string $unidad, int $decimales = 2): string
{
    $texto = rtrim(rtrim(number_format($cantidad, $decimales, '.', ''), '0'), '.');
    return $texto . ' ' . abreviatura_unidad($unidad);
}

function recortar_texto(string $texto, int $largo): string
{
    $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($texto, 0, $largo, '…', 'UTF-8');
    }
    return strlen($texto) > $largo ? substr($texto, 0, $largo) . '…' : $texto;
}
