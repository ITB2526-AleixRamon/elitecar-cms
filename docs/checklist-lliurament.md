# Checklist de entrega AP04 (lo que queda, en orden)

Entrega: **jueves 3 de diciembre, 00:00** (en la práctica, miércoles por la noche).

## Qué ha cambiado en el enunciado (aviso del profesor)

- **Fuera:** despliegue en alta disponibilidad (Ejercicio 3) y vídeo de la reunión con el cliente (Ejercicio 4.B). Se han quitado del repo los ficheros de HA; siguen en el historial de git por si queréis citarlos como trabajo futuro.
- **Nuevo:** subir la imagen Docker a **Docker Hub** (Ejercicio 2 · Tarea 1). Guía: `docs/dockerhub.md`.
- La rúbrica que tenemos todavía incluye 3.1, 3.2 y 4.2. **Preguntad al profesor cómo se reparten ahora esos puntos** (y pedidle el texto completo de 1.1, 2.1 y 4.3, que está cortado).

## Reglas para TODAS las evidencias

- Cada captura de terminal empieza con el prompt visible y `whoami; hostname; date`.
- En el navegador se ve la barra de direcciones y el reloj del sistema.
- Sin recortes ni retoques. Nombre con el código del caso (`T02-ps.png`, `P04-queja.png`, `D04-dockerhub.png`).
- Nada de copiar texto literal de ninguna fuente (tampoco de `docs/`): la memoria, con vuestras palabras.

---

## Bloque 1 · Actualizar la MV CMS-Docker al stack del repo (45 min)

El repo ya reproduce vuestra carpeta `cms/` (mismo `default.conf`, mismo certificado, misma BBDD `elitecar_wp` con prefijo `wp_`). Cambia una cosa: el contenedor `wordpress` usa **vuestra imagen** (WordPress FPM + plugin 1.1.0) en lugar de la oficial.

1. **Copia de seguridad antes de tocar nada** (la fila `pendiente` del compañero es vuestra primera evidencia):
   ```bash
   cd ~/cms && docker compose exec db mariadb-dump -uroot -p elitecar_wp > ~/backup-elitecar_wp.sql
   cp docker-compose.yml ~/docker-compose.yml.v1   # el vuestro, para comparar
   ```
2. Clonar el repo y usar su `cms/`:
   ```bash
   cd ~ && git clone https://github.com/ITB2526-AleixRamon/elitecar-cms.git
   cd elitecar-cms && git checkout feat/ap04-v1      # o main cuando se fusione
   cp ~/cms/nginx/ssl/selfsigned.* cms/nginx/ssl/   # reutilizar vuestro certificado
   ```
3. **Datos.** Comparad vuestro `docker-compose.yml` con `cms/docker-compose.yml`. Si vuestra BBDD estaba en una carpeta (p. ej. `./db_data`), movedla a `cms/mysql-data` o cambiad esa línea; si estaba en un volumen con nombre, lo más sencillo es restaurar el backup del paso 1 en el stack nuevo. Las contraseñas del `.env` tienen que ser las mismas que usó vuestro compose. La carpeta `cms/wordpress` puede empezar vacía: la imagen copia WordPress y crea `wp-config.php`; lo que importa es la BBDD (si algo falla, restaurad el backup con `mariadb ... < ~/backup-elitecar_wp.sql`).
4. `cd cms && ./preparar.sh` (crea `.env`; rellenadlo con vuestros datos y `DOCKERHUB_USER`) y otra vez `./preparar.sh`.
5. `docker compose down` en la carpeta antigua y `docker compose up -d --build` en la nueva. El plugin se actualiza solo a la 1.1.0 y la tabla gana columnas sin perder filas.

Capturas T01-T08 de `docs/proves-test.md` (bloque A).

## Bloque 2 · Docker Hub (Ej. 2 · T1)

Seguid `docs/dockerhub.md`: login con token, build con `1.1.0` y `latest`, push, captura de la página de tags y **`docker pull` desde otra máquina** (otra MV o el portátil de un compañero: el hostname tiene que ser distinto). Capturas D01-D05.

## Bloque 3 · Pruebas del plugin con el modelo REAL (1.1-1.4)

Hasta ahora el plugin solo se ha probado con un Ollama simulado. Esto es la validación de verdad. `docs/proves-test.md`, bloque B.

Mínimos:

1. **P01** Provar connexió → «model descarregat».
2. **Migración:** la fila `pendiente` del compañero aparece en *Comentaris analitzats* → **Processar pendents** → `respost` con su respuesta en el frontal. Es una evidencia muy buena de evolución del plugin.
3. **P02, P04, P05** Comentario positivo, queja y pregunta, con la respuesta debajo de cada uno, y el cuadro *Pols dels comentaris* del Escritorio.
4. **P06** Texto de más de 500 caracteres + `php tests/run-unit-tests.php` (32/32).
5. **P09-P10** Ollama parado → `error` → arrancar → Reprocessar → `respost` sin duplicar.
6. **P11** Prompt sin `{text_usuari}` → aviso y se mantiene el anterior.
7. **Comparativa de modelos** (bloque C) con la tabla real para la memoria. El modelo por defecto ya es `llama3.2:1b` (`qwen3:0.6b` no escribía respuestas publicables: ver `docs/proves-test.md`, bloque D). Ojo: en una instalación donde el plugin ya estaba activado, mandan los ajustes guardados y no los nuevos valores por defecto. Pulsad **Restaurar els prompts per defecte** y poned `llama3.2:1b` y temperatura `0.1` en el panel.

## Bloque 4 · Personalizar antes de grabar (30 min)

El plugin trae valores por defecto pensados para Elite CAR, pero **revisadlos y decidid vosotros** (lista en `docs/plugin.md`, sección 5): significado de cada etiqueta, cuáles requieren seguimiento, tono de cada respuesta, nombre del autor, colores. Anotad qué cambiasteis y por qué: es material para la defensa y lo que diferencia vuestro trabajo del de otros grupos.

## Bloque 5 · Vídeo demostrativo del plugin (1.5)

Entre 3 y 5 minutos, con narración. Configurad **Quan es processa → Al moment** para que la respuesta salga al recargar. Los 5 pasos del enunciado:

1. Un usuario crea un comentario (incógnito, sin sesión).
2. El texto capturado: *Comentaris analitzats* o phpMyAdmin (`wp_elitecar_sentiments`).
3. La etiqueta de sentimiento.
4. La respuesta publicada en el frontal.
5. El panel de configuración, cambiando un parámetro en directo (p. ej. el tono de `malestar`).

Valor añadido: Ollama parado → error → reprocesar; o cambiar de modelo en directo.

## Bloque 6 · Memoria (4.1)

1. **Fe de erratas de la Parte 1** (la Parte 1 dice WordPress, pero 3.2-3.4 describen Drupal + PostgreSQL; nota `[completar]` en 4.4 y frase sin terminar en 2.3.3).
2. **Documentación del plugin:** descripción, justificación de los comentarios, evolución 1.0.0 → 1.1.0, técnica, instalación y uso. Base: `docs/plugin.md`.
3. **Anexo de código comentado:** configuración, captura y llamada a la IA. Base: `docs/annex-codi.md`.
4. **Arquitectura de despliegue:** entorno de test (Nginx + PHP-FPM + MariaDB + phpMyAdmin + Ollama, redes `frontend`/`backend`), buenas prácticas del Dockerfile y publicación en Docker Hub. Base: `docs/dockerfile.md` y `docs/dockerhub.md`. La HA queda como «evolución futura» (una frase basta, sin capturas).
5. **Planificación:** tareas de la Parte 2 (con el cambio de enunciado), horas, Gantt, roles **con rotación** respecto a la Parte 1 y captura del tablero de seguimiento.

**Entrega:** copia del **PDF del enunciado AP04 con las respuestas** (NOM, GRUP, DATA) **y** la memoria ampliada.

## Bloque 7 · Presentación en clase (4.3, el criterio que más pesa)

Todos tenéis que saber responder sobre **todo**. Preguntas probables:

- ¿Por qué comentarios y no otro elemento? ¿Y el RGPD?
- ¿Por qué Ollama local y no una API en la nube? ¿Y por qué sí Docker Hub? (La imagen no lleva datos ni secretos.)
- ¿Por qué ese modelo? (Con vuestra tabla.)
- ¿Qué pasa si Ollama cae? ¿Y si tarda más de 60 s? (Segundo plano con `fastcgi_finish_request`.)
- ¿Cómo evitáis que la respuesta se vuelva a analizar (bucle)?
- ¿Cómo garantizáis los 500 y los 200 caracteres con acentos y emojis?
- ¿Por qué una tabla propia? ¿Cómo migrasteis la de la 1.0.0 sin perder datos? (`dbDelta`)
- ¿Cómo queda el plugin «activado» dentro de una imagen Docker?
- ¿Por qué PHP-FPM + Nginx y no Apache? ¿Por qué no-root? ¿Por qué Debian y no Alpine?
- ¿Por qué la BBDD solo está en la red `backend`?

Escucha activa: preparad 1-2 preguntas para cada grupo que presente.

## Bloque 8 · GitHub (cierre)

- Revisad y fusionad las PR (la de este cambio va sobre `feat/ap04-v1`; después, la de `feat/ap04-v1` a `main`).
- Etiqueta de versión, igual que la imagen:
  ```bash
  git checkout main && git pull
  git tag -a v1.1.0 -m "AP04 v1.1.0: plugin complet, stack Nginx + PHP-FPM i imatge a Docker Hub"
  git push origin v1.1.0
  ```
- Opcional: crear una *Release* en GitHub desde ese tag con el enlace a Docker Hub.
