<?php
require_once __DIR__ . '/../../config/db.php';

$alertas = $pdo->query("
    SELECT p.id, p.nombre, v.talla, v.color, s.cantidad, suc.nombre as sucursal
    FROM stock s
    JOIN variantes v ON s.variante_id = v.id
    JOIN productos p ON v.producto_id = p.id
    JOIN sucursales suc ON s.sucursal_id = suc.id
    WHERE p.estado_sistema = 'activo' AND v.estado = 'activo' AND suc.estado = 'activo' AND s.cantidad < 2
    ORDER BY s.cantidad ASC, suc.nombre
")->fetchAll();

$prevSucursal = '';
foreach($alertas as $alerta): 
    if($prevSucursal !== $alerta['sucursal']):
        if($prevSucursal !== '') echo '</div>';
        echo '<div class="mb-3"><h6 class="text-info small mb-2">' . e($alerta['sucursal']) . '</h6>';
        $prevSucursal = $alerta['sucursal'];
    endif;
?>
<div class="alert alert-danger d-flex justify-content-between align-items-center mb-2" style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.4);">
    <div>
        <strong><?= e($alerta['nombre']) ?></strong>
        <small class="text-secondary ms-2"><?= e($alerta['talla']) ?> · <?= e($alerta['color']) ?></small>
    </div>
    <span class="badge bg-danger"><?= (int)$alerta['cantidad'] ?> unidades</span>
</div>
<?php endforeach; ?>
<?php if($prevSucursal !== '') echo '</div>'; ?>