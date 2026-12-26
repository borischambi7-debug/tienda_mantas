<?php
session_start();
require_once '../../config/db.php';

// 🔑 CONFIGURACIÓN: Reemplaza con tus datos
$APP_ID = 'TU_APP_ID_DE_FACEBOOK';
$APP_SECRET = 'TU_APP_SECRET_DE_FACEBOOK';
$REDIRECT_URI = 'http://localhost:8000/clientes/oauth/facebook/callback.php';

if (!isset($_GET['code'])) {
    die('⚠️ Código de autorización no recibido.');
}

$code = $_GET['code'];

// 1. Intercambiar código por token de acceso
$token_url = "https://graph.facebook.com/v18.0/oauth/access_token?" . http_build_query([
    'client_id' => $APP_ID,
    'redirect_uri' => $REDIRECT_URI,
    'client_secret' => $APP_SECRET,
    'code' => $code
]);

$ch = curl_init($token_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true
]);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200) {
    $error = json_decode($response, true);
    die('❌ Error Facebook API: ' . ($error['error_message'] ?? 'Unknown error'));
}

$params = json_decode($response, true);
if (!isset($params['access_token'])) {
    die('❌ No se pudo obtener el token de acceso de Facebook.');
}

$access_token = $params['access_token'];

// 2. Obtener información del usuario
$user_url = "https://graph.facebook.com/v18.0/me?" . http_build_query([
    'fields' => 'id,name,email,first_name,last_name',
    'access_token' => $access_token
]);

$ch = curl_init($user_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true
]);
$user_response = curl_exec($ch);
curl_close($ch);

$fb_user = json_decode($user_response, true);
if (!$fb_user || !isset($fb_user['email'])) {
    die('⚠️ Facebook no proporcionó un correo electrónico válido.');
}

$email = filter_var($fb_user['email'], FILTER_VALIDATE_EMAIL);
$name = $fb_user['name'] ?? 'Usuario';
$facebook_id = $fb_user['id'];

if (!$email) {
    die('⚠️ El correo recibido de Facebook no es válido.');
}

try {
    // 3. Buscar o crear usuario en la BD
    $stmt = $pdo->prepare("SELECT id, email, auth_provider FROM usuarios WHERE email = ? OR (auth_provider='facebook' AND provider_id = ?)");
    $stmt->execute([$email, $facebook_id]);
    $user = $stmt->fetch();

    if ($user) {
        // Usuario existe: actualizar provider si es necesario
        if ($user['auth_provider'] !== 'facebook') {
            $stmt = $pdo->prepare("UPDATE usuarios SET auth_provider='facebook', provider_id=? WHERE id=?");
            $stmt->execute([$facebook_id, $user['id']]);
        }
        $_SESSION['user_id'] = $user['id'];
    } else {
        // Usuario nuevo: crear cuenta
        $stmt = $pdo->prepare("INSERT INTO usuarios (email, nombre_completo, auth_provider, provider_id, tipo, estado, estado_sistema, fecha_creacion) VALUES (?, ?, 'facebook', ?, 'cliente', 'activo', 'activo', NOW())");
        $stmt->execute([$email, $name, $facebook_id]);
        $_SESSION['user_id'] = $pdo->lastInsertId();
    }
    
    $_SESSION['user_tipo'] = 'cliente';
    $_SESSION['user_email'] = $email;
    
    // Registrar en logs si la función existe
    if (function_exists('registrarActividad')) {
        registrarActividad($_SESSION['user_id'], 'LOGIN', 'OAUTH', 'Login con Facebook exitoso');
    }
    
    header('Location: ../index.php');
    exit;
    
} catch (Exception $e) {
    error_log("Error OAuth Facebook: " . $e->getMessage());
    die('❌ Error al procesar el registro: ' . $e->getMessage());
}
?>