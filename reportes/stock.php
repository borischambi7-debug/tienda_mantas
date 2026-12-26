<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/export_helper.php';
requireRole(['admin']);

$cat = $_GET['cat'] ?? '';
$sql = "SELECT v.sku, p.nombre, c.nombre as categoria, s.cantidad as stock_fisico, COALESCE(r.reservado,0) as reservado, 
               (s.cantidad - COALESCE(r.reservado,0)) as disponible, p.precio_base, v.estado_fisico 
        FROM stock s JOIN variantes v ON s.variante_id=v.id JOIN productos p ON v.producto_id=p.id 
        LEFT JOIN categorias c ON p.categoria_id=c.id
        LEFT JOIN (SELECT variante_id, SUM(cantidad) as reservado FROM reservas WHERE estado='pendiente_pago' GROUP BY variante_id) r ON v.id=r.variante_id
        WHERE s.almacen_id=1";
$params = [];
if ($cat) { $sql .= " AND c.id = ?"; $params[] = $cat; }
$sql .= " ORDER BY p.nombre";
$stmt = $pdo->prepare($sql); $stmt->execute($params); $items = $stmt->fetchAll();

if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    descargarCSV('inventario', ['SKU','Producto','Categoría','Estado Físico','Físico','Reservado','Disponible','Precio','Valor Total'],
        array_map(fn($i)=>[
            $i['sku'], $i['nombre'], $i['categoria'], 
            str_replace('_',' ',ucfirst($i['estado_fisico'])),
            $i['stock_fisico'], $i['reservado'], $i['disponible'], 
            number_format((float)$i['precio_base'],2,'.',''), 
            number_format((float)($i['disponible']*$i['precio_base']),2,'.','')
        ], $items));
}

$categorias = $pdo->query("SELECT id, nombre FROM categorias ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Reporte Stock</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3"><span>📦 Reporte de Inventario</span><a href="index.php" class="btn btn-outline-light btn-sm">🔙 Volver</a></nav>
<div class="container mt-4">
    <form class="row g-2 mb-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Categoría</label>
            <select name="cat" class="form-select"><option value="">Todas</option><?php foreach($categorias as $c): ?><option value="<?= $c['id'] ?>" <?= $cat==$c['id']?'selected':'' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">🔍 Filtrar</button>
            <a href="?cat=<?=e($cat)?>&export=csv" class="btn btn-success">📥 CSV</a>
        </div>
    </form>
    <div class="table-responsive bg-white p-3 rounded shadow-sm">
        <table class="table table-hover align-middle"><thead><tr><th>SKU</th><th>Producto</th><th>Categoría</th><th>Estado Físico</th><th>Físico</th><th>Reservado</th><th>Disponible</th><th>Valor (BOB)</th></tr></thead>
        <tbody><?php foreach($items as $i): $valor = $i['disponible']*$i['precio_base']; ?><tr class="<?= $i['disponible']<=5?'table-danger':'' ?>">
            <td><code><?= e($i['sku']) ?></code></td><td><?= e($i['nombre']) ?></td><td><?= e($i['categoria']?:'-') ?></td>
            <td><span class="badge bg-<?= match($i['estado_fisico']){
                'listo_venta'=>'success', 'en_taller'=>'warning', 'en_transito'=>'info', 
                'con_defecto'=>'danger', 'devuelto'=>'dark', 'mantenimiento'=>'primary', default=>'secondary'
            } ?>"><?= str_replace('_',' ',ucfirst($i['estado_fisico'])) ?></span></td>
            <td><?= $i['stock_fisico'] ?></td><td><?= $i['reservado'] ?></td><td><?= $i['disponible'] ?></td><td><?= formatBOB((float)$valor) ?></td></tr>
        <?php endforeach; ?></tbody></table>
    </div>
</div></body></html>