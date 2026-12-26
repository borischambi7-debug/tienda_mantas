<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

// =============================================================================
// ✅ API BACKEND: RECIBIR PEDIDO DEL CHAT (SIN DESCUENTO DE STOCK)
// Los pedidos personalizados se FABRICAN bajo pedido, no se toman del inventario
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (isset($data['action']) && $data['action'] === 'crear_pedido_chat') {
        header('Content-Type: application/json');

        try {
            $pdo->beginTransaction();

            $required = ['producto', 'total', 'cantidad', 'fecha', 'cliente', 'telefono', 'sucursal'];
            foreach ($required as $field) {
                if (empty($data[$field])) throw new Exception("Falta el campo: $field");
            }

            $cliente_id = $_SESSION['user_id'] ?? null;
            if (!$cliente_id && !empty($data['cliente_email'])) {
                $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? LIMIT 1");
                $stmt->execute([$data['cliente_email']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $cliente_id = $user ? $user['id'] : null;
            }
            if (!$cliente_id) {
                $stmt = $pdo->query("SELECT id FROM usuarios ORDER BY id ASC LIMIT 1");
                $first = $stmt->fetch(PDO::FETCH_ASSOC);
                $cliente_id = $first ? $first['id'] : 1;
            }

            $sucursal_id = 1;
            $stmt = $pdo->prepare("SELECT id FROM sucursales WHERE nombre = ? LIMIT 1");
            $stmt->execute([$data['sucursal']]);
            $suc = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($suc) $sucursal_id = (int)$suc['id'];

            $tracking_code = 'RES-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));
            $total = floatval($data['total']);
            $adelanto = $total * 0.20;
            $cantidad = max(1, (int)$data['cantidad']);
            $branch = $data['branch'] ?? '';

            // ✅ Construir notas completas con todos los detalles de personalización
            $notas = "🎨 Pedido Personalizado desde Chat";
            $notas .= "\n📍 Sucursal: {$data['sucursal']}";
            $notas .= "\n👤 Cliente: {$data['cliente']}";
            $notas .= "\n📞 Teléfono: {$data['telefono']}";
            $notas .= "\n📅 Fecha solicitada: {$data['fecha']}";
            if (!empty($data['detalles_personalizacion'])) {
                $notas .= "\n✨ Personalización: {$data['detalles_personalizacion']}";
            }
            if (!empty($data['color'])) $notas .= "\n🎨 Color: {$data['color']}";
            if (!empty($data['material'])) $notas .= "\n🧶 Material: {$data['material']}";
            if (!empty($data['medidas_ancho']) && !empty($data['medidas_largo'])) {
                $notas .= "\n📏 Medidas: {$data['medidas_ancho']}x{$data['medidas_largo']} cm";
            }
            $notas .= "\n🔢 Cantidad: {$cantidad}";
            $notas .= "\n💰 Total: Bs. " . number_format($total, 2);
            $notas .= "\n💵 Adelanto (20%): Bs. " . number_format($adelanto, 2);
            $notas .= "\n⏳ Estado: Pendiente de fabricación";

            // ✅ Parsear fecha de entrega (DD/MM/YYYY → YYYY-MM-DD)
            $fecha_entrega = null;
            if (!empty($data['fecha'])) {
                $parts = preg_split('/[\/\-]/', $data['fecha']);
                if (count($parts) === 3) {
                    $fecha_entrega = sprintf('%04d-%02d-%02d', $parts[2], $parts[1], $parts[0]);
                }
            }

            // ✅ INSERT pedido personalizado — NO descuenta stock
            $stmt = $pdo->prepare("
                INSERT INTO pedidos 
                (cliente_id, sucursal_id, sucursal_recogida_id, estado, total, adelanto, 
                 tipo_pedido, fecha, fecha_entrega, tracking_code, activo, notas, descripcion_personalizado) 
                VALUES (?, ?, ?, 'pendiente', ?, ?, 'personalizado', NOW(), ?, ?, 1, ?, ?)
            ");
            $stmt->execute([
                $cliente_id, 
                $sucursal_id, 
                $sucursal_id, 
                $total, 
                $adelanto, 
                $fecha_entrega,
                $tracking_code, 
                $notas,
                $data['detalles_personalizacion'] ?? ''
            ]);
            $pedido_id = $pdo->lastInsertId();

            // ✅ Insertar detalle SIN validar stock (es fabricación bajo pedido)
            try {
                $stmt_prod = $pdo->prepare("
                    SELECT p.id, p.nombre, p.precio_base, v.id AS variante_id
                    FROM productos p
                    INNER JOIN variantes v ON p.id = v.producto_id
                    WHERE p.nombre LIKE ? AND p.estado_sistema = 'activo' AND v.estado = 'activo'
                    LIMIT 1
                ");
                $stmt_prod->execute(['%' . $data['producto'] . '%']);
                $prod = $stmt_prod->fetch(PDO::FETCH_ASSOC);

                if ($prod) {
                    $precio_unit = floatval($data['total']) / $cantidad;
                    if ($precio_unit <= 0) $precio_unit = floatval($prod['precio_base']);

                    // Solo registrar el detalle como referencia (NO descuenta stock)
                    $stmt_det = $pdo->prepare("
                        INSERT INTO pedido_detalles 
                        (pedido_id, variante_id, cantidad, precio_unitario) 
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt_det->execute([
                        $pedido_id,
                        (int)$prod['variante_id'],
                        $cantidad,
                        $precio_unit
                    ]);
                } else {
                    // ✅ Si no existe el producto (diseño 100% desde cero), crear detalle sin variante
                    try {
                        $stmt_det = $pdo->prepare("
                            INSERT INTO pedido_detalles 
                            (pedido_id, variante_id, cantidad, precio_unitario) 
                            VALUES (?, NULL, ?, ?)
                        ");
                        $stmt_det->execute([
                            $pedido_id,
                            $cantidad,
                            floatval($data['total'])
                        ]);
                    } catch (Exception $e) {
                        // Si variante_id no permite NULL, simplemente no insertar detalle
                        error_log("Pedido personalizado sin variante: " . $e->getMessage());
                    }
                }
            } catch (Exception $e) {
                error_log("Error creando detalle personalizado: " . $e->getMessage());
                // ✅ NO lanzar excepción — el pedido ya se creó correctamente
            }

            // ✅ Registrar en kardex como SOLICITUD (no SALIDA, porque no hay stock que descontar)
            try {
                $pdo->prepare("INSERT INTO kardex 
                    (producto_id, tipo_movimiento, cantidad, precio_unitario, total_movimiento, 
                     entidad, referencia, descripcion, saldo_cantidad, saldo_valor, usuario_id, fecha) 
                    VALUES (NULL, 'SOLICITUD', ?, ?, ?, 'Pedido Personalizado', ?, ?, 0, 0, ?, NOW())")
                    ->execute([
                        $cantidad,
                        floatval($data['total']) / max($cantidad, 1),
                        $total,
                        $tracking_code,
                        "Solicitud de fabricación: {$data['producto']} x{$cantidad} - {$data['sucursal']}",
                        (int)$cliente_id
                    ]);
            } catch (Exception $e) {
                error_log("Kardex solicitud: " . $e->getMessage());
            }

            $pdo->commit();
            echo json_encode([
                'success' => true, 
                'tracking_code' => $tracking_code, 
                'pedido_id' => $pedido_id,
                'mensaje' => 'Pedido personalizado registrado. Un artesano lo fabricará especialmente para ti.'
            ]);

        } catch (Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'check_status') {
    header('Content-Type: application/json');
    $code = $_GET['code'] ?? '';
    try {
        $stmt = $pdo->prepare("SELECT id, tracking_code, estado, total, fecha FROM pedidos WHERE tracking_code = ? OR id = ?");
        $stmt->execute([$code, $code]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($order ? ['success' => true, 'data' => $order] : ['success' => false, 'msg' => 'No encontré ese código.']);
    } catch (Exception $e) { echo json_encode(['success' => false, 'msg' => 'Error.']); }
    exit;
}

$usuario_rol = $_SESSION['user_rol'] ?? null;
$usuario_id = $_SESSION['user_id'] ?? null;

$config = [];
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'activar_marca_agua', 'texto_marca_agua', 'whatsapp_url', 'telefono_empresa', 'qr_pago_url', 'logo_url', 'banco_nombre', 'banco_numero_cuenta', 'banco_titular')");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $config[$row['clave']] = $row['valor'];
} catch (Exception $e) {}

$nombre_empresa = $config['nombre_empresa'] ?? 'JHUNTITU';
$whatsapp_asistente = $config['whatsapp_url'] ?? $config['telefono_empresa'] ?? '+59173039715';
$whatsapp_numero = preg_replace('/[^0-9]/', '', $whatsapp_asistente);
$qr_image = $config['qr_pago_url'] ?? '';
$logo_url = $config['logo_url'] ?? '';
$banco_nombre = $config['banco_nombre'] ?? 'Banco Unión / BN';
$banco_cuenta = $config['banco_numero_cuenta'] ?? '';
$banco_titular = $config['banco_titular'] ?? $nombre_empresa;

$productos_asistente = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT p.id, p.nombre, p.precio_base, p.imagen_url FROM productos p WHERE p.estado_sistema = 'activo' ORDER BY p.nombre ASC LIMIT 20");
    $productos_asistente = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

try { $sucursales = $pdo->query("SELECT id, nombre, direccion, telefono FROM sucursales WHERE estado='activo' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) { $sucursales = []; }

$productos_por_sucursal = [];
foreach ($sucursales as $sucursal) {
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT p.id, p.nombre, p.precio_base, p.imagen_url, v.talla, v.color, s.cantidad as stock, s.sucursal_id FROM productos p JOIN variantes v ON p.id = v.producto_id LEFT JOIN stock s ON v.id = s.variante_id AND s.sucursal_id = ? WHERE p.estado_sistema = 'activo' AND s.cantidad > 0 ORDER BY p.nombre ASC");
        $stmt->execute([$sucursal['id']]);
        $productos_por_sucursal[$sucursal['id']] = ['sucursal' => $sucursal, 'productos' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) { $productos_por_sucursal[$sucursal['id']] = ['sucursal' => $sucursal, 'productos' => []]; }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>Catálogo | <?=e($nombre_empresa)?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root { --bg-dark: #0f172a; --bg-card: rgba(255,255,255,0.04); --border-light: rgba(255,255,255,0.08); --text-primary: #f8fafc; --text-secondary: #94a3b8; --accent: #3b82f6; --success: #10b981; --warning: #f59e0b; }
        * { margin:0; padding:0; box-sizing:border-box; }
        body { background:linear-gradient(135deg,var(--bg-dark)0%,#1e293b 100%); color:var(--text-primary); font-family:system-ui,sans-serif; min-height:100vh; line-height:1.5; }
        .navbar { background:rgba(15,23,42,0.95); border-bottom:1px solid var(--border-light); padding:0.75rem 0; }
        .navbar-brand { font-size:1.1rem; font-weight:700; }
        .page-header { padding:1.5rem 0 1rem; }
        .page-header h2 { font-size:1.5rem; margin-bottom:0.5rem; }
        .sucursal-section { background:var(--bg-card); border:1px solid var(--border-light); border-radius:12px; margin-bottom:2rem; overflow:hidden; }
        .sucursal-header { padding:1rem; background:rgba(255,255,255,0.02); border-bottom:1px solid var(--border-light); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; }
        .sucursal-header h4 { font-size:1.1rem; margin:0; }
        .sucursal-info { font-size:0.8rem; color:var(--text-secondary); padding:0.75rem 1rem; border-bottom:1px solid var(--border-light); }
        .productos-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:0.75rem; padding:1rem; }
        @media(min-width:576px){.productos-grid{grid-template-columns:repeat(3,1fr);}}
        @media(min-width:768px){.productos-grid{grid-template-columns:repeat(4,1fr);}}
        .producto-card { background:rgba(255,255,255,0.03); border:1px solid var(--border-light); border-radius:10px; overflow:hidden; transition:transform 0.3s; }
        .producto-card:hover { transform:translateY(-3px); border-color:var(--accent); }
        .producto-img { height:160px; overflow:hidden; background:rgba(0,0,0,0.2); position: relative; }
        .producto-img img { width:100%; height:100%; object-fit:cover; }
        .producto-info { padding:0.75rem; }
        .producto-info h5 { font-size:0.9rem; margin-bottom:0.25rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .precio { font-size:1rem; font-weight:700; color:var(--success); margin-bottom:0.5rem; }
        .btn-accion { width:100%; padding:0.5rem; border-radius:8px; font-weight:600; font-size:0.8rem; border:none; background:var(--success); color:#fff; }

        .btn-asistente { position: fixed; bottom: 20px; right: 20px; z-index: 9999; background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); color: #fff; border: none; border-radius: 50px; padding: 14px 24px; font-weight: 600; font-size: 1rem; box-shadow: 0 6px 20px rgba(37,211,102,0.4); cursor: pointer; display: flex; align-items: center; gap: 10px; transition: all 0.3s; text-decoration: none; }
        .btn-asistente:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(37,211,102,0.6); }
        .asistente-modal { display: none; position: fixed; bottom: 90px; right: 20px; width: 380px; max-height: 650px; background: #fff; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.3); z-index: 9998; overflow: hidden; flex-direction: column; }
        .asistente-modal.active { display: flex; animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .asistente-header { background: linear-gradient(135deg, #25D366 0%, #128C7E 100%); color: #fff; padding: 1rem; display: flex; align-items: center; gap: 12px; }
        .asistente-header img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
        .asistente-header h5 { margin: 0; font-size: 1rem; font-weight: 600; flex: 1; }
        .asistente-header .btn-close { filter: brightness(0) invert(1); }
        .asistente-body { flex: 1; padding: 1rem; overflow-y: auto; background: #f8fafc; }
        .chat-message { margin-bottom: 1rem; opacity: 0; animation: fadeIn 0.3s forwards; }
        @keyframes fadeIn { to { opacity: 1; } }
        .chat-bot { display: flex; gap: 10px; }
        .chat-bot .avatar { width: 32px; height: 32px; border-radius: 50%; overflow: hidden; flex-shrink: 0; background: #25D366; display:flex; align-items:center; justify-content:center; color:white; font-size:0.8rem; }
        .chat-bot .bubble { background: #fff; padding: 0.85rem; border-radius: 0 16px 16px 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); font-size: 0.95rem; color: #374151; line-height: 1.5; }
        .chat-bot .bubble strong { color: #059669; }
        .chat-user { display: flex; justify-content: flex-end; }
        .chat-user .bubble { background: #25D366; color: #fff; padding: 0.85rem; border-radius: 16px 0 16px 16px; font-size: 0.95rem; }
        .typing-indicator { display: flex; gap: 4px; padding: 10px; }
        .typing-indicator span { width: 8px; height: 8px; background: #94a3b8; border-radius: 50%; animation: bounce 1.4s infinite ease-in-out both; }
        .typing-indicator span:nth-child(1) { animation-delay: -0.32s; }
        .typing-indicator span:nth-child(2) { animation-delay: -0.16s; }
        @keyframes bounce { 0%, 80%, 100% { transform: scale(0); } 40% { transform: scale(1); } }
        .quick-replies { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .quick-reply { background: #f0fdf4; color: #059669; border: 1px solid #bbf7d0; padding: 0.6rem 1rem; border-radius: 20px; cursor: pointer; transition: 0.2s; font-size: 0.9rem; font-weight: 500; }
        .quick-reply:hover { background: #dcfce7; transform: translateY(-1px); }
        .chat-products-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 10px; }
        .chat-product-item { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; cursor: pointer; transition: all 0.2s; }
        .chat-product-item:hover { border-color: #25D366; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37,211,102,0.15); }
        .chat-product-item img { width: 100%; height: 80px; object-fit: cover; }
        .chat-product-item .product-name { padding: 6px; font-size: 0.75rem; font-weight: 600; text-align: center; }
        .ticket-preview { background: #fff; border: 2px dashed #cbd5e1; padding: 1rem; border-radius: 12px; margin: 10px 0; font-family: system-ui; font-size: 0.9rem; }
        .ticket-preview h4 { text-align: center; margin-bottom: 10px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; color: #0f172a; }
        .chat-input-area { padding: 1rem; border-top: 1px solid #e5e7eb; background: #fff; display: flex; gap: 8px; }
        .chat-input-area input { flex: 1; border-radius: 24px; border: 1px solid #e2e8f0; padding: 0.75rem 1rem; }
        .btn-send { width: 44px; height: 44px; border-radius: 50%; background: #25D366; color: #fff; border: none; }
        .payment-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 1rem; margin: 10px 0; }
        .payment-box .qr-img { width: 150px; display: block; margin: 10px auto; }
        .btn-confirm-payment { display: block; width: 100%; margin-top: 10px; padding: 10px; background: #25D366; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; }
        
        .medidas-selector { background: #1e293b; border-radius: 12px; padding: 15px; margin-top: 10px; color: #fff; }
        .medidas-selector h6 { font-size: 0.9rem; margin-bottom: 10px; color: #94a3b8; display: flex; align-items: center; gap: 5px; }
        .medidas-selector h6 i { color: #3b82f6; }
        .ancho-buttons { display: flex; gap: 8px; margin-bottom: 15px; }
        .ancho-btn { flex: 1; background: #334155; border: 1px solid #475569; color: #cbd5e1; padding: 8px; border-radius: 6px; cursor: pointer; text-align: center; font-weight: 600; transition: all 0.2s; }
        .ancho-btn.active { background: #3b82f6; border-color: #3b82f6; color: #fff; }
        .largo-control { margin-bottom: 15px; }
        .largo-control label { font-size: 0.85rem; color: #cbd5e1; display: block; margin-bottom: 5px; }
        .largo-slider { width: 100%; height: 6px; border-radius: 3px; background: #475569; outline: none; -webkit-appearance: none; }
        .largo-slider::-webkit-slider-thumb { -webkit-appearance: none; appearance: none; width: 20px; height: 20px; border-radius: 50%; background: #3b82f6; cursor: pointer; }
        .largo-slider::-moz-range-thumb { width: 20px; height: 20px; border-radius: 50%; background: #3b82f6; cursor: pointer; border: none; }
        .medidas-confirm-btn { width: 100%; background: #10b981; color: #fff; border: none; padding: 10px; border-radius: 8px; font-weight: bold; cursor: pointer; }
        .medidas-confirm-btn:hover { background: #059669; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="index.php"><i class="bi bi-building me-2"></i><?=e($nombre_empresa)?></a>
        <div class="d-flex align-items-center gap-2">
            <?php if($usuario_id): ?>
                <span class="badge bg-secondary"><?=strtoupper($usuario_rol ?? 'usuario')?></span>
                <a href="clientes/carrito.php" class="btn btn-sm btn-outline-light">Mi Reserva</a>
                <a href="logout.php" class="btn btn-sm btn-outline-light">Salir</a>
            <?php else: ?>
                <a href="admin/login.php" class="btn btn-sm btn-outline-light">Ingresar</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-md-4 pb-5">
    <div class="page-header">
        <h2><i class="bi bi-grid-3x3-gap me-2"></i>Catálogo por Sucursales</h2>
        <p class="text-secondary mb-0">Selecciona productos disponibles para reservar.</p>
    </div>

    <?php foreach($productos_por_sucursal as $sucursal_id => $data): ?>
        <?php $sucursal=$data['sucursal']; $productos=$data['productos']; ?>
        <div class="sucursal-section mb-4">
            <div class="sucursal-header">
                <h4><i class="bi bi-geo-alt-fill text-primary me-2"></i><?=e($sucursal['nombre'])?></h4>
            </div>
            <div class="sucursal-info">
                <i class="bi bi-house-door me-1"></i><?=e($sucursal['direccion']??'Sin dirección')?>
                <?php if(!empty($sucursal['telefono'])):?><span class="ms-3"><i class="bi bi-telephone me-1"></i><?=e($sucursal['telefono'])?></span><?php endif;?>
            </div>
            <div class="card-body p-0">
                <div class="productos-grid">
                    <?php foreach($productos as $prod): ?>
                    <div class="producto-card">
                        <div class="producto-img">
                            <?php if(!empty($prod['imagen_url'])): ?><img src="<?=e($prod['imagen_url'])?>" alt="<?=e($prod['nombre'])?>"><?php endif; ?>
                        </div>
                        <div class="producto-info">
                            <h5><?=e($prod['nombre'])?></h5>
                            <div class="precio">Bs. <?=number_format((float)($prod['precio_base']??0),2)?></div>
                            <a href="clientes/carrito.php?add=<?=$prod['id']?>" class="btn btn-accion">Reservar</a>
                        </div>
                    </div>
                    <?php endforeach;?>
                </div>
            </div>
        </div>
    <?php endforeach;?>
</div>

<button class="btn-asistente" onclick="toggleAsistente()">
    <i class="bi bi-chat-heart-fill"></i> ¡Hola! ¿Te ayudo?
</button>

<div class="asistente-modal" id="asistenteModal">
    <div class="asistente-header">
        <?php if(!empty($logo_url)): ?> <img src="<?=e($logo_url)?>" alt="Logo"> <?php else: ?> <div style="width:40px;height:40px;border-radius:50%;background:#fff;color:#25D366;display:flex;align-items:center;justify-content:center;font-weight:bold;">J</div> <?php endif; ?>
        <h5>Asistente <?=e($nombre_empresa)?></h5>
        <button type="button" class="btn-close" onclick="toggleAsistente()"></button>
    </div>
    <div class="asistente-body" id="chatBody"></div>
    <div class="chat-input-area">
        <input type="text" id="chatInput" placeholder="Escribe tu mensaje..." onkeypress="if(event.key==='Enter') sendMessage()">
        <button class="btn-send" onclick="sendMessage()"><i class="bi bi-send"></i></button>
    </div>
</div>

<script>
const whatsappNumero = '<?=e($whatsapp_numero)?>';
const nombreEmpresa = '<?=e($nombre_empresa)?>';
const qrImage = '<?=e($qr_image)?>';
const bancoNombre = '<?=e($banco_nombre)?>';
const bancoCuenta = '<?=e($banco_cuenta)?>';
const bancoTitular = '<?=e($banco_titular)?>';
const productos = <?= json_encode($productos_asistente) ?>;
const sucursalesNombres = <?= json_encode(array_map(fn($s) => $s['nombre'], $sucursales)) ?>;

let conversation = {
    step: 'welcome',
    branch: '',
    data: { 
        producto: '', precio: 0, color: '', detalles_personalizacion: '', sucursal: '',
        cantidad: 0, fecha: '', cliente: '', telefono: '', total: 0,
        cliente_email: '<?= $usuario_id ? ($_SESSION['user_email'] ?? '') : '' ?>',
        material: '', is_telar: false, has_embroidery: false,
        medidas_ancho: 60, medidas_largo: 150, medidas: '60x150 cm'
    }
};

function toggleAsistente() {
    document.getElementById('asistenteModal').classList.toggle('active');
    if(document.getElementById('chatBody').innerHTML.trim() === '') {
        addBotMessage(`¡Hola! Soy el asistente de <strong>${nombreEmpresa}</strong>. ¿Qué te gustaría hacer hoy?`);
        showQuickReplies(['🛍️ Hacer una reserva', '📦 Consultar mi pedido', '🎨 Pedido personalizado']);
    }
}

function showTyping() {
    const body = document.getElementById('chatBody');
    const typing = document.createElement('div');
    typing.className = 'chat-message chat-bot';
    typing.id = 'typingIndicator';
    typing.innerHTML = `<div class="avatar">J</div><div class="bubble"><div class="typing-indicator"><span></span><span></span><span></span></div></div>`;
    body.appendChild(typing);
    body.scrollTop = body.scrollHeight;
}
function hideTyping() { const t = document.getElementById('typingIndicator'); if(t) t.remove(); }

function addBotMessage(html, delay = 600) {
    showTyping();
    setTimeout(() => {
        hideTyping();
        const body = document.getElementById('chatBody');
        body.innerHTML += `<div class="chat-message chat-bot"><div class="avatar">J</div><div class="bubble">${html}</div></div>`;
        body.scrollTop = body.scrollHeight;
    }, delay);
}

function addUserMessage(text) {
    const body = document.getElementById('chatBody');
    body.innerHTML += `<div class="chat-message chat-user"><div class="bubble">${text}</div></div>`;
    body.scrollTop = body.scrollHeight;
}

function showQuickReplies(options) {
    const body = document.getElementById('chatBody');
    let html = '<div class="quick-replies">';
    options.forEach(opt => { html += `<button class="quick-reply" onclick="handleQuickReply('${opt.replace(/'/g, "\\'")}')">${opt}</button>`; });
    html += '</div>';
    body.innerHTML += html;
    body.scrollTop = body.scrollHeight;
}

function showProductOptions() {
    const body = document.getElementById('chatBody');
    let html = '<div class="chat-products-grid">';
    productos.forEach(p => {
        let imgSrc = p.imagen_url ? (p.imagen_url.includes('http') ? p.imagen_url : p.imagen_url) : '';
        const safeName = p.nombre.replace(/'/g, "\\'");
        html += `<div class="chat-product-item" onclick="selectProduct('${safeName}', ${p.precio_base || 0}, '${imgSrc}')">
            ${imgSrc ? `<img src="${imgSrc}">` : '<div style="height:80px;background:#f0f2f5;"></div>'}
            <div class="product-name">${p.nombre}</div>
        </div>`;
    });
    html += '</div>';
    body.innerHTML += html;
    body.scrollTop = body.scrollHeight;
}

function selectProduct(name, price, imgSrc) {
    addUserMessage(name);
    document.querySelectorAll('.chat-products-grid').forEach(el => el.remove());
    conversation.data.producto = name;
    conversation.data.precio = parseFloat(price) || 0;
    
    if (conversation.branch === 'catalog_personalizado') {
        conversation.step = 'personalizar_detalles';
        addBotMessage(`¡Excelente base! Ahora cuéntame, ¿qué detalles personalizados te gustaría agregarle?<br>(Nombres, fechas, símbolos, textos, etc.)`);
    } else {
        conversation.step = 'color';
        addBotMessage(`¡Excelente elección! Ahora, ¿de qué <strong>color</strong> te gustaría?<br><br>Elige una opción:`);
        showQuickReplies(['Natural', 'Rojo', 'Avellano']);
    }
}

function sendMessage() {
    const input = document.getElementById('chatInput');
    const text = input.value.trim();
    if(!text) return;
    addUserMessage(text);
    input.value = '';
    processInput(text);
}

function handleQuickReply(text) {
    addUserMessage(text);
    document.querySelectorAll('.quick-replies').forEach(el => el.remove());
    processInput(text);
}

function detectarIntencion(text) {
    const lower = text.toLowerCase().trim();
    if (lower.includes('personalizado') || lower.includes('personal') || lower.includes('diseño')) return 'personalizado';
    if (lower.includes('reservar') || lower.includes('reserva') || lower.includes('quiero')) return 'reservar';
    if (lower.includes('consultar') || lower.includes('estado') || lower.includes('mi pedido')) return 'consultar_pedido';
    return 'desconocido';
}

function mostrarSelectorMedidas() {
    const body = document.getElementById('chatBody');
    const html = `
        <div class="chat-message chat-bot">
            <div class="avatar">J</div>
            <div class="bubble">
                <strong>¡Genial! Ahora definamos las medidas:</strong>
                <div class="medidas-selector">
                    <h6><i class="bi bi-rulers"></i> Medidas (Ancho x Largo)</h6>
                    <div class="ancho-buttons">
                        <div class="ancho-btn" onclick="setAncho(50, this)">50</div>
                        <div class="ancho-btn active" onclick="setAncho(60, this)">60</div>
                        <div class="ancho-btn" onclick="setAncho(70, this)">70</div>
                    </div>
                    <div class="largo-control">
                        <label>Largo: <span id="largoValor">150</span> cm</label>
                        <input type="range" class="largo-slider" min="100" max="250" value="150" step="10" oninput="updateLargo(this.value)">
                    </div>
                    <button class="medidas-confirm-btn" onclick="confirmarMedidas()">✅ Confirmar Medidas</button>
                </div>
            </div>
        </div>
    `;
    body.innerHTML += html;
    body.scrollTop = body.scrollHeight;
    window.tempAncho = 60;
    window.tempLargo = 150;
}

window.setAncho = function(val, el) {
    window.tempAncho = val;
    document.querySelectorAll('.ancho-btn').forEach(btn => btn.classList.remove('active'));
    el.classList.add('active');
};

window.updateLargo = function(val) {
    window.tempLargo = val;
    document.getElementById('largoValor').innerText = val;
};

window.confirmarMedidas = function() {
    conversation.data.medidas_ancho = window.tempAncho;
    conversation.data.medidas_largo = window.tempLargo;
    conversation.data.medidas = `${window.tempAncho}x${window.tempLargo} cm`;
    addUserMessage(`Medidas: ${conversation.data.medidas}`);
    conversation.step = 'cantidad';
    addBotMessage(`¡Perfecto! Medidas registradas: <strong>${conversation.data.medidas}</strong>.<br><br>¿Cuántas unidades necesitas?`);
};

function processInput(text) {
    const intencion = detectarIntencion(text);
    const lower = text.toLowerCase();

    if(conversation.step === 'awaiting_payment_confirmation') {
        if (lower.includes('confirm') || lower.includes('pago') || lower.includes('listo') || lower.includes('ya')) {
             confirmarPago();
        } else {
             addBotMessage("Para continuar, escribe 'confirmado' o pulsa el botón verde.");
        }
        return;
    }

    if(conversation.step === 'payment_method_selection') {
        if (lower.includes('transf') || lower.includes('banco') || lower.includes('cuenta')) {
            mostrarDetallesTransferencia();
            return;
        } else if (lower.includes('qr') || lower.includes('codigo') || lower.includes('imagen')) {
            mostrarDetallesQR();
            return;
        } else {
            addBotMessage("Por favor selecciona una opción válida.");
            let opts = ['Transferencia Bancaria'];
            if (qrImage && qrImage.trim() !== '') opts.push('Código QR');
            showQuickReplies(opts);
            return;
        }
    }

    if(conversation.step === 'welcome') {
        if(intencion === 'reservar') { 
            conversation.step = 'producto'; 
            addBotMessage("¡Perfecto! ¿Qué producto te gustaría reservar?"); 
            showQuickReplies(productos.map(p => p.nombre)); 
        }
        else if(intencion === 'consultar_pedido') { 
            addBotMessage("¡Claro! Escribe el código de tu pedido."); 
            conversation.step = 'status'; 
        }
        else if(intencion === 'personalizado') { 
            conversation.step = 'tipo_personalizado';
            addBotMessage("¡Excelente! ¿Cómo prefieres empezar?<br>• Personalizar un producto del catálogo<br>• Crear un diseño 100% desde cero");
            showQuickReplies(['🎨 Personalizar del catálogo', '✨ Diseño 100% personalizado']);
        }
        else { 
            addBotMessage("¿En qué te puedo ayudar?"); 
            showQuickReplies(['🛍️ Hacer una reserva', '📦 Consultar mi pedido', '🎨 Pedido personalizado']); 
        }
    }
    else if(conversation.step === 'tipo_personalizado') {
        if(lower.includes('catálogo') || lower.includes('catalogo')) {
            conversation.branch = 'catalog_personalizado';
            conversation.step = 'seleccion_producto_cat';
            addBotMessage("Perfecto, elige el producto base:");
            showProductOptions();
        } else {
            conversation.branch = 'custom_desde_cero';
            conversation.step = 'custom_type';
            addBotMessage("¡Genial! ¿Qué tipo de pieza tienes en mente?");
            showQuickReplies(['Telar', 'Sauta']);
        }
    }
    else if(conversation.step === 'seleccion_producto_cat') {
        const found = productos.find(p => p.nombre.toLowerCase().includes(lower));
        if(found) {
            conversation.data.producto = found.nombre;
            conversation.data.precio = parseFloat(found.precio_base) || 0;
            conversation.step = 'personalizar_detalles';
            addBotMessage(`¡Excelente base! Ahora, ¿qué detalles personalizados quieres agregar?`);
        } else { addBotMessage("No encontré ese producto."); showProductOptions(); }
    }
    else if(conversation.step === 'personalizar_detalles') {
        conversation.data.detalles_personalizacion = text;
        conversation.data.precio += 500;
        conversation.step = 'personalizar_color';
        addBotMessage("Perfecto. ¿De qué color base prefieres la pieza?");
        showQuickReplies(['Natural', 'Rojo', 'Avellano']);
    }
    else if(conversation.step === 'personalizar_color') {
        conversation.data.color = text;
        conversation.step = 'personalizar_medidas';
        addBotMessage(`¡${text} es hermoso! Ahora elige las medidas:`);
        mostrarSelectorMedidas();
    }
    else if(conversation.step === 'personalizar_medidas') { return; }
    else if(conversation.step === 'color') {
        conversation.data.color = text;
        conversation.step = 'producto_medidas';
        addBotMessage(`¡${text} es hermoso! Ahora elige las medidas:`);
        mostrarSelectorMedidas();
    }
    else if(conversation.step === 'producto_medidas') { return; }
    else if(conversation.step === 'custom_type') {
        conversation.data.producto = text; 
        conversation.data.precio = 0; 
        if(lower.includes('telar')) {
            conversation.data.is_telar = true;
            conversation.data.precio += 1000; 
        } else {
            conversation.data.is_telar = false;
        }
        conversation.step = 'custom_material';
        addBotMessage(`¡Entendido! ¿De qué material te gustaría que sea?`);
        showQuickReplies(['Vicuña', 'Guanaco', 'Alpaca']);
    }
    else if(conversation.step === 'custom_material') {
        if(lower.includes('vicuña')) { conversation.data.material = 'Vicuña'; conversation.data.precio += 23000; }
        else if(lower.includes('guanaco')) { conversation.data.material = 'Guanaco'; conversation.data.precio += 5500; }
        else if(lower.includes('alpaca')) { conversation.data.material = 'Alpaca'; conversation.data.precio += 3200; }
        else { addBotMessage("Por favor selecciona un material válido."); showQuickReplies(['Vicuña', 'Guanaco', 'Alpaca']); return; }
        conversation.step = 'custom_has_embroidery';
        addBotMessage("¿Llevará <strong>bordado</strong> o detalles especiales? (+500 Bs)");
        showQuickReplies(['Sí, con bordado', 'No, sin bordado']);
    }
    else if(conversation.step === 'custom_has_embroidery') {
        conversation.data.has_embroidery = lower.includes('sí') || lower.includes('bordado');
        if (conversation.data.has_embroidery) conversation.data.precio += 500;
        conversation.step = 'custom_colores';
        addBotMessage(`¡Perfecto! ¿Qué colores predominantes quieres?`);
        let colorOptions = ['Natural', 'Rojo', 'Avellano', 'Negro', 'Café'];
        if (conversation.data.is_telar) colorOptions.push('Ajedrez');
        showQuickReplies(colorOptions);
    }
    else if(conversation.step === 'custom_colores') {
        conversation.data.color = text;
        conversation.step = 'custom_detalles';
        addBotMessage("¡Me encanta! ✨ Descríbeme los detalles específicos:");
    }
    else if(conversation.step === 'custom_detalles') {
        conversation.data.detalles_personalizacion = text;
        conversation.step = 'custom_medidas';
        addBotMessage("¡Quedará hermosa! Ahora elige las medidas:");
        mostrarSelectorMedidas();
    }
    else if(conversation.step === 'custom_medidas') { return; }
    else if(conversation.step === 'cantidad') {
        const qty = parseInt(text);
        if(!isNaN(qty) && qty > 0) {
            conversation.data.cantidad = qty;
            conversation.data.total = conversation.data.precio * qty;
            conversation.step = 'sucursal_selection';
            addBotMessage("¡Genial! ¿En qué sucursal recogerás el pedido?");
            showQuickReplies(sucursalesNombres);
        } else { addBotMessage("Ingresa una cantidad válida."); }
    }
    else if(conversation.step === 'sucursal_selection') {
        const sucursalElegida = sucursalesNombres.find(s => s.toLowerCase() === lower);
        if(sucursalElegida) {
            conversation.data.sucursal = sucursalElegida;
            conversation.step = 'fecha';
            addBotMessage(`¡Perfecto! Prepararemos en <strong>${sucursalElegida}</strong>.<br><br>Fecha de entrega (mínimo 30 días):`);
        } else { showQuickReplies(sucursalesNombres); }
    }
    else if(conversation.step === 'fecha') {
        let d = new Date(text);
        if(isNaN(d.getTime())) {
             let parts = text.split(/[\/\-]/);
             if(parts.length === 3) d = new Date(parts[2], parts[1]-1, parts[0]);
        }
        if(!isNaN(d.getTime())) {
            conversation.data.fecha = text;
            conversation.step = 'cliente_nombre';
            addBotMessage("¡Fecha perfecta! ✅ <strong>Tu nombre completo:</strong>");
        } else { addBotMessage("Usa formato DD/MM/YYYY."); }
    }
    else if(conversation.step === 'cliente_nombre') {
        conversation.data.cliente = text;
        conversation.step = 'cliente_telefono';
        addBotMessage("¡Gracias! <strong>Tu número de WhatsApp:</strong>");
    }
    else if(conversation.step === 'cliente_telefono') {
        conversation.data.telefono = text;
        conversation.step = 'review';
        mostrarPagoReserva();
    }
    else if(conversation.step === 'status') {
        addBotMessage(`Buscando <strong>${text}</strong>... ⏳`);
        fetch(`?action=check_status&code=${encodeURIComponent(text)}`)
            .then(res => res.json()).then(data => {
                if(data.success) addBotMessage(`📦 Pedido #${data.data.tracking_code}<br>Estado: ${data.data.estado}`);
                else addBotMessage(`No encontré ese código.`);
                resetConversation();
            });
    }
}

function mostrarPagoReserva() {
    const adelanto = (conversation.data.total * 0.20).toFixed(2);
    let detallesHtml = '';
    if(conversation.branch === 'catalog_personalizado') {
        detallesHtml = `<p><strong>🧶 Producto:</strong> ${conversation.data.producto}</p>
                        <p><strong>🎨 Color:</strong> ${conversation.data.color}</p>
                        <p><strong>📏 Medidas:</strong> ${conversation.data.medidas}</p>
                        <p><strong>✨ Personalización:</strong> ${conversation.data.detalles_personalizacion}</p>`;
    } else if(conversation.branch === 'custom_desde_cero') {
        let extras = '';
        if(conversation.data.is_telar) extras += '<br><strong>🧵 Tipo:</strong> Telar (+1.000 Bs)';
        if(conversation.data.has_embroidery) extras += '<br><strong>🧶 Bordado:</strong> Sí (+500 Bs)';
        detallesHtml = `<p><strong>🦙 Material:</strong> ${conversation.data.material}</p>
                        <p><strong>🌈 Colores:</strong> ${conversation.data.color}</p>
                        <p><strong>📏 Medidas:</strong> ${conversation.data.medidas}</p>
                        <p><strong>✨ Diseño:</strong> ${conversation.data.detalles_personalizacion}</p>
                        <p><strong>💰 Precio:</strong> Bs. ${conversation.data.precio.toLocaleString()}${extras}</p>`;
    } else {
        detallesHtml = `<p><strong>🧶 Producto:</strong> ${conversation.data.producto}</p>
                        <p><strong>🎨 Color:</strong> ${conversation.data.color}</p>
                        <p><strong>📏 Medidas:</strong> ${conversation.data.medidas}</p>`;
    }

    addBotMessage(`¡Casi listo! Resumen:<br><div class="ticket-preview"><h4>🧾 RESUMEN</h4>${detallesHtml}<p><strong>📍 Sucursal:</strong> ${conversation.data.sucursal}</p><p><strong>📅 Entrega:</strong> ${conversation.data.fecha}</p><hr style="border-style:dashed;margin:8px 0;"><p><strong>💰 Total:</strong> Bs. ${conversation.data.total.toLocaleString()}</p><p><strong>💵 Adelanto (20%):</strong> <span style="color:#d9534f;font-weight:bold;">Bs. ${adelanto}</span></p></div>`);
    addBotMessage(`¿Cómo prefieres pagar el adelanto?`);
    conversation.step = 'payment_method_selection';
    let options = ['Transferencia Bancaria'];
    if (qrImage && qrImage.trim() !== '') options.push('Código QR');
    showQuickReplies(options);
}

function mostrarDetallesTransferencia() {
    showTyping();
    setTimeout(() => {
        hideTyping();
        const body = document.getElementById('chatBody');
        const adelanto = (conversation.data.total * 0.20).toFixed(2);
        let html = `Perfecto. Aquí tienes los datos para la transferencia:<br>
                    <div class="payment-box">
                        <h5><i class="bi bi-bank me-2"></i>Datos para Transferencia</h5>
                        <p><strong>Banco:</strong> ${bancoNombre}</p>
                        <p><strong>Cuenta N°:</strong> ${bancoCuenta}</p>
                        <p><strong>Titular:</strong> ${bancoTitular}</p>
                        <p><strong>Monto a transferir:</strong> <strong style="color:#d9534f">Bs. ${adelanto}</strong></p>
                    </div>
                    <p style="margin-top:10px;">Una vez realizado, pulsa el botón para confirmar:</p>
                    <button class="btn-confirm-payment" onclick="confirmarPago()">🟢 Simular Confirmación de Pago</button>`;
        body.innerHTML += `<div class="chat-message chat-bot"><div class="avatar">J</div><div class="bubble">${html}</div></div>`;
        body.scrollTop = body.scrollHeight;
        conversation.step = 'awaiting_payment_confirmation';
    }, 600);
}

function mostrarDetallesQR() {
    showTyping();
    setTimeout(() => {
        hideTyping();
        const body = document.getElementById('chatBody');
        if (qrImage && qrImage.trim() !== '') {
            const adelanto = (conversation.data.total * 0.20).toFixed(2);
            let html = `Perfecto. Escanea el siguiente código QR para pagar el adelanto:<br>
                        <div class="payment-box">
                            <h5><i class="bi bi-qr-code me-2"></i>Escanea para Pagar</h5>
                            <p style="text-align:center;margin-top:10px;"><img src="${qrImage}" class="qr-img" alt="QR Code"></p>
                            <p style="text-align:center;margin-top:10px;"><strong>Monto:</strong> <span style="color:#d9534f">Bs. ${adelanto}</span></p>
                        </div>
                        <p style="margin-top:10px;">Una vez escaneado, pulsa el botón para confirmar:</p>
                        <button class="btn-confirm-payment" onclick="confirmarPago()">🟢 Simular Confirmación de Pago</button>`;
            body.innerHTML += `<div class="chat-message chat-bot"><div class="avatar">J</div><div class="bubble">${html}</div></div>`;
        } else {
            body.innerHTML += `<div class="chat-message chat-bot"><div class="avatar">J</div><div class="bubble">Lo sentimos, no hay código QR configurado. Por favor usa transferencia.</div></div>`;
            mostrarDetallesTransferencia();
            return;
        }
        body.scrollTop = body.scrollHeight;
        conversation.step = 'awaiting_payment_confirmation';
    }, 600);
}

function confirmarPago() {
    addBotMessage("Procesando... ⏳");
    const pedidoData = {
        action: 'crear_pedido_chat',
        producto: conversation.data.producto,
        total: conversation.data.total,
        cantidad: conversation.data.cantidad,
        fecha: conversation.data.fecha,
        cliente: conversation.data.cliente,
        telefono: conversation.data.telefono,
        sucursal: conversation.data.sucursal,
        detalles_personalizacion: conversation.data.detalles_personalizacion || '',
        color: conversation.data.color || '',
        material: conversation.data.material || '',
        medidas_ancho: conversation.data.medidas_ancho || 60,
        medidas_largo: conversation.data.medidas_largo || 150,
        branch: conversation.branch || '',
        cliente_email: conversation.data.cliente_email || ''
    };

    fetch('catalogo.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(pedidoData) })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            addBotMessage("¡Pago verificado! ✅ Aquí tu ticket:");
            const adelanto = (conversation.data.total * 0.20).toFixed(2);
            addBotMessage(`<div class="ticket-preview"><h4>🧾 TICKET</h4><p><strong>Código:</strong> ${data.tracking_code}</p><p><strong>👤 Cliente:</strong> ${conversation.data.cliente}</p><p><strong>📏 Medidas:</strong> ${conversation.data.medidas}</p><p><strong>💰 Total:</strong> Bs. ${conversation.data.total.toLocaleString()}</p><p><strong>✅ Pagado:</strong> Bs. ${adelanto}</p><p><strong>⏳ Saldo:</strong> Bs. ${(conversation.data.total - parseFloat(adelanto)).toLocaleString()}</p></div>`);
            addBotMessage("¡Muchas gracias por tu compra! 🎉 Tu pedido ha sido registrado exitosamente. Nos pondremos en contacto contigo pronto. 💚");
            setTimeout(() => resetConversation(), 5000);
        } else {
            addBotMessage(`❌ Error: ${data.error}`);
        }
    })
    .catch(() => addBotMessage("❌ Error de conexión."));
}

function resetConversation() {
    conversation = { step: 'welcome', branch: '', data: { producto: '', precio: 0, color: '', detalles_personalizacion: '', sucursal: '', cantidad: 0, fecha: '', cliente: '', telefono: '', total: 0, cliente_email: conversation.data.cliente_email, material: '', is_telar: false, has_embroidery: false, medidas_ancho: 60, medidas_largo: 150, medidas: '60x150 cm' } };
    document.getElementById('chatBody').innerHTML = '';
    addBotMessage("¡Listo! ¿En qué más puedo ayudarte?");
    showQuickReplies(['🛍️ Hacer una reserva', '📦 Consultar mi pedido', '🎨 Pedido personalizado']);
}
</script>
</body>
</html>