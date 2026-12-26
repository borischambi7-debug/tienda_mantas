<?php
declare(strict_types=1);
session_start();

// 🔐 Verificar autenticación y rol
if (!isset($_SESSION['user_id']) || ($_SESSION['user_tipo'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// =============================================================================
// ✅ FILTROS
// =============================================================================
$desde = $_GET['desde'] ?? date('Y-m-01');
$hasta = $_GET['hasta'] ?? date('Y-m-t');
$producto_id = $_GET['producto'] ?? '';
$tipo_movimiento = $_GET['tipo'] ?? '';

// Validar formato de fechas
$desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) ? $desde : date('Y-m-01');
$hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) ? $hasta : date('Y-m-t');

// =============================================================================
// ✅ LISTA DE PRODUCTOS PARA EL FILTRO
// =============================================================================
$productosLista = [];
try {
    $productosLista = $pdo->query("
        SELECT id, nombre FROM productos 
        WHERE estado_sistema='activo' 
        ORDER BY nombre ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error cargando productos: " . $e->getMessage());
}

// =============================================================================
// ✅ SALDO INICIAL (antes del rango de fechas)
// =============================================================================
$saldoInicial = 0.0;
$saldoValorInicial = 0.0;
try {
    $sql = "SELECT 
        COALESCE(SUM(
            CASE WHEN tipo_movimiento = 'INGRESO' THEN cantidad 
                 WHEN tipo_movimiento = 'SALIDA' THEN -cantidad 
                 ELSE 0 END
        ), 0) AS saldo_cant,
        COALESCE(SUM(
            CASE WHEN tipo_movimiento = 'INGRESO' THEN saldo_valor 
                 WHEN tipo_movimiento = 'SALIDA' THEN -saldo_valor 
                 ELSE 0 END
        ), 0) AS saldo_val
    FROM kardex 
    WHERE fecha < :desde";
    
    $params = [':desde' => $desde . ' 00:00:00'];
    
    if (!empty($producto_id)) {
        $sql .= " AND producto_id = :producto";
        $params[':producto'] = (int)$producto_id;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $saldoInicial = (float)$stmt->fetchColumn(0);
    $saldoValorInicial = (float)$stmt->fetchColumn(1);
} catch (Exception $e) {
    error_log("Error saldo inicial: " . $e->getMessage());
    $saldoInicial = 0.0;
    $saldoValorInicial = 0.0;
}

// =============================================================================
// ✅ CONSULTA DE MOVIMIENTOS DEL RANGO
// =============================================================================
$movimientos = [];
try {
    $sql = "
        SELECT 
            k.id,
            k.fecha,
            k.tipo_movimiento,
            k.cantidad,
            k.precio_unitario,
            k.total_movimiento,
            k.referencia,
            k.descripcion,
            k.entidad,
            k.saldo_cantidad,
            k.saldo_valor,
            p.nombre AS producto_nombre
        FROM kardex k
        LEFT JOIN productos p ON k.producto_id = p.id
        WHERE DATE(k.fecha) BETWEEN :desde AND :hasta
    ";
    
    $params = [':desde' => $desde, ':hasta' => $hasta];
    
    if (!empty($producto_id)) {
        $sql .= " AND k.producto_id = :producto";
        $params[':producto'] = (int)$producto_id;
    }
    
    if (!empty($tipo_movimiento)) {
        $sql .= " AND k.tipo_movimiento = :tipo";
        $params[':tipo'] = $tipo_movimiento;
    }
    
    $sql .= " ORDER BY k.fecha ASC, k.id ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error movimientos kardex: " . $e->getMessage());
    $movimientos = [];
}

// =============================================================================
// ✅ RESUMEN (con casting a float)
// =============================================================================
$totalUnidades = 0.0;
$totalValor = 0.0;
foreach ($movimientos as $m) {
    $totalUnidades += (float)($m['cantidad'] ?? 0);
    $totalValor += (float)($m['total_movimiento'] ?? 0);
}

// Productos activos
try {
    $productosActivos = (int)($pdo->query("SELECT COUNT(*) FROM productos WHERE estado_sistema='activo'")->fetchColumn() ?: 0);
} catch (Exception $e) {
    $productosActivos = 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kardex & Inventario | JHUNTITU Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-card: rgba(30, 41, 59, 0.6);
            --border: rgba(255, 255, 255, 0.1);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --accent: #3b82f6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --cyan: #22d3ee;
            --radius: 14px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            padding: 1.5rem;
        }
        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .topbar h1 {
            font-size: 1.4rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }
        .btn-action {
            background: var(--bg-card);
            border: 1px solid var(--border);
            color: var(--text-primary);
            padding: 0.5rem 1rem;
            border-radius: 10px;
            font-weight: 500;
            font-size: 0.9rem;
            text-decoration: none;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        .btn-action:hover {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
            transform: translateY(-2px);
        }

        /* Filtros */
        .filters {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.25rem;
            margin-bottom: 1.5rem;
        }
        .filters label {
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-bottom: 0.35rem;
            display: block;
        }
        .filters input, .filters select {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            border-radius: 8px;
            padding: 0.55rem 0.75rem;
            width: 100%;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        .filters input:focus, .filters select:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }
        .btn-filter {
            background: var(--accent);
            color: #fff;
            border: none;
            padding: 0.55rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            height: 100%;
            align-self: flex-end;
        }
        .btn-filter:hover { background: var(--cyan); transform: translateY(-2px); }

        /* Tarjetas resumen */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.25rem;
            text-align: center;
            transition: var(--transition);
        }
        .stat-card:hover {
            border-color: var(--accent);
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.15);
        }
        .stat-card .val {
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        .stat-card .lbl {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }
        .stat-card.green .val { color: var(--success); }
        .stat-card.cyan .val { color: var(--cyan); }
        .stat-card.yellow .val { color: var(--warning); }
        .stat-card.white .val { color: var(--text-primary); }

        /* Tabla */
        .table-wrapper {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
        }
        .table {
            margin: 0;
            color: var(--text-primary);
        }
        .table thead th {
            background: rgba(255, 255, 255, 0.03);
            border-bottom: 1px solid var(--border) !important;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
            font-weight: 600;
            padding: 0.9rem 1rem;
        }
        .table tbody td {
            border-bottom: 1px solid var(--border);
            padding: 0.85rem 1rem;
            font-size: 0.88rem;
            vertical-align: middle;
        }
        .table tbody tr { transition: var(--transition); }
        .table tbody tr:hover { background: rgba(59, 130, 246, 0.08); }
        .table tbody tr:last-child td { border-bottom: none; }

        .badge-ingreso {
            background: rgba(16, 185, 129, 0.15);
            color: var(--success);
            padding: 0.3rem 0.7rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        .badge-salida {
            background: rgba(239, 68, 68, 0.15);
            color: var(--danger);
            padding: 0.3rem 0.7rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        .badge-ajuste {
            background: rgba(245, 158, 11, 0.15);
            color: var(--warning);
            padding: 0.3rem 0.7rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
        .badge-transferencia {
            background: rgba(59, 130, 246, 0.15);
            color: var(--accent);
            padding: 0.3rem 0.7rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }
        .saldo-final {
            font-weight: 700;
            color: var(--cyan);
        }
        .text-empty {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--text-secondary);
        }
        .text-empty i { font-size: 2.5rem; display: block; margin-bottom: 0.75rem; opacity: 0.4; }

        /* Impresión */
        @media print {
            body { background: #fff !important; color: #000 !important; padding: 0; }
            .topbar, .filters, .btn-action { display: none !important; }
            .stat-card, .table-wrapper { 
                background: #fff !important; 
                border: 1px solid #ccc !important; 
                color: #000 !important; 
            }
            .table thead th, .table tbody td { 
                color: #000 !important; 
                border-color: #ccc !important; 
            }
            .stat-card .val, .stat-card .lbl { color: #000 !important; }
            .badge-ingreso, .badge-salida, .badge-ajuste, .badge-transferencia { 
                background: #f0f0f0 !important; 
                color: #000 !important; 
                border: 1px solid #999 !important; 
            }
        }
    </style>
</head>
<body>

    <div class="topbar">
        <h1><i class="bi bi-journal-text" style="color: var(--cyan);"></i> Kardex & Inventario</h1>
        <div class="d-flex gap-2">
            <button class="btn-action" onclick="window.print()">
                <i class="bi bi-printer"></i> Imprimir
            </button>
            <a href="index.php" class="btn-action">
                <i class="bi bi-house-door"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- 🔍 FILTROS -->
    <form class="filters" method="GET">
        <div class="row g-3 align-items-end">
            <div class="col-md-2">
                <label>Desde</label>
                <input type="date" name="desde" value="<?= e($desde) ?>">
            </div>
            <div class="col-md-2">
                <label>Hasta</label>
                <input type="date" name="hasta" value="<?= e($hasta) ?>">
            </div>
            <div class="col-md-4">
                <label>Producto</label>
                <select name="producto">
                    <option value="">Todos los productos</option>
                    <?php foreach($productosLista as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= $producto_id == $p['id'] ? 'selected' : '' ?>>
                            <?= e($p['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label>Tipo de Movimiento</label>
                <select name="tipo">
                    <option value="">Todos</option>
                    <option value="INGRESO" <?= $tipo_movimiento === 'INGRESO' ? 'selected' : '' ?>>📥 Ingreso</option>
                    <option value="SALIDA" <?= $tipo_movimiento === 'SALIDA' ? 'selected' : '' ?>>📤 Salida</option>
                    <option value="AJUSTE" <?= $tipo_movimiento === 'AJUSTE' ? 'selected' : '' ?>>⚙️ Ajuste</option>
                    <option value="TRANSFERENCIA" <?= $tipo_movimiento === 'TRANSFERENCIA' ? 'selected' : '' ?>>🔄 Transferencia</option>
                </select>
            </div>
            <div class="col-md-1">
                <button type="submit" class="btn-filter">
                    <i class="bi bi-funnel"></i>
                </button>
            </div>
        </div>
    </form>

    <!-- 📊 RESUMEN -->
    <div class="stats-row">
        <div class="stat-card green">
            <div class="val">
                <i class="bi bi-arrow-down-circle"></i> 
                <?= number_format((float)$totalUnidades, 2) ?>
            </div>
            <div class="lbl">Unidades Movidas</div>
        </div>
        <div class="stat-card cyan">
            <div class="val">Bs. <?= number_format((float)$totalValor, 2) ?></div>
            <div class="lbl">Valor Total Movido</div>
        </div>
        <div class="stat-card yellow">
            <div class="val"><i class="bi bi-box-seam"></i> <?= (int)$productosActivos ?></div>
            <div class="lbl">Productos Activos</div>
        </div>
        <div class="stat-card white">
            <div class="val"><?= date('d M Y', strtotime($hasta)) ?></div>
            <div class="lbl">Fecha de Corte</div>
        </div>
    </div>

    <!-- 📋 TABLA DE MOVIMIENTOS -->
    <div class="table-wrapper">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Producto</th>
                        <th>Referencia</th>
                        <th>Tipo</th>
                        <th>Entidad</th>
                        <th class="text-end">Cant.</th>
                        <th class="text-end">Precio Unit.</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Saldo Cant.</th>
                        <th class="text-end">Saldo Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($movimientos)): ?>
                        <tr>
                            <td colspan="10" class="text-empty">
                                <i class="bi bi-inbox"></i>
                                No hay movimientos en este rango.<br>
                                <small style="color: var(--text-secondary);">
                                    💡 Los movimientos se generan automáticamente al crear ventas (SALIDA) o compras (INGRESO).
                                </small>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($movimientos as $m): 
                            // ✅ CASTING EXPLÍCITO a float
                            $cant = (float)($m['cantidad'] ?? 0);
                            $precio = (float)($m['precio_unitario'] ?? 0);
                            $total = (float)($m['total_movimiento'] ?? 0);
                            $saldoCant = (float)($m['saldo_cantidad'] ?? 0);
                            $saldoVal = (float)($m['saldo_valor'] ?? 0);
                            $tipoMov = strtoupper($m['tipo_movimiento'] ?? '');
                        ?>
                        <tr>
                            <td><?= e(date('d/m/Y H:i', strtotime($m['fecha']))) ?></td>
                            <td><strong><?= e($m['producto_nombre'] ?? '—') ?></strong></td>
                            <td>
                                <small style="color: var(--text-secondary);">
                                    <?= e($m['referencia'] ?? '—') ?>
                                </small>
                            </td>
                            <td>
                                <?php if($tipoMov === 'INGRESO'): ?>
                                    <span class="badge-ingreso">Ingreso</span>
                                <?php elseif($tipoMov === 'SALIDA'): ?>
                                    <span class="badge-salida">Salida</span>
                                <?php elseif($tipoMov === 'AJUSTE'): ?>
                                    <span class="badge-ajuste">Ajuste</span>
                                <?php elseif($tipoMov === 'TRANSFERENCIA'): ?>
                                    <span class="badge-transferencia">Transferencia</span>
                                <?php else: ?>
                                    <span class="text-secondary"><?= e($tipoMov) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small style="color: var(--text-secondary);">
                                    <?= e($m['entidad'] ?? '—') ?>
                                </small>
                            </td>
                            <td class="text-end">
                                <?= $tipoMov === 'SALIDA' ? '-' : '+' ?>
                                <?= number_format($cant, 2) ?>
                            </td>
                            <td class="text-end">Bs. <?= number_format($precio, 2) ?></td>
                            <td class="text-end">Bs. <?= number_format($total, 2) ?></td>
                            <td class="text-end saldo-final">
                                <?= number_format($saldoCant, 2) ?>
                            </td>
                            <td class="text-end" style="color: var(--warning); font-weight: 600;">
                                Bs. <?= number_format($saldoVal, 2) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>