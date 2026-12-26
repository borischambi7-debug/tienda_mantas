<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// 🔔 1. Consulta de Alertas (SOLO Productos y Stock)
$alertas = $pdo->query("
    SELECT 
        p.id as producto_id, 
        p.nombre, 
        v.id as variante_id, 
        v.talla, 
        v.color,
        s.sucursal_id, 
        s.cantidad, 
        suc.nombre as sucursal_nombre
    FROM stock s
    JOIN variantes v ON s.variante_id = v.id
    JOIN productos p ON v.producto_id = p.id
    JOIN sucursales suc ON s.sucursal_id = suc.id
    WHERE p.estado_sistema = 'activo' 
      AND v.estado = 'activo' 
      AND suc.estado = 'activo'
      AND s.cantidad < 5
    ORDER BY s.cantidad ASC, p.nombre ASC
")->fetchAll();

// 📞 2. Consulta de Proveedores (Lista completa para seleccionar)
// Usamos IFNULL para usar el teléfono si no hay WhatsApp específico
$proveedores = $pdo->query("
    SELECT id, nombre, IFNULL(whatsapp, telefono) as contacto 
    FROM proveedores 
    ORDER BY nombre ASC
")->fetchAll();

// Contadores
$critico = count(array_filter($alertas, fn($a) => (int)$a['cantidad'] < 2));
$bajo = count(array_filter($alertas, fn($a) => (int)$a['cantidad'] >= 2 && (int)$a['cantidad'] < 5));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alertas de Stock - WhatsApp | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-size:0.8rem;text-transform:uppercase;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .stat-box{text-align:center;padding:1.2rem;border-radius:12px;background:rgba(255,255,255,0.03);border:1px solid var(--border-light);}
        .stat-num{font-size:2rem;font-weight:700;} .stat-lbl{color:var(--text-secondary);font-size:0.85rem;}
        .btn-whatsapp{background:#25D366;color:#fff;border:none;font-weight:600;padding:0.4rem 1rem;border-radius:20px;transition:0.2s;}
        .btn-whatsapp:hover{background:#20bd5a;color:#fff;transform:scale(1.05);}
        /* Estilos del Modal Oscuro */
        .modal-content{background:#1e293b!important;border:1px solid rgba(255,255,255,0.1)!important;color:#fff!important;}
        .modal-header{border-bottom:1px solid rgba(255,255,255,0.1)!important;}
        .modal-footer{border-top:1px solid rgba(255,255,255,0.1)!important;}
        .modal-content .btn-close{filter:invert(1)!important;}
        .supplier-item{padding:0.8rem;border:1px solid var(--border-light);border-radius:8px;margin-bottom:0.5rem;transition:0.2s;display:flex;justify-content:space-between;align-items:center;}
        .supplier-item:hover{background:rgba(255,255,255,0.05);border-color:var(--accent);}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📱 Alertas Stock - WhatsApp</a>
        <a href="index.php" class="btn btn-sm btn-outline-light">Volver</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <!-- 📊 Resumen -->
    <div class="row g-3 mb-4">
        <div class="col-6"><div class="stat-box border-danger"><div class="stat-num text-danger"><?= $critico ?></div><div class="stat-lbl">🔴 Crítico</div></div></div>
        <div class="col-6"><div class="stat-box border-warning"><div class="stat-num text-warning"><?= $bajo ?></div><div class="stat-lbl">🟡 Bajo</div></div></div>
    </div>

    <!-- 📋 Tabla de Alertas -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Variante</th>
                        <th>Sucursal</th>
                        <th>Stock</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($alertas as $a): 
                    $cant = (int)$a['cantidad'];
                    $badgeClass = $cant < 2 ? 'bg-danger' : 'bg-warning text-dark';
                ?>
                <tr>
                    <td class="fw-bold"><?= e($a['nombre']) ?></td>
                    <td><?= e($a['talla']) ?> · <?= e($a['color']) ?></td>
                    <td><?= e($a['sucursal_nombre']) ?></td>
                    <td><span class="badge <?= $badgeClass ?> px-3 py-2"><?= $cant ?></span></td>
                    <td class="text-end">
                        <!-- ✅ Botón que abre el modal para seleccionar proveedor -->
                        <button class="btn btn-whatsapp btn-sm" 
                                onclick="abrirModalProveedor('<?= e($a['nombre']) ?>', '<?= e($a['talla']) ?> - <?= e($a['color']) ?>', <?= $cant ?>, '<?= e($a['sucursal_nombre']) ?>')">
                            <i class="bi bi-whatsapp me-1"></i> Notificar
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($alertas)): ?>
                    <tr><td colspan="5" class="text-center py-5 text-secondary"><i class="bi bi-check-circle display-6 d-block mb-2"></i>✅ Todo el inventario está bien.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 🔹 MODAL SELECCIONAR PROVEEDOR -->
<div class="modal fade" id="proveedorModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">📦 Notificar Proveedor</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-2">
                    Producto: <strong id="modalProducto"></strong><br>
                    Variante: <span id="modalVariante" class="text-info"></span><br>
                    Sucursal: <span id="modalSucursal"></span><br>
                    Stock: <span id="modalStock" class="text-danger fw-bold"></span>
                </p>
                <hr>
                <h6 class="mb-3">Elige un proveedor para enviar mensaje:</h6>
                <div id="listaProveedores">
                    <!-- Se llena con JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Datos de proveedores desde PHP
const proveedoresData = <?= json_encode($proveedores) ?>;

function abrirModalProveedor(producto, variante, stock, sucursal) {
    // Llenar datos en el modal
    document.getElementById('modalProducto').textContent = producto;
    document.getElementById('modalVariante').textContent = variante;
    document.getElementById('modalSucursal').textContent = sucursal;
    document.getElementById('modalStock').textContent = stock;

    // Generar lista de proveedores
    const container = document.getElementById('listaProveedores');
    container.innerHTML = '';

    if (proveedoresData.length === 0) {
        container.innerHTML = '<p class="text-danger small">No hay proveedores registrados.</p>';
    } else {
        proveedoresData.forEach(prov => {
            const div = document.createElement('div');
            div.className = 'supplier-item';
            
            // Generar enlace de WhatsApp
            const mensaje = `📦 *Solicitud de Reposición - JHUNTITU*%0A%0A` +
                            `*Producto:* ${encodeURIComponent(producto)}%0A` +
                            `*Variante:* ${encodeURIComponent(variante)}%0A` +
                            `*Sucursal:* ${encodeURIComponent(sucursal)}%0A` +
                            `*Stock Actual:* ${stock} unidades ⚠️%0A` +
                            `*Solicitud:* Por favor confirmar disponibilidad y tiempo de entrega.%0A%0A` +
                            `Gracias, *Sistema JHUNTITU*`;
            
            // Asumimos código de país 591 (Bolivia) si no está incluido
            let numero = prov.contacto.replace(/\D/g, ''); 
            if (!numero.startsWith('591')) numero = '591' + numero;
            
            const waLink = `https://wa.me/${numero}?text=${mensaje}`;

            div.innerHTML = `
                <div>
                    <strong>${prov.nombre}</strong>
                    <div class="small text-secondary">📞 ${prov.contacto}</div>
                </div>
                <a href="${waLink}" target="_blank" class="btn btn-whatsapp btn-sm">
                    <i class="bi bi-whatsapp"></i>
                </a>
            `;
            container.appendChild(div);
        });
    }

    // Mostrar modal
    new bootstrap.Modal(document.getElementById('proveedorModal')).show();
}
</script>
</body>
</html>