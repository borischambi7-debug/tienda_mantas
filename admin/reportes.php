<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// ==========================================
//  LÓGICA AJAX PARA REPORTES
// ==========================================
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $tipo = $_GET['tipo'] ?? '';
    $desde = $_GET['desde'] ?? date('Y-m-01');
    $hasta = $_GET['hasta'] ?? date('Y-m-t');
    $sucursal_id = (int)($_GET['sucursal_id'] ?? 0);

    $where_date = " AND p.fecha BETWEEN ? AND ?";
    $where_sucursal = $sucursal_id > 0 ? " AND p.sucursal_id = ?" : "";

    try {
        switch ($tipo) {
            // --- BLOQUE 1: VENTAS ---
            case 'ventas_general':
                $sql = "SELECT COUNT(p.id) as total_pedidos, COALESCE(SUM(p.total), 0) as total_ventas, COALESCE(AVG(p.total), 0) as promedio_ticket 
                        FROM pedidos p WHERE p.estado != 'cancelado' $where_date $where_sucursal";
                $params = [$desde, $hasta];
                if ($sucursal_id) $params[] = $sucursal_id;
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                echo json_encode(['success' => true, 'data' => $stmt->fetch()]);
                break;

            case 'ventas_por_sucursal':
                $sql = "SELECT s.nombre as sucursal, COUNT(p.id) as pedidos, COALESCE(SUM(p.total), 0) as total 
                        FROM pedidos p JOIN sucursales s ON p.sucursal_id = s.id 
                        WHERE p.estado != 'cancelado' $where_date $where_sucursal GROUP BY s.id";
                $params = [$desde, $hasta];
                if ($sucursal_id) $params[] = $sucursal_id;
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
                break;

            // --- BLOQUE 2: INVENTARIO ---
            case 'stock_critico':
                $sql = "SELECT p.nombre, v.talla, v.color, v.sku, suc.nombre as sucursal, s.cantidad 
                        FROM stock s JOIN variantes v ON s.variante_id = v.id 
                        JOIN productos p ON v.producto_id = p.id 
                        JOIN sucursales suc ON s.sucursal_id = suc.id 
                        WHERE s.cantidad < 5 ORDER BY s.cantidad ASC LIMIT 20";
                echo json_encode(['success' => true, 'data' => $pdo->query($sql)->fetchAll()]);
                break;

            case 'valorizacion_inventario':
                // Nota: Valorización simple basada en precio base * stock actual
                $sql = "SELECT p.nombre, COUNT(DISTINCT v.id) as variantes, SUM(s.cantidad) as total_stock, 
                               SUM(s.cantidad * p.precio_base) as valor_total 
                        FROM stock s JOIN variantes v ON s.variante_id = v.id 
                        JOIN productos p ON v.producto_id = p.id 
                        GROUP BY p.id";
                echo json_encode(['success' => true, 'data' => $pdo->query($sql)->fetchAll()]);
                break;

            // --- BLOQUE 3: CLIENTES/OPERACIONES ---
            case 'pedidos_por_estado':
                $sql = "SELECT estado, COUNT(*) as cantidad 
                        FROM pedidos WHERE fecha BETWEEN ? AND ? GROUP BY estado";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$desde, $hasta]);
                echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
                break;

            case 'top_clientes':
                $sql = "SELECT u.email, u.nombre_completo, COUNT(p.id) as pedidos, SUM(p.total) as total_gastado 
                        FROM pedidos p JOIN usuarios u ON p.cliente_id = u.id 
                        WHERE p.fecha BETWEEN ? AND ? GROUP BY u.id ORDER BY total_gastado DESC LIMIT 10";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$desde, $hasta]);
                echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
                break;

            // --- BLOQUE 4: AUDITORÍA ---
            case 'log_actividad':
                // Consulta a la BD de logs externa
                $sql_logs = "SELECT a.fecha, a.tipo, a.accion, u.email 
                             FROM logs_jhuntitu.actividad_usuario a 
                             LEFT JOIN tienda_mantas_andinas.usuarios u ON a.usuario_id = u.id 
                             ORDER BY a.fecha DESC LIMIT 50";
                // Usamos una nueva conexión para logs si es necesario, o PDO multi-query
                // Para simplificar, asumimos que el admin tiene acceso o usamos un join cruzado si las credenciales lo permiten.
                // Alternativa segura: Usar la tabla 'auditoria' local si existe, o logs_jhuntitu.
                // Intentaremos logs_jhuntitu:
                try {
                    $pdo_logs = new PDO('mysql:host=db;dbname=logs_jhuntitu;charset=utf8mb4', 'root', 'secret');
                    $stmt_logs = $pdo_logs->prepare($sql_logs);
                    $stmt_logs->execute();
                    echo json_encode(['success' => true, 'data' => $stmt_logs->fetchAll()]);
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'error' => 'No se pudo conectar a logs']);
                }
                break;

            default:
                echo json_encode(['success' => false, 'error' => 'Tipo de reporte inválido']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

$sucursales = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .stat-value{font-size:1.8rem;font-weight:700;}
        .nav-pills .nav-link{color:var(--text-secondary);background:transparent;border:1px solid var(--border-light);}
        .nav-pills .nav-link.active{background:var(--accent);color:#fff;border-color:var(--accent);}
        .nav-pills .nav-link:hover:not(.active){background:rgba(255,255,255,0.1);}
        .filter-box{background:rgba(0,0,0,0.2);border-radius:8px;padding:1rem;margin-bottom:1.5rem;}
        .loading-overlay{position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.7);display:none;align-items:center;justify-content:center;z-index:9999;}
    </style>
</head>
<body>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="text-center">
        <div class="spinner-border text-light" style="width: 3rem; height: 3rem;" role="status"></div>
        <p class="mt-2 text-light">Generando reporte...</p>
    </div>
</div>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📊 Centro de Reportes</a>
        <a href="index.php" class="btn btn-sm btn-outline-light">Volver</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    
    <!-- Filtros Globales -->
    <div class="filter-box row g-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label small text-secondary">📅 Desde</label>
            <input type="date" id="filterDesde" class="form-control" value="<?= date('Y-m-01') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small text-secondary">📅 Hasta</label>
            <input type="date" id="filterHasta" class="form-control" value="<?= date('Y-m-t') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small text-secondary"> Sucursal</label>
            <select id="filterSucursal" class="form-select">
                <option value="0">Todas las sucursales</option>
                <?php foreach($sucursales as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-primary w-100" onclick="cargarReporteActual()"><i class="bi bi-search me-2"></i>Actualizar Datos</button>
        </div>
    </div>

    <!-- Pestañas de Bloques -->
    <ul class="nav nav-pills mb-4 gap-2" id="reportTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="pills-ventas-tab" data-bs-toggle="pill" data-bs-target="#pills-ventas" type="button" role="tab" onclick="setTab('ventas')">💰 Ventas & Finanzas</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="pills-inventario-tab" data-bs-toggle="pill" data-bs-target="#pills-inventario" type="button" role="tab" onclick="setTab('inventario')">📦 Inventario</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="pills-clientes-tab" data-bs-toggle="pill" data-bs-target="#pills-clientes" type="button" role="tab" onclick="setTab('clientes')"> Clientes & Ops</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="pills-auditoria-tab" data-bs-toggle="pill" data-bs-target="#pills-auditoria" type="button" role="tab" onclick="setTab('auditoria')">🔍 Auditoría</button>
        </li>
    </ul>

    <div class="tab-content" id="reportTabContent">
        
        <!-- BLOQUE 1: VENTAS -->
        <div class="tab-pane fade show active" id="pills-ventas">
            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="card-glass p-3 text-center">
                        <h6 class="text-secondary">Total Ventas</h6>
                        <div class="stat-value text-success" id="ventasTotal">Bs. 0.00</div>
                        <small id="ventasCount">0 pedidos</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-glass p-3 text-center">
                        <h6 class="text-secondary">Promedio por Ticket</h6>
                        <div class="stat-value text-info" id="ventasPromedio">Bs. 0.00</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-glass p-3 text-center">
                        <h6 class="text-secondary">Período Analizado</h6>
                        <div class="stat-value small text-white mt-2" id="ventasPeriodo">-</div>
                    </div>
                </div>
            </div>
            
            <div class="card-glass p-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">📊 Ventas por Sucursal</h5>
                    <button class="btn btn-sm btn-outline-light" onclick="exportTable('tablaSucursales')">Exportar CSV</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-dark-custom table-hover" id="tablaSucursales">
                        <thead><tr><th>Sucursal</th><th>Pedidos</th><th>Total (Bs.)</th></tr></thead>
                        <tbody id="tbodyVentasSucursal"><tr><td colspan="3" class="text-center">Cargando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- BLOQUE 2: INVENTARIO -->
        <div class="tab-pane fade" id="pills-inventario">
            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="card-glass p-3">
                        <h5 class="mb-3 text-danger">⚠️ Stock Crítico (< 5 un.)</h5>
                        <div class="table-responsive">
                            <table class="table table-dark-custom table-sm">
                                <thead><tr><th>Producto</th><th>Var.</th><th>Sucursal</th><th>Stock</th></tr></thead>
                                <tbody id="tbodyStockCritico"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card-glass p-3">
                        <h5 class="mb-3 text-success">💎 Valorización de Inventario</h5>
                        <div class="table-responsive">
                            <table class="table table-dark-custom table-sm">
                                <thead><tr><th>Producto</th><th>Stock Total</th><th>Valor Estimado</th></tr></thead>
                                <tbody id="tbodyValorizacion"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BLOQUE 3: CLIENTES -->
        <div class="tab-pane fade" id="pills-clientes">
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="card-glass p-3">
                        <h5 class="mb-3">📋 Pedidos por Estado (Mes)</h5>
                        <div class="table-responsive">
                            <table class="table table-dark-custom table-sm">
                                <thead><tr><th>Estado</th><th>Cantidad</th></tr></thead>
                                <tbody id="tbodyEstados"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card-glass p-3">
                        <h5 class="mb-3">🏆 Top 10 Clientes</h5>
                        <div class="table-responsive">
                            <table class="table table-dark-custom table-sm">
                                <thead><tr><th>Cliente</th><th>Pedidos</th><th>Total Gastado</th></tr></thead>
                                <tbody id="tbodyTopClientes"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BLOQUE 4: AUDITORÍA -->
        <div class="tab-pane fade" id="pills-auditoria">
            <div class="card-glass p-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">📜 Historial de Actividad (Logs)</h5>
                    <small class="text-secondary">Últimos 50 registros de logs_jhuntitu</small>
                </div>
                <div class="table-responsive">
                    <table class="table table-dark-custom table-sm">
                        <thead><tr><th>Fecha</th><th>Usuario</th><th>Tipo</th><th>Acción</th></tr></thead>
                        <tbody id="tbodyLogs"></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    let currentTab = 'ventas';

    function setTab(tab) {
        currentTab = tab;
        // Cargar automáticamente al cambiar de pestaña
        cargarReporteActual();
    }

    function cargarReporteActual() {
        const desde = document.getElementById('filterDesde').value;
        const hasta = document.getElementById('filterHasta').value;
        const sucursal = document.getElementById('filterSucursal').value;
        
        const params = `?ajax=1&desde=${desde}&hasta=${hasta}&sucursal_id=${sucursal}`;
        
        // Mostrar carga
        document.getElementById('loadingOverlay').style.display = 'flex';

        // Cargar datos según la pestaña activa
        let promesa = null;
        
        if (currentTab === 'ventas') promesa = cargarVentas(params);
        else if (currentTab === 'inventario') promesa = cargarInventario(params);
        else if (currentTab === 'clientes') promesa = cargarClientes(params);
        else if (currentTab === 'auditoria') promesa = cargarAuditoria();
        
        // Cuando termine la carga (o falle), ocultar el overlay
        if(promesa) {
            promesa.then(() => {
                document.getElementById('loadingOverlay').style.display = 'none';
            }).catch(err => {
                console.error(err);
                document.getElementById('loadingOverlay').style.display = 'none';
            });
        }
    }

    function cargarVentas(params) {
        // Usamos Promise.all para esperar a que terminen ambas consultas
        const p1 = fetch(`reportes.php${params}&tipo=ventas_general`)
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                document.getElementById('ventasTotal').textContent = `Bs. ${parseFloat(res.data.total_ventas).toFixed(2)}`;
                document.getElementById('ventasCount').textContent = `${res.data.total_pedidos} pedidos`;
                document.getElementById('ventasPromedio').textContent = `Bs. ${parseFloat(res.data.promedio_ticket).toFixed(2)}`;
                document.getElementById('ventasPeriodo').textContent = `${document.getElementById('filterDesde').value} al ${document.getElementById('filterHasta').value}`;
            }
        });

        const p2 = fetch(`reportes.php${params}&tipo=ventas_por_sucursal`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyVentasSucursal');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    tbody.innerHTML += `<tr><td>${row.sucursal}</td><td>${row.pedidos}</td><td>Bs. ${parseFloat(row.total).toFixed(2)}</td></tr>`;
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center">Sin datos</td></tr>';
            }
        });

        return Promise.all([p1, p2]);
    }

    function cargarInventario(params) {
        const p1 = fetch(`reportes.php${params}&tipo=stock_critico`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyStockCritico');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${row.nombre} <small class="text-muted">(${row.sku})</small></td>
                        <td>${row.talla} ${row.color}</td>
                        <td>${row.sucursal}</td>
                        <td><span class="badge bg-danger">${row.cantidad}</span></td>
                    </tr>`;
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-success">✅ Stock OK</td></tr>';
            }
        });

        const p2 = fetch(`reportes.php${params}&tipo=valorizacion_inventario`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyValorizacion');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${row.nombre}</td>
                        <td>${row.total_stock}</td>
                        <td>Bs. ${parseFloat(row.valor_total).toFixed(2)}</td>
                    </tr>`;
                });
            }
        });

        return Promise.all([p1, p2]);
    }

    function cargarClientes(params) {
        const p1 = fetch(`reportes.php${params}&tipo=pedidos_por_estado`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyEstados');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    const badge = row.estado === 'pendiente' ? 'bg-warning text-dark' : (row.estado === 'entregado' ? 'bg-success' : 'bg-info');
                    tbody.innerHTML += `<tr><td><span class="badge ${badge}">${row.estado}</span></td><td>${row.cantidad}</td></tr>`;
                });
            }
        });

        const p2 = fetch(`reportes.php${params}&tipo=top_clientes`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyTopClientes');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${row.nombre_completo || row.email}</td>
                        <td>${row.pedidos}</td>
                        <td>Bs. ${parseFloat(row.total_gastado).toFixed(2)}</td>
                    </tr>`;
                });
            }
        });

        return Promise.all([p1, p2]);
    }

    function cargarAuditoria() {
        return fetch(`reportes.php?ajax=1&tipo=log_actividad`)
        .then(r => r.json())
        .then(res => {
            const tbody = document.getElementById('tbodyLogs');
            tbody.innerHTML = '';
            if(res.success && res.data.length > 0) {
                res.data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${new Date(row.fecha).toLocaleString()}</td>
                        <td>${row.email || 'Sistema'}</td>
                        <td>${row.tipo}</td>
                        <td>${row.accion}</td>
                    </tr>`;
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center">Sin logs</td></tr>';
            }
        });
    }

    function exportTable(tableId) {
        let csv = [];
        let rows = document.querySelectorAll(`#${tableId} tr`);
        for (let i = 0; i < rows.length; i++) {
            let row = [], cols = rows[i].querySelectorAll("td, th");
            for (let j = 0; j < cols.length; j++) row.push(cols[j].innerText);
            csv.push(row.join(","));
        }
        let csvFile = new Blob([csv.join("\n")], {type: "text/csv"});
        let downloadLink = document.createElement("a");
        downloadLink.download = "reporte_ventas.csv";
        downloadLink.href = window.URL.createObjectURL(csvFile);
        downloadLink.style.display = "none";
        document.body.appendChild(downloadLink);
        downloadLink.click();
    }

    // Cargar por defecto al iniciar
    window.onload = () => cargarReporteActual();
</script>
</body>
</html>