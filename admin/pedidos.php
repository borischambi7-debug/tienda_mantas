<?php
declare(strict_types=1);
date_default_timezone_set('America/La_Paz');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// Función segura para formatear moneda
if (!function_exists('formatBOB')) {
    function formatBOB($amount): string {
        return 'Bs. ' . number_format((float)$amount, 2, ',', '.');
    }
}

// =============================================================================
// 🧹 LIMPIEZA: eliminar pedidos "desactivados" por la antigua lógica de auditoría
// =============================================================================
try {
    $pdo->exec("DELETE FROM pedidos WHERE activo = 0");
} catch (Exception $e) { /* la columna puede no existir, se ignora */ }

// =============================================================================
// ✅ MANEJO DE ACCIONES POST
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();
    $action = $_POST['action'];

    // CREAR PEDIDO
    if ($action === 'add') {
        $cliente_id = (int)$_POST['cliente_id'];
        $sucursal_id = (int)$_POST['sucursal_id'];
        $tipo = $_POST['tipo_pedido'];
        $estado = $_POST['estado'];
        $total = (float)($_POST['total'] ?? 0);
        $adelanto = (float)($_POST['adelanto'] ?? 0);
        $notas = trim($_POST['notas'] ?? '');

        $ancho = (float)($_POST['ancho_cm'] ?? 0);
        $largo = (float)($_POST['largo_cm'] ?? 0);
        $color = $_POST['color'] ?? 'Canela';
        $material = $_POST['material'] ?? 'Alpaca';
        $tipo_bordado = $_POST['tipo_bordado'] ?? 'liso';
        $desc_bordado = ($tipo === 'personalizado' && $tipo_bordado !== 'liso') ? trim($_POST['descripcion_bordado'] ?? '') : null;
        $img_ia = trim($_POST['imagen_referencia'] ?? '');
        $desc_pers = ($tipo === 'personalizado') ? trim($_POST['descripcion_personalizado'] ?? '') : null;
        $fecha_entrega = ($tipo === 'personalizado' && !empty($_POST['fecha_entrega'])) ? $_POST['fecha_entrega'] : null;
        $sucursal_recogida = (int)($_POST['sucursal_recogida'] ?? 0) ?: null;

        try {
            $tracking = 'JH-' . date('y') . '-' . str_pad((string)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM pedidos")->fetchColumn(), 4, '0', STR_PAD_LEFT);

            $pdo->prepare("INSERT INTO pedidos (cliente_id, sucursal_id, vendedor_id, fecha, estado, total, notas, tipo_pedido, descripcion_personalizado, fecha_entrega, adelanto, tracking_code, ancho_cm, largo_cm, tipo_bordado, color, material, descripcion_bordado, imagen_referencia_url, sucursal_recogida_id, activo) 
                           VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)")
                ->execute([$cliente_id, $sucursal_id, $_SESSION['user_id'], $estado, $total, $notas, $tipo, $desc_pers, $fecha_entrega, $adelanto, $tracking, $ancho, $largo, $tipo_bordado, $color, $material, $desc_bordado, $img_ia, $sucursal_recogida]);

            $newId = $pdo->lastInsertId();

            if ($tipo === 'normal') {
                $var_id = (int)($_POST['variante_id'] ?? 0);
                $cant = (int)($_POST['cantidad'] ?? 1);
                $precio = (float)($_POST['precio_unitario'] ?? 0);
                if ($var_id > 0 && $cant > 0 && $precio > 0) {
                    $pdo->prepare("INSERT INTO pedido_detalles (pedido_id, variante_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)")
                        ->execute([$newId, $var_id, $cant, $precio]);
                }
            }

            setFlash('✅ Pedido creado correctamente.', 'success');
        } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
        header('Location: pedidos.php'); exit;
    }

    // ELIMINAR PEDIDO (borrado real, sin auditoría)
    if ($action === 'delete') {
        $id = (int)$_POST['pedido_id'];
        try {
            $pdo->prepare("DELETE FROM pedido_detalles WHERE pedido_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM pedidos WHERE id = ?")->execute([$id]);
            setFlash('🗑️ Pedido eliminado definitivamente.', 'info');
        } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
        header('Location: pedidos.php'); exit;
    }
}

// =============================================================================
// ✅ CONSULTAS — INCLUYE pedidos del chatbot (RES-... con notas LIKE '%Chat%')
// =============================================================================
// Lógica de filtrado:
// - Pedidos de admin/POS: tracking_code LIKE 'JH-%'
// - Pedidos del chatbot: tracking_code LIKE 'RES-%' AND notas LIKE '%Chat%'
// - Reservas del carrito (NO se muestran aquí): tracking_code LIKE 'RES-%' AND notas LIKE '%Reserva online%'
$FILTRO_PEDIDOS = "(
    p.tracking_code LIKE 'JH-%'
    OR (p.tracking_code LIKE 'RES-%' AND p.notas LIKE '%Chat%')
    OR (p.tracking_code LIKE 'RES-%' AND p.notas LIKE '%desde Chat%')
)";

$sql_stats = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN estado='pendiente' THEN 1 ELSE 0 END) as pendiente,
    SUM(CASE WHEN estado='confirmado' THEN 1 ELSE 0 END) as confirmado,
    SUM(CASE WHEN estado='en proceso' THEN 1 ELSE 0 END) as en_proceso,
    SUM(CASE WHEN estado='terminando detalles' THEN 1 ELSE 0 END) as terminando_detalles,
    SUM(CASE WHEN estado='listo para recoger' THEN 1 ELSE 0 END) as listo_recoger,
    SUM(CASE WHEN estado='entregado' THEN 1 ELSE 0 END) as entregado,
    SUM(CASE WHEN tipo_pedido='normal' THEN 1 ELSE 0 END) as catalogo,
    SUM(CASE WHEN tipo_pedido='personalizado' THEN 1 ELSE 0 END) as personalizados
    FROM pedidos p WHERE $FILTRO_PEDIDOS";
$stats = $pdo->query($sql_stats)->fetch();

$pedidos = $pdo->query("
    SELECT p.id, p.fecha, p.estado, p.total, p.tipo_pedido, p.adelanto, p.fecha_entrega, 
           p.tracking_code, p.notas,
           u.email as cliente_email, s.nombre as sucursal_nombre 
    FROM pedidos p 
    LEFT JOIN usuarios u ON p.cliente_id = u.id 
    LEFT JOIN sucursales s ON p.sucursal_id = s.id 
    WHERE $FILTRO_PEDIDOS
    ORDER BY p.id DESC
")->fetchAll();

$clientes = $pdo->query("SELECT id, email, nombre_completo FROM usuarios WHERE tipo='cliente' ORDER BY nombre_completo ASC")->fetchAll();
$sucursales = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();
$variantes = $pdo->query("SELECT v.id, p.nombre, v.sku, v.talla, v.color, p.precio_base FROM variantes v JOIN productos p ON v.producto_id = p.id WHERE p.estado='activo' ORDER BY p.nombre")->fetchAll();

// ✅ Función para detectar el origen del pedido (para mostrar badge)
function detectarOrigen($tracking_code, $notas) {
    if (strpos($tracking_code ?? '', 'JH-') === 0) {
        return ['label' => 'Admin/POS', 'class' => 'badge-admin', 'icon' => 'bi-gear'];
    }
    if (stripos($notas ?? '', 'Chat') !== false || stripos($notas ?? '', 'asistente') !== false) {
        return ['label' => 'Chatbot', 'class' => 'badge-chatbot', 'icon' => 'bi-robot'];
    }
    return ['label' => 'Web', 'class' => 'badge-web', 'icon' => 'bi-globe'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Pedidos | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;--purple:#8b5cf6;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        .form-control::placeholder{color:var(--text-secondary);}
        select option{background:#1e293b;color:#fff;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-success{background:var(--success);border:none;border-radius:8px;}
        .btn-info{background:#06b6d4;border:none;border-radius:8px;}
        .btn-danger-sm{background:rgba(239,68,68,0.15);color:#f87171;border:1px solid rgba(239,68,68,0.3);}
        .btn-danger-sm:hover{background:var(--danger);color:#fff;}
        .modal-content{background:#1e293b;border:1px solid var(--border-light);color:var(--text-primary);border-radius:16px;}
        .modal-header{border-bottom:1px solid var(--border-light);background:rgba(0,0,0,0.2);border-radius:16px 16px 0 0;}
        .modal-footer{border-top:1px solid var(--border-light);background:rgba(0,0,0,0.1);border-radius:0 0 16px 16px;}
        .btn-close{filter:invert(1) grayscale(1) brightness(2);opacity:0.8;}
        .alert{border-radius:10px;border:none;}
        .stat-box{text-align:center;padding:1rem;border-radius:10px;background:rgba(255,255,255,0.03);border:1px solid var(--border-light);transition:0.2s;cursor:pointer;}
        .stat-box:hover{transform:translateY(-3px);background:rgba(255,255,255,0.06);box-shadow:0 5px 15px rgba(0,0,0,0.3);}
        .stat-num{font-size:1.5rem;font-weight:700;} .stat-lbl{color:var(--text-secondary);font-size:0.8rem;}
        .medida-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:0.5rem;margin-bottom:0.5rem;}
        .medida-btn{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);border-radius:6px;padding:0.5rem;text-align:center;cursor:pointer;transition:0.2s;}
        .medida-btn:hover{background:rgba(255,255,255,0.12);}
        .medida-btn.active{background:var(--accent);border-color:var(--accent);}
        .bordado-options{display:flex;gap:0.5rem;margin-bottom:0.5rem;}
        .bordado-opt{flex:1;background:rgba(255,255,255,0.08);border:1px solid var(--border-light);border-radius:6px;padding:0.5rem;text-align:center;cursor:pointer;}
        .bordado-opt.active{background:var(--accent);border-color:var(--accent);}
        .bordado-opt input{display:none;}
        .cliente-search-wrapper{position:relative;}
        .cliente-search-results{position:absolute;top:100%;left:0;right:0;background:#1e293b;border:1px solid var(--border-light);border-radius:8px;max-height:200px;overflow-y:auto;z-index:1000;display:none;}
        .cliente-search-results.show{display:block;}
        .cliente-item{padding:0.75rem;cursor:pointer;border-bottom:1px solid var(--border-light);}
        .cliente-item:hover{background:rgba(255,255,255,0.05);}
        .cliente-item:last-child{border-bottom:none;}
        .btn-clear-cliente{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-secondary);cursor:pointer;display:none;}
        .btn-clear-cliente.show{display:block;}
        /* Filtros tipo */
        .tipo-tabs{display:flex;gap:0.5rem;flex-wrap:wrap;}
        .tipo-tab{padding:0.45rem 1rem;border-radius:50px;background:var(--bg-card);border:1px solid var(--border-light);color:var(--text-secondary);font-size:0.82rem;font-weight:600;cursor:pointer;transition:0.2s;}
        .tipo-tab:hover{border-color:var(--accent);color:#fff;}
        .tipo-tab.active{background:var(--accent);color:#fff;border-color:var(--accent);}
        .badge-tipo{font-size:0.68rem;font-weight:700;padding:0.3rem 0.7rem;border-radius:50px;text-transform:uppercase;letter-spacing:0.4px;}
        .badge-catalogo{background:rgba(59,130,246,0.15);color:#60a5fa;}
        .badge-pers{background:rgba(139,92,246,0.15);color:#a78bfa;}
        
        /* ✅ Badges de origen */
        .badge-origen{font-size:0.65rem;font-weight:700;padding:0.25rem 0.6rem;border-radius:50px;text-transform:uppercase;letter-spacing:0.3px;display:inline-flex;align-items:center;gap:0.3rem;}
        .badge-admin{background:rgba(16,185,129,0.15);color:#34d399;}
        .badge-chatbot{background:rgba(37,211,102,0.15);color:#25D366;}
        .badge-web{background:rgba(59,130,246,0.15);color:#60a5fa;}
    </style>
</head>
<body>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📦 Gestión de Pedidos</a>
        <div class="d-flex align-items-center gap-3">
            <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <!-- ESTADÍSTICAS -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box"><div class="stat-num text-white"><?= (int)$stats['total'] ?></div><div class="stat-lbl">Total Pedidos</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box" style="border-color:var(--warning);"><div class="stat-num text-warning"><?= (int)$stats['pendiente'] ?></div><div class="stat-lbl">Pendientes</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box"><div class="stat-num text-primary"><?= (int)$stats['confirmado'] ?></div><div class="stat-lbl">Confirmados</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box"><div class="stat-num text-info"><?= (int)$stats['en_proceso'] ?></div><div class="stat-lbl">En Proceso</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box"><div class="stat-num" style="color:var(--purple)"><?= (int)$stats['terminando_detalles'] ?></div><div class="stat-lbl">Detalles</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box" style="border-color:var(--success);"><div class="stat-num text-success"><?= (int)$stats['listo_recoger'] ?></div><div class="stat-lbl">Listo p/ Recoger</div></div></div>
        <div class="col-6 col-md-3 col-lg-2"><div class="stat-box"><div class="stat-num text-success"><?= (int)$stats['entregado'] ?></div><div class="stat-lbl">Entregados</div></div></div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0 fw-bold">📋 Listado de Pedidos</h4>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <div class="tipo-tabs">
                <button class="tipo-tab active" data-tipo="todos">Todos</button>
                <button class="tipo-tab" data-tipo="normal">🛍️ Catálogo</button>
                <button class="tipo-tab" data-tipo="personalizado">🎨 Personalizados</button>
            </div>
            <input type="text" id="searchPedidos" class="form-control form-control-sm" style="max-width:230px;" placeholder="🔍 Ticket o cliente...">
            <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#pedidoModal" onclick="openAddModal()"><i class="bi bi-plus-circle"></i> Nuevo Pedido</button>
        </div>
    </div>

    <!-- TABLA -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0" id="tablaPedidos">
                <thead><tr><th>Ticket</th><th>Cliente</th><th>Tipo</th><th>Origen</th><th>Entrega</th><th>Total</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($pedidos as $p): 
                    $origen = detectarOrigen($p['tracking_code'], $p['notas']);
                ?>
                <tr data-tipo="<?= e($p['tipo_pedido']) ?>" data-search="<?= strtolower(e(($p['tracking_code'] ?? '') . ' ' . ($p['cliente_email'] ?? ''))) ?>" onclick="window.location='detalle_pedido.php?id=<?= $p['id'] ?>'" style="cursor:pointer;">
                    <td class="fw-semibold text-primary small"><?= htmlspecialchars($p['tracking_code'] ?? '#'.$p['id']) ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($p['cliente_email'] ?? 'Desconocido') ?></td>
                    <td>
                        <?php if($p['tipo_pedido']==='personalizado'): ?>
                            <span class="badge-tipo badge-pers"><i class="bi bi-palette"></i> Personalizado</span>
                        <?php else: ?>
                            <span class="badge-tipo badge-catalogo"><i class="bi bi-bag"></i> Catálogo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge-origen <?= $origen['class'] ?>">
                            <i class="bi <?= $origen['icon'] ?>"></i> <?= $origen['label'] ?>
                        </span>
                    </td>
                    <td><?= !empty($p['fecha_entrega']) ? date('d/m/Y', strtotime($p['fecha_entrega'])) : '<span class="text-muted">-</span>' ?></td>
                    <td class="text-success fw-bold"><?= formatBOB((float)$p['total']) ?></td>
                    <td><span class="badge bg-secondary"><?= htmlspecialchars($p['estado'] ?? 'pendiente') ?></span></td>
                    <td class="text-end" onclick="event.stopPropagation();">
                        <a href="detalle_pedido.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-info me-1" title="Ver detalles"><i class="bi bi-eye"></i></a>
                        <form method="POST" action="pedidos.php" style="display:inline;" onsubmit="return confirm('¿Eliminar este pedido definitivamente?');">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="pedido_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger-sm" title="Eliminar"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($pedidos)): ?><tr><td colspan="8" class="text-center py-4 text-secondary">No hay pedidos registrados.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL CREAR -->
<div class="modal fade" id="pedidoModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="cliente_id" id="inpClienteId" value="">
            <div class="modal-header"><h5 class="modal-title">📦 Nuevo Pedido</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">👤 Cliente *</label>
                        <div class="cliente-search-wrapper">
                            <input type="text" class="form-control" id="buscadorCliente" placeholder="Escribe nombre o correo..." required autocomplete="off">
                            <button type="button" class="btn-clear-cliente" id="btnClearCliente" title="Limpiar"><i class="bi bi-x-circle"></i></button>
                            <div class="cliente-search-results" id="clienteResults"></div>
                        </div>
                    </div>
                    <div class="col-md-6"><label class="form-label">🏪 Sucursal Venta *</label><select name="sucursal_id" class="form-select" required><option value="">Seleccionar...</option><?php foreach($sucursales as $s): ?><option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['nombre']) ?></option><?php endforeach; ?></select></div>
                    
                    <div class="col-md-6"><label class="form-label">📦 Tipo de Pedido *</label><select name="tipo_pedido" id="inpTipo" class="form-select" required onchange="toggleFields()"><option value="normal">Normal (Catálogo)</option><option value="personalizado">Personalizado</option></select></div>
                    <div class="col-md-6"><label class="form-label">Estado</label><select name="estado" class="form-select">
                        <option value="pendiente">⏳ Pendiente</option><option value="confirmado">✅ Confirmado</option><option value="en proceso">🔨 En Proceso</option><option value="terminando detalles">🧵 Terminando Detalles</option><option value="listo para recoger">📦 Listo para Recoger</option><option value="entregado">🚚 Entregado</option>
                    </select></div>
                    
                    <div id="field-normal" class="col-12">
                        <div class="alert alert-info py-2 mb-2"><i class="bi bi-info-circle me-1"></i> Selecciona producto para calcular total automáticamente.</div>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label">Producto/Variante</label><select id="selVariante" class="form-select" onchange="calcTotal()"><option value="">-- Elegir --</option><?php foreach($variantes as $v): ?><option value="<?= $v['id'] ?>" data-price="<?= $v['precio_base'] ?>"><?= htmlspecialchars($v['nombre']) ?> (<?= htmlspecialchars($v['sku']) ?>)</option><?php endforeach; ?></select></div>
                            <div class="col-3"><label class="form-label">Cantidad</label><input type="number" id="inpCantidad" class="form-control" min="1" value="1" oninput="calcTotal()"></div>
                            <div class="col-3"><label class="form-label">Total (Bs.)</label><input type="number" step="0.01" name="total" id="inpTotal" class="form-control" readonly></div>
                        </div>
                        <input type="hidden" name="variante_id" id="hiddenVarianteId" value="">
                        <input type="hidden" name="cantidad" id="hiddenCantidad" value="1">
                        <input type="hidden" name="precio_unitario" id="hiddenPrecioUnit" value="0">
                    </div>
                    
                    <div id="field-pers" class="col-12" style="display:none;">
                        <div class="p-3 rounded mb-3" style="background:rgba(255,255,255,0.03);border:1px solid var(--border-light);">
                            <label class="form-label text-info fw-bold small">📏 Medidas (Ancho x Largo)</label>
                            <div class="medida-grid" id="anchoGrid">
                                <div class="medida-btn" onclick="selectMedida(50)">50</div>
                                <div class="medida-btn active" onclick="selectMedida(60)">60</div>
                                <div class="medida-btn" onclick="selectMedida(70)">70</div>
                            </div>
                            <input type="hidden" name="ancho_cm" id="inpAncho" value="60">
                            <label class="form-label small mt-2">Largo: <span id="largoDisplay">150</span> cm</label>
                            <input type="range" class="form-range" min="140" max="200" step="10" value="150" oninput="updateLargo(this.value)">
                            <input type="hidden" name="largo_cm" id="inpLargo" value="150">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6"><label class="form-label small">🎨 Color</label><select name="color" class="form-select"><option value="Canela">Canela</option><option value="Rojo">Rojo</option><option value="Cartón">Cartón</option></select></div>
                            <div class="col-6"><label class="form-label small">🧶 Material</label><select name="material" class="form-select"><option value="Alpaca">Alpaca</option><option value="Vicuña">Vicuña</option><option value="Huanaco">Huanaco</option></select></div>
                        </div>
                        <label class="form-label text-info fw-bold small">🧵 Tipo de Bordado</label>
                        <div class="bordado-options">
                            <label class="bordado-opt active" onclick="selectBordado('liso',this)"><input type="radio" name="tipo_bordado" value="liso" checked> Liso</label>
                            <label class="bordado-opt" onclick="selectBordado('hilo',this)"><input type="radio" name="tipo_bordado" value="hilo"> Hilo</label>
                            <label class="bordado-opt" onclick="selectBordado('relieve',this)"><input type="radio" name="tipo_bordado" value="relieve"> Relieve (3D)</label>
                        </div>
                        <div id="bordadoFields" style="display:none;">
                            <label class="form-label small">✨ Descripción del Diseño</label>
                            <textarea name="descripcion_bordado" id="inpDescBordado" class="form-control mb-2" rows="2" placeholder="Describe el diseño..."></textarea>
                        </div>
                        <div class="mb-3 mt-3"><label class="form-label">📝 Descripción General *</label><textarea name="descripcion_personalizado" class="form-control" rows="2" placeholder="Detalles adicionales..."></textarea></div>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label">📅 Fecha de Entrega</label><input type="date" name="fecha_entrega" class="form-control"></div>
                            <div class="col-6"><label class="form-label">💰 Total Estimado (Bs.) *</label><input type="number" step="0.01" name="total" id="inpTotalPers" class="form-control" placeholder="0.00" oninput="updateAdelantoPers(this.value)"></div>
                        </div>
                        <div class="mt-2"><label class="form-label">🏪 Sucursal de Recogida</label><select name="sucursal_recogida" class="form-select"><option value="0">Misma que venta</option><?php foreach($sucursales as $s): ?><option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['nombre']) ?></option><?php endforeach; ?></select></div>
                    </div>
                    
                    <div class="col-12"><hr class="border-secondary"></div>
                    <div class="col-md-4"><label class="form-label">💵 Adelanto (20% automático)</label><input type="number" step="0.01" name="adelanto" id="inpAdelanto" class="form-control" value="0" readonly></div>
                    <div class="col-md-8"><label class="form-label">📝 Notas Internas</label><input type="text" name="notas" class="form-control" placeholder="Observaciones..."></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-success px-4">💾 Guardar Pedido</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const clientesData = <?= json_encode($clientes) ?>;
const buscador = document.getElementById('buscadorCliente');
const resultsDiv = document.getElementById('clienteResults');
const hiddenId = document.getElementById('inpClienteId');
const btnClear = document.getElementById('btnClearCliente');

buscador.addEventListener('input', function() {
    const val = this.value.toLowerCase().trim();
    btnClear.classList.toggle('show', val.length > 0);
    if (val.length < 2) { resultsDiv.classList.remove('show'); return; }
    const filtered = clientesData.filter(c => 
        c.email.toLowerCase().includes(val) || 
        (c.nombre_completo && c.nombre_completo.toLowerCase().includes(val))
    );
    if (filtered.length > 0) {
        resultsDiv.innerHTML = filtered.map(c => `
            <div class="cliente-item" data-id="${c.id}" data-email="${c.email}">
                <strong>${c.nombre_completo || c.email}</strong>
                <div class="text-secondary small">${c.email}</div>
            </div>`).join('');
        resultsDiv.classList.add('show');
        resultsDiv.querySelectorAll('.cliente-item').forEach(item => {
            item.addEventListener('click', function() {
                buscador.value = this.getAttribute('data-email');
                hiddenId.value = this.getAttribute('data-id');
                resultsDiv.classList.remove('show');
                btnClear.classList.add('show');
            });
        });
    } else {
        resultsDiv.innerHTML = '<div class="cliente-item text-secondary">No se encontraron clientes</div>';
        resultsDiv.classList.add('show');
    }
});

btnClear.addEventListener('click', function() {
    buscador.value = ''; hiddenId.value = '';
    this.classList.remove('show'); resultsDiv.classList.remove('show'); buscador.focus();
});
document.addEventListener('click', function(e) {
    if (!e.target.closest('.cliente-search-wrapper')) resultsDiv.classList.remove('show');
});

// 🔍 Filtros por tipo
document.querySelectorAll('.tipo-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.tipo-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        aplicarFiltros();
    });
});
document.getElementById('searchPedidos').addEventListener('input', aplicarFiltros);

function aplicarFiltros() {
    const tipo = document.querySelector('.tipo-tab.active').dataset.tipo;
    const term = document.getElementById('searchPedidos').value.toLowerCase().trim();
    document.querySelectorAll('#tablaPedidos tbody tr[data-tipo]').forEach(row => {
        const okTipo = tipo === 'todos' || row.dataset.tipo === tipo;
        const okTerm = !term || row.dataset.search.includes(term);
        row.style.display = (okTipo && okTerm) ? '' : 'none';
    });
}

function toggleFields(){ 
    const t = document.getElementById('inpTipo').value; 
    document.getElementById('field-normal').style.display = t === 'normal' ? 'block' : 'none'; 
    document.getElementById('field-pers').style.display = t === 'personalizado' ? 'block' : 'none'; 
    if(t === 'normal') calcTotal(); 
}
function selectMedida(val) { 
    document.getElementById('inpAncho').value = val; 
    document.querySelectorAll('#anchoGrid .medida-btn').forEach(b => b.classList.remove('active')); 
    event.currentTarget.classList.add('active'); 
}
function updateLargo(val) { 
    document.getElementById('largoDisplay').textContent = val; 
    document.getElementById('inpLargo').value = val; 
}
function selectBordado(tipo, el) { 
    document.querySelectorAll('.bordado-opt').forEach(b => b.classList.remove('active')); 
    el.classList.add('active'); el.querySelector('input').checked = true; 
    document.getElementById('bordadoFields').style.display = tipo === 'liso' ? 'none' : 'block'; 
}
function updateAdelantoPers(val) { document.getElementById('inpAdelanto').value = ((parseFloat(val) || 0) * 0.20).toFixed(2); }
function calcTotal(){ 
    const s=document.getElementById('selVariante'); const o=s.options[s.selectedIndex]; 
    const p=o?parseFloat(o.dataset.price||0):0; const q=parseInt(document.getElementById('inpCantidad').value)||1; 
    const total = p*q;
    document.getElementById('inpTotal').value = total.toFixed(2); 
    document.getElementById('inpAdelanto').value = (total * 0.20).toFixed(2);
    document.getElementById('hiddenVarianteId').value=s.value; 
    document.getElementById('hiddenCantidad').value=q; 
    document.getElementById('hiddenPrecioUnit').value=p; 
}
function openAddModal() { 
    document.querySelector('#pedidoModal form').reset();
    hiddenId.value = ''; buscador.value = '';
    btnClear.classList.remove('show'); resultsDiv.classList.remove('show');
    document.getElementById('inpAdelanto').value = '0';
    document.getElementById('largoDisplay').textContent = '150';
    document.querySelectorAll('#anchoGrid .medida-btn').forEach(b=>b.classList.remove('active')); 
    document.querySelector('#anchoGrid .medida-btn:nth-child(2)').classList.add('active'); 
    document.querySelector('input[name="tipo_bordado"][value="liso"]').checked=true; 
    selectBordado('liso', document.querySelector('.bordado-opt:first-child')); 
    toggleFields();
}
</script>
</body>
</html>