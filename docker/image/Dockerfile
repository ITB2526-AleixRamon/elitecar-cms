# syntax=docker/dockerfile:1
# =============================================================================
#  Elite CAR · Imatge pròpia del CMS: WordPress (PHP-FPM) + plugin elitecar-sentiment
#
#  Construcció (des de l'ARREL del repositori, perquè el context inclogui plugin/):
#     docker build -f docker/image/Dockerfile \
#       -t <usuari_dockerhub>/elitecar-wordpress:1.1.0 \
#       -t <usuari_dockerhub>/elitecar-wordpress:latest .
#  o bé, més curt:  cd cms && docker compose build wordpress
# =============================================================================

# Versions fixades en un sol lloc. Amb una versió exacta (i no "latest"), la
# mateixa etiqueta de la nostra imatge conté sempre el mateix programari.
ARG WP_VERSION=7.1.5
ARG PHP_VERSION=8.3
ARG WPCLI_VERSION=2.12.0

# -----------------------------------------------------------------------------
# Etapa 1: només per agafar l'executable de WP-CLI de la imatge oficial.
# Copiar-lo d'una altra imatge (multi-stage) evita instal·lar curl o wget per
# descarregar-lo: menys capes i menys eines a la imatge final.
# -----------------------------------------------------------------------------
FROM wordpress:cli-${WPCLI_VERSION}-php${PHP_VERSION} AS wpcli

# -----------------------------------------------------------------------------
# Etapa 2: imatge final sobre la imatge OFICIAL wordpress:*-fpm.
#  - fpm i no apache: a la MV, Nginx ja fa de servidor web i de TLS. Dins del
#    contenidor del CMS només cal l'intèrpret PHP (FastCGI al port 9000).
#  - Debian i no Alpine: l'usuari www-data és el 33, el mateix propietari que ja
#    tenen els fitxers de cms/wordpress a la MV. Amb Alpine (UID 82) caldria
#    canviar el propietari de tot el directori compartit amb Nginx.
# -----------------------------------------------------------------------------
FROM wordpress:${WP_VERSION}-php${PHP_VERSION}-fpm

ARG WP_VERSION
ARG IMAGE_VERSION=1.1.0

# Metadades OCI: què és, quina versió i d'on surt el codi (es veuen a Docker Hub).
LABEL org.opencontainers.image.title="elitecar-wordpress" \
      org.opencontainers.image.description="WordPress ${WP_VERSION} (PHP-FPM) amb el plugin d'anàlisi de sentiment d'Elite CAR" \
      org.opencontainers.image.version="${IMAGE_VERSION}" \
      org.opencontainers.image.vendor="Grup 26 · ASIXc2 · ITB" \
      org.opencontainers.image.licenses="GPL-2.0-or-later" \
      org.opencontainers.image.source="https://github.com/ITB2526-AleixRamon/elitecar-cms"

COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp

# Un sol RUN (una sola capa):
#  - s'esborren els plugins d'exemple (akismet, hello.php): menys codi, menys superfície d'atac;
#  - no s'instal·la cap paquet amb apt, per tant no hi ha memòria cau d'apt per netejar.
RUN set -eux; \
    rm -rf /usr/src/wordpress/wp-content/plugins/akismet /usr/src/wordpress/wp-content/plugins/hello.php; \
    chown -R www-data:www-data /usr/src/wordpress/wp-content /var/www/html

# Configuració pròpia de PHP (límits, OPcache) i de PHP-FPM.
COPY docker/image/php/elitecar.ini /usr/local/etc/php/conf.d/zz-elitecar.ini
COPY docker/image/php/zz-elitecar-fpm.conf /usr/local/etc/php-fpm.d/zz-elitecar-fpm.conf

# El plugin es copia a la font de la imatge oficial (/usr/src/wordpress), des d'on
# l'entrypoint omple /var/www/html. --chown evita una capa extra de chown.
COPY --chown=www-data:www-data plugin/elitecar-sentiment /usr/src/wordpress/wp-content/plugins/elitecar-sentiment
COPY --chown=www-data:www-data docker/image/mu-plugins/ /usr/src/wordpress/wp-content/mu-plugins/
COPY --chmod=0755 docker/image/elitecar-entrypoint.sh /usr/local/bin/elitecar-entrypoint.sh

# Valors NO sensibles per defecte. Les contrasenyes (WORDPRESS_DB_PASSWORD,
# WP_ADMIN_PASSWORD...) no es posen MAI aquí: quedarien gravades en una capa i
# es podrien llegir amb "docker history". Es passen en executar, des del .env.
ENV ECS_API_URL="http://ollama:11434/api/generate" \
    ECS_MODEL="llama3.2:1b" \
    WP_AUTO_INSTALL="0"

# A partir d'aquí tot s'executa com a www-data (UID 33), no com a root.
# PHP-FPM escolta al 9000 (> 1024), així que no necessita privilegis.
USER www-data

EXPOSE 9000

# Docker (i "depends_on: condition: service_healthy") sap si PHP-FPM accepta
# connexions al 9000. Es fa amb PHP mateix: no cal instal·lar cap eina.
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
  CMD php -r '$s = @fsockopen("127.0.0.1", 9000); exit($s ? 0 : 1);'

ENTRYPOINT ["elitecar-entrypoint.sh"]
CMD ["php-fpm"]
