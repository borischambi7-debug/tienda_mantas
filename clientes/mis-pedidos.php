<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['cliente']);

$uid=$_SESSION['user_id'];
$config=[];try{$s=$pdo->query("SELECT clave,valor FROM configuracion_sistema WHERE clave='nombre_empresa'");while($r=$s->fetch(PDO::FETCH_ASSOC))$config[$r['clave']]=$r['valor'];}catch(Exception $e){}
$nombre=$config['nombre_empresa']??'JHUNTITU';

try{$s=$pdo->prepare("SELECT p.*,s.nombre as suc FROM pedidos p LEFT JOIN sucursales s ON p.sucursal_id=s.id WHERE p.cliente_id=? AND p.activo=1 ORDER BY p.fecha DESC");$s->execute([$uid]);$reservas=$s->fetchAll(PDO::FETCH_ASSOC);}catch(Exception $e){$reservas=[];}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Reservas | <?=e($nombre)?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;}
        body{background:linear-gradient(135deg,var(--bg-dark)0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar{background:rgba(15,23,42,0.95);border-bottom:1px solid var(--border-light);padding:0.75rem 0;}
        .container{max-width:1000px;margin:2rem auto;padding:0 1rem;}@media(min-width:768px){.container{padding:0 2rem;}}
        .reserva-card{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1.5rem;margin-bottom:1.5rem;}@media(max-width:767px){.reserva-card{padding:1rem;}}
        .estado-badge{padding:0.4rem 0.8rem;border-radius:20px;font-size:0.8rem;font-weight:600;}
        .estado-pendiente{background:rgba(245,158,11,0.2);color:#f59e0b;}
        .estado-confirmado{background:rgba(59,130,246,0.2);color:#3b82f6;}
        .estado-en_proceso{background:rgba(59,130,246,0.2);color:#60a5fa;}
        .estado-entregado{background:rgba(16,185,129,0.2);color:#10b981;}
        .empty{text-align:center;padding:4rem 2rem;color:var(--text-secondary);}@media(max-width:767px){.empty{padding:3rem 1rem;}}
        .empty i{font-size:3rem;margin-bottom:1rem;display:block;}@media(min-width:768px){.empty i{font-size:4rem;}}
    </style>
</head>
<body>
<nav class="navbar navbar-dark">
    <div class="container-fluid px-3">
        <a class="navbar-brand fw-bold" href="../index.php"><?=e($nombre)?></a>
        <div class="d-flex gap-2">
            <a href="carrito.php" class="btn btn-sm btn-outline-light"><i class="bi bi-clipboard-check"></i> <span class="d-none d-sm-inline">Reservar</span></a>
            <a href="../logout.php" class="btn btn-sm btn-outline-danger">Salir</a>
        </div>
    </div>
</nav>
<div class="container">
    <h2 class="mb-4"><i class="bi bi-clipboard-check me-2"></i>Mis Reservas</h2>
    <?php if(empty($reservas)):?>
    <div class="empty"><i class="bi bi-inbox"></i><p>No tienes reservas activas.</p><a href="../catalogo.php" class="btn btn-primary mt-3">Hacer mi primera reserva</a></div>
    <?php else:?>
        <?php foreach($reservas as $r):?>
        <div class="reserva-card">
            <div class="row g-3">
                <div class="col-md-8">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                        <h5 class="mb-0">Reserva #<?=e($r['tracking_code']??$r['id'])?></h5>
                        <span class="estado-badge estado-<?=str_replace(' ','_',e($r['estado']))?>"><?=strtoupper(e($r['estado']))?></span>
                    </div>
                    <p class="text-secondary mb-2 small"><i class="bi bi-calendar me-1"></i><?=date('d/m/Y H:i',strtotime($r['fecha']))?><?php if(!empty($r['suc'])):?><span class="ms-3"><i class="bi bi-geo-alt me-1"></i><?=e($r['suc'])?></span><?php endif;?></p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="fs-5 text-success fw-bold mb-2">Bs. <?=number_format($r['total'],2)?></div>
                    <a href="ver-reserva.php?id=<?=e($r['id'])?>" class="btn btn-sm btn-outline-primary">Ver Detalles</a>
                </div>
            </div>
        </div>
        <?php endforeach;?>
    <?php endif;?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>