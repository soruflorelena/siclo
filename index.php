<?php
// Página de inicio: envía al inicio de sesión (o al panel si ya hay sesión)
require_once __DIR__ . '/includes/sesion.php';
header("Location: login.php");
exit;
