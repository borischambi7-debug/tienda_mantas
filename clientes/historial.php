<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
requireRole(['cliente']);

$uid = $_SESSION['user_id'];

// Obtener ID del cliente
$stmt = $pdo->prepare("SELECT id FROM clientes WHERE usuario_id = ?");
$stmt->execute([$uid]);
$clienteId = $stmt->fetchColumn();

if (!$clienteId) {
    setFlash('❌ No se encontró perfil de cliente.', 'danger');
    header('Location: index.php'); exit;
}

// 📦 Obtener todos los pedidos del cliente con nombre de sucursal
$qPedidos = "SELECT p.id, p.fecha, p.estado, p.total, p.notas, 
                    p.fecha_entrega, p.notificado_entrega, 
                    s.nombre as sucursal_nombre
             FROM pedidos p
             LEFT JOIN sucursales s ON p.sucursal_id = s.id
             WHERE p.cliente_id = ?
             ORDER BY p.fecha DESC";
$stmtPedidos = $pdo->prepare($qPedidos);
$stmtPedidos->execute([$clienteId]);
$pedidos = $stmtPedidos->fetchAll();

// 📝 Función para obtener detalles de un pedido
function getDetallesPedido($pdo, $pedidoId) {
    $q = "SELECT dp.cantidad, dp.precio_unitario, 
                 CONCAT(pr.nombre, ' (', v.talla, ' ', v.color, ')') as producto
          FROM detalle_pedidos dp
          JOIN variantes v ON dp.variante_id = v.id
          JOIN productos pr ON v.producto_id = pr.id
          WHERE dp.pedido_id = ?";
    $s = $pdo->prepare($q);
    $s->execute([$pedidoId]);
    return $s->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Pedidos | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #e2e8f0; min-height: 100vh; }
        .card-glass { background: rgba(255,255,255,0.05); backdrop-filter: blur(12px); border: 1px solid rgba(255,255,255,0.1); color: #fff; margin-bottom: 1.5rem; border-radius: 12px; overflow: hidden; }
        .card-glass .card-header { background: rgba(255,255,255,0.05); border-bottom: 1px solid rgba(255,255,255,0.1); }
        .status-badge { font-size: 0.85em; padding: 5px 10px; border-radius: 20px; }
        .bg-pendiente { background-color: #f59e0b; color: #000; }
        .bg-entregado { background-color: #10b981; color: #fff; box-shadow: 0 0 10px rgba(16, 185, 129, 0.4); }
        .bg-proceso { background-color: #3b82f6; color: #fff; }
        .timeline-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 8px; }
        .dot-green { background-color: #10b981; }
        .dot-gray { background-color: #6c757d; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark px-3 mb-4" style="background: rgba(0,0,0,0.3); backdrop-filter: blur(10px);">
    <span class="navbar-brand">📦 Historial de Compras | JHUNTITU</span>
    <a href="index.php" class="btn btn-outline-light btn-sm">🏠 Mi Cuenta</a>
</nav>

<div class="container mt-2">
    <?php if($f = getFlash()): ?>
        <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
    <?php endif; ?>

    <?php if(empty($pedidos)): ?>
        <div class="text-center py-5">
            <i class="bi bi-inbox display-1 text-muted"></i>
            <h3 class="mt-3">Aún no has realizado pedidos</h3>
            <p class="text-muted">Tus compras aparecerán aquí una vez que reserves productos.</p>
            <a href="reservar.php" class="btn btn-primary mt-2">🧶 Ver Productos</a>
        </div>
    <?php else: ?>
        
        <!-- ✅ LOOP DE PEDIDOS -->
        <?php foreach($pedidos as $ped): 
            $detalles = getDetallesPedido($pdo, $ped['id']);
            $esEntregado = ($ped['estado'] === 'entregado');
        ?>
        <div class="card-glass">
            <!-- Cabecera del Pedido -->
            <div class="card-header p-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-1">Pedido #<?= $ped['id'] ?></h5>
                    <small class="text-muted"><i class="bi bi-calendar"></i> <?= date('d M Y, H:i', strtotime($ped['fecha'])) ?></small>
                    <br><small class="text-info"><i class="bi bi-shop"></i> <?= e($ped['sucursal_nombre'] ?? 'Sin Sucursal') ?></small>
                </div>
                <div class="text-end">
                    <span class="status-badge <?= match($ped['estado']){ 
                        'entregado' => 'bg-entregado', 
                        'pendiente' => 'bg-pendiente', 
                        default => 'bg-proceso' 
                    } ?>">
                        <?= ucfirst($ped['estado']) ?>
                    </span>
                    <div class="mt-1 fw-bold fs-5"><?= formatBOB((float)$ped['total']) ?></div>
                </div>
            </div>

            <!-- Cuerpo del Pedido -->
            <div class="p-3">
                <!-- Alerta de Entregado -->
                <?php if($esEntregado): ?>
                    <div class="alert alert-success d-flex align-items-center py-2 mb-3" role="alert">
                        <i class="bi bi-check-circle-fill me-2 fs-4"></i>
                        <div>
                            <strong>¡Tu pedido ya ha sido entregado!</strong><br>
                            <small>Fecha de entrega: <?= date('d/m/Y H:i', strtotime($ped['fecha_entrega'])) ?></small>
                            <?php if($ped['notificado_entrega']): ?>
                                <span class="badge bg-dark text-white ms-2">Notificación Recibida</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Lista de Productos -->
                <h6 class="text-uppercase text-muted small fw-bold mb-2">Productos:</h6>
                <ul class="list-group list-group-flush mb-3 bg-transparent">
                    <?php foreach($detalles as $d): ?>
                        <li class="list-group-item bg-transparent text-white border-secondary d-flex justify-content-between">
                            <span>
                                <span class="timeline-dot <?= $esEntregado ? 'dot-green' : 'dot-gray' ?>"></span>
                                <?= e($d['producto']) ?>
                            </span>
                            <span class="fw-bold"><?= $d['cantidad'] ?> x <?= formatBOB((float)$d['precio_unitario']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <!-- Botón de Acción (Si no está entregado) -->
                <?php if(!$esEntregado): ?>
                    <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top border-secondary">
                        <small class="text-muted">Retira en tienda: <?= e($ped['sucursal_nombre'] ?? 'Consultar') ?></small>
                        <a href="checkout.php" class="btn btn-sm btn-outline-primary">🛒 Continuar Comprando</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>