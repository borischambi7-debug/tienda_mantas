<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// 🔧 Función para reconectar si MySQL se cae
function getPDO() {
    global $pdo;
    try {
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'gone away') !== false || strpos($e->getMessage(), '2006') !== false) {
            require_once __DIR__ . '/../config/db.php'; 
            return $pdo;
        }
        throw $e;
    }
}

// Inicializar conexión segura
$pdo = getPDO();

$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$error = '';
$success = '';

//  Endpoint AJAX: Obtener imágenes
if ($action === 'get_images') {
    header('Content-Type: application/json');
    $catId = (int)($_GET['cat_id'] ?? 0);
    try {
        $pdo = getPDO();
        $check = $pdo->query("SHOW TABLES LIKE 'imagenes_categorias'")->fetchColumn();
        if ($check) {
            $stmt = $pdo->prepare("SELECT id, imagen FROM imagenes_categorias WHERE categoria_id = ? ORDER BY id ASC");
            $stmt->execute([$catId]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        } else {
            echo json_encode([]);
        }
    } catch (Exception $e) { echo json_encode(['error' => $e->getMessage()]); }
    exit;
}

// 💾 Guardar Categoría (sin campo 'estado' porque no existe en tu BD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_cat') {
    verifyCSRF();
    $pdo = getPDO();
    $nombre = trim($_POST['nombre'] ?? '');

    if (empty($nombre)) { 
        $error = '⚠️ El nombre es obligatorio'; 
    } else {
        try {
            // ✅ INSERT solo con columnas que existen en tu BD
            $pdo->prepare("INSERT INTO categorias (nombre, descripcion) VALUES (?, ?)")
                ->execute([$nombre, '']);
            $success = '✅ Categoría creada.';
        } catch (Exception $e) { 
            $error = '❌ ' . $e->getMessage(); 
        }
    }
}

// 📷 Subir Imágenes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'upload_images') {
    verifyCSRF();
    $pdo = getPDO();
    $catId = (int)$_POST['categoria_id'];
    $imgs = $_FILES['imagenes'] ?? [];
    
    $check = $pdo->query("SHOW TABLES LIKE 'imagenes_categorias'")->fetchColumn();
    if (!$check) {
        $error = '⚠️ La tabla de imágenes no existe.';
    } elseif (empty($imgs['tmp_name'][0])) { 
        $error = '⚠️ Selecciona al menos una imagen.'; 
    } else {
        try {
            $pdo->beginTransaction();
            $uploaded = 0;
            foreach ($imgs['tmp_name'] as $key => $tmp) {
                if ($imgs['error'][$key] !== UPLOAD_ERR_OK) continue;
                if ($imgs['size'][$key] > 10 * 1024 * 1024) {
                    $error = "️ La imagen '{$imgs['name'][$key]}' es muy pesada (máx 10MB).";
                    break; 
                }
                $mime = mime_content_type($tmp);
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'])) continue;
                $imgData = file_get_contents($tmp);
                $base64 = 'data:' . $mime . ';base64,' . base64_encode($imgData);
                $pdo->prepare("INSERT INTO imagenes_categorias (categoria_id, imagen) VALUES (?, ?)")
                    ->execute([$catId, $base64]);
                $uploaded++;
            }
            if (!empty($error)) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $success = "✅ $uploaded imagen(es) agregadas.";
            }
        } catch (Exception $e) { 
            try { $pdo->rollBack(); } catch (Exception $ex) {}
            $error = '❌ Error: ' . $e->getMessage();
        }
    }
}

// 🗑️ Eliminar Imagen
if ($action === 'delete_image') {
    $imgId = (int)$_POST['img_id'];
    verifyCSRF();
    try {
        $pdo = getPDO();
        $pdo->prepare("DELETE FROM imagenes_categorias WHERE id = ?")->execute([$imgId]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) { echo json_encode(['success' => false, 'error' => $e->getMessage()]); }
    exit;
}

//  Listado de Categorías (✅ SIN campo 'estado')
try {
    $pdo = getPDO();
    $categorias = $pdo->query("
        SELECT c.id, c.nombre, c.descripcion,
               (SELECT COUNT(*) FROM imagenes_categorias WHERE categoria_id = c.id) as total_imgs 
        FROM categorias c ORDER BY c.id ASC
    ")->fetchAll();
} catch (PDOException $e) {
    $error = '⚠️ Error: ' . $e->getMessage();
    $categorias = [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Categorías | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-size:0.8rem;text-transform:uppercase;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .modal-content{background:#1e293b!important;border:1px solid rgba(255,255,255,0.1)!important;color:#fff!important;border-radius:16px!important;}
        .modal-header{background:rgba(15,23,42,0.6)!important;border-bottom:1px solid rgba(255,255,255,0.1)!important;}
        .modal-content .form-control,.modal-content .form-select{background:rgba(255,255,255,0.08)!important;border:1px solid rgba(255,255,255,0.15)!important;color:#fff!important;}
        .img-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:0.5rem;max-height:300px;overflow-y:auto;padding:0.5rem;background:rgba(0,0,0,0.2);border-radius:8px;}
        .img-thumb{position:relative;border-radius:8px;overflow:hidden;height:100px;border:1px solid var(--border-light);}
        .img-thumb img{width:100%;height:100%;object-fit:cover;}
        .img-thumb .del-btn{position:absolute;top:4px;right:4px;background:rgba(239,68,68,0.9);color:#fff;border:none;width:24px;height:24px;border-radius:50%;font-size:14px;cursor:pointer;display:flex;align-items:center;justify-content:center;}
        .upload-area{cursor:pointer;text-align:center;padding:2rem;border:2px dashed var(--border-light);border-radius:12px;transition:0.3s;background:rgba(255,255,255,0.02);}
        .upload-area:hover{border-color:var(--accent);background:rgba(59,130,246,0.1);}
        
        /* Dropdown de usuario */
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

<!-- NAVBAR CON DROPDOWN DE USUARIO -->
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">🏷️ Categorías</a>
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
            <a href="index.php" class="btn btn-sm btn-outline-light">Dashboard</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <?php if($error): ?><div class="alert alert-danger"><?=e($error)?></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success"><?=e($success)?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="text-white mb-0">Listado de Categorías</h4>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#catModal" onclick="openCatModal()">
            <i class="bi bi-plus-circle me-1"></i> Nueva Categoría
        </button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead><tr><th>ID</th><th>Nombre</th><th>Descripción</th><th>Fotos</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($categorias as $c): ?>
                <tr>
                    <td>#<?= $c['id'] ?></td>
                    <td class="fw-bold"><?=e($c['nombre'])?></td>
                    <td class="text-secondary small"><?=e($c['descripcion'] ?? '-')?></td>
                    <td><span class="badge bg-info text-dark"><?= $c['total_imgs'] ?> imágenes</span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-info me-1" onclick='openImgModal(<?= $c['id'] ?>, "<?= e($c['nombre']) ?>")'>
                            <i class="bi bi-images me-1"></i>Imágenes
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($categorias)): ?><tr><td colspan="5" class="text-center py-4 text-secondary">No hay categorías.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL: Nueva Categoría -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="save_cat">
            <div class="modal-header">
                <h5 class="modal-title">📦 Nueva Categoría</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nombre *</label>
                    <input type="text" name="nombre" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Descripción</label>
                    <textarea name="descripcion" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success w-100">Guardar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Imágenes -->
<div class="modal fade" id="imgModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-camera-plus me-2"></i>Imágenes: <span id="imgCatName" class="text-info"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <h6 class="text-secondary mb-2">📸 Imágenes Actuales</h6>
                <div class="img-grid" id="imgGallery"></div>
                <hr class="my-3" style="border-color:var(--border-light);">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="upload_images">
                    <input type="hidden" name="categoria_id" id="imgCatId">
                    <div class="upload-area" onclick="document.getElementById('inpImgs').click()">
                        <i class="bi bi-cloud-arrow-up fs-2 d-block mb-2 text-secondary"></i>
                        <strong class="text-white">Seleccionar Imágenes</strong><br>
                        <small class="text-secondary">JPG/PNG/WEBP. Máx 10MB por imagen</small>
                    </div>
                    <input type="file" name="imagenes[]" id="inpImgs" class="d-none" multiple accept="image/*">
                    <button type="submit" class="btn btn-primary w-100 mt-3">
                        <i class="bi bi-upload me-1"></i> Subir Imágenes
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Toggle Dropdown de Usuario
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

function openCatModal() {
    document.querySelector('#catModal input[name="nombre"]').value = '';
    document.querySelector('#catModal textarea[name="descripcion"]').value = '';
}

function openImgModal(id, name) {
    document.getElementById('imgCatId').value = id;
    document.getElementById('imgCatName').textContent = name;
    loadImages(id);
    new bootstrap.Modal(document.getElementById('imgModal')).show();
}

function loadImages(catId) {
    fetch('?action=get_images&cat_id=' + catId)
    .then(r => r.json())
    .then(data => {
        const grid = document.getElementById('imgGallery');
        grid.innerHTML = data.length ? data.map(img => `
            <div class="img-thumb">
                <img src="${img.imagen}">
                <button class="del-btn" onclick="deleteImg(${img.id})">&times;</button>
            </div>`).join('') : '<p class="text-secondary small col-12 text-center py-3">Sin imágenes</p>';
    });
}

function deleteImg(imgId) {
    if(!confirm('¿Eliminar?')) return;
    const fd = new FormData(); 
    fd.append('action','delete_image'); 
    fd.append('img_id',imgId); 
    fd.append('csrf_token','<?= $_SESSION['csrf_token'] ?>');
    fetch(window.location.href, {method:'POST', body:fd})
    .then(r=>r.json())
    .then(d=>{ if(d.success) loadImages(document.getElementById('imgCatId').value); });
}
</script>
</body>
</html>