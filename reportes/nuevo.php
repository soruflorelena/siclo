<?php
// Reporte de falla de un equipo.
require_once __DIR__ . '/../includes/sesion.php';
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if (!isset($_SESSION['usuario_id']) || $_SESSION['rol'] !== 'USUARIO') {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/lectores.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';
$hoy = date('Y-m-d');

try {
    $centros = $pdo->query("SELECT id, nombre FROM centros_trabajo WHERE activo = true ORDER BY nombre")->fetchAll();
} catch (PDOException $e) {
    $error = "Error al cargar centros: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    do {
        $folio = 'R-' . mt_rand(10000, 99999);
        $stmtFolio = $pdo->prepare("SELECT 1 FROM reportes_falla WHERE folio = :folio");
        $stmtFolio->execute(['folio' => $folio]);
    } while ($stmtFolio->fetchColumn());
    $centro_trabajo_id = $_POST['centro_trabajo_id'] ?? '';
    $falla = trim($_POST['falla'] ?? '');
    $numero_ticket = trim($_POST['numero_ticket'] ?? '');

    $serie = strtoupper(trim($_POST['serie'] ?? ''));
    $numero_etiqueta = strtoupper(trim($_POST['numero_etiqueta'] ?? '')); 
    $tipo_conector = $_POST['tipo_conector'] ?? 'USB'; 
    $marca = $_POST['marca'] ?? 'Jeda TTR';
    if ($marca === 'Otro') {
        $marca = trim($_POST['otra_marca'] ?? 'Otra marca');
    }
    $observaciones = trim($_POST['observaciones'] ?? '');

    // Marcas de daño: lista JSON de pares [x, y] en porcentaje
    $marcas = [];
    $marcas_json = json_decode($_POST['marcas'] ?? '[]', true);
    if (is_array($marcas_json)) {
        foreach (array_slice($marcas_json, 0, 20) as $punto) {
            if (!is_array($punto)) {
                continue;
            }
            $punto = array_values($punto);
            if (count($punto) === 2 && is_numeric($punto[0]) && is_numeric($punto[1])) {
                $mx = round((float) $punto[0], 2);
                $my = round((float) $punto[1], 2);
                if ($mx >= 0 && $mx <= 100 && $my >= 0 && $my <= 100) {
                    $marcas[] = [$mx, $my];
                }
            }
        }
    }
    $usuario_id = $_SESSION['usuario_id'];

    $fecha_falla = trim($_POST['fecha_falla'] ?? $hoy);
    $fecha_obj = DateTime::createFromFormat('Y-m-d', $fecha_falla);
    $fecha_valida = $fecha_obj && $fecha_obj->format('Y-m-d') === $fecha_falla;

    if (empty($folio) || empty($centro_trabajo_id) || empty($falla) || empty($serie)) {
        $error = 'Por favor, llena los campos obligatorios.';
    } elseif ($numero_ticket !== '' && !ctype_digit($numero_ticket)) {
        $error = 'El número de ticket solo puede contener números.';
    } elseif (!$fecha_valida) {
        $error = 'La fecha de la falla no es válida.';
    } elseif ($fecha_falla > $hoy) {
        $error = 'La fecha de la falla no puede ser posterior a hoy.';
    } else {
        $stmtVerificar = $pdo->prepare("SELECT estado, centro_trabajo_id FROM lectores WHERE UPPER(numero_serie) = :serie");
        $stmtVerificar->execute(['serie' => $serie]);
        $lectorExistente = $stmtVerificar->fetch();

        $serie_de_etiqueta = null;
        if (!$lectorExistente && $numero_etiqueta !== '') {
            $stmtEtiqueta = $pdo->prepare("SELECT numero_serie FROM lectores WHERE UPPER(numero_etiqueta) = :etiqueta LIMIT 1");
            $stmtEtiqueta->execute(['etiqueta' => $numero_etiqueta]);
            $serie_de_etiqueta = $stmtEtiqueta->fetchColumn() ?: null;
        }

        if ($lectorExistente && (int) $lectorExistente['centro_trabajo_id'] !== (int) $centro_trabajo_id) {
            $error = "El equipo con serie $serie pertenece a otro centro de trabajo y no se puede reportar desde el centro seleccionado. Solo un administrador puede cambiar el centro de un equipo.";
        } elseif ($lectorExistente && in_array($lectorExistente['estado'], ['PENDIENTE RECEPCION', 'EN REVISION', 'REPARADO'])) {
            $error = "El equipo con serie $serie ya tiene un reporte activo y actualmente se encuentra " . str_replace('_', ' ', $lectorExistente['estado']) . ". No se puede duplicar el reporte.";
        } elseif ($serie_de_etiqueta !== null) {
            $error = "La etiqueta $numero_etiqueta pertenece al equipo con serie $serie_de_etiqueta. Si es ese equipo, escribe la serie $serie_de_etiqueta; si no, revisa la etiqueta.";
        } else {
            try {
                $pdo->beginTransaction();

                $stmtLector = $pdo->prepare("SELECT id FROM lectores WHERE UPPER(numero_serie) = :serie LIMIT 1");
                $stmtLector->execute(['serie' => $serie]);
                $lector = $stmtLector->fetch();

                if (!$lector) {
                    $etiqueta_final = $numero_etiqueta !== '' ? $numero_etiqueta : null;
                    
                    $sqlNuevoLector = "INSERT INTO lectores (numero_serie, centro_trabajo_id, tipo_conector, numero_etiqueta, marca) 
                                    VALUES (:serie, :centro_trabajo_id, :tipo_conector, :etiqueta, :marca)";
                    $stmtNuevo = $pdo->prepare($sqlNuevoLector);
                    $stmtNuevo->execute([
                        'serie' => $serie,
                        'centro_trabajo_id' => $centro_trabajo_id,
                        'tipo_conector' => $tipo_conector,
                        'etiqueta' => $etiqueta_final,
                        'marca' => $marca
                    ]);
                    $lector_id = $pdo->lastInsertId();
                    registrar_asignacion($pdo, (int) $lector_id, (int) $centro_trabajo_id, (int) $usuario_id); 
                    
                    $sqlHistorialAlta = "INSERT INTO historial (lector_id, accion, descripcion, usuario_id) 
                                         VALUES (:lector_id, 'ALTA_AUTOMATICA', 'Alta automática al reportar falla', :usuario_id)";
                    $stmtHistorialAlta = $pdo->prepare($sqlHistorialAlta);
                    $stmtHistorialAlta->execute([
                        'lector_id' => $lector_id,
                        'usuario_id' => $usuario_id
                    ]);
                } else {
                    $lector_id = $lector['id'];
                }

                $sqlEstado = "UPDATE lectores SET estado = 'PENDIENTE RECEPCION' WHERE id = :lector_id";
                $stmtEstado = $pdo->prepare($sqlEstado);
                $stmtEstado->execute(['lector_id' => $lector_id]);

                $sqlFalla = "INSERT INTO reportes_falla (folio, numero_ticket, falla, centro_trabajo_id, lector_id, usuario_id, observaciones, fecha_falla) 
                            VALUES (:folio, :numero_ticket, :falla, :centro_trabajo_id, :lector_id, :usuario_id, :observaciones, :fecha_falla)
                            RETURNING id";
                $stmtFalla = $pdo->prepare($sqlFalla);
                $stmtFalla->execute([
                    'folio' => $folio,
                    'numero_ticket' => empty($numero_ticket) ? null : $numero_ticket,
                    'falla' => $falla,
                    'centro_trabajo_id' => $centro_trabajo_id,
                    'lector_id' => $lector_id,
                    'usuario_id' => $usuario_id,
                    'observaciones' => empty($observaciones) ? null : $observaciones,
                    'fecha_falla' => $fecha_falla
                ]);
                $reporte_id = (int) $stmtFalla->fetchColumn();

                $stmtMarca = $pdo->prepare("INSERT INTO reporte_marcas (reporte_id, coordenada_x, coordenada_y, orden)
                                            VALUES (:reporte_id, :x, :y, :orden)");
                foreach ($marcas as $i => [$mx, $my]) {
                    $stmtMarca->execute([
                        'reporte_id' => $reporte_id,
                        'x' => $mx,
                        'y' => $my,
                        'orden' => $i + 1
                    ]);
                }

                $descripcion_historial = "Falla reportada. Folio: $folio. Ticket: " . ($numero_ticket ?: 'N/A')
                    . ". Fecha de la falla: " . date('d/m/Y', strtotime($fecha_falla));
                $sqlHistorial = "INSERT INTO historial (lector_id, accion, descripcion, usuario_id) 
                                 VALUES (:lector_id, 'REPORTE_FALLA', :descripcion, :usuario_id)";
                $stmtHistorial = $pdo->prepare($sqlHistorial);
                $stmtHistorial->execute([
                    'lector_id' => $lector_id,
                    'descripcion' => $descripcion_historial,
                    'usuario_id' => $usuario_id
                ]);

                $pdo->commit();
                $mensaje = "Falla reportada exitosamente con el folio: $folio. El equipo está Pendiente de Recepción.";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Error al registrar la falla: ' . $e->getMessage();
            }
        }
    }
}

$titulo_pagina = 'Registrar Falla - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Registrar Falla de Equipo</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="nuevo.php" autocomplete="off">
        <div class="campo">
            <label for="fecha_dia">Fecha de la falla *</label>
            <div style="display: flex; gap: 8px;">
                <select id="fecha_dia" aria-label="Día" style="flex: 1;"></select>
                <select id="fecha_mes" aria-label="Mes" style="flex: 2;"></select>
                <select id="fecha_anio" aria-label="Año" style="flex: 1.3;"></select>
            </div>
            <small id="aviso_fecha" style="color: #c62828;"></small>
            <input type="hidden" id="fecha_falla" name="fecha_falla" value="<?php echo htmlspecialchars($hoy); ?>">
        </div>
        <div class="campo">
            <label for="numero_ticket">Número de Ticket</label>
            <input type="text" id="numero_ticket" name="numero_ticket" inputmode="numeric" pattern="[0-9]*" title="Solo números" oninput="this.value = this.value.replace(/\D/g, '')">
        </div>
        <div class="campo">
            <label for="serie">Número de Serie del Lector *</label>
            <input type="text" id="serie" name="serie" placeholder="Ingrese la serie exacta" value="<?php echo $error ? htmlspecialchars($serie ?? '') : ''; ?>" autocapitalize="characters" oninput="var s = this.selectionStart, e = this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e);" required>
            <small id="info_equipo" style="display: block; margin-top: 4px;"></small>
        </div>
        <div class="campo">
            <label for="tipo_conector">Tipo de Conector</label>
            <select id="tipo_conector" name="tipo_conector">
                <option value="USB">USB (Por defecto)</option>
                <option value="DB17">DB17</option>
            </select>
        </div>
        <div class="campo">
            <label for="marca">Marca del equipo</label>
            <select id="marca" name="marca" onchange="mostrarCajaOtraMarca(this.value)">
                <option value="Jeda TTR">Jeda TTR</option>
                <option value="Microtex/Electronics">Microtex/Electronics</option>
                <option value="Davad">Davad</option>
                <option value="Intelliprobe">Intelliprobe</option>
                <option value="Otro">Otro (Especificar)</option>
            </select>
        </div>

        <div class="campo" id="div_otra_marca" style="display: none;">
            <label for="otra_marca">Especifique la marca *</label>
            <input type="text" id="otra_marca" name="otra_marca" placeholder="Escriba el nombre de la marca">
        </div>

        <div class="campo" style="margin-top: 20px;">
            <label>Marque con clics en la imagen las áreas dañadas del equipo. Puede marcar varias (Opcional)</label>
            <div id="lienzo_equipo" style="position: relative; display: inline-block; border: 1px solid #ccc; cursor: crosshair; background: #fff; max-width: 100%;">
                <img id="img_conector_interactiva" src="../img/usb.png" alt="Lector Óptico" style="max-width: 400px; height: auto; display: block;">
            </div>
            <div style="margin-top: 6px;">
                <button type="button" id="btn_limpiar_marcas" style="background: #455a64; padding: 4px 10px; font-size: 0.85em;">Limpiar marcas</button>
                <small id="contador_marcas" style="margin-left: 8px; color: #555;">Sin marcas</small>
            </div>
            <input type="hidden" id="marcas" name="marcas" value="[]">
        </div>

        <script>
        function mostrarCajaOtraMarca(valorSeleccionado) {
            var divOculto = document.getElementById('div_otra_marca');
            var inputOtra = document.getElementById('otra_marca');
            if (valorSeleccionado === 'Otro') {
                divOculto.style.display = 'block';
                inputOtra.required = true;
            } else {
                divOculto.style.display = 'none';
                inputOtra.required = false;
                inputOtra.value = '';
            }
        }

        const selectConector = document.getElementById('tipo_conector');
        const imgLienzo = document.getElementById('img_conector_interactiva');
        const lienzo = document.getElementById('lienzo_equipo');
        const inputMarcas = document.getElementById('marcas');
        const btnLimpiar = document.getElementById('btn_limpiar_marcas');
        const contador = document.getElementById('contador_marcas');
        const MAX_MARCAS = 20;
        let marcas = []; // Cada marca es [x%, y%] sobre la imagen

        function actualizarMarcas() {
            lienzo.querySelectorAll('.marca-dano').forEach(function (el) { el.remove(); });
            marcas.forEach(function (p) {
                const m = document.createElement('div');
                m.className = 'marca-dano';
                m.textContent = '\u274C';
                m.style.cssText = 'position: absolute; left: ' + p[0] + '%; top: ' + p[1] + '%; color: red; font-weight: bold; font-size: 28px; transform: translate(-50%, -50%); pointer-events: none; text-shadow: 1px 1px 2px black;';
                lienzo.appendChild(m);
            });
            inputMarcas.value = JSON.stringify(marcas);
            if (marcas.length === 0) {
                contador.textContent = 'Sin marcas';
            } else if (marcas.length === 1) {
                contador.textContent = '1 marca';
            } else {
                contador.textContent = marcas.length + ' marcas' + (marcas.length >= MAX_MARCAS ? ' (máximo)' : '');
            }
        }

        function limpiarMarcas() {
            marcas = [];
            actualizarMarcas();
        }

        selectConector.addEventListener('change', function() {
            if(this.value === 'USB') {
                imgLienzo.src = '../img/usb.png';
            } else {
                imgLienzo.src = '../img/db17.png';
            }
            limpiarMarcas();
        });

        lienzo.addEventListener('click', function(e) {
            if (marcas.length >= MAX_MARCAS) { return; }
            const rect = lienzo.getBoundingClientRect();
            const x = Math.min(100, Math.max(0, ((e.clientX - rect.left) / rect.width) * 100));
            const y = Math.min(100, Math.max(0, ((e.clientY - rect.top) / rect.height) * 100));
            marcas.push([parseFloat(x.toFixed(2)), parseFloat(y.toFixed(2))]);
            actualizarMarcas();
        });

        btnLimpiar.addEventListener('click', limpiarMarcas);
        actualizarMarcas();

        // Selector de fecha (día/mes/año)
        (function () {
            const partes = '<?php echo htmlspecialchars($hoy); ?>'.split('-').map(Number);
            const anioHoy = partes[0], mesHoy = partes[1], diaHoy = partes[2];
            const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
                           'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
            const selDia = document.getElementById('fecha_dia');
            const selMes = document.getElementById('fecha_mes');
            const selAnio = document.getElementById('fecha_anio');
            const oculto = document.getElementById('fecha_falla');
            const aviso = document.getElementById('aviso_fecha');

            // Se puede elegir el año actual y los dos anteriores
            for (let a = anioHoy; a >= anioHoy - 2; a--) {
                selAnio.add(new Option(a, a));
            }
            selAnio.value = anioHoy;

            function reconstruir() {
                const anio = Number(selAnio.value);

                // Meses disponibles (no se permiten meses futuros)
                const mesesMax = (anio === anioHoy) ? mesHoy : 12;
                let mes = Number(selMes.value) || mesHoy;
                if (mes > mesesMax) { mes = mesesMax; }
                selMes.innerHTML = '';
                for (let i = 1; i <= mesesMax; i++) {
                    selMes.add(new Option(MESES[i - 1], i));
                }
                selMes.value = mes;

                // Días disponibles: todos los del mes (28, 29, 30 o 31)
                const diasMax = new Date(anio, mes, 0).getDate();
                let dia = Number(selDia.value) || diaHoy;
                if (dia > diasMax) { dia = diasMax; }
                selDia.innerHTML = '';
                for (let i = 1; i <= diasMax; i++) {
                    selDia.add(new Option(i, i));
                }
                selDia.value = dia;

                // Una fecha posterior a hoy no es válida: se avisa y se bloquea el envío
                const futura = (anio === anioHoy && mes === mesHoy && dia > diaHoy);
                const textoAviso = futura ? 'La fecha de la falla no puede ser posterior a hoy.' : '';
                selDia.setCustomValidity(textoAviso);
                aviso.textContent = textoAviso;

                oculto.value = anio + '-' + String(mes).padStart(2, '0') + '-' + String(dia).padStart(2, '0');
            }

            selAnio.addEventListener('change', reconstruir);
            selMes.addEventListener('change', reconstruir);
            selDia.addEventListener('change', reconstruir);
            reconstruir();
        })();
        </script>

        <div class="campo">
            <label for="numero_etiqueta">Número de Etiqueta</label>
            <input type="text" id="numero_etiqueta" name="numero_etiqueta" value="<?php echo $error ? htmlspecialchars($numero_etiqueta ?? '') : ''; ?>" autocapitalize="characters" oninput="var s = this.selectionStart, e = this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e);">
        </div>
        <div class="campo">
            <label for="centro_trabajo_id">Centro de Trabajo *</label>
            <select id="centro_trabajo_id" name="centro_trabajo_id" required>
                <option value="">-- Seleccione --</option>
                <?php foreach ($centros as $centro): ?>
                    <option value="<?php echo $centro['id']; ?>"><?php echo htmlspecialchars($centro['nombre']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="falla">Descripción de la Falla *</label>
            <textarea id="falla" name="falla" required></textarea>
        </div>
        <div class="campo">
            <label for="observaciones">Observaciones (Opcional)</label>
            <textarea id="observaciones" name="observaciones"></textarea>
        </div>
        <button type="submit">Registrar Falla</button>
    </form>
    <script>
    // Si el equipo ya está registrado (por serie o por etiqueta), se llenan sus datos
    (function () {
        const campoSerie = document.getElementById('serie');
        const campoEtiqueta = document.getElementById('numero_etiqueta');
        const info = document.getElementById('info_equipo');
        const marcasLista = ['Jeda TTR', 'Microtex/Electronics', 'Davad', 'Intelliprobe'];

        function buscar(param, valor) {
            valor = valor.trim();
            if (valor === '') { info.textContent = ''; return; }
            fetch('buscar_lector.php?' + param + '=' + encodeURIComponent(valor) + '&t=' + window.SICLO_T)
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.encontrado) {
                        if (param === 'serie') {
                            info.style.color = '#555';
                            info.textContent = 'Equipo no registrado: se dará de alta al enviar el reporte.';
                        }
                        return;
                    }
                    campoSerie.value = d.numero_serie;
                    campoEtiqueta.value = d.numero_etiqueta || '';
                    const conector = document.getElementById('tipo_conector');
                    if (d.tipo_conector && conector.value !== d.tipo_conector) {
                        conector.value = d.tipo_conector;
                        conector.dispatchEvent(new Event('change'));
                    }
                    const marca = document.getElementById('marca');
                    if (d.marca) {
                        if (marcasLista.indexOf(d.marca) !== -1) {
                            marca.value = d.marca;
                            mostrarCajaOtraMarca(d.marca);
                        } else {
                            marca.value = 'Otro';
                            mostrarCajaOtraMarca('Otro');
                            document.getElementById('otra_marca').value = d.marca;
                        }
                    }
                    document.getElementById('centro_trabajo_id').value = d.centro_trabajo_id;
                    info.style.color = '#2e7d32';
                    info.textContent = 'Equipo registrado: serie ' + d.numero_serie
                        + (d.numero_etiqueta ? ', etiqueta ' + d.numero_etiqueta : '') + ' (' + d.centro + ').';
                })
                .catch(function () {});
        }

        campoSerie.addEventListener('change', function () { buscar('serie', this.value); });
        campoEtiqueta.addEventListener('change', function () {
            if (this.value.trim() !== '') { buscar('etiqueta', this.value); }
        });
    })();
    </script>
</div>

<?php require_once '../includes/pie.php'; ?>