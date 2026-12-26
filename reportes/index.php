<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

// 🔍 Filtros activos
$periodo = $_GET['periodo'] ?? 'month';
$sucursal_id = $_GET['sucursal_id'] ?? '';
$year = (int)($_GET['year'] ?? date('Y'));

// 📅 Expresión SQL dinámica según período
switch($periodo) {
    case 'day': $sql_date = 'DATE(p.fecha)'; $label = 'Día'; break;
    case 'week': $sql_date = 'DATE_FORMAT(p.fecha, "%Y-%u")'; $label = 'Semana'; break;
    case 'month': $sql_date = 'DATE_FORMAT(p.fecha, "%Y-%m")'; $label = 'Mes'; break;
    case 'year': $sql_date = 'YEAR(p.fecha)'; $label = 'Año'; break;
    default: $sql_date = 'DATE_FORMAT(p.fecha, "%Y-%m")'; $label = 'Mes';
}

// 📊 1. Ventas por tiempo (filtrado) - ✅ AGREGADO: Filtro de sucursales activas
$stmt = $pdo->prepare("
    SELECT $sql_date as periodo, COUNT(*) as cantidad, COALESCE(SUM(p.total),0) as total
    FROM pedidos p
    LEFT JOIN sucursales s ON p.sucursal_id = s.id
    WHERE YEAR(p.fecha) = :year 
    AND (:suc_check = '' OR p.sucursal_id = :suc_id)
    AND (s.estado = 'activo' OR s.id IS NULL)
    GROUP BY periodo
    ORDER BY periodo ASC
");
$stmt->execute([
    ':year' => $year, 
    ':suc_check' => $sucursal_id, 
    ':suc_id' => $sucursal_id
]);
$ventas_tiempo = $stmt->fetchAll();

// 📊 2. Estado de pedidos (filtrado) - ✅ AGREGADO: Filtro de sucursales activas
$stmt = $pdo->prepare("
    SELECT estado, COUNT(*) as cantidad, COALESCE(SUM(total),0) as total_valor
    FROM pedidos p
    LEFT JOIN sucursales s ON p.sucursal_id = s.id
    WHERE YEAR(p.fecha) = :year 
    AND (:suc_check = '' OR p.sucursal_id = :suc_id)
    AND (s.estado = 'activo' OR s.id IS NULL)
    GROUP BY estado
");
$stmt->execute([
    ':year' => $year, 
    ':suc_check' => $sucursal_id, 
    ':suc_id' => $sucursal_id
]);
$estados_pedidos = $stmt->fetchAll();

// 📊 3. Ventas por sucursal (filtrado) - ✅ AGREGADO: s.estado = 'activo' en el JOIN
$stmt = $pdo->prepare("
    SELECT s.nombre, COUNT(p.id) as pedidos, COALESCE(SUM(p.total),0) as total
    FROM pedidos p
    JOIN sucursales s ON p.sucursal_id = s.id AND s.estado = 'activo'
    WHERE YEAR(p.fecha) = :year AND (:suc_check = '' OR p.sucursal_id = :suc_id)
    GROUP BY s.id, s.nombre
    ORDER BY total DESC
");
$stmt->execute([
    ':year' => $year, 
    ':suc_check' => $sucursal_id, 
    ':suc_id' => $sucursal_id
]);
$ventas_sucursales = $stmt->fetchAll();

// 📦 4. Stock detallado por producto y sucursal - ✅ YA TENÍA el filtro
$branches = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY id")->fetchAll();

$branch_filter = $sucursal_id ? "AND st.sucursal_id = :suc_id_stock" : "";
$stmt = $pdo->prepare("
    SELECT p.id as prod_id, p.nombre as producto, s.id as suc_id, s.nombre as sucursal, 
           COALESCE(SUM(st.cantidad), 0) as stock
    FROM stock st
    JOIN variantes v ON st.variante_id = v.id
    JOIN productos p ON v.producto_id = p.id
    JOIN sucursales s ON st.sucursal_id = s.id AND s.estado = 'activo'
    WHERE s.estado = 'activo' $branch_filter
    GROUP BY p.id, s.id
    ORDER BY p.nombre, s.nombre
");
$stmt->execute($sucursal_id ? [':suc_id_stock' => $sucursal_id] : []);
$stock_raw = $stmt->fetchAll();

// 🔄 Pivoteo de stock para tabla
$stock_pivot = [];
$branch_map = [];
foreach($branches as $b) { $branch_map[$b['id']] = $b['nombre']; }
foreach($stock_raw as $row) {
    $pid = $row['prod_id'];
    if(!isset($stock_pivot[$pid])) {
        $stock_pivot[$pid] = ['producto' => $row['producto'], 'branches' => array_fill_keys(array_keys($branch_map), 0), 'total' => 0];
    }
    $stock_pivot[$pid]['branches'][$row['suc_id']] = (int)$row['stock'];
    $stock_pivot[$pid]['total'] += (int)$row['stock'];
}

// 📈 Totales generales para cards - ✅ AGREGADO: Filtro de sucursales activas
$stmt = $pdo->prepare("
    SELECT COUNT(*), COALESCE(SUM(total),0) 
    FROM pedidos p 
    LEFT JOIN sucursales s ON p.sucursal_id = s.id
    WHERE YEAR(p.fecha) = :year 
    AND (:suc_check = '' OR p.sucursal_id = :suc_id)
    AND (s.estado = 'activo' OR s.id IS NULL)
");
$stmt->execute([
    ':year' => $year, 
    ':suc_check' => $sucursal_id, 
    ':suc_id' => $sucursal_id
]);
[$total_pedidos, $total_ingresos] = $stmt->fetch(PDO::FETCH_NUM);

$sucursal_nombre = $sucursal_id ? ($pdo->prepare("SELECT nombre FROM sucursales WHERE id=? AND estado='activo'")->execute([$sucursal_id]) ? $pdo->query("SELECT nombre FROM sucursales WHERE id=".(int)$sucursal_id)->fetchColumn() : 'Todas') : 'Todas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes Avanzados | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .stat-box{text-align:center;padding:1.5rem;border-radius:12px;background:rgba(255,255,255,0.03);border:1px solid var(--border-light);}
        .stat-val{font-size:2rem;font-weight:700;color:var(--accent);}
        .stat-lbl{color:var(--text-secondary);font-size:0.9rem;margin-top:0.3rem;}
        .chart-container{position:relative;height:300px;margin:1rem 0;}
        .filter-bar{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1rem;margin-bottom:1.5rem;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-export{background:var(--success);border:none;border-radius:8px;color:#fff;}
        .btn-export:hover{background:#059669;color:#fff;}
        .form-select, .form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-select:focus, .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);white-space:nowrap;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;font-size:0.9rem;}
        .stock-ok{color:var(--success);font-weight:600;} .stock-low{color:var(--warning);font-weight:600;} .stock-out{color:var(--danger);font-weight:600;}
        @media(max-width:768px){.chart-container{height:250px;}.filter-bar .col-md-3{margin-bottom:0.5rem;}}
    </style>
</head>
<body>
    <!-- 1. META VIEWPORT (OBLIGATORIO) -->
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">

<!-- 2. LINK CSS RESPONSIVO -->
<link href="../assets/css/responsive.css" rel="stylesheet">

<!-- 3. NAVBAR RESPONSIVA -->
<nav class="navbar navbar-dark px-3 mb-4" style="background:rgba(15,23,42,0.85);border-bottom:1px solid var(--border-light);">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📦 Gestión de [MÓDULO]</a>
        <a href="index.php" class="btn btn-sm btn-outline-light">Volver</a>
    </div>
</nav>

<!-- 4. CONTENEDOR PRINCIPAL -->
<div class="container-fluid px-4 pb-5">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> mb-3"><?=e($f['msg'])?></div><?php endif; ?>
    
    <!-- Filtros/Búsqueda Responsivos -->
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <form method="GET" class="search-box d-flex gap-2 flex-grow-1">
            <input type="text" name="q" class="form-control" placeholder="Buscar...">
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
        </form>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalCrear"><i class="bi bi-plus"></i> Nuevo</button>
    </div>

    <!-- Tabla Responsiva -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead><tr><th>ID</th><th>Nombre/Dato</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                    <?php foreach($items as $item): ?>
                    <tr>
                        <td><?=e($item['id'])?></td>
                        <td><?=e($item['nombre'] ?? $item['email'])?></td>
                        <td><span class="badge bg-<?= $item['estado_sistema']==='activo'?'success':'secondary' ?>"><?=ucfirst($item['estado_sistema']??'activo')?></span></td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-primary" onclick="editar(<?= $item['id'] ?>)"><i class="bi bi-pencil"></i></button>
                            <form method="POST" class="d-inline"><input type="hidden" name="action" value="toggle_estado"><input type="hidden" name="id" value="<?= $item['id'] ?>"><button type="submit" class="btn btn-sm btn-warning"><i class="bi bi-toggle-on"></i></button></form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Reportes Avanzados</span>
        </a>
        <a href="../index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <!-- 🔍 Filtros -->
    <div class="filter-bar">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small">📅 Período</label>
                <select name="periodo" class="form-select">
                    <option value="day" <?= $periodo=='day'?'selected':'' ?>>Diario</option>
                    <option value="week" <?= $periodo=='week'?'selected':'' ?>>Semanal</option>
                    <option value="month" <?= $periodo=='month'?'selected':'' ?>>Mensual</option>
                    <option value="year" <?= $periodo=='year'?'selected':'' ?>>Anual</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">🏪 Sucursal</label>
                <select name="sucursal_id" class="form-select">
                    <option value="">🌐 Todas las sucursales</option>
                    <?php foreach($branches as $b): ?>
                        <option value="<?= $b['id'] ?>" <?= $sucursal_id==$b['id']?'selected':'' ?>><?= e($b['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">📆 Año</label>
                <select name="year" class="form-select">
                    <?php for($y=date('Y'); $y>=date('Y')-3; $y--): ?>
                        <option value="<?= $y ?>" <?= $year==$y?'selected':'' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-glass w-100"><i class="bi bi-funnel"></i> Aplicar</button>
            </div>
            <div class="col-md-2">
                <button type="button" class="btn btn-export w-100" onclick="exportCSV()"><i class="bi bi-download"></i> Exportar CSV</button>
            </div>
        </form>
    </div>

    <!-- 📊 Estadísticas rápidas -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="stat-box"><div class="stat-val"><?= number_format((int)$total_pedidos) ?></div><div class="stat-lbl">Pedidos (<?= $label ?>)</div></div></div>
        <div class="col-6 col-md-3"><div class="stat-box"><div class="stat-val" style="color:var(--success)">Bs. <?= number_format((float)$total_ingresos, 2) ?></div><div class="stat-lbl">Ingresos (<?= $label ?>)</div></div></div>
        <div class="col-6 col-md-3"><div class="stat-box"><div class="stat-val" style="color:var(--warning)"><?= count($ventas_sucursales) ?></div><div class="stat-lbl">Sucursales Activas</div></div></div>
        <div class="col-6 col-md-3"><div class="stat-box"><div class="stat-val" style="color:var(--accent)"><?= $sucursal_nombre ?></div><div class="stat-lbl">Filtro Actual</div></div></div>
    </div>

    <!-- 📈 Gráficos -->
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card-glass p-3">
                <h5 class="mb-3"><i class="bi bi-graph-up me-2"></i>Ventas por <?= ucfirst($label) ?></h5>
                <div class="chart-container"><canvas id="chartVentas"></canvas></div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card-glass p-3">
                <h5 class="mb-3"><i class="bi bi-pie-chart me-2"></i>Estado de Pedidos</h5>
                <div class="chart-container"><canvas id="chartEstado"></canvas></div>
            </div>
        </div>
        <div class="col-12">
            <div class="card-glass p-3">
                <h5 class="mb-3"><i class="bi bi-shop me-2"></i>Ventas por Sucursal</h5>
                <div class="chart-container"><canvas id="chartSucursales"></canvas></div>
            </div>
        </div>
    </div>

    <!-- 📦 Tabla de Stock Detallado -->
    <div class="card-glass p-3 mt-4">
        <h5 class="mb-3"><i class="bi bi-box-seam me-2"></i>Stock por Producto y Sucursal</h5>
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <?php foreach($branches as $b): ?><th><?= e($b['nombre']) ?></th><?php endforeach; ?>
                        <th class="text-end">Total General</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($stock_pivot)): ?>
                    <tr><td colspan="<?= count($branches)+2 ?>" class="text-center py-4 text-secondary">No hay stock registrado<?= $sucursal_id ? ' en esta sucursal' : '' ?>.</td></tr>
                <?php else: 
                    foreach($stock_pivot as $item): 
                        $totalClass = $item['total'] > 10 ? 'stock-ok' : ($item['total'] > 0 ? 'stock-low' : 'stock-out');
                ?>
                    <tr>
                        <td class="fw-semibold"><?= e($item['producto']) ?></td>
                        <?php foreach($branches as $b): 
                            $val = $item['branches'][$b['id']] ?? 0;
                            $cls = $val > 10 ? 'stock-ok' : ($val > 0 ? 'stock-low' : 'stock-out');
                        ?>
                            <td class="<?= $cls ?>"><?= $val ?></td>
                        <?php endforeach; ?>
                        <td class="text-end <?= $totalClass ?>"><?= $item['total'] ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.08)';

// 📈 Ventas por tiempo
new Chart(document.getElementById('chartVentas'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($ventas_tiempo, 'periodo')) ?>,
        datasets: [{
            label: 'Ingresos (Bs.)',
            data: <?= json_encode(array_map(fn($d)=>(float)$d['total'], $ventas_tiempo)) ?>,
            borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,0.1)', fill: true, tension: 0.3
        }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' } }, x: { grid: { display: false } } } }
});

// 🥧 Estado de pedidos
new Chart(document.getElementById('chartEstado'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_column($estados_pedidos, 'estado')) ?>,
        datasets: [{ data: <?= json_encode(array_column($estados_pedidos, 'cantidad')) ?>, backgroundColor: ['#ef4444','#f59e0b','#3b82f6','#10b981','#64748b'], borderWidth: 0 }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
});

// 🏪 Ventas por sucursal
new Chart(document.getElementById('chartSucursales'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($ventas_sucursales, 'nombre')) ?>,
        datasets: [{ label: 'Ingresos (Bs.)', data: <?= json_encode(array_map(fn($s)=>(float)$s['total'], $ventas_sucursales)) ?>, backgroundColor: 'rgba(139,92,246,0.7)', borderRadius: 4 }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' } }, x: { grid: { display: false } } } }
});

// 📥 Exportar CSV respetando filtros
function exportCSV() {
    const headers = ['<?= $label ?>', 'Pedidos', 'Ingresos'];
    const rows = <?= json_encode(array_map(fn($d) => [$d['periodo'], $d['cantidad'], $d['total']], $ventas_tiempo)) ?>;
    let csv = headers.join(',') + '\n';
    rows.forEach(row => csv += row.join(',') + '\n');
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a'); a.href = url; a.download = `reporte_jhuntitu_<?= date('Y-m-d') ?>.csv`; a.click();
}
</script>
</body>
</html>