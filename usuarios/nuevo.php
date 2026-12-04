<?php
// Alta de un usuario.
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rpe = strtoupper(trim($_POST['rpe'] ?? ''));
    $rol = $_POST['rol'] ?? '';
    $contrasena = $_POST['contrasena'] ?? '';
    $confirmacion = $_POST['confirmacion'] ?? '';

    try {
        $nombre = normalizar_nombre($_POST['nombre'] ?? '');

        if (!rpe_valido($rpe)) {
            $error = 'El RPE debe tener 5 caracteres (letras o números).';
        } elseif (!isset($roles[$rol])) {
            $error = 'Selecciona el rol del usuario.';
        } elseif (($error_contrasena = error_contrasena($contrasena, $confirmacion)) !== null) {
            $error = $error_contrasena;
        } else {
            $stmt = $pdo->prepare("INSERT INTO usuarios (rpe, nombre, contrasena_hash, rol) VALUES (:rpe, :nombre, :hash, :rol)");
            $stmt->execute([
                'rpe'    => $rpe,
                'nombre' => $nombre,
                'hash'   => password_hash($contrasena, PASSWORD_DEFAULT),
                'rol'    => $rol
            ]);
            $mensaje = "Usuario $rpe creado con el rol " . $roles[$rol] . '.';
        }
    } catch (PDOException $e) {
        $error = ((string) $e->getCode() === '23505')
            ? "Ya existe un usuario con el RPE $rpe."
            : 'Error al crear el usuario: ' . $e->getMessage();
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$titulo_pagina = 'Nuevo Usuario - SICLO';
require_once '../includes/encabezado.php';
?>

<div class="contenedor" style="max-width: 600px; margin: 0 auto;">
    <a href="listado.php" class="boton-volver">← Volver a Usuarios</a>
    <h2>Nuevo Usuario</h2>

    <?php if ($mensaje): ?>
        <p style="color: green; font-weight: bold; padding: 10px; background-color: #e8f5e9;"><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p style="color: red; font-weight: bold; padding: 10px; background-color: #ffebee;"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form method="POST" action="nuevo.php" autocomplete="off">
        <div class="campo">
            <label for="rpe">RPE *</label>
            <input type="text" id="rpe" name="rpe" maxlength="5" minlength="5" pattern="[A-Za-z0-9]{5}" required
                   oninput="this.value = this.value.toUpperCase();">
        </div>
        <div class="campo">
            <label for="nombre">Nombre del trabajador *</label>
            <input type="text" id="nombre" name="nombre" maxlength="150" required autocapitalize="characters" oninput="var s = this.selectionStart, e = this.selectionEnd; this.value = this.value.toUpperCase(); this.setSelectionRange(s, e);">
        </div>
        <div class="campo">
            <label for="rol">Rol *</label>
            <select id="rol" name="rol" required>
                <option value="">-- Seleccione --</option>
                <?php foreach ($roles as $clave => $texto): ?>
                    <option value="<?php echo htmlspecialchars($clave); ?>"><?php echo htmlspecialchars($texto); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="contrasena">Contraseña * (mínimo 8 caracteres)</label>
            <input type="password" id="contrasena" name="contrasena" minlength="8" required autocomplete="new-password">
        </div>
        <div class="campo">
            <label for="confirmacion">Confirmar contraseña *</label>
            <input type="password" id="confirmacion" name="confirmacion" minlength="8" required autocomplete="new-password">
        </div>
        <button type="submit" style="background-color: #00897b;">Crear usuario</button>
    </form>
</div>

<?php require_once '../includes/pie.php'; ?>
