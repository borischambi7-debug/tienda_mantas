<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// 🔄 AJAX: CAMBIAR ESTADO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    header('Content-Type: application/json');
    verifyCSRF();
    $id = (int)$_POST['id'];
    $status = $_POST['status'];
    try {
        $pdo->prepare("UPDATE usuarios SET estado = ? WHERE id = ? AND tipo = 'vendedor'")->execute([$status, $id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 🔄 CREAR VENDEDOR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    verifyCSRF();
    $email = trim($_POST['email']);
    $pass  = $_POST['password'] ?: '123456';
    try {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Email inválido');
        $check = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) throw new Exception('El email ya está registrado');
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO usuarios (email, password_hash, tipo, estado) VALUES (?, ?, 'vendedor', 'activo')")->execute([$email, $hash]);
        setFlash('✅ Vendedor creado. Contraseña: ' . e($pass), 'success');
    } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
    header('Location: vendedores.php'); exit;
}

// 🔄 ELIMINAR VENDEDOR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    verifyCSRF();
    $uid = (int)$_POST['usuario_id'];
    try {
        $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND tipo = 'vendedor'")->execute([$uid]);
        setFlash('🗑️ Vendedor eliminado.', 'info');
    } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
    header('Location: vendedores.php'); exit;
}

$vendedores = $pdo->query("SELECT id, email, estado FROM usuarios WHERE tipo = 'vendedor' ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Vendedores | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--danger:#ef4444;}
body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
.navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
.card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
.table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
.table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.85rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
.table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
.form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
.form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
.btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
.btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
.btn-success{background:var(--success);border:none;border-radius:8px;}
.btn-outline-danger{color:var(--danger);border-color:var(--danger);border-radius:8px;}
.btn-outline-danger:hover{background:var(--danger);color:#fff;}
.modal-content{background:#1e293b;border:1px solid var(--border-light);color:var(--text-primary);border-radius:16px;}
.modal-header{border-bottom:1px solid var(--border-light);background:rgba(0,0,0,0.2);border-radius:16px 16px 0 0;}
.modal-footer{border-top:1px solid var(--border-light);background:rgba(0,0,0,0.1);border-radius:0 0 16px 16px;}
.btn-close{filter:invert(1) grayscale(1) brightness(2);opacity:0.8;}
.alert{border-radius:10px;border:none;}
.alert-success{background:rgba(16,185,129,0.15);color:#34d399;}
.alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}

/* ✅ Toggle Switch */
.form-switch .form-check-input { width: 3em; height: 1.5em; cursor: pointer; border-color: var(--border-light); background-color: rgba(255,255,255,0.1); }
.form-switch .form-check-input:checked { background-color: var(--success); border-color: var(--success); }
.form-switch .form-check-input:focus { box-shadow: 0 0 0 0.25rem rgba(16,185,129,0.25); }
.status-label { transition: color 0.2s; font-weight: 500; min-width: 50px; display: inline-block; }
</style></head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'"><span class="fw-bold">Gestión de Vendedores</span></a>
        <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold">👥 Lista de Vendedores</h4>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#vendModal"><i class="bi bi-person-plus"></i> Nuevo Vendedor</button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead><tr><th>ID</th><th>Email</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($vendedores as $v): ?>
                <tr>
                    <td>#<?= $v['id'] ?></td>
                    <td class="fw-semibold"><?= e($v['email']) ?></td>
                    <td>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input status-toggle" type="checkbox" role="switch" 
                                   data-id="<?= $v['id'] ?>" <?= $v['estado'] === 'activo' ? 'checked' : '' ?>>
                            <label class="form-check-label status-label ms-2 <?= $v['estado'] === 'activo' ? 'text-success' : 'text-secondary' ?>">
                                <?= $v['estado'] === 'activo' ? 'Activo' : 'Inactivo' ?>
                            </label>
                        </div>
                    </td>
                    <td class="text-end">
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este vendedor permanentemente?');">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="usuario_id" value="<?= $v['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($vendedores)): ?><tr><td colspan="4" class="text-center py-4 text-secondary">No hay vendedores registrados.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="vendModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="create">
            <div class="modal-header"><h5 class="modal-title">👤 Nuevo Vendedor</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" required placeholder="vendedor@ejemplo.com"></div>
                <div class="mb-3"><label class="form-label">Contraseña Temporal</label><input type="text" name="password" class="form-control" placeholder="123456 (por defecto)"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-success px-4">🚀 Crear</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.status-toggle').forEach(toggle => {
    toggle.addEventListener('change', function() {
        const id = this.dataset.id;
        const newStatus = this.checked ? 'activo' : 'inactivo';
        const label = this.nextElementSibling;
        const originalChecked = this.checked;

        label.textContent = newStatus === 'activo' ? 'Activo' : 'Inactivo';
        label.className = `form-check-label status-label ms-2 ${newStatus === 'activo' ? 'text-success' : 'text-secondary'}`;

        fetch(window.location.pathname, {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({ action: 'toggle_status', id: id, status: newStatus, csrf_token: '<?= $_SESSION['csrf_token'] ?>' })
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                this.checked = !originalChecked;
                label.textContent = originalChecked ? 'Activo' : 'Inactivo';
                label.className = `form-check-label status-label ms-2 ${originalChecked ? 'text-success' : 'text-secondary'}`;
                alert('Error: ' + (data.error || 'No se pudo actualizar'));
            }
        })
        .catch(() => {
            this.checked = !originalChecked;
            label.textContent = originalChecked ? 'Activo' : 'Inactivo';
            label.className = `form-check-label status-label ms-2 ${originalChecked ? 'text-success' : 'text-secondary'}`;
        });
    });
});
</script>
</body></html>