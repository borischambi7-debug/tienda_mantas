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
    // 1. Capturar y limpiar (3 campos separados)
    $nombre          = trim($_POST['nombre'] ?? '');
    $apellido_paterno = trim($_POST['apellido_paterno'] ?? '');
    $apellido_materno = trim($_POST['apellido_materno'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $ci              = trim($_POST['ci'] ?? '');
    $telefono        = trim($_POST['telefono'] ?? '');
    $captcha_input   = trim($_POST['captcha_input'] ?? '');

    // 2. Normalizar: primera letra MAYÚSCULA, resto minúscula
    $nombre           = mb_convert_case($nombre, MB_CASE_TITLE, 'UTF-8');
    $apellido_paterno = mb_convert_case($apellido_paterno, MB_CASE_TITLE, 'UTF-8');
    $apellido_materno = mb_convert_case($apellido_materno, MB_CASE_TITLE, 'UTF-8');

    // 3. Concatenar para la BD (todo junto)
    $nombre_completo = $nombre . ' ' . $apellido_paterno . ' ' . $apellido_materno;

    // 4. Validaciones con mensajes ESPECÍFICOS por campo
    if (empty($nombre) || empty($apellido_paterno) || empty($email) || empty($password)) {
        $error = '⚠️ Los campos marcados con * son obligatorios.';
    }
    elseif (strlen($nombre) < 2) {
        $error = '⚠️ El nombre debe tener al menos 2 caracteres.';
    }
    elseif (!preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $nombre)) {
        $error = '⚠️ El nombre debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (strlen($apellido_paterno) < 2) {
        $error = '⚠️ El apellido paterno debe tener al menos 2 caracteres.';
    }
    elseif (!preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $apellido_paterno)) {
        $error = '⚠️ El apellido paterno debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (!empty($apellido_materno) && strlen($apellido_materno) < 2) {
        $error = '⚠️ El apellido materno debe tener al menos 2 caracteres.';
    }
    elseif (!empty($apellido_materno) && !preg_match('/^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/', $apellido_materno)) {
        $error = '⚠️ El apellido materno debe comenzar con mayúscula y contener solo letras.';
    }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '⚠️ El correo electrónico no es válido (ej: usuario@dominio.com).';
    }
    elseif (!empty($ci) && !preg_match('/^\d{5,10}$/', $ci)) {
        $error = '⚠️ El carnet debe contener SOLO números, entre 5 y 10 dígitos (ej: 14984198).';
    }
    elseif (!empty($telefono) && !preg_match('/^\+?\d{8,15}$/', $telefono)) {
        $error = '⚠️ El teléfono debe ser solo números, 8 a 15 dígitos. Con código de país: +59177712345';
    }
    elseif (strlen($password) < 8) {
        $error = '⚠️ La contraseña debe tener al menos 8 caracteres.';
    }
    elseif (!preg_match('/[A-Z]/', $password)) {
        $error = '⚠️ La contraseña debe contener al menos una MAYÚSCULA.';
    }
    elseif (!preg_match('/[a-z]/', $password)) {
        $error = '⚠️ La contraseña debe contener al menos una minúscula.';
    }
    elseif (!preg_match('/\d/', $password)) {
        $error = '⚠️ La contraseña debe contener al menos un NÚMERO.';
    }
    elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $error = '⚠️ La contraseña debe contener al menos un SÍMBOLO (ej: @#$%&).';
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
            // Verificar email único
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = '⚠️ Este correo electrónico ya está registrado.';
            } else {
                // Generar código OTP de 6 dígitos
                $codigo_otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                // ✅ FIX: 'nit_ci' en vez de 'ci', estado pendiente_verificacion
                $stmt = $pdo->prepare("
                    INSERT INTO usuarios 
                        (email, password_hash, nombre_completo, nit_ci, telefono, tipo, estado, estado_sistema, codigo_verificacion)
                    VALUES 
                        (?, ?, ?, ?, ?, 'cliente', 'pendiente_verificacion', 'activo', ?)
                ");
                $stmt->execute([
                    $email,
                    $password_hash,
                    $nombre_completo, // Concatenado: "Maria Choque Pérez"
                    !empty($ci) ? $ci : null,
                    !empty($telefono) ? $telefono : null,
                    $codigo_otp
                ]);

                $success = "✅ Cuenta creada. Te enviamos un código de verificación de 6 dígitos. (OTP: $codigo_otp)";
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
        .password-requirements{font-size:0.75rem;color:var(--text-secondary);margin-top:5px;}
        .password-requirements span{display:block;}
        .password-requirements span.valid{color:var(--success);}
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
            <!-- Nombre y apellidos en 3 campos separados -->
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="nombre" class="form-label">Nombre <span class="required">*</span></label>
                    <input type="text" class="form-control" id="nombre" name="nombre"
                           value="<?= e($_POST['nombre'] ?? '') ?>" placeholder="Ej: Juan" minlength="2" required>
                    <div class="error-msg">⚠️ El nombre debe comenzar con mayúscula y contener solo letras.</div>
                </div>
                <div class="col-md-4">
                    <label for="apellido_paterno" class="form-label">Apellido Paterno <span class="required">*</span></label>
                    <input type="text" class="form-control" id="apellido_paterno" name="apellido_paterno"
                           value="<?= e($_POST['apellido_paterno'] ?? '') ?>" placeholder="Ej: Pérez" minlength="2" required>
                    <div class="error-msg">⚠️ El apellido paterno debe comenzar con mayúscula y contener solo letras.</div>
                </div>
                <div class="col-md-4">
                    <label for="apellido_materno" class="form-label">Apellido Materno</label>
                    <input type="text" class="form-control" id="apellido_materno" name="apellido_materno"
                           value="<?= e($_POST['apellido_materno'] ?? '') ?>" placeholder="Ej: García" minlength="2">
                    <div class="error-msg">⚠️ El apellido materno debe comenzar con mayúscula y contener solo letras.</div>
                </div>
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
                    <input type="text" class="form-control" id="ci" name="ci" 
                           value="<?= e($_POST['ci'] ?? '') ?>" 
                           placeholder="Ej: 14984198" 
                           maxlength="10" 
                           pattern="\d{5,10}" 
                           inputmode="numeric">
                    <div class="error-msg">⚠️ Solo números, entre 5 y 10 dígitos.</div>
                </div>
                <div class="col-md-6">
                    <label for="telefono" class="form-label">Teléfono / Celular</label>
                    <input type="tel" class="form-control" id="telefono" name="telefono" 
                           value="<?= e($_POST['telefono'] ?? '') ?>" 
                           placeholder="Ej: +59177712345" 
                           maxlength="15" 
                           pattern="\+?\d{8,15}" 
                           inputmode="tel">
                    <div class="error-msg">⚠️ Solo números, 8-15 dígitos. Con código: +59177712345</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Contraseña <span class="required">*</span></label>
                <input type="password" class="form-control" id="password" name="password" 
                       placeholder="Mínimo 8 caracteres" minlength="8" required>
                <div class="password-requirements">
                    <span id="req-length">⚪ Mínimo 8 caracteres</span>
                    <span id="req-upper">⚪ Una MAYÚSCULA</span>
                    <span id="req-lower">⚪ Una minúscula</span>
                    <span id="req-number">⚪ Un número</span>
                    <span id="req-symbol">⚪ Un símbolo (@#$%&)</span>
                </div>
                <div class="error-msg">⚠️ La contraseña no cumple los requisitos.</div>
            </div>

            <div class="mb-3">
                <label for="confirm_password" class="form-label">Confirmar Contraseña <span class="required">*</span></label>
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                       placeholder="Repite tu contraseña" required>
                <div class="error-msg">⚠️ Las contraseñas no coinciden.</div>
            </div>

            <div class="mb-4">
                <label class="form-label">🛡️ Código de Verificación <span class="required">*</span></label>
                <div class="d-flex gap-2 align-items-center mb-2">
                    <div class="captcha-box flex-grow-1"><?= $_SESSION['captcha_code'] ?></div>
                    <a href="?refresh_captcha=1" class="btn btn-sm btn-outline-light" title="Cambiar código"><i class="bi bi-arrow-clockwise"></i></a>
                </div>
                <input type="text" name="captcha_input" id="captcha_input" class="form-control" maxlength="4" pattern="\d*" inputmode="numeric" placeholder="Ingresa los 4 números" required>
                <div class="error-msg">⚠️ Ingresa el código de 4 dígitos que ves arriba.</div>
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
        const nombreInput = document.getElementById('nombre');
        const apellidoPaternoInput = document.getElementById('apellido_paterno');
        const apellidoMaternoInput = document.getElementById('apellido_materno');
        const emailInput = document.getElementById('email');
        const ciInput = document.getElementById('ci');
        const telefonoInput = document.getElementById('telefono');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const captchaInput = document.getElementById('captcha_input');
        const btnRegister = document.getElementById('btnRegister');

        function validateEmail(email) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email).toLowerCase()); }
        function validateName(name) { return /^[A-ZÁÉÍÓÚÑ][a-záéíóúñ\s]+$/.test(name); }
        function validateCI(ci) { return ci === '' || /^\d{5,10}$/.test(ci); }
        function validateTelefono(tel) { return tel === '' || /^\+?\d{8,15}$/.test(tel); }

        // Validación de contraseña en tiempo real
        passwordInput.addEventListener('input', function() {
            const val = this.value;
            document.getElementById('req-length').className = val.length >= 8 ? 'valid' : '';
            document.getElementById('req-length').textContent = (val.length >= 8 ? '✅' : '⚪') + ' Mínimo 8 caracteres';
            document.getElementById('req-upper').className = /[A-Z]/.test(val) ? 'valid' : '';
            document.getElementById('req-upper').textContent = (/[A-Z]/.test(val) ? '✅' : '⚪') + ' Una MAYÚSCULA';
            document.getElementById('req-lower').className = /[a-z]/.test(val) ? 'valid' : '';
            document.getElementById('req-lower').textContent = (/[a-z]/.test(val) ? '✅' : '⚪') + ' Una minúscula';
            document.getElementById('req-number').className = /\d/.test(val) ? 'valid' : '';
            document.getElementById('req-number').textContent = (/\d/.test(val) ? '✅' : '⚪') + ' Un número';
            document.getElementById('req-symbol').className = /[^A-Za-z0-9]/.test(val) ? 'valid' : '';
            document.getElementById('req-symbol').textContent = (/[^A-Za-z0-9]/.test(val) ? '✅' : '⚪') + ' Un símbolo (@#$%&)';
            checkForm();
        });

        // Auto-capitalizar primera letra mientras escribe
        [nombreInput, apellidoPaternoInput, apellidoMaternoInput].forEach(input => {
            input.addEventListener('input', function() {
                this.value = this.value.replace(/\b\w/g, l => l.toUpperCase());
            });
        });

        // Validación al salir (blur)
        [nombreInput, apellidoPaternoInput, apellidoMaternoInput, emailInput, ciInput, telefonoInput, passwordInput, confirmInput, captchaInput].forEach(input => {
            input.addEventListener('blur', function() {
                if(this.value.length > 0) {
                    let valid = true;
                    if(this.id === 'nombre') valid = this.value.length >= 2 && validateName(this.value);
                    else if(this.id === 'apellido_paterno') valid = this.value.length >= 2 && validateName(this.value);
                    else if(this.id === 'apellido_materno') valid = this.value.length >= 2 && validateName(this.value);
                    else if(this.id === 'email') valid = validateEmail(this.value);
                    else if(this.id === 'ci') valid = validateCI(this.value);
                    else if(this.id === 'telefono') valid = validateTelefono(this.value);
                    else if(this.id === 'password') valid = this.value.length >= 8 && /[A-Z]/.test(this.value) && /[a-z]/.test(this.value) && /\d/.test(this.value) && /[^A-Za-z0-9]/.test(this.value);
                    else if(this.id === 'confirm_password') valid = this.value === passwordInput.value && this.value.length >= 8;
                    else if(this.id === 'captcha_input') valid = this.value.length === 4 && !isNaN(this.value);

                    if(!valid) {
                        this.classList.add('is-invalid');
                        this.classList.remove('is-valid');
                    } else {
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    }
                }
                checkForm();
            });

            input.addEventListener('input', function() {
                if(this.id === 'ci') {
                    this.value = this.value.replace(/\D/g, '');
                }
                if(this.id === 'telefono') {
                    if(this.value.length === 0 || this.value[0] !== '+') {
                        this.value = this.value.replace(/\D/g, '');
                    } else {
                        this.value = '+' + this.value.substring(1).replace(/\D/g, '');
                    }
                }
                if(this.id === 'email' && validateEmail(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'nombre' && this.value.length >= 2 && validateName(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'apellido_paterno' && this.value.length >= 2 && validateName(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'apellido_materno' && (this.value.length === 0 || (this.value.length >= 2 && validateName(this.value)))) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'ci' && validateCI(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'telefono' && validateTelefono(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'confirm_password' && this.value === passwordInput.value && this.value.length >= 8) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else if(this.id === 'captcha_input' && this.value.length === 4 && !isNaN(this.value)) { this.classList.remove('is-invalid'); this.classList.add('is-valid'); }
                else { this.classList.remove('is-valid'); }
                checkForm();
            });
        });

        function checkForm() {
            const passwordValid = passwordInput.value.length >= 8 && 
                                  /[A-Z]/.test(passwordInput.value) && 
                                  /[a-z]/.test(passwordInput.value) && 
                                  /\d/.test(passwordInput.value) && 
                                  /[^A-Za-z0-9]/.test(passwordInput.value);
            const ok = nombreInput.value.length >= 2 && validateName(nombreInput.value) &&
                       apellidoPaternoInput.value.length >= 2 && validateName(apellidoPaternoInput.value) &&
                       (apellidoMaternoInput.value.length === 0 || (apellidoMaternoInput.value.length >= 2 && validateName(apellidoMaternoInput.value))) &&
                       validateEmail(emailInput.value) &&
                       validateCI(ciInput.value) &&
                       validateTelefono(telefonoInput.value) &&
                       passwordValid &&
                       confirmInput.value === passwordInput.value &&
                       captchaInput.value.length === 4 && !isNaN(captchaInput.value);
            btnRegister.disabled = !ok;
        }
    </script>
</body>
</html>