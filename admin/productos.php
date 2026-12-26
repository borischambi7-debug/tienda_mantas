<?php
declare(strict_types=1);

// ✅ Bufferizar salida para evitar errores en JSON
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$action = $_POST['action'] ?? '';
$error = '';
$success = '';

// ==========================================
// ✅ ENDPOINTS AJAX
// ==========================================

// 1. Toggle Estado Producto
if ($action === 'toggle_status') {
    try {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("SELECT estado_sistema FROM productos WHERE id = ?");
        $stmt->execute([$id]);
        $current = $stmt->fetchColumn();
        $newStatus = $current === 'activo' ? 'inactivo' : 'activo';
        $pdo->prepare("UPDATE productos SET estado_sistema = ?, fecha_modificacion = NOW() WHERE id = ?")->execute([$newStatus, $id]);
        echo json_encode(['success' => true, 'status' => $newStatus]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 2. Obtener Variantes para el Modal
if (isset($_GET['action']) && $_GET['action'] === 'get_variantes' && isset($_GET['producto_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $prodId = (int)$_GET['producto_id'];
        
        $stmt = $pdo->prepare("
            SELECT v.id, v.sku, v.talla, v.color, v.precio_adicional, v.estado,
                   s.sucursal_id, COALESCE(s.cantidad, 0) as cantidad
            FROM variantes v
            LEFT JOIN stock s ON v.id = s.variante_id
            WHERE v.producto_id = ?
            ORDER BY v.talla, v.color
        ");
        $stmt->execute([$prodId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $variantes = [];
        foreach($rows as $r) {
            $vid = $r['id'];
            if(!isset($variantes[$vid])) {
                $variantes[$vid] = [
                    'id' => $vid,
                    'sku' => $r['sku'] ?? '',
                    'talla' => $r['talla'] ?? '',
                    'color' => $r['color'] ?? '',
                    'precio_adicional' => (float)($r['precio_adicional'] ?? 0),
                    'stock' => []
                ];
            }
            if($r['sucursal_id'] !== null) {
                $variantes[$vid]['stock'][] = [
                    'sucursal_id' => (int)$r['sucursal_id'],
                    'cantidad' => (int)$r['cantidad']
                ];
            }
        }
        
        echo json_encode([
            'success' => true, 
            'variantes' => array_values($variantes),
            'count' => count($variantes)
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 3. Actualizar Stock masivo (O crear variante si se envían datos de creación)
if ($action === 'update_stock' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        verifyCSRF();
        $producto_id = (int)$_POST['producto_id'];
        if ($producto_id <= 0) throw new Exception('Producto inválido');
        
        $pdo->beginTransaction();
        
        // Verificar si es una nueva variante (si se envían talla y color)
        if (!empty($_POST['talla']) && !empty($_POST['color'])) {
            $talla = strtoupper(trim($_POST['talla']));
            $color = strtoupper(trim($_POST['color']));
            
            // Verificar si ya existe
            $stmt = $pdo->prepare("SELECT id FROM variantes WHERE producto_id = ? AND talla = ? AND color = ?");
            $stmt->execute([$producto_id, $talla, $color]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                throw new Exception('Ya existe una variante con esa Talla y Color. Usa la edición para actualizar stock.');
            }
            
            // ✅ Generar SKU automático para la variante
            $sku_variante = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $talla . '-' . $color), 0, 3)) . '-V' . time();
            
            // Crear variante CON SKU
            $pdo->prepare("INSERT INTO variantes (producto_id, sku, talla, color, precio_adicional, estado, fecha_creacion) VALUES (?, ?, ?, ?, 0, 'activo', NOW())")
                ->execute([$producto_id, $sku_variante, $talla, $color]);
            
            $newVarId = $pdo->lastInsertId();
            
            // Guardar stock inicial para la nueva variante
            if (isset($_POST['stock']) && is_array($_POST['stock'])) {
                foreach ($_POST['stock'] as $sucursal_id => $cantidad) {
                    $cantidad = max(0, (int)$cantidad);
                    $sql = "INSERT INTO stock (variante_id, sucursal_id, almacen_id, cantidad) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE cantidad = ?";
                    $pdo->prepare($sql)->execute([$newVarId, $sucursal_id, $sucursal_id, $cantidad, $cantidad]);
                }
            }
        } else {
            // Actualización normal de stock para variantes existentes
            $stmt = $pdo->prepare("SELECT id FROM variantes WHERE producto_id = ?");
            $stmt->execute([$producto_id]);
            $variantes_validas = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (isset($_POST['stock']) && is_array($_POST['stock'])) {
                foreach ($_POST['stock'] as $key => $cantidad) {
                    $parts = explode('_', $key);
                    if(count($parts) !== 2) continue;
                    
                    $varId = (int)$parts[0];
                    $sucId = (int)$parts[1];
                    $cantidad = max(0, (int)$cantidad);
                    
                    if (in_array($varId, $variantes_validas)) {
                        $sql = "INSERT INTO stock (variante_id, sucursal_id, almacen_id, cantidad) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE cantidad = ?";
                        $pdo->prepare($sql)->execute([$varId, $sucId, $sucId, $cantidad, $cantidad]);
                    }
                }
            }
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Stock actualizado correctamente']);
    } catch (Exception $e) {
        if(isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ==========================================
// ✅ VALIDACIÓN ESTRICTA - CREAR/ACTUALIZAR PRODUCTO
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['create', 'update'])) {
    verifyCSRF();
    $errores = [];
    
    $nombre = validarInput(trim($_POST['nombre'] ?? ''));
    if (empty($nombre)) $errores[] = "El nombre es obligatorio.";
    elseif (strlen($nombre) < 3) $errores[] = "El nombre debe tener al menos 3 caracteres.";
    elseif (strlen($nombre) > 100) $errores[] = "El nombre no puede exceder 100 caracteres.";
    elseif (!preg_match('/^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s\-]+$/', $nombre)) $errores[] = "El nombre solo puede contener letras, números y espacios.";
    
    $categoria_id = filter_var($_POST['categoria_id'] ?? '', FILTER_VALIDATE_INT);
    if ($categoria_id === false || $categoria_id <= 0) $errores[] = "Debe seleccionar una categoría válida.";
    else {
        $stmt = $pdo->prepare("SELECT id FROM categorias WHERE id = ?");
        $stmt->execute([$categoria_id]);
        if (!$stmt->fetch()) $errores[] = "La categoría seleccionada no existe.";
    }
    
    $precio_base_raw = trim($_POST['precio_base'] ?? '');
    if (empty($precio_base_raw)) $errores[] = "El precio base es obligatorio.";
    else {
        $precio_base_raw = str_replace(',', '.', $precio_base_raw);
        $precio_base = floatval($precio_base_raw);
        if (!is_numeric($precio_base_raw) || !is_finite($precio_base)) $errores[] = "El precio debe ser un número válido.";
        elseif ($precio_base <= 0) $errores[] = "El precio debe ser mayor a 0.";
        elseif ($precio_base > 999999.99) $errores[] = "El precio no puede exceder 999,999.99.";
    }
    
    $ancho_cm = $_POST['ancho_cm'] !== '' ? max(0, floatval(str_replace(',', '.', $_POST['ancho_cm']))) : null;
    $largo_cm = $_POST['largo_cm'] !== '' ? max(0, floatval(str_replace(',', '.', $_POST['largo_cm']))) : null;
    
    $tipo_bordado = validarInput(trim($_POST['tipo_bordado'] ?? ''));
    if (!in_array($tipo_bordado, ['liso', 'hilo', 'relieve'])) $errores[] = "Tipo de bordado inválido.";
    
    $descripcion_bordado = validarInput(trim($_POST['descripcion_bordado'] ?? ''));
    if (strlen($descripcion_bordado) > 500) $errores[] = "La descripción no puede exceder 500 caracteres.";
    if (empty($descripcion_bordado)) $descripcion_bordado = null;
    
    $imagen_url = $_POST['imagen_actual'] ?? '';
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
        if (!in_array($_FILES['imagen']['type'], ['image/jpeg', 'image/png', 'image/webp'])) $errores[] = "La imagen debe ser JPG, PNG o WebP.";
        if ($_FILES['imagen']['size'] > 5 * 1024 * 1024) $errores[] = "La imagen no puede exceder 5MB.";
    }
    
    $imagen_ia_url = validarInput(trim($_POST['imagen_ia_url'] ?? ''));
    if (!empty($imagen_ia_url) && !filter_var($imagen_ia_url, FILTER_VALIDATE_URL)) $errores[] = "URL de imagen IA inválida.";
    else $imagen_ia_url = empty($imagen_ia_url) ? null : $imagen_ia_url;
    
    $sku = strtoupper(validarInput(trim($_POST['sku'] ?? '')));
    if (empty($sku)) $sku = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $nombre), 0, 3)) . '-' . time();
    elseif (!preg_match('/^[A-Z0-9\-]+$/', $sku)) $errores[] = "El SKU solo puede contener mayúsculas, números y guiones.";

    if (empty($errores)) {
        try {
            $pdo->beginTransaction();
            if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
                $uploadDir = __DIR__ . '/../uploads/productos/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $safeName = uniqid('prod_') . '.' . $ext;
                if (move_uploaded_file($_FILES['imagen']['tmp_name'], $uploadDir . $safeName)) {
                    if (!empty($imagen_url) && file_exists(__DIR__ . '/../' . $imagen_url)) unlink(__DIR__ . '/../' . $imagen_url);
                    $imagen_url = 'uploads/productos/' . $safeName;
                }
            }
            
            $id = (int)($_POST['id'] ?? 0);
            if ($action === 'create') {
                $stmt = $pdo->prepare("INSERT INTO productos (nombre, sku, categoria_id, precio_base, imagen_url, ancho_cm, largo_cm, tipo_bordado, descripcion_bordado, imagen_ia_url, estado, estado_sistema, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo', 'activo', NOW())");
                $stmt->execute([$nombre, $sku, $categoria_id, $precio_base, $imagen_url, $ancho_cm, $largo_cm, $tipo_bordado, $descripcion_bordado, $imagen_ia_url]);
                $newId = $pdo->lastInsertId();
                $success = "✅ Producto creado. SKU: <strong>{$sku}</strong>";
                registrarActividad($_SESSION['user_id'], 'PRODUCTO', 'ADMIN', 'Producto creado', null, ['id' => $newId]);
            } else {
                $stmt = $pdo->prepare("UPDATE productos SET nombre=?, sku=?, categoria_id=?, precio_base=?, imagen_url=?, ancho_cm=?, largo_cm=?, tipo_bordado=?, descripcion_bordado=?, imagen_ia_url=?, fecha_modificacion=NOW() WHERE id=?");
                $stmt->execute([$nombre, $sku, $categoria_id, $precio_base, $imagen_url, $ancho_cm, $largo_cm, $tipo_bordado, $descripcion_bordado, $imagen_ia_url, $id]);
                $success = "✅ Producto actualizado.";
                registrarActividad($_SESSION['user_id'], 'PRODUCTO', 'ADMIN', 'Producto actualizado', null, ['id' => $id]);
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $errores[] = "Error en BD: " . $e->getMessage();
        }
    }
    if (!empty($errores)) $error = implode("<br>", $errores);
}

// ==========================================
//  LISTADO DE PRODUCTOS
// ==========================================
$search = trim($_GET['q'] ?? '');
$filtro_cat = $_GET['cat'] ?? 'todas';
$filtro_estado = $_GET['estado'] ?? 'todos';

$sql = "SELECT p.id, p.nombre, p.sku, p.precio_base, p.estado_sistema, p.imagen_url, 
        c.nombre as categoria, c.id as categoria_id,
        GROUP_CONCAT(DISTINCT CONCAT(suc.nombre, ':', COALESCE(s.cantidad, 0)) SEPARATOR ', ') as stock_por_sucursal,
        COALESCE(SUM(s.cantidad), 0) as stock_total
        FROM productos p
        LEFT JOIN categorias c ON p.categoria_id = c.id
        LEFT JOIN variantes v ON p.id = v.producto_id
        LEFT JOIN stock s ON v.id = s.variante_id
        LEFT JOIN sucursales suc ON s.sucursal_id = suc.id
        WHERE 1=1";
$params = [];
if ($search) { $sql .= " AND (p.nombre LIKE ? OR p.sku LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filtro_cat !== 'todas') { $sql .= " AND p.categoria_id = ?"; $params[] = $filtro_cat; }
if ($filtro_estado !== 'todos') { $sql .= " AND p.estado_sistema = ?"; $params[] = $filtro_estado; }
$sql .= " GROUP BY p.id ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$productos = $stmt->fetchAll();
$categorias = $pdo->query("SELECT id, nombre FROM categorias ORDER BY nombre")->fetchAll();
$sucursales = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();

// Limpiar buffer antes del HTML
ob_end_clean();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Productos | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .table-dark-custom{--bs-table-bg:transparent;--bs-table-color:#e2e8f0;--bs-table-border-color:var(--border-light);}
        .table-dark-custom th{color:var(--text-secondary);font-weight:600;font-size:0.8rem;text-transform:uppercase;}
        .table-dark-custom td{border-bottom:1px solid var(--border-light);vertical-align:middle;}
        .modal-content{background:#1e293b!important;border:1px solid rgba(255,255,255,0.1)!important;color:#f8fafc!important;border-radius:16px!important;}
        .modal-header{background:rgba(15,23,42,0.6)!important;border-bottom:1px solid rgba(255,255,255,0.1)!important;border-radius:16px 16px 0 0!important;}
        .modal-footer{background:rgba(15,23,42,0.4)!important;border-top:1px solid rgba(255,255,255,0.1)!important;border-radius:0 0 16px 16px!important;}
        .modal-title{color:#fff!important;font-weight:600;}
        .modal-content .btn-close{filter:invert(1)!important;}
        .modal-content .form-control,.modal-content .form-select{background:rgba(255,255,255,0.08)!important;border:2px solid rgba(255,255,255,0.15)!important;color:#fff!important;border-radius:8px!important;}
        .modal-content .form-control:focus,.modal-content .form-select:focus{background:rgba(255,255,255,0.12)!important;border-color:#3b82f6!important;box-shadow:0 0 0 0.25rem rgba(59,130,246,0.25)!important;}
        .form-control.is-invalid{border-color:var(--danger)!important;box-shadow:0 0 0 0.25rem rgba(239,68,68,0.25);}
        .form-control.is-valid{border-color:var(--success)!important;box-shadow:0 0 0 0.25rem rgba(16,185,129,0.25);}
        .invalid-feedback{color:var(--danger);font-size:0.8rem;display:none;}
        .is-invalid~.invalid-feedback{display:block;}
        .img-preview-box{width:100%;height:150px;background:rgba(0,0,0,0.3);border:1px dashed rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;}
        .img-preview-box img{width:100%;height:100%;object-fit:cover;}
        .img-preview-box .placeholder{color:var(--text-secondary);font-size:0.9rem;text-align:center;}
        .img-preview-box .remove-img{position:absolute;top:8px;right:8px;background:rgba(239,68,68,0.8);color:#fff;border:none;border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;cursor:pointer;}
        .nav-tabs-custom .nav-link{color:var(--text-secondary);border:none;border-bottom:2px solid transparent;padding:0.6rem 1.2rem;font-weight:500;}
        .nav-tabs-custom .nav-link.active{color:var(--accent);border-bottom-color:var(--accent);background:transparent;}
        .nav-tabs-custom{border-bottom:1px solid var(--border-light);margin-bottom:1rem;}
        .stock-matrix{background:rgba(0,0,0,0.2);border-radius:8px;padding:1rem;}
        .stock-input{width:70px;text-align:center;background:rgba(255,255,255,0.1);border:1px solid var(--border-light);color:#fff;border-radius:6px;padding:0.3rem;}
        .stock-input:focus{border-color:var(--accent);background:rgba(255,255,255,0.15);color:#fff;}
        .sku-badge{background:rgba(59,130,246,0.2);color:#60a5fa;font-family:monospace;font-size:0.75rem;padding:2px 6px;border-radius:4px;}
        .required{color:var(--danger);}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">📦 Gestión de Productos</a>
        <a href="index.php" class="btn btn-sm btn-outline-light">Volver</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <?php if($error): ?><div class="alert alert-danger alert-dismissible fade show"><?=e($error)?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success alert-dismissible fade show"><?=e($success)?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <form method="GET" class="d-flex gap-2 flex-grow-1 flex-wrap">
            <input type="text" name="q" class="form-control" placeholder="🔍 Buscar producto o SKU..." value="<?=e($search)?>" style="min-width:180px;flex-grow:1;">
            <select name="cat" class="form-select" style="width:150px;">
                <option value="todas">Todas las categorías</option>
                <?php foreach($categorias as $c): ?><option value="<?= $c['id'] ?>" <?= $filtro_cat==$c['id']?'selected':'' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?>
            </select>
            <select name="estado" class="form-select" style="width:120px;">
                <option value="todos" <?= $filtro_estado=='todos'?'selected':'' ?>>Todos</option>
                <option value="activo" <?= $filtro_estado=='activo'?'selected':'' ?>>Activos</option>
                <option value="inactivo" <?= $filtro_estado=='inactivo'?'selected':'' ?>>Inactivos</option>
            </select>
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
        </form>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#prodModal" onclick="openCreateModal()"><i class="bi bi-plus-circle"></i> Nuevo Producto</button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>SKU</th>
                        <th>Categoría</th>
                        <th>Precio Base</th>
                        <th>Variantes</th>
                        <th>Stock por Sucursal</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($productos as $p): 
                    $statusClass = $p['estado_sistema']==='activo' ? 'badge-success' : 'badge-secondary';
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM variantes WHERE producto_id = ?");
                    $stmt->execute([$p['id']]);
                    $variantesCount = (int)$stmt->fetchColumn();
                    $stockTotal = (int)($p['stock_total'] ?? 0);
                    $stockData = !empty($p['stock_por_sucursal']) ? explode(', ', $p['stock_por_sucursal']) : [];
                ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div style="width:40px;height:40px;border-radius:8px;overflow:hidden;background:#0f172a;flex-shrink:0;">
                                <?php if(!empty($p['imagen_url']) && file_exists(__DIR__ . '/../' . $p['imagen_url'])): ?>
                                    <img src="../<?=e($p['imagen_url'])?>" style="width:100%;height:100%;object-fit:cover;">
                                <?php else: ?>
                                    <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#64748b;"><i class="bi bi-image"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="fw-semibold"><?=e($p['nombre'])?></div>
                        </div>
                    </td>
                    <td><span class="sku-badge"><?= e($p['sku'] ?? '-') ?></span></td>
                    <td><span class="badge bg-secondary bg-opacity-25 text-secondary"><?=e($p['categoria'] ?? 'Sin categoría')?></span></td>
                    <td class="text-success fw-bold">Bs. <?=number_format((float)$p['precio_base'],2)?></td>
                    <td><span class="badge bg-info"><?= $variantesCount ?></span></td>
                    <td>
                        <?php if(!empty($stockData)): ?>
                            <div class="d-flex flex-column gap-1">
                                <?php foreach($stockData as $stockItem): 
                                    if(empty($stockItem)) continue;
                                    list($sucursal, $cantidad) = explode(':', $stockItem);
                                    $cantidad = (int)$cantidad;
                                    $badgeClass = $cantidad < 2 ? 'bg-danger' : ($cantidad < 5 ? 'bg-warning text-dark' : 'bg-success');
                                ?>
                                    <span class="badge <?= $badgeClass ?> stock-badge-branch"><small><?= e($sucursal) ?></small> <strong><?= $cantidad ?></strong></span>
                                <?php endforeach; ?>
                            </div>
                            <small class="text-secondary d-block mt-1">Total: <?= $stockTotal ?></small>
                        <?php else: ?>
                            <span class="badge bg-secondary">Sin stock</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge <?= $statusClass ?>"><?=ucfirst($p['estado_sistema'])?></span></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-info" onclick='openEditModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, "UTF-8") ?>, true)' data-bs-toggle="modal" data-bs-target="#prodModal"><i class="bi bi-box-seam"></i> Stock</button>
                        <button class="btn btn-sm btn-primary" onclick='openEditModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, "UTF-8") ?>, false)' data-bs-toggle="modal" data-bs-target="#prodModal"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-warning toggle-status" data-id="<?= $p['id'] ?>"><i class="bi bi-toggle-on"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($productos)): ?><tr><td colspan="8" class="text-center py-4 text-secondary">No se encontraron productos.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 🔹 MODAL PRODUCTO CON PESTAÑAS -->
<div class="modal fade" id="prodModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle"><i class="bi bi-box-seam me-2 text-info"></i>Nuevo Producto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <ul class="nav nav-tabs nav-tabs-custom mb-3">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tabDatos">📋 Datos del Producto</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tabStock" id="stockTabLink" onclick="cargarPestanaStock()">📦 Stock por Sucursal</a></li>
                </ul>
                
                <div class="tab-content">
                    <!-- PESTAÑA 1: DATOS -->
                    <div class="tab-pane fade show active" id="tabDatos">
                        <form method="POST" enctype="multipart/form-data" id="productoForm">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="action" id="formAction" value="create">
                            <input type="hidden" name="id" id="formId" value="">
                            <input type="hidden" name="imagen_actual" id="hiddenImagenActual" value="">
                            
                            <div class="row g-3">
                                <div class="col-12 col-md-8">
                                    <label class="form-label">Nombre del Producto <span class="required">*</span></label>
                                    <input type="text" name="nombre" id="inpNombre" class="form-control" required minlength="3" maxlength="100" pattern="[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s\-]+">
                                    <div class="invalid-feedback">3-100 caracteres, solo letras y números.</div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Precio Base (Bs.) <span class="required">*</span></label>
                                    <input type="number" step="0.01" min="0.01" name="precio_base" id="inpPrecio" class="form-control" required placeholder="0.00">
                                    <div class="invalid-feedback">Precio mayor a 0.</div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Categoría <span class="required">*</span></label>
                                    <select name="categoria_id" id="inpCategoria" class="form-select" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach($categorias as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?>
                                    </select>
                                    <div class="invalid-feedback">Seleccione una categoría.</div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Tipo de Bordado <span class="required">*</span></label>
                                    <select name="tipo_bordado" id="inpTipoBordado" class="form-select" required>
                                        <option value="">Seleccionar...</option>
                                        <option value="liso">Liso</option>
                                        <option value="hilo">Hilo</option>
                                        <option value="relieve">Relieve</option>
                                    </select>
                                    <div class="invalid-feedback">Seleccione un tipo de bordado.</div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Ancho (cm)</label>
                                    <input type="number" step="0.01" min="0" name="ancho_cm" id="inpAncho" class="form-control">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">Largo (cm)</label>
                                    <input type="number" step="0.01" min="0" name="largo_cm" id="inpLargo" class="form-control">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label">SKU</label>
                                    <input type="text" name="sku" id="inpSKU" class="form-control" pattern="[A-Z0-9\-]+" placeholder="Automático">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Descripción del Bordado</label>
                                    <textarea name="descripcion_bordado" id="inpDescBordado" class="form-control" rows="2" maxlength="500"></textarea>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">Imagen del Producto</label>
                                    <input type="file" name="imagen" id="inpImagen" class="form-control" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this)">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label">URL Imagen IA</label>
                                    <input type="url" name="imagen_ia_url" id="inpImagenIA" class="form-control" placeholder="https://...">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Vista Previa</label>
                                    <div class="img-preview-box" id="previewBox">
                                        <div class="placeholder"><i class="bi bi-image fs-4 d-block mb-1"></i>Sin imagen</div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger mt-2 d-none" id="btnRemoveImg" onclick="removeImage()">Quitar imagen</button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- PESTAÑA 2: STOCK POR SUCURSAL -->
                    <div class="tab-pane fade" id="tabStock">
                        <div class="stock-matrix">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0">📦 Inventario por Sucursal</h6>
                                <button type="button" class="btn btn-sm btn-success" onclick="guardarStockModal()"><i class="bi bi-save me-1"></i>Guardar Stock</button>
                            </div>
                            
                            <div id="stockLoader" class="text-center py-4"><div class="spinner-border text-info"></div><p class="mt-2 small text-secondary">Cargando inventario...</p></div>
                            
                            <!-- Tabla de Stock (Se llena con JS) -->
                            <div id="stockContainer" class="table-responsive" style="display:none;">
                                <table class="table table-dark-custom table-sm mb-0" id="tablaStockModal">
                                    <thead id="theadStockModal"></thead>
                                    <tbody id="tbodyStockModal"></tbody>
                                </table>
                            </div>
                            
                            <div id="stockEmpty" class="text-center py-4 text-secondary" style="display:none;">
                                Error al cargar.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" form="productoForm" class="btn btn-success px-4"><i class="bi bi-save me-1"></i>Guardar Producto</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// 🖼️ Preview Imagen
function previewImage(input) {
    const box = document.getElementById('previewBox');
    const btn = document.getElementById('btnRemoveImg');
    if (input.files?.[0]) {
        const reader = new FileReader();
        reader.onload = e => box.innerHTML = `<img src="${e.target.result}"><button type="button" class="remove-img" onclick="resetFileInput()"><i class="bi bi-x"></i></button>`;
        reader.readAsDataURL(input.files[0]);
    }
}
function resetFileInput() {
    document.getElementById('inpImagen').value = '';
    const curr = document.getElementById('hiddenImagenActual').value;
    document.getElementById('previewBox').innerHTML = curr ? `<img src="../${curr}"><button type="button" class="remove-img" onclick="removeImage()"><i class="bi bi-x"></i></button>` : `<div class="placeholder"><i class="bi bi-image fs-4 d-block mb-1"></i>Sin imagen</div>`;
    document.getElementById('btnRemoveImg').classList.toggle('d-none', !curr);
}
function removeImage() {
    document.getElementById('hiddenImagenActual').value = '';
    document.getElementById('inpImagen').value = '';
    document.getElementById('previewBox').innerHTML = `<div class="placeholder"><i class="bi bi-image fs-4 d-block mb-1"></i>Sin imagen</div>`;
    document.getElementById('btnRemoveImg').classList.add('d-none');
}

// ✅ Validación en tiempo real
const validInputs = ['inpNombre', 'inpPrecio', 'inpCategoria', 'inpTipoBordado'];
validInputs.forEach(id => {
    const el = document.getElementById(id);
    if(!el) return;
    el.addEventListener('blur', () => { if(el.value.trim() && !el.checkValidity()) { el.classList.add('is-invalid'); el.focus(); } else { el.classList.remove('is-invalid'); el.classList.add('is-valid'); } });
    el.addEventListener('input', () => { if(el.checkValidity()) { el.classList.remove('is-invalid'); el.classList.add('is-valid'); } else { el.classList.remove('is-valid'); } });
});

function openCreateModal() {
    document.getElementById('formAction').value = 'create';
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-box-seam me-2 text-info"></i>Nuevo Producto';
    document.getElementById('formId').value = '';
    document.getElementById('productoForm').reset();
    document.getElementById('hiddenImagenActual').value = '';
    document.getElementById('previewBox').innerHTML = `<div class="placeholder"><i class="bi bi-image fs-4 d-block mb-1"></i>Sin imagen</div>`;
    document.getElementById('btnRemoveImg').classList.add('d-none');
    document.querySelectorAll('.form-control, .form-select').forEach(e => e.classList.remove('is-valid','is-invalid'));
    document.getElementById('stockContainer').style.display = 'none';
    document.getElementById('stockEmpty').style.display = 'none';
    document.getElementById('stockLoader').style.display = 'block';
}

function openEditModal(prod, focusStock = false) {
    document.getElementById('formAction').value = 'update';
    document.getElementById('modalTitle').innerHTML = `<i class="bi bi-pencil-square me-2 text-warning"></i>Editar Producto #${prod.id}`;
    document.getElementById('formId').value = prod.id;
    document.getElementById('inpNombre').value = prod.nombre;
    document.getElementById('inpCategoria').value = prod.categoria_id || '';
    document.getElementById('inpPrecio').value = prod.precio_base;
    document.getElementById('hiddenImagenActual').value = prod.imagen_url || '';
    
    // ✅ Seleccionar correctamente el tipo de bordado al editar
    const tipoBordadoSelect = document.getElementById('inpTipoBordado');
    if(prod.tipo_bordado) {
        tipoBordadoSelect.value = prod.tipo_bordado;
    }
    
    const box = document.getElementById('previewBox');
    const btn = document.getElementById('btnRemoveImg');
    if (prod.imagen_url) {
        box.innerHTML = `<img src="../${prod.imagen_url}"><button type="button" class="remove-img" onclick="removeImage()"><i class="bi bi-x"></i></button>`;
        btn.classList.remove('d-none');
    } else {
        box.innerHTML = `<div class="placeholder"><i class="bi bi-image fs-4 d-block mb-1"></i>Sin imagen</div>`;
        btn.classList.add('d-none');
    }
    document.getElementById('inpImagen').value = '';
    document.querySelectorAll('.form-control, .form-select').forEach(e => e.classList.remove('is-valid','is-invalid'));
    
    if(focusStock) {
        document.getElementById('stockTabLink').click();
        cargarPestanaStock(prod.id);
    }
}

document.querySelectorAll('.toggle-status').forEach(btn => {
    btn.addEventListener('click', function() {
        if(!confirm('¿Cambiar estado?')) return;
        const fd = new FormData(); fd.append('action','toggle_status'); fd.append('id',this.dataset.id); fd.append('csrf_token','<?= $_SESSION['csrf_token'] ?>');
        fetch(window.location.href, {method:'POST', body:fd}).then(r=>r.json()).then(d=>{ if(d.success) location.reload(); });
    });
});

// ==========================================
//  LÓGICA DE STOCK EN MODAL
// ==========================================
const sucursalesData = <?= json_encode($sucursales) ?>;
let currentEditProductId = null;

function cargarPestanaStock(prodId = null) {
    const id = prodId || document.getElementById('formId').value;
    currentEditProductId = id;
    
    document.getElementById('stockLoader').style.display = 'block';
    document.getElementById('stockContainer').style.display = 'none';
    document.getElementById('stockEmpty').style.display = 'none';

    if(!id || id === '0') {
        document.getElementById('stockLoader').style.display = 'none';
        document.getElementById('stockEmpty').style.display = 'block';
        document.getElementById('stockEmpty').textContent = "Guarde el producto primero para gestionar el stock.";
        return;
    }

    fetch(`?action=get_variantes&producto_id=${id}`)
    .then(r => {
        if (!r.ok) throw new Error('HTTP error! status: ' + r.status);
        return r.json();
    })
    .then(data => {
        console.log('Respuesta AJAX:', data);
        document.getElementById('stockLoader').style.display = 'none';
        
        if (!data.success) {
            throw new Error(data.error || 'Error desconocido');
        }
        
        const thead = document.getElementById('theadStockModal');
        const tbody = document.getElementById('tbodyStockModal');
        
        // ✅ Construir encabezado dinámico
        let headerHTML = '<tr><th style="min-width:100px;">Variante</th>';
        sucursalesData.forEach(s => {
            headerHTML += `<th class="text-center" style="min-width:90px;">${s.nombre}</th>`;
        });
        headerHTML += '<th class="text-center" style="width:80px;">Total</th></tr>';
        thead.innerHTML = headerHTML;
        
        tbody.innerHTML = '';
        
        if(data.variantes && data.variantes.length > 0) {
            // ✅ CASO 1: Ya existen variantes, mostrar tabla editable de stock
            document.getElementById('stockContainer').style.display = 'block';
            
            data.variantes.forEach(v => {
                let row = `<tr><td><div class="fw-semibold">${v.talla || 'N/A'} · ${v.color || 'N/A'}</div><small class="text-muted">${v.sku || ''}</small></td>`;
                let total = 0;
                const stockMap = {};
                
                if(v.stock && Array.isArray(v.stock)) {
                    v.stock.forEach(s => stockMap[s.sucursal_id] = s.cantidad);
                }
                
                sucursalesData.forEach(s => {
                    const cant = stockMap[s.id] !== undefined ? stockMap[s.id] : 0;
                    total += cant;
                    row += `<td class="text-center">
                        <input type="number" class="stock-input" 
                               data-var="${v.id}" 
                               data-suc="${s.id}" 
                               value="${cant}" 
                               min="0" style="width:70px;">
                    </td>`;
                });
                
                const colorTotal = total < 2 ? 'text-danger' : 'text-success';
                row += `<td class="text-center fw-bold ${colorTotal}">${total}</td></tr>`;
                tbody.innerHTML += row;
            });
        } else {
            // ✅ CASO 2: NO hay variantes, mostrar formulario para crear la primera y su stock
            document.getElementById('stockContainer').style.display = 'block';
            
            let newRow = '<tr>';
            // Input Talla
            newRow += '<td><input type="text" name="talla" class="form-control form-control-sm" placeholder="Talla" required></td>';
            
            // Inputs Stock por Sucursal
            sucursalesData.forEach(s => {
                newRow += `<td class="text-center">
                    <input type="number" name="stock[${s.id}]" class="stock-input" 
                           data-suc="${s.id}" value="0" min="0" style="width:70px;">
                </td>`;
            });
            
            // Input Color (en la última columna antes del total)
            newRow += '<td class="text-center"><input type="text" name="color" class="form-control form-control-sm" placeholder="Color" required></td>';
            newRow += '</tr>';
            
            tbody.innerHTML = newRow;
            
            // Actualizar encabezado para incluir Talla y Color
            thead.innerHTML = '<tr><th>Talla</th>' + 
                sucursalesData.map(s => `<th class="text-center">${s.nombre}</th>`).join('') + 
                '<th>Color</th></tr>';
        }
    })
    .catch(err => {
        console.error('Error completo:', err);
        document.getElementById('stockLoader').style.display = 'none';
        document.getElementById('stockEmpty').style.display = 'block';
        document.getElementById('stockEmpty').innerHTML = `❌ Error: ${err.message}<br><small>Revisa la consola (F12) para más detalles</small>`;
    });
}

function guardarStockModal() {
    if(!currentEditProductId || currentEditProductId === '0') return alert('️ Guarde el producto primero.');
    
    const fd = new FormData();
    fd.append('csrf_token', '<?= $_SESSION['csrf_token'] ?>');
    fd.append('action', 'update_stock');
    fd.append('producto_id', currentEditProductId);
    
    // Verificar si es creación de variante (busca inputs name="talla" y name="color")
    const tallaInput = document.querySelector('input[name="talla"]');
    const colorInput = document.querySelector('input[name="color"]');
    
    if(tallaInput && colorInput) {
        // ✅ MODO CREACIÓN: Enviar talla, color y stock
        const talla = tallaInput.value.trim().toUpperCase();
        const color = colorInput.value.trim().toUpperCase();
        
        if(!talla || !color) return alert('⚠️ Debes ingresar Talla y Color para crear la variante.');
        
        fd.append('talla', talla);
        fd.append('color', color);
        
        // Agregar stock
        document.querySelectorAll('input[name^="stock["]').forEach(inp => {
            const key = inp.name.replace('stock[', '').replace(']', '');
            fd.append(`stock[${key}]`, parseInt(inp.value) || 0);
        });
    } else {
        // ✅ MODO EDICIÓN: Enviar stock existente
        const inputs = document.querySelectorAll('#tbodyStockModal .stock-input');
        let valid = true;
        
        inputs.forEach(inp => {
            const val = parseInt(inp.value) || 0;
            if(val < 0) valid = false;
            fd.append(`stock[${inp.dataset.var}_${inp.dataset.suc}]`, val);
        });
        
        if(!valid) return alert('⚠️ Las cantidades no pueden ser negativas.');
    }

    fetch(window.location.href, {method:'POST', body:fd})
    .then(r => r.json())
    .then(d => {
        if(d.success) { 
            alert('✅ ' + d.message); 
            cargarPestanaStock(currentEditProductId); 
            setTimeout(() => location.reload(), 500);
        }
        else alert('❌ ' + (d.error || 'Error al guardar'));
    })
    .catch(err => {
        alert('❌ Error de conexión: ' + err.message);
    });
}
</script>
</body>
</html>