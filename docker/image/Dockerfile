# syntax=docker/dockerfile:1
# =============================================================================
#  Elite CAR · Imatge pròpia del CMS: WordPress + plugin elitecar-sentiment
#  Construcció (des de l'arrel del repositori):
#     docker build -f docker/image/Dockerfile \
#       -t elitecar/wordpress-sentiment:1.0.0 -t elitecar/wordpress-sentiment:1.0 .
# =============================================================================

# Versions fixades en un sol lloc. Fixar la versió exacta (i no "latest") fa que
# la mateixa etiqueta de la nostra imatge sempre contingui el mateix programari:
# test i producció executen exactament el mateix.
ARG WP_VERSION=7.1.5
ARG PHP_VERSION=8.3
ARG WPCLI_VERSION=2.12.0

# -----------------------------------------------------------------------------
# Etapa 1: només per agafar l'executable de WP-CLI de la imatge oficial.
# Copiar-lo d'una altra imatge (multi-stage) evita instal·lar curl/wget i
# descarregar res a mà: menys capes i menys superfície d'atac a la imatge final.
# -----------------------------------------------------------------------------
FROM wordpress:cli-${WPCLI_VERSION}-php${PHP_VERSION} AS wpcli

# -----------------------------------------------------------------------------
# Etapa 2: imatge final, basada en la imatge OFICIAL de WordPress (Debian + Apache + PHP).
# Per què la variant apache i no fpm-alpine (més petita)? Amb apache, cada node
# del CMS és un sol contenidor autosuficient; amb fpm caldria un Nginx addicional
# per node. A l'arquitectura HA ja tenim HAProxy al davant, i la simplicitat
# operativa pesa més que els ~150 MB de diferència.
# -----------------------------------------------------------------------------
FROM wordpress:${WP_VERSION}-php${PHP_VERSION}-apache

ARG WP_VERSION
ARG IMAGE_VERSION=1.0.0

# Metadades OCI: qui la fa, quina versió és i d'on surt el codi.
LABEL org.opencontainers.image.title="elitecar/wordpress-sentiment" \
      org.opencontainers.image.description="WordPress ${WP_VERSION} amb el plugin d'anàlisi de sentiment d'Elite CAR (Ollama)" \
      org.opencontainers.image.version="${IMAGE_VERSION}" \
      org.opencontainers.image.vendor="Grup 26 · ASIXc2 · ITB" \
      org.opencontainers.image.licenses="GPL-2.0-or-later" \
      org.opencontainers.image.source="https://github.com/ITB2526-AleixRamon/elitecar-cms"

COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp

# Una sola capa RUN per a tota la configuració del sistema (minimització de capes):
#  - Apache escolta al 8080: un usuari no-root no pot obrir ports < 1024.
#  - mòduls headers (capçalera X-Served-By per a les proves d'HA) i remoteip
#    (IP real del visitant darrere del balancejador).
#  - ServerTokens/ServerSignature: no revelar la versió d'Apache.
#  - directori d'uploads creat amb propietari www-data perquè el volum que s'hi
#    munti n'hereti els permisos.
#  - s'esborren els plugins d'exemple (akismet, hello.php): menys codi = menys superfície d'atac.
#  - no s'instal·la cap paquet amb apt, per tant no hi ha memòria cau d'apt per netejar.
RUN set -eux; \
    sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf; \
    sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf; \
    a2enmod headers remoteip >/dev/null; \
    { \
      echo 'ServerName localhost'; \
      echo 'ServerTokens Prod'; \
      echo 'ServerSignature Off'; \
      echo 'RemoteIPHeader X-Forwarded-For'; \
      echo 'RemoteIPInternalProxy 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16'; \
      echo 'Header always set X-Served-By "${ECS_NODE_NAME}"'; \
    } > /etc/apache2/conf-available/elitecar.conf; \
    a2enconf elitecar >/dev/null; \
    rm -rf /usr/src/wordpress/wp-content/plugins/akismet /usr/src/wordpress/wp-content/plugins/hello.php; \
    mkdir -p /usr/src/wordpress/wp-content/uploads /var/www/html/wp-content/uploads; \
    chown -R www-data:www-data /usr/src/wordpress/wp-content /var/www/html

# Configuració de PHP pròpia (límits, OPcache, no exposar la versió).
COPY docker/image/php/elitecar.ini /usr/local/etc/php/conf.d/zz-elitecar.ini

# El plugin es copia a la font de la imatge oficial (/usr/src/wordpress), des d'on
# l'entrypoint oficial omple /var/www/html. --chown evita una capa extra de chown.
COPY --chown=www-data:www-data plugin/elitecar-sentiment /usr/src/wordpress/wp-content/plugins/elitecar-sentiment
COPY --chown=www-data:www-data docker/image/mu-plugins/ /usr/src/wordpress/wp-content/mu-plugins/
COPY --chmod=0755 docker/image/elitecar-entrypoint.sh /usr/local/bin/elitecar-entrypoint.sh

# Configuració per variables d'entorn (valors NO sensibles per defecte).
# Les contrasenyes (WORDPRESS_DB_PASSWORD, WP_ADMIN_PASSWORD...) NO es posen mai aquí:
# es passen en temps d'execució des d'un fitxer .env que no es versiona.
ENV ECS_API_URL="http://ollama:11434/api/generate" \
    ECS_MODEL="qwen3:0.6b" \
    ECS_NODE_NAME="elitecar-cms" \
    WP_AUTO_INSTALL="0"

# A partir d'aquí tot s'executa com a www-data (UID 33), no com a root.
USER www-data

EXPOSE 8080

# Docker (i el balancejador) saben si el node està sa: wp-login.php carrega
# WordPress sencer i, per tant, també comprova la connexió amb la base de dades.
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
  CMD curl -fsS -o /dev/null http://127.0.0.1:8080/wp-login.php || exit 1

ENTRYPOINT ["elitecar-entrypoint.sh"]
CMD ["apache2-foreground"]
