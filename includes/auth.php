<?php
declare(strict_types=1);

// ✅ 1. INICIAR SESIÓN PRIMERO
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ 2. GENERAR CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ✅ 3. VERIFICAR MODO MANTENIMIENTO
$current_page = basename($_SERVER['PHP_SELF']);
$allowed_public = ['mantenimiento.php', 'login.php', 'registro.php', 'index.php'];

if (!in_array($current_page, $allowed_public)) {
    try {
        if (!isset($pdo) && file_exists(__DIR__ . '/../config/db.php')) {
            require_once __DIR__ . '/../config/db.php';
        }
        
        if (isset($pdo)) {
            $stmt = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave = 'modo_mantenimiento'");
            $modo_mantenimiento = $stmt->fetchColumn();
            
            if ($modo_mantenimiento === '1') {
                $is_admin = (isset($_SESSION['user_tipo']) && $_SESSION['user_tipo'] === 'admin');
                $is_admin_page = (strpos($_SERVER['REQUEST_URI'], '/admin/') !== false);
                
                if (!($is_admin && $is_admin_page)) {
                    header('Location: /mantenimiento.php');
                    exit;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error verificando mantenimiento: " . $e->getMessage());
    }
}

// =============================================================================
//  CONEXIÓN A BD DE LOGS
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
    error_log("Logs DB no disponible: " . $e->getMessage());
}

// =============================================================================
// ✅ FUNCIONES DE AUDITORÍA
// =============================================================================

/**
 * Registrar actividad en logs (usa tabla actividad_usuario)
 */
function registrarActividad(
    ?int $usuario_id,
    string $tipo,
    string $modulo,
    string $accion,
    ?array $datos_ant = null,
    ?array $datos_nue = null
): void {
    global $pdo_logs;
    if (!$pdo_logs) return;
    
    $uid = $usuario_id ?? 0;

    try {
        $stmt = $pdo_logs->prepare("
            INSERT INTO actividad_usuario 
            (usuario_id, tipo, modulo, accion, datos_anteriores, datos_nuevos, ip, user_agent, url_origen) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $uid,
            strtoupper($tipo),
            strtoupper($modulo),
            $accion,
            $datos_ant ? json_encode($datos_ant, JSON_UNESCAPED_UNICODE) : null,
            $datos_nue ? json_encode($datos_nue, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            $_SERVER['REQUEST_URI'] ?? ''
        ]);
    } catch (Exception $e) {
        error_log("Error registrando log: " . $e->getMessage());
    }
}

/**
 * Registrar logout
 */
function registrarLogout(int $usuario_id): void {
    registrarActividad($usuario_id, 'LOGOUT', 'AUTH', 'Cierre de sesión');
}

/**
 * ✅ Verificar token CSRF (wrapper)
 */
function verifyCSRFToken(): bool {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        if (isset($_SESSION['user_id'])) {
            registrarActividad($_SESSION['user_id'], 'ERROR', 'AUTH', 'Token CSRF inválido');
        }
        http_response_code(403);
        die('❌ Error de seguridad: Token CSRF inválido.');
    }
    return true;
}
?>