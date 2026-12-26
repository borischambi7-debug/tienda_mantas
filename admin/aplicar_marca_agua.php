<?php
/**
 * Script para agregar marca de agua a todas las imágenes de productos existentes
 * Acceso: https://tusitio.com/admin/aplicar_marca_agua.php
 * Solo accesible para administradores
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

requireRole(['admin']);

$config = [];
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave = 'texto_marca_agua'");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $config['texto_marca_agua'] = $row['valor'] ?? 'JHUNTITU';
} catch (Exception $e) {
    $config['texto_marca_agua'] = 'JHUNTITU';
}

$marca_agua = $config['texto_marca_agua'];
$resultados = [];

function agregarMarcaAgua($ruta_imagen, $texto) {
    if (!file_exists($ruta_imagen)) return false;
    
    $info = @getimagesize($ruta_imagen);
    if (!$info) return false;
    
    $mime = $info['mime'];
    
    switch($mime) {
        case 'image/jpeg': $img = @imagecreatefromjpeg($ruta_imagen); break;
        case 'image/png': $img = @imagecreatefrompng($ruta_imagen); break;
        case 'image/webp': $img = @imagecreatefromwebp($ruta_imagen); break;
        default: return false;
    }
    
    if (!$img) return false;
    
    $width = imagesx($img);
    $height = imagesy($img);
    
    // Tamaño de fuente proporcional
    $font_size = max(3, min(5, intval($width / 100)));
    $text_width = imagefontwidth($font_size) * strlen($texto);
    $text_height = imagefontheight($font_size);
    
    $x = $width - $text_width - 10;
    $y = $height - $text_height - 10;
    
    // Fondo semitransparente para el texto
    $bg_color = imagecolorallocatealpha($img, 0, 0, 0, 60);
    imagefilledrectangle($img, $x - 3, $y - 2, $x + $text_width + 3, $y + $text_height + 2, $bg_color);
    
    // Texto blanco
    $text_color = imagecolorallocate($img, 255, 255, 255);
    imagestring($img, $font_size, $x, $y, $texto, $text_color);
    
    // Guardar
    $guardado = false;
    switch($mime) {
        case 'image/jpeg': $guardado = @imagejpeg($img, $ruta_imagen, 90); break;
        case 'image/png': $guardado = @imagepng($img, $ruta_imagen, 8); break;
        case 'image/webp': $guardado = @imagewebp($img, $ruta_imagen, 80); break;
    }
    
    imagedestroy($img);
    return $guardado;
}

// Ejecutar si se solicita
$ejecutar = isset($_GET['ejecutar']) && $_GET['ejecutar'] === '1';

if ($ejecutar) {
    $productos = $pdo->query("SELECT id, nombre, imagen_url FROM productos WHERE imagen_url IS NOT NULL AND imagen_url != ''")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($productos as $p) {
        $ruta = __DIR__ . '/../' . $p['imagen_url'];
        
        if (file_exists($ruta)) {
            if (agregarMarcaAgua($ruta, $marca_agua)) {
                $resultados[] = ['status' => 'success', 'nombre' => $p['nombre'], 'imagen' => $p['imagen_url']];
            } else {
                $resultados[] = ['status' => 'error', 'nombre' => $p['nombre'], 'imagen' => $p['imagen_url']];
            }
        } else {
            $resultados[] = ['status' => 'missing', 'nombre' => $p['nombre'], 'imagen' => $p['imagen_url']];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aplicar Marca de Agua</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #0f172a; color: #f8fafc; font-family: system-ui; padding: 2rem; }
        .card { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; }
        .badge-success { background: #10b981; color: #000; }
        .badge-error { background: #ef4444; }
        .badge-missing { background: #f59e0b; color: #000; }
    </style>
</head>
<body>
<div class="container" style="max-width: 800px;">
    <div class="card p-4 mb-4">
        <h3 class="mb-3"><i class="bi bi-droplet me-2"></i>Aplicar Marca de Agua</h3>
        <p class="text-secondary mb-4">Este script agregará la marca de agua "<?=e($marca_agua)?>" a todas las imágenes de productos existentes.</p>
        
        <?php if(!$ejecutar): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>Advertencia:</strong> Esta acción modificará las imágenes originales. Se recomienda hacer backup primero.
        </div>
        <a href="?ejecutar=1" class="btn btn-primary btn-lg w-100">
            <i class="bi bi-play-fill me-2"></i>Ejecutar Ahora
        </a>
        <?php else: ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle me-2"></i>
            Proceso completado. Resultados:
        </div>
        <div class="table-responsive">
            <table class="table table-dark table-sm">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th>Imagen</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($resultados as $r): ?>
                    <tr>
                        <td><?=e($r['nombre'])?></td>
                        <td><small class="text-secondary"><?=e($r['imagen'])?></small></td>
                        <td>
                            <span class="badge <?= $r['status'] === 'success' ? 'badge-success' : ($r['status'] === 'error' ? 'badge-error' : 'badge-missing') ?>">
                                <?= $r['status'] === 'success' ? '✅ Aplicada' : ($r['status'] === 'error' ? '❌ Error' : '⚠️ No existe') ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <a href="index.php" class="btn btn-outline-light mt-3">← Volver al Panel</a>
        <?php endif; ?>
    </div>
</div>
</body>
</html>