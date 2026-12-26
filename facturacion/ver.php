<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// ✅ Recibir ID del pedido
$ticket_id = (int)($_GET['id'] ?? 0);
if (!$ticket_id) die("Ticket no válido.");

// 📊 Obtener datos del pedido con filtro de sucursal activa
$stmt = $pdo->prepare("
    SELECT p.id, p.fecha, p.total, p.estado, p.notas, p.tipo_pedido, p.descripcion_personalizado, p.tracking_code, p.adelanto,
           u.email as cliente_email, s.nombre as sucursal_nombre, s.direccion_completa as sucursal_dir
    FROM pedidos p
    LEFT JOIN usuarios u ON p.cliente_id = u.id
    LEFT JOIN sucursales s ON p.sucursal_id = s.id AND s.estado = 'activo'
    WHERE p.id = ? AND (s.estado = 'activo' OR s.id IS NULL)
");
$stmt->execute([$ticket_id]);
$ticket = $stmt->fetch();
if (!$ticket) die("Ticket no encontrado.");

// 🏢 Obtener sucursales activas para logos (solo activas)
$sucursales_logos = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket de Venta #<?= $ticket['id'] ?> | JHUNTITU</title>
    <style>
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .no-print { display: none !important; }
            body { background: #fff; padding: 0; margin: 0; }
            .ticket-container { box-shadow: none; margin: 0; padding: 20px; border: none; }
        }
        body { font-family: 'Courier New', Courier, monospace; margin: 0; padding: 20px; background: #f0f0f0; color: #000; }
        .ticket-container { max-width: 400px; margin: 0 auto; background: #fff; padding: 20px; border: 1px dashed #ccc; position: relative; }
        
        .header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 15px; margin-bottom: 15px; }
        .header h1 { margin: 0; font-size: 1.5rem; text-transform: uppercase; letter-spacing: 2px; }
        .header p { margin: 5px 0 0; font-size: 0.8rem; color: #555; }
        
        .info-row { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.85rem; }
        .info-row strong { color: #333; }
        
        .divider { border-top: 1px dashed #000; margin: 15px 0; }
        
        .items { margin-bottom: 15px; }
        .item-desc { font-size: 0.9rem; margin-bottom: 5px; line-height: 1.4; }
        
        .totals { text-align: right; margin-top: 10px; }
        .total-line { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.9rem; }
        .total-line.final { font-size: 1.2rem; font-weight: bold; border-top: 2px solid #000; padding-top: 10px; margin-top: 10px; }
        
        .footer-logos { text-align: center; margin-top: 30px; border-top: 1px dashed #ccc; padding-top: 15px; }
        .footer-logos p { margin: 0 0 10px; font-size: 0.75rem; color: #666; }
        .logo-grid { display: flex; justify-content: center; gap: 15px; flex-wrap: wrap; }
        .logo-item { display: flex; flex-direction: column; align-items: center; max-width: 80px; }
        .logo-item img { height: 30px; width: auto; opacity: 0.7; }
        .logo-item span { font-size: 0.6rem; color: #888; margin-top: 4px; }

        .btn-print { display: block; width: 100%; padding: 10px; background: #000; color: #fff; border: none; cursor: pointer; margin-top: 20px; text-align: center; text-decoration: none; font-family: sans-serif; border-radius: 4px; }
        .btn-print:hover { background: #333; }
    </style>
</head>
<body>
    <div class="ticket-container">
        <div class="header">
            <h1>Casa de Moda JHUNTITU</h1>
            <p>TICKET DE VENTA / COMPROBANTE</p>
            <p>Bolivia</p>
        </div>

        <div class="info-row"><span><strong>#: </strong> <?= str_pad((string)$ticket['id'], 5, '0', STR_PAD_LEFT) ?></span><span><strong>Fecha: </strong> <?= date('d/m/Y', strtotime($ticket['fecha'])) ?></span></div>
        <div class="info-row"><span><strong>Estado: </strong> <?= ucfirst($ticket['estado']) ?></span></div>
        <div class="info-row"><span><strong>Cliente: </strong> <?= e($ticket['cliente_email'] ?? 'Cliente General') ?></span></div>
        <div class="info-row"><span><strong>Sucursal: </strong> <?= e($ticket['sucursal_nombre'] ?? 'N/A') ?></span></div>
        
        <?php if($ticket['tracking_code']): ?>
        <div class="info-row"><span><strong>Código: </strong> <?= e($ticket['tracking_code']) ?></span></div>
        <?php endif; ?>

        <div class="divider"></div>

        <div class="items">
            <div style="font-weight:bold; margin-bottom:5px;">Detalle:</div>
            <div class="item-desc">
                <?= nl2br(e($ticket['descripcion_personalizado'] ?? $ticket['notas'] ?? 'Pedido estándar de catálogo')) ?>
            </div>
            <?php if($ticket['tipo_pedido'] === 'personalizado'): ?>
                <div style="font-size:0.8rem; color:#666; margin-top:5px;">✨ Pedido Personalizado</div>
            <?php endif; ?>
        </div>

        <div class="divider"></div>

        <div class="totals">
            <div class="total-line">
                <span>Total Pedido</span>
                <span>Bs. <?= number_format((float)$ticket['total'], 2) ?></span>
            </div>
            <?php if($ticket['adelanto'] > 0): ?>
                <div class="total-line" style="color:#666;">
                    <span>Adelanto</span>
                    <span>- Bs. <?= number_format((float)$ticket['adelanto'], 2) ?></span>
                </div>
                <div class="total-line final">
                    <span>RESTANTE</span>
                    <span>Bs. <?= number_format((float)$ticket['total'] - (float)$ticket['adelanto'], 2) ?></span>
                </div>
            <?php else: ?>
                <div class="total-line final">
                    <span>TOTAL</span>
                    <span>Bs. <?= number_format((float)$ticket['total'], 2) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="footer-logos">
            <p>📍 Nuestras Sucursales</p>
            <div class="logo-grid">
                <?php foreach($sucursales_logos as $suc): ?>
                    <div class="logo-item">
                        <img src="../assets/images/logo.png" alt="<?= e($suc['nombre']) ?>" onerror="this.style.display='none'">
                        <span><?= e($suc['nombre']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin-top:15px; font-size:0.7rem;">Gracias por su compra.</p>
        </div>
    </div>

    <div class="no-print" style="max-width:400px; margin: 20px auto;">
        <a href="#" onclick="window.print(); return false;" class="btn-print">🖨️ Imprimir Ticket</a>
    </div>
</body>
</html>