<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['cliente']);

$uid = $_SESSION['user_id'];
$cid = $pdo->prepare("SELECT id FROM clientes WHERE usuario_id = ?"); 
$cid->execute([$uid]); 
$clienteId = $cid->fetchColumn();

if (!$clienteId) {
    setFlash('❌ Perfil de cliente no encontrado.', 'danger');
    header('Location: index.php'); exit;
}

//  DEPARTAMENTOS Y CIUDADES DE BOLIVIA
$departamentosBolivia = [
    'La Paz' => ['La Paz', 'El Alto', 'Viacha'],
    'Cochabamba' => ['Cochabamba', 'Quillacollo', 'Sacaba'],
    'Santa Cruz' => ['Santa Cruz de la Sierra', 'Montero', 'Warnes'],
    'Oruro' => ['Oruro', 'Huanuni', 'Challapata'],
    'Potosí' => ['Potosí', 'Uyuni', 'Tupiza'],
    'Chuquisaca' => ['Sucre', 'Yotala', 'Tarabuco'],
    'Tarija' => ['Tarija', 'Yacuiba', 'Villamontes'],
    'Beni' => ['Trinidad', 'Riberalta', 'Guayaramerín'],
    'Pando' => ['Cobija', 'Puerto Rico', 'Bella Vista']
];

// 💾 GUARDAR DIRECCIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    verifyCSRF();
    $tipo = $_POST['tipo'];
    $departamento = $_POST['departamento'];
    $ciudad = $_POST['ciudad'];
    $linea1 = trim($_POST['linea1']);
    $linea2 = trim($_POST['linea2'] ?? '');
    $principal = isset($_POST['principal']) ? 1 : 0;
    
    if ($principal) {
        $pdo->prepare("UPDATE direcciones SET es_principal = 0 WHERE cliente_id = ?")->execute([$clienteId]);
    }
    
    $pdo->prepare("INSERT INTO direcciones (cliente_id, tipo, departamento, ciudad, direccion_linea1, direccion_linea2, es_principal) 
                   VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$clienteId, $tipo, $departamento, $ciudad, $linea1, $linea2, $principal]);
    
    setFlash('✅ Dirección guardada correctamente.', 'success');
    header('Location: direcciones.php'); exit;
}

// 🗑️ ELIMINAR DIRECCIÓN
if (isset($_GET['eliminar'])) {
    $did = (int)$_GET['eliminar'];
    $pdo->prepare("DELETE FROM direcciones WHERE id = ? AND cliente_id = ?")->execute([$did, $clienteId]);
    setFlash('🗑️ Dirección eliminada.', 'info');
    header('Location: direcciones.php'); exit;
}

// 📋 LISTAR DIRECCIONES
$dirs = $pdo->prepare("SELECT * FROM direcciones WHERE cliente_id = ? ORDER BY es_principal DESC, id DESC"); 
$dirs->execute([$clienteId]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Direcciones | Casa de Moda JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        /* ✅ DISEÑO OSCURO PREMIUM (Consistente con el sistema) */
        :root {
            --bg-dark: #0f172a; --bg-card: rgba(255, 255, 255, 0.04); --border-light: rgba(255, 255, 255, 0.08);
            --text-primary: #f8fafc; --text-secondary: #94a3b8; --accent: #3b82f6; --success: #10b981; --danger: #ef4444;
        }
        body { background: linear-gradient(135deg, var(--bg-dark) 0%, #1e293b 100%); color: var(--text-primary); min-height: 100vh; font-family: system-ui, -apple-system, sans-serif; }
        .navbar-glass { background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid var(--border-light); }
        .card-glass { background: var(--bg-card); backdrop-filter: blur(10px); border: 1px solid var(--border-light); border-radius: 12px; color: #fff; }
        .card-glass .card-header { background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border-light); padding: 1rem 1.5rem; }
        .form-label { color: var(--text-secondary); font-size: 0.85rem; font-weight: 500; }
        .form-control, .form-select { background: rgba(255,255,255,0.06); border: 1px solid var(--border-light); color: #fff; border-radius: 8px; }
        .form-control::placeholder { color: var(--text-secondary); opacity: 0.6; }
        .form-control:focus, .form-select:focus { background: rgba(255,255,255,0.1); border-color: var(--accent); color: #fff; box-shadow: 0 0 0 0.2rem rgba(59,130,246,0.25); }
        .btn-glass { background: rgba(255,255,255,0.08); border: 1px solid var(--border-light); color: #fff; border-radius: 8px; transition: all 0.2s; }
        .btn-glass:hover { background: rgba(255,255,255,0.15); color: #fff; }
        .btn-primary { background: var(--accent); border: none; border-radius: 8px; }
        .btn-success { background: var(--success); border: none; border-radius: 8px; }
        .btn-outline-danger { color: var(--danger); border-color: var(--danger); border-radius: 8px; }
        .btn-outline-danger:hover { background: var(--danger); color: #fff; }
        .alert { border-radius: 10px; border: none; }
        .alert-success { background: rgba(16, 185, 129, 0.15); color: #34d399; }
        .alert-danger { background: rgba(239, 68, 68, 0.15); color: #f87171; }
        .alert-info { background: rgba(59, 130, 246, 0.15); color: #60a5fa; }
        
        /* Lista de Direcciones */
        .address-item { background: rgba(255,255,255,0.03); border: 1px solid var(--border-light); border-radius: 10px; padding: 1rem; margin-bottom: 0.75rem; transition: 0.2s; }
        .address-item:hover { background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.2); }
        .address-item.principal { border-left: 3px solid var(--accent); }
        .badge-type { font-size: 0.7rem; padding: 2px 8px; border-radius: 12px; background: rgba(139, 92, 246, 0.2); color: #a78bfa; border: 1px solid rgba(139, 92, 246, 0.3); }
    </style>
</head>
<body>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Mis Direcciones</span>
        </a>
        <a href="index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Volver</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f = getFlash()): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show mb-4">
            <?= e($f['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- 📝 FORMULARIO NUEVA DIRECCIÓN -->
        <div class="col-lg-5">
            <div class="card-glass">
                <div class="card-header"><h5 class="mb-0 text-white"><i class="bi bi-plus-circle text-info me-2"></i>Agregar Dirección</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="guardar" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label">Tipo de Dirección</label>
                            <select name="tipo" class="form-select">
                                <option value="envio">📦 Solo Envío</option>
                                <option value="facturacion">🧾 Solo Facturación</option>
                                <option value="ambas" selected>🔄 Ambas</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Departamento *</label>
                            <select name="departamento" id="departamento" class="form-select" required onchange="cargarCiudades()">
                                <option value="">Seleccionar departamento...</option>
                                <?php foreach(array_keys($departamentosBolivia) as $dept): ?>
                                    <option value="<?= e($dept) ?>"><?= e($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Ciudad *</label>
                            <select name="ciudad" id="ciudad" class="form-select" required>
                                <option value="">Primero selecciona un departamento</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Dirección (Calle, Av, N°) *</label>
                            <input type="text" name="linea1" class="form-control" placeholder="Ej: Av. 16 de Julio #1234" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Referencia (Opcional)</label>
                            <input type="text" name="linea2" class="form-control" placeholder="Ej: Cerca del mercado, Zona 16 de Julio">
                        </div>
                        
                        <div class="form-check mb-4">
                            <input type="checkbox" name="principal" class="form-check-input" id="principal" style="background-color: rgba(255,255,255,0.1); border-color: var(--border-light);">
                            <label class="form-check-label text-secondary" for="principal">📌 Marcar como dirección principal</label>
                        </div>
                        
                        <button type="submit" class="btn btn-success w-100">💾 Guardar Dirección</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- 📋 LISTA DE DIRECCIONES GUARDADAS -->
        <div class="col-lg-7">
            <div class="card-glass h-100">
                <div class="card-header"><h5 class="mb-0 text-white"><i class="bi bi-geo-alt me-2"></i>Direcciones Registradas</h5></div>
                <div class="card-body p-3">
                    <?php 
                    $dirsList = $dirs->fetchAll();
                    if (empty($dirsList)): 
                    ?>
                        <div class="text-center py-5 text-secondary">
                            <i class="bi bi-map display-6 d-block mb-2"></i>
                            <p>No tienes direcciones registradas.<br><small>Agrega una nueva desde el formulario.</small></p>
                        </div>
                    <?php else: ?>
                        <?php foreach($dirsList as $d): ?>
                            <div class="address-item d-flex justify-content-between align-items-start <?= $d['es_principal'] ? 'principal' : '' ?>">
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge-type"><?= ucfirst($d['tipo']) ?></span>
                                        <?php if($d['es_principal']): ?><span class="badge bg-primary" style="font-size:0.7rem;">📌 Principal</span><?php endif; ?>
                                    </div>
                                    <strong class="d-block text-white"><?= e($d['direccion_linea1']) ?></strong>
                                    <?php if($d['direccion_linea2']): ?><small class="text-secondary d-block"><?= e($d['direccion_linea2']) ?></small><?php endif; ?>
                                    <small class="text-secondary mt-1 d-block">📍 <?= e($d['ciudad']) ?>, <?= e($d['departamento']) ?></small>
                                </div>
                                <a href="?eliminar=<?= $d['id'] ?>" class="btn btn-sm btn-outline-danger ms-2" onclick="return confirm('¿Eliminar esta dirección?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const ciudadesPorDepartamento = <?= json_encode($departamentosBolivia, JSON_UNESCAPED_UNICODE) ?>;

function cargarCiudades() {
    const deptSelect = document.getElementById('departamento');
    const ciudadSelect = document.getElementById('ciudad');
    const deptSeleccionado = deptSelect.value;
    
    ciudadSelect.innerHTML = '<option value="">Seleccionar ciudad...</option>';
    
    if (deptSeleccionado && ciudadesPorDepartamento[deptSeleccionado]) {
        ciudadesPorDepartamento[deptSeleccionado].forEach(ciudad => {
            const option = document.createElement('option');
            option.value = ciudad;
            option.textContent = ciudad;
            ciudadSelect.appendChild(option);
        });
    }
}
</script>
</body>
</html>