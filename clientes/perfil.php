<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['cliente']);

$uid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT u.email, c.nombre_completo, c.documento, c.telefono FROM usuarios u LEFT JOIN clientes c ON u.id=c.usuario_id WHERE u.id=?");
$stmt->execute([$uid]); $data = $stmt->fetch();

if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCSRF();
    $nombre = trim($_POST['nombre']); $tel = trim($_POST['telefono']);
    $pdo->prepare("UPDATE clientes SET nombre_completo=?, telefono=? WHERE usuario_id=?")->execute([$nombre,$tel,$uid]);
    
    if(!empty($_POST['new_pass'])){
        if(strlen($_POST['new_pass'])<6){ setFlash('❌ La contraseña debe tener al menos 6 caracteres.','danger'); header('Location: perfil.php'); exit; }
        $hash = password_hash($_POST['new_pass'], PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE usuarios SET password_hash=? WHERE id=?")->execute([$hash,$uid]);
    }
    setFlash('✅ Perfil actualizado correctamente.','success');
    header('Location: perfil.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Mi Perfil | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
    :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--danger:#ef4444;}
    body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
    .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
    .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
    .form-label{color:var(--text-secondary);font-size:0.85rem;}
    .form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
    .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:0 0 0 0.2rem rgba(59,130,246,0.25);}
    .btn-primary{background:var(--accent);border:none;border-radius:8px;}
    .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
    .alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}
</style></head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php"><img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'"> <span class="fw-bold">Mi Perfil</span></a>
        <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Volver</a>
    </div>
</nav>
<div class="container px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card-glass p-4">
                <h4 class="mb-4 fw-bold"><i class="bi bi-person-gear me-2"></i>Editar Perfil</h4>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="mb-3"><label class="form-label">Email (No modificable)</label><input type="email" class="form-control" value="<?=e($data['email'])?>" disabled></div>
                    <div class="mb-3"><label class="form-label">Nombre Completo</label><input type="text" name="nombre" class="form-control" value="<?=e($data['nombre_completo'])?>" required></div>
                    <div class="mb-3"><label class="form-label">Teléfono</label><input type="tel" name="telefono" class="form-control" value="<?=e($data['telefono']??'')?>"></div>
                    <hr class="border-secondary">
                    <h6 class="text-secondary mb-3">🔒 Cambiar Contraseña (Opcional)</h6>
                    <div class="mb-4"><label class="form-label">Nueva Contraseña</label><input type="password" name="new_pass" class="form-control" placeholder="Mínimo 6 caracteres"></div>
                    <button type="submit" class="btn btn-primary w-100">💾 Guardar Cambios</button>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>