<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

// =============================================================================
// 🔧 FUNCIÓN UPSERT: inserta la clave si no existe, actualiza si existe
// =============================================================================
function setConfig(PDO $pdo, string $clave, ?string $valor, string $desc = ''): void {
    $existe = $pdo->prepare("SELECT COUNT(*) FROM configuracion_sistema WHERE clave = ?");
    $existe->execute([$clave]);
    if ((int)$existe->fetchColumn() > 0) {
        $pdo->prepare("UPDATE configuracion_sistema SET valor = ?, fecha_actualizacion = NOW() WHERE clave = ?")
            ->execute([$valor, $clave]);
    } else {
        $pdo->prepare("INSERT INTO configuracion_sistema (clave, valor, descripcion) VALUES (?, ?, ?)")
            ->execute([$clave, $valor, $desc ?: "Configuración de $clave"]);
    }
}

// =============================================================================
// 🖼️ FUNCIÓN: procesar subida de imagen de forma segura
// =============================================================================
function procesarImagen(array $file, string $destino_dir, string $nombre_base): array {
    $rutas_error = [
        UPLOAD_ERR_INI_SIZE   => 'El archivo excede el tamaño máximo del servidor (php.ini: upload_max_filesize).',
        UPLOAD_ERR_FORM_SIZE  => 'El archivo excede el tamaño máximo permitido.',
        UPLOAD_ERR_PARTIAL    => 'La subida se interrumpió, intenta de nuevo.',
        UPLOAD_ERR_NO_FILE    => 'No se seleccionó ningún archivo.',
        UPLOAD_ERR_NO_TMP_DIR => 'Error del servidor: falta carpeta temporal.',
        UPLOAD_ERR_CANT_WRITE => 'Error del servidor: sin permisos de escritura.',
    ];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'msg' => $rutas_error[$file['error']] ?? 'Error desconocido al subir.'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
        return ['ok' => false, 'msg' => 'Formato no válido. Usa JPG, PNG, WEBP o GIF.'];
    }

    // Verificar que sea imagen real (no un archivo falso)
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'msg' => 'El archivo no es una imagen válida.'];
    }

    if (!is_dir($destino_dir)) {
        if (!@mkdir($destino_dir, 0755, true)) {
            return ['ok' => false, 'msg' => 'No se pudo crear la carpeta de destino. Revisa permisos.'];
        }
    }
    if (!is_writable($destino_dir)) {
        return ['ok' => false, 'msg' => 'La carpeta no tiene permisos de escritura. Ejecuta: chmod -R 775 assets/'];
    }

    $filename = $nombre_base . '.' . $ext;
    $destino = $destino_dir . $filename;

    if (!@move_uploaded_file($file['tmp_name'], $destino)) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el archivo en el servidor.'];
    }
    @chmod($destino, 0644);

    return ['ok' => true, 'msg' => 'Imagen guardada correctamente.', 'ruta' => 'assets/images/' . $filename];
}

// =============================================================================
// 💾 GUARDAR CONFIGURACIÓN
// =============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    $errores = [];

    try {
        $pdo->beginTransaction();

        // --- Campos de texto ---
        $campos_texto = [
            'nombre_empresa', 'nit_empresa', 'telefono_empresa',
            'email_empresa', 'direccion', 'mensaje_factura',
            'latitud', 'longitud', 'url_mapa',
            'banco_nombre', 'banco_numero_cuenta', 'banco_titular',
            'facebook_url', 'instagram_url', 'tiktok_url', 'whatsapp_url'
        ];

        foreach ($campos_texto as $campo) {
            if (isset($_POST['cfg_' . $campo])) {
                setConfig($pdo, $campo, trim($_POST['cfg_' . $campo]));
            }
        }

        // --- IVA ---
        if (isset($_POST['cfg_iva'])) {
            setConfig($pdo, 'iva', (string)floatval($_POST['cfg_iva']), 'Tasa de IVA');
        }

        // --- Toggles ---
        setConfig($pdo, 'whatsapp_bot_activo', isset($_POST['cfg_whatsapp_bot_activo']) ? '1' : '0', 'WhatsApp Bot');
        setConfig($pdo, 'modo_mantenimiento', isset($_POST['cfg_modo_mantenimiento']) ? '1' : '0', 'Modo Mantenimiento');

        // --- Subida de LOGO ---
        if (!empty($_FILES['cfg_logo_url']['name'])) {
            $res = procesarImagen($_FILES['cfg_logo_url'], __DIR__ . '/../assets/images/', 'logo_empresa');
            if ($res['ok']) {
                // Borrar logo anterior
                $anterior = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave='logo_url'")->fetchColumn();
                if ($anterior && file_exists(__DIR__ . '/../' . $anterior) && $anterior !== $res['ruta']) {
                    @unlink(__DIR__ . '/../' . $anterior);
                }
                setConfig($pdo, 'logo_url', $res['ruta'], 'Logo de la empresa');
            } else {
                $errores[] = 'Logo: ' . $res['msg'];
            }
        }

        // --- Subida de QR DE PAGO ---
        if (!empty($_FILES['cfg_qr_pago']['name'])) {
            $res = procesarImagen($_FILES['cfg_qr_pago'], __DIR__ . '/../assets/images/', 'qr_pago_' . time());
            if ($res['ok']) {
                // Borrar QR anterior
                $anterior = $pdo->query("SELECT valor FROM configuracion_sistema WHERE clave='qr_pago_url'")->fetchColumn();
                if ($anterior && file_exists(__DIR__ . '/../' . $anterior) && $anterior !== $res['ruta']) {
                    @unlink(__DIR__ . '/../' . $anterior);
                }
                setConfig($pdo, 'qr_pago_url', $res['ruta'], 'QR de pago');
            } else {
                $errores[] = 'QR: ' . $res['msg'];
            }
        }

        $pdo->commit();

        if (!empty($errores)) {
            setFlash('⚠️ Guardado con advertencias: ' . implode(' | ', $errores), 'warning');
        } else {
            setFlash('✅ Configuración guardada correctamente.', 'success');
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('❌ Error: ' . $e->getMessage(), 'danger');
    }
    redirect('configuracion.php');
}

// =============================================================================
// 📖 CARGAR CONFIGURACIÓN
// =============================================================================
$config = [];
try {
    $stmt = $pdo->query("SELECT clave, valor FROM configuracion_sistema");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $config[$row['clave']] = $row['valor'];
} catch (Exception $e) {}

$defaults = [
    'nombre_empresa' => 'JHUNTITU', 'latitud' => '-16.5000', 'longitud' => '-68.1500',
    'whatsapp_bot_activo' => '0', 'modo_mantenimiento' => '0', 'banco_nombre' => 'Banco Unión'
];
foreach ($defaults as $k => $v) if (!isset($config[$k])) $config[$k] = $v;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);font-family:system-ui,sans-serif;}
        .navbar-glass{background:rgba(15,23,42,0.85);backdrop-filter:blur(12px);border-bottom:1px solid var(--border-light);}
        .card-glass{background:var(--bg-card);border:1px solid var(--border-light);border-radius:12px;padding:1.5rem;margin-bottom:1.5rem;}
        .form-control{background:rgba(255,255,255,0.06);border:1px solid var(--border-light);color:#fff;border-radius:8px;}
        .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;}
        .btn-primary{background:var(--accent);border:none;border-radius:8px;font-weight:600;}
        .btn-primary:hover{background:#2563eb;}
        .section-title{color:var(--accent);border-bottom:1px solid var(--border-light);padding-bottom:0.5rem;margin-bottom:1.5rem;font-size:1.1rem;}
        input[type="file"]{display:none;}
        .custom-file-upload{border:2px dashed #475569;display:flex;align-items:center;justify-content:center;padding:12px;cursor:pointer;border-radius:8px;width:100%;background:rgba(255,255,255,0.05);transition:0.3s;color:#cbd5e1;margin-top:10px;}
        .custom-file-upload:hover{border-color:var(--accent);background:rgba(59,130,246,0.1);color:#fff;}
        #map{height:400px;width:100%;border-radius:8px;z-index:1;}
        .logo-preview{max-width:150px;max-height:150px;object-fit:contain;border-radius:8px;margin:0.5rem 0;background:#fff;padding:6px;}
        .form-text{font-size:.75rem;color:var(--text-secondary);}
        .social-item{margin-bottom:.9rem;}
        .social-item label{display:flex;align-items:center;gap:.4rem;font-size:.82rem;color:var(--text-secondary);}
        .social-item label i{font-size:1rem;}
        .ic-fb{color:#1877f2;} .ic-ig{color:#e1306c;} .ic-tk{color:#fff;} .ic-wa{color:#25D366;}
        @media(max-width:768px){#map{height:300px;}.card-glass{padding:1rem;}}
    </style>
</head>
<body>

<nav class="navbar navbar-glass navbar-dark px-3 mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="#"><i class="bi bi-gear-fill me-2"></i>Configuración</a>
        <!-- ✅ Botón Inicio ahora lleva al dashboard del admin -->
        <a href="index.php" class="btn btn-sm btn-outline-light"><i class="bi bi-house me-1"></i>Inicio</a>
    </div>
</nav>

<div class="container px-3 pb-5">
    <?php if($f=getFlash()): ?>
    <div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4"><?=e($f['msg'])?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <div class="row">
            <div class="col-lg-8">

                <!-- Empresa y Mapa -->
                <div class="card-glass">
                    <h5 class="section-title"><i class="bi bi-building me-2"></i>Información y Ubicación</h5>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Nombre Empresa</label><input type="text" name="cfg_nombre_empresa" class="form-control" value="<?=e($config['nombre_empresa'])?>" required></div>
                        <div class="col-md-6"><label class="form-label">NIT/RUC</label><input type="text" name="cfg_nit_empresa" class="form-control" value="<?=e($config['nit_empresa']??'')?>"></div>
                        <div class="col-md-6"><label class="form-label">Teléfono</label><input type="tel" name="cfg_telefono_empresa" class="form-control" value="<?=e($config['telefono_empresa']??'')?>"></div>
                        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="cfg_email_empresa" class="form-control" value="<?=e($config['email_empresa']??'')?>"></div>
                        <div class="col-12"><label class="form-label">Dirección</label><input type="text" id="address-input" name="cfg_direccion" class="form-control" value="<?=e($config['direccion']??'')?>"></div>

                        <div class="col-12">
                            <label class="form-label">📍 Ubicación en Mapa (Gratuito)</label>
                            <div class="row g-2 mb-2">
                                <div class="col-md-8"><input type="text" id="search-input" class="form-control" placeholder="Busca una dirección (ej: La Paz, Bolivia)"></div>
                                <div class="col-md-4"><button type="button" class="btn btn-primary w-100" onclick="searchLocation()"><i class="bi bi-search me-1"></i>Buscar</button></div>
                            </div>
                            <div id="map"></div>
                            <input type="hidden" name="cfg_latitud" id="cfg_latitud" value="<?=e($config['latitud']??'-16.5000')?>">
                            <input type="hidden" name="cfg_longitud" id="cfg_longitud" value="<?=e($config['longitud']??'-68.1500')?>">
                            <input type="hidden" name="cfg_url_mapa" id="cfg_url_mapa" value="">
                            <div class="form-text mt-2"><i class="bi bi-info-circle"></i> Haz clic en el mapa o arrastra el marcador para seleccionar la ubicación.</div>
                        </div>
                    </div>
                </div>

                <!-- Bancos -->
                <div class="card-glass">
                    <h5 class="section-title"><i class="bi bi-bank me-2"></i>Datos Bancarios</h5>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Banco</label><input type="text" name="cfg_banco_nombre" class="form-control" value="<?=e($config['banco_nombre']??'Banco Unión')?>"></div>
                        <div class="col-md-6"><label class="form-label">N° Cuenta</label><input type="text" name="cfg_banco_numero_cuenta" class="form-control" value="<?=e($config['banco_numero_cuenta']??'')?>"></div>
                        <div class="col-12"><label class="form-label">Titular</label><input type="text" name="cfg_banco_titular" class="form-control" value="<?=e($config['banco_titular']??'')?>"></div>
                    </div>
                </div>

                <!-- Mensajes -->
                <div class="card-glass">
                    <h5 class="section-title"><i class="bi bi-chat-text me-2"></i>Mensajes</h5>
                    <textarea name="cfg_mensaje_factura" class="form-control" rows="3"><?=e($config['mensaje_factura']??'')?></textarea>
                </div>
            </div>

            <div class="col-lg-4">
                <!-- Logo -->
                <div class="card-glass">
                    <h5 class="section-title">🖼️ Logo</h5>
                    <div class="text-center mb-2" id="logo_preview_box">
                        <?php if(!empty($config['logo_url']) && file_exists(__DIR__ . '/../' . $config['logo_url'])): ?>
                            <img src="../<?=e($config['logo_url'])?>" class="logo-preview" id="logo_preview">
                        <?php else: ?>
                            <img src="" class="logo-preview d-none" id="logo_preview">
                        <?php endif; ?>
                    </div>
                    <label for="logo_input" class="custom-file-upload"><i class="bi bi-cloud-upload"></i> Seleccionar Logo</label>
                    <input id="logo_input" type="file" name="cfg_logo_url" accept="image/*">
                    <div class="form-text mt-1">Formatos: JPG, PNG, WEBP · Máx 2MB</div>
                </div>

                <!-- QR Pago -->
                <div class="card-glass">
                    <h5 class="section-title"><i class="bi bi-qr-code me-1"></i>QR de Pago</h5>
                    <div class="text-center mb-2">
                        <?php if(!empty($config['qr_pago_url']) && file_exists(__DIR__ . '/../' . $config['qr_pago_url'])): ?>
                            <img src="../<?=e($config['qr_pago_url'])?>" class="logo-preview" id="qr_preview">
                        <?php else: ?>
                            <img src="" class="logo-preview d-none" id="qr_preview">
                        <?php endif; ?>
                    </div>
                    <label for="qr_input" class="custom-file-upload"><i class="bi bi-qr-code"></i> Seleccionar QR</label>
                    <input id="qr_input" type="file" name="cfg_qr_pago" accept="image/*">
                    <div class="form-text mt-1">Sube la imagen del QR de tu banco (Banco Unión, etc.)</div>
                </div>

                <!-- Redes -->
                <div class="card-glass">
                    <h5 class="section-title">🌐 Redes Sociales</h5>

                    <div class="social-item">
                        <label><i class="bi bi-facebook ic-fb"></i> Facebook</label>
                        <input type="url" name="cfg_facebook_url" class="form-control form-control-sm"
                               value="<?=e($config['facebook_url']??'')?>" placeholder="https://www.facebook.com/Jhuntitu">
                        <div class="form-text">URL completa de tu página o perfil</div>
                    </div>

                    <div class="social-item">
                        <label><i class="bi bi-instagram ic-ig"></i> Instagram</label>
                        <input type="url" name="cfg_instagram_url" class="form-control form-control-sm"
                               value="<?=e($config['instagram_url']??'')?>" placeholder="https://www.instagram.com/jhuntitu/">
                        <div class="form-text">URL completa de tu perfil</div>
                    </div>

                    <div class="social-item">
                        <label><i class="bi bi-tiktok ic-tk"></i> TikTok</label>
                        <input type="url" name="cfg_tiktok_url" class="form-control form-control-sm"
                               value="<?=e($config['tiktok_url']??'')?>" placeholder="https://www.tiktok.com/@jhuntitu">
                        <div class="form-text">URL completa de tu perfil</div>
                    </div>

                    <div class="social-item mb-0">
                        <label><i class="bi bi-whatsapp ic-wa"></i> WhatsApp</label>
                        <input type="text" name="cfg_whatsapp_url" class="form-control form-control-sm"
                               value="<?=e($config['whatsapp_url']??'')?>" placeholder="https://wa.me/59173039715">
                        <div class="form-text">
                            Enlace directo: <code>https://wa.me/NUMERO</code> (código país + número, sin <code>+</code>)<br>
                            Ej: <code>https://wa.me/59173039715</code>
                        </div>
                    </div>
                </div>

                <!-- Opciones -->
                <div class="card-glass">
                    <h5 class="section-title">⚙️ Opciones</h5>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="cfg_whatsapp_bot_activo" id="whatsapp_bot" <?=($config['whatsapp_bot_activo']=='1'?'checked':'')?>>
                        <label class="form-check-label" for="whatsapp_bot">WhatsApp Bot</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="cfg_modo_mantenimiento" id="modo_mantenimiento" <?=($config['modo_mantenimiento']=='1'?'checked':'')?>>
                        <label class="form-check-label text-warning" for="modo_mantenimiento">Modo Mantenimiento</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center mt-4 mb-5">
            <button type="submit" class="btn btn-primary btn-lg px-5"><i class="bi bi-save me-2"></i>Guardar Cambios</button>
        </div>
    </form>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
let map, marker;

function initMap() {
    const lat = parseFloat(document.getElementById('cfg_latitud').value) || -16.5000;
    const lng = parseFloat(document.getElementById('cfg_longitud').value) || -68.1500;
    map = L.map('map').setView([lat, lng], 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors', maxZoom: 19
    }).addTo(map);
    marker = L.marker([lat, lng], {draggable: true}).addTo(map);
    marker.on('dragend', function() {
        const pos = marker.getLatLng();
        updateFields(pos.lat, pos.lng);
        reverseGeocode(pos.lat, pos.lng);
    });
    map.on('click', function(e) {
        marker.setLatLng(e.latlng);
        updateFields(e.latlng.lat, e.latlng.lng);
        reverseGeocode(e.latlng.lat, e.latlng.lng);
    });
}

function updateFields(lat, lng) {
    document.getElementById('cfg_latitud').value = lat.toFixed(6);
    document.getElementById('cfg_longitud').value = lng.toFixed(6);
    document.getElementById('cfg_url_mapa').value = `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=15/${lat}/${lng}`;
}

function searchLocation() {
    const query = document.getElementById('search-input').value;
    if (!query) { alert('Ingresa una dirección'); return; }
    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(query + ', Bolivia')}`)
        .then(res => res.json())
        .then(data => {
            if (data && data[0]) {
                const lat = parseFloat(data[0].lat), lng = parseFloat(data[0].lon);
                map.setView([lat, lng], 16);
                marker.setLatLng([lat, lng]);
                updateFields(lat, lng);
                document.getElementById('address-input').value = data[0].display_name;
            } else alert('No se encontró la dirección');
        })
        .catch(() => alert('Error al buscar'));
}

function reverseGeocode(lat, lng) {
    fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`)
        .then(res => res.json())
        .then(data => { if (data && data.display_name) document.getElementById('address-input').value = data.display_name; })
        .catch(() => {});
}

document.getElementById('search-input').addEventListener('keypress', e => { if (e.key === 'Enter') searchLocation(); });
window.onload = initMap;

// ✅ Preview inmediato de imágenes al seleccionar (logo y QR)
document.getElementById('logo_input').addEventListener('change', function() {
    if (this.files.length > 0) {
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('logo_preview');
            img.src = e.target.result;
            img.classList.remove('d-none');
        };
        reader.readAsDataURL(this.files[0]);
        const label = this.previousElementSibling;
        label.innerHTML = `<i class="bi bi-check-circle text-success"></i> ${this.files[0].name}`;
        label.style.borderColor = 'var(--success)';
    }
});

document.getElementById('qr_input').addEventListener('change', function() {
    if (this.files.length > 0) {
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('qr_preview');
            img.src = e.target.result;
            img.classList.remove('d-none');
        };
        reader.readAsDataURL(this.files[0]);
        const label = this.previousElementSibling;
        label.innerHTML = `<i class="bi bi-check-circle text-success"></i> ${this.files[0].name}`;
        label.style.borderColor = 'var(--success)';
    }
});
</script>
</body>
</html>