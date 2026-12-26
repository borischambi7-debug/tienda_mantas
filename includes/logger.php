<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db_logs.php';

/**
 * Registrar actividad de usuario
 */
function registrarActividad(
    int $usuario_id,
    string $tipo,
    string $modulo,
    string $accion,
    ?array $datos_ant = null,
    ?array $datos_nue = null
): void {
    global $pdo_logs;
    
    if (!$pdo_logs) return; // No bloquear si no hay conexión a logs
    
    try {
        $stmt = $pdo_logs->prepare("
            INSERT INTO actividad_usuario 
            (usuario_id, tipo, modulo, accion, datos_anteriores, datos_nuevos, ip, user_agent, url_origen) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $usuario_id,
            strtoupper($tipo),
            strtoupper($modulo),
            $accion,
            $datos_ant ? json_encode($datos_ant, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            $datos_nue ? json_encode($datos_nue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            $_SERVER['REQUEST_URI'] ?? ''
        ]);
    } catch (Exception $e) {
        error_log("Error registrando log: " . $e->getMessage());
    }
}

/**
 * Registrar intento de login
 */
function registrarLogin(string $email, bool $exitoso, ?int $usuario_id = null): void {
    global $pdo_logs;
    if (!$pdo_logs) return;
    
    try {
        $stmt = $pdo_logs->prepare("
            INSERT INTO actividad_usuario 
            (usuario_id, tipo, modulo, accion, datos_nuevos, ip, user_agent) 
            VALUES (?, 'LOGIN', 'AUTH', ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $usuario_id ?? 0,
            $exitoso ? 'Login exitoso' : 'Login fallido',
            json_encode(['email' => $email]),
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    } catch (Exception $e) {
        error_log("Error registrando login: " . $e->getMessage());
    }
}
?>