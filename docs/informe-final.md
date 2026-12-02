# Informe final AP04 · qué queda y cómo acabarlo

Para terminar la práctica **sin depender del chat** (solo con SSH a la MV y GitHub). Complementa (no sustituye) a `README.md`,
`docs/checklist-lliurament.md`, `docs/proves-test.md` y `docs/dockerhub.md`. Lo que es **nuevo** respecto a
esos documentos está marcado con **[nuevo]**.

**Entrega:** jueves 3 de diciembre a las 23:59 → objetivo: todo subido a las **21:30** del jueves.

---

## A. Estado real

### Repositorio (`ITB2526-AleixRamon/elitecar-cms`)

Todo está fusionado en **`main`**: plugin 1.1.0, stack `cms/` (Nginx TLS + WordPress PHP-FPM + MariaDB + phpMyAdmin + Ollama), imagen Docker, guía de Docker Hub, docs y los ajustes con el modelo real (prompts, bug de «¡»/«¿», `llama3.2:1b`, temperatura 0.1, 80 tokens, bloque D de `proves-test.md`).

Pendiente en GitHub: borrar las ramas que queden aparte de `main` (**Branches** → papelera) y, al final, el tag `v1.1.0` (B9).

### Qué está probado

- **Con el modelo real, en la MV** (`docs/proves-test.md`, bloque D, 1 dic): con `llama3.2:1b`, temperatura 0.1 y 80 tokens, 4 comentarios enviados por el formulario → 4/4 `respondido`, **3/4 etiquetas correctas** (la queja fuerte sale `malestar` en lugar de `enuig`; ambas son de alerta), ninguna fecha ni cifra inventada, todas ≤ 200 caracteres y UTF-8 válido. Análisis 1,3-3 s, respuesta 5-15 s. El primer comentario tras arrancar tarda ~36 s (carga del modelo en frío).
- Clasificación con 7 frases: `qwen3:0.6b` y `llama3.2:1b` pasan de 1/7 a 5/7 con el prompt nuevo; `qwen3:0.6b` se descarta porque sus respuestas no son publicables.
- **Sin modelo real (Ollama simulado, en Docker):** flujo completo, migración de la tabla v1.0.0, recorte 821 → 500, `omitido`, segundo plano y modo síncrono, Ollama parado → error → reprocesar sin duplicar, validación de prompts, `nginx -t`, 301 → HTTPS, no-root. Pruebas unitarias 32/32.

### Qué NO está validado

- La comparativa completa del bloque C (20 frases) con modelos reales: la tabla está vacía.
- El `push` a Docker Hub y el `pull` desde otra máquina.
- Las capturas, el vídeo y la memoria.
- La calidad de las respuestas sigue siendo **justa**: correctas pero genéricas y 2 de 4 empiezan con «Estimados deportistas».

---

## B. Qué hacer en la MV, en orden

Todas las capturas de terminal empiezan con `whoami; hostname; date` (ver C).

### B1. Actualizar la MV a `main`

```bash
cd ~/elitecar-cms
git fetch origin && git checkout main && git pull
php tests/run-unit-tests.php 2>/dev/null || docker compose -f cms/docker-compose.yml exec -T wordpress php < tests/run-unit-tests.php
```

El segundo comando de la última línea solo hace falta si la MV no tiene `php`; en ese caso el test no encontrará `text.php` por ruta relativa. Si falla, ejecutadlo en cualquier máquina con PHP 8 (también vale como captura P15).

### B2. Levantar el stack

```bash
cd ~/elitecar-cms/cms
./preparar.sh                       # solo comprueba: .env, certificado y permisos ya están hechos
docker compose up -d --build
docker compose ps -a
docker compose exec ollama ollama list   # debe salir llama3.2:1b
```

**[nuevo]** El puerto de phpMyAdmin ahora sale del `.env` (`PMA_PORT`, 8080 por defecto). En vuestra MV poned `PMA_PORT=8090` en `cms/.env`, quitad el override local si solo servía para eso y comprobad con `docker compose port phpmyadmin 80` → `127.0.0.1:8090`. En la memoria explicad el motivo (puerto 8080 ocupado) en una línea.

Si `llama3.2:1b` no aparece: `docker compose exec ollama ollama pull llama3.2:1b`.

### B3. Ajustar el plugin en el panel **[nuevo]**

El plugin ya estaba activo en la MV, así que **mandan los ajustes guardados**, no los nuevos valores por defecto:

1. `https://localhost/wp-admin` → **Sentiment IA → Configuració**.
2. **Restaurar els prompts per defecte** (enlace al final de la página).
3. **Model:** `llama3.2:1b` · **Temperatura:** `0.1` → **Desar la configuració**.
4. **Provar connexió amb Ollama** → mensaje verde (captura P01).
5. Para el vídeo: **Quan es processa → Al moment**. Para las pruebas de rendimiento: *En segon pla*.

Los tonos de respuesta se quedan en catalán (decisión del grupo).

### B4. Comentario de calentamiento **[nuevo]**

Antes de cada sesión de capturas o de grabar, publicad un comentario cualquiera y esperad ~40 s: el primero carga el modelo en memoria. Borradlo después desde Comentarios si queréis.

### B5. Pruebas del plugin (capturas P)

- Entre comentario y comentario, **esperad 16 s**: WordPress devuelve **HTTP 429** («estás publicando demasiado rápido») si vienen de la misma IP. **[nuevo]**
- Usad una ventana de incógnito (sin sesión) para comentar como visitante.
- Orden: P02 positivo → P04 queja → P05 pregunta → P07 «ok» → P06 texto > 500 → P09/P10 Ollama parado y reprocesado → P11 prompt sin `{text_usuari}`.

### B6. Docker Hub (capturas D)

Guía completa en `docs/dockerhub.md`. Resumen:

```bash
docker login -u <usuari>          # pegad un TOKEN (Account settings → Personal access tokens), no la contraseña
cd ~/elitecar-cms
docker build -f docker/image/Dockerfile -t <usuari>/elitecar-wordpress:1.1.0 -t <usuari>/elitecar-wordpress:latest .
docker push <usuari>/elitecar-wordpress:1.1.0
docker push <usuari>/elitecar-wordpress:latest
```

Verificación en **otra máquina** (otro hostname):

```bash
docker pull <usuari>/elitecar-wordpress:1.1.0
docker run --rm --entrypoint ls <usuari>/elitecar-wordpress:1.1.0 /usr/src/wordpress/wp-content/plugins
```

Después, `DOCKERHUB_USER=<usuari>` en `cms/.env`. Al acabar: `docker logout`.

### B7. Comparativa de modelos (opcional, recomendada)

```bash
cd ~/elitecar-cms/cms
docker compose exec ollama ollama pull gemma2:2b
docker compose exec -T wordpress wp eval-file - qwen3:0.6b llama3.2:1b gemma2:2b < ../tests/comparar-models.php
```

Copiad la salida real a la tabla del bloque C de `docs/proves-test.md`. Si `gemma2:2b` acierta claramente más y el tiempo es aceptable, es vuestro plan B de calidad (ver F).

### B8. Commit de los resultados

Si cambiáis docs (tabla C, puerto 8090…): rama nueva, commit y PR contra `main` (o commit directo a `main` si lo preferís). **Nunca** subáis `cms/.env`, `cms/nginx/ssl/*.key` ni `cms/wordpress/` (ya están en `.gitignore`).

### B9. Cierre de versión

Con las capturas hechas y la imagen en Docker Hub:

```bash
git checkout main && git pull
git tag -a v1.1.0 -m "AP04 v1.1.0: plugin complet, stack Nginx + PHP-FPM i imatge a Docker Hub"
git push origin v1.1.0
```

Opcional: **Releases → Draft a new release** desde `v1.1.0` con el enlace a Docker Hub.

---

## C. Capturas

Reglas: en terminal, la captura empieza con `whoami; hostname; date` visible; en navegador, la barra de direcciones y el reloj del sistema. Sin recortes ni retoques. Nombre del fichero = código + descripción.

### Despliegue (desde `cms/`)

| Fichero | Qué mostrar |
| --- | --- |
| `T01-imatge.png` | `docker image ls '*/elitecar-wordpress'` y `docker history <usuari>/elitecar-wordpress:1.1.0` |
| `T02-ps.png` | `docker compose ps -a`: db, ollama y wordpress *healthy*; nginx y phpmyadmin Up; ollama-init Exited (0) |
| `T03-model.png` | `docker compose exec ollama ollama list` con `llama3.2:1b` |
| `T04-plugin.png` | `docker compose exec wordpress wp plugin list`: elitecar-sentiment active 1.1.0 |
| `T05-no-root.png` | `docker compose exec wordpress id` → uid=33(www-data) |
| `T06-nginx.png` | `docker compose exec nginx nginx -t` |
| `T07-https.png` | `curl -kI http://localhost` (301) + navegador en `https://localhost` |
| `T08-ports.png` | `ss -tlnp \| grep -E ':3306\|:11434\|:8090'` (ni 3306 ni 11434; phpMyAdmin solo en 127.0.0.1) |

### Plugin

| Fichero | Qué mostrar |
| --- | --- |
| `P01-connexio.png` | Configuració → Provar connexió → mensaje verde con la lista de modelos |
| `P02-positiu.png` | Frontal: comentario positivo + respuesta con «Resposta automàtica · to detectat: alegria» |
| `P03-registres.png` | Sentiment IA → Comentaris analitzats: texto, xip, respuesta x/200, estado `respost`, modelo y tiempos |
| `P04-queixa.png` | Queja en el frontal con su respuesta + Escritorio, cuadro *Pols dels comentaris*, en «Per contactar» |
| `P05-pregunta.png` | Pregunta → `neutralitat` y respuesta |
| `P06-500.png` | Formulario parado en 500/500 + terminal con las pruebas unitarias 32/32 |
| `P07-ok.png` | Comentario «ok» → estado `omès` |
| `P09-error.png` | `docker compose stop ollama` + comentario → estado `error` con el motivo |
| `P10-reprocessar.png` | `docker compose start ollama` + Reprocessar → `respost` y una sola respuesta en el frontal |
| `P11-validacio.png` | Prompt sin `{text_usuari}` → aviso rojo, se mantiene el anterior |
| `P14-bbdd.png` | phpMyAdmin (127.0.0.1:8090) o `mariadb` con `SELECT id, sentimiento, estado, CHAR_LENGTH(respuesta_ia) FROM wp_elitecar_sentiments;` |
| `P15-tests.png` | `php tests/run-unit-tests.php` → 32 correctes (si no va en P06) |

P08, P12 y P13 son opcionales (valor añadido).

### Docker Hub

| Fichero | Qué mostrar |
| --- | --- |
| `D01-login.png` | `docker login` → *Login Succeeded* (sin que se vea el token) |
| `D02-tags.png` | `docker image ls <usuari>/elitecar-wordpress`: 1.1.0 y latest con el mismo IMAGE ID |
| `D03-push.png` | Los dos `docker push` y el digest |
| `D04-hub.png` | `https://hub.docker.com/r/<usuari>/elitecar-wordpress/tags` |
| `D05-pull.png` | `docker pull` + `ls` del plugin en **otra máquina** (hostname distinto) |

### GitHub y planificación

| Fichero | Qué mostrar |
| --- | --- |
| `G01-repo.png` | Repo con ramas, PR fusionadas y tag `v1.1.0` |
| `G02-tauler.png` | Tablero de seguimiento (GitHub Projects o el que uséis) con las tareas de la Parte 2 |

---

## D. Guion del vídeo del plugin (3-5 min) **[nuevo]**

Preparación: calentamiento hecho (B4), modo **Al moment**, una ventana de incógnito con la entrada de demo y otra con el admin. Narración en vuestras palabras.

| Tiempo | Pantalla | Qué decir y hacer |
| --- | --- | --- |
| 0:00-0:30 | Frontal | Quiénes sois, qué es Elite CAR y qué pide el cliente: analizar el tono de los comentarios y responder solo, con IA local (RGPD) |
| 0:30-1:15 | Incógnito | **Paso 1.** Publicar una queja realista. Al recargar, aparece la respuesta automática con la etiqueta (**paso 4**) |
| 1:15-2:00 | Admin → Comentaris analitzats | **Pasos 2 y 3.** Texto capturado (x/500), etiqueta, salida literal del modelo, respuesta x/200, tiempos. Opcional: la misma fila en phpMyAdmin |
| 2:00-2:30 | Escritorio | Cuadro *Pols dels comentaris*: la queja aparece en «Per contactar» (valor de negocio) |
| 2:30-3:30 | Configuració | **Paso 5.** Recorrer secciones; cambiar algo en directo (p. ej. el tono de `malestar` o añadir una etiqueta), guardar y mostrar la validación con un prompt sin `{text_usuari}` |
| 3:30-4:30 | Terminal + admin | Valor añadido: `docker compose stop ollama` → comentario → `error` → `docker compose start ollama` → **Reprocessar** → `respost` sin duplicar |
| 4:30-5:00 | — | Cierre: modelo elegido y por qué (bloque D), imagen en Docker Hub |

---

## E. Memoria y presentación

### Memoria (ampliar la de la Parte 1)

- [ ] **Fe de erratas de la Parte 1**: dice WordPress, pero los apartados 3.2-3.4 describen Drupal + PostgreSQL; nota `[completar]` en 4.4; frase sin terminar en 2.3.3.
- [ ] **Plugin**: descripción funcional, por qué comentarios, evolución 1.0.0 (Tasca 1 del compañero) → 1.1.0, documentación técnica, instalación y uso (base: `docs/plugin.md`).
- [ ] **Anexo de código comentado**: lectura de parámetros, captura y llamada a la IA (base: `docs/annex-codi.md`). Con vuestras palabras.
- [ ] **Arquitectura de despliegue**: test (Nginx + PHP-FPM + MariaDB + phpMyAdmin + Ollama, redes `frontend`/`backend`), buenas prácticas del Dockerfile, Docker Hub. La HA, una frase como evolución futura.
- [ ] **Pruebas**: capturas de C y los resultados reales del bloque D (incluidos los cambios descartados: dice mucho del rigor).
- [ ] **Planificación**: tareas de la Parte 2 (con el cambio de enunciado), horas, Gantt, **roles rotados** respecto a la Parte 1 con nombres, captura del tablero.
- [ ] **Problemas encontrados**: 429 anti-flood, modelo en frío (~36 s), `neutralitat` siempre con qwen3, bug de «¡»/«¿», respuestas en catalán con el prompt catalán.
- [ ] **Entrega**: copia del **PDF del enunciado AP04 con las respuestas** (NOM, GRUP, DATA) + memoria ampliada en Classroom.

### Presentación (todos deben saber responder de todo)

- ¿Por qué comentarios? ¿Y el RGPD?
- ¿Por qué Ollama local y no una API en la nube? ¿Y por qué sí Docker Hub? (La imagen no lleva datos ni secretos.)
- ¿Por qué `llama3.2:1b` y no `qwen3:0.6b`? (Bloque D, con números.)
- ¿Qué pasa si Ollama cae o tarda más de 60 s? (Estado `error`, reprocesar; segundo plano con `fastcgi_finish_request`.)
- ¿Cómo evitáis que la respuesta se vuelva a analizar?
- ¿Cómo garantizáis 500 y 200 caracteres con acentos y emojis? (`mb_*`, y el bug de `trim()` que encontrasteis.)
- ¿Por qué tabla propia? ¿Cómo migrasteis la de la 1.0.0 sin perder datos? (`dbDelta`.)
- ¿Cómo queda el plugin «activado» dentro de una imagen? (WP-CLI en el entrypoint.)
- ¿Por qué PHP-FPM + Nginx? ¿Por qué no-root? ¿Por qué Debian y no Alpine?
- ¿Por qué la BBDD solo está en la red `backend`?
- Preparad 1-2 preguntas para cada grupo (escucha activa).

---

## F. Riesgos y plan B

| Riesgo | Plan B |
| --- | --- |
| El modelo clasifica o responde mal en el vídeo | Calentamiento + usar frases claras. Si sigue flojo, probar `gemma2:2b` (B7) y cambiarlo en el panel. Explicad la limitación con datos (bloque D): es un 1B en CPU |
| Respuestas genéricas o con «Estimados deportistas» | Revisarlas antes de grabar; enseñar en el vídeo que el tono se cambia desde el panel |
| La MV de ISARD va lenta o se cae | El enunciado permite grabar la demo fuera de ISARD: mismo `cms/` en un portátil con Docker (≥ 8 GB de RAM) |
| Puntos de HA (3.1, 3.2) y reunión (4.2) siguen en la rúbrica | **Preguntad al profesor** cómo se reparten ahora, y pedid el texto completo de 1.1, 2.1 y 4.3 |
| Docker Hub pide verificar el correo o 2FA | Hacedlo hoy; usad un token, no la contraseña |
| Entrega jueves 23:59 | Objetivo: todo en Classroom el **jueves a las 21:30**. Orden si falta tiempo: capturas T/P/D → vídeo → memoria → tag y release |

---

## G. ¿Y si algo falla? **[nuevo]**

Todo desde `~/elitecar-cms/cms` salvo que se diga otra cosa. Si usáis el override local del 8090 en un fichero aparte, añadid `-f docker-compose.yml -f <override>` a cada `docker compose`.

### G1. Ver qué pasa

```bash
docker compose ps -a                          # estado y healthcheck de cada servicio
docker compose logs --tail=80 wordpress       # entrypoint, instalación, activación del plugin
docker compose logs --tail=80 nginx           # 502/504, certificado
docker compose logs --tail=80 db              # contraseñas, arranque de MariaDB
docker compose logs --tail=80 ollama          # carga del modelo, memoria
docker compose logs ollama-init               # descarga del modelo (debe acabar en Exited 0)
docker compose exec wordpress wp plugin list  # elitecar-sentiment debe estar active
```

En el panel: **Sentiment IA → Comentaris analitzats** enseña el estado y el error de cada comentario.

### G2. Síntoma → causa → comprobar → arreglar

| Síntoma | Causa probable | Comprobar | Arreglo |
| --- | --- | --- | --- |
| `permission denied while trying to connect to the Docker daemon socket` | Vuestro usuario no está en el grupo `docker` | `id` (no sale `docker`) | `sudo usermod -aG docker $USER`, cerrar la sesión SSH y volver a entrar. Mientras tanto, `sudo docker compose …` |
| `no configuration file provided: not found` | Estáis fuera de `cms/` | `pwd` | `cd ~/elitecar-cms/cms` |
| `Bind for 0.0.0.0:80 (o :443, :8080) failed: port is already allocated` | Otro stack o servicio usa el puerto | `sudo ss -tlnp \| grep -E ':80 \|:443 \|:8080 '` y `docker ps` | Parad el otro stack (`docker stop <contenedor>`) o, para phpMyAdmin, cambiad `PMA_PORT` en `cms/.env` (8090 en vuestra MV) |
| `apt update` se queda colgado o falla | La red de la MV solo deja salir por HTTPS (o hay proxy) | `curl -sI https://deb.debian.org` | No hace falta `apt` para nada de la práctica: todo va en contenedores. Si necesitáis `php` para los tests, ejecutadlos en cualquier otra máquina con PHP 8 |
| `.env` con valores `CANVIAR` y `preparar.sh` se para | Falta rellenar el `.env` | `grep CANVIAR .env` | `nano .env`, cambiar los valores y volver a ejecutar `./preparar.sh` |
| WordPress `unhealthy` o web en 502 | PHP-FPM no arranca o no llega a la BBDD | `docker compose logs --tail=80 wordpress` y `docker compose ps db` | Revisad `DB_*` del `.env`. Si cambiasteis la contraseña después de crear la BBDD, MariaDB conserva la antigua: volved a poner la de antes |
| Al enviar 2 comentarios seguidos sale una página de error (HTTP 429) | Anti-flood de WordPress: menos de 15 s entre comentarios desde la misma IP | — | Esperad **16 s** entre comentarios |
| El primer comentario se queda en `pendiente` ~40 s | El modelo se carga en memoria (en frío) | `docker compose logs --tail=20 ollama` | Normal. Comentario de calentamiento antes de capturar o grabar (B4) |
| Todos los comentarios en `error`: `model not found` / 404 | El modelo no está descargado | `docker compose exec ollama ollama list` | `docker compose exec ollama ollama pull llama3.2:1b` y **Reprocessar** en *Comentaris analitzats* |
| `error` con `cURL error 28` / timeout | Ollama parado, sin memoria o modelo demasiado grande | `docker compose ps ollama` y `docker stats --no-stream` | `docker compose up -d ollama`; si falta RAM, volved a `llama3.2:1b` |
| Las respuestas siguen igual que antes de actualizar (catalán, «neutralitat» siempre…) | Mandan los **ajustes guardados** en la BBDD, no los valores por defecto nuevos | **Sentiment IA → Configuració**: mirad Model, Temperatura y prompts | **Restaurar els prompts per defecte**, Model `llama3.2:1b`, Temperatura `0.1`, **Desar** (B3) |
| No aparece la respuesta en la web pero en el panel sale `respondido` | El comentario original está pendiente de moderación: la respuesta hereda su estado | **Comentarios** en wp-admin | Aprobad el comentario original: la respuesta se aprueba con él |
| No recordáis la contraseña del admin de WordPress | — | `docker compose exec wordpress wp user list --fields=ID,user_login,roles` | `docker compose exec wordpress wp user update <usuario> --user_pass='NuevaContraseña'` (no la apuntéis en el repo) |
| `docker login`: `unauthorized: incorrect username or password` | Contraseña en lugar de token, token caducado o usuario mal escrito (el usuario, no el correo) | — | Docker Hub → **Account settings → Personal access tokens → Generate** (Read & Write) y pegadlo como contraseña |
| `docker push`: `denied: requested access to the resource is denied` | La imagen no lleva vuestro usuario delante, no habéis hecho login o el token es solo de lectura | `docker image ls \| grep elitecar` | Etiquetad como `<usuari>/elitecar-wordpress:1.1.0`, `docker login -u <usuari>` y token Read & Write |
| `docker pull` en la otra máquina: `not found` | Repositorio privado o nombre/etiqueta mal escritos | Página del repositorio en Docker Hub | Haced el repositorio público o `docker login` en esa máquina; revisad `<usuari>/elitecar-wordpress:1.1.0` |
| `docker compose up` usa una imagen vieja | No habéis reconstruido | `docker compose images wordpress` | `docker compose up -d --build` |
| Sin espacio en disco | Imágenes y capas antiguas | `df -h` y `docker system df` | `docker image prune -f` (no borra volúmenes ni datos) |

### G3. Volver a un estado conocido

Reiniciar sin perder datos (BBDD, WordPress y modelo se conservan):

```bash
cd ~/elitecar-cms && git pull
cd cms
docker compose down
docker compose up -d --build
docker compose ps -a
```

**No** borréis `cms/mysql-data/` ni `cms/wordpress/`: son la BBDD y los ficheros de WordPress (entradas, comentarios, ajustes). Evitad también `docker compose down -v`, que borra el modelo descargado (volumen `ollama_models`) y obliga a bajarlo otra vez. Si el plugin se queda raro, desactivarlo y activarlo no borra nada:

```bash
docker compose exec wordpress wp plugin deactivate elitecar-sentiment
docker compose exec wordpress wp plugin activate elitecar-sentiment
```
