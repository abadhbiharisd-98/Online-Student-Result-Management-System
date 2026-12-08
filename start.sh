#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Configure Apache to listen dynamically on Render's assigned $PORT
cat > /etc/apache2/ports.conf <<EOF
Listen ${PORT}
EOF

# Configure Reverse Proxy safe directives and AllowOverride All
cat > /etc/apache2/conf-available/render-proxy.conf <<EOF
ServerName localhost
UseCanonicalName Off
UseCanonicalPhysicalPort Off

<Directory /var/www/html>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
EOF

a2enconf render-proxy >/dev/null 2>&1 || true

# Ensure AllowOverride All is enabled in /etc/apache2/apache2.conf as well
sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# Update default VirtualHost to use dynamic $PORT and reverse-proxy safe settings
cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost *:${PORT}>
    ServerName localhost
    UseCanonicalName Off
    UseCanonicalPhysicalPort Off
    DocumentRoot /var/www/html

    <Directory /var/www/html>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/error.log
    CustomLog \${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

# Ensure uploads directory stays writable at runtime
mkdir -p /var/www/html/assets/uploads
chown -R www-data:www-data /var/www/html/assets/uploads || true

exec apache2-foreground
