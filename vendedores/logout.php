<?php
declare(strict_types=1);

// 1. Limpiar cualquier salida previa para evitar errores de "Headers already sent"
if (ob_get_level()) {
    ob_end_clean();
}

session_start();

// Guardamos los datos del usuario ANTES de destruir la sesión
$user_id = $_SESSION['user_id'] ?? null;
$user_email = $_SESSION['user_email'] ?? 'desconocido';
$user_rol = $_SESSION['user_tipo'] ?? 'desconocido';

// =============================================================================
// 2. REGISTRO EN BASE DE DATOS DE LOGS (logs_jhuntitu)
// =============================================================================
$pdo_logs = null;
try {
    $pdo_logs = new PDO(
        'mysql:host=db;dbname=logs_jhuntitu;charset=utf8mb4',
        'root',
        'secret',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // Fallamos en silencio: un fallo en logs no debe impedir el logout
    error_log("Logs DB no disponible: " . $e->getMessage());
}

if ($pdo_logs && $user_id) {
    try {
        $stmt = $pdo_logs->prepare("
            INSERT INTO actividad_usuario 
            (usuario_id, tipo, modulo, accion, ip, user_agent, url_origen) 
            VALUES (?, 'LOGOUT', 'AUTH', 'Cierre de sesión', ?, ?, ?)
        ");
        $stmt->execute([
            $user_id,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            $_SERVER['REQUEST_URI'] ?? '/'
        ]);
    } catch (Exception $e) {
        error_log("Error registrando logout en logs_jhuntitu: " . $e->getMessage());
    }
}

// =============================================================================
// 3. REGISTRO EN AUDITORÍA PRINCIPAL
// =============================================================================
try {
    // Usamos @ para suprimir warnings si la firma de la función no coincide exactamente
    // y evitar que un error de auditoría bloquee el cierre de sesión.
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/../includes/functions.php';
    
    if (function_exists('registrarAuditoria')) {
        @registrarAuditoria('LOGOUT', 'AUTH', $user_id);
    }
} catch (Exception $e) {
    error_log("Error en auditoría principal durante logout: " . $e->getMessage());
}

// =============================================================================
// 4. DESTRUCCIÓN SEGURA DE LA SESIÓN
// =============================================================================

// A. Vaciar el array de sesión
$_SESSION = [];

// B. Eliminar la cookie de sesión del navegador (CRÍTICO PARA SEGURIDAD)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000, // Expirar en el pasado
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// C. Destruir la sesión en el servidor
session_destroy();

// =============================================================================
// 5. REDIRECCIÓN
// =============================================================================
// Asegúrate de que esta ruta sea correcta. 
// Si logout.php está en /admin/, '../index.php' lleva a la tienda pública.
// Si quieres llevarlo al login del admin, cambia a: 'login.php'
header('Location: ../index.php');
exit;
?>