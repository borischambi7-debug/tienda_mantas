<?php
declare(strict_types=1);
date_default_timezone_set('America/La_Paz');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/facturacion.php';
requireRole(['admin', 'vendedor']);

// =============================================================================
// 💳 Cargar datos de pago (QR y banco) desde configuración
// =============================================================================
$qr_image = '';
$banco_nombre = 'Banco Unión';
$banco_cuenta = '';
$banco_titular = 'JHUNTITU';
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('qr_pago_url','banco_nombre','banco_numero_cuenta','banco_titular')");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        switch ($row['clave']) {
            case 'qr_pago_url':          $qr_image     = $row['valor']; break;
            case 'banco_nombre':         $banco_nombre = $row['valor'] ?: $banco_nombre; break;
            case 'banco_numero_cuenta':  $banco_cuenta = $row['valor']; break;
            case 'banco_titular':        $banco_titular= $row['valor'] ?: $banco_titular; break;
        }
    }
} catch (Exception $e) { error_log("Config pago: ".$e->getMessage()); }

// =============================================================================
// 🔹 AJAX: Acciones
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (ob_get_level()) ob_end_clean();
    ob_start();
    $prevErr = ini_set('display_errors', '0');
    error_reporting(0);
    header('Content-Type: application/json; charset=utf-8');

    try {
        $action = $_POST['action'];

        // 1️⃣ Registrar Entrega
        if ($action === 'registrar_entrega') {
            $id     = (int)($_POST['id'] ?? 0);
            $origen = $_POST['origen'] ?? 'reservas';
            $monto  = (float)($_POST['monto_recibido'] ?? 0);
            $metodo = trim($_POST['metodo_pago'] ?? 'Efectivo');

            if ($id <= 0) throw new Exception('ID inválido');
            if ($monto <= 0) throw new Exception('Monto inválido');

            if ($origen === 'pedidos') {
                $stmt = $pdo->prepare("SELECT adelanto FROM pedidos WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) throw new Exception('Pedido no encontrado');
                $pdo->prepare("UPDATE pedidos SET estado='entregado', adelanto = ? WHERE id = ?")
                    ->execute([(float)$row['adelanto'] + $monto, $id]);
            } else {
                $stmt = $pdo->prepare("SELECT adelanto FROM reservas WHERE id = ?");
                $stmt->execute([$id]);
                $adel = (float)($stmt->fetchColumn() ?: 0);
                $pdo->prepare("UPDATE reservas SET estado='recogida', fecha_recogida=NOW(), adelanto = ? WHERE id = ?")
                    ->execute([$adel + $monto, $id]);
            }

            if (ob_get_level()) ob_end_clean();
            echo json_encode(['success' => true, 'metodo' => $metodo, 'monto' => $monto], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 2️⃣ Vista previa de factura
        if ($action === 'vista_previa_factura') {
            $id     = (int)($_POST['id'] ?? 0);
            $origen = $_POST['origen'] ?? 'reservas';
            $nit    = trim($_POST['nit_ci'] ?? '0');
            $cli    = trim($_POST['cliente'] ?? '');

            if ($id <= 0) throw new Exception('ID inválido');

            $r = null;
            if ($origen === 'pedidos') {
                $stmt = $pdo->prepare("
                    SELECT p.id, p.tracking_code AS code, p.estado, p.total, p.adelanto,
                           u.email AS cliente_email, s.nombre AS sucursal_nombre,
                           COALESCE(pr.nombre, 'Pedido personalizado') AS producto_nombre,
                           COALESCE(v.talla, '') AS talla, COALESCE(v.color, '') AS color,
                           COALESCE(pd.cantidad, 1) AS cantidad
                    FROM pedidos p
                    LEFT JOIN usuarios u      ON p.cliente_id = u.id
                    LEFT JOIN sucursales s    ON p.sucursal_id = s.id
                    LEFT JOIN pedido_detalles pd ON pd.pedido_id = p.id
                    LEFT JOIN variantes v     ON pd.variante_id = v.id
                    LEFT JOIN productos pr    ON v.producto_id = pr.id
                    WHERE p.id = ? LIMIT 1
                ");
                $stmt->execute([$id]);
                $r = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $stmt = $pdo->prepare("
                    SELECT r.id, r.code, r.estado, r.cantidad, r.precio, r.adelanto,
                           u.email AS cliente_email, s.nombre AS sucursal_nombre,
                           p.nombre AS producto_nombre,
                           COALESCE(v.talla, '') AS talla, COALESCE(v.color, '') AS color
                    FROM reservas r
                    JOIN usuarios u   ON r.cliente_id = u.id
                    JOIN variantes v  ON r.variante_id = v.id
                    JOIN productos p  ON v.producto_id = p.id
                    JOIN sucursales s ON r.sucursal_id = s.id
                    WHERE r.id = ? LIMIT 1
                ");
                $stmt->execute([$id]);
                $r = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if (!$r) throw new Exception('Reserva no encontrada');

            $total    = (float)($r['total'] ?? ((float)$r['precio'] * (int)$r['cantidad']));
            $adelanto = (float)($r['adelanto'] ?? 0);
            $saldo    = max(0, $total - $adelanto);

            if (ob_get_level()) ob_end_clean();
            ini_set('display_errors', $prevErr);

            echo json_encode([
                'success'        => true,
                'reserva'        => $r,
                'total'          => $total,
                'saldo'          => $saldo,
                'nit_ci'         => $nit,
                'cliente_nombre' => $cli ?: ($r['cliente_email'] ?? '')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 3️⃣ Generar factura
        if ($action === 'generar_factura_reserva') {
            $id     = (int)$_POST['id'];
            $origen = $_POST['origen'] ?? 'reservas';
            $total  = (float)$_POST['total'];
            $cliente = $_POST['cliente'];
            $nit    = $_POST['nit_ci'] ?? '0';

            $tipo_fac = ($origen === 'pedidos') ? 'pedido' : 'reserva';
            $datos    = ['nombre' => $cliente, 'nit_ci' => $nit];
            $res      = FacturacionService::generarFactura($tipo_fac, $id, $datos, $total);

            if (!empty($res['success'])) {
                if ($origen === 'pedidos') {
                    $pdo->prepare("UPDATE pedidos SET estado='facturado' WHERE id=?")->execute([$id]);
                } else {
                    $pdo->prepare("UPDATE reservas SET estado='facturado' WHERE id=?")->execute([$id]);
                }
            }

            if (ob_get_level()) ob_end_clean();
            ini_set('display_errors', $prevErr);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            exit;
        }

        throw new Exception('Acción inválida: ' . $action);

    } catch (Exception $e) {
        if (ob_get_level()) ob_end_clean();
        ini_set('display_errors', $prevErr);
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// =============================================================================
// 📊 CARGA UNIFICADA: tabla reservas + reservas del chatbot (pedidos RES-)
// =============================================================================
$reservas = [];

try {
    $rows = $pdo->query("
        SELECT r.id, r.code, r.fecha_creacion as fecha, r.estado, r.cantidad, r.precio, r.adelanto,
               u.email as cliente_email, u.telefono as cliente_telefono,
               p.nombre as producto_nombre, p.imagen_url as producto_imagen,
               v.talla, v.color, s.nombre as sucursal_nombre
        FROM reservas r
        JOIN usuarios u ON r.cliente_id=u.id
        JOIN variantes v ON r.variante_id=v.id
        JOIN productos p ON v.producto_id=p.id
        JOIN sucursales s ON r.sucursal_id=s.id
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) { $r['origen'] = 'reservas'; $reservas[] = $r; }
} catch (Exception $e) { error_log("reservas: ".$e->getMessage()); }

try {
    $rows = $pdo->query("
        SELECT p.id, p.tracking_code as code, p.fecha,
               p.estado, p.total, p.adelanto,
               u.email as cliente_email, u.telefono as cliente_telefono,
               COALESCE(pr.nombre, p.descripcion_personalizado, 'Pedido personalizado') as producto_nombre,
               pr.imagen_url as producto_imagen,
               COALESCE(v.talla,'') as talla, COALESCE(v.color,'') as color,
               s.nombre as sucursal_nombre,
               COALESCE(pd.cantidad,1) as cantidad,
               COALESCE(pd.precio_unitario, 0) as precio
        FROM pedidos p
        LEFT JOIN usuarios u ON p.cliente_id=u.id
        LEFT JOIN sucursales s ON p.sucursal_id=s.id
        LEFT JOIN pedido_detalles pd ON pd.pedido_id=p.id
        LEFT JOIN variantes v ON pd.variante_id=v.id
        LEFT JOIN productos pr ON v.producto_id=pr.id
        WHERE p.tracking_code LIKE 'RES-%'
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) { $r['origen'] = 'pedidos'; $reservas[] = $r; }
} catch (Exception $e) { error_log("pedidos-res: ".$e->getMessage()); }

usort($reservas, fn($a,$b) => strtotime($b['fecha']) <=> strtotime($a['fecha']));

function norm_estado($e) {
    $e = strtolower(trim($e));
    if ($e === 'facturado') return 'facturado';
    if (in_array($e, ['recogida','entregado'])) return 'recogida';
    return 'pendiente';
}

$total_reservas = count($reservas);
$pendientes = $recogidas = $facturadas = $monto_pendiente = 0;
foreach ($reservas as $r) {
    $tot = (float)($r['total'] ?? ((float)$r['precio'] * (int)$r['cantidad']));
    $monto_pendiente += max(0, $tot - (float)$r['adelanto']);
    $cat = norm_estado($r['estado']);
    if ($cat==='pendiente') $pendientes++;
    elseif ($cat==='recogida') $recogidas++;
    else $facturadas++;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservas | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;--purple:#a78bfa;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:16px;color:#fff;}
        .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem;margin-bottom:1.5rem;}
        .kpi-card{background:var(--bg-card);border:1px solid var(--border-light);border-radius:14px;padding:1.25rem;position:relative;overflow:hidden;transition:all .3s;cursor:pointer;}
        .kpi-card:hover{transform:translateY(-4px);box-shadow:0 10px 25px rgba(0,0,0,.3);border-color:var(--accent);}
        .kpi-card.active{border-color:var(--accent);background:rgba(59,130,246,.1);}
        .kpi-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(135deg,#667eea,#764ba2);}
        .kpi-card.k2::before{background:linear-gradient(135deg,#4facfe,#00f2fe);}
        .kpi-card.k3::before{background:linear-gradient(135deg,#43e97b,#38f9d7);}
        .kpi-card.k4::before{background:linear-gradient(135deg,#f093fb,#f5576c);}
        .kpi-card.k5::before{background:linear-gradient(135deg,#f59e0b,#ef4444);}
        .kpi-icon{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;margin-bottom:.75rem;background:rgba(255,255,255,.06);}
        .kpi-card.k1 .kpi-icon{color:#a78bfa;}.kpi-card.k2 .kpi-icon{color:#60a5fa;}.kpi-card.k3 .kpi-icon{color:#34d399;}.kpi-card.k4 .kpi-icon{color:#f472b6;}.kpi-card.k5 .kpi-icon{color:#fbbf24;}
        .kpi-value{font-size:1.75rem;font-weight:800;line-height:1;margin-bottom:.25rem;}
        .kpi-label{font-size:.75rem;color:var(--text-secondary);text-transform:uppercase;letter-spacing:.5px;font-weight:600;}
        .filter-tabs{display:flex;gap:.5rem;flex-wrap:wrap;}
        .filter-tab{padding:.5rem 1rem;border-radius:50px;background:var(--bg-card);border:1px solid var(--border-light);color:var(--text-secondary);font-size:.85rem;font-weight:600;cursor:pointer;transition:.2s;display:flex;align-items:center;gap:.4rem;}
        .filter-tab:hover{border-color:var(--accent);color:#fff;}
        .filter-tab.active{background:var(--accent);color:#fff;border-color:var(--accent);}
        .filter-tab .count{background:rgba(255,255,255,.15);padding:1px 8px;border-radius:10px;font-size:.7rem;}
        .search-bar{background:rgba(255,255,255,.06);border:1px solid var(--border-light);color:var(--text-primary);border-radius:10px;padding:.6rem 1rem;}
        .search-bar:focus{background:rgba(255,255,255,.1);border-color:var(--accent);color:#fff;box-shadow:0 0 0 .2rem rgba(59,130,246,.2);}
        .search-bar::placeholder{color:var(--text-secondary);}
        .table-container{background:var(--bg-card);border:1px solid var(--border-light);border-radius:16px;overflow:hidden;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);margin:0;}
        .table-dark-custom th{color:var(--text-secondary);font-weight:700;font-size:.72rem;text-transform:uppercase;letter-spacing:.5px;padding:1rem .75rem;background:rgba(255,255,255,.02);border-bottom:1px solid var(--border-light)!important;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;padding:.9rem .75rem;font-size:.88rem;}
        .table-dark-custom tbody tr{transition:.2s;}
        .table-dark-custom tbody tr:hover{background:rgba(59,130,246,.08);}
        .status-badge{padding:.35rem .85rem;border-radius:50px;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;display:inline-flex;align-items:center;gap:.35rem;}
        .status-badge::before{content:'';width:6px;height:6px;border-radius:50%;background:currentColor;}
        .status-pendiente{background:rgba(245,158,11,.15);color:#fbbf24;}
        .status-recogida{background:rgba(16,185,129,.15);color:#34d399;}
        .status-facturado{background:rgba(167,139,250,.15);color:#a78bfa;}
        .producto-cell{display:flex;align-items:center;gap:.75rem;}
        .producto-thumb{width:44px;height:44px;border-radius:8px;object-fit:cover;background:linear-gradient(135deg,#1e293b,#334155);flex-shrink:0;}
        .producto-info .name{font-weight:600;font-size:.88rem;}
        .producto-info .meta{font-size:.72rem;color:var(--text-secondary);}
        .btn-action{padding:.4rem .85rem;border-radius:8px;font-size:.78rem;font-weight:600;border:none;transition:.2s;display:inline-flex;align-items:center;gap:.35rem;}
        .btn-entregar{background:var(--success);color:#fff;}.btn-entregar:hover{background:#059669;color:#fff;}
        .btn-facturar{background:var(--purple);color:#fff;}.btn-facturar:hover{background:#8b5cf6;color:#fff;}
        .btn-ver{background:rgba(255,255,255,.08);color:#fff;border:1px solid var(--border-light);}.btn-ver:hover{background:rgba(255,255,255,.15);color:#fff;}
        .badge-origen{font-size:.6rem;font-weight:700;padding:2px 7px;border-radius:6px;margin-left:6px;}
        .badge-chat{background:rgba(37,211,102,.15);color:#25D366;}
        .badge-manual{background:rgba(59,130,246,.15);color:#60a5fa;}
        .modal-content{background:#1e293b;color:var(--text-primary);border:1px solid var(--border-light);border-radius:16px;}
        .modal-header{border-bottom:1px solid var(--border-light);padding:1.25rem;}
        .modal-footer{border-top:1px solid var(--border-light);}
        .btn-close{filter:invert(1);}
        .form-control{background:rgba(255,255,255,.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus{background:rgba(255,255,255,.1);border-color:var(--accent);color:#fff;box-shadow:0 0 0 .2rem rgba(59,130,246,.2);}
        .invoice-preview{background:#fff;color:#0f172a;border-radius:12px;padding:1.5rem;font-family:'Courier New',monospace;max-height:400px;overflow-y:auto;}
        .invoice-preview h4{text-align:center;font-weight:800;border-bottom:2px dashed #94a3b8;padding-bottom:.75rem;margin-bottom:1rem;}
        .invoice-preview .inv-header{display:flex;justify-content:space-between;margin-bottom:1rem;font-size:.8rem;}
        .invoice-preview .inv-row{display:flex;justify-content:space-between;padding:.4rem 0;font-size:.85rem;border-bottom:1px dotted #cbd5e1;}
        .invoice-preview .inv-total{display:flex;justify-content:space-between;padding:.75rem 0;font-size:1.1rem;font-weight:800;border-top:2px solid #0f172a;margin-top:.5rem;}
        .invoice-preview .inv-saldo{background:#fef3c7;padding:.5rem;border-radius:6px;font-size:.85rem;margin-top:.5rem;text-align:center;}
        .invoice-preview .inv-footer{text-align:center;font-size:.7rem;color:#64748b;margin-top:1rem;border-top:1px dashed #94a3b8;padding-top:.75rem;}
        .empty-state{text-align:center;padding:4rem 2rem;color:var(--text-secondary);}
        .empty-state i{font-size:4rem;opacity:.3;margin-bottom:1rem;}
        @keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}

        /* ✅ MODAL ENTREGA */
        .resumen-entrega{background:rgba(255,255,255,.03);border:1px solid var(--border-light);border-radius:12px;padding:1rem;margin-bottom:1rem;}
        .resumen-row{display:flex;justify-content:space-between;align-items:center;padding:.5rem 0;border-bottom:1px solid var(--border-light);}
        .resumen-row:last-child{border-bottom:none;}
        .resumen-label{color:var(--text-secondary);font-size:.9rem;display:flex;align-items:center;gap:.5rem;}
        .resumen-value{font-weight:700;font-size:1rem;}
        .resumen-value.total{color:var(--text-primary);font-size:1.1rem;}
        .resumen-value.adelanto{color:var(--success);}
        .resumen-value.saldo{color:var(--danger);font-size:1.25rem;}
        .resumen-divider{height:2px;background:var(--border-light);margin:.5rem 0;}
        .metodos-pago{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin-bottom:1rem;}
        .metodo-pago{background:rgba(255,255,255,.04);border:2px solid var(--border-light);border-radius:10px;padding:.75rem .5rem;text-align:center;cursor:pointer;transition:all .2s;}
        .metodo-pago:hover{background:rgba(255,255,255,.08);border-color:var(--accent);}
        .metodo-pago.active{background:rgba(59,130,246,.1);border-color:var(--accent);}
        .metodo-pago i{font-size:1.5rem;display:block;margin-bottom:.25rem;}
        .metodo-pago span{font-size:.75rem;font-weight:600;}
        .metodo-pago input{display:none;}
        .monto-input-wrapper{position:relative;margin-bottom:1rem;}
        .monto-input-wrapper .form-control{font-size:1.5rem;font-weight:700;text-align:center;padding:1rem;}
        .monto-input-wrapper .input-prefix{position:absolute;left:1rem;top:50%;transform:translateY(-50%);color:var(--text-secondary);font-weight:600;}
        .pago-info{background:rgba(255,255,255,.03);border:1px solid var(--border-light);border-radius:10px;padding:1rem;margin-top:1rem;display:none;animation:fadeIn .3s ease;}
        .pago-info.active{display:block;}
        @keyframes fadeIn{from{opacity:0;transform:translateY(-10px);}to{opacity:1;transform:translateY(0);}}
        .qr-display{text-align:center;padding:1rem;}
        .qr-display img{max-width:200px;border-radius:8px;background:#fff;padding:8px;}
        .qr-display p{font-size:.8rem;color:var(--text-secondary);margin-top:.5rem;}
        .bank-display{padding:.5rem;}
        .bank-row{display:flex;justify-content:space-between;padding:.4rem 0;border-bottom:1px solid var(--border-light);font-size:.85rem;}
        .bank-row:last-child{border-bottom:none;}
        .bank-row .label{color:var(--text-secondary);}
        .bank-row .value{font-weight:600;color:var(--text-primary);}
        .bank-row .value.copyable{cursor:pointer;color:var(--accent);}
        .bank-row .value.copyable:hover{text-decoration:underline;}
        .copy-hint{font-size:.7rem;color:var(--text-secondary);text-align:center;margin-top:.5rem;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-box-seam me-2"></i>Reservas y Entregas</a>
        <a href="index.php" class="btn btn-sm btn-outline-light"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-3 px-md-4 pb-5">
    <div class="kpi-grid">
        <div class="kpi-card k1 active" data-filter="todas"><div class="kpi-icon"><i class="bi bi-collection"></i></div><div class="kpi-value"><?= $total_reservas ?></div><div class="kpi-label">Total Reservas</div></div>
        <div class="kpi-card k2" data-filter="pendiente"><div class="kpi-icon"><i class="bi bi-clock-history"></i></div><div class="kpi-value"><?= $pendientes ?></div><div class="kpi-label">Pendientes</div></div>
        <div class="kpi-card k3" data-filter="recogida"><div class="kpi-icon"><i class="bi bi-check-circle"></i></div><div class="kpi-value"><?= $recogidas ?></div><div class="kpi-label">Recogidas</div></div>
        <div class="kpi-card k4" data-filter="facturado"><div class="kpi-icon"><i class="bi bi-receipt"></i></div><div class="kpi-value"><?= $facturadas ?></div><div class="kpi-label">Facturadas</div></div>
        <div class="kpi-card k5"><div class="kpi-icon"><i class="bi bi-cash-stack"></i></div><div class="kpi-value">Bs. <?= number_format($monto_pendiente,0) ?></div><div class="kpi-label">Por Cobrar</div></div>
    </div>

    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <div class="filter-tabs">
            <button class="filter-tab active" data-filter="todas">📋 Todas <span class="count"><?= $total_reservas ?></span></button>
            <button class="filter-tab" data-filter="pendiente">⏳ Pendientes <span class="count"><?= $pendientes ?></span></button>
            <button class="filter-tab" data-filter="recogida">✅ Recogidas <span class="count"><?= $recogidas ?></span></button>
            <button class="filter-tab" data-filter="facturado">🧾 Facturadas <span class="count"><?= $facturadas ?></span></button>
        </div>
        <input type="text" id="searchInput" class="search-bar form-control" style="max-width:300px;margin-left:auto;" placeholder="🔍 Buscar código, cliente, producto...">
    </div>

    <div class="table-container">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0" id="reservasTable">
                <thead><tr><th>Código</th><th>Cliente</th><th>Producto</th><th>Sucursal</th><th>Total</th><th>Adelanto</th><th>Saldo</th><th>Estado</th><th>Fecha</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php if(empty($reservas)): ?>
                    <tr><td colspan="10"><div class="empty-state"><i class="bi bi-inbox"></i><h5>No hay reservas</h5></div></td></tr>
                <?php else: foreach($reservas as $r):
                    $total = (float)($r['total'] ?? ((float)$r['precio'] * (int)$r['cantidad']));
                    $saldo = max(0, $total - (float)$r['adelanto']);
                    $cat = norm_estado($r['estado']);
                    $estado_class = 'status-'.$cat;
                    $img = '';
                    if (!empty($r['producto_imagen'])) $img = strpos($r['producto_imagen'],'http')===0 ? $r['producto_imagen'] : '/'.ltrim($r['producto_imagen'],'/');
                    $buscar = strtolower(($r['code']??'').' '.($r['cliente_email']??'').' '.($r['producto_nombre']??''));
                ?>
                <tr data-cat="<?= $cat ?>" data-search="<?= e($buscar) ?>">
                    <td class="fw-bold text-info small">
                        <?= e($r['code']) ?>
                        <?php if($r['origen']==='pedidos'): ?><span class="badge-origen badge-chat">CHAT</span>
                        <?php else: ?><span class="badge-origen badge-manual">MANUAL</span><?php endif; ?>
                    </td>
                    <td>
                        <div style="font-size:.82rem;"><?= e($r['cliente_email']) ?></div>
                        <?php if(!empty($r['cliente_telefono'])): ?><div style="font-size:.7rem;color:var(--text-secondary);"><i class="bi bi-telephone"></i> <?= e($r['cliente_telefono']) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <div class="producto-cell">
                            <?php if($img): ?><img src="<?= e($img) ?>" class="producto-thumb" onerror="this.style.display='none'">
                            <?php else: ?><div class="producto-thumb" style="display:flex;align-items:center;justify-content:center;color:#64748b;"><i class="bi bi-image"></i></div><?php endif; ?>
                            <div class="producto-info"><div class="name"><?= e($r['producto_nombre']) ?></div>
                            <div class="meta">x<?= (int)$r['cantidad'] ?><?= !empty($r['talla'])?' · '.e($r['talla']):'' ?><?= !empty($r['color'])?' · '.e($r['color']):'' ?></div></div>
                        </div>
                    </td>
                    <td style="font-size:.8rem;"><?= e($r['sucursal_nombre']) ?></td>
                    <td class="fw-bold">Bs. <?= number_format($total,2) ?></td>
                    <td class="text-success small">Bs. <?= number_format((float)$r['adelanto'],2) ?></td>
                    <td class="<?= $saldo>0?'text-danger fw-bold':'text-success' ?>"><?= $saldo>0?'Bs. '.number_format($saldo,2):'✓ Pagado' ?></td>
                    <td><span class="status-badge <?= $estado_class ?>"><?= e($r['estado']) ?></span></td>
                    <td style="font-size:.75rem;color:var(--text-secondary);"><?= date('d/m/Y',strtotime($r['fecha'])) ?><br><?= date('H:i',strtotime($r['fecha'])) ?></td>
                    <td class="text-end">
                        <?php if($cat==='pendiente'): ?>
                            <button class="btn-action btn-entregar" onclick="abrirModalEntrega('<?= $r['id'] ?>','<?= $r['origen'] ?>',<?= $total ?>,<?= (float)$r['adelanto'] ?>)"><i class="bi bi-check-circle"></i> Entregar</button>
                        <?php elseif($cat==='recogida'): ?>
                            <button class="btn-action btn-facturar" onclick="abrirVistaPrevia('<?= $r['id'] ?>','<?= $r['origen'] ?>','<?= e($r['cliente_email']) ?>',<?= $total ?>)"><i class="bi bi-receipt"></i> Facturar</button>
                        <?php else: ?>
                            <a href="ver_factura.php?factura_id=<?= $r['id'] ?>&tipo=<?= $r['origen']==='pedidos'?'pedido':'reserva' ?>" target="_blank" class="btn-action btn-ver"><i class="bi bi-file-earmark-text"></i> Ver</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ✅ MODAL ENTREGA CON QR Y BANCO DESDE CONFIGURACIÓN -->
<div class="modal fade" id="entregaModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-check-circle-fill text-success me-2"></i>Registrar Entrega</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body">
        <div class="resumen-entrega">
            <div class="resumen-row">
                <span class="resumen-label"><i class="bi bi-tag"></i> Total del pedido</span>
                <span class="resumen-value total" id="ent_total">Bs. 0.00</span>
            </div>
            <div class="resumen-row">
                <span class="resumen-label"><i class="bi bi-cash-stack"></i> Adelanto pagado</span>
                <span class="resumen-value adelanto" id="ent_adelanto">Bs. 0.00</span>
            </div>
            <div class="resumen-divider"></div>
            <div class="resumen-row">
                <span class="resumen-label"><i class="bi bi-exclamation-circle"></i> Saldo pendiente</span>
                <span class="resumen-value saldo" id="ent_saldo">Bs. 0.00</span>
            </div>
        </div>

        <label class="form-label small mb-2"><i class="bi bi-credit-card me-1"></i> Método de pago</label>
        <div class="metodos-pago">
            <label class="metodo-pago active" onclick="selectMetodo('Efectivo', this)">
                <input type="radio" name="metodo_pago" value="Efectivo" checked>
                <i class="bi bi-cash-stack text-success"></i><span>Efectivo</span>
            </label>
            <label class="metodo-pago" onclick="selectMetodo('QR', this)">
                <input type="radio" name="metodo_pago" value="QR">
                <i class="bi bi-qr-code text-primary"></i><span>Código QR</span>
            </label>
            <label class="metodo-pago" onclick="selectMetodo('Transferencia', this)">
                <input type="radio" name="metodo_pago" value="Transferencia">
                <i class="bi bi-bank text-info"></i><span>Transferencia</span>
            </label>
        </div>

        <div id="infoEfectivo" class="pago-info active">
            <p class="text-center text-secondary mb-0"><i class="bi bi-info-circle me-1"></i> Pague el saldo restante en efectivo</p>
        </div>

        <!-- ✅ QR REAL desde configuración (ruta ../ para estar en admin/) -->
        <div id="infoQR" class="pago-info">
            <div class="qr-display">
                <?php if(!empty($qr_image) && file_exists(__DIR__ . '/../' . $qr_image)): ?>
                    <img src="../<?= e($qr_image) ?>" alt="QR de pago">
                    <p>Escanea el código QR para pagar Bs. <span class="qr-monto">0.00</span></p>
                <?php else: ?>
                    <div style="padding:2rem;color:var(--text-secondary);">
                        <i class="bi bi-qr-code" style="font-size:3rem;"></i>
                        <p class="mt-2 mb-0">⚠️ QR no configurado.<br>Ve a <strong>Configuración → QR de Pago</strong> y sube la imagen.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ✅ Datos bancarios reales desde configuración -->
        <div id="infoTransferencia" class="pago-info">
            <div class="bank-display">
                <div class="bank-row"><span class="label"><i class="bi bi-bank me-1"></i> Banco:</span><span class="value"><?= e($banco_nombre) ?></span></div>
                <div class="bank-row"><span class="label"><i class="bi bi-credit-card me-1"></i> N° Cuenta:</span><span class="value copyable" onclick="copiarTexto('<?= e($banco_cuenta) ?>')"><?= e($banco_cuenta ?: '— no configurado —') ?></span></div>
                <div class="bank-row"><span class="label"><i class="bi bi-person me-1"></i> Titular:</span><span class="value"><?= e($banco_titular) ?></span></div>
                <div class="bank-row"><span class="label"><i class="bi bi-currency-dollar me-1"></i> Monto:</span><span class="value text-danger" id="trans_monto">Bs. 0.00</span></div>
                <div class="copy-hint"><i class="bi bi-hand-index-thumb me-1"></i> Click en el número de cuenta para copiar</div>
            </div>
        </div>

        <label class="form-label small mt-3"><i class="bi bi-currency-dollar me-1"></i> Monto a pagar (saldo restante)</label>
        <div class="monto-input-wrapper">
            <span class="input-prefix">Bs.</span>
            <input type="number" id="inp_monto_recibido" class="form-control" step="0.01" min="0">
        </div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-ver" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-entregar" onclick="confirmarEntrega()"><i class="bi bi-check-circle me-1"></i> Confirmar Entrega</button>
    </div>
</div></div></div>

<!-- Modal Factura -->
<div class="modal fade" id="facturaModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-receipt-cutoff me-2" style="color:var(--purple);"></i>Vista Previa de Factura</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="row g-3 mb-3"><div class="col-md-6"><label class="form-label small">NIT / CI</label><input type="text" id="inp_nit_ci" class="form-control" placeholder="0"></div><div class="col-md-6"><label class="form-label small">Nombre Cliente</label><input type="text" id="inp_cliente_nombre" class="form-control"></div></div>
        <div id="invoicePreview" class="invoice-preview"><div class="text-center py-5"><i class="bi bi-arrow-repeat" style="font-size:2rem;animation:spin 1s linear infinite;"></i></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-ver" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-facturar" id="btnGenerarFactura" onclick="confirmarFactura()"><i class="bi bi-printer"></i> Generar Factura</button></div>
</div></div></div>

<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;"><div id="liveToast" class="toast align-items-center text-white border-0" role="alert"><div class="d-flex"><div class="toast-body" id="toastBody"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let currentReservaId=0,currentSaldo=0,currentTotal=0,currentCliente='',currentOrigen='reservas',currentMetodo='Efectivo';
const entregaModal=new bootstrap.Modal(document.getElementById('entregaModal'));
const facturaModal=new bootstrap.Modal(document.getElementById('facturaModal'));
function showToast(m,t='success'){const el=document.getElementById('liveToast');el.className=`toast align-items-center text-white border-0 bg-${t}`;document.getElementById('toastBody').innerHTML=m;new bootstrap.Toast(el,{delay:3000}).show();}

document.querySelectorAll('.filter-tab,.kpi-card[data-filter]').forEach(el=>el.addEventListener('click',()=>{
    document.querySelectorAll('.filter-tab,.kpi-card').forEach(x=>x.classList.remove('active'));
    document.querySelectorAll('.filter-tab,.kpi-card').forEach(x=>{if(x.dataset.filter===el.dataset.filter)x.classList.add('active');});
    aplicar();
}));
document.getElementById('searchInput').addEventListener('input',aplicar);
function aplicar(){const f=document.querySelector('.filter-tab.active').dataset.filter;const term=document.getElementById('searchInput').value.toLowerCase().trim();
    document.querySelectorAll('#reservasTable tbody tr[data-cat]').forEach(r=>{r.style.display=(f==='todas'||r.dataset.cat===f)&&(!term||r.dataset.search.includes(term))?'':'none';});}

function selectMetodo(metodo, el) {
    currentMetodo = metodo;
    document.querySelectorAll('.metodo-pago').forEach(m => m.classList.remove('active'));
    el.classList.add('active');
    el.querySelector('input').checked = true;
    document.querySelectorAll('.pago-info').forEach(info => info.classList.remove('active'));
    if (metodo === 'Efectivo') document.getElementById('infoEfectivo').classList.add('active');
    else if (metodo === 'QR') document.getElementById('infoQR').classList.add('active');
    else if (metodo === 'Transferencia') document.getElementById('infoTransferencia').classList.add('active');
}

function copiarTexto(texto) {
    if (!texto || texto.includes('no configurado')) { showToast('⚠️ No hay número de cuenta configurado', 'warning'); return; }
    navigator.clipboard.writeText(texto).then(() => showToast('✅ Número de cuenta copiado', 'success'))
    .catch(() => { const i=document.createElement('input');i.value=texto;document.body.appendChild(i);i.select();document.execCommand('copy');document.body.removeChild(i);showToast('✅ Copiado', 'success'); });
}

function abrirModalEntrega(id,origen,total,adel){
    currentReservaId=id;currentOrigen=origen;currentSaldo=total-adel;
    document.getElementById('ent_total').textContent='Bs. '+total.toFixed(2);
    document.getElementById('ent_adelanto').textContent='Bs. '+adel.toFixed(2);
    document.getElementById('ent_saldo').textContent='Bs. '+currentSaldo.toFixed(2);
    document.getElementById('inp_monto_recibido').value=currentSaldo.toFixed(2);
    // Sincronizar monto en QR y transferencia
    document.querySelectorAll('.qr-monto').forEach(x=>x.textContent=currentSaldo.toFixed(2));
    const tm=document.getElementById('trans_monto'); if(tm) tm.textContent='Bs. '+currentSaldo.toFixed(2);
    // Reset a Efectivo
    currentMetodo='Efectivo';
    document.querySelectorAll('.metodo-pago').forEach(m=>m.classList.remove('active'));
    document.querySelector('.metodo-pago:first-child').classList.add('active');
    document.querySelector('.metodo-pago:first-child input').checked=true;
    document.querySelectorAll('.pago-info').forEach(info=>info.classList.remove('active'));
    document.getElementById('infoEfectivo').classList.add('active');
    entregaModal.show();
}

// Actualizar monto del QR/transferencia cuando cambia el input
document.getElementById('inp_monto_recibido').addEventListener('input', function(){
    const v = (parseFloat(this.value)||0).toFixed(2);
    document.querySelectorAll('.qr-monto').forEach(x=>x.textContent=v);
    const tm=document.getElementById('trans_monto'); if(tm) tm.textContent='Bs. '+v;
});

function confirmarEntrega(){
    const m=parseFloat(document.getElementById('inp_monto_recibido').value)||0;
    if(m<=0) return showToast('⚠️ Monto inválido','danger');
    const fd=new FormData();
    fd.append('action','registrar_entrega');fd.append('id',currentReservaId);fd.append('origen',currentOrigen);
    fd.append('monto_recibido',m);fd.append('metodo_pago',currentMetodo);
    fetch('reservas.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Respuesta no-JSON: '+t.substring(0,120));}})
    .then(d=>{if(d.success){showToast(`✅ Entrega registrada vía ${d.metodo} (Bs. ${d.monto.toFixed(2)})`);setTimeout(()=>location.reload(),900);}else showToast('❌ '+d.error,'danger');})
    .catch(err=>showToast('❌ '+err.message,'danger'));
}

function abrirVistaPrevia(id,origen,cliente,total){currentReservaId=id;currentOrigen=origen;currentTotal=total;currentCliente=cliente;
    document.getElementById('inp_cliente_nombre').value='';document.getElementById('inp_nit_ci').value='0';
    document.getElementById('invoicePreview').innerHTML='<div class="text-center py-5"><i class="bi bi-arrow-repeat" style="font-size:2rem;animation:spin 1s linear infinite;"></i></div>';
    facturaModal.show();cargarVistaPrevia();}

function cargarVistaPrevia(){
    const preview = document.getElementById('invoicePreview');
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    const fd = new FormData();
    fd.append('action','vista_previa_factura');fd.append('id',currentReservaId);fd.append('origen',currentOrigen);
    fd.append('nit_ci',document.getElementById('inp_nit_ci').value||'0');fd.append('cliente',document.getElementById('inp_cliente_nombre').value||currentCliente);
    fetch('reservas.php',{method:'POST',body:fd,signal:controller.signal})
    .then(async r => {clearTimeout(timeout);const ct=r.headers.get('content-type')||'';const txt=await r.text();
        if(!ct.includes('application/json'))throw new Error('El servidor devolvió HTML');
        try{return JSON.parse(txt);}catch(e){throw new Error('Respuesta inválida: '+txt.substring(0,120));}})
    .then(d => {if(!d.success){preview.innerHTML=`<div class="text-center text-danger py-4">❌ ${d.error}</div>`;return;}
        const r=d.reserva;const now=new Date();const fecha=now.toLocaleDateString('es-BO')+' '+now.toLocaleTimeString('es-BO');
        const num='FAC-'+now.getFullYear()+String(Math.floor(Math.random()*10000)).padStart(4,'0');
        preview.innerHTML=`<h4>🧾 JHUNTITU</h4><div class="inv-header"><div><strong>FACTURA</strong><br>${num}</div><div style="text-align:right;">${fecha}<br><strong>Reserva:</strong> ${r.code}</div></div><div class="inv-row"><span><strong>Cliente:</strong></span><span>${d.cliente_nombre}</span></div><div class="inv-row"><span><strong>NIT/CI:</strong></span><span>${d.nit_ci}</span></div><div class="inv-row"><span><strong>Sucursal:</strong></span><span>${r.sucursal_nombre}</span></div><hr style="border:1px dashed #94a3b8;"><div class="inv-row"><span><strong>Producto:</strong></span><span>${r.producto_nombre}</span></div><div class="inv-row"><span>Características:</span><span>${r.talla||''} ${r.color||''}</span></div><div class="inv-row"><span>Cantidad:</span><span>${r.cantidad}</span></div><div class="inv-total"><span>TOTAL:</span><span>Bs. ${d.total.toFixed(2)}</span></div><div class="inv-saldo"><strong>Adelanto:</strong> Bs. ${parseFloat(r.adelanto||0).toFixed(2)}<br><strong>Saldo facturado:</strong> Bs. ${d.saldo.toFixed(2)}</div><div class="inv-footer">¡Gracias por su compra!<br>Casa de Moda JHUNTITU · La Paz, Bolivia</div>`;})
    .catch(err => {clearTimeout(timeout);preview.innerHTML=`<div class="text-center text-danger py-4">❌ ${err.name==='AbortError'?'Tiempo agotado':err.message}</div>`;});
}
document.getElementById('inp_nit_ci').addEventListener('input',()=>{clearTimeout(window._pt);window._pt=setTimeout(cargarVistaPrevia,500);});
document.getElementById('inp_cliente_nombre').addEventListener('input',()=>{clearTimeout(window._pt);window._pt=setTimeout(cargarVistaPrevia,500);});

function confirmarFactura(){const b=document.getElementById('btnGenerarFactura');b.disabled=true;b.innerHTML='<i class="bi bi-arrow-repeat"></i> Generando...';
    const fd=new FormData();fd.append('action','generar_factura_reserva');fd.append('id',currentReservaId);fd.append('origen',currentOrigen);fd.append('total',currentTotal);
    fd.append('cliente',document.getElementById('inp_cliente_nombre').value||currentCliente);fd.append('nit_ci',document.getElementById('inp_nit_ci').value||'0');
    fetch('reservas.php',{method:'POST',body:fd})
    .then(async r=>{const t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error('Respuesta no-JSON');}})
    .then(d=>{if(d.success){showToast('✅ Factura generada');setTimeout(()=>window.location.href=`ver_factura.php?factura_id=${d.factura_id}&tipo=${currentOrigen==='pedidos'?'pedido':'reserva'}`,800);}else{showToast('❌ '+d.error,'danger');b.disabled=false;b.innerHTML='<i class="bi bi-printer"></i> Generar Factura';}})
    .catch(err=>{showToast('❌ '+err.message,'danger');b.disabled=false;b.innerHTML='<i class="bi bi-printer"></i> Generar Factura';});}
</script>
</body>
</html>