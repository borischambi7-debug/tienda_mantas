<?php
// 🔹 1. ACTIVAR DEBUG (Solo en desarrollo, en producción poner en 0)
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // 🔹 2. INCLUIR DEPENDENCIAS NECESARIAS
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/../includes/functions.php';
    require_once __DIR__ . '/../includes/facturacion.php';
} catch (Exception $e) {
    die("<h3>Error cargando archivos:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>");
}

// 🔹 3. OBTENER ID
$id = $_GET['factura_id'] ?? 0;
if (!$id) {
    die("<h3>Error:</h3><p>No se especificó la factura a ver.</p><a href='facturas.php'>Volver</a>");
}

try {
    // 🔹 4. CONSULTA ROBUSTA (Maneja Reservas y Pedidos Personalizados)
    $sql = "
        SELECT 
            f.*, 
            COALESCE(r.code, p.tracking_code) as codigo_origen,
            COALESCE(r.cantidad, 1) as cantidad,
            COALESCE(r.precio, f.total) as precio_unitario,
            prod.nombre as nombre_producto,
            p.descripcion_personalizado as desc_pedido,
            COALESCE(f.nombre_cliente, 'Cliente General') as nombre_cliente,
            COALESCE(f.nit_ci_cliente, 'S/N') as nit_ci_cliente
        FROM facturas f
        LEFT JOIN reservas r ON f.reserva_id = r.id
        LEFT JOIN pedidos p ON f.pedido_id = p.id
        LEFT JOIN variantes v ON r.variante_id = v.id
        LEFT JOIN productos prod ON v.producto_id = prod.id
        WHERE f.id = ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $f = $stmt->fetch();
    
    if (!$f) {
        die("<h3>Error:</h3><p>Factura no encontrada.</p><a href='facturas.php'>Volver</a>");
    }
    
    // Definir nombre del producto
    $nombre_producto = !empty($f['nombre_producto']) ? $f['nombre_producto'] : (!empty($f['desc_pedido']) ? $f['desc_pedido'] : 'Producto/Servicio JHUNTITU');
    
    // 🔹 5. GENERAR QR DE FACTURA ELECTRÓNICA (Con CAST A FLOAT)
    $qr_url = FacturacionService::obtenerTextoQR(
        $f['cuf'] ?: '000000000', 
        $f['nit_empresa'], 
        (float)$f['total'],       
        $f['fecha_emision'], 
        $f['numero']
    );

    // 🔹 6. CARGAR CONFIGURACIÓN DE PAGO Y EMPRESA
    $config_pago = [
        'nombre_empresa' => 'CASA DE MODA JHUNTITU',
        'banco_nombre' => 'Banco Unión',
        'banco_cuenta' => '',
        'banco_titular' => 'JHUNTITU',
        'qr_pago_url' => ''
    ];
    
    $stmt_cfg = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'banco_nombre', 'banco_numero_cuenta', 'banco_titular', 'qr_pago_url')");
    while ($row = $stmt_cfg->fetch(PDO::FETCH_ASSOC)) {
        if ($row['clave'] === 'nombre_empresa') $config_pago['nombre_empresa'] = $row['valor'] ?: $config_pago['nombre_empresa'];
        if ($row['clave'] === 'banco_nombre') $config_pago['banco_nombre'] = $row['valor'] ?: $config_pago['banco_nombre'];
        if ($row['clave'] === 'banco_numero_cuenta') $config_pago['banco_cuenta'] = $row['valor'];
        if ($row['clave'] === 'banco_titular') $config_pago['banco_titular'] = $row['valor'] ?: $config_pago['banco_titular'];
        if ($row['clave'] === 'qr_pago_url') $config_pago['qr_pago_url'] = $row['valor'];
    }

    // Calcular subtotal e IVA (asumiendo que el total YA incluye el 13% de IVA)
    $total_float = (float)$f['total'];
    $subtotal = $total_float / 1.13;
    $iva = $total_float - $subtotal;
    
} catch (Exception $e) {
    die("<h3>Error cargando datos:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>");
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factura <?= e($f['numero']) ?> | <?= e($config_pago['nombre_empresa']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root { --primary: #1e293b; --accent: #3b82f6; --bg: #f8fafc; }
        body { background: var(--bg); font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; margin: 0; padding: 20px; color: #334155; }
        .factura-box { max-width: 700px; margin: 0 auto; background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); border: 1px solid #e2e8f0; }
        
        .header { text-align: center; border-bottom: 2px dashed #cbd5e1; padding-bottom: 20px; margin-bottom: 25px; }
        .header h3 { margin: 0 0 5px 0; color: var(--primary); font-size: 1.6rem; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; }
        .header .nit { font-size: 0.9rem; color: #64748b; margin-bottom: 10px; }
        .header h5 { margin: 10px 0 0 0; color: var(--accent); font-weight: 700; font-size: 1.1rem; }
        .anulada-badge { display: inline-block; background: #fee2e2; color: #ef4444; padding: 4px 12px; border-radius: 20px; font-weight: 700; font-size: 0.9rem; margin-top: 10px; }

        .datos-factura { background: #f1f5f9; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; }
        .datos-factura .row > div { margin-bottom: 5px; }
        .datos-factura strong { color: var(--primary); }

        .cliente-info { margin-bottom: 25px; padding: 15px 20px; background: #eff6ff; border-left: 4px solid var(--accent); border-radius: 0 8px 8px 0; }
        .cliente-info div { margin-bottom: 4px; font-size: 0.95rem; }
        .cliente-info strong { color: var(--primary); }

        table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 0.9rem; }
        table th { background: var(--primary); color: #fff; font-weight: 600; padding: 12px 10px; text-align: left; }
        table th.text-center, table td.text-center { text-align: center; }
        table th.text-end, table td.text-end { text-align: right; }
        table td { border-bottom: 1px solid #e2e8f0; padding: 12px 10px; color: #475569; }
        table tfoot td { border-top: 2px solid var(--primary); border-bottom: none; font-weight: 600; color: var(--primary); padding-top: 15px; }

        .total-row { font-size: 1.5rem; font-weight: 800; text-align: right; margin-top: 20px; padding: 15px 20px; background: var(--primary); color: #fff; border-radius: 8px; }

        /* Sección de Pago */
        .pago-info { margin-top: 30px; padding: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; }
        .pago-info h6 { color: var(--primary); font-weight: 700; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; }
        .pago-datos { display: flex; gap: 20px; align-items: flex-start; }
        .pago-texto { flex: 1; font-size: 0.85rem; }
        .pago-texto div { margin-bottom: 6px; }
        .pago-texto strong { color: var(--primary); }
        .pago-qr { width: 100px; height: 100px; object-fit: contain; background: #fff; padding: 5px; border: 1px solid #e2e8f0; border-radius: 6px; }

        .footer-text { margin-top: 30px; text-align: center; font-size: 0.75rem; color: #94a3b8; border-top: 1px dashed #cbd5e1; padding-top: 15px; }
        .footer-text p { margin: 5px 0; }

        .btn-group { text-align: center; margin-top: 30px; }
        .btn { padding: 10px 24px; margin: 0 5px; border: none; border-radius: 8px; cursor: pointer; font-size: 0.9rem; font-weight: 600; color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-primary { background: var(--accent); } 
        .btn-secondary { background: #64748b; }
        .btn:hover { opacity: 0.9; transform: translateY(-1px); }

        /* Estilos de Impresión */
        @media print { 
            body { background: #fff; padding: 0; } 
            .factura-box { box-shadow: none; border: none; padding: 0; margin: 0; max-width: 100%; } 
            .no-print { display: none !important; } 
            .pago-info { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="factura-box">
        <!-- Header -->
        <div class="header">
            <h3><?= e($config_pago['nombre_empresa']) ?></h3>
            <p class="nit"><strong>NIT:</strong> <?= e($f['nit_empresa']) ?></p>
            <h5>FACTURA ELECTRÓNICA</h5>
            <?php if($f['estado'] === 'anulada'): ?>
                <div class="anulada-badge">❌ FACTURA ANULADA</div>
            <?php endif; ?>
        </div>

        <!-- Datos de la Factura -->
        <div class="datos-factura">
            <div class="row">
                <div class="col-6">
                    <div><strong>Número:</strong> <?= e($f['punto_expedicion']) ?>-<?= str_pad($f['numero'], 6, '0', STR_PAD_LEFT) ?></div>
                    <div><strong>Fecha Emisión:</strong> <?= date('d/m/Y', strtotime($f['fecha_emision'])) ?></div>
                </div>
                <div class="col-6 text-end">
                    <div><strong>CUF:</strong></div>
                    <div style="word-break: break-all; font-size:0.8rem; color:#475569;"><?= e($f['cuf']) ?></div>
                    <div style="margin-top:5px;"><strong>Cód. Control:</strong> <?= e($f['codigo_control']) ?></div>
                </div>
            </div>
        </div>

        <!-- QR Code de Factura Electrónica -->
        <div class="text-end mb-3">
            <div style="display:inline-block; text-align:center;">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=<?= urlencode($qr_url) ?>" alt="QR Factura" style="width:120px; height:120px; border:1px solid #e2e8f0; border-radius:8px; padding:4px; background:#fff;">
                <div style="font-size:0.7rem; color:#94a3b8; margin-top:4px;">Escanear para verificar</div>
            </div>
        </div>

        <!-- Información del Cliente -->
        <div class="cliente-info">
            <div><strong><i class="bi bi-person me-1"></i> Cliente:</strong> <?= e($f['nombre_cliente']) ?></div>
            <div><strong><i class="bi bi-card-text me-1"></i> NIT/CI:</strong> <?= e($f['nit_ci_cliente']) ?></div>
        </div>

        <!-- Tabla de Productos -->
        <table>
            <thead>
                <tr>
                    <th>Descripción</th>
                    <th class="text-center">Cant.</th>
                    <th class="text-end">Precio Unit.</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <?= e($nombre_producto) ?>
                        <?php if(!empty($f['codigo_origen'])): ?>
                            <div style="font-size:0.8rem; color:#64748b; margin-top:4px;">Ref: <?= e($f['codigo_origen']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?= (int)$f['cantidad'] ?></td>
                    <td class="text-end">Bs. <?= number_format((float)$f['precio_unitario'], 2) ?></td>
                    <td class="text-end"><strong>Bs. <?= number_format($total_float, 2) ?></strong></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end">Subtotal:</td>
                    <td class="text-end">Bs. <?= number_format($subtotal, 2) ?></td>
                </tr>
                <tr>
                    <td colspan="3" class="text-end">IVA (13%):</td>
                    <td class="text-end">Bs. <?= number_format($iva, 2) ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Total -->
        <div class="total-row">
            TOTAL: Bs. <?= number_format($total_float, 2) ?>
        </div>

        <!-- Información de Pago (Dinámica desde Configuración) -->
        <div class="pago-info">
            <h6><i class="bi bi-credit-card-2-front"></i> Información de Pago</h6>
            <div class="pago-datos">
                <div class="pago-texto">
                    <div><strong>Banco:</strong> <?= e($config_pago['banco_nombre']) ?></div>
                    <div><strong>N° Cuenta:</strong> <?= e($config_pago['banco_cuenta'] ?: 'Consultar') ?></div>
                    <div><strong>Titular:</strong> <?= e($config_pago['banco_titular']) ?></div>
                    <div style="margin-top:8px; font-size:0.75rem; color:#64748b;">
                        <i class="bi bi-info-circle me-1"></i> Envíe el comprobante de pago a nuestro WhatsApp.
                    </div>
                </div>
                <?php if(!empty($config_pago['qr_pago_url']) && file_exists(__DIR__ . '/../' . $config_pago['qr_pago_url'])): ?>
                    <img src="../<?= e($config_pago['qr_pago_url']) ?>" alt="QR Pago" class="pago-qr">
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer Legal -->
        <div class="footer-text">
            <p><strong>"La ley establece la obligación de adquirir esta factura electrónica"</strong></p>
            <p>Documento generado electrónicamente - <?= e($config_pago['nombre_empresa']) ?> <?= date('Y') ?></p>
        </div>

        <!-- Botones de Acción -->
        <div class="btn-group no-print">
            <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer"></i> Imprimir</button>
            <a href="facturas.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
        </div>
    </div>
</body>
</html>