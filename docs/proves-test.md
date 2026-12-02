# Pla de proves · Entorn de test (MV CMS-Docker a ISARD)

**Regla de les evidències.** Cada captura de terminal comença amb `whoami; hostname; date`. Les del
navegador mostren la barra d'adreça i el rellotge del sistema. No s'editen.
Nom de les captures: `<cas>-<descripció>.png` (p. ex. `P02-frontal.png`).

Totes les ordres, des de `cms/`. Per consultar la BBDD:

```bash
source .env
docker compose exec db mariadb -u"$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -e "SELECT ..."
```

(o phpMyAdmin a `http://127.0.0.1:<PMA_PORT>` des del navegador de la MV: 8080 per defecte, 8090 a la MV CMS-Docker).

## A. Desplegament

| Cas | Passos | Resultat esperat |
| --- | --- | --- |
| T01 | `docker compose build wordpress` + `docker image ls '*/elitecar-wordpress'` | Imatge `<usuari>/elitecar-wordpress:1.1.0` |
| T02 | `docker compose up -d` + `docker compose ps -a` | `db`, `ollama`, `wordpress` *healthy*; `nginx` i `phpmyadmin` Up; `ollama-init` Exited (0) |
| T03 | `docker compose exec ollama ollama list` | Model `llama3.2:1b` (o el triat) |
| T04 | `docker compose exec wordpress wp plugin list` | `elitecar-sentiment` **active**, versió 1.1.0 |
| T05 | `docker compose exec wordpress id` | `uid=33(www-data)`: no és root |
| T06 | `docker compose exec nginx nginx -t` | *syntax is ok* · *test is successful* |
| T07 | `curl -kI http://localhost` i navegador a `https://localhost` | `301` cap a `https://`; web d'Elite CAR amb el candau (certificat autosignat) |
| T08 | `ss -tlnp \| grep -E ':3306\|:11434\|:8080\|:8090'` | Ni 3306 ni 11434; el port de phpMyAdmin (`PMA_PORT`) només a `127.0.0.1` |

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
| P15 | `php tests/run-unit-tests.php` (des de l'arrel del repo) | 32 correctes, 0 fallades |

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

## D. Proves amb el model real i ajustos aplicats (1 de desembre de 2026)

Entorn: aquest `cms/` en una MV de 4 vCPU i 7,8 GB de RAM, sense GPU (límit d'Ollama: 2 CPU i 3 GB).
Comentaris enviats pel formulari públic com a usuari anònim, en mode **En segon pla**. Les proves de
prompt es van fer amb el mateix codi del plugin (`elitecar_ollama_generar`, `elitecar_text_resposta`,
`elitecar_text_etiqueta`), amb `think=false` i sortida estructurada per a l'anàlisi.

### D1. Errors trobats amb `qwen3:0.6b` i correccions

| # | Problema observat | Causa | Correcció | Resultat |
| --- | --- | --- | --- | --- |
| 1 | El primer comentari es queda en `pendiente` uns 40 s | Càrrega en fred del model (`ms_analisis` = 36 643 ms). No és cap error del segon pla | Cap. Abans de gravar, enviar un comentari d'escalfament | Els següents tarden 1-3 s per crida |
| 2 | Tots els comentaris surten `neutralitat` (queixa, elogi, pregunta i indignació) | L'última etiqueta del prompt abans d'«Etiqueta:» era la de reserva («si dubtes, respon neutralitat») i el model la copiava | Prompt d'anàlisi amb el comentari al final i sense aquesta línia (la descripció de `neutralitat` ja cobreix les preguntes) | 7 frases de prova: **1/7 → 5/7** encerts amb `qwen3:0.6b`; 1/7 → 5/7 també amb `llama3.2:1b` |
| 3 | Respostes que comencen per «¡» o «¿» es guarden amb `�` (UTF-8 invàlid) | `trim()` treballa per bytes: amb «»“” a la llista, arrencava el byte `C2` de «¡» / «¿» | `preg_replace` amb `/u` a `elitecar_text_resposta()` + 3 proves unitàries noves | 32/32 proves (amb el codi antic, 30/32). Al flux real, «¡Estamos…» es desa sencer |
| 4 | Respostes en català a comentaris en castellà, que copien «us esperem / ho revisem» | Prompt de resposta en català amb exemples literals; un model de 0,6B els repeteix | Prompt de resposta en castellà (el portal és `es_ES`), sense frases d'exemple i amb «no inventes fechas, precios ni datos» | Respostes en castellà i sobre el comentari, però `qwen3:0.6b` continua repetint el comentari o començant amb «El equipo… responde:» |

Amb raonament (`think=true`) `qwen3:0.6b` classifica millor, però tarda **15-40 s** per crida i les
respostes no milloren. Per això es descarta.

### D2. Ronda de millora de respostes amb `llama3.2:1b`

5 comentaris (queixa, elogi, pregunta de dates, queixa forta i pregunta de preu), 2 tirades per cas = 10
respostes per configuració. Les configuracions són **acumulatives**. Mètriques automàtiques:
*inventa* = xifres, mesos o € que no surten al comentari; *salutació* = comença amb «Estimados»,
«El equipo…», etc.; *tallada* = el model ha escrit més de 200 caràcters i el plugin ha hagut de tallar.

| Config. | Canvi | Inventa | Salutació | Tallada | Temps mitjà | Decisió |
| --- | --- | --- | --- | --- | --- | --- |
| R0 | Base: temperatura 0.2, 160 tokens, prompt de D1 | 1/10 | 3/10 | 7/10 | 7,7 s | |
| R1 | Temperatura 0.1 | 1/10 («1.500 $» de preu) | 4/10 | 7/10 | 7,4 s | **S'aplica** (vegeu l'anàlisi, a sota) |
| R2 | + 80 tokens de sortida | 1/10 | 3/10 | 7/10 | 7,2 s | **S'aplica** |
| R3 | + prompt reforçat: «no inventes fechas, plazos, precios ni cifras», «habla solo de lo que cuenta», «sin Estimados» | **3/10** («31 de marzo de 2027») | 3/10 | 6/10 | 7,0 s | Es descarta: inventa més |
| R4 | Prompt amb 3 respostes d'exemple, 60 tokens | 1/10 («en el plazo de 7 días») | 0/10 | 3/10 | 4,8 s | Es descarta: **copia literalment** un exemple («la rodilla vaya mejor») en 2 de 5 casos |
| R5 | Prompt amb l'estructura de la resposta, sense frases copiables, 60 tokens | 2/10 | 0/10 | 8/10 | 9,3 s | Es descarta: inventa i talla més |

Anàlisi (mateixes 7 frases de D1) amb `llama3.2:1b`: temperatura 0.2 → **4/7**; temperatura 0.1 → **5/7**.

Conclusió: amb un model d'1B, afegir normes al prompt no redueix les invencions (R3 en fa més). Els
exemples sí que treuen les salutacions, però el model els copia. Es manté el prompt de D1 i
s'apliquen `llama3.2:1b`, temperatura 0.1 i 80 tokens.

### D3. Flux real amb la configuració final

`llama3.2:1b`, temperatura 0.1, 80 tokens de resposta, prompts per defecte, mode En segon pla. Els
4 comentaris es van enviar pel formulari amb 16 s entre cadascun per l'anti-flood de WordPress.

| Comentari (resum) | Esperat | Etiqueta | Anàlisi | Resposta | Resposta publicada |
| --- | --- | --- | --- | --- | --- |
| Habitació amb humitat, sense calefacció, «muy decepcionada» | malestar | malestar | 1 342 ms | 6 026 ms | «Estamos profundamente decepcionados percatados de la situación que ha sido descrita. Queremos agradecer a nuestro deportista por compartir con nosotros su experiencia.» |
| «Increíble experiencia… ¡Volveré seguro!» | alegria | alegria | 1 399 ms | 8 784 ms | «Estimados deportistas, Me alegra saber que hemos tenido la oportunidad de trabajar contigo y ver el progreso que has logrado en solo un mes.» |
| «¿Hasta qué fecha está abierta la inscripción…?» | neutralitat | neutralitat | 2 360 ms | 4 875 ms | «Estamos a la espera de la inscripción para el programa de altitud de 2027.» |
| «Es una vergüenza… Exijo una solución YA» | enuig | malestar | 2 985 ms | 14 914 ms | «Estimados deportistas, Esperamos que se sientan bien. Queremos agradecer su confianza en nosotros y su deseo de resolver este asunto. Estamos dispuestos a escuchar y a ofrecer una solución.» |

Resultat: 4/4 en estat `respondido`, 3/4 etiquetes correctes (la queixa forta surt `malestar`, que
també és una etiqueta d'alerta), cap data ni xifra inventada, totes les respostes ≤ 200 caràcters i
amb UTF-8 vàlid. **Limitació que es manté:** les respostes són correctes però genèriques, i 2 de 4
comencen amb «Estimados deportistas». Per a la demo, reviseu-les abans de gravar; si cal més qualitat,
s'ha de provar un model més gran (bloc C, p. ex. `gemma2:2b`).
