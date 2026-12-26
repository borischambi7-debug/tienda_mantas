<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';

// Verificar si el modo mantenimiento está activo
try {
    $stmt = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave = 'modo_mantenimiento'");
    $modo_mantenimiento = $stmt->fetchColumn();
    
    // Si NO está en mantenimiento, redirigir al home
    if ($modo_mantenimiento !== '1') {
        header('Location: index.php');
        exit;
    }
    
    // Obtener configuración de la empresa
    $config = [];
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'logo_url', 'telefono_empresa', 'email_empresa', 'mensaje_factura')");
    while ($row = $stmt->fetch()) {
        $config[$row['clave']] = $row['valor'];
    }
} catch (Exception $e) {
    die('Error de conexión');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema en Mantenimiento | <?= htmlspecialchars($config['nombre_empresa'] ?? 'JHUNTITU') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --primary: #3b82f6;
            --dark: #0f172a;
        }
        body {
            background: linear-gradient(135deg, var(--dark) 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: system-ui, -apple-system, sans-serif;
            color: #f8fafc;
        }
        .maintenance-box {
            text-align: center;
            padding: 3rem 2rem;
            max-width: 600px;
        }
        .logo-container {
            margin-bottom: 2rem;
        }
        .logo-container img {
            max-width: 200px;
            height: auto;
            border-radius: 12px;
        }
        .maintenance-icon {
            font-size: 5rem;
            color: var(--primary);
            margin-bottom: 1.5rem;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.8; transform: scale(1.05); }
        }
        h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .message {
            font-size: 1.125rem;
            color: #94a3b8;
            line-height: 1.6;
            margin-bottom: 2rem;
        }
        .contact-info {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 12px;
            padding: 1.5rem;
            margin-top: 2rem;
        }
        .contact-info i {
            color: var(--primary);
            margin-right: 0.5rem;
        }
        .admin-access {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        .admin-access a {
            color: #60a5fa;
            text-decoration: none;
            font-size: 0.875rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        .admin-access a:hover {
            text-decoration: underline;
        }
        .admin-access .badge {
            background: rgba(96, 165, 250, 0.2);
            color: #60a5fa;
            border: 1px solid rgba(96, 165, 250, 0.3);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            margin-left: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="maintenance-box">
        <div class="logo-container">
            <?php if (!empty($config['logo_url']) && file_exists($config['logo_url'])): ?>
                <img src="<?= htmlspecialchars($config['logo_url']) ?>" alt="Logo">
            <?php else: ?>
                <div class="bg-primary rounded-circle d-inline-flex align-items-center justify-content-center" style="width:150px;height:150px;">
                    <i class="bi bi-building text-white" style="font-size:4rem;"></i>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="maintenance-icon">
            <i class="bi bi-tools"></i>
        </div>
        
        <h1>Sistema en Mantenimiento</h1>
        
        <p class="message">
            Estamos realizando mejoras en nuestro sistema para brindarte un mejor servicio. 
            Disculpa las molestias. Estaremos de vuelta muy pronto.
        </p>
        
        <?php if (!empty($config['mensaje_factura'])): ?>
        <div class="alert alert-info mb-4">
            <i class="bi bi-info-circle me-2"></i>
            <?= nl2br(htmlspecialchars($config['mensaje_factura'])) ?>
        </div>
        <?php endif; ?>
        
        <div class="contact-info">
            <h5 class="mb-3"><i class="bi bi-telephone me-2"></i>Información de Contacto</h5>
            <?php if (!empty($config['telefono_empresa'])): ?>
            <p class="mb-2">
                <i class="bi bi-telephone"></i>
                <?= htmlspecialchars($config['telefono_empresa']) ?>
            </p>
            <?php endif; ?>
            <?php if (!empty($config['email_empresa'])): ?>
            <p class="mb-0">
                <i class="bi bi-envelope"></i>
                <?= htmlspecialchars($config['email_empresa']) ?>
            </p>
            <?php endif; ?>
        </div>
        
        <!-- ✅ ACCESO PARA ADMINISTRADORES -->
        <div class="admin-access">
            <a href="admin/login.php" class="btn btn-outline-info btn-sm">
                <i class="bi bi-shield-lock"></i>
                Acceso Administradores
                <span class="badge">Solo Admin</span>
            </a>
            <p class="small text-secondary mt-2">
                Si eres administrador, puedes ingresar para gestionar el sistema
            </p>
        </div>
    </div>
</body>
</html>