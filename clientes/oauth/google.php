<?php
session_start();

// 🔑 CONFIGURACIÓN: Reemplaza con tus datos de Google Cloud Console
$CLIENT_ID = 'TU_CLIENT_ID_DE_GOOGLE.apps.googleusercontent.com';
$REDIRECT_URI = 'http://localhost:8000/clientes/oauth/google/callback.php';

$scope = 'email profile';
$auth_url = "https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query([
    'client_id' => $CLIENT_ID,
    'redirect_uri' => $REDIRECT_URI,
    'response_type' => 'code',
    'scope' => $scope,
    'access_type' => 'offline'
]);

header('Location: ' . $auth_url);
exit;
?>