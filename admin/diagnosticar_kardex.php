<?php
declare(strict_types=1);
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['user_tipo'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Función auxiliar para ejecutar consultas seguras
function ejecutar($pdo, $sql, $label) {
    try {
        $stmt = $pdo->query($sql);
        $total = $stmt->fetchColumn();
        return ['label' => $label, 'total' => (int)$total, 'ok' => true];
    } catch (Exception $e) {
        return ['label' => $label, 'total' => 0, 'ok' => false, 'error' => $e->getMessage()];
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Diagnóstico Kardex</title>
    <style>
        body { font-family: system-ui; background: #0f172a; color: #f8fafc; padding: 2rem; }
        .box { background: #1e293b; padding: 2rem; border-radius: 12px; max-width: 900px; margin: auto; border: 1px solid #334155; }
        h1 { color: #22d3ee; margin-bottom: 1.5rem; }
        h2 { color: #f59e0b; margin-top: 2rem; font-size: 1.2rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: 0.75rem; text-align: left; border-bottom: 1px solid #334155; }
        th { background: #0f172a; color: #94a3b8; font-size: 0.85rem; text-transform: uppercase; }
        .ok { color: #10b981; font-weight: bold; }
        .error { color: #ef4444; font-weight: bold; }
        .warn { color: #f59e0b; font-weight: bold; }
        .info { background: #0f172a; padding: 1rem; border-radius: 8px; margin: 1rem 0; font-size: 0.9rem; border-left: 4px solid #3b82f6; }
        .btn { display: inline-block; padding: 0.75rem 1.5rem; background: #3b82f6; color: white; text-decoration: none; border-radius: 8px; margin-top: 1rem; }
        .btn:hover { opacity: 0.9; }
        pre { background: #0f172a; padding: 1rem; border-radius: 8px; overflow-x: auto; font-size: 0.85rem; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="box">
        <h1>🔍 Diagnóstico del Kardex</h1>

        <?php
        // =====================================================================
        // 1. CONTAR REGISTROS EN CADA TABLA
        // =====================================================================
        echo "<h2>1️⃣ Cantidad de registros en cada tabla</h2>";
        echo "<table><tr><th>Tabla</th><th>Registros</th><th>Estado</th></tr>";

        $tablas = [
            'pedidos' => 'SELECT COUNT(*) FROM pedidos',
            'pedidos activos' => 'SELECT COUNT(*) FROM pedidos WHERE activo = 1',
            'pedidos pendientes' => "SELECT COUNT(*) FROM pedidos WHERE estado = 'pendiente'",
            'pedido_detalles' => 'SELECT COUNT(*) FROM pedido_detalles',
            'variantes' => 'SELECT COUNT(*) FROM variantes',
            'productos' => "SELECT COUNT(*) FROM productos WHERE estado_sistema = 'activo'",
            'usuarios' => 'SELECT COUNT(*) FROM usuarios',
            'sucursales' => "SELECT COUNT(*) FROM sucursales WHERE estado = 'activo'",
            'kardex (actual)' => 'SELECT COUNT(*) FROM kardex',
        ];

        foreach ($tablas as $label => $sql) {
            $r = ejecutar($pdo, $sql, $label);
            $clase = $r['total'] > 0 ? 'ok' : 'warn';
            echo "<tr><td>$label</td><td class='$clase'>{$r['total']}</td>";
            echo "<td>" . ($r['total'] > 0 ? '✅' : '⚠️ Vacía') . "</td></tr>";
        }
        echo "</table>";

        // =====================================================================
        // 2. PROBAR EL JOIN PRINCIPAL
        // =====================================================================
        echo "<h2>2️⃣ Prueba del JOIN principal (pedidos → detalles → variantes → productos)</h2>";

        $joinSql = "
            SELECT COUNT(*)
            FROM pedidos p
            INNER JOIN pedido_detalles pd ON p.id = pd.pedido_id
            INNER JOIN variantes v ON pd.variante_id = v.id
            LEFT JOIN productos pr ON v.producto_id = pr.id
        ";
        $r = ejecutar($pdo, $joinSql, 'JOIN completo');
        echo "<div class='info'>";
        echo "Registros que coinciden en el JOIN: <strong class='" . ($r['total'] > 0 ? 'ok' : 'error') . "'>{$r['total']}</strong>";
        if (!$r['ok']) echo "<br>Error: {$r['error']}";
        echo "</div>";

        // =====================================================================
        // 3. DETECTAR VARIANTES HUÉRFANAS
        // =====================================================================
        echo "<h2>3️⃣ Variantes huérfanas (detalle existe pero variante no)</h2>";
        $huerfanas = ejecutar($pdo, "
            SELECT COUNT(*) FROM pedido_detalles pd 
            LEFT JOIN variantes v ON pd.variante_id = v.id 
            WHERE v.id IS NULL
        ", 'Variantes huérfanas');
        echo "<div class='info'>";
        echo "Detalles sin variante válida: <strong class='" . ($huerfanas['total'] > 0 ? 'warn' : 'ok') . "'>{$huerfanas['total']}</strong>";
        echo "</div>";

        // =====================================================================
        // 4. DETECTAR PRODUCTOS HUÉRFANOS
        // =====================================================================
        echo "<h2>4️⃣ Productos huérfanos (variante existe pero producto no)</h2>";
        $prodHuerfano = ejecutar($pdo, "
            SELECT COUNT(*) FROM variantes v 
            LEFT JOIN productos p ON v.producto_id = p.id 
            WHERE p.id IS NULL
        ", 'Productos huérfanos');
        echo "<div class='info'>";
        echo "Variantes sin producto: <strong class='" . ($prodHuerfano['total'] > 0 ? 'warn' : 'ok') . "'>{$prodHuerfano['total']}</strong>";
        echo "</div>";

        // =====================================================================
        // 5. MOSTRAR 5 PEDIDOS DE EJEMPLO
        // =====================================================================
        echo "<h2>5️⃣ Últimos 5 pedidos (para verificar estructura)</h2>";
        try {
            $stmt = $pdo->query("SELECT id, tracking_code, fecha, estado, activo, total FROM pedidos ORDER BY id DESC LIMIT 5");
            $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($pedidos)) {
                echo "<div class='info warn'>⚠️ No hay pedidos en la base de datos</div>";
            } else {
                echo "<table><tr><th>ID</th><th>Tracking</th><th>Fecha</th><th>Estado</th><th>Activo</th><th>Total</th></tr>";
                foreach ($pedidos as $p) {
                    echo "<tr>";
                    echo "<td>{$p['id']}</td>";
                    echo "<td>" . e($p['tracking_code'] ?? '—') . "</td>";
                    echo "<td>" . e($p['fecha'] ?? '—') . "</td>";
                    echo "<td>" . e($p['estado'] ?? '—') . "</td>";
                    echo "<td class='" . (!empty($p['activo']) ? 'ok' : 'warn') . "'>" . ($p['activo'] ?? 'NULL') . "</td>";
                    echo "<td>Bs. " . number_format((float)($p['total'] ?? 0), 2) . "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            }
        } catch (Exception $e) {
            echo "<div class='info error'>❌ Error: {$e->getMessage()}</div>";
        }

        // =====================================================================
        // 6. MOSTRAR 5 DETALLES DE EJEMPLO
        // =====================================================================
        echo "<h2>6️⃣ Últimos 5 detalles de pedido</h2>";
        try {
            $stmt = $pdo->query("
                SELECT pd.id, pd.pedido_id, pd.variante_id, pd.cantidad, pd.precio_unitario, pd.subtotal,
                       v.producto_id, pr.nombre AS producto
                FROM pedido_detalles pd
                LEFT JOIN variantes v ON pd.variante_id = v.id
                LEFT JOIN productos pr ON v.producto_id = pr.id
                ORDER BY pd.id DESC LIMIT 5
            ");
            $detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (empty($detalles)) {
                echo "<div class='info warn'>⚠️ No hay detalles de pedido</div>";
            } else {
                echo "<table><tr><th>ID</th><th>Pedido</th><th>Variante</th><th>Producto ID</th><th>Producto</th><th>Cant</th><th>Precio</th></tr>";
                foreach ($detalles as $d) {
                    echo "<tr>";
                    echo "<td>{$d['id']}</td>";
                    echo "<td>{$d['pedido_id']}</td>";
                    echo "<td class='" . ($d['variante_id'] ? 'ok' : 'error') . "'>{$d['variante_id']}</td>";
                    echo "<td class='" . ($d['producto_id'] ? 'ok' : 'error') . "'>{$d['producto_id']}</td>";
                    echo "<td>" . e($d['producto'] ?? '—') . "</td>";
                    echo "<td>{$d['cantidad']}</td>";
                    echo "<td>Bs. {$d['precio_unitario']}</td>";
                    echo "</tr>";
                }
                echo "</table>";
            }
        } catch (Exception $e) {
            echo "<div class='info error'>❌ Error: {$e->getMessage()}</div>";
        }

        // =====================================================================
        // 7. RECOMENDACIÓN FINAL
        // =====================================================================
        echo "<h2>7️⃣ Recomendación</h2>";
        $totalPedidos = (int)ejecutar($pdo, "SELECT COUNT(*) FROM pedidos", '')['total'];
        $totalDetalles = (int)ejecutar($pdo, "SELECT COUNT(*) FROM pedido_detalles", '')['total'];
        $totalJoin = (int)ejecutar($pdo, "
            SELECT COUNT(*) FROM pedidos p
            INNER JOIN pedido_detalles pd ON p.id = pd.pedido_id
            INNER JOIN variantes v ON pd.variante_id = v.id
        ", '')['total'];

        echo "<div class='info'>";
        if ($totalPedidos === 0) {
            echo "⚠️ <strong>No hay pedidos.</strong> Primero debes crear pedidos desde el módulo de Ventas/POS.";
        } elseif ($totalDetalles === 0) {
            echo "⚠️ <strong>Hay pedidos pero sin detalles.</strong> Los pedidos existen pero no tienen productos asociados.";
        } elseif ($totalJoin === 0) {
            echo "⚠️ <strong>Problema de relaciones.</strong> Los detalles tienen <code>variante_id</code> que no existen en la tabla <code>variantes</code>. Revisa la integridad referencial.";
        } else {
            echo "✅ <strong>Todo parece correcto.</strong> El problema podría ser el filtro <code>activo = 1</code>. Revisa si tus pedidos tienen ese campo en 1.";
        }
        echo "</div>";
        ?>

        <a href="migrar_kardex.php" class="btn">← Volver a Migrar Kardex</a>
        <a href="kardex.php" class="btn" style="background:#10b981;">Ver Kardex</a>
    </div>
</body>
</html>