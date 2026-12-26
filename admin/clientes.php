<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['admin']);

// 🔄 PROCESAR ACCIONES (Crear, Editar, Eliminar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCSRF();
    $action = $_POST['action'];

    // 🆕 CREAR CLIENTE
    if ($action === 'create') {
        $nombre  = trim($_POST['nombre']);
        $email   = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL) ?: null;
        $doc     = trim($_POST['documento']);
        $tel     = trim($_POST['telefono']);
        $tipoDoc = in_array($_POST['tipo_documento'], ['CI','NIT','Pasaporte']) ? $_POST['tipo_documento'] : 'CI';
        $razon   = trim($_POST['razon_social'] ?? '');

        $pdo->beginTransaction();
        try {
            $emailU = $email ?: 'cli_' . bin2hex(random_bytes(4)) . '@jhuntitu.bo';
            $pdo->prepare("INSERT INTO usuarios (email, password_hash, tipo, estado) VALUES (?, ?, 'cliente', 'activo')")
                ->execute([$emailU, password_hash('123456', PASSWORD_DEFAULT)]);
            $uid = $pdo->lastInsertId();

            $pdo->prepare("INSERT INTO clientes (usuario_id, nombre_completo, documento, tipo_documento, telefono, razon_social) 
                           VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$uid, $nombre, $doc ?: null, $tipoDoc, $tel, $razon]);
            $pdo->commit();
            setFlash('✅ Cliente registrado. Contraseña temporal: 123456', 'success');
        } catch (PDOException $e) {
            $pdo->rollBack();
            $msg = ($e->getCode() == 23000) ? 'Email o documento ya registrado.' : $e->getMessage();
            setFlash('❌ ' . $msg, 'danger');
        }
        header('Location: clientes.php'); exit;
    }

    // ✏️ EDITAR CLIENTE
    if ($action === 'edit' && isset($_POST['cliente_id'])) {
        $cid = (int)$_POST['cliente_id'];
        $uid = (int)$_POST['usuario_id'];
        $nombre = trim($_POST['nombre']);
        $telefono = trim($_POST['telefono']);
        $razon = trim($_POST['razon_social'] ?? '');
        $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE clientes SET nombre_completo = ?, telefono = ?, razon_social = ? WHERE id = ?")
                ->execute([$nombre, $telefono, $razon, $cid]);
            
            if ($email) {
                $pdo->prepare("UPDATE usuarios SET email = ? WHERE id = ?")->execute([$email, $uid]);
            }
            $pdo->commit();
            setFlash('✅ Cliente actualizado correctamente.', 'success');
        } catch (PDOException $e) {
            $pdo->rollBack();
            setFlash('❌ Error al actualizar: ' . $e->getMessage(), 'danger');
        }
        header('Location: clientes.php'); exit;
    }

    // 🗑️ ELIMINAR CLIENTE
    if ($action === 'delete' && isset($_POST['cliente_id'])) {
        $cid = (int)$_POST['cliente_id'];
        $pdo->beginTransaction();
        try {
            // Obtener ID de usuario para eliminarlo en cascada
            $stmt = $pdo->prepare("SELECT usuario_id FROM clientes WHERE id = ?");
            $stmt->execute([$cid]);
            $uid = $stmt->fetchColumn();

            if ($uid) {
                $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND tipo = 'cliente'")->execute([$uid]);
            }
            $pdo->prepare("DELETE FROM clientes WHERE id = ?")->execute([$cid]);
            $pdo->commit();
            setFlash('🗑️ Cliente eliminado correctamente.', 'info');
        } catch (PDOException $e) {
            $pdo->rollBack();
            // Error 1451: Restricción de clave foránea (tiene pedidos/reservas)
            if (strpos($e->getMessage(), '1451') !== false) {
                setFlash('⚠️ No se puede eliminar: tiene pedidos, reservas o direcciones asociadas.', 'warning');
            } else {
                setFlash('❌ Error: ' . $e->getMessage(), 'danger');
            }
        }
        header('Location: clientes.php'); exit;
    }
}

// 📋 LISTAR CLIENTES
$clientes = $pdo->query("SELECT c.id, c.usuario_id, c.nombre_completo, c.documento, c.tipo_documento, c.telefono, c.razon_social, u.email, u.estado as estado_cuenta
                         FROM clientes c JOIN usuarios u ON c.usuario_id = u.id ORDER BY c.nombre_completo")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Clientes | Casa de Moda JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --bg-dark: #0f172a; --bg-card: rgba(255, 255, 255, 0.04); --border-light: rgba(255, 255, 255, 0.08);
            --text-primary: #f8fafc; --text-secondary: #94a3b8; --accent: #3b82f6; --success: #10b981; --danger: #ef4444;
        }
        body { background: linear-gradient(135deg, var(--bg-dark) 0%, #1e293b 100%); color: var(--text-primary); min-height: 100vh; font-family: system-ui, -apple-system, sans-serif; }
        .navbar-glass { background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid var(--border-light); }
        .card-glass { background: var(--bg-card); backdrop-filter: blur(10px); border: 1px solid var(--border-light); border-radius: 12px; color: #fff; }
        .table-dark-custom { --bs-table-bg: transparent; --bs-table-color: #e2e8f0; --bs-table-border-color: var(--border-light); }
        .table-dark-custom th { color: var(--text-secondary); font-weight: 600; font-size: 0.85rem; text-transform: uppercase; border-bottom: 2px solid var(--border-light); }
        .table-dark-custom td { border-bottom: 1px solid var(--border-light); vertical-align: middle; }
        .table-dark-custom tbody tr:hover { background: rgba(255,255,255,0.03); }
        .form-control, .form-select { background: rgba(255,255,255,0.06); border: 1px solid var(--border-light); color: #fff; border-radius: 8px; }
        .form-control:focus, .form-select:focus { background: rgba(255,255,255,0.1); border-color: var(--accent); color: #fff; box-shadow: 0 0 0 0.2rem rgba(59,130,246,0.25); }
        .form-label { color: var(--text-secondary); font-size: 0.85rem; font-weight: 500; }
        .btn-glass { background: rgba(255,255,255,0.08); border: 1px solid var(--border-light); color: #fff; transition: all 0.2s; border-radius: 8px; }
        .btn-glass:hover { background: rgba(255,255,255,0.15); color: #fff; border-color: rgba(255,255,255,0.3); }
        .btn-success { background: var(--success); border: none; border-radius: 8px; }
        .btn-outline-primary { color: var(--accent); border-color: var(--accent); border-radius: 8px; }
        .btn-outline-primary:hover { background: var(--accent); color: #fff; }
        .btn-outline-danger { color: var(--danger); border-color: var(--danger); border-radius: 8px; }
        .btn-outline-danger:hover { background: var(--danger); color: #fff; }
        .badge-status { font-size: 0.75rem; padding: 4px 10px; border-radius: 20px; }
        .bg-active { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
        .bg-inactive { background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3); }
        .modal-content { background: #1e293b; border: 1px solid var(--border-light); color: var(--text-primary); border-radius: 16px; }
        .modal-header { border-bottom: 1px solid var(--border-light); background: rgba(0,0,0,0.2); border-radius: 16px 16px 0 0; }
        .modal-footer { border-top: 1px solid var(--border-light); background: rgba(0,0,0,0.1); border-radius: 0 0 16px 16px; }
        .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: 0.8; }
        .alert { border-radius: 10px; border: none; }
        .alert-success { background: rgba(16, 185, 129, 0.15); color: #34d399; }
        .alert-danger { background: rgba(239, 68, 68, 0.15); color: #f87171; }
        .alert-warning { background: rgba(245, 158, 11, 0.15); color: #fbbf24; }
        code { background: rgba(255,255,255,0.05); padding: 2px 6px; border-radius: 4px; color: #60a5fa; }
    </style>
</head>
<body>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
            <img src="../assets/images/logo.png" alt="JHUNTITU" height="28" onerror="this.style.display='none'">
            <span class="fw-bold">Gestión de Clientes</span>
        </a>
        <a href="../index.php" class="btn btn-glass btn-sm"><i class="bi bi-house"></i> Portal JHUNTITU</a>
    </div>
</nav>

<div class="container-fluid px-4">
    <?php if($f = getFlash()): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show mb-4">
            <?= e($f['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0 fw-bold">👥 Directorio de Clientes</h4>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addClienteModal">
            <i class="bi bi-person-plus"></i> Nuevo Cliente
        </button>
    </div>

    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover align-middle mb-0">
                <thead>
                    <tr><th>Nombre Completo</th><th>Documento</th><th>Razón Social</th><th>Email</th><th>Teléfono</th><th>Estado</th><th class="text-end">Acciones</th></tr>
                </thead>
                <tbody>
                <?php foreach($clientes as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($c['nombre_completo']) ?></td>
                        <td><code class="small"><?= e($c['tipo_documento']) ?>: <?= e($c['documento'] ?: 'N/A') ?></code></td>
                        <td class="text-secondary"><?= e($c['razon_social'] ?? '-') ?></td>
                        <td><?= e($c['email']) ?></td>
                        <td><?= e($c['telefono'] ?: '-') ?></td>
                        <td><span class="badge-status <?= $c['estado_cuenta']=='activo'?'bg-active':'bg-inactive' ?>"><?= e($c['estado_cuenta']) ?></span></td>
                        <td class="text-end">
                            <!-- ✏️ BOTÓN EDITAR (Pasa datos al modal) -->
                            <button class="btn btn-sm btn-outline-primary me-1" 
                                    data-bs-toggle="modal" data-bs-target="#editClienteModal"
                                    data-id="<?= $c['id'] ?>"
                                    data-uid="<?= $c['usuario_id'] ?>"
                                    data-nombre="<?= e($c['nombre_completo']) ?>"
                                    data-email="<?= e($c['email']) ?>"
                                    data-telefono="<?= e($c['telefono'] ?? '') ?>"
                                    data-razon="<?= e($c['razon_social'] ?? '') ?>"
                                    onclick="openEditModal(this)" title="Editar">
                                <i class="bi bi-pencil"></i>
                            </button>
                            
                            <!-- 🗑️ BOTÓN ELIMINAR -->
                            <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este cliente permanentemente?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="cliente_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if(empty($clientes)): ?>
                    <tr><td colspan="7" class="text-center py-5 text-secondary">No hay clientes registrados aún.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 🟦 MODAL CREAR CLIENTE -->
<div class="modal fade" id="addClienteModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">📝 Registrar Cliente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nombre Completo *</label><input type="text" name="nombre" class="form-control" placeholder="Ej: Juan Pérez Mamani" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-4">
                        <label class="form-label">Tipo Doc.</label>
                        <select name="tipo_documento" class="form-select">
                            <option value="CI">CI</option><option value="NIT">NIT</option><option value="Pasaporte">Pasaporte</option>
                        </select>
                    </div>
                    <div class="col-8">
                        <label class="form-label">Número *</label>
                        <input type="text" name="documento" class="form-control" placeholder="Ej: 12345678" required>
                    </div>
                </div>
                <div class="mb-3"><label class="form-label">Razón Social / Empresa</label><input type="text" name="razon_social" class="form-control" placeholder="Opcional: Para facturación"></div>
                <div class="row g-3 mb-3">
                    <div class="col-6"><label class="form-label">Teléfono</label><input type="tel" name="telefono" class="form-control" placeholder="+591 7..."></div>
                    <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" placeholder="cliente@ejemplo.com"></div>
                </div>
                <div class="alert alert-info py-2 mb-0 small">
                    <i class="bi bi-info-circle me-1"></i> Se creará una cuenta con contraseña temporal: <code>123456</code>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success px-4">💾 Guardar Cliente</button>
            </div>
        </form>
    </div>
</div>

<!-- 🟨 MODAL EDITAR CLIENTE -->
<div class="modal fade" id="editClienteModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="cliente_id" id="edit_cliente_id">
            <input type="hidden" name="usuario_id" id="edit_usuario_id">
            <div class="modal-header">
                <h5 class="modal-title">✏️ Editar Cliente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nombre Completo *</label><input type="text" name="nombre" id="edit_nombre" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Email *</label><input type="email" name="email" id="edit_email" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Teléfono</label><input type="tel" name="telefono" id="edit_telefono" class="form-control"></div>
                <div class="mb-3"><label class="form-label">Razón Social</label><input type="text" name="razon_social" id="edit_razon" class="form-control"></div>
                <small class="text-secondary">* El documento no se puede modificar por seguridad.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary px-4">🔄 Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ✅ Poblado dinámico del modal de edición
function openEditModal(btn) {
    document.getElementById('edit_cliente_id').value = btn.dataset.id;
    document.getElementById('edit_usuario_id').value = btn.dataset.uid;
    document.getElementById('edit_nombre').value = btn.dataset.nombre;
    document.getElementById('edit_email').value = btn.dataset.email;
    document.getElementById('edit_telefono').value = btn.dataset.telefono;
    document.getElementById('edit_razon').value = btn.dataset.razon;
}
</script>
</body>
</html>