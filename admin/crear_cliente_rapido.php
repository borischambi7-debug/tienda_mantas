<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['admin', 'vendedor']);

$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    $nombre = trim($_POST['nombre']);
    $email  = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL) ?: null;
    $doc    = trim($_POST['documento']);
    $tel    = trim($_POST['telefono']);
    
    $pdo->beginTransaction();
    try {
        // Si tiene email, crea usuario. Si no, crea un usuario genérico para evitar errores FK
        $passHash = $email ? password_hash('123456', PASSWORD_DEFAULT) : password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $emailU   = $email ?: 'temp_' . bin2hex(random_bytes(4)) . '@sistema.bo';
        
        $pdo->prepare("INSERT INTO usuarios (email, password_hash, tipo, estado) VALUES (?, ?, 'cliente', 'activo')")
            ->execute([$emailU, $passHash]);
        $uid = $pdo->lastInsertId();
        
        $pdo->prepare("INSERT INTO clientes (usuario_id, nombre_completo, documento, telefono, condicion_pago) 
                       VALUES (?, ?, ?, ?, 'contado')")
            ->execute([$uid, $nombre, $doc ?: null, $tel]);
            
        $pdo->commit();
        $success = '✅ Cliente registrado correctamente.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = (strpos($e->getMessage(), '1062') !== false) ? '❌ Email o documento ya existe.' : '❌ Error al registrar.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Registro Rápido Cliente</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3"><span>👤 Registro Rápido (Mostrador)</span><a href="../index.php" class="btn btn-outline-light btn-sm">🏠 Portal</a></nav>
<div class="container mt-4">
    <div class="card shadow-sm p-4" style="max-width:500px;margin:auto">
        <h4 class="mb-3">Nuevo Cliente</h4>
        <?php if($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <?php if($success): ?>
            <div class="alert alert-success"><?= e($success) ?></div>
            <a href="../vendedores/crear_pedido.php" class="btn btn-success w-100">🛒 Ir a Nueva Venta</a>
            <a href="crear_cliente_rapido.php" class="btn btn-outline-secondary w-100 mt-2">➕ Registrar Otro</a>
        <?php else: ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="mb-2"><label class="form-label">Nombre Completo</label><input type="text" name="nombre" class="form-control" required></div>
            <div class="mb-2"><label class="form-label">Documento (CI/NIT)</label><input type="text" name="documento" class="form-control" required></div>
            <div class="mb-2"><label class="form-label">Teléfono</label><input type="tel" name="telefono" class="form-control"></div>
            <div class="mb-3"><label class="form-label">Email (Opcional)</label><input type="email" name="email" class="form-control" placeholder="Para facturas y reservas"></div>
            <button type="submit" class="btn btn-primary w-100">💾 Registrar Cliente</button>
        </form>
        <?php endif; ?>
    </div>
</div>
</body></html>