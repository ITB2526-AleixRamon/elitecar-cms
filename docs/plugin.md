# Plugin `elitecar-sentiment` · Documentació

## 1. Descripció funcional

Quan un usuari publica un **comentari** al portal públic d'Elite CAR (blog tècnic o fitxes de programes), el plugin:

1. **Captura** el text i el desa a una taula pròpia (màxim 500 caràcters).
2. **Analitza el sentiment** amb un model de llenguatge local (Ollama) i desa l'etiqueta (`alegria`, `malestar`, `neutralitat`, `enuig`, `sorpresa` o les que es configurin).
3. **Genera una resposta** de 200 caràcters com a màxim, adaptada al sentiment, i la desa.
4. **Publica la resposta** com a comentari fill del comentari original, visible al frontal amb l'etiqueta "Resposta automàtica · sentiment detectat: …".

Tot es configura des de l'administració (menú **Sentiment IA**), sense tocar codi.

### Per què els comentaris (justificació de l'element triat)

- **Encaix amb el negoci.** El portal públic d'Elite CAR rep preguntes i valoracions de clubs, federacions i esportistes sobre programes i estades. La resposta ràpida i el seguiment del to (queixes, dubtes, satisfacció) afecten directament la reputació d'una marca premium.
- **Publicació natural.** En WordPress, la resposta a un comentari és un comentari fill: es mostra sota l'original amb el tema que hi hagi, sense plantilles noves.
- **Privacitat.** No s'analitzen missatges de l'àrea privada d'atletes. Aquells textos poden contenir dades de salut (art. 9 RGPD) i analitzar-los automàticament exigiria una avaluació d'impacte específica. Els comentaris públics ja són públics per definició, i el model s'executa en servidors propis.
- **Valor analític.** La taula de registres permet saber quants comentaris negatius rep cada programa i actuar abans que el problema creixi.

## 2. Arquitectura

```
plugin/elitecar-sentiment/
├── elitecar-sentiment.php          Punt d'entrada: constants, càrrega de classes, hooks
├── includes/
│   ├── class-ecs-settings.php      Lectura de paràmetres, valors per defecte i validació (Tasca 2)
│   ├── class-ecs-capture.php       Hook comment_post: captura i límit de 500 (Tasca 1)
│   ├── class-ecs-db.php            Taula pròpia: creació, inserció, consultes (Tasques 1, 3, 4)
│   ├── class-ecs-ollama-client.php Petició HTTP a /api/generate i prova de connexió (Tasques 3, 4)
│   ├── class-ecs-processor.php     Orquestra: sentiment → resposta → publicació (Tasques 3, 4)
│   ├── class-ecs-text.php          Funcions pures: retall UTF-8, normalització d'etiqueta, neteja
│   └── class-ecs-frontend.php      Etiqueta visual, límit al formulari i estils
├── admin/class-ecs-admin.php       Panell de configuració, registres, columna a Comentaris
├── assets/frontend.css
└── uninstall.php                   Esborra taula i opcions només en desinstal·lar
```

### Flux d'una petició

```mermaid
sequenceDiagram
    participant U as Usuari
    participant WP as WordPress (plugin)
    participant DB as MariaDB
    participant O as Ollama
    U->>WP: Envia comentari
    WP->>DB: wp_new_comment() desa el comentari
    WP->>WP: hook comment_post → ECS_Capture
    WP->>DB: INSERT text (≤ 500) estat=pending
    WP->>O: POST /api/generate (prompt sentiment + format JSON amb enum)
    O-->>WP: {"sentiment":"malestar"}
    WP->>DB: UPDATE sentiment, estat=analysed
    WP->>O: POST /api/generate (prompt resposta)
    O-->>WP: text
    WP->>WP: neteja + límit 200
    WP->>DB: wp_insert_comment() resposta (fill) + UPDATE estat=replied
    WP-->>U: Redirecció a l'entrada amb la resposta visible
```

### Taula `{prefix}elitecar_sentiment`

| Columna | Tipus | Per a què serveix |
| --- | --- | --- |
| `id` | bigint PK | Identificador del registre |
| `comment_id` | bigint, **UNIQUE** | Comentari original. L'índex únic impedeix capturar-lo dues vegades |
| `post_id` | bigint, índex | Entrada on s'ha comentat (estadístiques per programa) |
| `text_captured` | varchar(500) | Text desat, ja retallat a 500 caràcters reals |
| `original_length`, `truncated` | int, bool | Longitud original i si s'ha retallat |
| `sentiment` | varchar(30), índex | Etiqueta final (sempre una de la llista) |
| `sentiment_raw` | varchar(255) | Sortida literal del model, per auditar |
| `sentiment_fallback` | bool | Si s'ha hagut d'aplicar l'etiqueta de reserva |
| `reply_text`, `reply_comment_id` | varchar, bigint | Resposta generada i comentari on s'ha publicat |
| `status` | varchar(20), índex | `pending` · `analysed` · `replied` · `skipped` · `error` |
| `error_message`, `attempts` | varchar, int | Motiu de l'última fallada i nombre d'intents |
| `model`, `sentiment_ms`, `reply_ms` | | Model usat i latència de cada crida |
| `node` | varchar(64) | Servidor CMS que ha processat el comentari (proves d'HA) |
| `created_at`, `updated_at` | datetime (UTC), índex | Traçabilitat |

No es desen ni el correu ni la IP de l'autor: el plugin només guarda el que necessita (minimització de dades, art. 5 RGPD).

## 3. Funcions clau (per a l'annex de codi)

| Funció | Fitxer | Què fa |
| --- | --- | --- |
| `ECS_Settings::all()` / `get()` / `sentiments()` | `class-ecs-settings.php` | Llegeix l'opció `ecs_settings` de `wp_options`, la combina amb els valors per defecte i la guarda en memòria durant la petició |
| `ECS_Settings::sanitize()` | `class-ecs-settings.php` | Valida cada camp del panell; si un és invàlid, manté l'anterior i mostra l'error |
| `ECS_Capture::on_comment_post()` | `class-ecs-capture.php` | Hook `comment_post`: descarta brossa, pingbacks, notes i les nostres respostes; retalla a 500 i desa |
| `ECS_Text::truncate()` | `class-ecs-text.php` | Retall per caràcters (`mb_substr`), no per bytes, per no trencar accents ni emojis |
| `ECS_Ollama_Client::generate()` | `class-ecs-ollama-client.php` | Construeix el JSON (`model`, `prompt`, `stream:false`, `think:false`, `format`, `num_predict`) i el POST; tracta errors de xarxa, HTTP no-200 i JSON sense `response` |
| `ECS_Text::normalize_label()` | `class-ecs-text.php` | Converteix la sortida del model en una etiqueta vàlida: JSON → coincidència exacta → paraula dins del text → reserva |
| `ECS_Processor::process()` | `class-ecs-processor.php` | Executa els passos i deixa l'estat a la taula després de cadascun |
| `ECS_Text::clean_reply()` | `class-ecs-text.php` | Treu `<think>`, prefixos, cometes i emojis; talla a 200 en una frase o paraula completa |
| `ECS_Processor::publish()` | `class-ecs-processor.php` | `wp_insert_comment()` com a fill; hereta l'estat de moderació de l'original |

## 4. Decisions tècniques i casos límit

| Situació | Com es resol |
| --- | --- |
| Text de més de 500 caràcters | El formulari no en deixa escriure més (`maxlength` + comptador). Si arriba per API, es retalla a 500 caràcters reals i es marca `truncated` |
| Text buit o molt curt ("ok") | Es desa amb estat `skipped` i no s'envia al model |
| El model afegeix text ("L'etiqueta és: Malestar.") | Sortida estructurada amb `enum` (el model només pot triar de la llista) i, a més, normalització en PHP |
| El model inventa una etiqueta | S'aplica l'etiqueta de reserva i es marca `sentiment_fallback` |
| Models amb raonament (qwen3) | `think:false` a la petició i eliminació de `<think>…</think>` per si de cas |
| Resposta de més de 200 caràcters | `num_predict` limita la generació; després es talla en una frase o paraula completa |
| Emojis a la resposta | S'eliminen (l'enunciat els prohibeix) |
| Ollama caigut, lent o amb error HTTP | Timeout configurable; estat `error` amb el motiu; botó **Reprocessar**. Opcionalment es publica un missatge de cortesia |
| Comentari pendent de moderació | La resposta també queda pendent i s'aprova sola quan s'aprova l'original |
| Comentari marcat com a brossa | La resposta automàtica va a la paperera |
| Bucle infinit (la resposta es torna a analitzar) | `wp_insert_comment()` no dispara `comment_post`; a més es comprova `comment_agent` i la meta `_ecs_auto_reply` |
| Mateix comentari capturat dues vegades | Índex `UNIQUE(comment_id)` + `INSERT IGNORE` |
| Dos nodes CMS (HA) | Configuració i registres a la BBDD compartida; la columna `node` mostra qui ha processat cada comentari |

**Processament síncron.** L'anàlisi es fa dins la mateixa petició de l'usuari. L'avantatge és que, en recarregar la pàgina, la resposta ja hi és, i no depèn de WP-Cron (que en multi-node i darrere d'un proxy és poc fiable). El cost és que l'usuari espera dues crides al model. Per això es fixen timeouts amplis al proxy (180 s) i a PHP. Una evolució natural seria una cua de treballs amb un cron de sistema.

### Seguretat

- Panell i accions només per a `manage_options`. Nonces a tots els formularis i `check_admin_referer` a les accions.
- Sanejament de totes les entrades (`esc_url_raw` només http/https, expressió regular per al model, rang per als números, marcadors obligatoris als prompts). Escapament de tota la sortida.
- Consultes SQL amb `$wpdb->prepare()`.
- La URL d'Ollama és interna i no té autenticació: el port no es publica a Internet (vegeu l'arquitectura).

## 5. Guia d'instal·lació i ús

**Amb la imatge Docker (recomanat).** El plugin ja ve instal·lat i l'entrypoint l'activa amb WP-CLI en arrencar. Vegeu `docker/test`.

**Manual en un WordPress existent.**

1. Copiar `plugin/elitecar-sentiment` a `wp-content/plugins/`.
2. Activar-lo a **Plugins** o amb `wp plugin activate elitecar-sentiment`. Es crea la taula.
3. Anar a **Sentiment IA → Configuració** i revisar `api_url` i el model.
4. Prémer **Provar connexió amb Ollama**: ha de dir "Model disponible".

**Ús.**

- **Configuració.** Llista de sentiments, URL, model, temps màxim, temperatura, prompts, autor de la resposta i comportament si falla la IA. La pestanya **Ajuda** (a dalt a la dreta) explica el flux, la tria del model i els errors.
- **Registres.** Últims 50 comentaris amb text, etiqueta (i sortida literal del model), resposta, estat, latència i node. Filtres per estat i botó **Reprocessar** per als errors.
- **Comentaris.** Nova columna "Sentiment" a la llista de comentaris del WordPress.

## 6. Proves fetes durant el desenvolupament

- `php tests/run-unit-tests.php`: 25 casos (multibyte, 500/200, etiquetes brutes, `<think>`, emojis). Tots correctes.
- Integració amb un **simulador d'Ollama** (`tests/mock-ollama`, només per a proves automàtiques): flux complet, `think`, resposta llarga, etiqueta inventada, HTTP 500, timeout, missatge de cortesia, reprocés sense duplicar, moderació i brossa.

> Les proves amb el **model real** i les captures per a la memòria s'han de fer a l'entorn de test d'ISARD seguint `docs/proves-test.md`.
