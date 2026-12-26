<?php
declare(strict_types=1);

// =============================================================================
// ⚙️ CONFIGURACIÓN DE BASE DE DATOS
// =============================================================================
$host    = 'db';
$db      = 'tienda_mantas_andinas';
$user    = 'root';
$pass    = 'secret';
$charset = 'utf8mb4';

// =============================================================================
// 🔌 CONEXIÓN PDO SINGLETON
// =============================================================================
class Database {
    private static ?PDO $instance = null;

    public static function get(): PDO {
        if (self::$instance === null) {
            $dsn = "mysql:host={$GLOBALS['db_host']};dbname={$GLOBALS['db_name']};charset={$GLOBALS['db_charset']}";
            
            self::$instance = new PDO($dsn, $GLOBALS['db_user'], $GLOBALS['db_pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => true,
                PDO::ATTR_TIMEOUT            => 5,
            ]);

            self::$instance->exec("SET NAMES {$GLOBALS['db_charset']} COLLATE {$GLOBALS['db_charset']}_unicode_ci");
            self::$instance->exec("SET sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            self::$instance->exec("SET time_zone='+00:00'");
        }
        return self::$instance;
    }

    public static function reset(): void {
        self::$instance = null;
    }
}

$GLOBALS['db_host']    = $host;
$GLOBALS['db_name']    = $db;
$GLOBALS['db_user']    = $user;
$GLOBALS['db_pass']    = $pass;
$GLOBALS['db_charset'] = $charset;

try {
    $pdo = Database::get();
} catch (\PDOException $e) {
    error_log("❌ Error de conexión a BD: " . $e->getMessage());
    die("❌ Error de conexión a la base de datos. Intenta nuevamente en unos segundos.");
}

// =============================================================================
// ⚡ CACHÉ DE CONFIGURACIÓN EN SESIÓN
// =============================================================================
function getCachedConfig(PDO $pdo, array $claves): array {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    $cache = $_SESSION['_cfg_cache'] ?? ['data' => [], 'time' => 0];
    $ahora = time();

    if ($cache['time'] > ($ahora - 60) && !empty($cache['data'])) {
        $result = [];
        foreach ($claves as $k) {
            if (isset($cache['data'][$k])) $result[$k] = $cache['data'][$k];
        }
        if (count($result) === count($claves)) {
            return $result;
        }
    }

    try {
        $placeholders = implode(',', array_fill(0, count($claves), '?'));
        $stmt = $pdo->prepare("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ($placeholders)");
        $stmt->execute($claves);
        
        $data = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data[$row['clave']] = $row['valor'];
        }
        
        $_SESSION['_cfg_cache'] = ['data' => $data, 'time' => $ahora];
        return $data;
    } catch (\Exception $e) {
        error_log("getCachedConfig error: " . $e->getMessage());
        return [];
    }
}

function clearConfigCache(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['_cfg_cache']);
    }
}