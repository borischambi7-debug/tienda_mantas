<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin', 'vendedor']);

// 🔹 AJAX: Anular factura
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'anular_factura') {
    $id = (int)$_POST['id'];
    try {
        $pdo->prepare("UPDATE facturas SET estado = 'anulada' WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 🔹 Filtros de búsqueda
$filtro_cliente = $_GET['cliente'] ?? '';
$filtro_fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-01');
$filtro_fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d');
$filtro_estado = $_GET['estado'] ?? '';

//  Consulta con filtros
$sql = "SELECT f.*, 
        COALESCE(r.code, p.tracking_code) as codigo_origen,
        u.email as cliente_email
        FROM facturas f
        LEFT JOIN reservas r ON f.reserva_id = r.id
        LEFT JOIN pedidos p ON f.pedido_id = p.id
        LEFT JOIN usuarios u ON (r.cliente_id = u.id OR p.cliente_id = u.id)
        WHERE f.fecha_emision BETWEEN ? AND ?";

$params = [$filtro_fecha_inicio, $filtro_fecha_fin];

if ($filtro_cliente) {
    $sql .= " AND (f.nombre_cliente LIKE ? OR f.nit_ci_cliente LIKE ?)";
    $params[] = "%{$filtro_cliente}%";
    $params[] = "%{$filtro_cliente}%";
}

if ($filtro_estado) {
    $sql .= " AND f.estado = ?";
    $params[] = $filtro_estado;
}

$sql .= " ORDER BY f.fecha_emision DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$facturas = $stmt->fetchAll();

// 📈 Estadísticas (CAST a FLOAT para evitar errores de strict_types)
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(total) as monto_total,
        SUM(CASE WHEN estado='emitida' THEN 1 ELSE 0 END) as emitidas,
        SUM(CASE WHEN estado='anulada' THEN 1 ELSE 0 END) as anuladas
    FROM facturas 
    WHERE fecha_emision BETWEEN '{$filtro_fecha_inicio}' AND '{$filtro_fecha_fin}'
")->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Facturas | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .stat-box{text-align:center;padding:1rem;border-radius:10px;background:rgba(255,255,255,0.03);border:1px solid var(--border-light);}
        .stat-num{font-size:1.5rem;font-weight:700;} .stat-lbl{color:var(--text-secondary);font-size:0.8rem;}
        .form-control, .form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus, .form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📄 Gestión de Facturas</a>
        <a href="index.php" class="btn btn-sm btn-outline-light"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <!--  Estadísticas del período -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stat-box">
                <div class="stat-num text-white"><?= (int)$stats['total'] ?></div>
                <div class="stat-lbl">Total Facturas</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box">
                <!-- ✅ CORREGIDO: Cast a (float) -->
                <div class="stat-num text-success">Bs. <?= number_format((float)$stats['monto_total'], 2) ?></div>
                <div class="stat-lbl">Monto Total</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box">
                <div class="stat-num text-info"><?= (int)$stats['emitidas'] ?></div>
                <div class="stat-lbl">Emitidas</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-box">
                <div class="stat-num text-danger"><?= (int)$stats['anuladas'] ?></div>
                <div class="stat-lbl">Anuladas</div>
            </div>
        </div>
    </div>

    <!-- 🔍 Filtros -->
    <div class="card-glass p-3 mb-4">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label small">Cliente / NIT</label>
                <input type="text" name="cliente" class="form-control form-control-sm" placeholder="Buscar..." value="<?= e($filtro_cliente) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Fecha Inicio</label>
                <input type="date" name="fecha_inicio" class="form-control form-control-sm" value="<?= e($filtro_fecha_inicio) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Fecha Fin</label>
                <input type="date" name="fecha_fin" class="form-control form-control-sm" value="<?= e($filtro_fecha_fin) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Estado</label>
                <select name="estado" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option value="emitida" <?= $filtro_estado==='emitida'?'selected':'' ?>>Emitida</option>
                    <option value="anulada" <?= $filtro_estado==='anulada'?'selected':'' ?>>Anulada</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search me-1"></i> Filtrar</button>
            </div>
        </form>
    </div>

    <!-- 📋 Tabla de Facturas -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>NIT/CI</th>
                        <th>Origen</th>
                        <th class="text-end">Total</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($facturas as $f): ?>
                <tr>
                    <td class="fw-bold text-info small"><?= e($f['numero']) ?></td>
                    <td><?= date('d/m/Y', strtotime($f['fecha_emision'])) ?></td>
                    <td><?= e($f['nombre_cliente']) ?></td>
                    <td><?= e($f['nit_ci_cliente']) ?></td>
                    <td><small class="text-secondary"><?= e($f['codigo_origen']) ?></small></td>
                    <!-- ✅ CORREGIDO: Cast a (float) -->
                    <td class="text-end fw-bold">Bs. <?= number_format((float)$f['total'], 2) ?></td>
                    <td>
                        <span class="badge <?= $f['estado']==='emitida' ? 'bg-success' : 'bg-danger' ?>">
                            <?= ucfirst($f['estado']) ?>
                        </span>
                    </td>
                    <td class="text-end">
                        <a href="ver_factura.php?factura_id=<?= $f['id'] ?>" target="_blank" class="btn btn-sm btn-outline-light me-1">
                            <i class="bi bi-eye"></i>
                        </a>
                        <button class="btn btn-sm btn-outline-primary" onclick="window.print()">
                            <i class="bi bi-printer"></i>
                        </button>
                        <?php if($f['estado'] === 'emitida'): ?>
                        <button class="btn btn-sm btn-outline-danger" onclick="anularFactura(<?= $f['id'] ?>)">
                            <i class="bi bi-x-circle"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($facturas)): ?>
                <tr><td colspan="8" class="text-center py-4 text-secondary">No se encontraron facturas en este período.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function anularFactura(id) {
    if(!confirm('¿Estás seguro de anular esta factura? Esta acción no se puede deshacer.')) return;
    
    const fd = new FormData();
    fd.append('action', 'anular_factura');
    fd.append('id', id);
    
    fetch('facturas.php', {method:'POST', body:fd})
    .then(r => r.json())
    .then(d => {
        if(d.success) location.reload();
        else alert('Error: ' + d.error);
    });
}
</script>
</body>
</html>