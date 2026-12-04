<?php
// Gestión de usuarios.
require_once __DIR__ . '/../includes/sesion.php';
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || $_SESSION['rol'] !== 'ADMINISTRADOR') {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/usuarios.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';
$roles = roles_usuario();
$yo = (int) $_SESSION['usuario_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        $stmt = $pdo->prepare("SELECT rpe, rol, activo FROM usuarios WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $objetivo = $stmt->fetch();

        if (!$objetivo) {
            $error = 'El usuario no existe.';
        } elseif ($id === $yo) {
            $error = 'No puedes eliminar ni desactivar tu propia cuenta.';
        } elseif ($accion === 'eliminar' || ($accion === 'estado' && ($_POST['activo'] ?? '') === '0')) {
            if ($objetivo['rol'] === 'ADMINISTRADOR' && $objetivo['activo'] && otros_administradores_activos($pdo, $id) === 0) {
                $error = 'Debe quedar al menos un administrador activo.';
            } elseif ($accion === 'eliminar') {
                $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $mensaje = 'Usuario ' . $objetivo['rpe'] . ' eliminado.';
            } else {
                $stmt = $pdo->prepare("UPDATE usuarios SET activo = FALSE, actualizado_en = CURRENT_TIMESTAMP WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $mensaje = 'Usuario ' . $objetivo['rpe'] . ' desactivado. Ya no puede iniciar sesión.';
            }
        } elseif ($accion === 'estado') {
            $stmt = $pdo->prepare("UPDATE usuarios SET activo = TRUE, actualizado_en = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $mensaje = 'Usuario ' . $objetivo['rpe'] . ' activado.';
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23503') {
            $error = 'El usuario tiene reportes, movimientos o reparaciones registrados y no se puede eliminar. Desactívalo para que ya no pueda iniciar sesión.';
        } else {
            $error = 'Error: ' . $e->getMessage();
        }
    }
}

$busqueda = trim($_GET['busqueda'] ?? '');
$usuarios = [];
try {
    $sql = "SELECT id, rpe, nombre, rol, activo, creado_en FROM usuarios";
    $params = [];
    if ($busqueda !== '') {
        $sql .= " WHERE rpe ILIKE :busqueda OR nombre ILIKE :busqueda";
        $params['busqueda'] = '%' . $busqueda . '%';
    }
    $sql .= " ORDER BY activo DESC, rol, rpe";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $usuarios = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Error al cargar los usuarios: ' . $e->getMessage();
}

$titulo_pagina = 'Usuarios - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor">
    <a href="../panel.php" class="boton-volver">← Volver al Panel</a>
    <h2>Usuarios</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 10px; flex-wrap: wrap;">
        <form method="GET" action="listado.php" style="display: flex; gap: 10px; flex: 1; margin: 0; min-width: 260px;">
            <input type="text" name="busqueda" placeholder="Buscar por RPE o nombre..." value="<?php echo htmlspecialchars($busqueda); ?>" style="flex: 1;">
            <button type="submit">Buscar</button>
            <a href="listado.php" style="align-self: center;">Limpiar</a>
        </form>
        <a href="nuevo.php" style="background: #00897b; color: #fff; padding: 8px 14px; border-radius: 4px; text-decoration: none;">+ Nuevo usuario</a>
    </div>

    <table>
        <thead>
            <tr>
                <th>RPE</th>
                <th>Nombre</th>
                <th>Rol</th>
                <th>Estado</th>
                <th>Alta</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($usuarios) > 0): ?>
                <?php foreach ($usuarios as $u): ?>
                    <tr style="<?php echo $u['activo'] ? '' : 'opacity: 0.55;'; ?>">
                        <td><strong><?php echo htmlspecialchars($u['rpe']); ?></strong></td>
                        <td><?php echo htmlspecialchars($u['nombre'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($roles[$u['rol']] ?? $u['rol']); ?></td>
                        <td><?php echo $u['activo'] ? 'Activo' : 'Inactivo'; ?></td>
                        <td><?php echo date('d/m/Y', strtotime($u['creado_en'])); ?></td>
                        <td>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <a href="editar.php?id=<?php echo (int) $u['id']; ?>"
                                   style="background: #0288d1; color: #fff; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 0.9em;">Editar</a>
                                <?php if ((int) $u['id'] !== $yo): ?>
                                    <form method="POST" action="listado.php" style="margin: 0;">
                                        <input type="hidden" name="accion" value="estado">
                                        <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                        <input type="hidden" name="activo" value="<?php echo $u['activo'] ? '0' : '1'; ?>">
                                        <button type="submit" style="background: <?php echo $u['activo'] ? '#757575' : '#388e3c'; ?>; padding: 5px 10px; font-size: 0.9em;">
                                            <?php echo $u['activo'] ? 'Desactivar' : 'Activar'; ?>
                                        </button>
                                    </form>
                                    <form method="POST" action="listado.php" style="margin: 0;"
                                          onsubmit="return confirm('¿Eliminar al usuario <?php echo htmlspecialchars($u['rpe']); ?>? Esta acción no se puede deshacer.');">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                        <button type="submit" style="background: #d32f2f; padding: 5px 10px; font-size: 0.9em;">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" style="text-align: center;">No se encontraron usuarios.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/pie.php'; ?>
