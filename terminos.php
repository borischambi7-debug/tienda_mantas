<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Términos y Condiciones | JHUNTITU</title>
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
        
        <h1>Términos y Condiciones de Uso</h1>
        <p class="text-secondary mb-4">Última actualización: <?= date('d/m/Y') ?></p>

        <div class="section">
            <h2>1. Aceptación de los Términos</h2>
            <p>Al acceder y utilizar el sitio web de JHUNTITU, usted acepta estar legalmente obligado por estos términos y condiciones. Si no está de acuerdo con alguno de estos términos, le pedimos que no utilice nuestro sitio.</p>
        </div>

        <div class="section">
            <h2>2. Registro de Usuario</h2>
            <p>Para realizar compras en nuestro sitio, debe crear una cuenta proporcionando información veraz y completa. Usted es responsable de mantener la confidencialidad de su cuenta y contraseña.</p>
            <ul>
                <li>Debe ser mayor de 18 años o tener autorización de un adulto</li>
                <li>La información proporcionada debe ser exacta y actualizada</li>
                <li>Nos reservamos el derecho de suspender cuentas con información falsa</li>
            </ul>
        </div>

        <div class="section">
            <h2>3. Productos y Precios</h2>
            <p>Todas nuestras mantas andinas son tejidas artesanalmente. Los precios están expresados en Bolivianos (Bs.) e incluyen IVA. Nos reservamos el derecho de modificar precios sin previo aviso.</p>
        </div>

        <div class="section">
            <h2>4. Proceso de Compra</h2>
            <ul>
                <li>Selección de productos y agregado al carrito</li>
                <li>Revisión del pedido y datos de envío</li>
                <li>Selección del método de pago</li>
                <li>Confirmación del pedido vía email/WhatsApp</li>
            </ul>
        </div>

        <div class="section">
            <h2>5. Envíos y Entregas</h2>
            <p>Realizamos envíos a todo Bolivia. Los tiempos de entrega varían según la ubicación:</p>
            <ul>
                <li>La Paz y El Alto: 1-2 días hábiles</li>
                <li>Otras ciudades: 3-5 días hábiles</li>
                <li>Zonas rurales: Consultar disponibilidad</li>
            </ul>
        </div>

        <div class="section">
            <h2>6. Devoluciones y Cambios</h2>
            <p>Aceptamos devoluciones dentro de los 7 días posteriores a la recepción del producto, siempre que:</p>
            <ul>
                <li>El producto esté en perfectas condiciones</li>
                <li>Conservar etiquetas y empaque original</li>
                <li>Presentar comprobante de compra</li>
            </ul>
        </div>

        <div class="section">
            <h2>7. Propiedad Intelectual</h2>
            <p>Todo el contenido del sitio (imágenes, textos, diseños) está protegido por derechos de autor. Queda prohibida su reproducción sin autorización expresa.</p>
        </div>

        <div class="section">
            <h2>8. Limitación de Responsabilidad</h2>
            <p>JHUNTITU no se responsabiliza por daños indirectos o consecuentes derivados del uso de nuestro sitio o productos.</p>
        </div>

        <div class="section">
            <h2>9. Ley Aplicable</h2>
            <p>Estos términos se rigen por las leyes del Estado Plurinacional de Bolivia. Cualquier disputa se resolverá en los tribunales de La Paz.</p>
        </div>

        <div class="section">
            <h2>10. Contacto</h2>
            <p>Para consultas sobre estos términos, contáctenos:</p>
            <ul>
                <li>📧 Email: info@jhuntitu.com</li>
                <li>📱 WhatsApp: +591 73039715</li>
                <li>📍 Dirección: Ver sección Sucursales</li>
            </ul>
        </div>

        <hr class="my-5">
        <p class="text-center text-secondary">
            © <?= date('Y') ?> JHUNTITU - Mantas Andinas Artesanales
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>