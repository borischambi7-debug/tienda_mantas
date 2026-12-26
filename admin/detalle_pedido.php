<?php
declare(strict_types=1);
date_default_timezone_set('America/La_Paz');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin', 'vendedor']);

// =============================================================================
// ✅ CARGAR CONFIGURACIÓN DE PAGO (Para el modal de cobro estético)
// =============================================================================
$config_pago = [
    'nombre_empresa' => 'JHUNTITU',
    'banco_nombre' => 'Banco Unión',
    'banco_cuenta' => '',
    'banco_titular' => 'JHUNTITU',
    'qr_pago_url' => ''
];
try {
    $stmt_cfg = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'banco_nombre', 'banco_numero_cuenta', 'banco_titular', 'qr_pago_url')");
    while ($row = $stmt_cfg->fetch(PDO::FETCH_ASSOC)) {
        if ($row['clave'] === 'nombre_empresa') $config_pago['nombre_empresa'] = $row['valor'] ?: $config_pago['nombre_empresa'];
        if ($row['clave'] === 'banco_nombre') $config_pago['banco_nombre'] = $row['valor'] ?: $config_pago['banco_nombre'];
        if ($row['clave'] === 'banco_numero_cuenta') $config_pago['banco_cuenta'] = $row['valor'];
        if ($row['clave'] === 'banco_titular') $config_pago['banco_titular'] = $row['valor'] ?: $config_pago['banco_titular'];
        if ($row['clave'] === 'qr_pago_url') $config_pago['qr_pago_url'] = $row['valor'];
    }
} catch (Exception $e) {}

// =============================================================================
// ✅ VISTA DE TICKET (VENTANA EMERGENTE LIMPIA)
// =============================================================================
if (isset($_GET['view']) && $_GET['view'] === 'ticket') {
    $pedido_id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT p.*, u.nombre_completo, u.email, u.telefono FROM pedidos p LEFT JOIN usuarios u ON p.cliente_id = u.id WHERE p.id = ?");
    $stmt->execute([$pedido_id]);
    $pedido = $stmt->fetch();
    if (!$pedido) die('Pedido no encontrado');

    $total_pedido = (float)($pedido['total'] ?? 0);
    $adelanto = (float)($pedido['adelanto'] ?? 0);
    $saldo = $total_pedido - $adelanto;
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Ticket #<?= htmlspecialchars($pedido['tracking_code'] ?? $pedido_id) ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            body { background: #f8f9fa; font-family: 'Segoe UI', sans-serif; padding: 20px; }
            .ticket-box { background: white; max-width: 400px; margin: 0 auto; padding: 25px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); border-radius: 10px; border-top: 5px solid #3b82f6; }
            .ticket-header { text-align: center; margin-bottom: 20px; border-bottom: 2px dashed #dee2e6; padding-bottom: 15px; }
            .ticket-logo { max-width: 120px; max-height: 120px; object-fit: contain; margin-bottom: 10px; }
            .ticket-title { font-size: 1.2rem; font-weight: 800; color: #1e293b; margin: 0; }
            .info-row { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.9rem; }
            .info-label { color: #64748b; } .info-value { font-weight: 600; color: #0f172a; }
            @media print { body { background: white; padding: 0; } .ticket-box { box-shadow: none; border: none; margin: 0; width: 100%; max-width: 100%; } .no-print { display: none !important; } }
        </style>
    </head>
    <body>
        <div class="ticket-box">
            <div class="ticket-header">
                <h3 class="ticket-title"><?= htmlspecialchars($config_pago['nombre_empresa']) ?></h3>
                <p class="text-muted small mb-0">Comprobante de Pedido</p>
            </div>
            <div class="mb-3">
                <div class="info-row"><span class="info-label">Pedido:</span><span class="info-value"><?= htmlspecialchars($pedido['tracking_code'] ?? '#'.$pedido['id']) ?></span></div>
                <div class="info-row"><span class="info-label">Fecha:</span><span class="info-value"><?= date('d/m/Y') ?></span></div>
                <div class="info-row"><span class="info-label">Cliente:</span><span class="info-value"><?= htmlspecialchars($pedido['nombre_completo'] ?? $pedido['email'] ?? 'Cliente') ?></span></div>
            </div>
            <table class="table table-sm table-bordered mb-3 align-middle">
                <thead class="table-light"><tr><th>Detalle</th><th class="text-end">Monto</th></tr></thead>
                <tbody>
                    <tr>
                        <td><?= ucfirst($pedido['tipo_pedido'] ?? 'Pedido') ?></td>
                        <td class="text-end fw-bold">Bs. <?= number_format($total_pedido, 2) ?></td>
                    </tr>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr><td>Adelanto</td><td class="text-end">Bs. <?= number_format($adelanto, 2) ?></td></tr>
                    <tr><td>Saldo Pendiente</td><td class="text-end text-danger">Bs. <?= number_format($saldo, 2) ?></td></tr>
                </tfoot>
            </table>
            <div class="text-center mt-4 text-muted small border-top pt-3">
                <p class="mb-0" style="font-size: 0.7rem;">Generado por <?= htmlspecialchars($config_pago['nombre_empresa']) ?> System</p>
            </div>
        </div>
        <div class="text-center mt-3 no-print" style="max-width: 400px; margin: 0 auto;">
            <button onclick="window.print()" class="btn btn-primary w-100 mb-2 shadow-sm"><i class="bi bi-printer-fill"></i> Imprimir</button>
            <button onclick="window.close()" class="btn btn-secondary w-100 shadow-sm"><i class="bi bi-x-lg"></i> Cerrar</button>
        </div>
    </body>
    </html>
    <?php exit; }

// =============================================================================
// LÓGICA NORMAL DE LA PÁGINA DE DETALLE
// =============================================================================
if (!function_exists('formatBOB')) {
    function formatBOB($amount): string { return 'Bs. ' . number_format((float)$amount, 2, ',', '.'); }
}

$pedido_id = (int)($_GET['id'] ?? 0);
$error = ''; $success = '';

$stmt = $pdo->prepare("
    SELECT p.*, u.email as cliente_email, u.nombre_completo as cliente_nombre, u.telefono as cliente_telefono,
           s.nombre as sucursal_nombre, v.email as vendedor_email
    FROM pedidos p
    LEFT JOIN usuarios u ON p.cliente_id = u.id
    LEFT JOIN sucursales s ON p.sucursal_id = s.id
    LEFT JOIN usuarios v ON p.vendedor_id = v.id
    WHERE p.id = ?
");
$stmt->execute([$pedido_id]);
$pedido = $stmt->fetch();

if (!$pedido) { setFlash('⚠️ Pedido no encontrado', 'danger'); header('Location: pedidos.php'); exit; }

$activo = $pedido['activo'] ?? 1;
$estado_actual = trim($pedido['estado'] ?? 'pendiente');
$total_pedido = (float)($pedido['total'] ?? 0);
$total_pagado = (float)($pedido['adelanto'] ?? 0);
$restante = $total_pedido - $total_pagado;

$monto_penalizacion = $total_pagado * 0.30;
$monto_reintegro = $total_pagado * 0.70;

$estados_flujo = [
    'pendiente' => ['icon' => '⏳', 'color' => 'warning', 'label' => 'Pendiente', 'next' => 'confirmado'],
    'confirmado' => ['icon' => '✅', 'color' => 'primary', 'label' => 'Confirmado', 'next' => 'en proceso'],
    'en proceso' => ['icon' => '🔨', 'color' => 'info', 'label' => 'En Proceso', 'next' => 'terminando detalles'],
    'terminando detalles' => ['icon' => '🧵', 'color' => 'purple', 'label' => 'Terminando Detalles', 'next' => 'listo para recoger'],
    'listo para recoger' => ['icon' => '📦', 'color' => 'success', 'label' => 'Listo p/ Recoger', 'next' => 'entregado'],
    'entregado' => ['icon' => '🚚', 'color' => 'success', 'label' => 'Entregado', 'next' => null]
];

$orden_estados = array_keys($estados_flujo);
if (!in_array($estado_actual, $orden_estados)) $estado_actual = 'pendiente';
$indice_actual = array_search($estado_actual, $orden_estados);
$siguiente_estado = ($indice_actual !== false && $indice_actual < count($orden_estados) - 1) ? $orden_estados[$indice_actual + 1] : null;

// 2. PROCESAR ACCIONES (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();
    
    if ($_POST['action'] === 'cambiar_estado') {
        $nuevo_estado = trim($_POST['nuevo_estado'] ?? '');
        if (!isset($estados_flujo[$nuevo_estado])) {
            $error = 'Estado inválido';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE pedidos SET estado = ? WHERE id = ?")->execute([$nuevo_estado, $pedido_id]);
                
                if ($nuevo_estado === 'entregado' && $restante > 0) {
                    $monto_pago = (float)($_POST['monto_pago'] ?? 0);
                    $metodo_pago = $_POST['metodo_pago_entrega'] ?? 'efectivo';
                    if ($monto_pago > 0 && $monto_pago <= $restante) {
                        $pdo->prepare("INSERT INTO pagos (pedido_id, monto, metodo_pago, fecha_pago, estado, notas) VALUES (?, ?, ?, NOW(), 'completado', ?)")
                            ->execute([$pedido_id, $monto_pago, $metodo_pago, 'Pago al entregar']);
                        $pdo->prepare("UPDATE pedidos SET adelanto = adelanto + ? WHERE id = ?")->execute([$monto_pago, $pedido_id]);
                        $success = "✅ Pedido entregado. Pago de Bs. " . number_format($monto_pago, 2) . " registrado vía " . ucfirst($metodo_pago) . ".";
                    } else { 
                        $error = 'Monto de pago inválido. Debe ser mayor a 0 y menor o igual al saldo pendiente.'; 
                    }
                } else {
                    $success = "✅ Estado actualizado a: " . $estados_flujo[$nuevo_estado]['label'];
                }
                $pdo->commit();
            } catch (Exception $e) { $pdo->rollBack(); $error = 'Error al actualizar: ' . $e->getMessage(); }
        }
    }

    if ($_POST['action'] === 'desactivar_pedido') {
        if ($activo == 1 && $estado_actual !== 'entregado') {
            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE pedidos SET activo = 0 WHERE id = ?")->execute([$pedido_id]);
                if ($total_pagado > 0) {
                    $nota = "DESACTIVACIÓN: Retención 30% (" . formatBOB($monto_penalizacion) . ") | Reintegro 70% (" . formatBOB($monto_reintegro) . ")";
                    $pdo->prepare("INSERT INTO pagos (pedido_id, metodo, monto, estado, fecha, referencia) VALUES (?, 'otro', ?, 'confirmado', NOW(), ?)")
                        ->execute([$pedido_id, $monto_penalizacion, $nota]);
                }
                registrarActividad($_SESSION['user_id'], 'PEDIDO', 'ADMIN', "Pedido desactivado", null, ['id' => $pedido_id]);
                $pdo->commit();
                $success = "✅ Pedido desactivado correctamente.";
                $activo = 0;
            } catch (Exception $e) { $pdo->rollBack(); $error = 'Error al desactivar: ' . $e->getMessage(); }
        }
    }
}

$fecha_creacion = new DateTime($pedido['fecha']);
$items = [];
try {
    $stmt_items = $pdo->prepare("SELECT pd.*, pr.nombre as producto_nombre, v.talla, v.color FROM pedido_detalles pd LEFT JOIN variantes v ON pd.variante_id = v.id LEFT JOIN productos pr ON v.producto_id = pr.id WHERE pd.pedido_id = ?");
    $stmt_items->execute([$pedido_id]);
    $items = $stmt_items->fetchAll();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle Pedido #<?= $pedido_id ?> | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;--purple:#8b5cf6;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;}
        .estado-badge{padding:0.5rem 1rem;border-radius:8px;font-weight:600;display:inline-flex;align-items:center;gap:0.5rem;}
        .estado-pendiente{background:rgba(245,158,11,0.2);color:var(--warning);border:1px solid var(--warning);}
        .estado-confirmado{background:rgba(59,130,246,0.2);color:var(--accent);border:1px solid var(--accent);}
        .estado-en_proceso{background:rgba(59,130,246,0.15);color:#93c5fd;border:1px solid var(--accent);}
        .estado-terminando_detalles{background:rgba(139,92,246,0.2);color:var(--purple);border:1px solid var(--purple);}
        .estado-listo_para_recoger{background:rgba(16,185,129,0.2);color:var(--success);border:1px solid var(--success);}
        .estado-entregado{background:rgba(16,185,129,0.3);color:#fff;border:1px solid var(--success);}
        .flujo-estados{display:flex;justify-content:space-between;margin:2rem 0;position:relative;padding:1rem 0; flex-wrap: wrap;}
        .flujo-estados::before{content:'';position:absolute;top:20px;left:5%;right:5%;height:2px;background:var(--border-light);z-index:0;}
        .estado-paso{position:relative;z-index:1;background:var(--bg-dark);padding:0 0.5rem;text-align:center;flex:1; margin-bottom: 10px;}
        .estado-paso.activo .icono{background:var(--success);color:#fff;border-color:var(--success);box-shadow:0 0 0 3px rgba(16,185,129,0.3);}
        .estado-paso.activo .label{color:var(--success);font-weight:600;}
        .estado-paso.completado .icono{background:var(--success);color:#fff;border-color:var(--success);}
        .estado-paso .icono{width:40px;height:40px;border-radius:50%;border:2px solid var(--border-light);display:flex;align-items:center;justify-content:center;margin:0 auto 0.5rem;font-size:1.2rem;transition:0.3s;}
        .estado-paso .label{font-size:0.75rem;color:var(--text-secondary);}
        .btn-estado{width:100%;padding:1rem;border-radius:8px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:0.5rem;}
        .form-control, .form-select{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus, .form-select:focus{background:rgba(255,255,255,0.12);border-color:var(--accent);color:#fff;}
        .form-select option{background:#1e293b; color:#fff;}
        .alert{border-radius:8px;border:none;}
        .cancel-info-box{background:rgba(239,68,68,0.1);border:2px solid var(--danger);border-radius:12px;padding:1.5rem;margin:1rem 0;}
        .monto-box{background:rgba(255,255,255,0.05);border-radius:8px;padding:1rem;margin:0.5rem 0;}
        .monto-label{font-size:0.85rem;color:var(--text-secondary);}
        .monto-valor{font-size:1.5rem;font-weight:700;}
        
        /* ✅ ESTILOS ESTÉTICOS PARA EL MODAL DE COBRO */
        .metodo-pago-card {
            background: rgba(255,255,255,0.03);
            border: 2px solid var(--border-light);
            border-radius: 12px;
            padding: 15px 10px;
            text-align: center;
            cursor: pointer;
            transition: all 0.25s ease;
        }
        .metodo-pago-card:hover {
            background: rgba(255,255,255,0.06);
            border-color: var(--accent);
            transform: translateY(-2px);
        }
        .metodo-pago-card.active {
            background: rgba(59,130,246,0.15);
            border-color: var(--accent);
            box-shadow: 0 0 15px rgba(59,130,246,0.2);
        }
        .metodo-pago-card input { display: none; }
        .metodo-pago-card i { font-size: 1.8rem; margin-bottom: 8px; display: block; }
        .metodo-pago-card span { font-size: 0.85rem; font-weight: 600; }
        
        .info-pago-dinamico {
            display: none;
            margin-top: 15px;
            padding: 20px;
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border-light);
            border-radius: 12px;
            animation: fadeIn 0.3s ease;
        }
        .info-pago-dinamico.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }
        
        .qr-pago-img {
            max-width: 160px;
            border-radius: 12px;
            background: #fff;
            padding: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }
        .banco-dato-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid var(--border-light);
        }
        .banco-dato-row:last-child { border-bottom: none; }
        .banco-dato-label { color: var(--text-secondary); font-size: 0.85rem; display: flex; align-items: center; gap: 6px; }
        .banco-dato-value { font-weight: 600; color: var(--text-primary); font-size: 0.95rem; }
        
        .monto-input-group {
            position: relative;
            margin-top: 20px;
        }
        .monto-input-group .input-prefix {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-secondary);
            font-weight: 700;
            font-size: 1.1rem;
        }
        .monto-input-group .form-control {
            padding-left: 45px;
            font-size: 1.3rem;
            font-weight: 700;
            text-align: center;
            height: 60px;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="pedidos.php">← Volver a Pedidos</a>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-secondary">Pedido #<?= $pedido_id ?></span>
            <button type="button" class="btn btn-info btn-sm" onclick="window.open('detalle_pedido.php?id=<?= $pedido_id ?>&view=ticket', '_blank', 'width=450,height=650')">
                <i class="bi bi-printer"></i> Ver Ticket
            </button>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-sm-4 pb-5">
    <?php if($error): ?><div class="alert alert-danger alert-dismissible fade show"><?= $error ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success alert-dismissible fade show"><?= $success ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <div class="row g-3 g-lg-4">
        <!-- COLUMNA IZQUIERDA: DETALLES -->
        <div class="col-12 col-lg-8">
            <div class="card-glass p-3 p-sm-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start mb-4 gap-2">
                    <div>
                        <h4 class="mb-2">📋 Pedido #<?= $pedido_id ?></h4>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <span class="badge bg-primary"><i class="bi bi-calendar"></i> <?= $fecha_creacion->format('d/m/Y') ?></span>
                            <span class="badge bg-primary"><i class="bi bi-clock"></i> <?= $fecha_creacion->format('H:i') ?> hrs</span>
                            <?php if($activo == 0): ?><span class="badge bg-danger">⚠️ Inactivo</span><?php endif; ?>
                        </div>
                    </div>
                    <span class="estado-badge estado-<?= str_replace(' ', '_', $estado_actual) ?>">
                        <?= $estados_flujo[$estado_actual]['icon'] ?? '' ?> <?= $estados_flujo[$estado_actual]['label'] ?? 'Desconocido' ?>
                    </span>
                </div>
                
                <div class="row g-3 mb-4">
                    <div class="col-12 col-sm-6">
                        <label class="form-label text-secondary small">👤 Cliente</label>
                        <div class="fw-semibold"><?= htmlspecialchars($pedido['cliente_nombre'] ?? $pedido['cliente_email'] ?? 'Desconocido') ?></div>
                        <small class="text-secondary"><?= htmlspecialchars($pedido['cliente_email'] ?? '') ?></small>
                        <?php if(!empty($pedido['cliente_telefono'])): ?><div><small class="text-secondary">📞 <?= htmlspecialchars($pedido['cliente_telefono']) ?></small></div><?php endif; ?>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label text-secondary small">🏪 Sucursal</label>
                        <div class="fw-semibold"><?= htmlspecialchars($pedido['sucursal_nombre'] ?? 'Sin asignar') ?></div>
                    </div>
                    <div class="col-6 col-sm-4"><label class="form-label text-secondary small">📦 Tipo</label><div><span class="badge <?= ($pedido['tipo_pedido'] ?? '')==='personalizado' ? 'bg-purple bg-opacity-25' : 'bg-secondary bg-opacity-25' ?>" style="color:<?= ($pedido['tipo_pedido'] ?? '')==='personalizado' ? 'var(--purple)' : 'var(--text-secondary)' ?>"><?= ucfirst($pedido['tipo_pedido'] ?? 'Normal') ?></span></div></div>
                    <div class="col-6 col-sm-4"><label class="form-label text-secondary small">💳 Método Pago</label><div><?= ucfirst($pedido['metodo_pago'] ?? 'No definido') ?></div></div>
                    <div class="col-12 col-sm-4"><label class="form-label text-secondary small">💼 Vendedor</label><div><?= htmlspecialchars($pedido['vendedor_email'] ?? 'Sistema') ?></div></div>
                </div>

                <?php if(($pedido['tipo_pedido'] ?? '') === 'personalizado'): ?>
                <div class="p-3 rounded mb-3" style="background:rgba(139,92,246,0.1);border:1px solid rgba(139,92,246,0.3);">
                    <h6 class="text-white mb-3">🎨 Detalles del Producto Personalizado</h6>
                    <div class="row g-2">
                        <div class="col-6"><small class="text-secondary">📏 Medidas:</small> <strong><?= (int)($pedido['ancho_cm'] ?? 0) ?>x<?= (int)($pedido['largo_cm'] ?? 0) ?> cm</strong></div>
                        <div class="col-6"><small class="text-secondary">🧵 Bordado:</small> <strong><?= ucfirst($pedido['tipo_bordado'] ?? 'liso') ?></strong></div>
                        <div class="col-6"><small class="text-secondary">🎨 Color:</small> <strong><?= htmlspecialchars($pedido['color'] ?? 'N/A') ?></strong></div>
                        <div class="col-6"><small class="text-secondary"> Material:</small> <strong><?= htmlspecialchars($pedido['material'] ?? 'N/A') ?></strong></div>
                        <?php if(!empty($pedido['descripcion_bordado'])): ?>
                            <div class="col-12 mt-2"><small class="text-secondary">✨ Diseño:</small> <div class="mt-1"><?= nl2br(htmlspecialchars($pedido['descripcion_bordado'])) ?></div></div>
                        <?php endif; ?>
                        <?php if(!empty($pedido['imagen_referencia_url'])): ?>
                            <div class="col-12 mt-2"><img src="<?= htmlspecialchars($pedido['imagen_referencia_url']) ?>" class="rounded" style="max-height:100px;object-fit:cover;"></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <h6 class="mb-3">📦 Items del Pedido</h6>
                <div class="table-responsive">
                    <table class="table table-dark-custom mb-0">
                        <thead><tr><th>Producto</th><th class="text-center">Cant.</th><th class="text-end d-none d-sm-table-cell">Precio</th><th class="text-end">Subtotal</th></tr></thead>
                        <tbody>
                            <?php if(!empty($items)): foreach($items as $item): ?>
                            <tr class="item-row">
                                <td><div class="fw-semibold"><?= htmlspecialchars($item['producto_nombre'] ?? 'Producto') ?></div><?php if(!empty($item['talla']) || !empty($item['color'])): ?><div class="text-secondary small"><?= htmlspecialchars($item['talla'] ?? '') ?><?= (!empty($item['talla']) && !empty($item['color']))?' · ':'' ?><?= htmlspecialchars($item['color'] ?? '') ?></div><?php endif; ?></td>
                                <td class="text-center"><?= $item['cantidad'] ?></td>
                                <td class="text-end d-none d-sm-table-cell"><?= formatBOB($item['precio_unitario']) ?></td>
                                <td class="text-end text-success fw-bold"><?= formatBOB($item['subtotal']) ?></td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr><td colspan="4" class="text-center py-3 text-secondary"><?= ($pedido['tipo_pedido'] ?? '') === 'normal' ? 'Pedido normal - Sin items detallados' : 'Pedido personalizado' ?></td></tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot><tr class="border-top border-secondary"><th colspan="3" class="text-end">Total:</th><th class="text-end text-success"><?= formatBOB($total_pedido) ?></th></tr></tfoot>
                    </table>
                </div>
                <?php if(!empty($pedido['notas'])): ?><div class="mt-4 p-3 rounded" style="background:rgba(255,255,255,0.03);"><small class="text-secondary d-block mb-1">📝 Notas:</small><p class="mb-0"><?= nl2br(htmlspecialchars($pedido['notas'])) ?></p></div><?php endif; ?>
            </div>

            <!-- PROGRESO DEL PEDIDO -->
            <div class="card-glass p-3 p-sm-4">
                <h6 class="mb-4"> Progreso del Pedido</h6>
                <div class="flujo-estados">
                    <?php foreach($orden_estados as $index => $estado): 
                        $es_activo = $estado === $estado_actual;
                        $es_completado = $index < $indice_actual;
                    ?>
                    <div class="estado-paso <?= $es_activo ? 'activo' : '' ?> <?= $es_completado ? 'completado' : '' ?>">
                        <div class="icono"><?= $estados_flujo[$estado]['icon'] ?></div>
                        <div class="label"><?= $estados_flujo[$estado]['label'] ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- COLUMNA DERECHA: ACCIONES Y RESUMEN -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-sm-4 mb-4">
                <h6 class="mb-4"> Resumen de Pago</h6>
                <div class="mb-3">
                    <div class="d-flex justify-content-between mb-2"><span class="text-secondary">Total Pedido:</span><span class="fw-bold"><?= formatBOB($total_pedido) ?></span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-secondary">Pagado (Adelanto):</span><span class="fw-bold text-success"><?= formatBOB($total_pagado) ?></span></div>
                    <hr class="border-secondary my-2">
                    <div class="d-flex justify-content-between">
                        <span class="text-secondary">Restante:</span>
                        <?php if($restante > 0): ?><span class="text-danger fw-bold"><?= formatBOB($restante) ?></span>
                        <?php elseif($restante < 0): ?><span class="text-warning fw-bold"><?= formatBOB(abs($restante)) ?> (Sobrado)</span>
                        <?php else: ?><span class="text-success fw-bold"><?= formatBOB($restante) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ✅ BOTÓN PARA AVANZAR ESTADO (CON MODAL DE COBRO ESTÉTICO SI HAY SALDO) -->
            <?php if($estado_actual !== 'entregado' && $siguiente_estado && $activo == 1): ?>
            <div class="card-glass p-3 p-sm-4 mb-4">
                <h6 class="mb-4">🔄 Avanzar Estado</h6>
                <?php if($siguiente_estado === 'entregado' && $restante > 0): ?>
                    <button type="button" class="btn btn-estado btn-<?= $estados_flujo[$siguiente_estado]['color'] ?> mb-3" data-bs-toggle="modal" data-bs-target="#cobroEntregaModal">
                        <?= $estados_flujo[$siguiente_estado]['icon'] ?> Marcar como <?= $estados_flujo[$siguiente_estado]['label'] ?> y Cobrar
                    </button>
                <?php else: ?>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="action" value="cambiar_estado">
                        <input type="hidden" name="nuevo_estado" value="<?= $siguiente_estado ?>">
                        <button type="submit" class="btn btn-estado btn-<?= $estados_flujo[$siguiente_estado]['color'] ?> mb-3"><?= $estados_flujo[$siguiente_estado]['icon'] ?> Marcar como <?= $estados_flujo[$siguiente_estado]['label'] ?></button>
                    </form>
                <?php endif; ?>
                <small class="text-secondary d-block">Solo se puede avanzar al siguiente estado del flujo.</small>
            </div>
            <?php endif; ?>

            <!-- ✅ BOTÓN DESACTIVAR -->
            <?php if($activo == 1 && $estado_actual !== 'entregado'): ?>
            <div class="card-glass p-3 p-sm-4 mb-4" style="border:2px solid var(--danger) !important;">
                <h6 class="mb-3 text-danger">⚠️ Desactivar Pedido</h6>
                <p class="small text-secondary mb-3">Al desactivar se aplicará una retención del <strong>30%</strong> como penalización. El 70% restante será reintegrado al cliente.</p>
                <button type="button" class="btn btn-danger w-100" data-bs-toggle="modal" data-bs-target="#desactivarModal">
                    <i class="bi bi-power me-2"></i> Desactivar Pedido
                </button>
            </div>
            <?php endif; ?>

            <!-- Estado Final -->
            <?php if($estado_actual === 'entregado'): ?>
            <div class="card-glass p-3 p-sm-4 text-center">
                <i class="bi bi-check-circle-fill text-success fs-1 d-block mb-2"></i>
                <p class="mb-1 fw-semibold">Pedido Entregado</p>
            </div>
            <?php elseif($activo == 0): ?>
            <div class="card-glass p-3 p-sm-4 text-center" style="border:2px solid var(--danger) !important;">
                <i class="bi bi-x-circle-fill text-danger fs-1 d-block mb-2"></i>
                <p class="mb-1 fw-semibold text-danger">Pedido Desactivado</p>
                <div class="mt-3 p-3 rounded" style="background:rgba(239,68,68,0.1);">
                    <small class="d-block text-secondary">Retención aplicada (30%):</small>
                    <strong class="text-warning fs-5"><?= formatBOB($monto_penalizacion) ?></strong>
                    <hr class="my-2" style="border-color:var(--danger);">
                    <small class="d-block text-secondary">Reintegro al cliente (70%):</small>
                    <strong class="text-success fs-5"><?= formatBOB($monto_reintegro) ?></strong>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- 🔹 MODAL DE COBRO AL ENTREGAR (ESTÉTICO Y DINÁMICO) -->
<!-- ======================================================================= -->
<div class="modal fade" id="cobroEntregaModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="background: #1e293b; border: 1px solid var(--border-light);">
            <div class="modal-header border-bottom border-secondary">
                <h5 class="modal-title"><i class="bi bi-cash-coin text-success me-2"></i>Cobrar Saldo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-4 p-3 rounded" style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3);">
                    <small class="text-secondary d-block mb-1">Saldo restante a cobrar</small>
                    <span class="fs-3 fw-bold text-danger"><?= formatBOB($restante) ?></span>
                </div>
                
                <form method="POST" id="formCobroEntrega">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="cambiar_estado">
                    <input type="hidden" name="nuevo_estado" value="entregado">
                    <input type="hidden" name="metodo_pago_entrega" id="inputMetodoPago" value="efectivo">

                    <label class="form-label small text-secondary mb-2">Método de Pago del Cliente</label>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="metodo-pago-card active" onclick="selectMetodoCobro('efectivo', this)">
                                <input type="radio" name="metodo_pago_radio" value="efectivo" checked>
                                <i class="bi bi-cash-stack text-success"></i>
                                <span>Efectivo</span>
                            </label>
                        </div>
                        <div class="col-4">
                            <label class="metodo-pago-card" onclick="selectMetodoCobro('qr', this)">
                                <input type="radio" name="metodo_pago_radio" value="qr">
                                <i class="bi bi-qr-code text-primary"></i>
                                <span>QR</span>
                            </label>
                        </div>
                        <div class="col-4">
                            <label class="metodo-pago-card" onclick="selectMetodoCobro('transferencia', this)">
                                <input type="radio" name="metodo_pago_radio" value="transferencia">
                                <i class="bi bi-bank text-info"></i>
                                <span>Transferencia</span>
                            </label>
                        </div>
                    </div>

                    <!-- Info Dinámica QR -->
                    <div id="infoCobroQR" class="info-pago-dinamico text-center">
                        <?php if(!empty($config_pago['qr_pago_url']) && file_exists(__DIR__ . '/../' . $config_pago['qr_pago_url'])): ?>
                            <img src="../<?= e($config_pago['qr_pago_url']) ?>" class="qr-pago-img mb-3" alt="QR Pago">
                            <p class="small text-secondary mb-0"><i class="bi bi-camera me-1"></i>Escanea para pagar</p>
                        <?php else: ?>
                            <div class="py-3 text-warning">
                                <i class="bi bi-exclamation-triangle fs-4 d-block mb-2"></i>
                                <small>QR no configurado en <a href="configuracion.php" target="_blank" class="text-warning">Configuración</a>.</small>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Info Dinámica Banco -->
                    <div id="infoCobroBanco" class="info-pago-dinamico">
                        <div class="banco-dato-row">
                            <span class="banco-dato-label"><i class="bi bi-bank"></i> Banco:</span>
                            <span class="banco-dato-value"><?= e($config_pago['banco_nombre']) ?></span>
                        </div>
                        <div class="banco-dato-row">
                            <span class="banco-dato-label"><i class="bi bi-credit-card"></i> Cuenta:</span>
                            <span class="banco-dato-value"><?= e($config_pago['banco_cuenta'] ?: 'No configurada') ?></span>
                        </div>
                        <div class="banco-dato-row">
                            <span class="banco-dato-label"><i class="bi bi-person"></i> Titular:</span>
                            <span class="banco-dato-value"><?= e($config_pago['banco_titular']) ?></span>
                        </div>
                    </div>

                    <div class="monto-input-group">
                        <span class="input-prefix">Bs.</span>
                        <input type="number" name="monto_pago" class="form-control" step="0.01" min="0.01" max="<?= $restante ?>" value="<?= $restante ?>" required placeholder="0.00">
                    </div>
                    <div class="text-center mt-2">
                        <small class="text-secondary">Máximo permitido: <span class="text-white fw-bold"><?= formatBOB($restante) ?></span></small>
                    </div>
                </form>
            </div>
            <div class="modal-footer border-top border-secondary">
                <button type="button" class="btn btn-glass flex-grow-1" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success flex-grow-1" onclick="document.getElementById('formCobroEntrega').submit();">
                    <i class="bi bi-check-circle me-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- 🔹 MODAL DESACTIVAR -->
<div class="modal fade" id="desactivarModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-danger">
                <h5 class="modal-title text-danger"><i class="bi bi-power me-2"></i>Confirmar Desactivación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning"><strong>⚠️ Atención:</strong> El pedido pasará a estado <strong>Inactivo</strong>.</div>
                <div class="cancel-info-box">
                    <h6 class="mb-3">📊 Desglose:</h6>
                    <div class="monto-box"><div class="monto-label">Adelanto Pagado:</div><div class="monto-valor text-success"><?= formatBOB($total_pagado) ?></div></div>
                    <hr class="border-secondary my-3">
                    <div class="monto-box" style="background:rgba(239,68,68,0.1);border:1px solid var(--danger);">
                        <div class="monto-label text-danger">Retención Empresa (30%):</div>
                        <div class="monto-valor text-danger"><?= formatBOB($monto_penalizacion) ?></div>
                    </div>
                    <div class="monto-box" style="background:rgba(16,185,129,0.1);border:1px solid var(--success);">
                        <div class="monto-label text-success">Reintegro al Cliente (70%):</div>
                        <div class="monto-valor text-success"><?= formatBOB($monto_reintegro) ?></div>
                    </div>
                </div>
                <form method="POST" id="formDesactivar">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="desactivar_pedido">
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" onclick="document.getElementById('formDesactivar').submit();">Sí, Desactivar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function selectMetodoCobro(metodo, el) {
    // Actualizar input hidden
    document.getElementById('inputMetodoPago').value = metodo;
    
    // Actualizar estilos visuales
    document.querySelectorAll('.metodo-pago-card').forEach(opt => opt.classList.remove('active'));
    el.classList.add('active');
    el.querySelector('input').checked = true;
    
    // Mostrar/ocultar info dinámica con animación
    document.getElementById('infoCobroQR').classList.remove('active');
    document.getElementById('infoCobroBanco').classList.remove('active');
    
    if (metodo === 'qr') {
        document.getElementById('infoCobroQR').classList.add('active');
    } else if (metodo === 'transferencia') {
        document.getElementById('infoCobroBanco').classList.add('active');
    }
}
</script>
</body>
</html>