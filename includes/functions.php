<?php
declare(strict_types=1);

// =============================================================================
// ✅ FUNCIONES DE SEGURIDAD Y UTILIDADES
// =============================================================================

/**
 * ✅ Escapar HTML (Prevención XSS) - Compatible con PHP 8+
 */
function e($str): string { 
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'); 
}

/**
 * ✅ Flash Messages
 */
function setFlash(string $msg, string $type = 'info'): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function getFlash(): ?array {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($_SESSION['flash'])) { 
        $f = $_SESSION['flash']; 
        unset($_SESSION['flash']); 
        return $f; 
    }
    return null;
}

/**
 * ✅ Registrar acción en tabla AUDITORÍA
 */
function registrarAuditoria(
    string $accion,
    string $modulo,
    ?int $registro_id = null,
    ?array $datos_anteriores = null,
    ?array $datos_nuevos = null
): void {
    global $pdo;
    
    if (!isset($pdo) || session_status() === PHP_SESSION_NONE) {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO auditoria 
            (usuario_id, usuario_nombre, accion, modulo, registro_id, datos_anteriores, datos_nuevos, ip_origen, user_agent, fecha) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $usuario_id = $_SESSION['user_id'] ?? null;
        $usuario_nombre = $_SESSION['user_email'] ?? $_SESSION['user_nombre'] ?? 'Sistema';
        
        $stmt->execute([
            $usuario_id,
            $usuario_nombre,
            strtoupper($accion),
            strtoupper($modulo),
            $registro_id,
            $datos_anteriores ? json_encode($datos_anteriores, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : null,
            $datos_nuevos ? json_encode($datos_nuevos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : null,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
        ]);
    } catch (Exception $e) { 
        error_log("❌ Auditoría fallida: " . $e->getMessage()); 
    }
}

/**
 * ✅ Obtener configuración del sistema (con caché)
 */
function getConfig(string $clave): ?string {
    global $pdo;
    static $cache = null;
    
    if ($cache === null) {
        $cache = [];
        try {
            if (isset($pdo)) {
                foreach ($pdo->query("SELECT clave, valor FROM configuracion_sistema") as $row) {
                    $cache[$row['clave']] = $row['valor'];
                }
            }
        } catch (Exception $e) {
            error_log("Error cargando configuración: " . $e->getMessage());
        }
    }
    return $cache[$clave] ?? null;
}

/**
 * ✅ Formatear moneda BOB
 */
function formatBOB($amount): string {
    return 'Bs. ' . number_format((float)$amount, 2, ',', '.');
}

/**
 * ✅ Generar token CSRF
 */
function generateCSRF(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * ✅ Verificar token CSRF
 */
function verifyCSRF(): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $session_token = $_SESSION['csrf_token'] ?? '';
    
    if (empty($token) || !hash_equals($session_token, $token)) {
        if (isset($_SESSION['user_id'])) {
            registrarAuditoria('CSRF_ERROR', 'AUTH', null, null, ['token_recibido' => $token]);
        }
        http_response_code(403);
        die('❌ Error de seguridad: Token CSRF inválido.');
    }
    return true;
}

/**
 * ✅ Verificar rol de usuario
 */
function requireRole(array $allowed_roles): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    
    $user_role = $_SESSION['user_tipo'] ?? $_SESSION['user_rol'] ?? null;
    
    if (!$user_role || !in_array($user_role, $allowed_roles)) {
        if (isset($_SESSION['user_id'])) {
            registrarAuditoria('ACCESO_DENEGADO', 'AUTH', null, null, ['rol_intentado' => $user_role]);
        }
        header('Location: ../index.php');
        exit;
    }
}

/**
 * ✅ Redirección segura
 */
function redirect(string $path, bool $exit = true): void {
    // Asegurar que la ruta no sea externa maliciosa (básico)
    if (strpos($path, 'http') === 0 && strpos($path, $_SERVER['HTTP_HOST'] ?? '') === false) {
        // Si es externa y no coincide con el host, redirigir a home por seguridad
        $path = '/index.php'; 
    }
    header('Location: ' . $path);
    if ($exit) exit;
}

/**
 * ✅ Helper: Verificar si es admin
 */
function isAdmin(): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    return (isset($_SESSION['user_tipo']) && $_SESSION['user_tipo'] === 'admin');
}

/**
 * ✅ Helper: Verificar modo mantenimiento
 */
function isMaintenanceMode(): bool {
    static $cache = null;
    if ($cache === null) {
        global $pdo;
        try {
            if (isset($pdo)) {
                $stmt = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave = 'modo_mantenimiento'");
                $cache = ($stmt->fetchColumn() === '1');
            } else {
                $cache = false;
            }
        } catch (Exception $e) {
            $cache = false;
        }
    }
    return $cache;
}

/**
 * ✅ Formato de fecha amigable
 */
function fechaAmigable(?string $fecha): string {
    if (!$fecha) return '-';
    try {
        $dt = new DateTime($fecha);
        return $dt->format('d/m/Y H:i');
    } catch (Exception $e) {
        return $fecha;
    }
}

/**
 * ✅ Validar y limpiar inputs (previene XSS e inyecciones)
 * NOTA: Asegúrate de eliminar esta función de auth.php si existe para evitar duplicados.
 */
function validarInput($data) {
    if (!is_string($data)) return $data;
    $data = trim($data);
    $data = stripslashes($data);
    $data = strip_tags($data);
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}