<?php
// Edición de un usuario.
require_once __DIR__ . '/../includes/sesion.php';
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['usuario_id']) || $_SESSION['rol'] !== 'ADMINISTRADOR') {
    header("Location: ../panel.php");
    exit;
}

require_once '../config/base_datos.php';
require_once '../includes/nombres.php';
require_once '../includes/usuarios.php';
$pdo = obtener_conexion();
$mensaje = '';
$error = '';
$roles = roles_usuario();
$yo = (int) $_SESSION['usuario_id'];
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT id, rpe, nombre, rol, activo FROM usuarios WHERE id = :id");
$stmt->execute(['id' => $id]);
$usuario = $stmt->fetch();
if (!$usuario) {
    header("Location: listado.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rol = ($id === $yo) ? $usuario['rol'] : ($_POST['rol'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';
    $confirmacion = $_POST['confirmacion'] ?? '';

    try {
        $nombre = normalizar_nombre($_POST['nombre'] ?? '');

        if (!isset($roles[$rol])) {
            $error = 'Selecciona el rol del usuario.';
        } elseif ($usuario['rol'] === 'ADMINISTRADOR' && $rol !== 'ADMINISTRADOR' && $usuario['activo']
                  && otros_administradores_activos($pdo, $id) === 0) {
            $error = 'Debe quedar al menos un administrador activo.';
        } elseif ($contrasena !== '' && ($error_contrasena = error_contrasena($contrasena, $confirmacion)) !== null) {
            $error = $error_contrasena;
        } else {
            if ($contrasena !== '') {
                $stmt = $pdo->prepare("UPDATE usuarios SET nombre = :nombre, rol = :rol, contrasena_hash = :hash,
                                              actualizado_en = CURRENT_TIMESTAMP WHERE id = :id");
                $stmt->execute(['nombre' => $nombre, 'rol' => $rol, 'hash' => password_hash($contrasena, PASSWORD_DEFAULT), 'id' => $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE usuarios SET nombre = :nombre, rol = :rol,
                                              actualizado_en = CURRENT_TIMESTAMP WHERE id = :id");
                $stmt->execute(['nombre' => $nombre, 'rol' => $rol, 'id' => $id]);
            }
            if ($id === $yo) {
                $_SESSION['nombre'] = $nombre;
            }
            $usuario['nombre'] = $nombre;
            $usuario['rol'] = $rol;
            $mensaje = 'Usuario actualizado.' . ($contrasena !== '' ? ' La contraseña fue cambiada.' : '');
        }
    } catch (PDOException $e) {
        $error = 'Error al actualizar el usuario: ' . $e->getMessage();
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$titulo_pagina = 'Editar Usuario - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="listado.php" class="boton-volver">← Volver a Usuarios</a>
    <h2>Editar Usuario</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="editar.php" autocomplete="off">
        <input type="hidden" name="id" value="<?php echo (int) $usuario['id']; ?>">

        <div class="campo">
            <label for="rpe">RPE</label>
            <input type="text" id="rpe" value="<?php echo htmlspecialchars($usuario['rpe']); ?>" disabled style="background: #f1f1f1;">
        </div>
        <div class="campo">
            <label for="nombre">Nombre del trabajador *</label>
            <input type="text" id="nombre" name="nombre" maxlength="150" required autocapitalize="characters" oninput="var s = this.selectionStart, e = this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e);" value="<?php echo htmlspecialchars($usuario['nombre'] ?? ''); ?>">
        </div>
        <div class="campo">
            <label for="rol">Rol *</label>
            <select id="rol" name="rol" <?php echo ((int) $usuario['id'] === $yo) ? 'disabled' : 'required'; ?>>
                <?php foreach ($roles as $clave => $texto): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>" <?php echo $usuario['rol'] === $clave ? 'selected' : ''; ?>><?php echo htmlspecialchars($texto); ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ((int) $usuario['id'] === $yo): ?>
                <small>No puedes cambiar el rol de tu propia cuenta.</small>
            <?php endif; ?>
        </div>
        <div class="campo">
            <label for="contrasena">Nueva contraseña (déjala vacía para no cambiarla)</label>
            <input type="password" id="contrasena" name="contrasena" minlength="8" autocomplete="new-password">
        </div>
        <div class="campo">
            <label for="confirmacion">Confirmar nueva contraseña</label>
            <input type="password" id="confirmacion" name="confirmacion" minlength="8" autocomplete="new-password">
        </div>
        <button type="submit" style="background-color: #0288d1;">Guardar cambios</button>
    </form>
</div>

<?php require_once '../includes/pie.php'; ?>
