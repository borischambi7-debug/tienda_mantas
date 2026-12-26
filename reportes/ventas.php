<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/export_helper.php';
requireRole(['admin']);

// 📅 Filtros
$inicio = $_GET['inicio'] ?? date('Y-m-01');
$fin    = $_GET['fin'] ?? date('Y-m-d');
$estado = $_GET['estado'] ?? '';

// ✅ CORRECCIÓN: Unimos con clientes (cv) para obtener nombre del vendedor. Fallback a email.
$sql = "SELECT p.id, p.fecha, p.total, p.estado, 
               c.nombre_completo as cliente, 
               COALESCE(cv.nombre_completo, u.email) as vendedor 
        FROM pedidos p 
        JOIN clientes c ON p.cliente_id = c.id 
        LEFT JOIN usuarios u ON p.vendedor_id = u.id 
        LEFT JOIN clientes cv ON u.id = cv.usuario_id 
        WHERE DATE(p.fecha) BETWEEN ? AND ?";
$params = [$inicio, $fin];
if ($estado) { $sql .= " AND p.estado = ?"; $params[] = $estado; }
$sql .= " ORDER BY p.fecha DESC LIMIT 200";

$stmt = $pdo->prepare($sql); $stmt->execute($params); $pedidos = $stmt->fetchAll();

// 📥 Exportar CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    descargarCSV('ventas_detalle', ['ID','Fecha','Cliente','Vendedor','Total (BOB)','Estado'], 
        array_map(fn($p)=>[
            $p['id'], 
            date('d/m/Y H:i',strtotime($p['fecha'])), 
            $p['cliente'], 
            $p['vendedor']?:'Sistema', 
            number_format((float)$p['total'],2,'.',''), 
            $p['estado']
        ], $pedidos));
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Reporte Ventas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3"><span>📈 Reporte de Ventas</span><a href="index.php" class="btn btn-outline-light btn-sm">🔙 Volver</a></nav>
<div class="container mt-4">
    <form class="row g-2 mb-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Desde</label><input type="date" name="inicio" class="form-control" value="<?=e($inicio)?>"></div>
        <div class="col-md-3"><label class="form-label">Hasta</label><input type="date" name="fin" class="form-control" value="<?=e($fin)?>"></div>
        <div class="col-md-3"><label class="form-label">Estado</label>
            <select name="estado" class="form-select">
                <option value="">Todos</option>
                <option value="pendiente" <?= $estado=='pendiente'?'selected':'' ?>>Pendiente</option>
                <option value="confirmado" <?= $estado=='confirmado'?'selected':'' ?>>Confirmado</option>
                <option value="entregado" <?= $estado=='entregado'?'selected':'' ?>>Entregado</option>
                <option value="cancelado" <?= $estado=='cancelado'?'selected':'' ?>>Cancelado</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary">🔍 Filtrar</button>
            <a href="?inicio=<?=e($inicio)?>&fin=<?=e($fin)?>&estado=<?=e($estado)?>&export=csv" class="btn btn-success">📥 CSV</a>
        </div>
    </form>
    <div class="table-responsive bg-white p-3 rounded shadow-sm">
        <table class="table table-hover align-middle">
            <thead><tr><th>#</th><th>Fecha</th><th>Cliente</th><th>Vendedor</th><th>Total</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach($pedidos as $p): ?>
                <tr>
                    <td>P<?= $p['id'] ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($p['fecha'])) ?></td>
                    <td><?= e($p['cliente']) ?></td>
                    <td><?= e($p['vendedor'] ?? 'Sistema') ?></td>
                    <td><?= formatBOB((float)$p['total']) ?></td>
                    <td><span class="badge bg-<?= match($p['estado']){'pendiente'=>'warning','confirmado'=>'primary','entregado'=>'success','cancelado'=>'danger',default=>'secondary'} ?>"><?= e($p['estado']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if(empty($pedidos)): ?><div class="alert alert-info text-center">No se encontraron ventas en el rango seleccionado.</div><?php endif; ?>
    </div>
</div></body></html>