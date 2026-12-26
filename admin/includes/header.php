<?php
// Verificar sesión y rol
if (!isset($_SESSION['user_id']) || ($_SESSION['user_rol'] ?? '') !== 'admin') {
    header('Location: ../admin/login.php');
    exit;
}

// Obtener alertas de stock para el modal
$alertasStockModal = $pdo->query("
    SELECT COUNT(*) as total
    FROM stock s
    JOIN variantes v ON s.variante_id = v.id
    JOIN productos p ON v.producto_id = p.id
    WHERE p.estado_sistema = 'activo' AND v.estado = 'activo' AND s.cantidad < 2
")->fetchColumn();

$paginaActual = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $_COOKIE['theme'] ?? 'dark' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Panel Admin' ?> | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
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
            --gradient-2: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --gradient-3: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            --gradient-4: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3), 0 2px 4px -1px rgba(0, 0, 0, 0.2);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.4), 0 4px 6px -2px rgba(0, 0, 0, 0.3);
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
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
            transition: background 0.3s ease, color 0.3s ease;
        }

        /* Sidebar */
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
        
        .nav-section { margin-bottom: 1.5rem; }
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
            cursor: pointer;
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

        /* Contenido Principal */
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
            padding: 1rem 0;
            margin-bottom: 2rem;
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

        /* Dashboard Logo Centrado */
        .dashboard-logo {
            min-height: calc(100vh - 200px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2rem;
        }
        .dashboard-logo img, .dashboard-logo .logo-placeholder {
            width: 200px; height: 200px;
            border-radius: 50%;
            object-fit: cover;
            box-shadow: var(--shadow-lg);
        }
        .dashboard-logo .logo-placeholder {
            background: var(--gradient-1);
            display: flex; align-items: center; justify-content: center;
            font-size: 4rem; color: #fff;
        }
        .dashboard-logo h1 {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient-1);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .dashboard-logo p {
            color: var(--text-secondary);
            font-size: 1.1rem;
            text-align: center;
            max-width: 500px;
        }

        /* Modal */
        .modal-content {
            background: var(--bg-secondary) !important;
            border: 1px solid var(--border) !important;
            color: var(--text-primary) !important;
            border-radius: var(--radius) !important;
        }
        .modal-header {
            background: var(--bg-card) !important;
            border-bottom: 1px solid var(--border) !important;
        }
        .modal-footer {
            background: var(--bg-card) !important;
            border-top: 1px solid var(--border) !important;
        }
        .btn-close { filter: var(--bs-btn-close-white-filter, none); }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); width: 240px; }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block !important; }
        }
        @media (max-width: 768px) {
            .main-content { padding: 1rem; }
            .dashboard-logo h1 { font-size: 2rem; }
        }

        .menu-toggle { display: none; background: transparent; border: none; color: var(--text-primary); font-size: 1.5rem; cursor: pointer; }
        .scrollbar-thin::-webkit-scrollbar { width: 6px; }
        .scrollbar-thin::-webkit-scrollbar-track { background: transparent; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }
    </style>
</head>
<body>

    <!-- Sidebar -->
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
            <a href="index.php" class="nav-item <?= $paginaActual === 'index' ? 'active' : '' ?>">
                <i class="bi bi-house-door"></i> Dashboard
            </a>
            <a href="productos.php" class="nav-item <?= $paginaActual === 'productos' ? 'active' : '' ?>">
                <i class="bi bi-bag"></i> Productos
            </a>
            <a href="categorias.php" class="nav-item <?= $paginaActual === 'categorias' ? 'active' : '' ?>">
                <i class="bi bi-tags"></i> Categorías
            </a>
            <a href="pedidos.php" class="nav-item <?= $paginaActual === 'pedidos' ? 'active' : '' ?>">
                <i class="bi bi-receipt"></i> Pedidos
                <?php if($pedidosPendientes > 0): ?><span class="nav-badge"><?= $pedidosPendientes ?></span><?php endif; ?>
            </a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Gestión</div>
            <a href="usuarios.php" class="nav-item <?= $paginaActual === 'usuarios' ? 'active' : '' ?>">
                <i class="bi bi-people"></i> Usuarios
            </a>
            <a href="proveedores.php" class="nav-item <?= $paginaActual === 'proveedores' ? 'active' : '' ?>">
                <i class="bi bi-truck"></i> Proveedores
            </a>
            <a href="sucursales.php" class="nav-item <?= $paginaActual === 'sucursales' ? 'active' : '' ?>">
                <i class="bi bi-building"></i> Sucursales
            </a>
            <a href="vendedores/crear_pedido.php" class="nav-item <?= $paginaActual === 'crear_pedido' ? 'active' : '' ?>">
                <i class="bi bi-cart"></i> Ventas / POS
            </a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Finanzas</div>
            <a href="facturas.php" class="nav-item <?= $paginaActual === 'facturas' ? 'active' : '' ?>">
                <i class="bi bi-file-earmark-text"></i> Facturas
            </a>
            <a href="reservas.php" class="nav-item <?= $paginaActual === 'reservas' ? 'active' : '' ?>">
                <i class="bi bi-calendar-check"></i> Reservas
            </a>
            <a href="reportes.php" class="nav-item <?= $paginaActual === 'reportes' ? 'active' : '' ?>">
                <i class="bi bi-graph-up"></i> Reportes
            </a>
        </nav>

        <nav class="nav-section">
            <div class="nav-section-title">Sistema</div>
            <a href="alertas_stock.php" class="nav-item <?= $paginaActual === 'alertas_stock' ? 'active' : '' ?>">
                <i class="bi bi-exclamation-triangle text-danger"></i> Alertas Stock
            </a>
            <a href="pendientes.php" class="nav-item <?= $paginaActual === 'pendientes' ? 'active' : '' ?>">
                <i class="bi bi-clock"></i> Pendientes
            </a>
            <a href="notificaciones.php" class="nav-item <?= $paginaActual === 'notificaciones' ? 'active' : '' ?>">
                <i class="bi bi-bell"></i> Notificaciones
            </a>
            <a href="configuracion.php" class="nav-item <?= $paginaActual === 'configuracion' ? 'active' : '' ?>">
                <i class="bi bi-gear"></i> Configuración
            </a>
        </nav>

        <div style="margin-top: auto; padding-top: 1rem; border-top: 1px solid var(--border);">
            <a href="../index.php" target="_blank" class="nav-item">
                <i class="bi bi-eye"></i> Ver Tienda
            </a>
            <a href="logout.php" class="nav-item text-danger">
                <i class="bi bi-box-arrow-right"></i> Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- Contenido Principal -->
    <main class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('active')">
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
                        <span class="d-none d-sm-inline"><?= e($_SESSION['user_nombre'] ?? 'Admin') ?></span>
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

        <!-- Modal Alertas Stock (Solo en dashboard) -->
        <?php if($paginaActual === 'index' && $alertasStockModal > 0): ?>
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
                        <p class="text-secondary mb-3">Hay <strong><?= $alertasStockModal ?> productos</strong> con menos de 2 unidades en stock.</p>
                        <div id="stockAlertContent" style="max-height: 400px; overflow-y: auto;">
                            <!-- Se cargará via AJAX -->
                            <div class="text-center py-4">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Cargando...</span>
                                </div>
                            </div>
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