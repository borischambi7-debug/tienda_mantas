<?php
session_start();

// 🔑 CONFIGURACIÓN: Reemplaza con tus datos de Facebook Developers
$APP_ID = 'TU_APP_ID_DE_FACEBOOK';
$REDIRECT_URI = 'http://localhost:8000/clientes/oauth/facebook/callback.php';

$login_url = "https://www.facebook.com/v18.0/dialog/oauth?" . http_build_query([
    'client_id' => $APP_ID,
    'redirect_uri' => $REDIRECT_URI,
    'scope' => 'email,public_profile'
]);

header('Location: ' . $login_url);
exit;
?>