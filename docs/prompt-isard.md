# Prompt per a Claude Code a la MV d'ISARD

Ús, des de la terminal de la MV:

```bash
cd ~/elitecar-cms && git checkout feat/ap04-v1 && git pull
claude "Llegeix docs/prompt-isard.md i segueix-lo pas a pas."
```

---

## Instrucciones para Claude Code

Estás en una MV de ISARD (Ubuntu) **sin apt**: solo hay salida HTTPS. El repositorio está en `~/elitecar-cms`, rama `feat/ap04-v1`.

Antes de empezar, lee `docs/checklist-lliurament.md` (bloques 1-3), `docs/proves-test.md`, `docs/dockerhub.md` y `docs/plugin.md`. Después ejecuta estos pasos **en orden** y explica brevemente cada uno antes de lanzarlo.

0. **No destruyas nada existente.** Si ya hay contenedores en marcha (`docker ps`), sobre todo en los puertos 80/443/8080, o una carpeta `~/cms` del stack anterior, para y pregúntame antes de hacer `down`. Si hay una BBDD con datos, haz primero el backup del bloque 1 del checklist.
1. **Entorno.** Comprueba que `docker` y `docker compose` funcionan sin sudo, que llegas a Docker Hub (`docker pull hello-world`) y qué recursos tiene la MV (`nproc`, `free -h`, `df -h`). No uses apt.
2. **Preparación.** Lee y ejecuta `cms/preparar.sh`. Crea `cms/.env` con contraseñas aleatorias (`openssl rand -base64 18`). Deja `DOCKERHUB_USER` vacío y pregúntamelo. El certificado autofirmado lo genera el script si falta. Si el `chown` del script pide sudo y no está disponible, dime qué alternativa propones.
3. **Despliegue.** `cd cms && docker compose up -d --build`. Comprueba con `docker compose ps -a` que nginx, wordpress, db, phpmyadmin y ollama estén Up (healthy donde aplique) y que ollama-init termine con Exited (0). Si algo falla, diagnostica con `docker compose logs <servicio>` y arréglalo. Cualquier cambio al repo va en una rama nueva, y no hagas push sin mi permiso.
4. **Modelo.** Asegúrate de que `qwen3:0.6b` está descargado (`docker compose exec ollama ollama list`).
5. **WordPress.** La imagen lo instala sola con WP-CLI usando el `.env` (sitio Elite CAR, usuario admin con la contraseña aleatoria del `.env`). Compruébalo con `docker compose exec wordpress wp core is-installed`, verifica que `elitecar-sentiment` 1.1.0 está activo (`wp plugin list`) y que la tabla `wp_elitecar_sentiments` existe (consulta con `docker compose exec db mariadb ...`, la imagen de WordPress no tiene cliente mysql). Al final dime el usuario admin y dónde está su contraseña (en `cms/.env`), sin imprimirla.
6. **Pruebas del bloque B que se puedan hacer por CLI.** Publica los comentarios con `curl -k` a `https://localhost/wp-comments-post.php` (espera 16 s entre comentarios por el control anti-flood de WordPress): uno positivo, una queja, una pregunta y uno de más de 500 caracteres. Después: Ollama parado → comentario → estado `error` → Ollama arrancado → reprocesado (`wp eval 'echo elitecar_processar(ID);'`) → `respondido` sin duplicar la respuesta. Ejecuta también `php tests/run-unit-tests.php` si hay `php` en la MV; si no, dentro del contenedor: `docker compose exec -T wordpress php` con el fichero por stdin. Para cada caso muestra la entrada, la fila de la tabla (sentimiento, estado, respuesta y longitud) y si cumple lo esperado. Guarda un informe en `~/informe-pruebas.md` (fuera del repo) con el comando, la salida **real** y la hora de cada prueba.
7. **Modelo.** Si `qwen3:0.6b` clasifica mal, descarga `llama3.2:1b` y ejecuta la comparativa del bloque C de `docs/proves-test.md` (`tests/comparar-models.php`). Pon en el informe la tabla con los datos reales, sin inventar nada, y recomienda un modelo.
8. **Docker Hub.** Deja la imagen construida con los tags `<DOCKERHUB_USER>/elitecar-wordpress:1.1.0` y `:latest` (pasos 2 de `docs/dockerhub.md`), **sin** `docker login` ni `push`: eso lo hago yo.

Reglas:

- Nunca imprimas ni guardes tokens o contraseñas en el repositorio ni en el informe.
- No toques `main`. No cambies la versión del plugin sin avisarme.
- Di claramente qué no has podido validar y por qué.
- Las capturas, el vídeo y la memoria los hago yo. Al final, dame la lista de capturas que faltan (códigos T, P y D de `docs/proves-test.md` y `docs/dockerhub.md`) con el comando o la pantalla de cada una.
