<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['vendedor']);

$uid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT sucursal_id FROM usuarios WHERE id=?");
$stmt->execute([$uid]); $sucId = $stmt->fetchColumn() ?? 1;
$_SESSION['sucursal_activa'] = $sucId;

// Stats rápidas
$pendientes = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE sucursal_id=? AND estado='pendiente'");
$pendientes->execute([$sucId]); $totalPend = $pendientes->fetchColumn();
$entregadosHoy = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE sucursal_id=? AND estado='entregado' AND DATE(fecha_entrega)=CURDATE()");
$entregadosHoy->execute([$sucId]); $entHoy = $entregadosHoy->fetchColumn();

header('Location: crear_pedido.php'); exit;