<?php
declare(strict_types=1);

// =============================================================================
// 🔔 CONFIGURACIONES DE NOTIFICACIONES
// =============================================================================

// 📱 WhatsApp (API oficial de Meta)
define('WHATSAPP_API_TOKEN', 'TU_TOKEN_AQUI'); // Dejar vacío para usar modo wa.me
define('WHATSAPP_PHONE_ID', 'TU_PHONE_ID');    // ID de tu número en Meta
define('SUPPORT_WHATSAPP', '59173039715');     // Número de soporte (sin +)

// 📧 Email
define('ADMIN_EMAIL', 'borischambi23@gmail.com');

// 🌐 URL del sitio (cambiar según entorno)
// Desarrollo local: http://localhost:8000
// Producción: https://tudominio.com o https://xxxx.trycloudflare.com
define('SITE_URL', 'http://localhost:8000');

// =============================================================================
// 📧 CONFIGURACIÓN SMTP (se llena en Fase 2)
// =============================================================================
define('SMTP_HOST', '');          // Ej: smtp.gmail.com
define('SMTP_PORT', 587);         // 587 (TLS) o 465 (SSL)
define('SMTP_USER', '');          // tu_correo@gmail.com
define('SMTP_PASS', '');          // contraseña de aplicación
define('SMTP_FROM_EMAIL', '');    // mismo que SMTP_USER
define('SMTP_FROM_NAME', 'JHUNTITU');