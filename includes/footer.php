<?php
// Cargar configuración de redes sociales
$config_footer = [];
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema WHERE clave IN ('nombre_empresa', 'descripcion_empresa', 'telefono_empresa', 'email_empresa', 'facebook_url', 'instagram_url', 'tiktok_url', 'whatsapp_url')");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $config_footer[$row['clave']] = $row['valor'];
    }
} catch (Exception $e) {}

$nombre_empresa = $config_footer['nombre_empresa'] ?? 'JHUNTITU';
$descripcion = $config_footer['descripcion_empresa'] ?? 'Mantas andinas artesanales con alma y tradición.';
$telefono = $config_footer['telefono_empresa'] ?? '';
$email = $config_footer['email_empresa'] ?? '';
$facebook = $config_footer['facebook_url'] ?? '#';
$instagram = $config_footer['instagram_url'] ?? '#';
$tiktok = $config_footer['tiktok_url'] ?? '#';
$whatsapp = $config_footer['whatsapp_url'] ?? '#';
?>

<footer class="bg-dark text-light py-5 mt-5">
    <div class="container">
        <div class="row g-4">
            <!-- Empresa -->
            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3"><?=e($nombre_empresa)?></h5>
                <p class="text-secondary small"><?=nl2br(e($descripcion))?></p>
            </div>
            
            <!-- Enlaces -->
            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3">Enlaces</h5>
                <ul class="list-unstyled">
                    <li class="mb-2"><a href="catalogo.php" class="text-secondary text-decoration-none hover-primary">Catálogo</a></li>
                    <li class="mb-2"><a href="sucursales.php" class="text-secondary text-decoration-none hover-primary">Sucursales</a></li>
                    <li class="mb-2"><a href="mi-cuenta.php" class="text-secondary text-decoration-none hover-primary">Mi Cuenta</a></li>
                    <li class="mb-2"><a href="politica-envios.php" class="text-secondary text-decoration-none hover-primary">Política de Envíos</a></li>
                </ul>
            </div>
            
            <!-- Contacto -->
            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3">Contacto</h5>
                <ul class="list-unstyled">
                    <?php if (!empty($whatsapp)): ?>
                    <li class="mb-2">
                        <a href="<?=e($whatsapp)?>" target="_blank" class="text-secondary text-decoration-none hover-primary">
                            <i class="bi bi-whatsapp me-2"></i>WhatsApp
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (!empty($email)): ?>
                    <li class="mb-2">
                        <a href="mailto:<?=e($email)?>" class="text-secondary text-decoration-none hover-primary">
                            <i class="bi bi-envelope me-2"></i><?=e($email)?>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            
            <!-- Redes Sociales -->
            <div class="col-lg-3 col-md-6">
                <h5 class="fw-bold mb-3">Síguenos</h5>
                <div class="d-flex gap-3">
                    <?php if (!empty($instagram) && $instagram !== '#'): ?>
                    <a href="<?=e($instagram)?>" target="_blank" class="text-secondary hover-primary fs-5" title="Instagram">
                        <i class="bi bi-instagram"></i>
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($facebook) && $facebook !== '#'): ?>
                    <a href="<?=e($facebook)?>" target="_blank" class="text-secondary hover-primary fs-5" title="Facebook">
                        <i class="bi bi-facebook"></i>
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($tiktok) && $tiktok !== '#'): ?>
                    <a href="<?=e($tiktok)?>" target="_blank" class="text-secondary hover-primary fs-5" title="TikTok">
                        <i class="bi bi-tiktok"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <hr class="my-4 border-secondary">
        
        <div class="text-center text-secondary small">
            <p class="mb-0">&copy; <?=date('Y')?> <?=e($nombre_empresa)?>. Todos los derechos reservados.</p>
        </div>
    </div>
</footer>

<style>
.hover-primary:hover { color: #3b82f6 !important; transition: color 0.3s; }
</style>