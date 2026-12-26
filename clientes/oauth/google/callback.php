<?php
session_start();
require_once '../../config/db.php';

// 🔑 CONFIGURACIÓN: Reemplaza con tus datos
$CLIENT_ID = 'TU_CLIENT_ID_DE_GOOGLE';
$CLIENT_SECRET = 'TU_CLIENT_SECRET_DE_GOOGLE';
$REDIRECT_URI = 'http://localhost:8000/clientes/oauth/google/callback.php';

if (!isset($_GET['code'])) {
    die('⚠️ Código de autorización no recibido.');
}

$code = $_GET['code'];

// 1. Intercambiar código por token de acceso
$post_data = http_build_query([
    'code' => $code,
    'client_id' => $CLIENT_ID,
    'client_secret' => $CLIENT_SECRET,
    'redirect_uri' => $REDIRECT_URI,
    'grant_type' => 'authorization_code'
]);

$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $post_data,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true
]);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200) {
    $error = json_decode($response, true);
    die('❌ Error Google API: ' . ($error['error_description'] ?? 'Unknown error'));
}

$token_data = json_decode($response, true);
if (!isset($token_data['access_token'])) {
    die('❌ No se pudo obtener el token de acceso.');
}

$access_token = $token_data['access_token'];

// 2. Obtener información del usuario
$ch = curl_init('https://www.googleapis.com/oauth2/v2/userinfo');
curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $access_token],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => true
]);
$user_response = curl_exec($ch);
curl_close($ch);

$google_user = json_decode($user_response, true);
if (!$google_user || !isset($google_user['email'])) {
    die('⚠️ Google no proporcionó un correo electrónico válido.');
}

$email = filter_var($google_user['email'], FILTER_VALIDATE_EMAIL);
$name = $google_user['name'] ?? 'Usuario';
$google_id = $google_user['id'];

if (!$email) {
    die('⚠️ El correo recibido de Google no es válido.');
}

try {
    // 3. Buscar o crear usuario en la BD
    $stmt = $pdo->prepare("SELECT id, email, auth_provider FROM usuarios WHERE email = ? OR (auth_provider='google' AND provider_id = ?)");
    $stmt->execute([$email, $google_id]);
    $user = $stmt->fetch();

    if ($user) {
        // Usuario existe: actualizar provider si es necesario
        if ($user['auth_provider'] !== 'google') {
            $stmt = $pdo->prepare("UPDATE usuarios SET auth_provider='google', provider_id=? WHERE id=?");
            $stmt->execute([$google_id, $user['id']]);
        }
        $_SESSION['user_id'] = $user['id'];
    } else {
        // Usuario nuevo: crear cuenta
        $stmt = $pdo->prepare("INSERT INTO usuarios (email, nombre_completo, auth_provider, provider_id, tipo, estado, estado_sistema, fecha_creacion) VALUES (?, ?, 'google', ?, 'cliente', 'activo', 'activo', NOW())");
        $stmt->execute([$email, $name, $google_id]);
        $_SESSION['user_id'] = $pdo->lastInsertId();
    }
    
    $_SESSION['user_tipo'] = 'cliente';
    $_SESSION['user_email'] = $email;
    
    // Registrar en logs si la función existe
    if (function_exists('registrarActividad')) {
        registrarActividad($_SESSION['user_id'], 'LOGIN', 'OAUTH', 'Login con Google exitoso');
    }
    
    header('Location: ../index.php');
    exit;
    
} catch (Exception $e) {
    error_log("Error OAuth Google: " . $e->getMessage());
    die('❌ Error al procesar el registro: ' . $e->getMessage());
}
?>