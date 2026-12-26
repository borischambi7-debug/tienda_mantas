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
// 🔍 OBTENER PRODUCTO POR DEFECTO (para usar como fallback)
// =============================================================================
$productoDefault = $pdo->query("
    SELECT p.id, v.id AS variante_id, p.nombre, p.precio_base 
    FROM productos p
    INNER JOIN variantes v ON p.id = v.producto_id
    WHERE p.estado_sistema = 'activo' AND v.estado = 'activo'
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$productoDefault) {
    die("<div style='padding:2rem; color:#ef4444; font-family: sans-serif;'>❌ No hay productos activos con variantes. Primero crea productos y variantes en el sistema.</div>");
}

// =============================================================================
// ✅ EJECUTAR REPARACIÓN
// =============================================================================
if (isset($_GET['ejecutar']) && $_GET['ejecutar'] === '1') {
    
    try {
        $pdo->beginTransaction();
        $detallesCreados = 0;
        $errores = 0;

        // 1️⃣ Obtener pedidos que NO tienen detalles (huérfanos)
        $sql = "
            SELECT p.id, p.total, p.fecha, p.tracking_code
            FROM pedidos p
            LEFT JOIN pedido_detalles pd ON p.id = pd.pedido_id
            WHERE pd.id IS NULL
            ORDER BY p.id ASC
        ";

        $stmt = $pdo->query($sql);
        $pedidosSinDetalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 2️⃣ Preparar la inserción (✅ SIN la columna 'subtotal')
        $insertDetalle = $pdo->prepare("
            INSERT INTO pedido_detalles 
            (pedido_id, variante_id, cantidad, precio_unitario)
            VALUES (:pedido_id, :variante_id, :cantidad, :precio_unitario)
        ");

        // 3️⃣ Procesar cada pedido y crear su detalle
        foreach ($pedidosSinDetalles as $pedido) {
            $totalPedido = (float)$pedido['total'];
            $precioUnit = (float)$productoDefault['precio_base'];
            
            // Calcular cantidad basada en el total del pedido
            $cantidad = $precioUnit > 0 ? (int)round($totalPedido / $precioUnit) : 1;
            if ($cantidad < 1) $cantidad = 1;

            try {
                $insertDetalle->execute([
                    ':pedido_id' => (int)$pedido['id'],
                    ':variante_id' => (int)$productoDefault['variante_id'],
                    ':cantidad' => $cantidad,
                    ':precio_unitario' => $precioUnit
                    // ✅ 'subtotal' se omite aquí. MySQL lo calculará solo.
                ]);
                $detallesCreados++;
            } catch (Exception $e) {
                $errores++;
                error_log("Error creando detalle para pedido {$pedido['id']}: " . $e->getMessage());
            }
        }

        $pdo->commit();

        // Mostrar resultado
        echo "<!DOCTYPE html><html><head><title>Reparación Completada</title>";
        echo "<style>
            body { font-family: system-ui; background: #0f172a; color: #f8fafc; padding: 3rem; }
            .box { background: #1e293b; padding: 2rem; border-radius: 12px; max-width: 600px; margin: auto; border: 1px solid #334155; }
            h1 { color: #10b981; }
            .btn { display: inline-block; padding: 0.75rem 1.5rem; background: #3b82f6; color: white; text-decoration: none; border-radius: 8px; margin-top: 1rem; }
            .btn:hover { opacity: 0.9; }
            ul { color: #94a3b8; line-height: 1.8; }
        </style></head><body>
        <div class='box'>
            <h1>✅ Reparación completada</h1>
            <ul>
                <li><strong>Detalles creados:</strong> $detallesCreados</li>
                <li><strong>Errores:</strong> $errores</li>
                <li><strong>Producto usado como base:</strong> " . e($productoDefault['nombre']) . " (Bs. " . number_format((float)$productoDefault['precio_base'], 2) . ")</li>
            </ul>
            <p style='color: #f59e0b; font-size: 0.9rem;'>
                ⚠️ Nota: Los detalles se generaron de forma genérica para que el Kardex pueda funcionar. 
                Puedes editarlos manualmente si necesitas precisión exacta en cada pedido.
            </p>
            <a href='diagnosticar_kardex.php' class='btn'>🔍 Ver Diagnóstico</a>
            <a href='migrar_kardex.php' class='btn' style='background:#10b981;'>🚀 Migrar a Kardex</a>
            <a href='index.php' class='btn' style='background:#64748b;'>← Dashboard</a>
        </div></body></html>";
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        echo "<div style='padding:2rem; color:#ef4444; background:#0f172a; font-family: sans-serif;'>❌ Error fatal: " . $e->getMessage() . "</div>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Reparar Detalles de Pedidos</title>
    <style>
        body { font-family: system-ui; background: #0f172a; color: #f8fafc; padding: 3rem; }
        .box { background: #1e293b; padding: 2rem; border-radius: 12px; max-width: 700px; margin: auto; border: 1px solid #334155; }
        h1 { color: #f59e0b; }
        .btn { display: inline-block; padding: 0.75rem 1.5rem; background: #ef4444; color: white; text-decoration: none; border-radius: 8px; margin-top: 1rem; }
        .btn-safe { background: #10b981; }
        .btn:hover { opacity: 0.9; }
        ul { color: #94a3b8; line-height: 1.8; }
        .info { background: #0f172a; padding: 1rem; border-radius: 8px; margin: 1rem 0; font-size: 0.9rem; border-left: 4px solid #3b82f6; }
        .info strong { color: #22d3ee; }
        .warn { background: rgba(245, 158, 11, 0.1); border-left: 4px solid #f59e0b; padding: 1rem; border-radius: 8px; margin: 1rem 0; color: #fbbf24; }
    </style>
</head>
<body>
    <div class="box">
        <h1>🔧 Reparar Detalles de Pedidos</h1>
        
        <div class="warn">
            <strong>⚠️ Problema detectado:</strong> Tienes pedidos en la base de datos, pero la tabla <code>pedido_detalles</code> está vacía. 
            Sin detalles, el sistema no puede generar el Kardex.
        </div>

        <div class="info">
            <strong>📋 ¿Qué hará este script?</strong><br>
            • Buscará todos los pedidos que no tengan detalles asociados.<br>
            • Les asignará el producto: <strong><?= e($productoDefault['nombre']) ?></strong><br>
            • Precio unitario: <strong>Bs. <?= number_format((float)$productoDefault['precio_base'], 2) ?></strong><br>
            • Calculará la cantidad automáticamente: <code>total del pedido / precio_unitario</code><br>
            • <em>Ejemplo:</em> Si el pedido es de Bs. 7,000 y el producto cuesta Bs. 3,200, creará 2 unidades.
        </div>

        <ul>
            <li>✅ No duplicará detalles si el pedido ya tiene uno.</li>
            <li>✅ La columna <code>subtotal</code> se omitirá en el INSERT (MySQL la calcula sola).</li>
            <li>⚠️ <strong>Nota:</strong> Los detalles serán genéricos. Deberás corregirlos manualmente en la BD si necesitas precisión exacta por producto.</li>
        </ul>

        <p style="color: #f59e0b; font-weight: bold; margin-top: 1.5rem;">¿Deseas continuar con la reparación?</p>

        <a href="?ejecutar=1" class="btn">🔧 Sí, reparar detalles</a>
        <a href="diagnosticar_kardex.php" class="btn btn-safe" style="margin-left: 0.5rem;">← Cancelar</a>
    </div>
</body>
</html>