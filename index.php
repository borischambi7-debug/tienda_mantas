<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

// =============================================================================
// 🔐 LÓGICA DE ACCESO
// =============================================================================
$usuario_id   = $_SESSION['user_id'] ?? null;
$usuario_tipo = $_SESSION['user_tipo'] ?? $_SESSION['user_rol'] ?? '';
$es_cliente   = ($usuario_tipo === 'cliente');
$es_admin     = ($usuario_tipo === 'admin');
$es_vendedor  = ($usuario_tipo === 'vendedor');

function getUrlCatalogo($usuario_id, $es_cliente) {
    if (!$usuario_id) return 'admin/login.php?redirect=catalogo.php';
    if (!$es_cliente) return '#';
    return 'catalogo.php';
}

$url_catalogo   = getUrlCatalogo($usuario_id, $es_cliente);
$requiere_modal = ($usuario_id && !$es_cliente);

// =============================================================================
// 📊 CARGA DE DATOS
// =============================================================================
$productosMasVendidos = [];
try {
    $stmt = $pdo->query("
        SELECT p.id, p.nombre, p.precio_base, p.imagen_url,
               COALESCE(SUM(pd.cantidad), 0) AS total_vendido
        FROM productos p
        LEFT JOIN variantes v ON p.id = v.producto_id
        LEFT JOIN pedido_detalles pd ON v.id = pd.variante_id
        WHERE p.estado_sistema = 'activo'
        GROUP BY p.id
        HAVING total_vendido > 0
        ORDER BY total_vendido DESC
        LIMIT 5
    ");
    $productosMasVendidos = $stmt->fetchAll();
} catch (Exception $e) {
    $productosMasVendidos = [];
}

if (empty($productosMasVendidos)) {
    try {
        $stmt = $pdo->query("
            SELECT id, nombre, precio_base, imagen_url, 0 AS total_vendido
            FROM productos 
            WHERE estado_sistema = 'activo' 
            ORDER BY id DESC LIMIT 5
        ");
        $productosMasVendidos = $stmt->fetchAll();
    } catch (Exception $e) {
        $productosMasVendidos = [];
    }
}

$productosDestacados = [];
try {
    $productosDestacados = $pdo->query("
        SELECT p.id, p.nombre, p.precio_base, p.imagen_url,
               MIN(COALESCE(s.cantidad, 0)) as stock_min 
        FROM productos p 
        JOIN variantes v ON p.id = v.producto_id 
        LEFT JOIN stock s ON v.id = s.variante_id 
        WHERE p.estado_sistema = 'activo' 
        GROUP BY p.id 
        ORDER BY p.nombre ASC
        LIMIT 8
    ")->fetchAll();
} catch (Exception $e) {
    $productosDestacados = [];
}

$sucursales = [];
try {
    $sucursales = $pdo->query("
        SELECT id, nombre, direccion, telefono, imagen_url, latitud, longitud, direccion_completa 
        FROM sucursales 
        WHERE estado='activo'
        ORDER BY nombre ASC
    ")->fetchAll();
} catch (Exception $e) {
    $sucursales = [];
}

$config_global = [];
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'descripcion_empresa', 'facebook_url', 'instagram_url', 'tiktok_url', 'whatsapp_url', 'email_empresa', 'telefono_empresa', 'direccion_empresa')");
    while ($row = $stmt->fetch()) {
        $config_global[$row['clave']] = $row['valor'];
    }
} catch (Exception $e) {}

$nombre_empresa      = $config_global['nombre_empresa'] ?? 'JHUNTITU';
$descripcion_empresa = $config_global['descripcion_empresa'] ?? 'Tejidos artesanales con alma andina';
$whatsapp_url        = $config_global['whatsapp_url'] ?? '';
$facebook_url        = $config_global['facebook_url'] ?? '';
$instagram_url       = $config_global['instagram_url'] ?? '';
$tiktok_url          = $config_global['tiktok_url'] ?? '';
$email_empresa       = $config_global['email_empresa'] ?? 'contacto@jhuntitu.com';
$telefono_empresa    = $config_global['telefono_empresa'] ?? '+591 73039715';
$direccion_empresa   = $config_global['direccion_empresa'] ?? 'La Paz, Bolivia';

// ✅ Verificar si el video existe (si no, se muestra solo el gradiente)
$video_path = __DIR__ . '/assets/video/fondo_mantas.mp4';
$video_existe = file_exists($video_path);
$video_tamano = $video_existe ? filesize($video_path) : 0;
$video_MB = round($video_tamano / 1024 / 1024, 2);
?>
<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <title><?=e($nombre_empresa)?> | Mantas Andinas Premium</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:ital,wght@0,400;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    
<style>
    :root {
        --bg-primary: #ffffff;
        --bg-secondary: #f8f9fa;
        --bg-dark: #0f172a;
        --text-primary: #0f172a;
        --text-secondary: #64748b;
        --text-light: #f8fafc;
        --accent: #3b82f6;
        --accent-hover: #2563eb;
        --accent-2: #8b5cf6;
        --accent-3: #ec4899;
        --success: #10b981;
        --warning: #f59e0b;
        --danger: #ef4444;
        --border: #e2e8f0;
        --card-bg: #ffffff;
        --navbar-bg: rgba(255,255,255,0.85);
        --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
        --shadow-glow: 0 0 30px rgba(59,130,246,0.35);
        --radius: 12px;
        --radius-lg: 24px;
        --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        --gradient-premium: linear-gradient(135deg, #3b82f6 0%, #8b5cf6 50%, #ec4899 100%);
        --gradient-dark: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    }

    [data-theme="dark"] {
        --bg-primary: #0f172a;
        --bg-secondary: #1e293b;
        --bg-dark: #020617;
        --text-primary: #f8fafc;
        --text-secondary: #94a3b8;
        --text-light: #f8fafc;
        --accent: #60a5fa;
        --accent-hover: #3b82f6;
        --border: #334155;
        --card-bg: #1e293b;
        --navbar-bg: rgba(15,23,42,0.92);
        --shadow: 0 4px 6px -1px rgba(0,0,0,0.4);
        --shadow-lg: 0 10px 25px -3px rgba(0,0,0,0.5);
        --shadow-glow: 0 0 40px rgba(96,165,250,0.45);
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }
    
    body {
        font-family: 'Inter', system-ui, sans-serif;
        background: var(--bg-primary);
        color: var(--text-primary);
        line-height: 1.6;
        overflow-x: hidden;
        transition: var(--transition);
    }

    h1, h2, h3, h4, h5, h6 {
        font-family: 'Playfair Display', serif;
        font-weight: 700;
        line-height: 1.2;
    }

    /* ===================================================================== */
    /* 🎨 NOMBRE ANIMADO */
    /* ===================================================================== */
    .brand-animated {
        font-family: 'Playfair Display', serif;
        font-size: 1.15rem;
        font-weight: 800;
        letter-spacing: 0.5px;
        background: linear-gradient(90deg, #3b82f6, #8b5cf6, #ec4899, #f59e0b, #3b82f6);
        background-size: 300% 100%;
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        animation: shimmerText 5s ease-in-out infinite;
        display: inline-block;
    }
    @keyframes shimmerText {
        0%, 100% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
    }
    .brand-animated .brand-dot {
        display: inline-block;
        color: var(--accent);
        -webkit-text-fill-color: var(--accent);
        animation: pulseDot 2s ease-in-out infinite;
    }
    @keyframes pulseDot {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.5; transform: scale(1.3); }
    }
    @media (min-width: 768px) { .brand-animated { font-size: 1.45rem; } }

    /* ===================================================================== */
    /* 🧭 NAVBAR */
    /* ===================================================================== */
    .navbar {
        padding: 0.85rem 0;
        transition: var(--transition);
        background: var(--navbar-bg);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        z-index: 1000;
        border-bottom: 1px solid transparent;
    }
    .navbar.scrolled {
        background: var(--navbar-bg);
        box-shadow: var(--shadow);
        padding: 0.5rem 0;
        border-bottom: 1px solid var(--border);
    }
    .nav-link {
        font-weight: 600;
        color: var(--text-primary) !important;
        margin: 0 0.35rem;
        position: relative;
        transition: var(--transition);
        font-size: 0.92rem;
        padding: 0.5rem 0.9rem !important;
        border-radius: 50px;
    }
    @media (min-width: 992px) { .nav-link { font-size: 0.98rem; } }
    .nav-link::after {
        content: '';
        position: absolute;
        bottom: 6px; left: 50%;
        width: 0; height: 2px;
        background: var(--gradient-premium);
        transition: var(--transition);
        transform: translateX(-50%);
        border-radius: 2px;
    }
    .nav-link:hover::after { width: 60%; }
    .nav-link:hover { color: var(--accent) !important; }

    /* ===================================================================== */
    /* 📋 DROPDOWN PREMIUM */
    /* ===================================================================== */
    .dropdown-menu {
        background: var(--card-bg);
        border: 1px solid var(--border);
        box-shadow: var(--shadow-lg);
        border-radius: var(--radius);
        margin-top: 0.75rem !important;
        padding: 0.75rem;
        min-width: 320px;
        animation: dropdownFade 0.25s ease;
    }
    @keyframes dropdownFade {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .dropdown-header-premium {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: var(--text-secondary);
        padding: 0.5rem 0.75rem;
        font-weight: 700;
        border-bottom: 1px solid var(--border);
        margin-bottom: 0.5rem;
    }
    .product-dropdown-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.6rem 0.75rem;
        border-radius: 10px;
        transition: var(--transition);
        text-decoration: none;
        color: var(--text-primary);
        margin-bottom: 0.25rem;
    }
    .product-dropdown-item:hover {
        background: var(--bg-secondary);
        transform: translateX(4px);
    }
    .product-dropdown-item img {
        width: 44px; height: 44px;
        object-fit: cover;
        border-radius: 8px;
        background: var(--bg-secondary);
    }
    .product-dropdown-item .info { flex: 1; }
    .product-dropdown-item .info strong {
        display: block;
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 2px;
    }
    .product-dropdown-item .info span {
        font-size: 0.75rem;
        color: var(--accent);
        font-weight: 700;
    }
    .product-dropdown-item .badge-sold {
        background: var(--gradient-premium);
        color: #fff;
        font-size: 0.65rem;
        padding: 3px 8px;
        border-radius: 50px;
        font-weight: 700;
    }

    .sucursal-dropdown-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.7rem 0.85rem;
        border-radius: 10px;
        transition: var(--transition);
        text-decoration: none;
        color: var(--text-primary);
        margin-bottom: 0.25rem;
        border: 1px solid transparent;
    }
    .sucursal-dropdown-item:hover {
        background: var(--bg-secondary);
        border-color: var(--accent);
        transform: translateX(4px);
    }
    .sucursal-dropdown-item .icon-circle {
        width: 38px; height: 38px;
        border-radius: 50%;
        background: var(--gradient-premium);
        color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }
    .sucursal-dropdown-item .info { flex: 1; }
    .sucursal-dropdown-item .info strong {
        display: block;
        font-size: 0.88rem;
        font-weight: 600;
    }
    .sucursal-dropdown-item .info small {
        font-size: 0.72rem;
        color: var(--text-secondary);
        display: -webkit-box;
        -webkit-line-clamp: 1;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .sucursal-dropdown-item .arrow {
        color: var(--accent);
        transition: var(--transition);
    }
    .sucursal-dropdown-item:hover .arrow { transform: translateX(4px); }

    /* ===================================================================== */
    /* 🎨 BOTONES PREMIUM */
    /* ===================================================================== */
    .btn-premium {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        background: var(--gradient-premium);
        color: #fff;
        padding: 0.85rem 1.75rem;
        border-radius: 50px;
        font-weight: 700;
        font-size: 0.95rem;
        border: none;
        overflow: hidden;
        transition: var(--transition);
        text-decoration: none;
        box-shadow: 0 4px 15px rgba(59,130,246,0.3);
        z-index: 1;
    }
    .btn-premium::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(135deg, #ec4899, #8b5cf6, #3b82f6);
        opacity: 0;
        transition: var(--transition);
        z-index: -1;
    }
    .btn-premium:hover {
        color: #fff;
        transform: translateY(-3px);
        box-shadow: 0 12px 30px rgba(139,92,246,0.5);
    }
    .btn-premium:hover::before { opacity: 1; }
    .btn-premium i { transition: var(--transition); }
    .btn-premium:hover i { transform: translateX(4px); }
    @media (min-width: 768px) { .btn-premium { padding: 1rem 2.25rem; font-size: 1.05rem; } }

    .btn-glass {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        background: rgba(255,255,255,0.1);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        color: #fff;
        padding: 0.85rem 1.75rem;
        border-radius: 50px;
        font-weight: 600;
        font-size: 0.95rem;
        border: 1.5px solid rgba(255,255,255,0.3);
        transition: var(--transition);
        text-decoration: none;
    }
    .btn-glass:hover {
        background: rgba(255,255,255,0.2);
        border-color: rgba(255,255,255,0.6);
        color: #fff;
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(255,255,255,0.15);
    }
    @media (min-width: 768px) { .btn-glass { padding: 1rem 2.25rem; font-size: 1.05rem; } }

    .btn-outline-premium {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        background: transparent;
        color: var(--text-primary);
        padding: 0.7rem 1.5rem;
        border-radius: 50px;
        font-weight: 600;
        font-size: 0.9rem;
        border: 2px solid var(--accent);
        transition: var(--transition);
        text-decoration: none;
    }
    .btn-outline-premium:hover {
        background: var(--accent);
        color: #fff;
        transform: translateY(-2px);
        box-shadow: var(--shadow-glow);
    }

    .btn-nav {
        background: var(--gradient-premium);
        color: #fff !important;
        border-radius: 50px;
        padding: 0.55rem 1.3rem;
        font-weight: 600;
        transition: var(--transition);
        font-size: 0.88rem;
        white-space: nowrap;
        border: none;
        box-shadow: 0 4px 12px rgba(59,130,246,0.25);
    }
    .btn-nav:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(139,92,246,0.4);
    }

    /* ===================================================================== */
    /* 🎥 HERO CON VIDEO FLUIDO + AUTO-RECOVERY */
    /* ===================================================================== */
    .hero {
        min-height: 100vh;
        display: flex;
        align-items: center;
        position: relative;
        overflow: hidden;
        color: var(--text-light);
        padding: 6rem 0 4rem;
        background: var(--gradient-dark);
    }
    @media (min-width: 768px) { .hero { padding: 0; } }

    /* ✅ Fallback: gradiente animado siempre visible detrás del video */
    .hero-fallback {
        position: absolute;
        top: 0; left: 0;
        width: 100%; height: 100%;
        z-index: 0;
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 25%, #312e81 50%, #1e293b 75%, #0f172a 100%);
        background-size: 400% 400%;
        animation: heroGradient 15s ease infinite;
    }
    @keyframes heroGradient {
        0%, 100% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
    }

    .hero-video-layer {
        position: absolute;
        top: 0; left: 0;
        width: 100%; height: 100%;
        z-index: 0;
        overflow: hidden;
        transform: translate3d(0, 0, 0);
        will-change: transform;
        backface-visibility: hidden;
    }

    .hero-video {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) translate3d(0, 0, 0);
        min-width: 100%;
        min-height: 100%;
        width: auto;
        height: auto;
        object-fit: cover;
        opacity: 0;
        transition: opacity 1.2s ease-in-out;
        will-change: opacity;
        backface-visibility: hidden;
    }

    .hero-video.playing {
        opacity: 1;
    }

    .hero::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(135deg, rgba(15,23,42,0.75) 0%, rgba(30,41,59,0.55) 50%, rgba(15,23,42,0.72) 100%);
        z-index: 1;
        pointer-events: none;
    }

    .hero-content {
        position: relative;
        z-index: 2;
        max-width: 700px;
        padding: 1rem;
        text-align: center;
        margin: 0 auto;
    }
    @media (min-width: 768px) { .hero-content { text-align: left; padding: 2rem; margin: 0; } }
    
    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: rgba(255,255,255,0.1);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.2);
        padding: 0.4rem 1rem;
        border-radius: 50px;
        font-size: 0.8rem;
        font-weight: 600;
        margin-bottom: 1.5rem;
        color: #fff;
        animation: fadeInUp 0.6s ease;
    }
    .hero-badge .dot-live {
        width: 8px; height: 8px;
        background: #10b981;
        border-radius: 50%;
        animation: pulseLive 1.5s ease-in-out infinite;
    }
    @keyframes pulseLive {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.4; transform: scale(1.3); }
    }
    .hero h1 {
        font-size: 2.2rem;
        margin-bottom: 1.25rem;
        animation: fadeInUp 0.8s ease;
        line-height: 1.1;
        text-shadow: 0 2px 20px rgba(0,0,0,0.3);
    }
    @media (min-width: 576px) { .hero h1 { font-size: 2.75rem; } }
    @media (min-width: 768px) { .hero h1 { font-size: 3.5rem; } }
    @media (min-width: 992px) { .hero h1 { font-size: clamp(2.75rem, 5.5vw, 4.5rem); } }
    
    .hero h1 .highlight {
        background: var(--gradient-premium);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        font-style: italic;
    }
    .hero p {
        font-size: 1.05rem;
        opacity: 0.95;
        margin-bottom: 1.75rem;
        animation: fadeInUp 0.8s ease 0.2s both;
        text-shadow: 0 1px 10px rgba(0,0,0,0.3);
    }
    @media (min-width: 768px) { .hero p { font-size: 1.2rem; margin-bottom: 2.25rem; } }
    
    .hero-btns {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        animation: fadeInUp 0.8s ease 0.4s both;
    }
    @media (min-width: 576px) { .hero-btns { flex-direction: row; justify-content: center; } }
    @media (min-width: 768px) { .hero-btns { justify-content: flex-start; } }

    .scroll-indicator {
        position: absolute;
        bottom: 2rem;
        left: 50%;
        transform: translateX(-50%);
        z-index: 2;
        color: rgba(255,255,255,0.7);
        animation: bounce 2s infinite;
        font-size: 1.5rem;
    }
    @keyframes bounce {
        0%, 20%, 50%, 80%, 100% { transform: translateX(-50%) translateY(0); }
        40% { transform: translateX(-50%) translateY(-10px); }
        60% { transform: translateX(-50%) translateY(-5px); }
    }

    /* ===================================================================== */
    /* 📦 SECCIONES (SIN VIDEO, solo gradiente animado) */
    /* ===================================================================== */
    .section-grad {
        position: relative;
        overflow: hidden;
        padding: 4rem 0;
    }
    @media (min-width: 768px) { .section-grad { padding: 6rem 0; } }
    @media (min-width: 992px) { .section-grad { padding: 7rem 0; } }
    
    .section-grad::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(135deg, rgba(59,130,246,0.06) 0%, rgba(139,92,246,0.06) 50%, rgba(236,72,153,0.06) 100%);
        background-size: 200% 200%;
        animation: gradientShift 12s ease infinite;
        z-index: 0;
        pointer-events: none;
    }
    @keyframes gradientShift {
        0%, 100% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
    }
    .section-grad > .container { position: relative; z-index: 1; }

    .section-header {
        text-align: center;
        max-width: 650px;
        margin: 0 auto 3rem;
        padding: 0 1rem;
    }
    @media (min-width: 768px) { .section-header { margin: 0 auto 4rem; } }
    
    .section-header .section-tag {
        display: inline-block;
        background: var(--bg-secondary);
        color: var(--accent);
        padding: 0.35rem 1rem;
        border-radius: 50px;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1.5px;
        margin-bottom: 1rem;
        border: 1px solid var(--border);
    }
    .section-header h2 {
        font-size: 1.85rem;
        margin-bottom: 1rem;
        color: var(--text-primary);
    }
    @media (min-width: 576px) { .section-header h2 { font-size: 2.15rem; } }
    @media (min-width: 768px) { .section-header h2 { font-size: 2.65rem; } }
    
    .section-header h2 .accent {
        background: var(--gradient-premium);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
    }
    .section-header p {
        color: var(--text-secondary);
        font-size: 0.95rem;
    }
    @media (min-width: 768px) { .section-header p { font-size: 1.05rem; } }

    .productos-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
        padding: 0 1rem;
    }
    @media (min-width: 768px) { .productos-grid { gap: 2rem; padding: 0; } }
    
    .producto-card {
        background: var(--card-bg);
        border-radius: var(--radius);
        overflow: hidden;
        box-shadow: var(--shadow);
        transition: var(--transition);
        border: 1px solid var(--border);
        position: relative;
    }
    .producto-card:hover {
        transform: translateY(-8px);
        box-shadow: var(--shadow-lg), var(--shadow-glow);
        border-color: var(--accent);
    }
    .producto-img {
        position: relative;
        height: 250px;
        overflow: hidden;
        background: var(--bg-secondary);
    }
    @media (min-width: 768px) { .producto-img { height: 280px; } }
    .producto-img img {
        width: 100%; height: 100%;
        object-fit: cover;
        transition: transform 0.5s ease;
    }
    .producto-card:hover .producto-img img { transform: scale(1.08); }
    .producto-img .placeholder {
        width: 100%; height: 100%;
        display: flex; align-items: center; justify-content: center;
        color: var(--text-secondary);
        font-size: 3rem;
    }
    .producto-badge {
        position: absolute;
        top: 1rem; left: 1rem;
        background: var(--gradient-premium);
        color: #fff;
        padding: 0.35rem 0.9rem;
        border-radius: 50px;
        font-size: 0.7rem;
        font-weight: 700;
        box-shadow: 0 4px 12px rgba(139,92,246,0.3);
    }
    .producto-info { padding: 1.25rem; }
    @media (min-width: 768px) { .producto-info { padding: 1.5rem; } }
    .producto-info h4 { 
        font-size: 1rem; 
        margin-bottom: 0.5rem; 
        color: var(--text-primary);
        line-height: 1.3;
    }
    @media (min-width: 768px) { .producto-info h4 { font-size: 1.1rem; } }
    .producto-info .precio { 
        font-size: 1.15rem; 
        font-weight: 800; 
        background: var(--gradient-premium);
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        margin-bottom: 0.5rem; 
    }
    .producto-info .stock { font-size: 0.82rem; color: var(--text-secondary); }
    .stock-low { color: var(--warning); font-weight: 600; }
    .stock-out { color: var(--danger); font-weight: 600; }

    .sucursales-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.5rem;
        padding: 0 1rem;
    }
    @media (min-width: 576px) { .sucursales-grid { grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); } }
    @media (min-width: 768px) { 
        .sucursales-grid { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; padding: 0; } 
    }
    .sucursal-card {
        background: var(--card-bg);
        border-radius: var(--radius);
        overflow: hidden;
        box-shadow: var(--shadow);
        border: 1px solid var(--border);
        transition: var(--transition);
        cursor: pointer;
    }
    .sucursal-card:hover {
        transform: translateY(-8px);
        box-shadow: var(--shadow-lg), var(--shadow-glow);
        border-color: var(--accent);
    }
    .sucursal-card a {
        display: block;
        text-decoration: none;
        color: inherit;
    }
    .sucursal-img {
        height: 200px;
        overflow: hidden;
        background: var(--bg-secondary);
        position: relative;
    }
    .sucursal-img img {
        width: 100%; height: 100%;
        object-fit: cover;
        transition: transform 0.5s ease;
    }
    .sucursal-card:hover .sucursal-img img { transform: scale(1.08); }
    .sucursal-img .placeholder {
        width: 100%; height: 100%;
        display: flex; align-items: center; justify-content: center;
        font-size: 3rem;
        background: var(--gradient-dark);
        color: rgba(255,255,255,0.7);
    }
    .sucursal-img .map-overlay {
        position: absolute;
        inset: 0;
        background: rgba(59,130,246,0.85);
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: var(--transition);
        color: #fff;
        font-weight: 700;
        font-size: 1rem;
        gap: 0.5rem;
    }
    .sucursal-card:hover .map-overlay { opacity: 1; }
    .sucursal-info { padding: 1.25rem; }
    @media (min-width: 768px) { .sucursal-info { padding: 1.5rem; } }
    .sucursal-info h4 {
        margin-bottom: 0.75rem;
        color: var(--text-primary);
        font-size: 1.1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .sucursal-info h4 i { color: var(--accent); }
    .sucursal-info p {
        color: var(--text-secondary);
        margin-bottom: 0.5rem;
        font-size: 0.85rem;
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
    }
    .sucursal-info p i {
        color: var(--accent);
        margin-top: 4px;
        width: 16px;
        flex-shrink: 0;
    }

    .cta-section {
        background: var(--gradient-dark);
        color: var(--text-light);
        text-align: center;
        padding: 4rem 1rem;
        position: relative;
        overflow: hidden;
    }
    .cta-section::before {
        content: '';
        position: absolute;
        inset: 0;
        background: radial-gradient(circle at 20% 50%, rgba(139,92,246,0.3), transparent 50%),
                    radial-gradient(circle at 80% 50%, rgba(236,72,153,0.25), transparent 50%);
        pointer-events: none;
    }
    .cta-section > .container { position: relative; z-index: 2; }
    @media (min-width: 768px) { .cta-section { padding: 5rem 2rem; } }
    @media (min-width: 992px) { .cta-section { padding: 6rem 0; } }
    .cta-section h2 { font-size: 1.75rem; margin-bottom: 1rem; }
    @media (min-width: 768px) { .cta-section h2 { font-size: 2.5rem; } }
    .cta-section p { 
        font-size: 1rem; 
        opacity: 0.9; 
        max-width: 600px; 
        margin: 0 auto 2rem;
    }
    @media (min-width: 768px) { .cta-section p { font-size: 1.15rem; } }

    /* ===================================================================== */
    /* 🦶 FOOTER */
    /* ===================================================================== */
    footer {
        background: var(--gradient-dark);
        color: var(--text-light);
        padding: 4rem 0 2rem;
        position: relative;
        overflow: hidden;
    }
    footer::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        background: var(--gradient-premium);
    }
    .footer-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 2.5rem;
        margin-bottom: 2.5rem;
        padding: 0 1rem;
    }
    @media (min-width: 576px) { .footer-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 992px) { 
        .footer-grid { grid-template-columns: 1.5fr 1fr 1fr; gap: 3rem; padding: 0; margin-bottom: 3rem; } 
    }
    .footer-col h5 { 
        color: #fff; 
        margin-bottom: 1.25rem; 
        font-size: 1.05rem;
        font-family: 'Playfair Display', serif;
        font-weight: 700;
        position: relative;
        padding-bottom: 0.75rem;
    }
    .footer-col h5::after {
        content: '';
        position: absolute;
        bottom: 0; left: 0;
        width: 40px; height: 3px;
        background: var(--gradient-premium);
        border-radius: 3px;
    }
    .footer-brand {
        font-family: 'Playfair Display', serif;
        font-size: 1.5rem;
        font-weight: 800;
        background: linear-gradient(90deg, #60a5fa, #a78bfa, #f472b6, #60a5fa);
        background-size: 300% 100%;
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        animation: shimmerText 5s ease-in-out infinite;
        margin-bottom: 1rem;
        display: inline-block;
    }
    .footer-col p {
        color: rgba(255,255,255,0.7);
        font-size: 0.92rem;
        line-height: 1.7;
        margin-bottom: 1.25rem;
    }
    .footer-contact-item {
        display: flex;
        align-items: flex-start;
        gap: 0.85rem;
        color: rgba(255,255,255,0.75);
        text-decoration: none;
        margin-bottom: 1rem;
        transition: var(--transition);
        font-size: 0.92rem;
    }
    .footer-contact-item:hover {
        color: #fff;
        transform: translateX(4px);
    }
    .footer-contact-item i {
        width: 36px; height: 36px;
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.15);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #60a5fa;
        font-size: 1rem;
        flex-shrink: 0;
        transition: var(--transition);
    }
    .footer-contact-item:hover i {
        background: var(--gradient-premium);
        color: #fff;
        border-color: transparent;
        transform: rotate(-8deg) scale(1.05);
    }
    .footer-socials {
        display: flex;
        gap: 0.85rem;
        margin-top: 0.5rem;
    }
    .social-btn {
        width: 44px; height: 44px;
        border-radius: 50%;
        background: rgba(255,255,255,0.08);
        border: 1px solid rgba(255,255,255,0.15);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 1.15rem;
        text-decoration: none;
        transition: var(--transition);
        position: relative;
        overflow: hidden;
    }
    .social-btn::before {
        content: '';
        position: absolute;
        inset: 0;
        background: var(--gradient-premium);
        opacity: 0;
        transition: var(--transition);
        z-index: -1;
    }
    .social-btn:hover {
        color: #fff;
        transform: translateY(-4px) rotate(8deg);
        border-color: transparent;
        box-shadow: 0 8px 20px rgba(139,92,246,0.4);
    }
    .social-btn:hover::before { opacity: 1; }
    .footer-bottom {
        text-align: center;
        padding-top: 2rem;
        border-top: 1px solid rgba(255,255,255,0.1);
        color: rgba(255,255,255,0.6);
        font-size: 0.85rem;
    }
    .footer-bottom .made-with { display: inline-flex; align-items: center; gap: 0.4rem; }
    .footer-bottom .heart {
        color: #ec4899;
        animation: heartbeat 1.5s ease-in-out infinite;
    }
    @keyframes heartbeat {
        0%, 100% { transform: scale(1); }
        25% { transform: scale(1.2); }
        50% { transform: scale(1); }
    }

    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .fade-in-view {
        opacity: 0;
        transform: translateY(30px);
        transition: opacity 0.8s ease, transform 0.8s ease;
    }
    .fade-in-view.visible {
        opacity: 1;
        transform: translateY(0);
    }

    .theme-toggle {
        background: transparent;
        border: 2px solid var(--border);
        color: var(--text-primary);
        width: 38px;
        height: 38px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: var(--transition);
        margin-right: 0.5rem;
    }
    .theme-toggle:hover {
        border-color: var(--accent);
        background: var(--accent);
        color: #fff;
        transform: rotate(180deg);
    }

    .container { padding-left: 1rem; padding-right: 1rem; }
    @media (min-width: 576px) { .container { padding-left: 1.5rem; padding-right: 1.5rem; } }
    @media (min-width: 768px) { .container { padding-left: 2rem; padding-right: 2rem; } }

    .modal-content {
        background: var(--card-bg);
        color: var(--text-primary);
        border-radius: var(--radius-lg);
        border: 1px solid var(--border);
    }
    .modal-header, .modal-footer { border-color: var(--border); }
    .modal-icon-circle {
        width: 80px; height: 80px;
        border-radius: 50%;
        background: var(--gradient-premium);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 2.5rem;
        margin: 0 auto 1.5rem;
        box-shadow: 0 10px 30px rgba(139,92,246,0.4);
    }

    @media (max-width: 375px) {
        .hero h1 { font-size: 1.85rem; }
        .hero p { font-size: 0.92rem; }
        .btn-premium, .btn-glass { padding: 0.75rem 1.25rem; font-size: 0.9rem; }
        .producto-img { height: 200px; }
    }
</style>
</head>
<body>

    <!-- ===================================================================== -->
    <!-- 🧭 NAVBAR PREMIUM -->
    <!-- ===================================================================== -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <span class="brand-animated">Casa de Moda <?=e($nombre_empresa)?><span class="brand-dot">.</span></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse justify-content-end" id="navMenu">
                <ul class="navbar-nav align-items-lg-center">
                    
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-collection me-1"></i> Colección
                        </a>
                        <ul class="dropdown-menu">
                            <li><div class="dropdown-header-premium">🔥 Más Vendidos</div></li>
                            <?php if(!empty($productosMasVendidos)): ?>
                                <?php foreach($productosMasVendidos as $p): ?>
                                    <li>
                                        <a class="product-dropdown-item" 
                                           href="<?= $url_catalogo ?>" 
                                           <?= $requiere_modal ? 'data-role-block="true"' : '' ?>>
                                            <?php if(!empty($p['imagen_url'])): ?>
                                                <img src="<?= e($p['imagen_url']) ?>" alt="<?= e($p['nombre']) ?>">
                                            <?php else: ?>
                                                <div style="width:44px;height:44px;border-radius:8px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;">
                                                    <i class="bi bi-image text-secondary"></i>
                                                </div>
                                            <?php endif; ?>
                                            <div class="info">
                                                <strong><?= e($p['nombre']) ?></strong>
                                                <span>Bs. <?= number_format((float)$p['precio_base'], 2) ?></span>
                                            </div>
                                            <?php if((int)($p['total_vendido'] ?? 0) > 0): ?>
                                                <span class="badge-sold"><?= (int)$p['total_vendido'] ?> vend.</span>
                                            <?php endif; ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="product-dropdown-item" 
                                       href="<?= $url_catalogo ?>" 
                                       <?= $requiere_modal ? 'data-role-block="true"' : '' ?>
                                       style="background:var(--gradient-premium);color:#fff;justify-content:center;font-weight:700;">
                                        Ver todo el catálogo <i class="bi bi-arrow-right"></i>
                                    </a>
                                </li>
                            <?php else: ?>
                                <li><p class="text-center text-secondary py-3 mb-0" style="font-size:0.85rem;">Aún no hay productos</p></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#sucursales" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-geo-alt me-1"></i> Sucursales
                        </a>
                        <ul class="dropdown-menu">
                            <li><div class="dropdown-header-premium">📍 Nuestras Ubicaciones</div></li>
                            <?php if(!empty($sucursales)): ?>
                                <?php foreach($sucursales as $s): ?>
                                    <li>
                                        <a class="sucursal-dropdown-item" 
                                           href="<?= !empty($s['latitud']) && !empty($s['longitud']) 
                                                  ? 'https://www.google.com/maps?q=' . $s['latitud'] . ',' . $s['longitud'] 
                                                  : 'https://www.google.com/maps/search/' . urlencode($s['nombre'] . ' ' . ($s['direccion_completa'] ?? $s['direccion'] ?? '')) ?>" 
                                           target="_blank" rel="noopener">
                                            <div class="icon-circle"><i class="bi bi-shop"></i></div>
                                            <div class="info">
                                                <strong><?= e($s['nombre']) ?></strong>
                                                <small><?= e($s['direccion_completa'] ?? $s['direccion'] ?? 'Ver ubicación') ?></small>
                                            </div>
                                            <i class="bi bi-arrow-right arrow"></i>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <li><p class="text-center text-secondary py-3 mb-0" style="font-size:0.85rem;">Próximamente</p></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    
                    <li class="nav-item">
                        <a class="nav-link" 
                           href="<?= $url_catalogo ?>" 
                           <?= $requiere_modal ? 'data-role-block="true"' : '' ?>>
                            <i class="bi bi-grid-3x3-gap me-1"></i> Catálogo
                        </a>
                    </li>
                    
                    <li class="nav-item">
                        <button class="theme-toggle" id="themeToggle" title="Cambiar tema">
                            <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
                        </button>
                    </li>
                    
                    <?php if($usuario_id): ?>
                        <li class="nav-item dropdown ms-lg-2">
                            <a class="nav-link dropdown-toggle btn btn-nav" href="#" role="button" data-bs-toggle="dropdown">
                                <i class="bi bi-person-circle me-1"></i><?=e($_SESSION['user_nombre'] ?? 'Mi Cuenta')?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="<?= $es_admin ? 'admin/index.php' : 'clientes/index.php' ?>"><i class="bi bi-person me-2"></i>Mi Cuenta</a></li>
                                <li><a class="dropdown-item" href="mis-pedidos.php"><i class="bi bi-box me-2"></i>Mis Pedidos</a></li>
                                <?php if ($es_admin): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="admin/index.php"><i class="bi bi-gear me-2"></i>Panel Admin</a></li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Cerrar Sesión</a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item ms-lg-2">
                            <a href="admin/login.php" class="btn-outline-premium">Ingresar</a>
                        </li>
                        <li class="nav-item ms-lg-2">
                            <a href="clientes/register.php" class="btn btn-nav">Crear Cuenta</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- ===================================================================== -->
    <!-- 🎥 HERO CON VIDEO FLUIDO + AUTO-RECOVERY -->
    <!-- ===================================================================== -->
    <section class="hero" id="heroSection">
        <!-- Fallback: gradiente animado (siempre visible detrás del video) -->
        <div class="hero-fallback" id="heroFallback"></div>
        
        <!-- Video único con loop nativo (más estable que doble video) -->
        <?php if ($video_existe): ?>
        <div class="hero-video-layer">
            <video id="heroVideo" class="hero-video" 
                   autoplay muted loop playsinline 
                   preload="auto">
                <source src="assets/video/fondo_mantas.mp4" type="video/mp4">
            </video>
        </div>
        <?php endif; ?>
        
        <div class="container">
            <div class="hero-content">
                <div class="hero-badge">
                    <span class="dot-live"></span>
                    Nueva Colección disponible
                </div>
                <h1>Mantas Andinas<br><span class="highlight">con Alma</span></h1>
                <p>Tejidos artesanales de alta calidad, diseñados para calentar tu hogar y contar historias de nuestra cultura.</p>
                <div class="hero-btns">
                    <a href="<?= $url_catalogo ?>" <?= $requiere_modal ? 'data-role-block="true"' : '' ?> class="btn-premium">
                        Ver Colección <i class="bi bi-arrow-right"></i>
                    </a>
                    <a href="#sucursales" class="btn-glass">
                        <i class="bi bi-geo-alt"></i> Visítanos
                    </a>
                </div>
            </div>
        </div>

        <div class="scroll-indicator">
            <i class="bi bi-chevron-double-down"></i>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- 📦 PRODUCTOS DESTACADOS (SIN VIDEO, solo gradiente) -->
    <!-- ===================================================================== -->
    <section id="productos" class="section-grad">
        <div class="container">
            <div class="section-header fade-in-view">
                <span class="section-tag">⭐ Selección Especial</span>
                <h2>Más <span class="accent">Vendidos</span></h2>
                <p>Los favoritos de nuestra comunidad, tejidos con dedicación y materiales premium.</p>
            </div>
            <div class="productos-grid">
                <?php if(!empty($productosDestacados)): ?>
                    <?php foreach($productosDestacados as $p): 
                        $stockMin = isset($p['stock_min']) ? (int)$p['stock_min'] : 5;
                    ?>
                    <div class="producto-card fade-in-view">
                        <div class="producto-img">
                            <?php if(!empty($p['imagen_url']) && file_exists(__DIR__ . '/' . $p['imagen_url'])): ?>
                                <img src="<?= e($p['imagen_url']) ?>" alt="<?= e($p['nombre']) ?>" loading="lazy">
                            <?php else: ?>
                                <div class="placeholder"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                            <?php if($stockMin < 2 && $stockMin > 0): ?>
                                <span class="producto-badge">🔥 Últimas unidades</span>
                            <?php elseif($stockMin === 0): ?>
                                <span class="producto-badge" style="background:var(--warning);">Agotado</span>
                            <?php else: ?>
                                <span class="producto-badge" style="background:var(--success);">✨ Disponible</span>
                            <?php endif; ?>
                        </div>
                        <div class="producto-info">
                            <h4><?= e($p['nombre']) ?></h4>
                            <div class="precio">Bs. <?= number_format((float)$p['precio_base'], 2) ?></div>
                            <div class="stock">
                                <?php if($stockMin > 0): ?>
                                    <span class="<?= $stockMin < 5 ? 'stock-low' : '' ?>">
                                        <?= $stockMin >= 5 ? '✅ En stock' : '⚠️ Pocas unidades' ?>
                                    </span>
                                <?php else: ?>
                                    <span class="stock-out">❌ Sin stock</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12 text-center text-secondary py-5">
                        <p>Próximamente nuestros productos destacados</p>
                    </div>
                <?php endif; ?>
            </div>
            <div class="text-center mt-5 fade-in-view">
                <a href="<?= $url_catalogo ?>" <?= $requiere_modal ? 'data-role-block="true"' : '' ?> class="btn-premium">
                    Ver Todo el Catálogo <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- 📍 SUCURSALES (SIN VIDEO, solo gradiente) -->
    <!-- ===================================================================== -->
    <section id="sucursales" class="section-grad">
        <div class="container">
            <div class="section-header fade-in-view">
                <span class="section-tag">📍 Encuéntranos</span>
                <h2>Nuestras <span class="accent">Sucursales</span></h2>
                <p>Visítanos en persona para sentir la calidad de nuestros tejidos y recibir asesoría personalizada.</p>
            </div>
            <div class="sucursales-grid">
                <?php if(!empty($sucursales)): ?>
                    <?php foreach($sucursales as $s): 
                        $mapUrl = (!empty($s['latitud']) && !empty($s['longitud']))
                            ? 'https://www.google.com/maps?q=' . $s['latitud'] . ',' . $s['longitud']
                            : 'https://www.google.com/maps/search/' . urlencode($s['nombre'] . ' ' . ($s['direccion_completa'] ?? $s['direccion'] ?? ''));
                    ?>
                    <div class="sucursal-card fade-in-view">
                        <a href="<?= $mapUrl ?>" target="_blank" rel="noopener">
                            <div class="sucursal-img">
                                <?php if(!empty($s['imagen_url'])): ?>
                                    <?php 
                                    $imgPath = '';
                                    if(file_exists(__DIR__ . '/uploads/sucursales/' . $s['imagen_url'])) {
                                        $imgPath = 'uploads/sucursales/' . $s['imagen_url'];
                                    } elseif(file_exists(__DIR__ . '/' . $s['imagen_url'])) {
                                        $imgPath = $s['imagen_url'];
                                    }
                                    ?>
                                    <?php if($imgPath): ?>
                                        <img src="<?= e($imgPath) ?>" alt="<?= e($s['nombre']) ?>" loading="lazy">
                                    <?php else: ?>
                                        <div class="placeholder"><i class="bi bi-building"></i></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="placeholder"><i class="bi bi-building"></i></div>
                                <?php endif; ?>
                                <div class="map-overlay">
                                    <i class="bi bi-map-fill"></i> Abrir en Google Maps
                                </div>
                            </div>
                            <div class="sucursal-info">
                                <h4><i class="bi bi-geo-alt-fill"></i> <?= e($s['nombre']) ?></h4>
                                <p><i class="bi bi-house-door"></i> <?= e($s['direccion_completa'] ?? $s['direccion'] ?? 'Dirección no disponible') ?></p>
                                <p><i class="bi bi-telephone"></i> <?= e($s['telefono'] ?? 'No disponible') ?></p>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12 text-center text-secondary py-4">
                        <i class="bi bi-building display-4 d-block mb-3"></i>
                        <p>Próximamente nuestras sucursales</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- 📣 CTA FINAL -->
    <!-- ===================================================================== -->
    <section class="cta-section">
        <div class="container">
            <h2 class="fade-in-view">¿Listo para llevar una pieza de cultura a tu hogar?</h2>
            <p class="fade-in-view">Compra en línea con envío a todo el país o visítanos en nuestras sucursales para una experiencia única.</p>
            <a href="<?= $url_catalogo ?>" <?= $requiere_modal ? 'data-role-block="true"' : '' ?> class="btn-premium fade-in-view">
                Comprar Ahora <i class="bi bi-bag-fill"></i>
            </a>
        </div>
    </section>

    <!-- ===================================================================== -->
    <!-- 🦶 FOOTER -->
    <!-- ===================================================================== -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                
                <div class="footer-col">
                    <div class="footer-brand">Casa de Moda <?=e($nombre_empresa)?>.</div>
                    <p><?= e($descripcion_empresa) ?>. Tejemos con amor cada pieza para preservar la tradición andina y llevar calidez a tu hogar.</p>
                    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-top:1rem;">
                        <span style="background:rgba(255,255,255,0.08);padding:0.35rem 0.85rem;border-radius:50px;font-size:0.75rem;color:rgba(255,255,255,0.8);border:1px solid rgba(255,255,255,0.1);">
                            <i class="bi bi-shield-check text-success me-1"></i> Pago Seguro
                        </span>
                        <span style="background:rgba(255,255,255,0.08);padding:0.35rem 0.85rem;border-radius:50px;font-size:0.75rem;color:rgba(255,255,255,0.8);border:1px solid rgba(255,255,255,0.1);">
                            <i class="bi bi-truck text-info me-1"></i> Envío Nacional
                        </span>
                        <span style="background:rgba(255,255,255,0.08);padding:0.35rem 0.85rem;border-radius:50px;font-size:0.75rem;color:rgba(255,255,255,0.8);border:1px solid rgba(255,255,255,0.1);">
                            <i class="bi bi-heart-fill text-danger me-1"></i> Hecho a mano
                        </span>
                    </div>
                </div>
                
                <div class="footer-col">
                    <h5>Contacto</h5>
                    <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $telefono_empresa)) ?>" class="footer-contact-item">
                        <i class="bi bi-telephone-fill"></i>
                        <div>
                            <div style="font-size:0.75rem;color:rgba(255,255,255,0.5);">Teléfono</div>
                            <div><?= e($telefono_empresa) ?></div>
                        </div>
                    </a>
                    <a href="mailto:<?= e($email_empresa) ?>" class="footer-contact-item">
                        <i class="bi bi-envelope-fill"></i>
                        <div>
                            <div style="font-size:0.75rem;color:rgba(255,255,255,0.5);">Email</div>
                            <div><?= e($email_empresa) ?></div>
                        </div>
                    </a>
                    <?php if(!empty($whatsapp_url)): ?>
                    <a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $whatsapp_url)) ?>" target="_blank" class="footer-contact-item">
                        <i class="bi bi-whatsapp"></i>
                        <div>
                            <div style="font-size:0.75rem;color:rgba(255,255,255,0.5);">WhatsApp</div>
                            <div>Escríbenos ahora</div>
                        </div>
                    </a>
                    <?php endif; ?>
                    <div class="footer-contact-item" style="cursor:default;">
                        <i class="bi bi-geo-alt-fill"></i>
                        <div>
                            <div style="font-size:0.75rem;color:rgba(255,255,255,0.5);">Dirección</div>
                            <div><?= e($direccion_empresa) ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="footer-col">
                    <h5>Síguenos</h5>
                    <p style="margin-bottom:1.25rem;">Conecta con nosotros en redes sociales y sé parte de nuestra comunidad artesanal.</p>
                    <div class="footer-socials">
                        <?php if(!empty($facebook_url)): ?>
                            <a href="<?= e($facebook_url) ?>" target="_blank" class="social-btn" title="Facebook"><i class="bi bi-facebook"></i></a>
                        <?php endif; ?>
                        <?php if(!empty($instagram_url)): ?>
                            <a href="<?= e($instagram_url) ?>" target="_blank" class="social-btn" title="Instagram"><i class="bi bi-instagram"></i></a>
                        <?php endif; ?>
                        <?php if(!empty($tiktok_url)): ?>
                            <a href="<?= e($tiktok_url) ?>" target="_blank" class="social-btn" title="TikTok"><i class="bi bi-tiktok"></i></a>
                        <?php endif; ?>
                        <?php if(!empty($whatsapp_url)): ?>
                            <a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $whatsapp_url)) ?>" target="_blank" class="social-btn" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                        <?php endif; ?>
                        <?php if(empty($facebook_url) && empty($instagram_url) && empty($tiktok_url) && empty($whatsapp_url)): ?>
                            <span style="color:rgba(255,255,255,0.5);font-size:0.85rem;">Redes sociales próximamente</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="footer-bottom">
                <div class="made-with">
                    © <?= date('Y') ?> Casa de Moda <?=e($nombre_empresa)?>. Todos los derechos reservados.
                </div>
                <div style="margin-top:0.5rem;">
                    Hecho con <span class="heart">❤</span> en Bolivia
                </div>
            </div>
        </div>
    </footer>

    <!-- ===================================================================== -->
    <!-- 🚫 MODAL: Solo clientes pueden reservar -->
    <!-- ===================================================================== -->
    <div class="modal fade" id="roleModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center p-5">
                    <div class="modal-icon-circle">
                        <i class="bi bi-lock-fill"></i>
                    </div>
                    <h4 class="mb-3">Acceso Restringido</h4>
                    <p class="text-secondary mb-4">
                        El catálogo y las reservas están disponibles <strong>solo para clientes registrados</strong>.<br>
                        Tu rol actual: <span class="badge bg-warning text-dark"><?= e($usuario_tipo ?: 'desconocido') ?></span>
                    </p>
                    <div class="d-flex gap-2 justify-content-center flex-wrap">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                        <?php if($es_admin): ?>
                            <a href="admin/index.php" class="btn btn-premium"><i class="bi bi-gear"></i> Ir al Panel Admin</a>
                        <?php elseif($es_vendedor): ?>
                            <a href="vendedores/index.php" class="btn btn-premium"><i class="bi bi-person-badge"></i> Ir al Panel Vendedor</a>
                        <?php endif; ?>
                        <a href="logout.php" class="btn btn-outline-premium"><i class="bi bi-box-arrow-right"></i> Cerrar Sesión</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // 🌗 TOGGLE TEMA
        const themeToggle = document.getElementById('themeToggle');
        const themeIcon = document.getElementById('themeIcon');
        const html = document.documentElement;
        const savedTheme = localStorage.getItem('theme') || 'light';
        html.setAttribute('data-theme', savedTheme);
        updateThemeIcon(savedTheme);
        
        themeToggle.addEventListener('click', () => {
            const currentTheme = html.getAttribute('data-theme');
            const newTheme = currentTheme === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeIcon(newTheme);
        });
        
        function updateThemeIcon(theme) {
            if (theme === 'dark') {
                themeIcon.classList.remove('bi-moon-stars-fill');
                themeIcon.classList.add('bi-sun-fill');
            } else {
                themeIcon.classList.remove('bi-sun-fill');
                themeIcon.classList.add('bi-moon-stars-fill');
            }
        }
        
        // 🧭 NAVBAR SCROLL
        window.addEventListener('scroll', () => {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 50) navbar.classList.add('scrolled');
            else navbar.classList.remove('scrolled');
        });
        
        // 🔗 SMOOTH SCROLL
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                const href = this.getAttribute('href');
                if (href === '#' || this.hasAttribute('data-bs-toggle')) return;
                const target = document.querySelector(href);
                if (target) {
                    e.preventDefault();
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
        
        // 🚫 BLOQUEO DE ACCESO A CATÁLOGO
        const requiereModal = <?= $requiere_modal ? 'true' : 'false' ?>;
        if (requiereModal) {
            document.querySelectorAll('[data-role-block="true"]').forEach(el => {
                el.addEventListener('click', function(e) {
                    e.preventDefault();
                    const modal = new bootstrap.Modal(document.getElementById('roleModal'));
                    modal.show();
                });
            });
        }
        
        // ✨ FADE IN AL HACER SCROLL
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -50px 0px' });
        document.querySelectorAll('.fade-in-view').forEach(el => observer.observe(el));
        
        // =====================================================================
        // 🎬 VIDEO FLUIDO CON AUTO-RECOVERY (SOLO HERO)
        // =====================================================================
        document.addEventListener('DOMContentLoaded', () => {
            const video = document.getElementById('heroVideo');
            const fallback = document.getElementById('heroFallback');
            
            if (!video) return;
            
            let lastTime = 0;
            let stuckCount = 0;
            let recoveryAttempts = 0;
            const MAX_RECOVERY = 3;
            
            // ✅ Forzar reproducción
            const forcePlay = () => {
                const promise = video.play();
                if (promise !== undefined) {
                    promise.then(() => {
                        video.classList.add('playing');
                        stuckCount = 0;
                    }).catch(err => {
                        console.warn('⚠️ Autoplay bloqueado:', err.name);
                        document.addEventListener('click', () => {
                            video.play().then(() => video.classList.add('playing')).catch(() => {});
                        }, { once: true });
                    });
                }
            };
            
            // ✅ Detectar si el video se cuelga (currentTime no avanza)
            const checkStuck = () => {
                if (video.paused || video.ended) return;
                
                if (video.currentTime === lastTime) {
                    stuckCount++;
                    if (stuckCount >= 3) {
                        console.warn('🔄 Video colgado, intentando recuperar...');
                        recoveryAttempts++;
                        
                        if (recoveryAttempts <= MAX_RECOVERY) {
                            video.pause();
                            video.currentTime = 0;
                            video.load();
                            setTimeout(forcePlay, 300);
                        } else {
                            console.error('❌ Video no funciona, usando gradiente de fondo');
                            video.style.display = 'none';
                            if (fallback) fallback.style.display = 'block';
                        }
                        stuckCount = 0;
                    }
                } else {
                    stuckCount = 0;
                    lastTime = video.currentTime;
                }
            };
            
            // ✅ Eventos del video
            video.addEventListener('loadeddata', () => {
                console.log('✅ Video cargado, iniciando reproducción');
                forcePlay();
            });
            
            video.addEventListener('canplay', () => {
                if (!video.classList.contains('playing')) {
                    forcePlay();
                }
            });
            
            video.addEventListener('playing', () => {
                video.classList.add('playing');
                stuckCount = 0;
            });
            
            video.addEventListener('error', (e) => {
                console.error('❌ Error del video:', e);
                video.style.display = 'none';
                if (fallback) fallback.style.display = 'block';
            });
            
            // ✅ Verificar cada 1 segundo si el video está colgado
            setInterval(checkStuck, 1000);
            
            // ✅ Si ya está precargado (cache del navegador)
            if (video.readyState >= 2) {
                forcePlay();
            }
            
            // ✅ Pausar cuando el hero no es visible (ahorra CPU/batería)
            const heroObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        if (video.paused && video.classList.contains('playing')) {
                            video.play().catch(() => {});
                        }
                    } else {
                        video.pause();
                    }
                });
            }, { threshold: 0.1 });
            
            const hero = document.getElementById('heroSection');
            if (hero) heroObserver.observe(hero);
            
            // ✅ Pausar cuando la pestaña está oculta
            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    video.pause();
                } else {
                    video.play().catch(() => {});
                }
            });
        });
    </script>
</body>
</html>