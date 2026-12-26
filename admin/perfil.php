<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['admin']);

$uid = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT email FROM usuarios WHERE id = ?");
$stmt->execute([$uid]);
$data = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
    $pass  = $_POST['new_pass'] ?? '';
    
    if (!$email) { setFlash('❌ Email inválido.', 'danger'); header('Location: perfil.php'); exit; }
    
    try {
        $pdo->prepare("UPDATE usuarios SET email = ? WHERE id = ?")->execute([$email, $uid]);
        if (strlen($pass) >= 6) {
            $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
        }
        setFlash('✅ Perfil actualizado.', 'success');
    } catch(Exception $e) { setFlash('❌ ' . $e->getMessage(), 'danger'); }
    header('Location: perfil.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Mi Perfil | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;}
body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui;}
.navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
.card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
.form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
.form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
.btn-primary{background:var(--accent);border:none;border-radius:8px;} .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
.alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}
</style></head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">👤 Mi Perfil</a>
        <a href="index.php" class="btn btn-glass btn-sm">⬅️ Volver</a>
    </div>
</nav>
<div class="container px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> mb-4"><?=e($f['msg'])?></div><?php endif;?>
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card-glass p-4">
                <h4 class="mb-4">Editar Datos</h4>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="mb-3"><label class="form-label">Correo</label><input type="email" name="email" class="form-control" value="<?=e($data['email'])?>" required></div>
                    <div class="mb-3"><label class="form-label">Nueva Contraseña (opcional)</label><input type="password" name="new_pass" class="form-control" placeholder="Mín. 6 caracteres"></div>
                    <button type="submit" class="btn btn-primary w-100">💾 Guardar</button>
                </form>
            </div>
        </div>
    </div>
</div>
</body></html>