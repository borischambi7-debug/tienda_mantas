<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['cliente']);

$uid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT id FROM clientes WHERE usuario_id = ?"); $stmt->execute([$uid]); $clienteId = $stmt->fetchColumn();
if(!$clienteId){setFlash('❌ Perfil no encontrado.','danger');header('Location: index.php');exit;}

// Agregar reserva
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['reservar'])){
    verifyCSRF();
    $vid = (int)$_POST['variante_id']; $qty = max(1,(int)$_POST['cantidad']);
    $check = $pdo->prepare("SELECT s.cantidad FROM stock s WHERE s.variante_id=? AND s.almacen_id=1 AND s.cantidad>=?");
    $check->execute([$vid,$qty]);
    if($check->fetch()){
        $expira = date('Y-m-d H:i:s', strtotime('+24 hours'));
        $pdo->prepare("INSERT INTO reservas (cliente_id, variante_id, cantidad, fecha_expiracion, estado) VALUES (?,?,?,?,'pendiente_pago')")->execute([$clienteId,$vid,$qty,$expira]);
        setFlash('✅ Reserva creada. Completa el pago en 24h.','success');
    } else { setFlash('❌ Stock insuficiente.','danger'); }
    header('Location: reservar.php'); exit;
}

$productos = $pdo->query("SELECT v.id, p.nombre, v.color, v.talla, p.precio_base, s.cantidad, v.imagen_url 
                          FROM variantes v JOIN productos p ON v.producto_id=p.id JOIN stock s ON s.variante_id=v.id 
                          WHERE s.almacen_id=1 AND s.cantidad>0 ORDER BY p.nombre")->fetchAll();

function getImg($url){ if(empty($url)) return ''; return '/tienda_mantas/uploads/productos/'.$url; }
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Reservar Productos | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
    :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;}
    body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
    .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
    .prod-card{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;overflow:hidden;transition:0.3s;height:100%;display:flex;flex-direction:column;}
    .prod-card:hover{transform:translateY(-4px);border-color:rgba(255,255,255,0.2);}
    .prod-img{width:100%;height:160px;object-fit:cover;background:#0f172a;}
    .prod-body{padding:1rem;flex:1;display:flex;flex-direction:column;}
    .prod-title{font-weight:600;margin-bottom:0.25rem;} .prod-meta{color:var(--text-secondary);font-size:0.85rem;}
    .prod-price{font-size:1.2rem;font-weight:700;color:var(--success);margin:0.5rem 0;}
    .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
    .btn-glass:hover{background:rgba(255,255,255,0.15);}
    .btn-primary{background:var(--accent);border:none;border-radius:8px;}
    .form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
    .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
    .alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}
</style></head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php"><img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'"> <span class="fw-bold">Catálogo de Reserva</span></a>
        <a href="checkout.php" class="btn btn-glass btn-sm"><i class="bi bi-cart"></i> Ir a Pagar</a>
    </div>
</nav>
<div class="container px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>
    <div class="row g-4">
    <?php foreach($productos as $p): 
        $img = file_exists(__DIR__.'/../'.getImg($p['imagen_url'])) ? getImg($p['imagen_url']) : 'image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="300" height="160" viewBox="0 0 24 24" fill="none" stroke="%2364748b" stroke-width="1"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>');
    ?>
        <div class="col-6 col-md-4 col-lg-3">
            <div class="prod-card">
                <img src="<?=$img?>" class="prod-img" alt="<?=e($p['nombre'])?>">
                <div class="prod-body">
                    <div class="prod-title"><?=e($p['nombre'])?></div>
                    <div class="prod-meta"><?=e($p['color'])?> | <?=e($p['talla'])?></div>
                    <div class="prod-price"><?=formatBOB((float)$p['precio_base'])?></div>
                    <div class="mt-auto">
                        <small class="text-secondary d-block mb-2">Stock: <?=$p['cantidad']?></small>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="reservar" value="1">
                            <input type="hidden" name="variante_id" value="<?=$p['id']?>">
                            <div class="input-group mb-2">
                                <input type="number" name="cantidad" class="form-control form-control-sm" value="1" min="1" max="<?=$p['cantidad']?>">
                                <button type="submit" class="btn btn-primary btn-sm">Reservar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>