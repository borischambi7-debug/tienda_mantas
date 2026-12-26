<?php
declare(strict_types=1);
$baseDir = __DIR__ . '/../';
require_once $baseDir . 'config/db.php';
require_once $baseDir . 'includes/auth.php';
require_once $baseDir . 'includes/functions.php';
require_once __DIR__ . '/sin_helper.php';

requireRole(['admin', 'vendedor']);

// 🔒 Filtro por rol: vendedor solo ve pedidos que él creó
$where = "WHERE f.id IS NULL AND p.estado IN ('pendiente','confirmado','entregado')";
$params = [];
if ($_SESSION['user_tipo'] === 'vendedor') {
    $where .= " AND p.vendedor_id = ?";
    $params[] = $_SESSION['user_id'];
}
$sql = "SELECT p.id, p.total, c.nombre_completo, c.documento as nit, p.direccion_envio_id FROM pedidos p JOIN clientes c ON p.cliente_id = c.id LEFT JOIN facturas f ON f.pedido_id = p.id $where ORDER BY p.fecha DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pendientes = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generar'])) {
    verifyCSRF();
    $pedidoId = (int)$_POST['pedido_id'];
    $punto    = $_POST['punto_expedicion'];
    
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT p.total, c.documento as nit, c.nombre_completo FROM pedidos p JOIN clientes c ON p.cliente_id = c.id WHERE p.id = ?");
        $stmt->execute([$pedidoId]);
        $pedido = $stmt->fetch();
        
        $impuestos = calcularImpuestosSIN((float)$pedido['total']);
        $numero    = obtenerSiguienteNumero($pdo, $punto);
        $fecha     = date('Y-m-d');
        $codigo    = generarCodigoControl('2904002000003', $numero, $pedido['nit'] ?? '0', $fecha, (float)$pedido['total']);
        
        $pdo->prepare("INSERT INTO facturas (pedido_id, punto_expedicion, numero, fecha_emision, numero_autorizacion, codigo_control, subtotal, iva, total, estado) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'emitida')")
            ->execute([$pedidoId, $punto, $numero, $fecha, '2904002000003', $codigo, $impuestos['subtotal'], $impuestos['iva'], $pedido['total']]);
            
        $pdo->prepare("UPDATE pedidos SET estado = 'confirmado' WHERE id = ?")->execute([$pedidoId]);
        $pdo->commit();
        
        header("Location: ver.php?id=" . $pdo->lastInsertId() . "&nueva=1"); exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        setFlash('❌ Error al generar factura: ' . $e->getMessage(), 'danger');
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Generar Factura</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3"><span>🧾 Nueva Factura</span><a href="index.php" class="btn btn-outline-light btn-sm">🔙 Listado</a></nav>
<div class="container mt-4">
    <?php if($f=getFlash()): ?><div class="alert alert-<?=e($f['type'])?>"><?=e($f['msg'])?></div><?php endif; ?>
    <div class="card shadow-sm p-4">
        <h4>Seleccionar Pedido Pendiente</h4>
        <?php if(empty($pendientes)): ?><div class="alert alert-info">No hay pedidos pendientes de facturación.</div><?php else: ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="generar" value="1">
            <div class="mb-3"><label class="form-label">Pedido</label>
                <select name="pedido_id" class="form-select" required>
                    <?php foreach($pendientes as $p): ?>
                        <option value="<?= $p['id'] ?>">#<?= $p['id'] ?> | <?= e($p['nombre_completo']) ?> | <?= formatBOB((float)$p['total']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3"><label class="form-label">Punto de Expedición</label>
                <select name="punto_expedicion" class="form-select">
                    <option value="001">001 - Sucursal Central</option>
                    <option value="002">002 - Sucursal El Alto</option>
                </select>
            </div>
            <button type="submit" class="btn btn-success w-100">🖨️ Generar Factura Electrónica</button>
        </form>
        <?php endif; ?>
    </div>
</div></body></html>