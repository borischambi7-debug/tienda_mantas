<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();
    $action = $_POST['action'];
    $id = (int)($_POST['proveedor_id'] ?? 0);
    $nombre = trim($_POST['nombre']);
    $contacto = trim($_POST['contacto']);
    $telefono = trim($_POST['telefono']);
    $documento = trim($_POST['documento']);
    $email = trim($_POST['email']);
    $direccion = trim($_POST['direccion']);
    $lat = !empty($_POST['latitud']) ? (float)$_POST['latitud'] : null;
    $lon = !empty($_POST['longitud']) ? (float)$_POST['longitud'] : null;
    $estado = $_POST['estado'];

    try {
        if ($action === 'add') {
            $pdo->prepare("INSERT INTO proveedores (nombre, contacto, telefono, documento, email, direccion, latitud, longitud, estado) VALUES (?,?,?,?,?,?,?,?,?)")
                ->execute([$nombre, $contacto, $telefono, $documento, $email, $direccion, $lat, $lon, $estado]);
            setFlash('✅ Proveedor registrado.', 'success');
        } elseif ($action === 'edit') {
            $pdo->prepare("UPDATE proveedores SET nombre=?, contacto=?, telefono=?, documento=?, email=?, direccion=?, latitud=?, longitud=?, estado=? WHERE id=?")
                ->execute([$nombre, $contacto, $telefono, $documento, $email, $direccion, $lat, $lon, $estado, $id]);
            setFlash('✅ Proveedor actualizado.', 'success');
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM proveedores WHERE id = ?")->execute([$id]);
            setFlash('🗑️ Proveedor eliminado.', 'info');
        }
    } catch (Exception $e) { setFlash('❌ ' . $e->getMessage(), 'danger'); }
    header('Location: proveedores.php'); exit;
}

$proveedores = $pdo->query("SELECT * FROM proveedores ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Proveedores | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<style>
:root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--danger:#ef4444;}
body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
.navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
.card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
.table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
.table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.85rem;text-transform:uppercase;border-bottom:2px solid var(--border-light);}
.table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
.form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
.form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:0 0 0 0.2rem rgba(59,130,246,0.25);}
.btn-glass{background:rgba(255,255,255,0.08);border:1px solid var(--border-light);color:#fff;border-radius:8px;transition:0.2s;}
.btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
.btn-success{background:var(--success);border:none;border-radius:8px;}
.btn-outline-primary{color:var(--accent);border-color:var(--accent);border-radius:8px;}
.btn-outline-primary:hover{background:var(--accent);color:#fff;}
.btn-outline-danger{color:var(--danger);border-color:var(--danger);border-radius:8px;}
.btn-outline-danger:hover{background:var(--danger);color:#fff;}
.modal-content{background:#1e293b;border:1px solid var(--border-light);color:var(--text-primary);border-radius:16px;}
.modal-header{border-bottom:1px solid var(--border-light);background:rgba(0,0,0,0.2);border-radius:16px 16px 0 0;}
.modal-footer{border-top:1px solid var(--border-light);background:rgba(0,0,0,0.1);border-radius:0 0 16px 16px;}
.btn-close{filter:invert(1) grayscale(1) brightness(2);opacity:0.8;}
.alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}
.badge-activo{background:rgba(16,185,129,0.15);color:#34d399;border:1px solid rgba(16,185,129,0.3);}
.badge-inactivo{background:rgba(239,68,68,0.15);color:#f87171;border:1px solid rgba(239,68,68,0.3);}
#map{height:300px;border-radius:8px;margin-bottom:1rem;z-index:1;}
.leaflet-container{background:#2d3748;color:#fff;}
</style></head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Gestión de Proveedores</span>
        </a>
        <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold">📦 Directorio de Proveedores</h4>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#provModal" onclick="openAddModal()">
            <i class="bi bi-plus-circle"></i> Nuevo Proveedor
        </button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead><tr><th>Nombre / Empresa</th><th>Contacto</th><th>Teléfono</th><th>Email</th><th>Ubicación</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($proveedores as $p): ?>
                <tr>
                    <td class="fw-semibold"><?= e($p['nombre']) ?></td>
                    <td class="text-secondary"><?= e($p['contacto'] ?? '-') ?></td>
                    <td><?= e($p['telefono'] ?? '-') ?></td>
                    <td><?= e($p['email'] ?? '-') ?></td>
                    <td><small class="text-secondary"><?= $p['latitud'] ? '📍 '.$p['latitud'].','.$p['longitud'] : '-' ?></small></td>
                    <td><span class="badge <?= $p['estado']=='activo'?'badge-activo':'badge-inactivo' ?>"><?= ucfirst($p['estado']) ?></span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-primary me-1" onclick="openEditModal(<?= json_encode($p) ?>)" data-bs-toggle="modal" data-bs-target="#provModal"><i class="bi bi-pencil"></i></button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar proveedor?');">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="proveedor_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($proveedores)): ?><tr><td colspan="7" class="text-center py-4 text-secondary">No hay proveedores registrados.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="provModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="proveedor_id" id="formId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">📦 Nuevo Proveedor</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nombre / Empresa *</label><input type="text" name="nombre" id="pNombre" class="form-control" required></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Contacto</label><input type="text" name="contacto" id="pContacto" class="form-control"></div>
                    <div class="col-6"><label class="form-label">Teléfono</label><input type="tel" name="telefono" id="pTel" class="form-control"></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Documento (NIT/CI)</label><input type="text" name="documento" id="pDoc" class="form-control"></div>
                    <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" id="pEmail" class="form-control"></div>
                </div>
                <div class="mb-3"><label class="form-label">Dirección</label><input type="text" name="direccion" id="pDir" class="form-control"></div>
                
                <!-- 📍 MAPA INTERACTIVO -->
                <div class="mb-3">
                    <label class="form-label">📍 Ubicación en el Mapa (Haz clic para seleccionar)</label>
                    <div id="map"></div>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label">Latitud</label><input type="number" step="any" name="latitud" id="pLat" class="form-control" readonly></div>
                        <div class="col-6"><label class="form-label">Longitud</label><input type="number" step="any" name="longitud" id="pLon" class="form-control" readonly></div>
                    </div>
                    <small class="text-secondary">💡 Haz clic en el mapa o arrastra el marcador para obtener coordenadas</small>
                </div>

                <div class="mb-3"><label class="form-label">Estado</label>
                    <select name="estado" class="form-select"><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success px-4">💾 Guardar</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
let map, marker;

function initMap(lat = -16.5, lon = -68.15) {
    if (map) map.remove();
    map = L.map('map').setView([lat, lon], 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap'
    }).addTo(map);
    
    marker = L.marker([lat, lon], {draggable: true}).addTo(map);
    marker.on('dragend', function(e) {
        const pos = e.target.getLatLng();
        document.getElementById('pLat').value = pos.lat.toFixed(6);
        document.getElementById('pLon').value = pos.lng.toFixed(6);
    });
    
    map.on('click', function(e) {
        marker.setLatLng(e.latlng);
        document.getElementById('pLat').value = e.latlng.lat.toFixed(6);
        document.getElementById('pLon').value = e.latlng.lng.toFixed(6);
    });
}

function openAddModal() {
    document.getElementById('formAction').value='add'; 
    document.getElementById('modalTitle').textContent='📦 Nuevo Proveedor';
    document.getElementById('formId').value=''; 
    document.getElementById('pNombre').value=''; 
    document.getElementById('pContacto').value='';
    document.getElementById('pTel').value=''; 
    document.getElementById('pDoc').value='';
    document.getElementById('pEmail').value=''; 
    document.getElementById('pDir').value='';
    document.getElementById('pLat').value=''; 
    document.getElementById('pLon').value='';
    setTimeout(() => initMap(-16.5, -68.15), 300);
}

function openEditModal(p) {
    document.getElementById('formAction').value='edit'; 
    document.getElementById('modalTitle').textContent='✏️ Editar Proveedor';
    document.getElementById('formId').value=p.id; 
    document.getElementById('pNombre').value=p.nombre;
    document.getElementById('pContacto').value=p.contacto||''; 
    document.getElementById('pTel').value=p.telefono||'';
    document.getElementById('pDoc').value=p.documento||''; 
    document.getElementById('pEmail').value=p.email||'';
    document.getElementById('pDir').value=p.direccion||'';
    document.getElementById('pLat').value=p.latitud||''; 
    document.getElementById('pLon').value=p.longitud||'';
    setTimeout(() => initMap(p.latitud || -16.5, p.longitud || -68.15), 300);
}
</script>
</body></html>