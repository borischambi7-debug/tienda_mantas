<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Política de Privacidad | JHUNTITU</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --bg-primary: #ffffff;
            --bg-secondary: #f8f9fa;
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --accent: #3b82f6;
        }
        [data-theme="dark"] {
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
        }
        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: system-ui, sans-serif;
            padding-top: 80px;
        }
        .container { max-width: 800px; }
        h1 { font-family: 'Playfair Display', serif; margin-bottom: 2rem; }
        .section { margin-bottom: 2rem; }
        .section h2 { font-size: 1.5rem; color: var(--accent); margin-bottom: 1rem; }
        .section p, .section ul { line-height: 1.8; color: var(--text-secondary); }
        .section ul { padding-left: 1.5rem; }
        .back-link { display: inline-flex; align-items: center; gap: 0.5rem; color: var(--accent); text-decoration: none; margin-bottom: 2rem; }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="container py-5">
        <a href="../index.php" class="back-link">
            <i class="bi bi-arrow-left"></i> Volver al inicio
        </a>
        
        <h1>Política de Privacidad</h1>
        <p class="text-secondary mb-4">Última actualización: <?= date('d/m/Y') ?></p>

        <div class="section">
            <h2>1. Información que Recopilamos</h2>
            <p>Recopilamos información que usted nos proporciona directamente:</p>
            <ul>
                <li><strong>Datos personales:</strong> Nombre completo, correo electrónico, teléfono, dirección</li>
                <li><strong>Documentos:</strong> CI, NIT o Pasaporte (según tipo de cliente)</li>
                <li><strong>Datos de pago:</strong> Información de tarjetas (procesada de forma segura)</li>
                <li><strong>Historial de compras:</strong> Pedidos realizados y preferencias</li>
            </ul>
        </div>

        <div class="section">
            <h2>2. Cómo Usamos su Información</h2>
            <p>Utilizamos sus datos para:</p>
            <ul>
                <li>Procesar y enviar sus pedidos</li>
                <li>Comunicarnos sobre el estado de su compra</li>
                <li>Enviar notificaciones promocionales (si usted lo autoriza)</li>
                <li>Mejorar nuestros productos y servicios</li>
                <li>Cumplir con obligaciones legales</li>
            </ul>
        </div>

        <div class="section">
            <h2>3. Compartir Información</h2>
            <p><strong>No vendemos ni alquilamos</strong> su información personal a terceros. Solo compartimos datos con:</p>
            <ul>
                <li><strong>Servicios de envío:</strong> Para entregar sus productos</li>
                <li><strong>Pasarelas de pago:</strong> Para procesar transacciones seguras</li>
                <li><strong>Autoridades:</strong> Cuando la ley lo requiera</li>
            </ul>
        </div>

        <div class="section">
            <h2>4. Seguridad de Datos</h2>
            <p>Implementamos medidas de seguridad para proteger su información:</p>
            <ul>
                <li>Encriptación SSL en todo el sitio</li>
                <li>Almacenamiento seguro de contraseñas (hash)</li>
                <li>Acceso restringido a datos personales</li>
                <li>Monitoreo constante de seguridad</li>
            </ul>
        </div>

        <div class="section">
            <h2>5. Cookies y Tecnologías Similares</h2>
            <p>Usamos cookies para:</p>
            <ul>
                <li>Mantener su sesión activa</li>
                <li>Recordar preferencias del carrito</li>
                <li>Analizar el tráfico del sitio (Google Analytics)</li>
                <li>Personalizar su experiencia</li>
            </ul>
            <p>Puede configurar su navegador para rechazar cookies, pero esto puede limitar funcionalidades del sitio.</p>
        </div>

        <div class="section">
            <h2>6. Sus Derechos</h2>
            <p>Usted tiene derecho a:</p>
            <ul>
                <li>Acceder a sus datos personales</li>
                <li>Corregir información inexacta</li>
                <li>Solicitar eliminación de su cuenta</li>
                <li>Oponerse al procesamiento de datos</li>
                <li>Retirar consentimiento en cualquier momento</li>
            </ul>
            <p>Para ejercer estos derechos, contáctenos a <a href="mailto:info@jhuntitu.com">info@jhuntitu.com</a></p>
        </div>

        <div class="section">
            <h2>7. Retención de Datos</h2>
            <p>Conservamos su información mientras:</p>
            <ul>
                <li>Su cuenta esté activa</li>
                <li>Sea necesario para cumplir obligaciones legales</li>
                <li>Existan disputas pendientes relacionadas</li>
            </ul>
            <p>Después, eliminamos o anonimamos sus datos de forma segura.</p>
        </div>

        <div class="section">
            <h2>8. Menores de Edad</h2>
            <p>No recopilamos información de menores de 18 años sin verificación parental. Si detectamos datos de menores sin autorización, los eliminaremos inmediatamente.</p>
        </div>

        <div class="section">
            <h2>9. Transferencias Internacionales</h2>
            <p>Sus datos se procesan principalmente en Bolivia. Si usamos servicios en el extranjero (ej: hosting), garantizamos niveles adecuados de protección.</p>
        </div>

        <div class="section">
            <h2>10. Cambios a esta Política</h2>
            <p>Podemos actualizar esta política. Notificaremos cambios importantes vía email o publicando en el sitio. El uso continuado implica aceptación de los cambios.</p>
        </div>

        <div class="section">
            <h2>11. Contacto</h2>
            <p>Para preguntas sobre privacidad:</p>
            <ul>
                <li>📧 Email: privacidad@jhuntitu.com</li>
                <li>📱 WhatsApp: +591 73039715</li>
                <li>📍 Dirección: Ver sección Sucursales</li>
            </ul>
        </div>

        <hr class="my-5">
        <p class="text-center text-secondary">
            © <?= date('Y') ?> JHUNTITU - Comprometidos con su privacidad
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>