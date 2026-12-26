<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin', 'vendedor']);

// 🔹 AJAX: Marcar como leída / Eliminar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'marcar_leida') {
        $id = (int)$_POST['id'];
        $pdo->prepare("UPDATE notificaciones SET leido = 1 WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]); exit;
    }
    if ($_POST['action'] === 'eliminar_notificacion') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM notificaciones WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]); exit;
    }
}

// 📊 Datos
$notificaciones = $pdo->query("
    SELECT n.id, n.titulo, n.mensaje, n.leido, n.fecha_creacion, n.tipo, s.nombre as sucursal_nombre
    FROM notificaciones n
    JOIN sucursales s ON n.sucursal_id = s.id
    ORDER BY n.leido ASC, n.fecha_creacion DESC
")->fetchAll();

$unreadCount = $pdo->query("SELECT COUNT(*) FROM notificaciones WHERE leido = 0")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Notificaciones | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;min-height:100vh;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;color:#fff;}
        .notif-item{padding:1rem;border-bottom:1px solid var(--border-light);transition:0.2s;}
        .notif-item:hover{background:rgba(255,255,255,0.03);}
        .notif-item.unread{border-left:3px solid var(--accent);background:rgba(59,130,246,0.05);}
        .badge-unread{position:absolute;top:-5px;right:-5px;background:#ef4444;color:#fff;font-size:0.7rem;padding:2px 6px;border-radius:10px;}
    </style>
</head>
<body>
<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold position-relative" href="index.php">
            🔔 Notificaciones
            <?php if($unreadCount > 0): ?><span class="badge-unread"><?= $unreadCount ?></span><?php endif; ?>
        </a>
        <a href="index.php" class="btn btn-sm btn-outline-light"><i class="bi bi-house"></i> Dashboard</a>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <div class="card-glass p-0 overflow-hidden">
        <?php if(empty($notificaciones)): ?>
            <div class="text-center py-5 text-secondary"><i class="bi bi-bell-slash display-4 mb-3"></i><p>No hay notificaciones.</p></div>
        <?php else: ?>
            <?php foreach($notificaciones as $n): ?>
            <div class="notif-item <?= $n['leido'] ? '' : 'unread' ?>">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h6 class="fw-bold mb-1"><?= e($n['titulo']) ?></h6>
                        <p class="text-secondary small mb-2"><?= e($n['mensaje']) ?></p>
                        <div class="d-flex gap-2 text-secondary small">
                            <span><i class="bi bi-building"></i> <?= e($n['sucursal_nombre']) ?></span>
                            <span><i class="bi bi-clock"></i> <?= date('d/m/Y H:i', strtotime($n['fecha_creacion'])) ?></span>
                            <span class="badge bg-secondary bg-opacity-25"><?= ucfirst($n['tipo']) ?></span>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if(!$n['leido']): ?>
                            <button class="btn btn-sm btn-outline-success" onclick="marcarLeida(<?= $n['id'] ?>)"><i class="bi bi-check-lg"></i></button>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-danger" onclick="eliminarNotif(<?= $n['id'] ?>)"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function marcarLeida(id) {
    const fd = new FormData(); fd.append('action','marcar_leida'); fd.append('id',id);
    fetch('notificaciones.php',{method:'POST',body:fd}).then(()=>location.reload());
}
function eliminarNotif(id) {
    if(!confirm('¿Eliminar esta notificación?')) return;
    const fd = new FormData(); fd.append('action','eliminar_notificacion'); fd.append('id',id);
    fetch('notificaciones.php',{method:'POST',body:fd}).then(()=>location.reload());
}
</script>
</body>
</html>