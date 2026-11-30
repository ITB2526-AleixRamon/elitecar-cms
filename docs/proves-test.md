# Pla de proves · Entorn de test (ISARD, una MV)

**Regla de les evidències.** Cada captura de terminal comença amb `whoami; hostname; date`. Les del navegador mostren la barra d'adreça amb la IP de la MV i el rellotge del sistema. No s'editen.

Nomenclatura de les captures: `T<número de cas>-<descripció>.png` (p. ex. `T05-resposta-frontal.png`).

## A. Desplegament

| Cas | Passos | Resultat esperat | Captura |
| --- | --- | --- | --- |
| T01 | `docker compose build` + `docker image ls` | Imatge `elitecar/wordpress-sentiment:1.0.0` creada | Terminal |
| T02 | `docker compose up -d` + `docker compose ps` | `db`, `ollama`, `wordpress` (healthy) i `proxy` Up; `ollama-init` Exited (0) | Terminal |
| T03 | `docker compose exec ollama ollama list` | Model `qwen3:0.6b` (o el triat) a la llista | Terminal |
| T04 | `docker compose exec wordpress wp plugin list` | `elitecar-sentiment` **active** | Terminal |
| T05 | `docker compose exec wordpress id` | `uid=33(www-data)`: no-root | Terminal |
| T06 | Navegador a `http://<IP>` | Redirecció a `https://<IP>` i web d'Elite CAR | Navegador |
| T07 | `docker compose port db 3306` i `curl <IP>:11434` des d'un altre equip | Sense ports: BBDD i Ollama no estan exposats | Terminal |

## B. Funcionament del plugin (Tasques 1-4)

| Cas | Passos | Resultat esperat | Captura |
| --- | --- | --- | --- |
| P01 | Sentiment IA → Configuració → **Provar connexió** | "Model disponible" amb la llista de models | Navegador |
| P02 | Comentari positiu a l'entrada de demostració | Resposta automàtica visible a sota, amb l'etiqueta `alegria` | Frontal |
| P03 | Sentiment IA → Registres | Fila amb text, `alegria`, resposta, estat `replied`, temps i node | Admin |
| P04 | Comentari de queixa ("Estic decebut…") | `malestar` o `enuig` i to empàtic | Frontal + registres |
| P05 | Pregunta informativa | `neutralitat` i resposta informativa | Frontal + registres |
| P06 | Enganxar al formulari un text de > 500 caràcters | El formulari s'atura a 500 (comptador 500/500) i el registre mostra 500/500. El retall al servidor el demostren les proves unitàries (`php tests/run-unit-tests.php`) | Frontal + registres + terminal |
| P07 | Comentari "ok" | Estat `skipped`, sense resposta | Registres |
| P08 | Comprovar la longitud de totes les respostes | Columna "x/200 car." sempre ≤ 200 | Registres |
| P09 | `docker compose stop ollama` + nou comentari | Estat `error` amb el motiu; el comentari es publica igualment | Registres |
| P10 | `docker compose start ollama` + **Reprocessar** | Passa a `replied` sense duplicar la resposta | Registres + frontal |
| P11 | Desar un prompt sense `{text_usuari}` | Error de validació; es manté el prompt anterior | Admin |
| P12 | Canviar la llista de sentiments (p. ex. afegir `preocupació`) | El model ja pot respondre la nova etiqueta | Admin + registres |
| P13 | Base de dades: `SELECT id, sentiment, status, CHAR_LENGTH(reply_text) FROM ecar_elitecar_sentiment;` | Mateixes dades que el panell | Terminal |

Per a P13: `docker compose exec db mariadb -u"$DB_USER" -p elitecar -e "SELECT …"`.

## C. Recerca: tria del model

```bash
cd docker/test
docker compose -f docker-compose.yml -f docker-compose.research.yml up -d ollama   # Ollama a 127.0.0.1:11434
docker compose exec ollama ollama pull llama3.2:1b
docker compose exec ollama ollama pull gemma2:2b
../../tests/compare-models.sh http://127.0.0.1:11434 qwen3:0.6b llama3.2:1b gemma2:2b
docker compose up -d ollama                                                         # torna a tancar el port
```

El script fa servir el mateix prompt i format que el plugin sobre 20 frases etiquetades a mà (`tests/sentiment-dataset.csv`). Dona l'encert i el temps mitjà per model. Aquesta taula justifica el model per defecte a la defensa.

| Model | Encert (/20) | Temps mitjà (ms) | RAM aprox. | Decisió |
| --- | --- | --- | --- | --- |
| qwen3:0.6b | *(omplir amb el resultat real)* | | | |
| llama3.2:1b | | | | |
| gemma2:2b | | | | |
