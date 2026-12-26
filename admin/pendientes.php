<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin', 'vendedor']);

// 🔍 Filtros
$filtro = $_GET['filtro'] ?? 'todos';
$busqueda = trim($_GET['q'] ?? '');

//  Consulta base con cálculo de restante + FILTRO DE SUCURSALES ACTIVAS
$sql = "SELECT p.id, p.tracking_code, p.fecha, p.total, COALESCE(p.adelanto, 0) as adelanto, 
               GREATEST(0, p.total - COALESCE(p.adelanto, 0)) as restante, 
               p.estado, p.tipo_pedido, p.notas,
               u.email as cliente, s.nombre as sucursal
        FROM pedidos p
        LEFT JOIN usuarios u ON p.cliente_id = u.id
        LEFT JOIN sucursales s ON p.sucursal_id = s.id AND s.estado = 'activo'
        WHERE 1=1
        AND (s.estado = 'activo' OR s.id IS NULL)";

// Aplicar filtros dinámicos
switch($filtro) {
    case 'pendiente':
        $sql .= " AND p.estado = 'pendiente'"; break;
    case 'falta_pago':
        $sql .= " AND (p.total - COALESCE(p.adelanto, 0)) > 0"; break;
    case 'listo_falta_pago':
        $sql .= " AND p.estado = 'listo para recoger' AND (p.total - COALESCE(p.adelanto, 0)) > 0"; break;
    case 'reservas':
        $sql .= " AND p.tipo_pedido = 'normal' AND p.estado = 'pendiente'"; break;
    default: // 'todos'
        $sql .= " AND p.estado IN ('pendiente', 'confirmado', 'en proceso', 'terminando detalles', 'listo para recoger')";
}

if ($busqueda) {
    $sql .= " AND (p.tracking_code LIKE :q OR u.email LIKE :q)";
}

$sql .= " ORDER BY p.fecha DESC";

$stmt = $pdo->prepare($sql);
if ($busqueda) $stmt->execute([':q' => "%{$busqueda}%"]);
else $stmt->execute();
$pendientes = $stmt->fetchAll();

// ✅ Estadísticas rápidas con filtro de sucursales activas
// ✅ CORRECCIÓN: Agregado 'p.' antes de 'estado' para evitar ambigüedad
$stats = $pdo->query("
    SELECT 
        COUNT(CASE WHEN p.estado = 'pendiente' THEN 1 END) as total_pendientes,
        COUNT(CASE WHEN (p.total - COALESCE(p.adelanto, 0)) > 0 THEN 1 END) as total_falta_pago,
        SUM(CASE WHEN (p.total - COALESCE(p.adelanto, 0)) > 0 THEN (p.total - COALESCE(p.adelanto, 0)) ELSE 0 END) as monto_falta_pago
    FROM pedidos p
    LEFT JOIN sucursales s ON p.sucursal_id = s.id
    WHERE p.estado IN ('pendiente','confirmado','en proceso','terminando detalles','listo para recoger')
    AND (s.estado = 'activo' OR s.id IS NULL)
")->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendientes & Faltantes | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .stat-card{text-align:center;padding:1rem;border-radius:10px;background:rgba(255,255,255,0.03);border:1px solid var(--border-light);}
        .stat-num{font-size:1.5rem;font-weight:700;} .stat-lbl{color:var(--text-secondary);font-size:0.8rem;}
        .filter-tabs{display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:1.5rem;}
        .filter-tab{padding:0.5rem 1rem;border-radius:8px;background:var(--bg-card);border:1px solid var(--border-light);color:var(--text-secondary);text-decoration:none;font-size:0.9rem;transition:0.2s;}
        .filter-tab.active{background:var(--accent);color:#fff;border-color:var(--accent);}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;font-size:0.9rem;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-sm-custom{padding:0.3rem 0.6rem;font-size:0.8rem;border-radius:6px;}
        .alert{border-radius:10px;border:none;}
        .search-box{background:var(--bg-card);border:1px solid var(--border-light);border-radius:10px;padding:0.5rem;}
        .search-box input{background:transparent;border:none;color:#fff;width:100%;padding:0.3rem;}
        .search-box input:focus{outline:none;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'"><span class="fw-bold">Pendientes & Faltantes</span></a>
        <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <!-- 📊 Estadísticas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-num text-warning"><?= (int)$stats['total_pendientes'] ?></div><div class="stat-lbl">Pendientes</div></div></div>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-num text-danger"><?= (int)$stats['total_falta_pago'] ?></div><div class="stat-lbl">Falta Pago</div></div></div>
        <div class="col-md-6"><div class="stat-card d-flex align-items-center justify-content-center gap-3"><div><div class="stat-num text-success">Bs. <?= number_format((float)$stats['monto_falta_pago'], 2) ?></div><div class="stat-lbl">Monto Total Faltante</div></div></div></div>
    </div>

    <!-- 🔍 Filtros y Búsqueda -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <div class="filter-tabs">
            <a href="?filtro=todos" class="filter-tab <?= $filtro=='todos'?'active':'' ?>"> Todos</a>
            <a href="?filtro=pendiente" class="filter-tab <?= $filtro=='pendiente'?'active':'' ?>"> Pendientes</a>
            <a href="?filtro=falta_pago" class="filter-tab <?= $filtro=='falta_pago'?'active':'' ?>"> Falta Pago</a>
            <a href="?filtro=listo_falta_pago" class="filter-tab <?= $filtro=='listo_falta_pago'?'active':'' ?>">📦 Listos (Falta Pago)</a>
            <a href="?filtro=reservas" class="filter-tab <?= $filtro=='reservas'?'active':'' ?>">📦 Solo Reservas</a>
        </div>
        <form method="GET" class="search-box d-flex align-items-center gap-2" style="width:250px;">
            <i class="bi bi-search text-secondary"></i>
            <input type="text" name="q" placeholder="Buscar ticket o cliente..." value="<?= e($busqueda) ?>">
            <input type="hidden" name="filtro" value="<?= e($filtro) ?>">
        </form>
    </div>

    <!-- 📋 Tabla -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead><tr><th>Ticket</th><th>Cliente</th><th>Sucursal</th><th>Total</th><th>Adelanto</th><th>Restante</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($pendientes as $p): 
                    $badgeClass = match($p['estado']){ 'pendiente'=>'badge-warning text-warning', 'confirmado'=>'badge-primary text-primary', 'en proceso'=>'badge-purple text-purple', 'terminando detalles'=>'badge-warning text-warning', 'listo para recoger'=>'badge-success text-success', default=>'bg-secondary' };
                    $restanteClass = $p['restante'] > 0 ? 'text-danger fw-bold' : 'text-success';
                ?>
                <tr>
                    <td class="fw-semibold text-primary small"><?= e($p['tracking_code']) ?></td>
                    <td><?= e($p['cliente'] ?? 'Invitado') ?></td>
                    <td><?= e($p['sucursal'] ?? '-') ?></td>
                    <td>Bs. <?= number_format((float)$p['total'], 2) ?></td>
                    <td class="text-secondary">Bs. <?= number_format((float)$p['adelanto'], 2) ?></td>
                    <td class="<?= $restanteClass ?>">Bs. <?= number_format((float)$p['restante'], 2) ?></td>
                    <td><span class="badge bg-opacity-25 px-2 py-1 <?= $badgeClass ?>"><?= ucfirst($p['estado']) ?></span></td>
                    <td class="text-end">
                        <a href="pedidos.php?id=<?= $p['id'] ?>" class="btn btn-sm-custom btn-glass me-1"><i class="bi bi-pencil"></i></a>
                        <a href="../facturacion/ver.php?id=<?= $p['id'] ?>" class="btn btn-sm-custom btn-glass" target="_blank"><i class="bi bi-receipt"></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($pendientes)): ?><tr><td colspan="8" class="text-center py-4 text-secondary">No hay pedidos en este filtro.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<footer class="text-center py-4 mt-4 text-secondary small border-top border-secondary">&copy; <?=date('Y')?> Casa de Moda JHUNTITU | Gestión de Pendientes v1.0</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>