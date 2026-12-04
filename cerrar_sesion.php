<?php
// Cierra la sesión del usuario.
require_once __DIR__ . '/includes/sesion.php';
session_unset();
session_destroy();
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);
header("Location: login.php");
exit;