<?php
declare(strict_types=1);
session_start();

// Registrar logout si existe la función
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/includes/functions.php';
    if (function_exists('registrarActividad')) {
        registrarActividad($_SESSION['user_id'], 'LOGOUT', 'AUTH', 'Cierre de sesión');
    }
}

// Destruir sesión
session_unset();
session_destroy();

// Redirigir al inicio
header('Location: index.php');
exit;