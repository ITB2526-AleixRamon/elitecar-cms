# Imatge Docker pròpia · Bones pràctiques justificades

Imatge: `<usuari_dockerhub>/elitecar-wordpress:1.1.0` (també `:latest`). Fitxer: `docker/image/Dockerfile`.

```bash
# des de l'arrel del repositori
docker build -f docker/image/Dockerfile -t <usuari>/elitecar-wordpress:1.1.0 -t <usuari>/elitecar-wordpress:latest .
# o, amb el nom que defineix el .env:
cd cms && docker compose build wordpress
```

## Per què PHP-FPM

A la MV, **Nginx** ja fa de servidor web i de terminació TLS (com a la configuració que el grup
va muntar a CMS-Docker). Dins del contenidor del CMS només cal l'intèrpret de PHP, que escolta
FastCGI al port 9000. Nginx serveix directament els fitxers estàtics des del mateix directori
(`cms/wordpress`, muntat a `/var/www/html` als dos contenidors) i només passa els `.php` a PHP-FPM.

## Bones pràctiques

| Bona pràctica | Com s'aplica | Per què |
| --- | --- | --- |
| **Imatge base oficial** | `wordpress:7.1.5-php8.3-fpm` (Docker Official Image) | Pegats de seguretat de l'equip oficial; l'entrypoint genera `wp-config.php` a partir de variables d'entorn |
| **Versions fixades** | `ARG WP_VERSION=7.1.5`, `PHP_VERSION=8.3`, `WPCLI_VERSION=2.12.0` | Amb `latest`, dues construccions del mateix codi podrien donar imatges diferents |
| **Base lleugera** | Variant `fpm` (sense Apache). Debian i no Alpine, decisió argumentada | Alpine pesa menys, però el seu `www-data` és l'UID 82 i el de Debian el 33, que és el propietari dels fitxers de `cms/wordpress` que ja hi ha a la MV. Canviar-lo obligaria a canviar el propietari del directori compartit amb Nginx |
| **Multi-stage** | `COPY --from=wordpress:cli-…` només per a l'executable `wp` | No cal instal·lar `curl` ni `wget` per descarregar WP-CLI |
| **Mínim de capes** | Un sol `RUN`; `COPY --chown` en lloc de `RUN chown`; cap `apt-get` | Menys capes, imatge més petita i sense memòria cau de paquets |
| **Menys superfície d'atac** | S'esborren `akismet` i `hello.php`; `expose_php=Off`; mu-plugin que bloqueja instal·lar o editar plugins des del panell | Codi que no hi és no es pot explotar |
| **`.dockerignore`** | Exclou `.git`, `.env`, `cms/` (dades de la MV, claus TLS), `docs`, `tests` | Context petit i cap secret ni dada dins la imatge per accident |
| **Usuari no-root** | `USER www-data` (UID 33); PHP-FPM al 9000 | Si algú explota WordPress, no és root dins del contenidor. Un port > 1024 no necessita privilegis |
| **Variables d'entorn** | `ECS_API_URL`, `ECS_MODEL`, `WP_AUTO_INSTALL`; contrasenyes **només en executar** (`.env`) | La mateixa imatge serveix per a qualsevol entorn i cap secret queda en una capa (`docker history` el mostraria) |
| **Plugin preinstal·lat i activat** | Copiat a `/usr/src/wordpress/wp-content/plugins`; l'entrypoint el sincronitza a `/var/www/html` i l'activa amb `wp plugin activate` | Activar és un estat de la BBDD i no es pot fer a `docker build`. L'entrypoint ho fa a cada arrencada, de manera idempotent |
| **PHP i FPM ajustats** | `elitecar.ini` (64M de pujada, com Nginx) i `zz-elitecar-fpm.conf` (8 processos per als 768 MB del límit) | Els límits de PHP, Nginx i Compose quadren entre ells |
| **HEALTHCHECK** | `php -r 'fsockopen("127.0.0.1", 9000)'` cada 30 s | Nginx espera que PHP-FPM accepti connexions (`depends_on: service_healthy`) sense instal·lar cap eina |
| **Etiquetatge** | `1.1.0` i `latest` + etiquetes OCI (`org.opencontainers.image.*`) | Tornar a una versió exacta i saber d'on surt cada imatge. Coincideix amb el tag git `v1.1.0` i la versió del plugin |

## Comprovacions per a la memòria (captures)

```bash
whoami; hostname; date
docker image ls '*/elitecar-wordpress'
docker history <usuari>/elitecar-wordpress:1.1.0
docker image inspect <usuari>/elitecar-wordpress:1.1.0 --format '{{.Config.User}} {{.Config.ExposedPorts}}'
docker compose exec wordpress id                    # uid=33(www-data)
docker compose exec wordpress wp plugin list        # elitecar-sentiment active 1.1.0
```

La publicació a Docker Hub és a [dockerhub.md](dockerhub.md).
