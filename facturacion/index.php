<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// ✅ Acceso para admin y vendedores
requireRole(['admin', 'vendedor']);

// 🔍 Búsqueda por cliente o código
$search = trim($_GET['search'] ?? '');
$searchParam = "%" . $search . "%";

// ✅ Consulta corregida: Filtro de sucursales activas + parámetros únicos
$stmt = $pdo->prepare("
    SELECT p.id, p.fecha, p.total, p.estado, p.tracking_code, p.tipo_pedido,
           u.email as cliente, s.nombre as sucursal
    FROM pedidos p
    LEFT JOIN usuarios u ON p.cliente_id = u.id
    LEFT JOIN sucursales s ON p.sucursal_id = s.id AND s.estado = 'activo'
    WHERE (u.email LIKE :search1 OR p.tracking_code LIKE :search2)
    AND (s.estado = 'activo' OR s.id IS NULL)
    ORDER BY p.id DESC
");

// ✅ Ejecución segura pasando ambos parámetros
$stmt->execute([
    ':search1' => $searchParam, 
    ':search2' => $searchParam
]);
$tickets = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tickets de Venta | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.85rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;transition:0.2s;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-primary{background:var(--accent);border:none;border-radius:8px;}
        .search-box{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1rem;margin-bottom:1.5rem;}
        .search-box input{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .search-box input:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:none;}
        .badge-ticket{background:rgba(59,130,246,0.15);color:#60a5fa;border:1px solid rgba(59,130,246,0.3);font-size:0.75rem;}
        .badge-personal{background:rgba(139,92,246,0.15);color:#a78bfa;border:1px solid rgba(139,92,246,0.3);font-size:0.75rem;}
        .alert{border-radius:10px;border:none;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Tickets de Venta</span>
        </a>
        <div class="d-flex gap-2">
            <a href="../index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
            <a href="logout.php" class="btn btn-glass btn-sm"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="d-flex justify-content-between align-items-end mb-3 flex-wrap gap-3">
        <div>
            <h2 class="fw-bold text-white mb-1">Gestión de Comprobantes</h2>
            <p class="text-secondary mb-0">Visualiza e imprime tickets generados automáticamente al reservar o vender.</p>
        </div>
    </div>

    <!-- 🔍 Buscador por Cliente -->
    <div class="search-box">
        <form method="GET" class="row g-3 align-items-center">
            <div class="col-md-8">
                <label class="form-label small text-secondary mb-1">Buscar por cliente o código de ticket</label>
                <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Ej: cliente@email.com o JH-26-0045">
            </div>
            <div class="col-md-4 d-flex gap-2 align-items-end">
                <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search me-2"></i>Buscar</button>
                <?php if($search): ?><a href="index.php" class="btn btn-glass"><i class="bi bi-x-circle"></i> Limpiar</a><?php endif; ?>
            </div>
        </form>
    </div>

    <!-- 📋 Tabla de Tickets -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead><tr><th>Ticket #</th><th>Fecha</th><th>Cliente</th><th>Sucursal</th><th>Tipo</th><th>Total</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($tickets as $t): 
                    $badge = match($t['estado']){ 'pendiente'=>'badge-warning text-warning', 'confirmado'=>'badge-primary text-primary', 'entregado'=>'badge-success text-success', 'cancelado'=>'badge-danger text-danger', default=>'bg-secondary text-secondary' };
                    $tipoBadge = $t['tipo_pedido']==='personalizado' ? '<span class="badge badge-personal">✨ Personalizado</span>' : '<span class="badge badge-ticket">📦 Catálogo</span>';
                ?>
                <tr>
                    <!-- ✅ CORRECCIÓN: Casting a (string) para evitar TypeError en PHP 8+ -->
                    <td class="fw-semibold text-primary"><?= e($t['tracking_code'] ?? 'T-'.str_pad((string)$t['id'], 4, '0', STR_PAD_LEFT)) ?></td>
                    <td class="small"><?= date('d/m/Y H:i', strtotime($t['fecha'])) ?></td>
                    <td><?= e($t['cliente'] ?? 'Invitado') ?></td>
                    <td><?= e($t['sucursal'] ?? '-') ?></td>
                    <td><?= $tipoBadge ?></td>
                    <td class="text-success fw-bold"><?= formatBOB((float)$t['total']) ?></td>
                    <td><span class="badge <?= $badge ?> bg-opacity-25 px-2 py-1"><?= ucfirst($t['estado']) ?></span></td>
                    <td class="text-end">
                        <a href="ver.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary me-1" target="_blank"><i class="bi bi-receipt"></i> Ver Ticket</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($tickets)): ?><tr><td colspan="8" class="text-center py-4 text-secondary">No se encontraron tickets<?= $search ? ' con esa búsqueda' : '' ?>.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<footer class="text-center py-4 mt-4 text-secondary small border-top border-secondary">&copy; <?=date('Y')?> Casa de Moda JHUNTITU | Gestión de Tickets v1.0</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>