<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['cliente']);

$uid = $_SESSION['user_id'];
$email = $_SESSION['user_email'] ?? 'Cliente';

// 🔹 OBTENER PEDIDOS
$pedidos = [];
try {
    $stmt = $pdo->prepare("SELECT id, tracking_code, fecha, estado, total, 'PEDIDO' as tipo FROM pedidos WHERE cliente_id = ? ORDER BY fecha DESC");
    $stmt->execute([$uid]);
    $pedidos = $stmt->fetchAll();
} catch (Exception $e) { error_log("Error pedidos: " . $e->getMessage()); }

// 🔹 OBTENER RESERVAS
$reservas = [];
try {
    $stmt = $pdo->prepare("SELECT code, fecha_creacion, estado, precio * cantidad as total, 'RESERVA' as tipo FROM reservas WHERE cliente_id = ? ORDER BY fecha_creacion DESC");
    $stmt->execute([$uid]);
    $reservas = $stmt->fetchAll();
} catch (Exception $e) { /* Tabla no existe o vacía */ }

// 🔹 UNIFICAR Y ORDENAR
$historial = array_merge($pedidos, $reservas);
usort($historial, function($a, $b) {
    $dateA = strtotime($a['fecha'] ?? $a['fecha_creacion']);
    $dateB = strtotime($b['fecha'] ?? $b['fecha_creacion']);
    return $dateB - $dateA;
});

// 🗺️ Obtener sucursales activas con coordenadas para el mapa
$sucursales = [];
try {
    $sucursales = $pdo->query("
        SELECT id, nombre, direccion_completa, telefono, latitud, longitud, imagen_url 
        FROM sucursales 
        WHERE estado = 'activo' AND latitud IS NOT NULL AND longitud IS NOT NULL
        ORDER BY nombre
    ")->fetchAll();
} catch (Exception $e) { error_log("Error sucursales: " . $e->getMessage()); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mi Cuenta | JHUNTITU</title>
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    
    <!-- Leaflet Map CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;display:flex;flex-direction:column;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);}
        .footer{margin-top:auto; padding:1.5rem; text-align:center; color:var(--text-secondary); border-top:1px solid var(--border-light);}
        .welcome-box{background:linear-gradient(135deg,rgba(59,130,246,0.1),rgba(16,185,129,0.1));border:1px solid var(--border-light);border-radius:16px;padding:1.5rem;margin-bottom:2rem;}
        
        /* 🗺️ Estilos para el mapa */
        #sucursales-map { height: 350px; border-radius: 12px; margin: 1rem 0; border: 2px solid var(--border-light); }
        .leaflet-container { background: #1e293b !important; }
        .leaflet-control-zoom a { background: var(--bg-card) !important; color: var(--text-primary) !important; border: 1px solid var(--border-light) !important; }
        .leaflet-popup-content-wrapper { background: var(--bg-card); color: var(--text-primary); border-radius: 12px; }
        .leaflet-popup-tip { background: var(--bg-card); }
        .popup-img { width: 100%; height: 100px; object-fit: cover; border-radius: 8px; margin-bottom: 8px; }
        .popup-title { font-weight: 700; margin: 0 0 4px 0; color: #fff; }
        .popup-text { font-size: 0.85rem; color: var(--text-secondary); margin: 0 0 10px 0; }
        .popup-btn { display: block; width: 100%; padding: 6px; background: var(--accent); color: white; text-align: center; text-decoration: none; border-radius: 6px; font-size: 0.85rem; }
        .popup-btn:hover { background: var(--accent-hover); color: #fff; }
        
        /* Lista de sucursales */
        .sucursal-list-item { padding: 1rem; border-bottom: 1px solid var(--border-light); display: flex; gap: 1rem; align-items: center; }
        .sucursal-list-item:last-child { border-bottom: none; }
        .sucursal-thumb { width: 70px; height: 70px; border-radius: 10px; object-fit: cover; background: var(--bg-card); }
    </style>
</head>
<body>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="../catalogo.php">🧶 JHUNTITU</a>
        <div class="d-flex gap-2">
            <a href="../catalogo.php" class="btn btn-sm btn-outline-light">Catálogo</a>
            <a href="../admin/logout.php" class="btn btn-sm btn-outline-danger">Salir</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 pb-5 flex-grow-1">
    <!-- Bienvenida -->
    <div class="welcome-box">
        <h2 class="fw-bold text-white mb-1">Hola, <?= e(explode(' ', $email)[0]) ?> 👋</h2>
        <p class="text-secondary mb-0">Aquí puedes ver el estado de tus pedidos y reservas.</p>
    </div>

    <!-- Historial de Actividad -->
    <h4 class="text-white mb-3"><i class="bi bi-clock-history me-2"></i>Historial de Actividad</h4>
    
    <div class="card-glass p-0 overflow-hidden mb-4">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Código</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($historial)): ?>
                        <tr><td colspan="5" class="text-center py-5 text-secondary">
                            <i class="bi bi-inbox display-6 d-block mb-2"></i>
                            No tienes actividad registrada aún.
                        </td></tr>
                    <?php else: 
                        foreach($historial as $item): 
                            $typeBadge = $item['tipo'] === 'RESERVA' ? 'bg-warning text-dark' : 'bg-info';
                            $estadoLower = strtolower($item['estado']);
                            if(str_contains($estadoLower, 'confirm')) $statusBadge = 'bg-success';
                            elseif(str_contains($estadoLower, 'pend')) $statusBadge = 'bg-warning text-dark';
                            elseif(str_contains($estadoLower, 'entreg')) $statusBadge = 'bg-primary';
                            else $statusBadge = 'bg-secondary';
                    ?>
                    <tr>
                        <td><span class="badge <?= $typeBadge ?>"><?= ucfirst(strtolower($item['tipo'])) ?></span></td>
                        <td class="fw-bold text-info small"><?= e($item['tracking_code'] ?? $item['code']) ?></td>
                        <td class="text-secondary"><?= date('d/m/Y', strtotime($item['fecha'] ?? $item['fecha_creacion'])) ?></td>
                        <td><span class="badge <?= $statusBadge ?>"><?= ucfirst($item['estado']) ?></span></td>
                        <td class="text-end fw-bold text-success">Bs. <?= number_format((float)$item['total'], 2) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 🗺️ NUEVA SECCIÓN: Nuestras Sucursales con Mapa -->
    <?php if(!empty($sucursales)): ?>
    <h4 class="text-white mb-3"><i class="bi bi-geo-alt-fill me-2 text-primary"></i>Nuestras Sucursales</h4>
    
    <!-- Mapa Interactivo -->
    <div class="card-glass p-3">
        <div id="sucursales-map"></div>
        <small class="text-secondary d-block text-center mt-2">
            <i class="bi bi-info-circle me-1"></i> Haz clic en un marcador para ver detalles
        </small>
    </div>
    
    <!-- Lista de Sucursales -->
    <div class="card-glass p-0 mt-3">
        <?php foreach($sucursales as $s): ?>
        <div class="sucursal-list-item">
            <img src="<?= !empty($s['imagen_url']) ? '../uploads/sucursales/'.$s['imagen_url'] : 'https://via.placeholder.com/70x70/1e293b/ffffff?text=🏪' ?>" 
                 alt="<?= e($s['nombre']) ?>" 
                 class="sucursal-thumb">
            <div class="flex-grow-1">
                <h6 class="text-white mb-1 fw-bold"><?= e($s['nombre']) ?></h6>
                <p class="text-secondary small mb-1">
                    <i class="bi bi-geo-alt me-1"></i> <?= e($s['direccion_completa'] ?? 'Dirección no disponible') ?>
                </p>
                <?php if(!empty($s['telefono'])): ?>
                <p class="text-secondary small mb-2">
                    <i class="bi bi-telephone me-1"></i> <?= e($s['telefono']) ?>
                </p>
                <?php endif; ?>
                <a href="https://www.google.com/maps/search/?api=1&query=<?= $s['latitud'] ?>,<?= $s['longitud'] ?>" 
                   target="_blank" class="btn btn-sm btn-primary">
                    <i class="bi bi-map me-1"></i> Cómo llegar
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<footer class="footer">
    <small>&copy; <?= date('Y') ?> JHUNTITU. Todos los derechos reservados.</small>
</footer>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
// 🗺️ Inicializar mapa solo si hay sucursales
<?php if(!empty($sucursales)): ?>
document.addEventListener('DOMContentLoaded', function() {
    // Coordenadas por defecto (La Paz) o primera sucursal
    const first = <?= json_encode($sucursales[0]) ?>;
    const map = L.map('sucursales-map').setView([first.latitud, first.longitud], 12);
    
    // Capa de mapa oscuro (CartoDB)
    L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
        attribution: '&copy; OpenStreetMap &copy; CARTO',
        subdomains: 'abcd',
        maxZoom: 19
    }).addTo(map);
    
    // Icono personalizado para sucursales
    const shopIcon = L.divIcon({
        className: 'custom-marker',
        html: '<div style="background:#3b82f6;color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:16px;box-shadow:0 2px 4px rgba(0,0,0,0.3);">🏪</div>',
        iconSize: [32, 32],
        iconAnchor: [16, 32]
    });
    
    // Agregar marcadores
    <?= json_encode($sucursales) ?>.forEach(s => {
        const img = s.imagen_url ? `../uploads/sucursales/${s.imagen_url}` : 'https://via.placeholder.com/300x150/1e293b/ffffff?text=JHUNTITU';
        
        const popup = `
            <div style="min-width:220px;">
                <img src="${img}" class="popup-img">
                <h6 class="popup-title">${s.nombre}</h6>
                <p class="popup-text">📍 ${s.direccion_completa || 'Dirección no disponible'}</p>
                ${s.telefono ? `<p class="popup-text">📞 ${s.telefono}</p>` : ''}
                <a href="https://www.google.com/maps/search/?api=1&query=${s.latitud},${s.longitud}" target="_blank" class="popup-btn">
                    🚗 Cómo llegar
                </a>
            </div>
        `;
        
        L.marker([s.latitud, s.longitud], { icon: shopIcon })
            .addTo(map)
            .bindPopup(popup);
    });
});
<?php endif; ?>
</script>
</body>
</html>