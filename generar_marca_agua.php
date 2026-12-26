<?php
/**
 * Genera marca de agua en imágenes
 * Uso: generar_marca_agua.php?imagen=ruta/imagen.jpg
 */

function agregarMarcaAgua($imagen_path, $texto = 'JHUNTITU') {
    // Verificar si existe
    if (!file_exists($imagen_path)) return false;
    
    $info = getimagesize($imagen_path);
    if (!$info) return false;
    
    $mime = $info['mime'];
    
    // Crear recurso de imagen según tipo
    switch($mime) {
        case 'image/jpeg': $imagen = imagecreatefromjpeg($imagen_path); break;
        case 'image/png': $imagen = imagecreatefrompng($imagen_path); break;
        case 'image/webp': $imagen = imagecreatefromwebp($imagen_path); break;
        default: return false;
    }
    
    // Obtener dimensiones
    $width = imagesx($imagen);
    $height = imagesy($imagen);
    
    // Crear fuente
    $font_size = $width / 20;
    $font = 5; // Built-in font
    
    // Calcular posición (esquina inferior derecha)
    $text_width = imagefontwidth($font) * strlen($texto);
    $text_height = imagefontheight($font);
    $x = $width - $text_width - 10;
    $y = $height - $text_height - 10;
    
    // Color blanco con transparencia
    $color = imagecolorallocatealpha($imagen, 255, 255, 255, 40);
    
    // Agregar texto
    imagestring($imagen, $font, $x, $y, $texto, $color);
    
    // Guardar
    switch($mime) {
        case 'image/jpeg': imagejpeg($imagen, $imagen_path, 90); break;
        case 'image/png': imagepng($imagen, $imagen_path, 8); break;
        case 'image/webp': imagewebp($imagen, $imagen_path, 80); break;
    }
    
    imagedestroy($imagen);
    return true;
}

// Ejemplo de uso
if (isset($_GET['imagen'])) {
    $imagen = $_GET['imagen'];
    if (agregarMarcaAgua($imagen)) {
        echo "✅ Marca de agua agregada";
    } else {
        echo "❌ Error al agregar marca de agua";
    }
}
?>