# API de ejemplo JWT — PHP 8.6 + Apache

# Swagger UI para /docs: se copian sus archivos de la imagen oficial en vez de
# cargarlos desde un CDN. Así se sirven desde la propia API y Dependabot
# propone las versiones nuevas como con cualquier imagen base.
FROM swaggerapi/swagger-ui:v5.36.0 AS swagger-ui

FROM php:8.6-apache

# Servir desde public/ (el resto del código queda fuera del document root)
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/000-default.conf \
        /etc/apache2/apache2.conf \
    && a2enmod rewrite \
    # Permitir que el .htaccess de public/ aplique sus reglas de rewrite
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n</Directory>\n' \
        > /etc/apache2/conf-available/docroot.conf \
    && a2enconf docroot

# Configuración de producción. Sin php.ini, PHP usa sus valores por defecto:
# display_errors=On (un error mostraría rutas y trazas al cliente) y
# expose_php=On (la versión exacta de PHP viaja en X-Powered-By). Apache
# tampoco debe anunciar su versión ni la del sistema operativo.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php = Off\n' > "$PHP_INI_DIR/conf.d/zz-security.ini" \
    && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/zz-security.conf \
    && a2enconf zz-security

COPY . /var/www/html/
COPY --from=swagger-ui /usr/share/nginx/html/swagger-ui.css /usr/share/nginx/html/swagger-ui-bundle.js \
     /var/www/html/public/docs/

# Carpeta de datos escribible para la base SQLite
RUN mkdir -p /var/www/html/data && chown -R www-data:www-data /var/www/html/data

EXPOSE 80
