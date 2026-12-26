FROM php:8.2-apache

# 1. Instalar librerías del sistema
RUN apt-get update && apt-get install -y \
    libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    libzip-dev libonig-dev default-libmysqlclient-dev \
    && rm -rf /var/lib/apt/lists/*

# 2. Configurar e instalar extensiones PHP
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp
RUN docker-php-ext-install -j$(nproc) pdo pdo_mysql gd mbstring opcache zip

# 3. ✅ CONFIGURACIÓN CLAVE PARA APACHE
# Le decimos que index.php es la página principal y desactivamos el listado de carpetas
RUN echo 'DirectoryIndex index.php' > /etc/apache2/mods-enabled/dir.conf
RUN echo '<Directory /var/www/html>' > /etc/apache2/conf-available/site.conf && \
    echo 'Options -Indexes +FollowSymLinks' >> /etc/apache2/conf-available/site.conf && \
    echo 'AllowOverride All' >> /etc/apache2/conf-available/site.conf && \
    echo 'Require all granted' >> /etc/apache2/conf-available/site.conf && \
    echo '</Directory>' >> /etc/apache2/conf-available/site.conf && \
    a2enconf site

# 4. Habilitar módulo rewrite (para .htaccess si lo usas)
RUN a2enmod rewrite

# 5. Permisos correctos
RUN chown -R www-data:www-data /var/www/html
RUN chmod -R 755 /var/www/html