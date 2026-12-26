<?php
declare(strict_types=1);
session_start();

// 🔐 Verificar autenticación y rol
if (!isset($_SESSION['user_id']) || ($_SESSION['user_tipo'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

// Conexión a BD
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// 📊 Estadísticas para el dashboard
$totalProductos = (int)($pdo->query("SELECT COUNT(*) FROM productos WHERE estado_sistema='activo'")->fetchColumn() ?: 0);
$pedidosPendientes = (int)($pdo->query("SELECT COUNT(*) FROM pedidos WHERE estado='pendiente'")->fetchColumn() ?: 0);
$ventasHoy = (float)($pdo->query("SELECT COALESCE(SUM(total),0) FROM pedidos WHERE DATE(fecha)=CURDATE()")->fetchColumn() ?: 0);
$clientesActivos = (int)($pdo->query("SELECT COUNT(*) FROM usuarios WHERE tipo='cliente' AND estado_sistema='activo'")->fetchColumn() ?: 0);

// 🔔 Contar alertas de stock crítico (< 2 unidades)
$alertasStockCount = (int)($pdo->query("
    SELECT COUNT(*)
    FROM stock s
    JOIN variantes v ON s.variante_id = v.id
    JOIN productos p ON v.producto_id = p.id
    WHERE p.estado_sistema = 'activo' AND v.estado = 'activo' AND s.cantidad < 2
")->fetchColumn() ?: 0);

// 🔔 Obtener detalles de alertas para el modal
$alertasStockDetalles = [];
if ($alertasStockCount > 0) {
    $alertasStockDetalles = $pdo->query("
        SELECT p.nombre, v.talla, v.color, s.cantidad, suc.nombre as sucursal
        FROM stock s
        JOIN variantes v ON s.variante_id = v.id
        JOIN productos p ON v.producto_id = p.id
        JOIN sucursales suc ON s.sucursal_id = suc.id
        WHERE p.estado_sistema = 'activo' AND v.estado = 'activo' AND s.cantidad < 2
        ORDER BY s.cantidad ASC, suc.nombre
        LIMIT 10
    ")->fetchAll();
}

// 🖼️ Obtener configuración del logo para el dashboard
$logo_url = '';
try {
    $stmt = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave = 'logo_url' LIMIT 1");
    $logo_url = $stmt->fetchColumn() ?: '';
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $_COOKIE['theme'] ?? 'dark' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard | JHUNTITU Admin</title>
    
    <!-- Fuentes y Librerías -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-card: rgba(30, 41, 59, 0.6);
            --bg-card-hover: rgba(59, 130, 246, 0.15);
            --border: rgba(255, 255, 255, 0.1);
            --border-hover: rgba(59, 130, 246, 0.5);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --accent: #3b82f6;
            --accent-hover: #60a5fa;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --purple: #a78bfa;
            --pink: #f472b6;
            --cyan: #22d3ee;
            --gradient-1: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.4);
            --radius: 16px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        [data-theme="light"] {
            --bg-primary: #f8fafc;
            --bg-secondary: #ffffff;
            --bg-card: rgba(241, 245, 249, 0.8);
            --bg-card-hover: rgba(59, 130, 246, 0.1);
            --border: rgba(0, 0, 0, 0.1);
            --border-hover: rgba(59, 130, 246, 0.4);
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
            transition: background 0.3s ease, color 0.3s ease;
        }

        /* ===== SIDEBAR ===== */
        .sidebar {
            width: 260px;
            background: var(--bg-secondary);
            border-right: 1px solid var(--border);
            padding: 1.5rem 1rem;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
            transition: var(--transition);
            display: flex;
            flex-direction: column;
        }
        .sidebar-header {
            padding: 0 0.5rem 1.5rem;
            border-bottom: 1px solid var(--border);
            margin-bottom: 1rem;
        }
        .sidebar-brand {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .sidebar-brand span { color: var(--accent); }
        .sidebar-brand small { display: block; font-size: 0.75rem; color: var(--text-secondary); font-weight: 400; margin-top: 0.25rem; }
        
        .nav-section { margin-bottom: 1rem; flex: 1; }
        .nav-section-title {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
            padding: 0.75rem 1rem 0.5rem;
            font-weight: 600;
        }
        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            transition: var(--transition);
            margin: 0.25rem 0;
        }
        .nav-item:hover, .nav-item.active {
            background: var(--bg-card-hover);
            color: var(--text-primary);
            transform: translateX(4px);
        }
        .nav-item i { width: 20px; text-align: center; font-size: 1.1rem; }
        .nav-item.active { background: rgba(59, 130, 246, 0.2); color: var(--accent); border-left: 3px solid var(--accent); }
        .nav-badge {
            margin-left: auto;
            background: var(--danger);
            color: #fff;
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 20px;
            font-weight: 600;
        }
        .sidebar-footer {
            padding-top: 1rem;
            border-top: 1px solid var(--border);
            margin-top: auto;
        }

        /* ===== CONTENIDO PRINCIPAL ===== */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 1.5rem 2rem;
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        /* Topbar */
        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0 1.5rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }
        .theme-toggle {
            width: 40px; height: 40px;
            border-radius: 50%;
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: var(--transition);
        }
        .theme-toggle:hover {
            border-color: var(--accent);
            transform: rotate(180deg);
        }

        /* Dashboard Logo Centrado y Animado */
        .dashboard-logo {
            min-height: calc(100vh - 250px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2rem;
            animation: fadeInUp 0.8s ease;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .logo-circle {
            width: 220px; height: 220px;
            border-radius: 50%;
            background: var(--bg-card);
            border: 2px solid var(--border);
            display: flex; align-items: center; justify-content: center;
            box-shadow: var(--shadow-lg), 0 0 40px rgba(59, 130, 246, 0.15);
            position: relative;
            overflow: hidden;
            animation: float 4s ease-in-out infinite;
        }
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-12px); }
        }
        .animated-logo {
            width: 75%;
            height: 75%;
            object-fit: contain;
            filter: drop-shadow(0 8px 16px rgba(0,0,0,0.2));
            transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        .logo-circle:hover .animated-logo {
            transform: scale(1.1) rotate(3deg);
        }
        .logo-circle::after {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 30% 30%, rgba(255,255,255,0.1), transparent 60%);
            pointer-events: none;
        }
        .dashboard-logo h1 {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin: 0;
        }
        .dashboard-logo p {
            color: var(--text-secondary);
            font-size: 1.1rem;
            text-align: center;
            max-width: 500px;
            line-height: 1.6;
            margin: 0;
        }
        
        /* Tarjetas de estadísticas flotantes */
        .stats-floating {
            position: absolute;
            bottom: 2rem;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 1rem;
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 1rem 1.5rem;
            box-shadow: var(--shadow-lg);
            transition: var(--transition);
        }
        .stats-floating:hover {
            transform: translateX(-50%) translateY(-5px);
            border-color: var(--border-hover);
        }
        .stat-mini {
            text-align: center;
            padding: 0 1rem;
            border-right: 1px solid var(--border);
            transition: var(--transition);
        }
        .stat-mini:last-child { border-right: none; }
        .stat-mini:hover { transform: scale(1.05); }
        .stat-mini .val { font-size: 1.25rem; font-weight: 700; color: var(--accent); }
        .stat-mini .lbl { font-size: 0.75rem; color: var(--text-secondary); }

        /* ===== MODAL ALERTAS STOCK ===== */
        .modal-content {
            background: var(--bg-secondary) !important;
            border: 1px solid var(--border) !important;
            color: var(--text-primary) !important;
            border-radius: var(--radius) !important;
        }
        .modal-header {
            background: var(--bg-card) !important;
            border-bottom: 1px solid var(--border) !important;
            border-radius: var(--radius) var(--radius) 0 0 !important;
        }
        .modal-footer {
            background: var(--bg-card) !important;
            border-top: 1px solid var(--border) !important;
            border-radius: 0 0 var(--radius) var(--radius) !important;
        }
        .alert-item {
            display: flex; justify-content: space-between; align-items: center;
            padding: 0.75rem 1rem;
            background: rgba(239, 68, 68, 0.1);
            border-left: 3px solid var(--danger);
            border-radius: 0 8px 8px 0;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        .alert-item:hover { background: rgba(239, 68, 68, 0.15); }
        .alert-item strong { color: var(--text-primary); }
        .alert-qty {
            background: var(--danger); color: #fff;
            padding: 2px 10px; border-radius: 20px;
            font-weight: 600; font-size: 0.75rem;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); width: 240px; }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block !important; }
            .stats-floating { position: relative; bottom: auto; left: auto; transform: none; flex-wrap: wrap; justify-content: center; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 1rem; }
            .dashboard-logo h1 { font-size: 2rem; }
            .logo-circle { width: 180px; height: 180px; }
        }

        .menu-toggle { display: none; background: transparent; border: none; color: var(--text-primary); font-size: 1.5rem; cursor: pointer; }
        .scrollbar-thin::-webkit-scrollbar { width: 6px; }
        .scrollbar-thin::-webkit-scrollbar-track { background: transparent; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }
    </style>
</head>
<body>

    <!-- 🔹 SIDEBAR DE NAVEGACIÓN -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="index.php" class="sidebar-brand">
                <i class="bi bi-shield-check"></i>
                <div>
                    JHUNTITU<span>.</span>
                    <small>Panel de Administración</small>
                </div>
            </a>
        </div>

        <nav class="nav-section">
            <div class="nav-section-title">Principal</div>
            <a href="index.php" class="nav-item active">
                <i class="bi bi-house-door"></i> Dashboard
            </a>
            <a href="productos.php" class="nav-item">
                <i class="bi bi-bag"></i> Productos
            </a>
            <!-- ✅ AGREGADO: Proveedores -->
            <a href="proveedores.php" class="nav-item">
                <i class="bi bi-truck"></i> Proveedores
            </a>
            <!-- ✅ ELIMINADO: Categorías -->
            <a href="pedidos.php" class="nav-item">
                <i class="bi bi-receipt"></i> Pedidos
                <?php if($pedidosPendientes > 0): ?><span class="nav-badge"><?= $pedidosPendientes ?></span><?php endif; ?>
            </a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Gestión</div>
            <a href="usuarios.php" class="nav-item"><i class="bi bi-people"></i> Usuarios</a>
            <a href="sucursales.php" class="nav-item"><i class="bi bi-building"></i> Sucursales</a>
            <a href="crear_pedido.php" class="nav-item">
                <i class="bi bi-cart"></i> Ventas / POS
            </a>
            <a href="reservas.php" class="nav-item"><i class="bi bi-calendar-check"></i> Reservas</a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Finanzas</div>
            <a href="facturas.php" class="nav-item"><i class="bi bi-file-earmark-text"></i> Facturación</a>
            <a href="reportes.php" class="nav-item"><i class="bi bi-graph-up"></i> Reportes</a>
            <a href="kardex.php" class="nav-item"><i class="bi bi-journal-text"></i> Kardex</a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Sistema</div>
            <a href="alertas_stock.php" class="nav-item"><i class="bi bi-exclamation-triangle text-danger"></i> Alertas Stock</a>
            <a href="pendientes.php" class="nav-item"><i class="bi bi-clock"></i> Pendientes</a>
            <a href="notificaciones.php" class="nav-item"><i class="bi bi-bell"></i> Notificaciones</a>
            <a href="configuracion.php" class="nav-item"><i class="bi bi-gear"></i> Configuración</a>
        </nav>

        <div class="sidebar-footer">
            <a href="../index.php" target="_blank" class="nav-item"><i class="bi bi-eye"></i> Ver Tienda</a>
            <a href="logout.php" class="nav-item text-danger"><i class="bi bi-box-arrow-right"></i> Cerrar Sesión</a>
        </div>
    </aside>

    <!-- 🔹 CONTENIDO PRINCIPAL -->
    <main class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <div class="d-flex align-items-center gap-3">
                <button class="theme-toggle" onclick="toggleTheme()" title="Cambiar tema">
                    <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
                </button>
                <div class="dropdown">
                    <button class="btn btn-sm d-flex align-items-center gap-2" 
                            style="background: var(--bg-card); border: 1px solid var(--border);" 
                            data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i>
                        <span class="d-none d-sm-inline"><?= e($_SESSION['user_nombre'] ?? $_SESSION['user_email'] ?? 'Admin') ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" 
                        style="background: var(--bg-secondary); border: 1px solid var(--border);">
                        <li><a class="dropdown-item" href="../clientes/index.php">
                            <i class="bi bi-person me-2"></i>Mi Cuenta
                        </a></li>
                        <li><hr class="dropdown-divider" style="border-color: var(--border);"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php">
                            <i class="bi bi-box-arrow-right me-2"></i>Salir
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- 🎨 DASHBOARD CON LOGO CENTRADO Y ANIMADO -->
        <div class="dashboard-logo">
            <div class="logo-circle">
                <?php if (!empty($logo_url)): ?>
                    <img src="../<?= e($logo_url) ?>" alt="Logo Tienda" class="animated-logo">
                <?php else: ?>
                    <i class="bi bi-bag-heart-fill" style="font-size: 5rem; color: var(--accent);"></i>
                <?php endif; ?>
            </div>
            <h1>JHUNTITU</h1>
            <p>Sistema de Gestión de Mantas Andinas Premium<br>Panel de Administración</p>
            
            <!-- Estadísticas flotantes -->
            <div class="stats-floating">
                <div class="stat-mini">
                    <div class="val"><?= number_format($totalProductos) ?></div>
                    <div class="lbl">Productos</div>
                </div>
                <div class="stat-mini">
                    <div class="val text-warning"><?= number_format($pedidosPendientes) ?></div>
                    <div class="lbl">Pendientes</div>
                </div>
                <div class="stat-mini">
                    <div class="val text-success">Bs. <?= number_format($ventasHoy, 0) ?></div>
                    <div class="lbl">Ventas Hoy</div>
                </div>
                <div class="stat-mini">
                    <div class="val" style="color: var(--purple);"><?= number_format($clientesActivos) ?></div>
                    <div class="lbl">Clientes</div>
                </div>
            </div>
        </div>
    </main>

    <!-- 🔔 MODAL DE ALERTAS DE STOCK (Solo si hay alertas) -->
    <?php if($alertasStockCount > 0): ?>
    <div class="modal fade" id="stockAlertModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>
                        ⚠️ Alertas de Stock Crítico
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-secondary mb-3">Hay <strong><?= $alertasStockCount ?> productos</strong> con menos de 2 unidades en stock. Revisa urgentemente:</p>
                    <div style="max-height: 300px; overflow-y: auto;" class="scrollbar-thin">
                        <?php
                        $prevSucursal = '';
                        foreach($alertasStockDetalles as $a): 
                            if($prevSucursal !== $a['sucursal']):
                                if($prevSucursal !== '') echo '</div>';
                                echo '<div class="mb-3"><h6 class="text-info small mb-2">' . e($a['sucursal']) . '</h6>';
                                $prevSucursal = $a['sucursal'];
                            endif;
                        ?>
                        <div class="alert-item">
                            <div>
                                <strong><?= e($a['nombre']) ?></strong>
                                <span class="text-secondary ms-2"><?= e($a['talla']) ?> · <?= e($a['color']) ?></span>
                            </div>
                            <span class="alert-qty"><?= (int)$a['cantidad'] ?> un.</span>
                        </div>
                        <?php endforeach; ?>
                        <?php if($prevSucursal !== '') echo '</div>'; ?>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <a href="productos.php" class="btn btn-primary">
                        <i class="bi bi-box-seam me-1"></i> Gestionar Productos
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle Theme Claro/Oscuro
        function toggleTheme() {
            const html = document.documentElement;
            const current = html.getAttribute('data-theme');
            const next = current === 'light' ? 'dark' : 'light';
            html.setAttribute('data-theme', next);
            document.cookie = `theme=${next}; path=/; max-age=${60*60*24*365}`;
            updateThemeIcon(next);
        }
        
        function updateThemeIcon(theme) {
            const icon = document.getElementById('themeIcon');
            if (!icon) return;
            if (theme === 'dark') {
                icon.classList.remove('bi-sun-fill');
                icon.classList.add('bi-moon-stars-fill');
            } else {
                icon.classList.remove('bi-moon-stars-fill');
                icon.classList.add('bi-sun-fill');
            }
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const saved = document.documentElement.getAttribute('data-theme') || 'dark';
            updateThemeIcon(saved);
            
            // ✅ Mostrar modal de alertas automáticamente si hay stock crítico
            <?php if($alertasStockCount > 0): ?>
            const stockModal = new bootstrap.Modal(document.getElementById('stockAlertModal'));
            setTimeout(() => stockModal.show(), 1000); // Pequeño delay para mejor UX
            <?php endif; ?>
        });

        // Toggle Sidebar en móvil
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
        }
        
        document.addEventListener('click', (e) => {
            if (window.innerWidth < 992) {
                const sidebar = document.getElementById('sidebar');
                const toggle = document.querySelector('.menu-toggle');
                if (!sidebar.contains(e.target) && !toggle?.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
    </script>
</body>
</html>