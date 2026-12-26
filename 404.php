<?php http_response_code(404); ?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>404 | JHUNTITU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--bg-dark:#0f172a;--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;}
body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;display:flex;align-items:center;justify-content:center;text-align:center;font-family:system-ui,sans-serif;}
.err-card{max-width:500px;padding:2rem;}
.err-icon{font-size:5rem;color:var(--accent);margin-bottom:1rem;}
.btn-glass{background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.1);color:#fff;padding:0.75rem 1.5rem;border-radius:8px;text-decoration:none;transition:0.2s;}
.btn-glass:hover{background:rgba(255,255,255,0.15);color:#fff;}
</style></head>
<body>
<div class="err-card">
    <div class="err-icon"><i class="bi bi-exclamation-triangle"></i></div>
    <h1 class="fw-bold">404</h1>
    <p class="text-secondary mb-4">La página que buscas no existe o fue movida.</p>
    <a href="../index.php" class="btn-glass"><i class="bi bi-house me-2"></i>Volver al Inicio</a>
</div>
</body></html>