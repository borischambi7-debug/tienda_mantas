<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireRole(['cliente']);

$pedido_id = (int)($_GET['id'] ?? 0);
$usuario_id = $_SESSION['user_id'];

try {
    // ✅ JOIN corregido: variante_id -> variantes -> productos
    $stmt = $pdo->prepare("
        SELECT p.*, s.nombre as sucursal_nombre, 
               GROUP_CONCAT(CONCAT(pd.cantidad, 'x ', pr.nombre, ' (', COALESCE(v.color,''), ' ', COALESCE(v.talla,''), ')') SEPARATOR '<br>') as items_resumen
        FROM pedidos p
        LEFT JOIN sucursales s ON p.sucursal_recogida_id = s.id
        LEFT JOIN pedido_detalles pd ON p.id = pd.pedido_id
        LEFT JOIN variantes v ON pd.variante_id = v.id
        LEFT JOIN productos pr ON v.producto_id = pr.id
        WHERE p.id = ? AND p.cliente_id = ?
        GROUP BY p.id
    ");
    $stmt->execute([$pedido_id, $usuario_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pedido) throw new Exception("Reserva no encontrada");
    
    // ✅ CARGAR CONFIGURACIÓN DE PAGO
    $config = [];
    try {
        $s = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN 
            ('nombre_empresa','telefono_empresa','whatsapp_url','banco_nombre','banco_numero_cuenta','banco_titular','qr_pago_url','logo_url')");
        while ($r = $s->fetch(PDO::FETCH_ASSOC)) $config[$r['clave']] = $r['valor'];
    } catch (Exception $e) {}
    
    $nombre        = $config['nombre_empresa'] ?? 'JHUNTITU';
    $telefono      = $config['telefono_empresa'] ?? '';
    $whatsapp      = preg_replace('/[^0-9]/', '', $config['whatsapp_url'] ?? $telefono ?? '');
    $banco_nombre  = $config['banco_nombre'] ?? 'Banco Unión';
    $banco_cuenta  = $config['banco_numero_cuenta'] ?? '';
    $banco_titular = $config['banco_titular'] ?? $nombre;
    $qr_pago_url   = $config['qr_pago_url'] ?? '';
    $logo_url      = $config['logo_url'] ?? '';
    
    // ✅✅ CRÍTICO: Castear TODAS las variables monetarias a float
    $total_pedido = (float)($pedido['total'] ?? 0);
    $adelanto     = $total_pedido * 0.20;
    $saldo        = $total_pedido - $adelanto;
    
    $metodo_pago = $_SESSION['reserva_metodo_pago'] ?? 'transferencia';
    
    // QR del tracking (para escanear en caja)
    $qr_ticket = 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=' . urlencode((string)($pedido['tracking_code'] ?? ''));
    $tiene_qr_pago = !empty($qr_pago_url) && file_exists(__DIR__ . '/../' . $qr_pago_url);

} catch (Exception $e) {
    header('Location: mis-pedidos.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket de Reserva | <?= e($nombre) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Segoe UI', system-ui, sans-serif; color: #0f172a; }
        .ticket-card {
            max-width: 480px; margin: 2rem auto; background: #fff; padding: 2rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08); border-radius: 12px;
            border-top: 6px solid #3b82f6;
        }
        .header { text-align: center; margin-bottom: 1.5rem; border-bottom: 2px dashed #cbd5e1; padding-bottom: 1.25rem; }
        .header img { max-width: 70px; margin-bottom: 0.5rem; }
        .header h3 { margin: 0; font-weight: 800; color: #0f172a; font-size: 1.4rem; }
        .header .sub { color: #64748b; font-size: 0.85rem; margin: 4px 0 0; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.9rem; }
        .info-row span:first-child { color: #64748b; }
        .items-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.9rem; font-size: 0.85rem; margin: 1rem 0; }
        .total-box { background: #0f172a; color: #fff; padding: 1.1rem; border-radius: 10px; margin: 1.25rem 0; text-align: center; }
        .total-box .big { font-size: 1.6rem; font-weight: 800; }
        .total-box hr { border-color: rgba(255,255,255,0.2); }
        .qr-area { text-align: center; margin: 1.25rem 0; }
        .qr-area img { width: 140px; height: 140px; border-radius: 8px; border: 1px solid #e2e8f0; }
        .code-mono { font-family: monospace; font-size: 1.15rem; letter-spacing: 2px; font-weight: 700; margin-top: 0.5rem; }
        .pago-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 1.1rem; margin: 1.25rem 0; }
        .pago-box h6 { color: #059669; font-weight: 700; font-size: 0.95rem; margin-bottom: 0.75rem; }
        .pago-row { display: flex; justify-content: space-between; font-size: 0.85rem; padding: 4px 0; }
        .pago-row .lbl { color: #64748b; }
        .pago-row .val { font-weight: 600; }
        .pago-row .val.copy { cursor: pointer; color: #2563eb; text-decoration: underline dotted; }
        .pago-qr-img { max-width: 150px; background: #fff; padding: 6px; border-radius: 8px; border: 1px solid #e2e8f0; margin: 0.5rem auto; display: block; }
        .metodo-badge { display: inline-block; background: #dbeafe; color: #1d4ed8; font-size: 0.75rem; font-weight: 700; padding: 3px 12px; border-radius: 20px; }
        .footer { text-align: center; font-size: 0.75rem; color: #64748b; margin-top: 1.5rem; border-top: 1px solid #e2e8f0; padding-top: 1rem; }
        .btn-ticket { border-radius: 8px; font-weight: 600; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .ticket-card { box-shadow: none; margin: 0; border: none; border-radius: 0; max-width: 100%; }
            .total-box { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="text-center mb-3 no-print">
        <a href="mis-pedidos.php" class="btn btn-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver a Mis Pedidos</a>
    </div>

    <div class="ticket-card" id="printableArea">
        <!-- Header -->
        <div class="header">
            <?php if (!empty($logo_url) && file_exists(__DIR__ . '/../' . $logo_url)): ?>
                <img src="../<?= e($logo_url) ?>" alt="Logo">
            <?php endif; ?>
            <h3><?= e($nombre) ?></h3>
            <p class="sub">Comprobante de Reserva</p>
            <?php if (!empty($telefono)): ?><p class="sub"><i class="bi bi-telephone me-1"></i><?= e($telefono) ?></p><?php endif; ?>
        </div>

        <!-- Info -->
        <div class="info-row">
            <span><strong>N° Reserva:</strong></span>
            <span class="text-primary fw-bold"><?= e($pedido['tracking_code']) ?></span>
        </div>
        <div class="info-row">
            <span><strong>Fecha:</strong></span>
            <span><?= date('d/m/Y', strtotime((string)$pedido['fecha'])) ?></span>
        </div>
        <div class="info-row">
            <span><strong>Recoger en:</strong></span>
            <span><?= e($pedido['sucursal_nombre'] ?? 'Sucursal Principal') ?></span>
        </div>
        <div class="info-row">
            <span><strong>Método elegido:</strong></span>
            <span class="metodo-badge"><?= strtoupper(e($metodo_pago)) ?></span>
        </div>

        <!-- Productos -->
        <div class="items-box">
            <strong>📦 Productos:</strong><br>
            <?= $pedido['items_resumen'] ?? '<em>Sin detalle de productos</em>' ?>
        </div>

        <!-- Totales (✅ con casts a float) -->
        <div class="total-box">
            <div class="small text-uppercase mb-1">Total a Pagar</div>
            <div class="big">Bs. <?= number_format($total_pedido, 2) ?></div>
            <hr class="my-2">
            <div class="d-flex justify-content-between small">
                <span>Adelanto (20%):</span>
                <span class="text-warning fw-bold">Bs. <?= number_format($adelanto, 2) ?></span>
            </div>
            <div class="d-flex justify-content-between small">
                <span>Saldo en tienda:</span>
                <span class="text-success fw-bold">Bs. <?= number_format($saldo, 2) ?></span>
            </div>
        </div>

        <!-- Cómo pagar el adelanto -->
        <div class="pago-box">
            <h6><i class="bi bi-credit-card me-1"></i> Cómo pagar tu adelanto: Bs. <?= number_format($adelanto, 2) ?></h6>
            
            <?php if ($metodo_pago === 'qr' && $tiene_qr_pago): ?>
                <div class="text-center">
                    <img src="../<?= e($qr_pago_url) ?>" class="pago-qr-img" alt="QR de Pago">
                    <p class="small mb-0">Escanea con tu app bancaria</p>
                </div>
            <?php endif; ?>
            
            <div class="pago-row"><span class="lbl">Banco:</span><span class="val"><?= e($banco_nombre) ?></span></div>
            <div class="pago-row">
                <span class="lbl">N° Cuenta:</span>
                <span class="val copy" onclick="copiarCuenta('<?= e($banco_cuenta) ?>')" title="Click para copiar">
                    <?= e($banco_cuenta ?: 'Consultar en tienda') ?> <i class="bi bi-clipboard"></i>
                </span>
            </div>
            <div class="pago-row"><span class="lbl">Titular:</span><span class="val"><?= e($banco_titular) ?></span></div>
            <p class="small text-muted mb-0 mt-2"><i class="bi bi-info-circle me-1"></i>Envía tu comprobante por WhatsApp para confirmar la reserva.</p>
        </div>

        <!-- QR del ticket -->
        <div class="qr-area">
            <p class="small text-muted mb-2">Muestra este código en caja</p>
            <img src="<?= e($qr_ticket) ?>" alt="QR Ticket">
            <div class="code-mono"><?= e($pedido['tracking_code']) ?></div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p class="mb-1">Estado: <span class="badge bg-warning text-dark">⏳ Pendiente de Pago</span></p>
            <p class="mb-0">Gracias por preferirnos. Presenta este ticket al recoger tu pedido.</p>
        </div>
    </div>

    <!-- Acciones -->
    <div class="text-center mt-4 mb-5 no-print">
        <button onclick="window.print()" class="btn btn-primary btn-lg px-4 shadow btn-ticket me-2">
            <i class="bi bi-printer me-2"></i> Imprimir / PDF
        </button>
        <?php if (!empty($whatsapp)): ?>
        <a href="https://wa.me/<?= e($whatsapp) ?>?text=<?= rawurlencode("Hola, realicé la reserva " . $pedido['tracking_code'] . " por Bs. " . number_format($adelanto, 2) . " de adelanto. Adjunto mi comprobante de pago.") ?>" 
           target="_blank" class="btn btn-success btn-lg px-4 shadow btn-ticket">
            <i class="bi bi-whatsapp me-2"></i> Enviar Comprobante
        </a>
        <?php endif; ?>
        <p class="text-muted mt-2 small">Para guardar como PDF: en la vista de impresión selecciona "Guardar como PDF".</p>
    </div>
</div>

<script>
function copiarCuenta(t) {
    if (!t || t.includes('Consultar')) return;
    navigator.clipboard.writeText(t).then(() => {
        alert('✅ Número de cuenta copiado');
    });
}
</script>
</body>
</html>