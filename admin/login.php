<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// 🔢 Generar captcha si no existe
if (!isset($_SESSION['captcha_code'])) {
    $_SESSION['captcha_code'] = rand(1000, 9999);
}

// Manejar refresh de captcha
if (isset($_GET['refresh_captcha'])) {
    $_SESSION['captcha_code'] = rand(1000, 9999);
    header('Location: login.php'); exit;
}

// Redirigir si ya está logueado
if (isset($_SESSION['user_id'])) {
    $redirect = match($_SESSION['user_tipo'] ?? '') {
        'admin' => 'index.php',
        'vendedor' => '../vendedores/crear_pedido.php',
        'cliente' => '../clientes/index.php',
        default => 'index.php'
    };
    header('Location: ' . $redirect);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ✅ VALIDACIÓN Y LIMPIEZA DE DATOS
    $email_raw = $_POST['email'] ?? '';
    $pass_raw = $_POST['password'] ?? '';
    $captcha_raw = $_POST['captcha_input'] ?? '';

    // Limpiar inputs
    $email = validarInput($email_raw);
    $pass = trim($pass_raw); 
    $captcha_input = trim($captcha_raw);

    // 1. Validar campos vacíos
    if (empty($email) || empty($pass) || empty($captcha_input)) {
        $error = '⚠️ Todos los campos son obligatorios.';
        $_SESSION['captcha_code'] = rand(1000, 9999);
    }
    // 2. Validar formato de email (Estricto: debe tener @ y dominio)
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = '⚠️ El correo debe tener un formato válido (ej: usuario@dominio.com).';
        $_SESSION['captcha_code'] = rand(1000, 9999);
    }
    // 3. Validar longitud de contraseña
    elseif (strlen($pass) < 4) {
        $error = '️ La contraseña debe tener al menos 4 caracteres.';
        $_SESSION['captcha_code'] = rand(1000, 9999);
    }
    // 4. Validar CAPTCHA
    elseif ($captcha_input !== (string)$_SESSION['captcha_code']) {
        $error = '️ Código de verificación incorrecto.';
        registrarActividad(0, 'LOGIN', 'AUTH', 'Captcha fallido', null, ['email' => $email]);
        $_SESSION['captcha_code'] = rand(1000, 9999);
    } 
    else {
        try {
            $stmt = $pdo->prepare("SELECT id, email, password_hash, tipo, estado, estado_sistema FROM usuarios WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($pass, $user['password_hash'])) {
                if ($user['estado'] === 'suspendido' || $user['estado_sistema'] === 'inactivo') {
                    $error = ' Cuenta suspendida o inactiva.';
                    registrarActividad($user['id'], 'LOGIN', 'AUTH', 'Login bloqueado por estado');
                    $_SESSION['captcha_code'] = rand(1000, 9999);
                } else {
                    // ✅ Login exitoso
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_tipo'] = $user['tipo'];
                    unset($_SESSION['captcha_code']);
                    
                    registrarActividad($user['id'], 'LOGIN', 'AUTH', 'Login exitoso');
                    
                    $redirect = match($user['tipo']) {
                        'admin' => 'index.php',
                        'vendedor' => '../vendedores/crear_pedido.php',
                        'cliente' => '../clientes/index.php',
                        default => 'index.php'
                    };
                    header('Location: ' . $redirect);
                    exit;
                }
            } else {
                $error = '❌ Credenciales incorrectas.';
                registrarActividad(0, 'LOGIN', 'AUTH', 'Login fallido', null, ['email' => $email]);
                $_SESSION['captcha_code'] = rand(1000, 9999);
            }
        } catch (Exception $e) {
            $error = '❌ Error de conexión con la base de datos.';
            $_SESSION['captcha_code'] = rand(1000, 9999);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Iniciar Sesión | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/css/responsive.css" rel="stylesheet">
    <style>
        :root{--bg-dark:#0f172a;--bg-card:rgba(255,255,255,0.04);--border-light:rgba(255,255,255,0.08);--text-primary:#f8fafc;--text-secondary:#94a3b8;--accent:#3b82f6;}
        body{background:linear-gradient(135deg,var(--bg-dark) 0%,#1e293b 100%);color:var(--text-primary);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1rem;font-family:system-ui,sans-serif;}
        .login-card{background:var(--bg-card);backdrop-filter:blur(10px);border:1px solid var(--border-light);border-radius:16px;padding:1.5rem;width:100%;max-width:420px;}
        .login-logo{text-align:center;margin-bottom:1.5rem;}
        .login-logo img{height:40px;margin-bottom:0.5rem;}
        
        /* ESTILOS DE INPUTS */
        .form-control{background:rgba(255,255,255,0.06);border:2px solid var(--border-light);color:#fff;border-radius:8px;transition: all 0.2s;}
        .form-control:focus{background:rgba(255,255,255,0.1);border-color:var(--accent);color:#fff;box-shadow:none;}
        
        /* ESTADOS DE VALIDACIÓN */
        .form-control.is-invalid { border-color: #ef4444 !important; box-shadow: 0 0 0 0.25rem rgba(239, 68, 68, 0.25); }
        .form-control.is-valid { border-color: #10b981 !important; box-shadow: 0 0 0 0.25rem rgba(16, 185, 129, 0.25); }
        
        .btn-primary{background:var(--accent);border:none;border-radius:8px;padding:0.75rem;font-weight:600;width:100%;}
        .btn-primary:hover{background:#2563eb;}
        .btn-primary:disabled{opacity:0.5;cursor:not-allowed;}
        .alert{border-radius:8px;border:none;}
        .captcha-box{background:rgba(59,130,246,0.1);border:1px dashed rgba(59,130,246,0.4);border-radius:8px;padding:0.6rem 1rem;font-family:monospace;font-size:1.3rem;letter-spacing:4px;color:#60a5fa;text-align:center;user-select:none;}
        .footer{text-align:center;margin-top:1.5rem;color:var(--text-secondary);font-size:0.8rem;}
        .register-link{text-align:center;margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border-light);color:var(--text-secondary);font-size:0.9rem;}
        .register-link a{color:var(--accent);text-decoration:none;font-weight:600;}
        .register-link a:hover{text-decoration:underline;}
        
        /* Mensaje de error pequeño */
        .error-msg { color: #ef4444; font-size: 0.8rem; display: none; margin-top: 5px; }
        .is-invalid + .error-msg { display: block; }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-logo">
            <img src="../assets/images/logo.jpeg" alt="JHUNTITU" onerror="this.style.display='none'">
            <h4 class="fw-bold mb-1">Casa de Moda JHUNTITU</h4>
            <p class="text-secondary mb-0 small">Acceso seguro al sistema</p>
        </div>

        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <?= e($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST" id="loginForm" novalidate>
            <!-- CAMPO EMAIL -->
            <div class="mb-3">
                <label for="email" class="form-label">📧 Correo Electrónico</label>
                <input type="email" class="form-control" id="email" name="email" 
                       value="<?= e($_POST['email'] ?? '') ?>" 
                       placeholder="usuario@dominio.com" 
                       autocomplete="email">
                <div class="error-msg">️ El correo debe tener '@' y un dominio válido.</div>
            </div>
            
            <!-- CAMPO CONTRASEÑA -->
            <div class="mb-3">
                <label for="password" class="form-label">🔒 Contraseña</label>
                <input type="password" class="form-control" id="password" name="password" 
                       placeholder="Mínimo 4 caracteres" 
                       autocomplete="current-password">
                <div class="error-msg">⚠️ La contraseña debe tener al menos 4 caracteres.</div>
            </div>

            <!-- CAMPO CAPTCHA -->
            <div class="mb-4">
                <label class="form-label">🛡️ Código de Verificación</label>
                <div class="d-flex gap-2 align-items-center mb-2">
                    <div class="captcha-box flex-grow-1"><?= $_SESSION['captcha_code'] ?></div>
                    <a href="?refresh_captcha=1" class="btn btn-sm btn-outline-light" title="Cambiar código"><i class="bi bi-arrow-clockwise"></i></a>
                </div>
                <input type="text" name="captcha_input" id="captcha_input" 
                       class="form-control" maxlength="4" pattern="\d*" inputmode="numeric" 
                       placeholder="Ingresa los 4 números" required>
                <div class="error-msg">⚠️ Ingresa el código de 4 dígitos.</div>
            </div>

            <button type="submit" id="btnLogin" class="btn btn-primary mb-3" disabled>
                <i class="bi bi-box-arrow-in-right me-2"></i>Iniciar Sesión
            </button>
            
            <div class="register-link">
                ¿No tienes cuenta? <a href="../clientes/register.php">Crear una nueva cuenta</a>
            </div>
            
            <div class="footer">
                <small>© <?= date('Y') ?> JHUNTITU. Todos los derechos reservados.</small>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Referencias a los inputs
        const emailInput = document.getElementById('email');
        const passInput = document.getElementById('password');
        const captchaInput = document.getElementById('captcha_input');
        const btnLogin = document.getElementById('btnLogin');

        // Función para validar email
        function validateEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(String(email).toLowerCase());
        }

        // 1. VALIDACIÓN AL SALIR DEL CAMPO (BLUR) - ESTRICTA
        // No deja avanzar si hay error
        
        emailInput.addEventListener('blur', function() {
            if (this.value.length > 0) { // Solo validamos si el usuario escribió algo
                if (!validateEmail(this.value)) {
                    this.classList.add('is-invalid');
                    this.classList.remove('is-valid');
                    this.focus(); //  DEVUELVE EL FOCO AQUÍ
                } else {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                }
            }
            checkForm();
        });

        passInput.addEventListener('blur', function() {
            if (this.value.length > 0) {
                if (this.value.length < 4) {
                    this.classList.add('is-invalid');
                    this.classList.remove('is-valid');
                    this.focus(); // 🔒 DEVUELVE EL FOCO AQUÍ
                } else {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                }
            }
            checkForm();
        });

        captchaInput.addEventListener('blur', function() {
            if (this.value.length > 0) {
                if (this.value.length !== 4 || isNaN(this.value)) {
                    this.classList.add('is-invalid');
                    this.classList.remove('is-valid');
                    this.focus(); // 🔒 DEVUELVE EL FOCO AQUÍ
                } else {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                }
            }
            checkForm();
        });

        // 2. VALIDACIÓN MIENTRAS ESCRIBE (INPUT) - Para quitar errores en tiempo real
        emailInput.addEventListener('input', function() {
            if (validateEmail(this.value)) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            } else {
                this.classList.remove('is-valid');
                // No ponemos invalid aquí para no molestar mientras escribe, solo al salir (blur)
            }
            checkForm();
        });

        passInput.addEventListener('input', function() {
            if (this.value.length >= 4) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            } else {
                this.classList.remove('is-valid');
            }
            checkForm();
        });

        captchaInput.addEventListener('input', function() {
            if (this.value.length === 4 && !isNaN(this.value)) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            } else {
                this.classList.remove('is-valid');
            }
            checkForm();
        });

        // Habilitar botón solo si todo es válido
        function checkForm() {
            const isEmailValid = validateEmail(emailInput.value);
            const isPassValid = passInput.value.length >= 4;
            const isCaptchaValid = captchaInput.value.length === 4 && !isNaN(captchaInput.value);

            if (isEmailValid && isPassValid && isCaptchaValid) {
                btnLogin.disabled = false;
            } else {
                btnLogin.disabled = true;
            }
        }
    </script>
</body>
</html>