<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$action = $_POST['action'] ?? '';
$error = '';
$success = '';

// 🔐 Verificación OTP (AJAX)
if ($action === 'verify_otp') {
    $email = trim($_POST['email'] ?? '');
    $otp = trim($_POST['otp'] ?? '');
    $stmt = $pdo->prepare("SELECT id, codigo_verificacion FROM usuarios WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && $user['codigo_verificacion'] === $otp) {
        $pdo->prepare("UPDATE usuarios SET email_verificado = 1, codigo_verificacion = NULL, verificado_en = NOW() WHERE id = ?")->execute([$user['id']]);
        registrarAuditoria('OTP_VERIFIED', 'usuarios', $user['id']);
        echo json_encode(['success' => true, 'msg' => '✅ Correo verificado exitosamente.']);
    } else {
        echo json_encode(['success' => false, 'msg' => '❌ Código incorrecto o expirado.']);
    }
    exit;
}

// 🔄 Toggle Estado
if ($action === 'toggle_status') {
    $id = (int)$_POST['id'];
    $stmt = $pdo->prepare("SELECT estado_sistema FROM usuarios WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    $newStatus = $current === 'activo' ? 'inactivo' : 'activo';
    $pdo->prepare("UPDATE usuarios SET estado_sistema = ? WHERE id = ?")->execute([$newStatus, $id]);
    registrarAuditoria('TOGGLE_STATUS', 'usuarios', $id, ['estado' => $current], ['estado' => $newStatus]);
    echo json_encode(['success' => true, 'status' => $newStatus]);
    exit;
}

// 📸 Función para procesar subida de foto
function procesarFotoPerfil($file, $userId) {
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) return null;
    
    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    $maxSize = 2 * 1024 * 1024; // 2MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('⚠️ Solo se permiten imágenes JPG, PNG o WebP.');
    }
    if ($file['size'] > $maxSize) {
        throw new Exception('⚠️ La imagen no debe superar los 2MB.');
    }
    
    $uploadDir = __DIR__ . '/../uploads/usuarios/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destination = $uploadDir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return 'uploads/usuarios/' . $filename;
    }
    throw new Exception('❌ Error al guardar la imagen.');
}

// 💾 Crear / Actualizar Usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['create', 'update'])) {
    verifyCSRF();
    
    // 1. Capturar campos separados
    $nombre           = trim($_POST['nombre'] ?? '');
    $apellido_paterno = trim($_POST['apellido_paterno'] ?? '');
    $apellido_materno = trim($_POST['apellido_materno'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $telefono         = trim($_POST['telefono'] ?? '');
    $direccion        = trim($_POST['direccion'] ?? '');
    $persona_contacto = trim($_POST['persona_contacto'] ?? '');
    $tipo             = $_POST['tipo'] ?? 'cliente';
    $nit_ci           = trim($_POST['nit_ci'] ?? '0');
    $sucursal_id      = (isset($_POST['sucursal_id']) && (int)$_POST['sucursal_id'] > 0) ? (int)$_POST['sucursal_id'] : null;
    $password         = $_POST['password'] ?? '';
    $estado           = $_POST['estado'] ?? 'activo';
    $id               = (int)($_POST['id'] ?? 0);

    // 2. Normalizar: primera letra MAYÚSCULA, resto minúscula
    $nombre           = mb_convert_case($nombre, MB_CASE_TITLE, 'UTF-8');
    $apellido_paterno = mb_convert_case($apellido_paterno, MB_CASE_TITLE, 'UTF-8');
    $apellido_materno = mb_convert_case($apellido_materno, MB_CASE_TITLE, 'UTF-8');

    // 3. Concatenar para la BD
    $nombre_completo = $nombre . ' ' . $apellido_paterno . ' ' . $apellido_materno;

    // 4. Validaciones con mensajes ESPECÍFICOS por campo
    if (empty($nombre) || empty($apellido_paterno) || empty($email)) {
        $error = '⚠️ Nombre, apellido paterno y correo son obligatorios.';
    }
    elseif (strlen($nombre) < 2) {
        $error = '⚠️ El nombre debe tener al menos 2 caracteres.';
    }
    elseif (!preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $nombre)) {
        $error = '⚠️ El nombre debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (strlen($apellido_paterno) < 2) {
        $error = '⚠️ El apellido paterno debe tener al menos 2 caracteres.';
    }
    elseif (!preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $apellido_paterno)) {
        $error = '⚠️ El apellido paterno debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (!empty($apellido_materno) && strlen($apellido_materno) < 2) {
        $error = '⚠️ El apellido materno debe tener al menos 2 caracteres.';
    }
    elseif (!empty($apellido_materno) && !preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $apellido_materno)) {
        $error = '⚠️ El apellido materno debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '⚠️ El correo electrónico no es válido (ej: usuario@dominio.com).';
    }
    elseif (!preg_match('/^\d{5,10}$/', $nit_ci) && $nit_ci !== '0') {
        $error = '⚠️ El carnet debe contener SOLO números, entre 5 y 10 dígitos (ej: 14984198).';
    }
    elseif (!empty($telefono) && !preg_match('/^\+?\d{8,15}$/', $telefono)) {
        $error = '⚠️ El teléfono debe ser solo números, 8 a 15 dígitos. Con código de país: +59177712345';
    }
    elseif ($action === 'create' && empty($password)) {
        $error = '⚠️ La contraseña es obligatoria para nuevos usuarios.';
    }
    elseif (!empty($password)) {
        if (strlen($password) < 8) {
            $error = '⚠️ La contraseña debe tener al menos 8 caracteres.';
        }
        elseif (!preg_match('/[A-Z]/', $password)) {
            $error = '⚠️ La contraseña debe contener al menos una MAYÚSCULA.';
        }
        elseif (!preg_match('/[a-z]/', $password)) {
            $error = '⚠️ La contraseña debe contener al menos una minúscula.';
        }
        elseif (!preg_match('/\d/', $password)) {
            $error = '⚠️ La contraseña debe contener al menos un NÚMERO.';
        }
        elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $error = '⚠️ La contraseña debe contener al menos un SÍMBOLO (ej: @#$%&).';
        }
    }

    if (empty($error)) {
        try {
            $pdo->beginTransaction();

            if ($action === 'create') {
                $pass_hash = password_hash($password, PASSWORD_DEFAULT);
                $otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

                // 📸 Procesar foto si se subió
                $fotoPath = null;
                if (!empty($_FILES['foto_perfil']['name'])) {
                    $fotoPath = procesarFotoPerfil($_FILES['foto_perfil'], 0);
                }

                // 1️⃣ INSERTAR EN USUARIOS
                $stmt = $pdo->prepare("INSERT INTO usuarios (nombre_completo, email, telefono, direccion, persona_contacto, tipo, sucursal_id, password_hash, foto_perfil, estado, estado_sistema, codigo_verificacion, email_verificado, nit_ci, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo', ?, 0, ?, NOW())");
                $stmt->execute([$nombre_completo, $email, $telefono, $direccion, $persona_contacto, $tipo, $sucursal_id, $pass_hash, $fotoPath, $estado, $otp, $nit_ci]);
                $usuario_id = (int)$pdo->lastInsertId();

                // Si se subió foto, actualizar con el ID correcto
                if ($fotoPath) {
                    $newFilename = $usuario_id . '_' . explode('_', basename($fotoPath))[1];
                    $newPath = str_replace(basename($fotoPath), $newFilename, $fotoPath);
                    if (file_exists(__DIR__ . '/../' . $fotoPath)) {
                        rename(__DIR__ . '/../' . $fotoPath, __DIR__ . '/../' . $newPath);
                    }
                    $pdo->prepare("UPDATE usuarios SET foto_perfil = ? WHERE id = ?")->execute([$newPath, $usuario_id]);
                }

                // 2️⃣ SI ES CLIENTE, INSERTAR TAMBIÉN EN CLIENTES
                if ($tipo === 'cliente') {
                    $tipo_documento = 'CI';
                    if (preg_match('/^\d{10,12}$/', $nit_ci)) {
                        $tipo_documento = 'NIT';
                    } elseif (strlen($nit_ci) <= 10 && ctype_digit($nit_ci)) {
                        $tipo_documento = 'CI';
                    } elseif (preg_match('/^[A-Z0-9]+$/i', $nit_ci)) {
                        $tipo_documento = 'Pasaporte';
                    }
                    $stmt_cliente = $pdo->prepare("INSERT INTO clientes (usuario_id, nombre_completo, documento, tipo_documento, telefono, razon_social, puntos_fidelidad, creado_en, actualizado_en) VALUES (?, ?, ?, ?, ?, NULL, 0, NOW(), NOW())");
                    $stmt_cliente->execute([$usuario_id, $nombre_completo, $nit_ci, $tipo_documento, $telefono]);
                }

                $success = "✅ Usuario creado correctamente.";
                if ($tipo === 'cliente') $success .= " <br>✅ Registro de cliente creado automáticamente.";
                registrarAuditoria('CREATE', 'usuarios', $usuario_id, null, ['email' => $email, 'tipo' => $tipo]);
                
            } else {
                //  ACTUALIZAR
                $stmt_ant = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
                $stmt_ant->execute([$id]);
                $oldData = $stmt_ant->fetch();
                $oldTipo = $oldData['tipo'];
                $fotoActual = $oldData['foto_perfil'] ?? null;

                // Construir consulta UPDATE dinámicamente
                $updateFields = [
                    "nombre_completo = ?",
                    "telefono = ?",
                    "direccion = ?",
                    "persona_contacto = ?",
                    "tipo = ?",
                    "sucursal_id = ?",
                    "estado = ?",
                    "nit_ci = ?",
                    "fecha_modificacion = NOW()"
                ];
                $params = [$nombre_completo, $telefono, $direccion, $persona_contacto, $tipo, $sucursal_id, $estado, $nit_ci];

                // Agregar password si se proporcionó
                if (!empty($password)) {
                    $updateFields[] = "password_hash = ?";
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }

                // Agregar email si cambió
                if ($oldData['email'] !== $email) {
                    $updateFields[] = "email = ?";
                    $updateFields[] = "email_verificado = 0";
                    $updateFields[] = "codigo_verificacion = ?";
                    $otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
                    $params[] = $email;
                    $params[] = $otp;
                }

                // 📸 Procesar nueva foto si se subió
                if (!empty($_FILES['foto_perfil']['name'])) {
                    $nuevaFoto = procesarFotoPerfil($_FILES['foto_perfil'], $id);
                    $updateFields[] = "foto_perfil = ?";
                    $params[] = $nuevaFoto;
                    
                    // Eliminar foto anterior si existe
                    if ($fotoActual && file_exists(__DIR__ . '/../' . $fotoActual)) {
                        @unlink(__DIR__ . '/../' . $fotoActual);
                    }
                }

                // Agregar WHERE
                $params[] = $id;
                
                $sql = "UPDATE usuarios SET " . implode(", ", $updateFields) . " WHERE id = ?";
                $pdo->prepare($sql)->execute($params);

                // 2️⃣ GESTIONAR TABLA CLIENTES
                if ($tipo === 'cliente') {
                    $tipo_documento = 'CI';
                    if (preg_match('/^\d{10,12}$/', $nit_ci)) $tipo_documento = 'NIT';
                    elseif (strlen($nit_ci) <= 10 && ctype_digit($nit_ci)) $tipo_documento = 'CI';
                    elseif (preg_match('/^[A-Z0-9]+$/i', $nit_ci)) $tipo_documento = 'Pasaporte';

                    $stmt_check = $pdo->prepare("SELECT id FROM clientes WHERE usuario_id = ?");
                    $stmt_check->execute([$id]);
                    $clienteExistente = $stmt_check->fetch();

                    if ($clienteExistente) {
                        $pdo->prepare("UPDATE clientes SET nombre_completo=?, documento=?, tipo_documento=?, telefono=?, actualizado_en=NOW() WHERE usuario_id=?")
                            ->execute([$nombre_completo, $nit_ci, $tipo_documento, $telefono, $id]);
                    } else {
                        $pdo->prepare("INSERT INTO clientes (usuario_id, nombre_completo, documento, tipo_documento, telefono, razon_social, puntos_fidelidad, creado_en, actualizado_en) VALUES (?, ?, ?, ?, ?, NULL, 0, NOW(), NOW())")
                            ->execute([$id, $nombre_completo, $nit_ci, $tipo_documento, $telefono]);
                    }
                } else {
                    if ($oldTipo === 'cliente') {
                        $pdo->prepare("DELETE FROM clientes WHERE usuario_id = ?")->execute([$id]);
                    }
                }

                $success = "✅ Usuario actualizado correctamente.";
                registrarAuditoria('UPDATE', 'usuarios', $id, $oldData, $_POST);
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = '❌ ' . $e->getMessage();
        }
    }
}

// 🗑️ Eliminar foto de perfil (AJAX)
if ($action === 'delete_foto') {
    $id = (int)$_POST['id'];
    verifyCSRF();
    try {
        $stmt = $pdo->prepare("SELECT foto_perfil FROM usuarios WHERE id = ?");
        $stmt->execute([$id]);
        $foto = $stmt->fetchColumn();
        
        if ($foto && file_exists(__DIR__ . '/../' . $foto)) {
            @unlink(__DIR__ . '/../' . $foto);
        }
        $pdo->prepare("UPDATE usuarios SET foto_perfil = NULL WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 📋 Listado de Usuarios
$search = trim($_GET['q'] ?? '');
$filtro_rol = $_GET['rol'] ?? 'todos';

$sql = "SELECT u.id, u.nombre_completo, u.email, u.telefono, u.nit_ci, u.tipo, u.estado, u.estado_sistema, u.email_verificado, u.foto_perfil, s.nombre as sucursal
        FROM usuarios u
        LEFT JOIN sucursales s ON u.sucursal_id = s.id
        WHERE 1=1";
$params = [];
if ($search) { $sql .= " AND (u.nombre_completo LIKE ? OR u.email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filtro_rol !== 'todos') { $sql .= " AND u.tipo = ?"; $params[] = $filtro_rol; }
$sql .= " ORDER BY u.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$usuarios = $stmt->fetchAll();
$sucursales = $pdo->query("SELECT id, nombre FROM sucursales WHERE estado='activo' ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Gestión de Usuarios | JHUNTITU</title>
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
        .badge-verificado{background:rgba(16,185,129,0.2);color:#34d399;border:1px solid rgba(16,185,129,0.4);}
        .badge-pendiente{background:rgba(245,158,11,0.2);color:#fbbf24;border:1px solid rgba(245,158,11,0.4);}
        
        .user-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border-light); }
        .user-avatar-placeholder { width: 40px; height: 40px; border-radius: 50%; background: var(--accent); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 600; font-size: 0.9rem; }
        
        .modal-content { background-color: #1e293b !important; border: 1px solid rgba(255,255,255,0.1) !important; color: #f8fafc !important; border-radius: 16px !important; }
        .modal-header { background-color: rgba(15,23,42,0.6) !important; border-bottom: 1px solid rgba(255,255,255,0.1) !important; border-radius: 16px 16px 0 0 !important; }
        .modal-footer { background-color: rgba(15,23,42,0.4) !important; border-top: 1px solid rgba(255,255,255,0.1) !important; border-radius: 0 0 16px 16px !important; }
        .modal-title { color: #ffffff !important; font-weight: 600; }
        .modal-content .btn-close { filter: invert(1) !important; }
        .modal-content .form-control, .modal-content .form-select, .modal-content textarea {
            background-color: rgba(255,255,255,0.08) !important;
            border: 1px solid rgba(255,255,255,0.15) !important;
            color: #ffffff !important;
            border-radius: 8px !important;
        }
        .modal-content .form-control:focus, .modal-content .form-select:focus, .modal-content textarea:focus {
            background-color: rgba(255,255,255,0.12) !important;
            border-color: #3b82f6 !important;
            color: #ffffff !important;
            box-shadow: 0 0 0 0.25rem rgba(59,130,246,0.25) !important;
        }
        .modal-content .form-control::placeholder { color: #94a3b8 !important; }
        .modal-content label { color: #cbd5e1 !important; font-weight: 500; margin-bottom: 0.3rem; }
        .modal-content hr { border-color: rgba(255,255,255,0.1) !important; }
        .modal-content .btn-glass { background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; }
        .modal-content .btn-glass:hover { background: rgba(255,255,255,0.15); color: #fff; }
        
        .foto-preview-container { text-align: center; margin-bottom: 1rem; }
        .foto-preview { width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 3px solid var(--accent); margin: 0 auto 0.5rem; background: var(--bg-card); }
        .foto-placeholder { width: 120px; height: 120px; border-radius: 50%; background: var(--accent); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 2.5rem; margin: 0 auto 0.5rem; }
        .foto-upload-label { display: inline-block; padding: 0.5rem 1rem; background: var(--accent); color: #fff; border-radius: 8px; cursor: pointer; font-size: 0.9rem; transition: 0.2s; }
        .foto-upload-label:hover { background: var(--accent-hover); }
        .foto-upload-input { display: none; }
        .foto-remove-btn { background: var(--danger); color: #fff; border: none; border-radius: 50%; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 1rem; margin-top: 0.5rem; }
        .foto-remove-btn:hover { background: #dc2626; }
        .foto-help { font-size: 0.8rem; color: var(--text-secondary); margin-top: 0.5rem; }
        
        .password-requirements{font-size:0.75rem;color:var(--text-secondary);margin-top:5px;}
        .password-requirements span{display:block;}
        .password-requirements span.valid{color:var(--success);}
        .error-msg{color:var(--danger);font-size:0.8rem;display:none;margin-top:5px;}
        .is-invalid+.error-msg{display:block;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">👥 Gestión de Usuarios</a>
        <a href="index.php" class="btn btn-sm btn-outline-light">Volver</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <?php if($error): ?><div class="alert alert-danger alert-dismissible fade show"><?=e($error)?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success alert-dismissible fade show"><?=e($success)?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <!-- 🔍 Filtros y Búsqueda -->
    <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
        <form method="GET" class="d-flex gap-2 flex-grow-1 flex-wrap">
            <input type="text" name="q" class="form-control" placeholder="🔍 Buscar nombre o correo..." value="<?=e($search)?>" style="min-width:200px; flex-grow:1;">
            <select name="rol" class="form-select" style="width:140px;">
                <option value="todos" <?= $filtro_rol=='todos'?'selected':'' ?>>Todos</option>
                <option value="admin" <?= $filtro_rol=='admin'?'selected':'' ?>>👑 Admin</option>
                <option value="vendedor" <?= $filtro_rol=='vendedor'?'selected':'' ?>>💼 Vendedor</option>
                <option value="cliente" <?= $filtro_rol=='cliente'?'selected':'' ?>>👤 Cliente</option>
            </select>
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
        </form>
        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openCreateModal()"><i class="bi bi-person-plus"></i> Nuevo Usuario</button>
    </div>

    <!-- 📋 Tabla Responsiva -->
    <div class="card-glass p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead><tr><th>Foto</th><th>Usuario</th><th>Contacto</th><th>NIT/CI</th><th>Rol</th><th>Sucursal</th><th>Estado</th><th>Verificado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                <?php foreach($usuarios as $u): 
                    $roleBadge = match($u['tipo']){ 'admin'=>'bg-danger', 'vendedor'=>'bg-primary', 'cliente'=>'bg-secondary', default=>'bg-secondary' };
                    $statusClass = $u['estado_sistema']==='activo' ? 'badge-success' : 'badge-secondary';
                    $inicial = strtoupper(substr(trim($u['nombre_completo'] ?? 'U'), 0, 1));
                ?>
                <tr>
                    <td>
                        <?php if(!empty($u['foto_perfil']) && file_exists(__DIR__ . '/../' . $u['foto_perfil'])): ?>
                            <img src="../<?= e($u['foto_perfil']) ?>" alt="Foto" class="user-avatar">
                        <?php else: ?>
                            <div class="user-avatar-placeholder"><?= e($inicial) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="fw-semibold"><?=e($u['nombre_completo'] ?? 'Sin nombre')?></div>
                        <small class="text-secondary"><?=e($u['email'])?></small>
                    </td>
                    <td>
                        <div class="small"><i class="bi bi-phone text-secondary"></i> <?=e($u['telefono'] ?? '-')?></div>
                        <div class="small"><i class="bi bi-geo-alt text-secondary"></i> <?=e($u['direccion'] ?? '-')?></div>
                    </td>
                    <td><span class="badge bg-secondary"><?= e($u['nit_ci'] ?? '0') ?></span></td>
                    <td><span class="badge <?= $roleBadge ?>"><?=ucfirst($u['tipo'])?></span></td>
                    <td><?=e($u['sucursal'] ?? 'Sin asignar')?></td>
                    <td><span class="badge <?= $statusClass ?>"><?=ucfirst($u['estado_sistema'])?></span></td>
                    <td>
                        <?php if($u['email_verificado']): ?>
                            <span class="badge badge-verificado">✅ Verificado</span>
                        <?php else: ?>
                            <span class="badge badge-pendiente">⏳ Pendiente</span>
                            <a href="javascript:void(0)" class="btn btn-xs btn-link p-0 text-info" onclick="openOtpModal('<?=e($u['email'])?>', <?= $u['id'] ?>)">Verificar</a>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-primary" onclick='openEditModal(<?= json_encode($u, JSON_HEX_QUOT|JSON_HEX_APOS) ?>)' data-bs-toggle="modal" data-bs-target="#userModal"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-sm btn-warning toggle-status" data-id="<?= $u['id'] ?>" title="Activar/Desactivar"><i class="bi bi-toggle-on"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($usuarios)): ?><tr><td colspan="9" class="text-center py-4 text-secondary">No se encontraron usuarios.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 🔹 MODAL CREAR/EDITAR USUARIO -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" id="formAction" value="create">
            <input type="hidden" name="id" id="formId" value="">
            
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle"><i class="bi bi-person-plus-fill me-2 text-info"></i>Nuevo Usuario</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <!-- 📸 Sección de Foto de Perfil -->
                <div class="foto-preview-container">
                    <div id="fotoPreviewContainer">
                        <div class="foto-placeholder" id="fotoPlaceholder">👤</div>
                    </div>
                    <label class="foto-upload-label" for="inpFotoPerfil">
                        <i class="bi bi-camera me-1"></i> Cambiar Foto
                    </label>
                    <input type="file" name="foto_perfil" id="inpFotoPerfil" class="foto-upload-input" accept="image/jpeg,image/png,image/webp">
                    <button type="button" class="foto-remove-btn" id="btnRemoveFoto" style="display:none;" onclick="removeFoto()">
                        <i class="bi bi-x"></i>
                    </button>
                    <div class="foto-help">JPG/PNG/WebP • Máx 2MB</div>
                </div>
                
                <!-- Nombre y apellidos en 3 campos separados -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label">Nombre *</label>
                        <input type="text" name="nombre" id="inpNombre" class="form-control" placeholder="Ej: Juan" minlength="2" required>
                        <div class="error-msg">⚠️ El nombre debe comenzar con mayúscula y contener solo letras.</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Apellido Paterno *</label>
                        <input type="text" name="apellido_paterno" id="inpApellidoPaterno" class="form-control" placeholder="Ej: Pérez" minlength="2" required>
                        <div class="error-msg">⚠️ El apellido paterno debe comenzar con mayúscula y contener solo letras.</div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Apellido Materno</label>
                        <input type="text" name="apellido_materno" id="inpApellidoMaterno" class="form-control" placeholder="Ej: García" minlength="2">
                        <div class="error-msg">⚠️ El apellido materno debe comenzar con mayúscula y contener solo letras.</div>
                    </div>
                </div>
                
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">📧 Correo Electrónico *</label>
                        <input type="email" name="email" id="inpEmail" class="form-control" placeholder="tu@email.com" required>
                        <div class="error-msg">⚠️ Debe ser un correo válido.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">🆔 NIT / CI / Pasaporte *</label>
                        <input type="text" name="nit_ci" id="inpNitCi" class="form-control" placeholder="Ej: 14984198" maxlength="10" pattern="\d{5,10}" inputmode="numeric" required>
                        <small class="text-secondary">Necesario para facturación electrónica</small>
                        <div class="error-msg">⚠️ Solo números, entre 5 y 10 dígitos.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">📱 Teléfono</label>
                        <input type="tel" name="telefono" id="inpTelefono" class="form-control" placeholder="Ej: +59177712345" maxlength="15" pattern="\+?\d{8,15}" inputmode="tel">
                        <div class="error-msg">⚠️ Solo números, 8-15 dígitos. Con código: +59177712345</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">👤 Persona de Contacto</label>
                        <input type="text" name="persona_contacto" id="inpPersona" class="form-control">
                    </div>
                    <div class="col-12">
                        <label class="form-label">📍 Dirección</label>
                        <textarea name="direccion" id="inpDireccion" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">🔐 Rol / Tipo *</label>
                        <select name="tipo" id="inpTipo" class="form-select" required>
                            <option value="cliente">👤 Cliente</option>
                            <option value="vendedor">💼 Vendedor</option>
                            <option value="admin">👑 Administrador</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">🏢 Sucursal Asignada</label>
                        <select name="sucursal_id" id="inpSucursal" class="form-select">
                            <option value="0">Sin asignar</option>
                            <?php foreach($sucursales as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nombre']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">⚙️ Estado</label>
                        <select name="estado" id="inpEstado" class="form-select">
                            <option value="activo">✅ Activo</option>
                            <option value="pendiente">⏳ Pendiente</option>
                            <option value="suspendido">⛔ Suspendido</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <hr>
                        <label class="form-label">🔒 <span id="lblPassword">Contraseña</span></label>
                        <input type="password" name="password" id="inpPassword" class="form-control" placeholder="Mínimo 8 caracteres" minlength="8">
                        <div class="password-requirements">
                            <span id="req-length">⚪ Mínimo 8 caracteres</span>
                            <span id="req-upper">⚪ Una MAYÚSCULA</span>
                            <span id="req-lower">⚪ Una minúscula</span>
                            <span id="req-number">⚪ Un número</span>
                            <span id="req-symbol">⚪ Un símbolo (@#$%&)</span>
                        </div>
                        <div class="error-msg">⚠️ La contraseña no cumple los requisitos.</div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-glass" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Cancelar</button>
                <button type="submit" class="btn btn-success px-4"><i class="bi bi-save me-1"></i>Guardar Usuario</button>
            </div>
        </form>
    </div>
</div>

<!-- 🔹 MODAL VERIFICACIÓN OTP -->
<div class="modal fade" id="otpModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content text-center">
            <div class="modal-header justify-content-center border-0 pb-0">
                <h5 class="modal-title">🛡️ Verificar Correo</h5>
                <button type="button" class="btn-close position-absolute end-0 me-3" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="text-secondary mb-1">Ingresa el código de 6 dígitos enviado a:</p>
                <p class="fw-bold text-white mb-3" id="otpEmailDisplay"></p>
                <input type="text" id="otpInput" class="form-control text-center fw-bold fs-3 mb-3" maxlength="6" placeholder="000000" inputmode="numeric" style="letter-spacing: 0.5rem; background: rgba(255,255,255,0.08) !important; color: #fff !important; border: 1px solid rgba(255,255,255,0.2) !important;">
                <button class="btn btn-primary w-100" onclick="verifyOtp()">✅ Verificar Código</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// 📸 Vista previa de foto de perfil
const inpFoto = document.getElementById('inpFotoPerfil');
const fotoPreviewContainer = document.getElementById('fotoPreviewContainer');
const fotoPlaceholder = document.getElementById('fotoPlaceholder');
const btnRemoveFoto = document.getElementById('btnRemoveFoto');

inpFoto.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file && file.type.match('image.*')) {
        const reader = new FileReader();
        reader.onload = function(event) {
            fotoPreviewContainer.innerHTML = `<img src="${event.target.result}" class="foto-preview" id="fotoPreview">`;
            btnRemoveFoto.style.display = 'flex';
        };
        reader.readAsDataURL(file);
    }
});

function removeFoto() {
    inpFoto.value = '';
    fotoPreviewContainer.innerHTML = '<div class="foto-placeholder" id="fotoPlaceholder">👤</div>';
    btnRemoveFoto.style.display = 'none';
}

// Validación de contraseña en tiempo real
const passwordInput = document.getElementById('inpPassword');
passwordInput.addEventListener('input', function() {
    const val = this.value;
    document.getElementById('req-length').className = val.length >= 8 ? 'valid' : '';
    document.getElementById('req-length').textContent = (val.length >= 8 ? '✅' : '⚪') + ' Mínimo 8 caracteres';
    document.getElementById('req-upper').className = /[A-Z]/.test(val) ? 'valid' : '';
    document.getElementById('req-upper').textContent = (/[A-Z]/.test(val) ? '✅' : '⚪') + ' Una MAYÚSCULA';
    document.getElementById('req-lower').className = /[a-z]/.test(val) ? 'valid' : '';
    document.getElementById('req-lower').textContent = (/[a-z]/.test(val) ? '✅' : '⚪') + ' Una minúscula';
    document.getElementById('req-number').className = /\d/.test(val) ? 'valid' : '';
    document.getElementById('req-number').textContent = (/\d/.test(val) ? '✅' : '⚪') + ' Un número';
    document.getElementById('req-symbol').className = /[^A-Za-z0-9]/.test(val) ? 'valid' : '';
    document.getElementById('req-symbol').textContent = (/[^A-Za-z0-9]/.test(val) ? '✅' : '⚪') + ' Un símbolo (@#$%&)';
});

// Auto-capitalizar primera letra mientras escribe
['inpNombre', 'inpApellidoPaterno', 'inpApellidoMaterno'].forEach(id => {
    const input = document.getElementById(id);
    if (input) {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/\b\w/g, l => l.toUpperCase());
        });
    }
});

// Filtros para carnet y teléfono
const nitCiInput = document.getElementById('inpNitCi');
const telefonoInput = document.getElementById('inpTelefono');

nitCiInput.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g, '');
});

telefonoInput.addEventListener('input', function() {
    if(this.value.length === 0 || this.value[0] !== '+') {
        this.value = this.value.replace(/\D/g, '');
    } else {
        this.value = '+' + this.value.substring(1).replace(/\D/g, '');
    }
});

// Funciones del modal
function openCreateModal() {
    document.getElementById('formAction').value = 'create';
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-person-plus-fill me-2 text-info"></i>Nuevo Usuario';
    document.getElementById('formId').value = '';
    document.getElementById('inpNombre').value = '';
    document.getElementById('inpApellidoPaterno').value = '';
    document.getElementById('inpApellidoMaterno').value = '';
    document.getElementById('inpEmail').value = '';
    document.getElementById('inpNitCi').value = '';
    document.getElementById('inpTelefono').value = '';
    document.getElementById('inpDireccion').value = '';
    document.getElementById('inpPersona').value = '';
    document.getElementById('inpTipo').value = 'cliente';
    document.getElementById('inpSucursal').value = '0';
    document.getElementById('inpEstado').value = 'activo';
    document.getElementById('inpPassword').value = '';
    document.getElementById('inpPassword').required = true;
    document.getElementById('lblPassword').textContent = 'Contraseña *';
    removeFoto();
}

function openEditModal(user) {
    document.getElementById('formAction').value = 'update';
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil-square me-2 text-warning"></i>Editar Usuario #' + user.id;
    document.getElementById('formId').value = user.id;
    
    // Dividir nombre_completo en 3 campos
    const nombreCompleto = user.nombre_completo || '';
    const partes = nombreCompleto.split(' ');
    document.getElementById('inpNombre').value = partes[0] || '';
    document.getElementById('inpApellidoPaterno').value = partes[1] || '';
    document.getElementById('inpApellidoMaterno').value = partes.slice(2).join(' ') || '';
    
    document.getElementById('inpEmail').value = user.email;
    document.getElementById('inpNitCi').value = user.nit_ci || '0';
    document.getElementById('inpTelefono').value = user.telefono || '';
    document.getElementById('inpDireccion').value = user.direccion || '';
    document.getElementById('inpPersona').value = user.persona_contacto || '';
    document.getElementById('inpTipo').value = user.tipo;
    document.getElementById('inpSucursal').value = user.sucursal_id || '0';
    document.getElementById('inpEstado').value = user.estado;
    document.getElementById('inpPassword').value = '';
    document.getElementById('inpPassword').required = false;
    document.getElementById('lblPassword').textContent = 'Nueva Contraseña (dejar vacío para mantener)';
    
    // 📸 Cargar foto existente si tiene
    if (user.foto_perfil) {
        const imgPath = '../' + user.foto_perfil;
        fotoPreviewContainer.innerHTML = `<img src="${imgPath}" class="foto-preview" id="fotoPreview">`;
        btnRemoveFoto.style.display = 'flex';
    } else {
        removeFoto();
    }
}

// Toggle Estado
document.querySelectorAll('.toggle-status').forEach(btn => {
    btn.addEventListener('click', function() {
        if(!confirm('¿Cambiar estado de este usuario?')) return;
        const id = this.dataset.id;
        const fd = new FormData(); fd.append('action', 'toggle_status'); fd.append('id', id); fd.append('csrf_token', '<?= $_SESSION['csrf_token'] ?? '' ?>');
        fetch(window.location.href, {method:'POST', body:fd}).then(r=>r.json()).then(d=>{
            if(d.success) location.reload();
        });
    });
});

// OTP Logic
function openOtpModal(email, userId) {
    document.getElementById('otpEmailDisplay').textContent = email;
    document.getElementById('otpInput').value = '';
    new bootstrap.Modal(document.getElementById('otpModal')).show();
}

function verifyOtp() {
    const code = document.getElementById('otpInput').value.trim();
    if(code.length !== 6) { alert('El código debe tener 6 dígitos'); return; }
    
    const fd = new FormData();
    fd.append('action', 'verify_otp');
    fd.append('email', document.getElementById('otpEmailDisplay').textContent);
    fd.append('otp', code);
    fd.append('csrf_token', '<?= $_SESSION['csrf_token'] ?? '' ?>');

    fetch(window.location.href, {method:'POST', body:fd})
    .then(r=>r.json())
    .then(d=>{
        alert(d.msg);
        if(d.success) {
            bootstrap.Modal.getInstance(document.getElementById('otpModal')).hide();
            location.reload();
        }
    });
}
</script>
</body>
</html>