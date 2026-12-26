<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// 🔄 PROCESAR ACCIONES
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();
    $action = $_POST['action'];

    if ($action === 'add' || $action === 'edit') {
        $nombre = trim($_POST['nombre']);
        $direccion = trim($_POST['direccion'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $latitud = !empty($_POST['latitud']) ? (float)$_POST['latitud'] : null;
        $longitud = !empty($_POST['longitud']) ? (float)$_POST['longitud'] : null;
        $coordenadas = ($latitud && $longitud) ? "{$latitud},{$longitud}" : null;
        $estado = isset($_POST['estado']) && $_POST['estado'] === 'activo' ? 'activo' : 'inactivo';
        $id = isset($_POST['id']) ? (int)$_POST['id'] : null;

        try {
            if ($action === 'add') {
                $pdo->prepare("INSERT INTO sucursales (nombre, direccion_completa, telefono, latitud, longitud, coordenadas, estado) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$nombre, $direccion, $telefono, $latitud, $longitud, $coordenadas, $estado]);
                setFlash('✅ Sucursal creada correctamente.', 'success');
            } else {
                $pdo->prepare("UPDATE sucursales SET nombre=?, direccion_completa=?, telefono=?, latitud=?, longitud=?, coordenadas=?, estado=? WHERE id=?")
                    ->execute([$nombre, $direccion, $telefono, $latitud, $longitud, $coordenadas, $estado, $id]);
                setFlash('✅ Sucursal actualizada correctamente.', 'success');
            }
        } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
        header('Location: sucursales.php'); exit;
    }

    if ($action === 'toggle') {
        $id = (int)$_POST['id'];
        try {
            $pdo->prepare("UPDATE sucursales SET estado = IF(estado='activo','inactivo','activo') WHERE id=?")->execute([$id]);
            setFlash('🔄 Estado de sucursal actualizado.', 'info');
        } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
        header('Location: sucursales.php'); exit;
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        try { 
            $pdo->prepare("DELETE FROM sucursales WHERE id=?")->execute([$id]); 
            setFlash('🗑️ Sucursal eliminada.', 'info'); 
        } catch (Exception $e) { setFlash('❌ Error: ' . $e->getMessage(), 'danger'); }
        header('Location: sucursales.php'); exit;
    }
}

// ✅ Obtener sucursales
$sucursales = $pdo->query("SELECT id, nombre, direccion_completa, telefono, estado, latitud, longitud, coordenadas FROM sucursales ORDER BY nombre ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Gestión de Sucursales | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.85rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        .btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
        .btn-success{background:var(--success);border:none;border-radius:8px;}
        .btn-warning{background:var(--warning);border:none;border-radius:8px;color:#000;}
        .btn-danger{background:var(--danger);border:none;border-radius:8px;}
        .modal-content{background:#1e293b;border:1px solid var(--border-light);color:var(--text-primary);border-radius:16px;}
        .modal-header{border-bottom:1px solid var(--border-light);background:rgba(0,0,0,0.2);border-radius:16px 16px 0 0;}
        .modal-footer{border-top:1px solid var(--border-light);background:rgba(0,0,0,0.1);border-radius:0 0 16px 16px;}
        .btn-close{filter:invert(1) grayscale(1) brightness(2);opacity:0.8;}
        .alert{border-radius:10px;border:none;}
        .badge-activo{background:rgba(16,185,129,0.15);color:#34d399;border:1px solid rgba(16,185,129,0.3);}
        .badge-inactivo{background:rgba(239,68,68,0.15);color:#f87171;border:1px solid rgba(239,68,68,0.3);}
        
        /* 🗺️ Estilos para mapa Leaflet */
        #mapPreview { height: 300px; border-radius: 12px; margin-bottom: 1rem; border: 2px solid var(--border-light); }
        .leaflet-container { background: #1e293b !important; }
        .leaflet-control-zoom a { background: var(--bg-card) !important; color: var(--text-primary) !important; border: 1px solid var(--border-light) !important; }
        .leaflet-control-zoom a:hover { background: var(--accent) !important; color: #fff !important; }
        .geo-btn { background: rgba(59,130,246,0.2); border: 1px solid var(--accent); color: var(--accent); border-radius: 8px; padding: 0.5rem 1rem; font-size: 0.9rem; transition: 0.2s; }
        .geo-btn:hover { background: var(--accent); color: #fff; }
        .geo-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .coord-display { background: rgba(0,0,0,0.2); padding: 0.5rem 1rem; border-radius: 8px; font-family: monospace; font-size: 0.85rem; }
        
        /* ✅ Dropdown de usuario */
        .user-dropdown { position: relative; display: inline-block; }
        .user-dropdown-toggle {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.5rem 1rem; background: rgba(255,255,255,0.1);
            color: #fff; border: 1px solid var(--border-light);
            border-radius: 10px; font-weight: 500; cursor: pointer;
            transition: 0.2s; text-decoration: none;
        }
        .user-dropdown-toggle:hover { background: rgba(255,255,255,0.15); border-color: var(--accent); }
        .user-dropdown-menu {
            position: absolute; top: 100%; right: 0; margin-top: 0.5rem;
            background: #1e293b; border: 1px solid var(--border-light);
            border-radius: 12px; min-width: 200px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3); z-index: 100;
            overflow: hidden; display: none; animation: slideDown 0.2s ease;
        }
        .user-dropdown-menu.show { display: block; }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .user-dropdown-item {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.875rem 1.25rem; color: var(--text-primary);
            text-decoration: none; font-size: 0.9rem; transition: 0.2s;
            border-bottom: 1px solid var(--border-light);
        }
        .user-dropdown-item:last-child { border-bottom: none; }
        .user-dropdown-item:hover { background: rgba(59,130,246,0.15); color: var(--accent); }
        .user-dropdown-item.text-danger:hover { background: rgba(239,68,68,0.15); color: #ef4444; }
        .user-dropdown-item i { width: 20px; text-align: center; }
    </style>
</head>
<body>

<!-- ✅ NAVBAR CON DROPDOWN DE USUARIO Y LOGOUT -->
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Gestión de Sucursales</span>
        </a>
        
        <div class="d-flex align-items-center gap-3">
            <div class="user-dropdown">
                <button class="user-dropdown-toggle" onclick="toggleUserDropdown()">
                    <i class="bi bi-person-circle"></i>
                    <span class="d-none d-md-inline"><?= e($_SESSION['user_nombre'] ?? $_SESSION['user_email'] ?? 'Admin') ?></span>
                    <i class="bi bi-chevron-down" style="font-size:0.75rem;"></i>
                </button>
                <div class="user-dropdown-menu" id="userDropdown">
                    <a href="index.php" class="user-dropdown-item"><i class="bi bi-house"></i> Dashboard</a>
                    <a href="../clientes/index.php" class="user-dropdown-item"><i class="bi bi-person"></i> Mi Cuenta</a>
                    <a href="logout.php" class="user-dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> Cerrar Sesión</a>
                </div>
            </div>
            <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold">🏪 Listado de Sucursales</h4>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#sucursalModal" onclick="openAddModal()"><i class="bi bi-plus-circle"></i> Nueva Sucursal</button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead><tr><th>Nombre</th><th>Dirección</th><th>Teléfono</th><th>Ubicación</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($sucursales as $s): 
                    $badge = $s['estado']==='activo' ? 'badge-activo' : 'badge-inactivo';
                    $hasCoords = $s['latitud'] && $s['longitud'];
                ?>
                <tr style="<?= $s['estado']==='inactivo' ? 'opacity:0.6;' : '' ?>">
                    <td class="fw-semibold"><?= e($s['nombre']) ?></td>
                    <td><?= e($s['direccion_completa'] ?? '-') ?></td>
                    <td><?= e($s['telefono'] ?? '-') ?></td>
                    <td>
                        <?php if($hasCoords): ?>
                            <a href="https://www.google.com/maps?q=<?= $s['latitud'] ?>,<?= $s['longitud'] ?>" target="_blank" class="btn btn-sm btn-glass" title="Ver en Google Maps">
                                <i class="bi bi-geo-alt"></i> Ver Mapa
                            </a>
                        <?php else: ?>
                            <span class="text-secondary small">Sin coordenadas</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge px-2 py-1 <?= $badge ?>"><?= ucfirst($s['estado']) ?></span></td>
                    <td class="text-end">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $s['id'] ?>">
                            <button type="submit" class="btn btn-sm <?= $s['estado']==='activo' ? 'btn-warning' : 'btn-success' ?> me-1">
                                <i class="bi bi-<?= $s['estado']==='activo' ? 'pause' : 'play' ?>-circle"></i>
                            </button>
                        </form>
                        <button class="btn btn-sm btn-glass me-1" onclick='openEditModal(<?= json_encode($s, JSON_HEX_QUOT|JSON_HEX_APOS) ?>)' data-bs-toggle="modal" data-bs-target="#sucursalModal"><i class="bi bi-pencil"></i></button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar sucursal?');">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $s['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($sucursales)): ?><tr><td colspan="6" class="text-center py-4 text-secondary">No hay sucursales registradas.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 🔹 MODAL SUCURSAL CON GEOLOCALIZACIÓN -->
<div class="modal fade" id="sucursalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="formId" value="">
            
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">🏪 Nueva Sucursal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Datos básicos -->
                    <div class="col-md-6">
                        <label class="form-label">Nombre *</label>
                        <input type="text" name="nombre" id="inpNombre" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Teléfono</label>
                        <input type="text" name="telefono" id="inpTelefono" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Dirección</label>
                        <input type="text" name="direccion" id="inpDireccion" class="form-control" placeholder="Dirección completa">
                    </div>
                    
                    <!-- 🗺️ Sección de Geolocalización -->
                    <div class="col-12">
                        <hr class="border-secondary">
                        <h6 class="text-info mb-3"><i class="bi bi-geo-alt me-2"></i>📍 Ubicación en Mapa</h6>
                        
                        <!-- Mapa interactivo -->
                        <div id="mapPreview"></div>
                        
                        <!-- Botones de geolocalización -->
                        <div class="d-flex gap-2 mb-3">
                            <button type="button" class="geo-btn" id="btnGeolocate" onclick="getCurrentLocation()">
                                <i class="bi bi-geo-alt-fill me-1"></i> Usar mi ubicación actual
                            </button>
                            <button type="button" class="btn btn-glass btn-sm" onclick="resetMap()">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Resetear
                            </button>
                        </div>
                        
                        <!-- Coordenadas -->
                        <div class="row g-2">
                            <div class="col-md-5">
                                <label class="form-label small">Latitud</label>
                                <input type="number" step="any" name="latitud" id="inpLat" class="form-control" placeholder="-16.50000000">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Longitud</label>
                                <input type="number" step="any" name="longitud" id="inpLng" class="form-control" placeholder="-68.15000000">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-glass w-100" onclick="searchByCoords()">
                                    <i class="bi bi-search"></i>
                                </button>
                            </div>
                        </div>
                        <div class="coord-display mt-2" id="coordDisplay">
                            <i class="bi bi-info-circle me-1"></i> Haz clic en el mapa o usa tu ubicación para establecer coordenadas
                        </div>
                    </div>
                    
                    <!-- Estado -->
                    <div class="col-md-6">
                        <label class="form-label">Estado</label>
                        <select name="estado" id="inpEstado" class="form-select">
                            <option value="activo">✅ Activo</option>
                            <option value="inactivo">⏸️ Inactivo</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success px-4">💾 Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// ✅ Toggle Dropdown de Usuario
function toggleUserDropdown() {
    const dropdown = document.getElementById('userDropdown');
    dropdown.classList.toggle('show');
}
document.addEventListener('click', function(e) {
    const dropdown = document.getElementById('userDropdown');
    const toggle = document.querySelector('.user-dropdown-toggle');
    if (dropdown && !dropdown.contains(e.target) && !toggle.contains(e.target)) {
        dropdown.classList.remove('show');
    }
});

// 🗺️ Variables del mapa
let map, marker;
const defaultCoords = [-16.5000, -68.1500]; // La Paz, Bolivia

// Inicializar mapa cuando se abre el modal
document.getElementById('sucursalModal').addEventListener('shown.bs.modal', function() {
    if (!map) {
        initMap();
    } else {
        map.invalidateSize();
    }
});

function initMap() {
    // Crear mapa con tema oscuro
    map = L.map('mapPreview').setView(defaultCoords, 13);
    
    // Capa de OpenStreetMap con estilo oscuro
    L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions">CARTO</a>',
        subdomains: 'abcd',
        maxZoom: 19
    }).addTo(map);
    
    // Marcador inicial (no interactivo hasta que el usuario haga clic)
    marker = L.marker(defaultCoords, { draggable: true }).addTo(map);
    marker.on('dragend', updateCoordsFromMarker);
    
    // Click en el mapa para establecer coordenadas
    map.on('click', function(e) {
        const { lat, lng } = e.latlng;
        updateMarkerAndInputs(lat, lng);
    });
}

function updateMarkerAndInputs(lat, lng) {
    marker.setLatLng([lat, lng]);
    document.getElementById('inpLat').value = lat.toFixed(8);
    document.getElementById('inpLng').value = lng.toFixed(8);
    document.getElementById('coordDisplay').innerHTML = 
        `<i class="bi bi-check-circle text-success me-1"></i> Coordenadas: <strong>${lat.toFixed(6)}, ${lng.toFixed(6)}</strong>`;
}

function updateCoordsFromMarker() {
    const { lat, lng } = marker.getLatLng();
    document.getElementById('inpLat').value = lat.toFixed(8);
    document.getElementById('inpLng').value = lng.toFixed(8);
}

// 📍 Obtener ubicación actual del navegador
function getCurrentLocation() {
    const btn = document.getElementById('btnGeolocate');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Obteniendo...';
    
    if (!navigator.geolocation) {
        alert('⚠️ Tu navegador no soporta geolocalización');
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-geo-alt-fill me-1"></i> Usar mi ubicación actual';
        return;
    }
    
    navigator.geolocation.getCurrentPosition(
        function(position) {
            const { latitude, longitude } = position.coords;
            updateMarkerAndInputs(latitude, longitude);
            map.setView([latitude, longitude], 15);
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-circle me-1"></i> ¡Ubicación obtenida!';
            setTimeout(() => {
                btn.innerHTML = '<i class="bi bi-geo-alt-fill me-1"></i> Usar mi ubicación actual';
            }, 2000);
        },
        function(error) {
            alert('⚠️ No se pudo obtener la ubicación: ' + error.message);
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-geo-alt-fill me-1"></i> Usar mi ubicación actual';
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}

// 🔍 Buscar por coordenadas manuales
function searchByCoords() {
    const lat = parseFloat(document.getElementById('inpLat').value);
    const lng = parseFloat(document.getElementById('inpLng').value);
    
    if (isNaN(lat) || isNaN(lng)) {
        alert('⚠️ Ingresa coordenadas válidas');
        return;
    }
    
    updateMarkerAndInputs(lat, lng);
    map.setView([lat, lng], 15);
}

// 🔄 Resetear mapa
function resetMap() {
    document.getElementById('inpLat').value = '';
    document.getElementById('inpLng').value = '';
    document.getElementById('coordDisplay').innerHTML = 
        '<i class="bi bi-info-circle me-1"></i> Haz clic en el mapa o usa tu ubicación para establecer coordenadas';
    map.setView(defaultCoords, 13);
    marker.setLatLng(defaultCoords);
}

// Funciones del modal
function openAddModal(){
    document.getElementById('formAction').value='add'; 
    document.getElementById('modalTitle').textContent='🏪 Nueva Sucursal';
    document.getElementById('formId').value=''; 
    document.getElementById('inpNombre').value=''; 
    document.getElementById('inpDireccion').value=''; 
    document.getElementById('inpTelefono').value='';
    document.getElementById('inpEstado').value='activo';
    document.getElementById('inpLat').value='';
    document.getElementById('inpLng').value='';
    resetMap();
}

function openEditModal(s){
    document.getElementById('formAction').value='edit'; 
    document.getElementById('modalTitle').textContent='✏️ Editar Sucursal';
    document.getElementById('formId').value=s.id; 
    document.getElementById('inpNombre').value=s.nombre; 
    document.getElementById('inpDireccion').value=s.direccion_completa||''; 
    document.getElementById('inpTelefono').value=s.telefono||'';
    document.getElementById('inpEstado').value=s.estado||'activo';
    
    // Cargar coordenadas si existen
    if(s.latitud && s.longitud) {
        document.getElementById('inpLat').value = s.latitud;
        document.getElementById('inpLng').value = s.longitud;
        updateMarkerAndInputs(parseFloat(s.latitud), parseFloat(s.longitud));
        map.setView([parseFloat(s.latitud), parseFloat(s.longitud)], 15);
        document.getElementById('coordDisplay').innerHTML = 
            `<i class="bi bi-check-circle text-success me-1"></i> Coordenadas guardadas: <strong>${s.latitud}, ${s.longitud}</strong>`;
    } else {
        resetMap();
    }
}
</script>
</body>
</html>