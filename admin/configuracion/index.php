<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['admin']);

// 💾 GUARDAR CONFIGURACIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_config'])) {
    verifyCSRF();
    $cfg = [
        'nombre_empresa' => trim($_POST['nombre_empresa']),
        'nit' => trim($_POST['nit']),
        'direccion' => trim($_POST['direccion']),
        'telefono' => trim($_POST['telefono']),
        'iva' => (float)$_POST['iva'],
        'mantenimiento' => isset($_POST['mantenimiento']) ? 1 : 0
    ];

    foreach ($cfg as $clave => $valor) {
        $pdo->prepare("UPDATE config_sistema SET valor = ? WHERE clave = ?")->execute([$valor, $clave]);
    }
    setFlash('✅ Configuración guardada correctamente.', 'success');
    header('Location: configuracion/index.php'); exit;
}

// 📥 EXPORTAR BACKUP DB
if (isset($_GET['exportar_db'])) {
    $dbFile = 'backup_jhuntitu_' . date('Ymd_His') . '.sql';
    $command = "mysqldump --opt -h127.0.0.1 -uroot tienda_mantas_andinas > " . $baseDir . 'backups/' . $dbFile;
    @mkdir($baseDir . 'backups/', 0755, true);
    if (shell_exec($command)) {
        setFlash("✅ Backup generado: <code>$dbFile</code>", 'success');
    } else {
        setFlash('⚠️ No se pudo generar el backup. Verifica permisos o usa phpMyAdmin.', 'warning');
    }
    header('Location: configuracion/index.php'); exit;
}

// 📊 OBTENER CONFIGURACIÓN ACTUAL
$config = $pdo->query("SELECT clave, valor FROM config_sistema")->fetchAll();
$cfg = [];
foreach($config as $c) $cfg[$c['clave']] = $c['valor'];
$cfg['iva'] ??= 13; $cfg['mantenimiento'] ??= 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración | Casa de Moda JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .form-label{color:var(--text-secondary);font-size:0.85rem;font-weight:500;}
        .form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:0 0 0 0.2rem rgba(59,130,246,0.25);}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;transition:0.2s;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-primary{background:var(--accent);border:none;border-radius:8px;}
        .btn-success{background:var(--success);border:none;border-radius:8px;}
        .btn-warning{background:var(--warning);border:none;border-radius:8px;color:#000;}
        .alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-warning{background:rgba(245,158,11,0.15);color:#fbbf24;}
        .toggle-switch{position:relative;width:50px;height:26px;}
        .toggle-switch input{opacity:0;width:0;height:0;}
        .slider{position:absolute;cursor:pointer;top:0;left:0;right:0;bottom:0;background:rgba(255,255,255,0.1);transition:.3s;border-radius:26px;}
        .slider:before{position:absolute;content:"";height:20px;width:20px;left:3px;bottom:3px;background:#fff;transition:.3s;border-radius:50%;}
        input:checked+.slider{background:var(--success);}
        input:checked+.slider:before{transform:translateX(24px);}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
            <img src="../../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Configuración del Sistema</span>
        </a>
        <a href="../index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="row g-4">
        <!-- 🏢 DATOS DE LA EMPRESA -->
        <div class="col-lg-6">
            <div class="card-glass p-4">
                <h5 class="mb-3 fw-bold"><i class="bi bi-building me-2"></i>Datos de la Empresa</h5>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="guardar_config" value="1">
                    <div class="mb-3"><label class="form-label">Nombre / Razón Social</label><input type="text" name="nombre_empresa" class="form-control" value="<?=e($cfg['nombre_empresa'])?>" required></div>
                    <div class="row g-3 mb-3">
                        <div class="col-6"><label class="form-label">NIT</label><input type="text" name="nit" class="form-control" value="<?=e($cfg['nit'])?>"></div>
                        <div class="col-6"><label class="form-label">IVA (%)</label><input type="number" name="iva" class="form-control" value="<?=e($cfg['iva'])?>" min="0" max="100"></div>
                    </div>
                    <div class="mb-3"><label class="form-label">Dirección Fiscal</label><input type="text" name="direccion" class="form-control" value="<?=e($cfg['direccion'])?>"></div>
                    <div class="mb-4"><label class="form-label">Teléfono de Contacto</label><input type="tel" name="telefono" class="form-control" value="<?=e($cfg['telefono'])?>"></div>
                    <button type="submit" class="btn btn-primary w-100">💾 Guardar Cambios</button>
                </form>
            </div>
        </div>

        <!-- ⚙️ MANTENIMIENTO Y RESPALDOS -->
        <div class="col-lg-6">
            <div class="card-glass p-4 mb-4">
                <h5 class="mb-3 fw-bold"><i class="bi bi-shield-lock me-2"></i>Mantenimiento</h5>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <strong class="d-block">Modo Mantenimiento</strong>
                        <small class="text-secondary">Desactiva el acceso público al portal</small>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" name="mantenimiento" <?= $cfg['mantenimiento'] ? 'checked' : '' ?> onchange="this.form.submit()" form="mantForm">
                        <span class="slider"></span>
                    </label>
                </div>
                <form id="mantForm" method="POST" class="d-none">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="guardar_config" value="1">
                    <input type="hidden" name="nombre_empresa" value="<?=e($cfg['nombre_empresa'])?>">
                    <input type="hidden" name="nit" value="<?=e($cfg['nit'])?>">
                    <input type="hidden" name="direccion" value="<?=e($cfg['direccion'])?>">
                    <input type="hidden" name="telefono" value="<?=e($cfg['telefono'])?>">
                    <input type="hidden" name="iva" value="<?=e($cfg['iva'])?>">
                    <input type="hidden" name="mantenimiento" value="<?= $cfg['mantenimiento'] ? '0' : '1' ?>">
                </form>
            </div>

            <div class="card-glass p-4">
                <h5 class="mb-3 fw-bold"><i class="bi bi-database me-2"></i>Respaldo de Base de Datos</h5>
                <p class="text-secondary small mb-3">Genera un archivo <code>.sql</code> con todos los datos actuales del sistema.</p>
                <div class="d-grid gap-2">
                    <a href="?exportar_db=1" class="btn btn-glass"><i class="bi bi-download me-2"></i>Exportar Backup Completo</a>
                    <small class="text-center text-secondary mt-2">📂 Guardado en: <code>/tienda_mantas/backups/</code></small>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>