<?php
$pdo_logs = new PDO(
    'mysql:host=db;dbname=logs_jhuntitu;charset=utf8mb4',
    'tu_usuario_logs',
    'tu_password_segura',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
?>