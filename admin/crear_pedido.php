<?php
declare(strict_types=1);

if (ob_get_level()) ob_end_clean();
ob_start();

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

$user_tipo = 'admin';
$user_sucursal_id = null;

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
} catch (Exception $e) { error_log("Config pago POS Admin: ".$e->getMessage()); }

// =============================================================================
// 🛒 PROCESAR VENTA
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'crear_venta') {
    verifyCSRF();
    
    $cliente_id = (int)$_POST['cliente_id'];
    $sucursal_id = (int)$_POST['sucursal_id'];
    $notas = trim($_POST['notas'] ?? '');
    $monto_recibido = (float)($_POST['monto_recibido'] ?? 0);
    $cart_json = $_POST['cart_data'] ?? '[]';
    $cart = json_decode($cart_json, true);

    if (!$cliente_id || empty($cart)) {
        setFlash('❌ Selecciona un cliente y al menos un producto.', 'danger');
        header('Location: crear_pedido.php'); exit;
    }

    try {
        $pdo->beginTransaction();
        $total_venta = 0;

        foreach ($cart as $item) {
            $vid = (int)$item['variant_id'];
            $qty = (int)$item['qty'];
            
            $stmt = $pdo->prepare("SELECT v.sku, p.id as producto_id, p.nombre, p.precio_base, s.cantidad 
                                   FROM variantes v 
                                   JOIN productos p ON v.producto_id = p.id 
                                   LEFT JOIN stock s ON v.id = s.variante_id AND s.sucursal_id = ? 
                                   WHERE v.id = ?");
            $stmt->execute([$sucursal_id, $vid]);
            $prod = $stmt->fetch();
            
            if (!$prod) throw new Exception("Producto no encontrado");
            if ($prod['cantidad'] < $qty) throw new Exception("Stock insuficiente para {$prod['nombre']}");
            
            $subtotal = (float)$prod['precio_base'] * $qty;
            $total_venta += $subtotal;
            $nuevo_saldo = (float)$prod['cantidad'] - $qty;
            
            $pdo->prepare("UPDATE stock SET cantidad = cantidad - ? WHERE variante_id = ? AND sucursal_id = ?")
                ->execute([$qty, $vid, $sucursal_id]);
            
            $pdo->prepare("INSERT INTO kardex (producto_id, tipo_movimiento, cantidad, precio_unitario, total_movimiento, entidad, referencia, descripcion, saldo_cantidad, saldo_valor, usuario_id, fecha) 
                           VALUES (?, 'SALIDA', ?, ?, ?, 'Venta', 'PENDIENTE', ?, ?, ?, ?, NOW())")
                ->execute([
                    $prod['producto_id'], $qty, $prod['precio_base'], $subtotal,
                    "Venta: {$prod['nombre']} x{$qty}", $nuevo_saldo,
                    $nuevo_saldo * $prod['precio_base'], $_SESSION['user_id']
                ]);
        }

        $nextId = (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM pedidos")->fetchColumn();
        $tracking = 'JH-' . date('y') . '-' . str_pad((string)$nextId, 4, '0', STR_PAD_LEFT);

        $pdo->prepare("UPDATE kardex SET referencia = ? WHERE referencia = 'PENDIENTE' AND usuario_id = ? AND fecha >= NOW() - INTERVAL 1 MINUTE")
            ->execute([$tracking, $_SESSION['user_id']]);

        $pdo->prepare("INSERT INTO pedidos (cliente_id, sucursal_id, vendedor_id, fecha, estado, total, notas, tipo_pedido, descripcion_personalizado, fecha_entrega, adelanto, tracking_code) 
                       VALUES (?, ?, ?, NOW(), 'confirmado', ?, ?, 'normal', '', CURDATE() + INTERVAL 7 DAY, ?, ?)")
            ->execute([
                $cliente_id, $sucursal_id, $_SESSION['user_id'],
                $total_venta, $notas, $monto_recibido, $tracking
            ]);

        $pdo->commit();
        
        registrarActividad($_SESSION['user_id'], 'VENTA', 'POS', 'Venta registrada - ' . $tracking, null, [
            'cliente_id' => $cliente_id, 'sucursal_id' => $sucursal_id,
            'total' => $total_venta, 'items' => count($cart), 'tracking' => $tracking
        ]);
        
        setFlash("✅ Venta registrada. Ticket: <strong>{$tracking}</strong>", 'success');
        header('Location: crear_pedido.php'); exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('❌ Error: ' . $e->getMessage(), 'danger');
        header('Location: crear_pedido.php'); exit;
    }
}

// =============================================================================
// 🔧 FUNCIÓN PARA RESOLVER RUTA ABSOLUTA DE IMAGEN
// =============================================================================
function resolverRutaImagen($imagen_url) {
    if (empty($imagen_url)) return '';
    
    if (strpos($imagen_url, 'http') === 0 || strpos($imagen_url, 'data:') === 0 || strpos($imagen_url, '//') === 0) {
        return $imagen_url;
    }
    
    $imagen_url = ltrim($imagen_url, '/');
    
    $posibles = [
        $imagen_url,
        'uploads/' . basename($imagen_url),
        'uploads/productos/' . basename($imagen_url),
        'uploads/variantes/' . basename($imagen_url),
    ];
    
    $base_dir = dirname(__DIR__);
    
    foreach ($posibles as $ruta) {
        if (file_exists($base_dir . '/' . $ruta)) {
            return '/' . $ruta;
        }
    }
    
    return '/' . $imagen_url;
}

// =============================================================================
// 🔄 AJAX: Obtener productos
// =============================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_productos' && isset($_GET['sucursal_id'])) {
    if (ob_get_level()) ob_end_clean();
    ini_set('display_errors', '0');
    error_reporting(0);
    
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, must-revalidate');
    
    $sucursal_id = (int)$_GET['sucursal_id'];
    
    try {
        $stmt = $pdo->prepare("
            SELECT 
                v.id as vid, 
                p.nombre, 
                v.sku, 
                v.talla, 
                v.color, 
                p.precio_base,
                COALESCE(NULLIF(v.imagen_url, ''), NULLIF(p.imagen_url, '')) as imagen_url,
                COALESCE(s.cantidad, 0) as stock
            FROM variantes v
            INNER JOIN productos p ON v.producto_id = p.id
            LEFT JOIN stock s ON v.id = s.variante_id AND s.sucursal_id = ?
            WHERE p.estado_sistema = 'activo' 
              AND (v.estado IS NULL OR v.estado = 'activo')
            ORDER BY p.nombre ASC, v.talla ASC
        ");
        $stmt->execute([$sucursal_id]);
        $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($productos as &$p) {
            $p['imagen_final'] = resolverRutaImagen($p['imagen_url'] ?? '');
            $p['categoria'] = '';
        }
        unset($p);

        echo json_encode([
            'success' => true, 
            'productos' => $productos,
            'total' => count($productos),
            'sucursal_id' => $sucursal_id
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([
            'success' => false, 
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// =============================================================================
// 🔍 AJAX: Diagnóstico
// =============================================================================
if (isset($_GET['action']) && $_GET['action'] === 'diagnosticar') {
    if (ob_get_level()) ob_end_clean();
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    
    $diag = [];
    
    try {
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $diag['tablas_existentes'] = $tables;
        
        if (in_array('productos', $tables)) {
            $cols = $pdo->query("SHOW COLUMNS FROM productos")->fetchAll(PDO::FETCH_ASSOC);
            $diag['productos_cols'] = array_column($cols, 'Field');
        }
        
        if (in_array('variantes', $tables)) {
            $cols = $pdo->query("SHOW COLUMNS FROM variantes")->fetchAll(PDO::FETCH_ASSOC);
            $diag['variantes_cols'] = array_column($cols, 'Field');
        }
        
        if (in_array('stock', $tables)) {
            $cols = $pdo->query("SHOW COLUMNS FROM stock")->fetchAll(PDO::FETCH_ASSOC);
            $diag['stock_cols'] = array_column($cols, 'Field');
        }
        
        $diag['conteos'] = [
            'productos_activos' => (int)$pdo->query("SELECT COUNT(*) FROM productos WHERE estado_sistema='activo'")->fetchColumn(),
            'variantes' => (int)$pdo->query("SELECT COUNT(*) FROM variantes")->fetchColumn(),
            'stock' => (int)$pdo->query("SELECT COUNT(*) FROM stock")->fetchColumn(),
            'sucursales' => (int)$pdo->query("SELECT COUNT(*) FROM sucursales WHERE estado='activo'")->fetchColumn(),
        ];
        
        $diag['productos_muestra'] = $pdo->query("SELECT id, nombre, estado_sistema FROM productos LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $diag['variantes_muestra'] = $pdo->query("SELECT id, producto_id, sku, talla, color FROM variantes LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        $diag['stock_muestra'] = $pdo->query("SELECT variante_id, sucursal_id, cantidad FROM stock LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        $diag['error'] = $e->getMessage();
    }
    
    echo json_encode($diag, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// =============================================================================
// 🔄 AJAX: Obtener clientes
// =============================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_clientes') {
    if (ob_get_level()) ob_end_clean();
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=utf-8');
    
    try {
        $stmt = $pdo->query("SELECT id, email, telefono FROM usuarios WHERE tipo='cliente' AND estado_sistema='activo' ORDER BY email ASC");
        $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'clientes' => $clientes], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// =============================================================================
// 📊 CARGAR DATOS INICIALES
// =============================================================================
$sucursales = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();
$sucursal_inicial = $_GET['sucursal'] ?? ($sucursales[0]['id'] ?? 1);

$clientes = [];
try {
    $clientes = $pdo->query("SELECT id, email, telefono FROM usuarios WHERE tipo='cliente' AND estado_sistema='activo' ORDER BY email ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error cargando clientes: " . $e->getMessage());
}

if (ob_get_level()) ob_end_clean();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Venta | JHUNTITU Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .step-indicator{display:flex;justify-content:center;margin-bottom:2rem;gap:1rem;}
        .step{padding:0.6rem 1.5rem;border-radius:50px;background:var(--bg-card);border:1px solid var(--border-light);color:var(--text-secondary);font-weight:600;transition:0.3s;}
        .step.active{background:var(--accent);color:#fff;border-color:var(--accent);box-shadow:0 0 15px rgba(59,130,246,0.4);}
        .product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;max-height:400px;overflow-y:auto;padding-right:5px;}
        .product-card{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;overflow:hidden;transition:0.2s;cursor:pointer;position:relative;}
        .product-card:hover{transform:translateY(-3px);box-shadow:0 8px 20px rgba(0,0,0,0.3);border-color:var(--accent);}
        
        /* ✅ MARCA DE AGUA AGOTADO */
        .product-card.agotado { opacity: 0.75; cursor: not-allowed !important; filter: grayscale(50%); }
        .product-card.agotado:hover { transform: none !important; box-shadow: none !important; border-color: var(--border-light) !important; }
        .agotado-overlay { position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(239, 68, 68, 0.12); backdrop-filter: blur(1.5px); display: flex; align-items: center; justify-content: center; z-index: 3; pointer-events: none; }
        .agotado-overlay .agotado-text { font-size: 1.5rem; font-weight: 900; color: rgba(239, 68, 68, 0.9); text-transform: uppercase; letter-spacing: 3px; transform: rotate(-25deg); text-shadow: 2px 2px 4px rgba(0,0,0,0.4); border: 3px solid rgba(239, 68, 68, 0.8); padding: 6px 16px; border-radius: 8px; background: rgba(0,0,0,0.35); white-space: nowrap; }
        
        .p-img-container{width:100%;height:140px;background:linear-gradient(135deg,#1e293b 0%,#334155 100%);display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;}
        .p-img{width:100%;height:100%;object-fit:cover;transition:transform 0.3s;display:block;}
        .product-card:hover .p-img{transform:scale(1.05);}
        .product-card.agotado:hover .p-img{transform:none !important;}
        .p-img-placeholder{color:#64748b;font-size:2.5rem;opacity:0.6;display:flex;flex-direction:column;align-items:center;gap:0.3rem;}
        .p-img-placeholder span{font-size:0.7rem;}
        .p-body{padding:0.8rem;}
        .p-name{font-weight:600;font-size:0.9rem;margin-bottom:0.3rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .p-meta{font-size:0.75rem;color:var(--text-secondary);margin-bottom:0.5rem;}
        .p-price{font-weight:700;color:var(--success);font-size:1rem;}
        .product-card.agotado .p-price{color:var(--danger);text-decoration:line-through;opacity:0.7;}
        .p-stock{position:absolute;top:8px;right:8px;background:rgba(0,0,0,0.7);padding:2px 8px;border-radius:10px;font-size:0.7rem;color:#fff;z-index:2;backdrop-filter:blur(4px);}
        .cart-panel{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1rem;max-height:400px;overflow-y:auto;}
        .cart-item{display:flex;justify-content:space-between;align-items:center;padding:0.6rem 0;border-bottom:1px solid var(--border-light);}
        .qty-ctrl{display:flex;align-items:center;gap:0.5rem;}
        .qty-btn{background:rgba(255,255,255,0.1);border:none;color:#fff;width:24px;height:24px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;}
        .qty-btn:hover{background:var(--accent);}
        .remove-btn{color:var(--danger);background:none;border:none;cursor:pointer;}
        .form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:var(--text-primary);border-radius:8px;}
        .form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:var(--text-primary);box-shadow:0 0 0 0.2rem rgba(59,130,246,0.25);}
        .form-select option{background:#1e293b;color:var(--text-primary);}
        .form-select option:hover,.form-select option:checked{background:var(--accent);color:#fff;}
        .form-control::placeholder{color:var(--text-secondary);}
        .custom-select-wrapper{position:relative;}
        .custom-select-trigger{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);border-radius:8px;padding:0.6rem 1rem;color:var(--text-primary);cursor:pointer;display:flex;align-items:center;justify-content:space-between;transition:all 0.2s;min-height:42px;}
        .custom-select-trigger:hover{border-color:var(--accent);background:rgba(255,255,255,0.1);}
        .custom-select-trigger.open{border-color:var(--accent);box-shadow:0 0 0 0.2rem rgba(59,130,246,0.25);}
        .custom-select-trigger .placeholder{color:var(--text-secondary);}
        .custom-select-trigger .selected{color:var(--text-primary);font-weight:500;}
        .custom-select-trigger .arrow{transition:transform 0.2s;color:var(--text-secondary);}
        .custom-select-trigger.open .arrow{transform:rotate(180deg);}
        .custom-select-dropdown{position:absolute;top:calc(100% + 4px);left:0;right:0;background:#1e293b;border:1px solid var(--accent);border-radius:8px;max-height:200px;overflow-y:auto;z-index:1000;box-shadow:0 10px 25px rgba(0,0,0,0.5);display:none;}
        .custom-select-dropdown.show{display:block;animation:slideDown 0.2s ease;}
        @keyframes slideDown{from{opacity:0;transform:translateY(-10px);}to{opacity:1;transform:translateY(0);}}
        .custom-select-option{padding:0.7rem 1rem;cursor:pointer;transition:background 0.15s;border-bottom:1px solid var(--border-light);}
        .custom-select-option:last-child{border-bottom:none;}
        .custom-select-option:hover{background:var(--accent);color:#fff;}
        .custom-select-option.selected{background:rgba(59,130,246,0.2);color:var(--accent);font-weight:600;}
        .custom-select-option .cliente-email{font-size:0.85rem;display:block;font-weight:500;}
        .custom-select-option .cliente-tel{font-size:0.75rem;color:var(--text-secondary);display:block;margin-top:2px;}
        .custom-select-option:hover .cliente-tel{color:rgba(255,255,255,0.8);}
        .custom-select-search{padding:0.5rem;border-bottom:1px solid var(--border-light);position:sticky;top:0;background:#1e293b;z-index:1;}
        .custom-select-search input{width:100%;background:rgba(255,255,255,0.06);border:1px solid var(--border-light);border-radius:6px;padding:0.5rem 0.75rem;color:var(--text-primary);font-size:0.85rem;}
        .custom-select-search input:focus{outline:none;border-color:var(--accent);}
        .custom-select-search input::placeholder{color:var(--text-secondary);}
        .custom-select-empty{padding:1rem;text-align:center;color:var(--text-secondary);font-size:0.85rem;}
        .btn-primary{background:var(--accent);border:none;border-radius:8px;color:#fff;}
        .btn-primary:hover{background:#2563eb;color:#fff;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .alert{border-radius:10px;border:none;}
        .hidden{display:none;}
        .loading{text-align:center;padding:2rem;color:var(--text-secondary);}
        .loading i{font-size:2rem;animation:spin 1s linear infinite;}
        @keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
        .pago-section{background:rgba(255,255,255,0.03);border:1px solid var(--border-light);border-radius:12px;padding:1.5rem;margin-bottom:1.5rem;}
        .pago-option{display:none;}
        .pago-option.active{display:block;}
        .qr-container{text-align:center;padding:1rem;background:#fff;border-radius:8px;margin:1rem 0;}
        .qr-container img{max-width:200px;height:auto;}
        .bank-info{background:rgba(59,130,246,0.1);border:1px solid rgba(59,130,246,0.3);border-radius:8px;padding:1rem;margin:1rem 0;}
        .bank-info strong{color:var(--accent);}
        .btn-pagado{background:var(--success);border:none;border-radius:8px;padding:0.8rem 2rem;font-weight:600;color:#fff;}
        .btn-pagado:hover{background:#059669;color:#fff;}
        .btn-confirmar{background:var(--success);border:none;border-radius:8px;padding:1rem;font-weight:700;font-size:1.1rem;color:#fff;}
        .btn-confirmar:disabled{background:var(--text-secondary);cursor:not-allowed;opacity:0.5;}
        .cambio-display{background:rgba(16,185,129,0.1);border:1px solid rgba(16,185,129,0.3);border-radius:8px;padding:1rem;text-align:center;margin-top:1rem;}
        .cambio-display .monto{font-size:1.5rem;font-weight:700;color:var(--success);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;}
        .form-label{color:var(--text-secondary);font-weight:500;}
        .form-check-input{background-color:rgba(255,255,255,0.1);border:1px solid var(--border-light);}
        .form-check-input:checked{background-color:var(--accent);border-color:var(--accent);}
        .form-check-label{color:var(--text-primary);}
        .error-box{background:rgba(239,68,68,0.1);border:1px solid var(--danger);border-radius:8px;padding:1rem;color:#fca5a5;margin:1rem 0;font-size:0.9rem;}
        .debug-btn{position:fixed;bottom:20px;right:20px;background:var(--warning);color:#000;border:none;border-radius:50%;width:50px;height:50px;font-size:1.3rem;cursor:pointer;z-index:9999;box-shadow:0 4px 12px rgba(0,0,0,0.3);}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="fw-bold">Punto de Venta - Admin</span>
        </a>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
            <a href="logout.php" class="btn btn-glass btn-sm" style="background:rgba(239,68,68,0.1);border-color:rgba(239,68,68,0.3);"><i class="bi bi-box-arrow-right"></i> Salir</a>
        </div>
    </div>
</nav>

<div class="container px-4 pb-5">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="step-indicator">
        <div class="step active" id="step1-ind">1️⃣ Selección</div>
        <div class="step" id="step2-ind">2️⃣ Cobro</div>
    </div>

    <form id="ventaForm" method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="action" value="crear_venta">
        <input type="hidden" name="cart_data" id="cartData" value="[]">
        <input type="hidden" name="cliente_id" id="clienteIdHidden" value="">

        <div id="step1">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card-glass p-3 mb-3">
                        <h6 class="mb-3 text-white">📋 Datos de Venta</h6>
                        <div class="mb-3">
                            <label class="form-label small">Sucursal</label>
                            <select name="sucursal_id" id="sucursalSelect" class="form-select" required>
                                <?php foreach($sucursales as $s): ?>
                                    <option value="<?= $s['id'] ?>" <?= $sucursal_inicial == $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">Cliente</label>
                            <div class="custom-select-wrapper" id="clienteSelectWrapper">
                                <div class="custom-select-trigger" id="clienteTrigger" onclick="toggleClienteDropdown()">
                                    <span class="placeholder" id="clientePlaceholder">Seleccionar cliente...</span>
                                    <span class="selected hidden" id="clienteSelected"></span>
                                    <i class="bi bi-chevron-down arrow"></i>
                                </div>
                                <div class="custom-select-dropdown" id="clienteDropdown">
                                    <div class="custom-select-search">
                                        <input type="text" id="clienteSearch" placeholder="🔍 Buscar por email..." oninput="filtrarClientes()">
                                    </div>
                                    <div id="clienteOptions">
                                        <?php if(!empty($clientes)): ?>
                                            <?php foreach($clientes as $c): ?>
                                                <div class="custom-select-option" 
                                                     data-id="<?= $c['id'] ?>" 
                                                     data-email="<?= e($c['email'] ?? '') ?>"
                                                     data-telefono="<?= e($c['telefono'] ?? '') ?>"
                                                     onclick="seleccionarCliente(this)">
                                                    <span class="cliente-email">📧 <?= e($c['email']) ?></span>
                                                    <?php if(!empty($c['telefono'])): ?>
                                                        <span class="cliente-tel">📱 <?= e($c['telefono']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="custom-select-empty">No hay clientes registrados</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top border-secondary">
                            <span class="text-secondary">Subtotal:</span>
                            <span class="fw-bold text-success" id="subtotalDisplay">Bs. 0.00</span>
                        </div>
                        <button type="button" class="btn btn-primary w-100 mt-3" id="btnToStep2" disabled>Ir a Cobro 💳</button>
                    </div>
                </div>

                <div class="col-md-8">
                    <div class="row g-4">
                        <div class="col-lg-7">
                            <h6 class="mb-3 text-white">🛍️ Catálogo de Productos</h6>
                            <input type="text" id="searchProd" class="form-control mb-3" placeholder="🔍 Buscar por nombre o SKU...">
                            <div id="productosError"></div>
                            <div class="product-grid" id="productGrid">
                                <div class="loading"><i class="bi bi-arrow-repeat"></i><br>Cargando productos...</div>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <h6 class="mb-3 text-white">🛒 Carrito de Venta</h6>
                            <div class="cart-panel" id="cartPanel">
                                <div class="text-center text-secondary py-4" id="emptyCart">
                                    <i class="bi bi-cart-x display-6 mb-2"></i><br>Haz clic en un producto
                                </div>
                                <div id="cartItems"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="step2" class="hidden">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card-glass p-4">
                        <h4 class="mb-4 text-center">📋 Resumen de Cobro</h4>
                        <div class="d-flex justify-content-between mb-3 p-3 rounded" style="background:rgba(59,130,246,0.1); border:1px solid rgba(59,130,246,0.3);">
                            <span class="fw-bold">Total a Pagar:</span>
                            <span class="fw-bold text-success fs-4" id="totalFinal">Bs. 0.00</span>
                        </div>

                        <div class="pago-section">
                            <h6 class="mb-3">Método de Pago</h6>
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metodo_pago" id="pagoEfectivo" value="efectivo" checked onchange="showPagoMethod('efectivo')">
                                    <label class="form-check-label" for="pagoEfectivo">💵 Efectivo</label>
                                </div>
                                <div id="pago-efectivo" class="pago-option active mt-2">
                                    <label class="form-label small">Monto Recibido (Bs.)</label>
                                    <input type="number" id="montoRecibido" name="monto_recibido" class="form-control form-control-lg" step="0.01" min="0" placeholder="0.00" oninput="calcularCambio()">
                                    <div id="cambioDisplay" class="cambio-display hidden">
                                        <div class="text-secondary small">Cambio / Vuelto</div>
                                        <div class="monto" id="montoCambio">Bs. 0.00</div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- ✅ QR REAL DESDE CONFIGURACIÓN -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metodo_pago" id="pagoQR" value="qr" onchange="showPagoMethod('qr')">
                                    <label class="form-check-label" for="pagoQR">📱 Pago por QR</label>
                                </div>
                                <div id="pago-qr" class="pago-option mt-2">
                                    <div class="qr-container">
                                        <?php if(!empty($qr_image) && file_exists(__DIR__ . '/../' . $qr_image)): ?>
                                            <img src="../<?= e($qr_image) ?>" alt="QR de pago">
                                            <p class="text-secondary small mt-2">Escanea el código QR para pagar</p>
                                        <?php else: ?>
                                            <div style="padding:2rem; color:var(--text-secondary);">
                                                <i class="bi bi-qr-code" style="font-size:3rem;"></i>
                                                <p class="mt-2 mb-0">⚠️ QR no configurado.<br>Ve a <strong>Configuración</strong> y sube la imagen.</p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <button type="button" class="btn btn-pagado w-100" onclick="marcarPagado('qr')">✅ Ya Pagué con QR</button>
                                </div>
                            </div>

                            <!-- ✅ DATOS BANCARIOS REALES DESDE CONFIGURACIÓN -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metodo_pago" id="pagoTransferencia" value="transferencia" onchange="showPagoMethod('transferencia')">
                                    <label class="form-check-label" for="pagoTransferencia">🏦 Transferencia Bancaria</label>
                                </div>
                                <div id="pago-transferencia" class="pago-option mt-2">
                                    <div class="bank-info">
                                        <div class="d-flex justify-content-between mb-2">
                                            <span class="text-secondary"><i class="bi bi-bank me-1"></i> Banco:</span>
                                            <strong><?= e($banco_nombre) ?></strong>
                                        </div>
                                        <div class="d-flex justify-content-between mb-2">
                                            <span class="text-secondary"><i class="bi bi-credit-card me-1"></i> N° Cuenta:</span>
                                            <strong class="text-primary" style="cursor:pointer; text-decoration:underline;" onclick="copiarCuenta('<?= e($banco_cuenta) ?>')"><?= e($banco_cuenta ?: 'No configurado') ?></strong>
                                        </div>
                                        <div class="d-flex justify-content-between">
                                            <span class="text-secondary"><i class="bi bi-person me-1"></i> Titular:</span>
                                            <strong><?= e($banco_titular) ?></strong>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-pagado w-100" onclick="marcarPagado('transferencia')">✅ Ya Transferí</button>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Notas / Observaciones</label>
                            <textarea name="notas" class="form-control" rows="2" placeholder="Agregar notas opcionales..."></textarea>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-glass flex-grow-1" onclick="goToStep(1)">⬅️ Volver</button>
                            <button type="submit" id="btnConfirmarVenta" class="btn btn-confirmar flex-grow-2" disabled>🔒 Confirmar Pago Requerido</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<button class="debug-btn" onclick="mostrarDiagnostico()" title="Diagnóstico">🔍</button>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
let cart = [], pagoRealizado = false;
const productGrid = document.getElementById('productGrid');
const cartItems = document.getElementById('cartItems');
const emptyCart = document.getElementById('emptyCart');
const subtotalDisplay = document.getElementById('subtotalDisplay');
const totalFinal = document.getElementById('totalFinal');
const btnToStep2 = document.getElementById('btnToStep2');
const sucursalSelect = document.getElementById('sucursalSelect');
const btnConfirmarVenta = document.getElementById('btnConfirmarVenta');
const productosError = document.getElementById('productosError');

sucursalSelect.addEventListener('change', () => loadProductos(sucursalSelect.value));

async function loadProductos(sucursalId) {
    productGrid.innerHTML = '<div class="loading"><i class="bi bi-arrow-repeat"></i><br>Cargando...</div>';
    productosError.innerHTML = '';
    cart = []; 
    renderCart();
    
    try {
        const response = await fetch(`?action=get_productos&sucursal_id=${sucursalId}`);
        const contentType = response.headers.get('content-type');
        
        if (!contentType || !contentType.includes('application/json')) {
            const text = await response.text();
            throw new Error('Respuesta no es JSON (es HTML/texto). Revisa la consola (F12).');
        }
        
        const data = await response.json();
        
        if (!response.ok || !data.success) {
            throw new Error(data.error || `HTTP ${response.status}`);
        }
        
        if (data.productos && data.productos.length > 0) {
            productGrid.innerHTML = '';
            data.productos.forEach(p => {
                const img = p.imagen_final || '';
                const precio = parseFloat(p.precio_base) || 0;
                const stock = parseInt(p.stock) || 0;
                const esAgotado = stock === 0;
                
                const card = document.createElement('div');
                card.className = 'product-card' + (esAgotado ? ' agotado' : '');
                card.dataset.id = p.vid;
                card.dataset.name = p.nombre;
                card.dataset.price = precio;
                card.dataset.stock = stock;
                
                const imgHtml = img
                    ? `<img src="${img}" class="p-img" alt="${p.nombre}" loading="lazy" 
                       onerror="this.style.display='none'; this.parentElement.innerHTML='<div class=\\'p-img-placeholder\\'>🧶<span>Sin imagen</span></div>'">`
                    : `<div class="p-img-placeholder">🧶<span>Sin imagen</span></div>`;
                
                // ✅ Marca de agua AGOTADO
                const agotadoOverlay = esAgotado 
                    ? `<div class="agotado-overlay"><div class="agotado-text">AGOTADO</div></div>` 
                    : '';
                
                // ✅ Badge de stock con color según cantidad
                let stockBadge = '';
                if (esAgotado) {
                    stockBadge = `<span class="p-stock" style="background:rgba(239,68,68,0.9);">Stock: 0</span>`;
                } else if (stock <= 3) {
                    stockBadge = `<span class="p-stock" style="background:rgba(245,158,11,0.9);">Stock: ${stock}</span>`;
                } else {
                    stockBadge = `<span class="p-stock">Stock: ${stock}</span>`;
                }
                
                card.innerHTML = `
                    ${stockBadge}
                    <div class="p-img-container">
                        ${imgHtml}
                        ${agotadoOverlay}
                    </div>
                    <div class="p-body">
                        <div class="p-name" title="${p.nombre}">${p.nombre}</div>
                        <div class="p-meta">${p.talla||''} · ${p.color||''}</div>
                        <div class="p-price">Bs. ${precio.toFixed(2)}</div>
                    </div>
                `;
                
                // ✅ Solo permitir click si hay stock
                if (!esAgotado) {
                    card.addEventListener('click', () => addToCart(card));
                } else {
                    card.addEventListener('click', () => {
                        alert('⚠️ Este producto está agotado');
                    });
                }
                
                productGrid.appendChild(card);
            });
        } else {
            productGrid.innerHTML = '<div class="text-center text-secondary py-4 col-12">Sin productos disponibles en esta sucursal</div>';
        }
    } catch (error) {
        console.error('❌ Error cargando productos:', error);
        productGrid.innerHTML = '';
        productosError.innerHTML = `
            <div class="error-box">
                <strong>❌ Error al cargar productos:</strong><br>
                <small>${error.message}</small><br>
                <small style="color:#fca5a5;">Sucursal ID: ${sucursalId}</small>
            </div>
        `;
    }
}

function addToCart(card) {
    if (card.classList.contains('agotado')) {
        alert('⚠️ Este producto está agotado');
        return;
    }
    const id = card.dataset.id;
    const existing = cart.find(i => i.variant_id === id);
    const maxStock = parseInt(card.dataset.stock);
    if(existing) {
        if(existing.qty < maxStock) existing.qty++;
        else alert('⚠️ Stock máximo alcanzado');
    } else {
        cart.push({ variant_id: id, name: card.dataset.name, price: parseFloat(card.dataset.price), qty: 1, maxStock });
    }
    renderCart();
}

document.getElementById('searchProd').addEventListener('input', (e) => {
    const term = e.target.value.toLowerCase();
    document.querySelectorAll('.product-card').forEach(card => {
        card.style.display = card.dataset.name.toLowerCase().includes(term) ? 'block' : 'none';
    });
});

function renderCart() {
    cartItems.innerHTML = '';
    let total = 0;
    if(cart.length === 0) {
        emptyCart.classList.remove('hidden');
        btnToStep2.disabled = true;
    } else {
        emptyCart.classList.add('hidden');
        btnToStep2.disabled = false;
        cart.forEach((item, idx) => {
            total += item.price * item.qty;
            cartItems.innerHTML += `<div class="cart-item">
                <div>
                    <div class="fw-semibold small">${item.name}</div>
                    <div class="text-secondary small">Bs. ${item.price.toFixed(2)}</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="qty-ctrl">
                        <button type="button" class="qty-btn" onclick="updateQty(${idx}, -1)">-</button>
                        <span class="small fw-bold px-2">${item.qty}</span>
                        <button type="button" class="qty-btn" onclick="updateQty(${idx}, 1)">+</button>
                    </div>
                    <button type="button" class="remove-btn" onclick="removeItem(${idx})"><i class="bi bi-trash"></i></button>
                </div>
            </div>`;
        });
    }
    subtotalDisplay.textContent = `Bs. ${total.toFixed(2)}`;
    totalFinal.textContent = `Bs. ${total.toFixed(2)}`;
    document.getElementById('cartData').value = JSON.stringify(cart);
    calcularCambio();
}

function updateQty(idx, delta) {
    const item = cart[idx];
    const newQty = item.qty + delta;
    if(newQty > 0 && newQty <= item.maxStock) item.qty = newQty;
    else if(newQty <= 0) cart.splice(idx, 1);
    else alert('⚠️ Stock insuficiente');
    renderCart();
}
function removeItem(idx) { cart.splice(idx, 1); renderCart(); }

function goToStep(step) {
    document.getElementById('step1').classList.toggle('hidden', step !== 1);
    document.getElementById('step2').classList.toggle('hidden', step !== 2);
    document.getElementById('step1-ind').classList.toggle('active', step === 1);
    document.getElementById('step2-ind').classList.toggle('active', step === 2);
}

document.getElementById('btnToStep2').addEventListener('click', () => { 
    const clienteId = document.getElementById('clienteIdHidden').value;
    if(!clienteId) {
        alert('⚠️ Por favor selecciona un cliente');
        return;
    }
    if(cart.length > 0) goToStep(2); 
});

function toggleClienteDropdown() {
    const dropdown = document.getElementById('clienteDropdown');
    const trigger = document.getElementById('clienteTrigger');
    const isOpen = dropdown.classList.contains('show');
    
    if (isOpen) {
        dropdown.classList.remove('show');
        trigger.classList.remove('open');
    } else {
        dropdown.classList.add('show');
        trigger.classList.add('open');
        document.getElementById('clienteSearch').value = '';
        filtrarClientes();
        setTimeout(() => document.getElementById('clienteSearch').focus(), 100);
    }
}

function seleccionarCliente(option) {
    const id = option.dataset.id;
    const email = option.dataset.email;
    
    document.getElementById('clienteIdHidden').value = id;
    document.getElementById('clientePlaceholder').classList.add('hidden');
    const selected = document.getElementById('clienteSelected');
    selected.textContent = `📧 ${email}`;
    selected.classList.remove('hidden');
    
    document.querySelectorAll('.custom-select-option').forEach(o => o.classList.remove('selected'));
    option.classList.add('selected');
    
    toggleClienteDropdown();
}

function filtrarClientes() {
    const term = document.getElementById('clienteSearch').value.toLowerCase();
    document.querySelectorAll('.custom-select-option').forEach(opt => {
        const texto = (opt.dataset.email + ' ' + (opt.dataset.telefono || '')).toLowerCase();
        opt.style.display = texto.includes(term) ? 'block' : 'none';
    });
}

document.addEventListener('click', (e) => {
    const wrapper = document.getElementById('clienteSelectWrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        document.getElementById('clienteDropdown').classList.remove('show');
        document.getElementById('clienteTrigger').classList.remove('open');
    }
});

function showPagoMethod(method) {
    document.querySelectorAll('.pago-option').forEach(el => el.classList.remove('active'));
    document.getElementById(`pago-${method}`).classList.add('active');
    resetPagoConfirmado();
}

// ✅ Función para copiar número de cuenta
function copiarCuenta(texto) {
    if(!texto || texto.includes('No configurado')) return;
    navigator.clipboard.writeText(texto).then(() => alert('✅ Número de cuenta copiado al portapapeles'));
}

function marcarPagado(m) {
    pagoRealizado = true;
    btnConfirmarVenta.disabled = false;
    btnConfirmarVenta.innerHTML = '✅ Confirmar Venta';
    alert(`✓ Pago por ${m.toUpperCase()} confirmado.`);
}

function resetPagoConfirmado() {
    pagoRealizado = false;
    btnConfirmarVenta.disabled = true;
    btnConfirmarVenta.innerHTML = '🔒 Confirmar Pago Requerido';
}

function calcularCambio() {
    const total = cart.reduce((sum, i) => sum + (i.price * i.qty), 0);
    const recibido = parseFloat(document.getElementById('montoRecibido').value) || 0;
    const cambio = Math.max(0, recibido - total);
    const cambioDisplay = document.getElementById('cambioDisplay');
    if(recibido >= total && total > 0) {
        cambioDisplay.classList.remove('hidden');
        document.getElementById('montoCambio').textContent = `Bs. ${cambio.toFixed(2)}`;
        pagoRealizado = true;
        btnConfirmarVenta.disabled = false;
        btnConfirmarVenta.innerHTML = '✅ Confirmar Venta';
    } else {
        cambioDisplay.classList.add('hidden');
        if(document.getElementById('pagoEfectivo').checked) resetPagoConfirmado();
    }
}

async function mostrarDiagnostico() {
    try {
        const res = await fetch('?action=diagnosticar');
        const data = await res.json();
        console.log('🔍 Diagnóstico completo:', data);
        alert('✅ Diagnóstico en consola (F12)');
    } catch (e) {
        alert('❌ Error en diagnóstico: ' + e.message);
    }
}

loadProductos(sucursalSelect.value);
</script>
</body>
</html>