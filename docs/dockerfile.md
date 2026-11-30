# Imatge Docker pròpia · Bones pràctiques justificades

Imatge: `elitecar/wordpress-sentiment:1.0.0` (també `:1.0`). Fitxer: `docker/image/Dockerfile`.

```bash
# des de l'arrel del repositori
docker build -f docker/image/Dockerfile \
  -t elitecar/wordpress-sentiment:1.0.0 -t elitecar/wordpress-sentiment:1.0 .
```

| Bona pràctica | Com s'aplica | Per què |
| --- | --- | --- |
| **Imatge base oficial** | `wordpress:7.1.5-php8.3-apache` (Docker Official Image) | Manteniment i pegats de seguretat de l'equip oficial; entrypoint que genera `wp-config.php` des de variables d'entorn |
| **Versions fixades** | `ARG WP_VERSION=7.1.5`, `PHP_VERSION=8.3`, `WPCLI_VERSION=2.12.0` | Amb `latest`, dues construccions del mateix codi podrien donar imatges diferents. Test i producció han d'executar exactament el mateix |
| **Base lleugera** | Variant `apache` i no `fpm-alpine` (decisió argumentada) | L'alpine és més petita, però exigeix un Nginx addicional per node. Amb HAProxy al davant, un sol contenidor per node simplifica l'operació. No s'hi instal·la cap paquet extra |
| **Multi-stage** | `COPY --from=wordpress:cli-…` només per a l'executable `wp` | No cal instal·lar `curl`/`wget` per descarregar WP-CLI: menys capes, menys eines a la imatge final |
| **Mínim de capes** | Un sol `RUN` per a tota la configuració d'Apache i permisos; `COPY --chown` en lloc de `RUN chown` | Cada instrucció crea una capa; ajuntar-les redueix la mida i el temps de descàrrega |
| **Menys superfície d'atac** | S'esborren `akismet` i `hello.php`; `ServerTokens Prod`, `expose_php=Off`; mu-plugin que bloqueja instal·lar o editar plugins des del panell | Codi que no s'executa no es pot explotar. No revelar versions dificulta buscar vulnerabilitats conegudes |
| **`.dockerignore`** | Exclou `.git`, `.env`, `docs`, `tests`, bolcats SQL, logs | Context de construcció petit i cap secret dins la imatge per accident |
| **Usuari no-root** | `USER www-data` (UID 33); Apache escolta al **8080** | Si algú explota WordPress, no és root dins del contenidor. Un usuari no-root no pot obrir ports < 1024 |
| **Variables d'entorn** | `ECS_API_URL`, `ECS_MODEL`, `ECS_NODE_NAME`, `WP_AUTO_INSTALL`; contrasenyes i claus **només en temps d'execució** (`.env`) | La mateixa imatge serveix per a test i producció; cap secret queda dins d'una capa (es podria llegir amb `docker history`) |
| **Plugin preinstal·lat i activat** | Copiat a `/usr/src/wordpress/wp-content/plugins`; l'entrypoint l'activa amb `wp plugin activate` | Activar és un estat de la BBDD i no es pot fer en `docker build`. L'entrypoint ho fa a cada arrencada de forma idempotent |
| **Contenidor immutable** | Només `wp-content/uploads` és persistent; el codi ve sempre de la imatge | Per actualitzar el plugin es construeix una nova versió de la imatge. Els dos nodes HA executen exactament el mateix codi |
| **HEALTHCHECK** | `curl` a `/wp-login.php` cada 30 s | Docker i Compose saben si el contenidor està sa (`depends_on: condition: service_healthy`) |
| **Etiquetatge** | `1.0.0` i `1.0` (semver) + etiquetes OCI (`org.opencontainers.image.*`) | Permet tornar a una versió anterior exacta i saber d'on surt cada imatge. Coincideix amb el tag git `v1.0.0` |

## Comprovacions per a la memòria (captures)

```bash
whoami; hostname; date
docker image ls elitecar/wordpress-sentiment
docker history elitecar/wordpress-sentiment:1.0.0 | head -15
docker image inspect elitecar/wordpress-sentiment:1.0.0 --format '{{.Config.User}} {{.Config.ExposedPorts}} {{json .Config.Labels}}'
docker compose exec wordpress id                       # uid=33(www-data)
docker compose exec wordpress wp plugin list           # elitecar-sentiment active
```

## Distribució de la imatge als nodes de producció

Les opcions, de més a menys coherent amb la sobirania de dades:

1. **`docker save | ssh | docker load`**: la imatge no surt de la xarxa interna.
2. **Registre privat local** (`registry:2`) en una MV d'ISARD.
3. **GHCR privat** (GitHub). És còmode, però la imatge passa per un tercer. No conté dades personals, només codi, així que és defensable si es justifica.
