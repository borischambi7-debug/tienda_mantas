<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
require_once __DIR__ . '/sin_helper.php';
requireRole(['admin', 'vendedor']);

// 📥 PROCESAR EMISIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['emitir'])) {
    verifyCSRF();
    $pedidoId = (int)$_POST['pedido_id'];
    
    // ✅ CORRECCIÓN: Se usa 'c.documento' (singular)
    $stmt = $pdo->prepare("SELECT p.id, p.total, p.fecha, c.nombre_completo, c.documento 
                           FROM pedidos p JOIN clientes c ON p.cliente_id = c.id WHERE p.id = ?");
    $stmt->execute([$pedidoId]);
    $pedido = $stmt->fetch();

    if (!$pedido) {
        setFlash('❌ Pedido no encontrado.', 'danger');
        header('Location: index.php'); exit;
    }

    $pdo->beginTransaction();
    try {
        // 1. Verificar si ya existe factura
        $check = $pdo->prepare("SELECT id FROM facturas WHERE pedido_id = ?");
        $check->execute([$pedidoId]);
        if ($check->fetch()) throw new Exception('Este pedido ya tiene una factura emitida.');

        // 2. Obtener siguiente número de factura
        $numStmt = $pdo->query("SELECT MAX(numero) as max_num FROM facturas");
        $siguienteNum = ($numStmt->fetchColumn() ?: 0) + 1;

        // 3. Calcular montos con float explícito
        $montoTotal = (float)$pedido['total'];
        $subtotal   = $montoTotal / 1.13;
        $iva        = $montoTotal - $subtotal;
        
        // 4. Generar Código de Control (Orden corregido: Auth, Nro, Fecha, NIT, Total)
        $nitCliente = $pedido['documento'] ?? '0';
        
        if (function_exists('generarCodigoControl')) {
            $codigoControl = generarCodigoControl(
                '1234567890',             // 1. Autorización
                $siguienteNum,            // 2. Número
                date('Y-m-d'),            // 3. Fecha
                $nitCliente,              // 4. NIT/CI
                $montoTotal               // 5. Total (FLOAT) - Argumento #5
            );
        } else {
            $codigoControl = 'A1B2-C3D4-E5F6'; // Fallback
        }
        $autorizacion = '123456789012345'; // Simulado
        
        // 5. Insertar Factura
        $sql = "INSERT INTO facturas (pedido_id, numero, fecha_emision, subtotal, iva, total, estado, codigo_control, numero_autorizacion, punto_expedicion) 
                VALUES (?, ?, ?, ?, ?, ?, 'emitida', ?, ?, '001')";
        $pdo->prepare($sql)->execute([
            $pedidoId, $siguienteNum, date('Y-m-d'), 
            $subtotal, $iva, $montoTotal, 
            $codigoControl, $autorizacion
        ]);
        
        $pdo->commit();
        
        $facturaId = $pdo->lastInsertId();
        setFlash('✅ Factura emitida correctamente.', 'success');
        header('Location: ver.php?id=' . $facturaId . '&nueva'); exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('❌ Error al emitir: ' . $e->getMessage(), 'danger');
    }
}

// 📋 LISTA DE PEDIDOS PENDIENTES DE FACTURAR
$pedidosPendientes = $pdo->query("SELECT p.id, p.total, p.fecha, c.nombre_completo 
                                  FROM pedidos p 
                                  JOIN clientes c ON p.cliente_id = c.id 
                                  WHERE p.estado = 'entregado' 
                                  AND p.id NOT IN (SELECT pedido_id FROM facturas)
                                  ORDER BY p.id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8"><title>Emitir Factura | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root { --bg-dark:#0f172a; --bg-card:rgba(255,255,255,0.04); --border-light:rgba(255,255,255,0.08); --text-primary:#f8fafc; --text-secondary:#94a3b8; --accent:#3b82f6; --success:#10b981; }
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .form-control,.form-select{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus,.form-select:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        .btn-primary{background:var(--accent);border:none;border-radius:8px;}
        .alert{border-radius:10px;border:none;} .alert-success{background:rgba(16,185,129,0.15);color:#34d399;} .alert-danger{background:rgba(239,68,68,0.15);color:#f87171;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">🧾 Emitir Factura</a>
        <a href="index.php" class="btn btn-sm btn-light"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>
</nav>

<div class="container px-4">
    <?php if($f=getFlash()):?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card-glass p-4">
                <h4 class="mb-4 fw-bold"><i class="bi bi-printer me-2"></i>Seleccionar Pedido a Facturar</h4>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="emitir" value="1">
                    
                    <?php if(empty($pedidosPendientes)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-check-circle display-4 text-secondary mb-3 d-block"></i>
                            <h5 class="text-white">¡Todo al día!</h5>
                            <p class="text-secondary">No hay pedidos entregados pendientes de facturación.</p>
                            <a href="index.php" class="btn btn-glass mt-2">Ver Facturas Emitidas</a>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label">Pedido / Cliente</label>
                            <select name="pedido_id" class="form-select form-select-lg" required>
                                <option value="">Seleccionar pedido entregado...</option>
                                <?php foreach($pedidosPendientes as $ped): ?>
                                    <option value="<?= $ped['id'] ?>">
                                        #<?= $ped['id'] ?> - <?= e($ped['nombre_completo']) ?> (<?= formatBOB((float)$ped['total']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="alert alert-warning py-2 small mb-4">
                            <i class="bi bi-info-circle"></i> Se generará el código de control oficial con los datos del cliente.
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-3 fs-5">
                            🖨️ Emitir Factura
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>