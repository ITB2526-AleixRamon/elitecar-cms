# Checklist de entrega AP04 (lo que queda, en orden)

Entrega: **jueves 3 de diciembre, 00:00** (en la práctica, miércoles por la noche).
Entre paréntesis, los puntos de la rúbrica que cubre cada bloque. Total: 40.

## Reglas para TODAS las evidencias (si no se cumplen, la captura no vale)

- Cada captura de terminal empieza con el prompt visible y estos tres comandos:
  ```bash
  whoami; hostname; date
  ```
- Usad un hostname que os identifique, por ejemplo `sudo hostnamectl set-hostname g26-test` (o `g26-cms1`, `g26-lb`...).
- En las capturas de navegador se tiene que ver la barra de direcciones (IP de la MV) y el reloj del sistema.
- No recortéis, editéis ni retoquéis las capturas. Nombradlas con el código del caso (`T01-imagen.png`, `P02-respuesta.png`, `H2-caida.png`).
- No hay que copiar texto de ninguna fuente: la memoria se redacta con vuestras palabras.

---

## Bloque 0 · Preparar la MV de test (30 min)

MV en ISARD: Ubuntu 24.04, **4 vCPU y 8 GB** como mínimo (Ollama usa entre 1 y 3 GB), con Docker y Compose v2 instalados como en la Parte 1.

```bash
whoami; hostname; date
sudo apt-get install -y git jq
git clone https://github.com/ITB2526-AleixRamon/elitecar-cms.git
cd elitecar-cms && git checkout feat/ap04-v1      # o main cuando se fusione la PR
```

> El repo es privado. Para clonarlo en la MV, cread un *token* de GitHub (Settings → Developer settings → Fine-grained tokens, solo lectura de ese repo) o añadid a vuestros compañeros como colaboradores.

## Bloque 1 · Entorno de test en ISARD (2.1 imagen 5 pts · 2.2 test 4 pts)

```bash
cd docker/test
cp .env.example .env
nano .env                         # WP_URL=https://<IP_MV>, contraseñas propias
../../scripts/gen-wp-salts.sh     # copiad las 8 líneas al .env (en lugar de las CANVIAR)
../../scripts/gen-selfsigned-cert.sh nginx/certs <IP_MV>
docker compose up -d --build
docker compose logs -f ollama-init     # esperad a "success" (descarga del modelo)
```

Capturas, una por caso (comandos en `docs/proves-test.md`, bloque A):

| Caso | Comando o acción | Qué se tiene que ver |
| --- | --- | --- |
| T01 | `docker image ls elitecar/wordpress-sentiment` y `docker history elitecar/wordpress-sentiment:1.0.0` | Imagen con tags 1.0.0 y 1.0, y sus capas |
| T02 | `docker compose ps -a` | db, ollama y wordpress *healthy*; proxy Up; ollama-init Exited (0) |
| T03 | `docker compose exec ollama ollama list` | Modelo descargado |
| T04 | `docker compose exec wordpress wp plugin list` | elitecar-sentiment **active** |
| T05 | `docker compose exec wordpress id` | uid=33(www-data), no root |
| T06 | Navegador a `http://<IP_MV>` | Redirige a https y sale la web de Elite CAR |
| T07 | `docker compose port db 3306` (sin salida) y `ss -tlnp \| grep -E '3306\|11434'` (vacío) | La BBDD y Ollama no están expuestos |

Si algo falla, **capturad también el error y cómo lo resolvisteis**: la memoria pide "problemas encontrados".

## Bloque 2 · Pruebas del plugin con el modelo REAL (1.1-1.4 · 10 pts)

Hasta ahora el plugin solo se ha probado con un Ollama simulado. Esto es la validación de verdad. Seguid `docs/proves-test.md`, bloque B (P01-P13).

Mínimos obligatorios:

1. **P01** Sentiment IA → Configuración → **Provar connexió**: "Model disponible".
2. **P02, P04, P05** Tres comentarios en la entrada de demo: uno positivo, una queja y una pregunta. Capturad la respuesta automática debajo de cada uno.
3. **P03** Sentiment IA → **Registres**: texto, etiqueta, respuesta, estado `replied`, tiempos y nodo.
4. **P06** Pegad en el formulario un texto de más de 500 caracteres: el formulario se para en 500 (contador `500/500`) y en Registres aparece `500/500 car.`. El recorte en el servidor, que cubre textos que no llegan por el formulario, lo demuestran las pruebas unitarias: capturad `php tests/run-unit-tests.php` (25/25).
5. **P09-P10** `docker compose stop ollama` → comentario → estado `error` → `docker compose start ollama` → botón **Reprocessar** → `replied` sin duplicar la respuesta.
6. **P11** Guardar un prompt sin `{text_usuari}` → aviso de error y se mantiene el anterior.

**Si el modelo clasifica mal:**

- Probad `llama3.2:1b` o `gemma2:2b` (`docker compose exec ollama ollama pull llama3.2:1b` y cambiad el modelo en el panel).
- Para la recerca extra (criterio 1.2) ejecutad la comparativa del bloque C de `docs/proves-test.md` y poned la tabla real en la memoria.

## Bloque 3 · Vídeo demostrativo del plugin (1.5 · 3 pts)

Entre 3 y 5 minutos, con narración. Puede ser en local, no hace falta ISARD. Seguid exactamente los 5 pasos del enunciado:

1. Un usuario crea un comentario (en una ventana de incógnito, sin sesión).
2. Se ve que el texto se ha capturado y guardado: Registres o `SELECT` en la BBDD.
3. Se ve la etiqueta de sentimiento.
4. Se ve la respuesta publicada en el frontal.
5. Se ve el panel de configuración y se cambia algún parámetro (por ejemplo, la lista de sentimientos) para demostrar que es editable.

Valor añadido: un caso límite en directo (Ollama parado → error → reprocesar).

## Bloque 4 · Alta disponibilidad (3.1 · 2 pts y 3.2 · 2 pts)

Guía completa: `docs/ha-desplegament.md` (pasos 1-6 y pruebas H1-H7).

- **Mínimo de MV:** LB, CMS1, CMS2, BBDD+NFS y Ollama. Si la cuota no da, poned Ollama en la MV de BBDD y explicadlo como compromiso.
- **El fallo típico:** el `.env` tiene que ser **idéntico** en todas las MV, sobre todo las 8 claus `WP_*`.
- Solo CMS1 arranca con `WP_AUTO_INSTALL=1`.

Capturas obligatorias:

| Prueba | Evidencia |
| --- | --- |
| H1 Reparto | `scripts/ha-traffic.sh https://<LB_IP> 20` (aparecen cms1 y cms2) + página de stats de HAProxy (`http://<LB_IP>:8404`) |
| H2 Caída | Terminal de CMS1 con `docker compose stop wordpress` + `ha-traffic.sh` (todo `200 cms2`) + stats con cms1 en rojo |
| H3 Plugin con un nodo caído | Comentario publicado con respuesta; en Registres, Node = `cms2` |
| H4 Recuperación | `docker compose start wordpress` + stats con cms1 en verde |
| H5 Persistencia | Imagen subida en Medios visible desde los dos nodos; `ls -ln /srv/elitecar/uploads` en el servidor NFS (propietario 33:33) |

El diagrama de arquitectura está en `docs/ha-desplegament.md` (Mermaid). Para la memoria podéis exportarlo desde https://mermaid.live o redibujarlo.

## Bloque 5 · Memoria (4.1 · 4 pts)

Añadid a la memoria de la Parte 1:

1. **Fe de erratas de la Parte 1.** Es imprescindible: la Parte 1 dice WordPress, pero los apartados 3.2-3.4 describen Drupal + PostgreSQL. Además hay una nota `[completar]` en 4.4 y una frase sin terminar en 2.3.3.
2. **Documentación del plugin:** descripción funcional, justificación del elemento capturado (comentarios), documentación técnica e instalación y uso. Base: `docs/plugin.md`.
3. **Anexo de código comentado:** las 3 funciones que pide el enunciado (configuración, captura y llamada a la IA). Base: `docs/annex-codi.md`, con el código exacto de la v1.0.0.
4. **Arquitectura de despliegue:** test, HA y buenas prácticas del Dockerfile. Base: `docs/dockerfile.md` y `docs/ha-desplegament.md`.
5. **Planificación:** tareas de la Parte 2, horas, Gantt actualizado, roles **con rotación respecto a la Parte 1** (con nombres) y captura del tablero de seguimiento.

**Entrega:** una copia del **PDF del enunciado AP04 con las respuestas** (con NOM, GRUP y DATA rellenos) **y** la memoria ampliada.

## Bloque 6 · Reunión con el cliente en Google Meet (4.2 · 3 pts)

- Máximo 5 minutos por persona (unos 15 en total). **Cada uno comparte su pantalla.**
- **Orden recomendado:**
  1. Rol A: contexto del cliente y nuevo requisito (2-3 min).
  2. Rol C: demo en directo del flujo completo, comentario → sentimiento → respuesta, y el panel.
  3. Rol B: arquitectura y pruebas de HA (parar un nodo en directo).
- Cronometradlo antes de grabar: pasarse de tiempo resta.

## Bloque 7 · Presentación en clase (4.3 · 5 pts, el criterio que más pesa)

- Todos tenéis que saber responder sobre **todo**. Preguntas probables:
  - ¿Por qué comentarios y no otro elemento? ¿Y el RGPD?
  - ¿Por qué Ollama local y no una API en la nube?
  - ¿Por qué ese modelo? (Responded con vuestra tabla de la comparativa.)
  - ¿Qué pasa si Ollama cae?
  - ¿Cómo evitáis que la respuesta se vuelva a analizar (bucle)?
  - ¿Cómo garantizáis los 500 y los 200 caracteres con acentos y emojis?
  - ¿Por qué una tabla propia y no comment_meta?
  - ¿Cómo queda el plugin "activado" dentro de una imagen Docker?
  - ¿Por qué no-root y puerto 8080?
  - ¿Por qué HAProxy y no Nginx?
  - ¿Qué sigue siendo un punto único de fallo?
  - ¿Por qué las sesiones funcionan en los dos nodos sin sticky sessions?
- **Escucha activa** (el texto de la rúbrica está cortado): preparad 1-2 preguntas para cada grupo que presente.
- **Pedid al profesor el texto completo de la rúbrica** (1.1, 2.1 y 4.3 están cortados).

## Bloque 8 · GitHub (cierre)

- Revisad y fusionad la PR (borrad el pie "_Generated by Claude Code_" de la descripción si no lo habéis hecho).
- Crear la etiqueta de versión tras fusionar:
  ```bash
  git checkout main && git pull
  git tag -a v1.0.0 -m "AP04 v1.0.0" && git push origin v1.0.0
  ```
- Si modificáis el plugin: subid la versión (`ECS_VERSION` y cabecera del plugin), reconstruid la imagen con el nuevo tag (`1.0.1`) y cread la etiqueta `v1.0.1`.
