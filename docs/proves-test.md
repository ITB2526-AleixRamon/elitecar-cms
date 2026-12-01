# Pla de proves · Entorn de test (MV CMS-Docker a ISARD)

**Regla de les evidències.** Cada captura de terminal comença amb `whoami; hostname; date`. Les del
navegador mostren la barra d'adreça i el rellotge del sistema. No s'editen.
Nom de les captures: `<cas>-<descripció>.png` (p. ex. `P02-resposta-frontal.png`).

Totes les ordres, des de `cms/`. Per consultar la BBDD:

```bash
source .env
docker compose exec db mariadb -u"$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -e "SELECT ..."
```

(o phpMyAdmin a `http://127.0.0.1:8080` des del navegador de la MV).

## A. Desplegament

| Cas | Passos | Resultat esperat |
| --- | --- | --- |
| T01 | `docker compose build wordpress` + `docker image ls '*/elitecar-wordpress'` | Imatge `<usuari>/elitecar-wordpress:1.1.0` |
| T02 | `docker compose up -d` + `docker compose ps -a` | `db`, `ollama`, `wordpress` *healthy*; `nginx` i `phpmyadmin` Up; `ollama-init` Exited (0) |
| T03 | `docker compose exec ollama ollama list` | Model `qwen3:0.6b` (o el triat) |
| T04 | `docker compose exec wordpress wp plugin list` | `elitecar-sentiment` **active**, versió 1.1.0 |
| T05 | `docker compose exec wordpress id` | `uid=33(www-data)`: no és root |
| T06 | `docker compose exec nginx nginx -t` | *syntax is ok* · *test is successful* |
| T07 | `curl -kI http://localhost` i navegador a `https://localhost` | `301` cap a `https://`; web d'Elite CAR amb el candau (certificat autosignat) |
| T08 | `ss -tlnp \| grep -E ':3306\|:11434\|:8080'` | Ni 3306 ni 11434; el 8080 només a `127.0.0.1` |

## B. Plugin (Tasques 1-4)

| Cas | Passos | Resultat esperat |
| --- | --- | --- |
| P01 | Sentiment IA → Configuració → **Provar connexió amb Ollama** | «Ollama respon i el model … està descarregat» |
| P02 | Comentari positiu a l'entrada de demostració (finestra d'incògnit) | Resposta a sota amb «Resposta automàtica · to detectat: alegria» |
| P03 | Sentiment IA → Comentaris analitzats | Text, xip `alegria`, resposta x/200, estat `respost`, model i temps |
| P04 | Comentari de queixa | `malestar` o `enuig` (xip vermell) i resposta empàtica; surt a l'escriptori a «Per contactar» |
| P05 | Pregunta («¿Hay plazas para julio?») | `neutralitat` i resposta informativa |
| P06 | Enganxar un text de més de 500 caràcters al formulari | El formulari s'atura a 500 (comptador 500/500). El retall al servidor el demostren les proves unitàries |
| P07 | Comentari «ok» | Estat `omès`, sense resposta |
| P08 | Revisar la columna x/200 | Sempre ≤ 200 |
| P09 | `docker compose stop ollama` + comentari nou | Estat `error` amb el motiu; el comentari es publica igualment |
| P10 | `docker compose start ollama` + **Reprocessar** | Passa a `respost` sense duplicar la resposta |
| P11 | Desar un prompt sense `{text_usuari}` | Avís d'error i es manté el prompt anterior |
| P12 | Afegir l'etiqueta `preocupació: …` a la llista | El model ja la pot triar en el comentari següent |
| P13 | Mode **Al moment** vs **En segon pla** (Configuració → Quan es processa) | Síncron: la pàgina tarda i ja surt la resposta. Segon pla: la pàgina torna de seguida i la resposta surt en recarregar |
| P14 | `SELECT id, sentimiento, estado, CHAR_LENGTH(respuesta_ia) FROM wp_elitecar_sentiments;` | Mateixes dades que el panell |
| P15 | `php tests/run-unit-tests.php` (des de l'arrel del repo) | 29 correctes, 0 fallades |

Migració des de la v1.0.0 (si la MV ja tenia files en `pendiente`): després de desplegar la imatge,
el registre antic apareix com a `pendent` i el botó **Processar pendents** el completa.

## C. Recerca: tria del model

La comparativa fa servir **el mateix codi del plugin** (prompt, significat de les etiquetes, sortida
estructurada) sobre 20 frases etiquetades a mà, en castellà i català. No desa res a la BBDD.

```bash
docker compose exec ollama ollama pull llama3.2:1b
docker compose exec ollama ollama pull gemma2:2b
docker compose exec -T wordpress wp eval-file - qwen3:0.6b llama3.2:1b gemma2:2b < ../tests/comparar-models.php
docker stats --no-stream            # RAM d'Ollama amb cada model carregat
```

| Model | Encert (/20) | Temps mitjà (ms) | RAM aprox. | Decisió |
| --- | --- | --- | --- | --- |
| qwen3:0.6b | *(resultat real)* | | | |
| llama3.2:1b | | | | |
| gemma2:2b | | | | |

Canvieu el model al panell segons el resultat. Si canvieu el model per defecte, poseu-lo també a `OLLAMA_MODEL` del `.env`.
