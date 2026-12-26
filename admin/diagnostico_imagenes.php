<?php
declare(strict_types=1);
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['user_tipo'] ?? '') !== 'admin') {
    header('Location: login.php'); exit;
}
require_once __DIR__ . '/../config/db.php';

echo "<pre style='background:#0f172a;color:#f8fafc;padding:2rem;font-family:monospace;'>";
echo "=== DIAGNÓSTICO DE IMÁGENES ===\n\n";

// 1. Ver columnas de imagen en productos
echo "📁 Columnas de imagen en 'productos':\n";
$cols = $pdo->query("SHOW COLUMNS FROM productos LIKE '%imagen%'")->fetchAll();
foreach ($cols as $c) echo "  - {$c['Field']} ({$c['Type']})\n";

// 2. Ver columnas de imagen en variantes
echo "\n📁 Columnas de imagen en 'variantes':\n";
$cols = $pdo->query("SHOW COLUMNS FROM variantes LIKE '%imagen%'")->fetchAll();
if (empty($cols)) echo "  ⚠️ NO existe columna imagen en variantes\n";
foreach ($cols as $c) echo "  - {$c['Field']} ({$c['Type']})\n";

// 3. Ver primeras 5 imágenes de productos
echo "\n🖼️ Primeras 5 imágenes de productos:\n";
$stmt = $pdo->query("SELECT id, nombre, imagen_url FROM productos WHERE estado_sistema='activo' LIMIT 5");
foreach ($stmt as $row) {
    $ruta = $row['imagen_url'] ?? 'NULL';
    $existe = $ruta ? file_exists(__DIR__ . '/../' . $ruta) : false;
    echo "  - {$row['nombre']}: {$ruta} " . ($existe ? '✅' : '❌') . "\n";
}

// 4. Ver primeras 5 imágenes de variantes
echo "\n🖼️ Primeras 5 imágenes de variantes:\n";
try {
    $stmt = $pdo->query("SELECT id, sku, imagen_url FROM variantes LIMIT 5");
    foreach ($stmt as $row) {
        $ruta = $row['imagen_url'] ?? 'NULL';
        echo "  - {$row['sku']}: {$ruta}\n";
    }
} catch (Exception $e) {
    echo "  ❌ Error: " . $e->getMessage() . "\n";
}

// 5. Verificar rutas de uploads
echo "\n📂 Rutas de uploads:\n";
$rutas = ['uploads/productos', 'uploads/variantes', 'uploads', 'assets/uploads'];
foreach ($rutas as $r) {
    $full = __DIR__ . '/../' . $r;
    echo "  - {$r}: " . (is_dir($full) ? '✅ existe' : '❌ no existe') . "\n";
    if (is_dir($full)) {
        $files = array_slice(scandir($full), 0, 3);
        echo "    Ejemplos: " . implode(', ', $files) . "\n";
    }
}

echo "\n=== FIN DIAGNÓSTICO ===</pre>";