<?php
// DEBUGGING MÁXIMO
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre>";
echo "=== INICIANDO TEST ===\n\n";

// 1. Verificar archivos
echo "1. Verificando archivos...\n";
if (file_exists(__DIR__ . '/../config/db.php')) {
    echo "   ✓ db.php existe\n";
} else {
    die("   ✗ db.php NO existe\n");
}

if (file_exists(__DIR__ . '/../includes/facturacion.php')) {
    echo "   ✓ facturacion.php existe\n";
} else {
    die("   ✗ facturacion.php NO existe\n");
}

// 2. Conectar a BD
echo "\n2. Conectando a base de datos...\n";
try {
    require_once __DIR__ . '/../config/db.php';
    echo "   ✓ Conexión exitosa\n";
} catch (Exception $e) {
    die("   ✗ Error: " . $e->getMessage() . "\n");
}

// 3. Verificar factura
echo "\n3. Buscando factura ID=6...\n";
try {
    $stmt = $pdo->query("SELECT * FROM facturas WHERE id = 6");
    $factura = $stmt->fetch();
    
    if ($factura) {
        echo "   ✓ Factura encontrada:\n";
        print_r($factura);
    } else {
        die("   ✗ Factura NO encontrada\n");
    }
} catch (Exception $e) {
    die("   ✗ Error SQL: " . $e->getMessage() . "\n");
}

// 4. Probar consulta completa
echo "\n4. Probando consulta completa...\n";
try {
    $sql = "
        SELECT 
            f.*,
            COALESCE(r.code, p.tracking_code) as codigo_origen,
            COALESCE(r.cantidad, 1) as cantidad,
            COALESCE(r.precio, 0) as precio_reserva,
            prod.nombre as nombre_producto,
            p.descripcion_personalizado
        FROM facturas f
        LEFT JOIN reservas r ON f.reserva_id = r.id
        LEFT JOIN pedidos p ON f.pedido_id = p.id
        LEFT JOIN variantes v ON r.variante_id = v.id
        LEFT JOIN productos prod ON v.producto_id = prod.id
        WHERE f.id = 6
    ";
    
    $stmt = $pdo->query($sql);
    $data = $stmt->fetch();
    
    if ($data) {
        echo "   ✓ Consulta exitosa:\n";
        print_r($data);
    } else {
        echo "   ✗ Consulta no retornó datos\n";
    }
} catch (Exception $e) {
    die("   ✗ Error en consulta: " . $e->getMessage() . "\n");
}

echo "\n=== TEST COMPLETADO ===";
echo "</pre>";