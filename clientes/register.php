<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Generar captcha
if (!isset($_SESSION['captcha_code'])) {
    $_SESSION['captcha_code'] = rand(1000, 9999);
}

if (isset($_GET['refresh_captcha'])) {
    $_SESSION['captcha_code'] = rand(1000, 9999);
    header('Location: register.php'); exit;
}

// Si ya está logueado, redirigir
if (isset($_SESSION['user_id']) && ($_SESSION['user_tipo'] ?? '') === 'cliente') {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = validarInput(trim($_POST['nombre_completo'] ?? ''));
    $email = validarInput(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $ci = validarInput(trim($_POST['ci'] ?? ''));
    $telefono = validarInput(trim($_POST['telefono'] ?? ''));
    $captcha_input = trim($_POST['captcha_input'] ?? '');

    if (empty($nombre) || empty($email) || empty($password)) {
        $error = '⚠️ Los campos marcados con * son obligatorios.';
    }
    elseif (strlen($nombre) < 5) {
        $error = '⚠️ El nombre completo debe tener al menos 5 caracteres.';
    }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '️ El correo electrónico no es válido.';
    }
    elseif (strlen($password) < 6) {
        $error = '️ La contraseña debe tener al menos 6 caracteres.';
    }
    elseif ($password !== $confirm_password) {
        $error = '⚠️ Las contraseñas no coinciden.';
    }
    elseif ($captcha_input !== (string)$_SESSION['captcha_code']) {
        $error = '🛡️ Código de verificación incorrecto.';
        $_SESSION['captcha_code'] = rand(1000, 9999);
    }
    else {
        try {
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = '⚠️ Este correo electrónico ya está registrado.';
            } else {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    INSERT INTO usuarios (email, password_hash, nombre_completo, ci, telefono, tipo, estado, estado_sistema, fecha_creacion) 
                    VALUES (?, ?, ?, ?, ?, 'cliente', 'activo', 'activo', NOW())
                ");
                $stmt->execute([$email, $password_hash, $nombre, !empty($ci)?$ci:null, !empty($telefono)?$telefono:null]);
                $success = '✅ Cuenta creada exitosamente. Ahora puedes iniciar sesión.';
                $_SESSION['captcha_code'] = rand(1000, 9999);
                $_POST = [];
            }
        } catch (Exception $e) {
            $error = '❌ Error al crear la cuenta: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Cuenta | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;--success:#10b981;--danger:#ef4444;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;padding:2rem 1rem;font-family:system-ui,sans-serif;}
        .register-card{max-width:600px;margin:0 auto;background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:16px;padding:2rem;}
        .register-header{text-align:center;margin-bottom:1.5rem;}
        .register-header img{height:50px;margin-bottom:0.5rem;}
        
        .form-control{background:rgba(255,255,255,0.06);border:2px solid var(--border-light);color:#fff;border-radius:8px;transition:all 0.2s;}
        .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:none;}
        .form-control.is-invalid{border-color:var(--danger)!important;box-shadow:0 0 0 0.25rem rgba(239,68,68,0.25);}
        .form-control.is-valid{border-color:var(--success)!important;box-shadow:0 0 0 0.25rem rgba(16,185,129,0.25);}
        .error-msg{color:var(--danger);font-size:0.8rem;display:none;margin-top:5px;}
        .is-invalid+.error-msg{display:block;}
        
        .btn-primary{background:var(--accent);border:none;border-radius:8px;padding:0.75rem;font-weight:600;width:100%;}
        .btn-primary:hover{background:#2563eb;}
        .btn-primary:disabled{opacity:0.5;cursor:not-allowed;}
        
        /* Botones sociales */
        .btn-google{background:#fff;color:#333;border:1px solid #ddd;}
        .btn-google:hover{background:#f8f9fa;color:#000;}
        .btn-facebook{background:#1877F2;color:#fff;border:1px solid #1877F2;}
        .btn-facebook:hover{background:#166fe5;color:#fff;}
        .social-divider{display:flex;align-items:center;margin:1.5rem 0;color:var(--text-secondary);font-size:0.85rem;}
        .social-divider::before,.social-divider::after{content:"";flex:1;border-bottom:1px solid var(--border-light);}
        .social-divider span{padding:0 0.5rem;}
        
        .alert{border-radius:8px;border:none;}
        .captcha-box{background:rgba(59,130,246,0.1);border:1px dashed rgba(59,130,246,0.4);border-radius:8px;padding:0.6rem 1rem;font-family:monospace;font-size:1.5rem;letter-spacing:4px;color:#60a5fa;text-align:center;}
        .login-link{text-align:center;margin-top:1.5rem;padding-top:1.5rem;border-top:1px solid var(--border-light);}
        .login-link a{color:var(--accent);text-decoration:none;font-weight:600;}
        .login-link a:hover{text-decoration:underline;}
        .form-label{color:var(--text-secondary);font-size:0.9rem;margin-bottom:0.5rem;}
        .required{color:var(--danger);}
    </style>
</head>
<body>
    <div class="register-card">
        <div class="register-header">
            <img src="../assets/images/logo.jpeg" alt="JHUNTITU" onerror="this.style.display='none'">
            <h3 class="fw-bold mb-1">Crear Cuenta</h3>
            <p class="text-secondary mb-0">Únete a Casa de Moda JHUNTITU</p>
        </div>

        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <?= e($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                <?= e($success) ?>
                <a href="../admin/login.php" class="alert-link">Iniciar sesión aquí</a>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST" id="registerForm" novalidate>
            <div class="mb-3">
                <label for="nombre_completo" class="form-label">Nombre Completo <span class="required">*</span></label>
                <input type="text" class="form-control" id="nombre_completo" name="nombre_completo" 
                       value="<?= e($_POST['nombre_completo'] ?? '') ?>" placeholder="Ej: Juan Pérez García" minlength="5" required>
                <div class="error-msg">⚠️ El nombre debe tener al menos 5 caracteres.</div>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Correo Electrónico <span class="required">*</span></label>
                <input type="email" class="form-control" id="email" name="email" 
                       value="<?= e($_POST['email'] ?? '') ?>" placeholder="tu@email.com" required>
                <div class="error-msg">⚠️ Debe ser un correo válido (ej: usuario@dominio.com).</div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label for="ci" class="form-label">Carnet de Identidad</label>
                    <input type="text" class="form-control" id="ci" name="ci" value="<?= e($_POST['ci'] ?? '') ?>" placeholder="Ej: 1234567 LP">
                </div>
                <div class="col-md-6">
                    <label for="telefono" class="form-label">Teléfono / Celular</label>
                    <input type="tel" class="form-control" id="telefono" name="telefono" value="<?= e($_POST['telefono'] ?? '') ?>" placeholder="Ej: 77712345">
                </div>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Contraseña <span class="required">*</span></label>
                <input type="password" class="form-control" id="password" name="password" placeholder="Mínimo 6 caracteres" minlength="6" required>
                <div class="error-msg">️ La contraseña debe tener al menos 6 caracteres.</div>
            </div>

            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirmar Contraseña <span class="required">*</span></label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Repite tu contraseña" required>
                <div class="error-msg">️ Las contraseñas no coinciden.</div>
            </div>

            <div class="mb-4">
                <label class="form-label">🛡️ Código de Verificación <span class="required">*</span></label>
                <div class="d-flex gap-2 align-items-center mb-2">
                    <div class="captcha-box flex-grow-1"><?= $_SESSION['captcha_code'] ?></div>
                    <a href="?refresh_captcha=1" class="btn btn-sm btn-outline-light" title="Cambiar código"><i class="bi bi-arrow-clockwise"></i></a>
                </div>
                <input type="text" name="captcha_input" id="captcha_input" class="form-control" maxlength="4" pattern="\d*" inputmode="numeric" placeholder="Ingresa los 4 números" required>
                <div class="error-msg">️ Ingresa el código de 4 dígitos que ves arriba.</div>
            </div>

            <button type="submit" id="btnRegister" class="btn btn-primary mb-3" disabled>
                <i class="bi bi-person-plus me-2"></i>Crear Cuenta
            </button>
        </form>

        <div class="social-divider"><span>o regístrate con</span></div>
        
        <div class="d-grid gap-2 mb-3">
            <a href="oauth/google.php" class="btn btn-google d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-google"></i> Continuar con Google
            </a>
            <a href="oauth/facebook.php" class="btn btn-facebook d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-facebook"></i> Continuar con Facebook
            </a>
        </div>

        <div class="login-link">
            <p class="text-secondary mb-1">¿Ya tienes una cuenta?</p>
            <a href="../admin/login.php">Iniciar sesión ahora</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const nombreInput = document.getElementById('nombre_completo');
        const emailInput = document.getElementById('email');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const captchaInput = document.getElementById('captcha_input');
        const btnRegister = document.getElementById('btnRegister');

        function validateEmail(email) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email).toLowerCase()); }

        // Validación estricta al salir (blur)
        [nombreInput, emailInput, passwordInput, confirmInput, captchaInput].forEach(input => {
            input.addEventListener('blur', function() {
                if(this.value.length > 0) {
                    let valid = true;
                    if(this.id === 'nombre_completo') valid = this.value.length >= 5;
                    else if(this.id === 'email') valid = validateEmail(this.value);
                    else if(this.id === 'password') valid = this.value.length >= 6;
                    else if(this.id === 'confirm_password') valid = this.value === passwordInput.value && this.value.length >= 6;
                    else if(this.id === 'captcha_input') valid = this.value.length === 4 && !isNaN(this.value);

                    if(!valid) {
                        this.classList.add('is-invalid');
                        this.classList.remove('is-valid');
                        this.focus(); //  BLOQUEA AVANCE
                    } else {
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    }
                }
                checkForm();
            });

            input.addEventListener('input', function() {
                if(this.id === 'email' && validateEmail(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'password' && this.value.length >= 6) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'confirm_password' && this.value === passwordInput.value && this.value.length >= 6) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'captcha_input' && this.value.length === 4 && !isNaN(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'nombre_completo' && this.value.length >= 5) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else { this.classList.remove('is-valid'); }
                checkForm();
            });
        });

        function checkForm() {
            const ok = nombreInput.value.length >= 5 && 
                       validateEmail(emailInput.value) && 
                       passwordInput.value.length >= 6 && 
                       confirmInput.value === passwordInput.value && 
                       captchaInput.value.length === 4 && !isNaN(captchaInput.value);
            btnRegister.disabled = !ok;
        }
    </script>
</body>
</html>