<?php
// Panel principal con las opciones de cada rol.
require_once __DIR__ . '/includes/sesion.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

$titulo_pagina = 'Panel Principal - SICLO';

$materiales_bajos = 0;
if (in_array($_SESSION['rol'], ['ADMINISTRADOR', 'TECNICO'], true)) {
    try {
        require_once 'config/base_datos.php';
        $materiales_bajos = (int) obtener_conexion()
            ->query("SELECT COUNT(*) FROM materiales WHERE activo = TRUE AND minimo > 0 AND existencia <= minimo")
            ->fetchColumn();
    } catch (Throwable $e) {
        $materiales_bajos = 0;
    }
}

require_once 'includes/encabezado.php';
?>

<h2>Menú de Opciones</h2>

<?php if ($materiales_bajos > 0): ?>
    <p style="color: #bf360c; font-weight: bold; padding: 10px; background-color: #fff3e0; border-radius: 4px;">
        ⚠ <?php echo $materiales_bajos; ?> <?php echo $materiales_bajos === 1 ? 'material tiene' : 'materiales tienen'; ?> existencia en el mínimo o por debajo.
        <a href="reparaciones/materiales.php?orden=alerta&dir=desc">Ver catálogo</a>
    </p>
<?php endif; ?>

<div style="display: flex; gap: 20px; flex-wrap: wrap;">

    <div class="contenedor" style="flex: 1; min-width: 200px;">
        <h3 style="border-bottom: 2px solid #0288d1; padding-bottom: 10px; margin-bottom: 20px; color: #1a237e;">Panel de Control</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">

            <?php if ($_SESSION['rol'] === 'ADMINISTRADOR'): ?>
                <div class="tarjeta-panel">
                    <h4>Inventario</h4>
                    <a href="lectores/listado.php" class="btn-panel btn-blue">Ver Inventario Total</a>
                    <a href="lectores/nuevo.php" class="btn-panel btn-teal">Alta de Lector Nuevo</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Recepciones</h4>
                    <a href="lectores/recepcion.php" class="btn-panel btn-orange">Recibir Equipo Dañado</a>
                    <a href="lectores/devolucion.php" class="btn-panel btn-green">Devolver Equipo Reparado</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Control y Bajas</h4>
                    <a href="lectores/baja.php" class="btn-panel btn-red">Dar de Baja un Equipo</a>
                    <a href="historial/general.php" class="btn-panel btn-dark">Historial General</a>
                    <a href="indicadores.php" class="btn-panel btn-blue">Indicadores</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Reparaciones y Materiales</h4>
                    <a href="reparaciones/historial.php" class="btn-panel btn-dark">Historial de Reparaciones</a>
                    <a href="reparaciones/indicadores.php" class="btn-panel btn-blue">Indicadores de Materiales</a>
                    <a href="reparaciones/materiales.php" class="btn-panel btn-teal">Catálogo de Materiales</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Usuarios</h4>
                    <a href="usuarios/listado.php" class="btn-panel btn-dark">Gestionar Usuarios</a>
                    <a href="usuarios/nuevo.php" class="btn-panel btn-teal">Nuevo Usuario</a>
                </div>
            <?php endif; ?>

            <?php if ($_SESSION['rol'] === 'TECNICO'): ?>
                <div class="tarjeta-panel">
                    <h4>Inventario</h4>
                    <a href="lectores/listado.php" class="btn-panel btn-blue">Consultar Inventario</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Recepciones</h4>
                    <a href="lectores/recepcion.php" class="btn-panel btn-orange">Recibir Equipo Dañado</a>
                    <a href="lectores/devolucion.php" class="btn-panel btn-green">Devolver Equipo Reparado</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Reparaciones</h4>
                    <a href="reparaciones/nueva.php" class="btn-panel btn-orange">Registrar Reparación</a>
                    <a href="reparaciones/historial.php" class="btn-panel btn-dark">Historial de Reparaciones</a>
                </div>

                <div class="tarjeta-panel">
                    <h4>Materiales</h4>
                    <a href="reparaciones/materiales.php" class="btn-panel btn-teal">Catálogo de Materiales</a>
                    <a href="reparaciones/indicadores.php" class="btn-panel btn-blue">Indicadores de Materiales</a>
                </div>
            <?php endif; ?>

            <?php if ($_SESSION['rol'] === 'USUARIO'): ?>
                <div class="tarjeta-panel">
                    <h4>Reportes de Falla</h4>
                    <a href="reportes/nuevo.php" class="btn-panel btn-orange">Registrar Falla</a>
                    <a href="reportes/historial.php" class="btn-panel btn-dark">Mi Historial de Fallas</a>
                </div>
            <?php endif; ?>

        </div>
    </div>

</div>

<?php
require_once 'includes/pie.php';
?>