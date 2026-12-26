<?php
declare(strict_types=1);
session_start();

// 🔐 Solo admin
if (!isset($_SESSION['user_id']) || ($_SESSION['user_tipo'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// =============================================================================
// 🔍 DETECCIÓN DINÁMICA DE COLUMNAS (a prueba de errores)
// =============================================================================
function existeColumna(PDO $pdo, string $tabla, string $columna): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = :tabla 
            AND COLUMN_NAME = :columna
        ");
        $stmt->execute([':tabla' => $tabla, ':columna' => $columna]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Exception $e) {
        return false;
    }
}

// Detectar columna de nombre en usuarios
$colNombreUsuario = null;
foreach (['nombre', 'full_name', 'nombre_completo', 'username', 'nombres', 'name'] as $posible) {
    if (existeColumna($pdo, 'usuarios', $posible)) {
        $colNombreUsuario = $posible;
        break;
    }
}

// Detectar columna de nombre en productos
$colNombreProducto = null;
foreach (['nombre', 'name', 'titulo'] as $posible) {
    if (existeColumna($pdo, 'productos', $posible)) {
        $colNombreProducto = $posible;
        break;
    }
}

// Detectar columna de nombre en sucursales
$colNombreSucursal = null;
foreach (['nombre', 'name', 'denominacion'] as $posible) {
    if (existeColumna($pdo, 'sucursales', $posible)) {
        $colNombreSucursal = $posible;
        break;
    }
}

// Detectar columnas opcionales en pedidos
$tieneTracking = existeColumna($pdo, 'pedidos', 'tracking_code');
$tieneActivo = existeColumna($pdo, 'pedidos', 'activo');
$tieneCliente = existeColumna($pdo, 'pedidos', 'cliente_id');
$tieneSucursal = existeColumna($pdo, 'pedidos', 'sucursal_id');

// =============================================================================
// ✅ EJECUTAR MIGRACIÓN
// =============================================================================
if (isset($_GET['confirmar']) && $_GET['confirmar'] === '1') {
    
    try {
        $pdo->beginTransaction();
        $movimientosCreados = 0;
        $errores = 0;
        $detallesErrores = [];

        // 1️⃣ Construir query dinámico según columnas que existen
        $select = "
            SELECT 
                p.id AS pedido_id,
                p.fecha,
                p.total,
                pd.id AS detalle_id,
                pd.cantidad,
                pd.precio_unitario,
                pd.subtotal,
                v.producto_id
        ";
        
        if ($tieneTracking) $select .= ", p.tracking_code";
        if ($colNombreUsuario && $tieneCliente) $select .= ", u.$colNombreUsuario AS cliente_nombre";
        if ($colNombreProducto) $select .= ", pr.$colNombreProducto AS producto_nombre";
        if ($colNombreSucursal && $tieneSucursal) $select .= ", s.$colNombreSucursal AS sucursal_nombre";

        $select .= "
            FROM pedidos p
            INNER JOIN pedido_detalles pd ON p.id = pd.pedido_id
            INNER JOIN variantes v ON pd.variante_id = v.id
        ";

        if ($colNombreProducto) $select .= "LEFT JOIN productos pr ON v.producto_id = pr.id ";
        if ($colNombreUsuario && $tieneCliente) $select .= "LEFT JOIN usuarios u ON p.cliente_id = u.id ";
        if ($colNombreSucursal && $tieneSucursal) $select .= "LEFT JOIN sucursales s ON p.sucursal_id = s.id ";

        if ($tieneActivo) $select .= "WHERE p.activo = 1 ";
        $select .= "ORDER BY p.fecha ASC, p.id ASC";

        $stmt = $pdo->query($select);
        $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 2️⃣ Preparar inserción
        $insertKardex = $pdo->prepare("
            INSERT INTO kardex 
            (producto_id, tipo_movimiento, cantidad, precio_unitario, total_movimiento, 
             entidad, referencia, descripcion, saldo_cantidad, saldo_valor, usuario_id, fecha)
            VALUES 
            (:producto_id, 'SALIDA', :cantidad, :precio_unitario, :total_movimiento,
             :entidad, :referencia, :descripcion, :saldo_cantidad, :saldo_valor, :usuario_id, :fecha)
        ");

        // 3️⃣ Procesar cada detalle
        $saldos = [];

        foreach ($pedidos as $ped) {
            $prodId = (int)($ped['producto_id'] ?? 0);
            $cant = (float)($ped['cantidad'] ?? 0);
            $precio = (float)($ped['precio_unitario'] ?? 0);
            $total = (float)($ped['subtotal'] ?? 0);

            if ($prodId === 0 || $cant <= 0) {
                $errores++;
                continue;
            }

            if (!isset($saldos[$prodId])) {
                $saldos[$prodId] = ['cantidad' => 0.0, 'valor' => 0.0];
            }

            $saldos[$prodId]['cantidad'] -= $cant;
            $saldos[$prodId]['valor'] -= $total;

            $referencia = $ped['tracking_code'] ?? ('PED-' . $ped['pedido_id']);
            $entidad = $ped['cliente_nombre'] ?? 'Cliente';
            $productoNombre = $ped['producto_nombre'] ?? 'Producto';

            try {
                $insertKardex->execute([
                    ':producto_id' => $prodId,
                    ':cantidad' => $cant,
                    ':precio_unitario' => $precio,
                    ':total_movimiento' => $total,
                    ':entidad' => $entidad,
                    ':referencia' => $referencia,
                    ':descripcion' => "Venta histórica migrada - {$productoNombre}",
                    ':saldo_cantidad' => $saldos[$prodId]['cantidad'],
                    ':saldo_valor' => $saldos[$prodId]['valor'],
                    ':usuario_id' => $_SESSION['user_id'],
                    ':fecha' => $ped['fecha']
                ]);
                $movimientosCreados++;
            } catch (Exception $e) {
                $errores++;
                $detallesErrores[] = "Pedido {$ped['pedido_id']}: " . $e->getMessage();
                error_log("Error migrando pedido {$ped['pedido_id']}: " . $e->getMessage());
            }
        }

        $pdo->commit();

        echo "<div style='padding:2rem; font-family: sans-serif; background:#0f172a; color:#f8fafc; min-height:100vh;'>";
        echo "<h2 style='color:#10b981;'>✅ Migración completada</h2>";
        echo "<p><strong>Movimientos creados:</strong> $movimientosCreados</p>";
        echo "<p><strong>Errores:</strong> $errores</p>";
        
        if (!empty($detallesErrores)) {
            echo "<h4>Detalles de errores:</h4><ul style='color:#f59e0b;'>";
            foreach (array_slice($detallesErrores, 0, 10) as $err) {
                echo "<li>$err</li>";
            }
            echo "</ul>";
        }
        
        echo "<p><a href='kardex.php' style='color:#3b82f6;'>Ver Kardex</a> | <a href='index.php' style='color:#3b82f6;'>Dashboard</a></p>";
        echo "</div>";
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        echo "<div style='padding:2rem; color:red; background:#0f172a;'>❌ Error: " . $e->getMessage() . "</div>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Migrar Kardex Histórico</title>
    <style>
        body { font-family: system-ui; background: #0f172a; color: #f8fafc; padding: 3rem; }
        .box { background: #1e293b; padding: 2rem; border-radius: 12px; max-width: 700px; margin: auto; border: 1px solid #334155; }
        h1 { color: #f59e0b; }
        .btn { display: inline-block; padding: 0.75rem 1.5rem; background: #ef4444; color: white; text-decoration: none; border-radius: 8px; margin-top: 1rem; }
        .btn-safe { background: #10b981; }
        .btn:hover { opacity: 0.9; }
        ul { color: #94a3b8; line-height: 1.8; }
        .info { background: #0f172a; padding: 1rem; border-radius: 8px; margin: 1rem 0; font-size: 0.9rem; }
        .info strong { color: #22d3ee; }
    </style>
</head>
<body>
    <div class="box">
        <h1>⚠️ Migrar datos históricos al Kardex</h1>
        <p>Este proceso leerá <strong>todos los pedidos existentes</strong> y creará movimientos de <code>SALIDA</code> en la tabla kardex.</p>
        
        <div class="info">
            <strong>🔍 Columnas detectadas en tu base de datos:</strong><br>
            • Usuarios: <strong><?= $colNombreUsuario ?? '⚠️ No encontrada' ?></strong><br>
            • Productos: <strong><?= $colNombreProducto ?? '⚠️ No encontrada' ?></strong><br>
            • Sucursales: <strong><?= $colNombreSucursal ?? '⚠️ No encontrada' ?></strong><br>
            • Tracking en pedidos: <strong><?= $tieneTracking ? '✅ Sí' : '❌ No' ?></strong><br>
            • Campo activo en pedidos: <strong><?= $tieneActivo ? '✅ Sí' : '❌ No' ?></strong>
        </div>

        <ul>
            <li>✅ Se respetarán las fechas originales de cada pedido</li>
            <li>✅ Se calcularán los saldos acumulados automáticamente</li>
            <li>✅ No fallará aunque falten columnas opcionales</li>
            <li>⚠️ <strong>Recomendación:</strong> Haz un respaldo de la BD antes</li>
        </ul>

        <p style="color: #f59e0b; font-weight: bold;">¿Deseas continuar?</p>

        <a href="?confirmar=1" class="btn">🚀 Sí, ejecutar migración</a>
        <a href="kardex.php" class="btn btn-safe" style="margin-left: 0.5rem;">← Cancelar</a>
    </div>
</body>
</html>