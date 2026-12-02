# Plugin `elitecar-sentiment` · Documentació

**Elite CAR - Analizador de Sentimientos IA**, versió 1.1.0. Codi: `plugin/elitecar-sentiment/`.

## 1. Descripció funcional

Quan un esportista, entrenador o federació publica un **comentari** al portal d'Elite CAR:

| Pas | Tasca | Què passa | On queda |
| --- | --- | --- | --- |
| 1 | Tasca 1 | Es desa el text net (sense HTML, màxim 500 caràcters) | Taula `wp_elitecar_sentiments`, estat `pendiente` |
| 2 | Tasca 3 | Ollama li assigna **una** etiqueta de la llista configurada | Columna `sentimiento`, estat `analizado` |
| 3 | Tasca 4 | Ollama escriu una resposta de ≤ 200 caràcters amb el to d'aquella etiqueta | Columna `respuesta_ia` |
| 4 | Tasca 4 | La resposta es publica com a comentari fill, visible al frontal | `wp_comments` (tipus `elitecar_ia_reply`), estat `respondido` |

Tot es configura a **Sentiment IA → Configuració** (Tasca 2), sense tocar codi. A **Sentiment IA →
Comentaris analitzats** hi ha cada pas desat, i a l'**Escriptori** el quadre *Pols dels comentaris*
resumeix els últims 30 dies i llista els comentaris que algú de l'equip ha de contactar.

### Per què els comentaris

- **Negoci.** És on clubs i esportistes valoren estades i programes en públic. Una queixa sense resposta en una marca premium es veu i es comparteix.
- **Publicació natural.** En WordPress la resposta a un comentari és un comentari fill: surt sota l'original amb qualsevol tema.
- **Privacitat.** No s'analitzen missatges privats d'atletes, que poden contenir dades de salut (art. 9 RGPD). Els comentaris ja són públics i el model s'executa en servidors propis.
- **Acció.** Les etiquetes es tradueixen en feina: `malestar` i `enuig` apareixen a l'escriptori com a «Per contactar».

## 2. Evolució des de la v1.0.0

La v1.0.0 (Tasca 1) ja funcionava a la MV **CMS-Docker**: creava la taula i desava cada comentari en
estat `pendiente`. La v1.1.0 hi construeix les Tasques 2-4 **sense trencar res**:

- Mateix nom de plugin, carpeta, taula i columnes. Les funcions de la v1.0.0
  (`elitecar_crear_tabla_sentimientos`, `elitecar_capturar_comentario`) es mantenen amb el mateix nom.
- Les columnes noves s'afegeixen amb `dbDelta()` en activar o actualitzar el plugin: les files
  existents es conserven i es completen (`post_id`, `longitud_original`).
- Les files que la v1.0.0 va deixar en `pendiente` es poden analitzar amb el botó
  **Processar pendents** de *Comentaris analitzats*.

## 3. Arquitectura del codi

Un fitxer per tasca de l'enunciat, amb funcions amb prefix `elitecar_` (l'estil de la v1.0.0):

```
elitecar-sentiment.php           Capçalera, constants i connexió amb els hooks (res de lògica)
includes/
  tasca1-captura.php             Taula (creació i migració) + hook comment_post
  tasca2-configuracio.php        Valors per defecte, lectura i validació dels paràmetres
  ollama.php                     Client HTTP de /api/generate i prova de connexió
  tasca3-analisi.php             Prompt d'anàlisi, sortida estructurada i desament de l'etiqueta
  tasca4-resposta.php            Prompt de resposta, límit de 200 i publicació com a comentari
  flux.php                       Ordre 1 → 3 → 4, segon pla i gestió d'errors
  text.php                       Funcions pures (retall UTF-8, etiquetes, neteja): tests sense WordPress
  frontal.php                    Etiqueta «Resposta automàtica», comptador 0/500 i estils
admin/
  ajustos.php                    Pantalla de configuració (Tasca 2) i ajuda contextual
  registres.php                  Llistat de comentaris analitzats, reprocés i pendents
  escriptori.php                 Quadre de l'escriptori i columna a Comentaris
assets/elitecar.css
uninstall.php                    Esborra taula i opcions només en ESBORRAR el plugin
```

### Flux d'un comentari

```mermaid
sequenceDiagram
    participant U as Visitant
    participant N as Nginx
    participant WP as WordPress (PHP-FPM)
    participant DB as MariaDB
    participant O as Ollama
    U->>N: POST wp-comments-post.php (HTTPS)
    N->>WP: FastCGI wordpress:9000
    WP->>DB: wp_new_comment() + Tasca 1: INSERT (pendiente)
    WP-->>U: 302 cap a l'entrada (fastcgi_finish_request)
    Note over WP: El visitant ja té la pàgina; PHP continua
    WP->>O: Tasca 3: /api/generate amb format JSON (enum d'etiquetes)
    O-->>WP: {"sentiment":"malestar"}
    WP->>DB: UPDATE sentimiento (analizado)
    WP->>O: Tasca 4: /api/generate amb el to de "malestar"
    O-->>WP: text
    WP->>DB: wp_insert_comment() + UPDATE respuesta_ia (respondido)
```

### Taula `wp_elitecar_sentiments`

| Columna | Tipus | Origen | Per a què |
| --- | --- | --- | --- |
| `id` | mediumint, PK | v1.0.0 | Identificador |
| `comment_id` | bigint, índex | v1.0.0 | Comentari original |
| `texto_capturado` | varchar(500) | v1.0.0 | Text desat, ja retallat a 500 caràcters reals |
| `sentimiento` | varchar(50), índex | v1.0.0 | `pendiente` fins que s'analitza; després, l'etiqueta |
| `respuesta_ia` | varchar(200) | v1.0.0 | Resposta publicada. El límit de 200 també el posa la BBDD |
| `fecha_creacion` | datetime (UTC), índex | v1.0.0 | Quan es va capturar |
| `post_id` | bigint | 1.1.0 | Entrada comentada (estadístiques per programa) |
| `longitud_original` | int | 1.1.0 | Si és > 500, el text s'ha retallat |
| `estado` | varchar(20), índex | 1.1.0 | `pendiente` · `analizado` · `respondido` · `omitido` · `error` |
| `respuesta_comment_id` | bigint | 1.1.0 | Comentari publicat (per actualitzar-lo en un reprocés, sense duplicar) |
| `modelo`, `salida_modelo`, `reserva` | | 1.1.0 | Model, sortida literal i si s'ha hagut d'usar l'etiqueta de reserva (auditoria) |
| `ms_analisis`, `ms_respuesta` | int | 1.1.0 | Latència de cada crida (justifica la tria del model) |
| `error`, `fecha_actualizacion` | | 1.1.0 | Motiu de l'última fallada i darrer canvi |

Els valors d'`estado` es desen en castellà, com els de la v1.0.0 (`pendiente`), i el panell els mostra en català: `pendiente` → pendent · `analizado` → analitzat · `respondido` → respost · `omitido` → omès · `error` → error. Per això una captura de phpMyAdmin i una del panell diuen el mateix amb paraules diferents.

No es desa ni el correu ni la IP de l'autor: només el que cal (minimització, art. 5 RGPD).

## 4. Decisions tècniques i casos límit

| Situació | Com es resol |
| --- | --- |
| Text de més de 500 caràcters | El formulari no en deixa escriure més (`maxlength` + comptador). Si arriba per l'API REST, es retalla a 500 **caràcters** (`mb_substr`, no bytes) i `longitud_original` ho registra |
| Text massa curt ("ok") | Es desa amb estat `omitido`; no es gasta CPU en el model |
| El model afegeix text ("L'etiqueta és: Malestar.") | Sortida estructurada amb `enum` i, a més, normalització en PHP |
| El model s'inventa una etiqueta | S'aplica l'etiqueta de reserva i es marca `reserva = 1` |
| Models amb raonament (qwen3) | `think:false` a la petició i eliminació de `<think>…</think>` |
| Resposta de més de 200 caràcters | `num_predict` limita la generació; després es talla en una frase o paraula completa |
| Emojis a la resposta | S'eliminen (l'enunciat els prohibeix) |
| Ollama aturat o lent | Temps màxim configurable, estat `error` amb el motiu i botó **Reprocessar**. Opcionalment, missatge de cortesia que el reprocés substitueix per la resposta real |
| La resposta es torna a analitzar (bucle) | Tipus `elitecar_ia_reply` ignorat a la Tasca 1 i `wp_insert_comment()`, que no dispara `comment_post` |
| Comentari pendent de moderació o brossa | La resposta hereta l'estat; si l'original va a brossa, la resposta va a la paperera |
| El model triga més de 60 s | En segon pla no afecta el visitant. Per al botó Reprocessar, `fastcgi_read_timeout 180s` a Nginx |

**Per què en segon pla i no amb WP-Cron.** Amb PHP-FPM, `fastcgi_finish_request()` respon al
navegador i deixa PHP treballant. WP-Cron només s'executa quan algú visita la web, i amb un
model en CPU una crida síncrona pot passar dels 60 s de Nginx (504). El mode **Al moment** es
manté per a la demo: la resposta ja hi és en recarregar.

**Per què només el to que toca al prompt.** L'exemple de l'enunciat posa els tons de tots els
sentiments al prompt. Un model d'1B segueix molt millor una sola instrucció («To: empàtic i
resolutiu…») que una llista de condicions, així que el plugin hi injecta només el del sentiment detectat.

### Seguretat

- Pantalles i accions només per a `manage_options`; nonce a tots els formularis.
- Validació de cada paràmetre: si un valor no és vàlid, es manté l'anterior i es mostra l'error.
- `$wpdb->insert/update/prepare` a totes les consultes; sortida escapada (`esc_html`, `esc_attr`).
- Ollama no té autenticació: el port 11434 no es publica i només s'hi arriba per la xarxa interna de Docker.

## 5. Personalització (feu-lo vostre)

Tot el que defineix el «caràcter» del plugin es canvia des del panell. Abans de presentar-lo,
reviseu aquests punts i adapteu-los al vostre criteri en lloc de deixar els valors tal com venen:

| Què | On | Exemple de canvi |
| --- | --- | --- |
| Etiquetes i el seu significat | Configuració → *Llista de sentiments* (`etiqueta: què vol dir`) | Afegir `preocupació: dubtes sobre lesions o adaptació a l'altitud` |
| Quines etiquetes generen feina | *Requereixen seguiment* | Afegir-hi `sorpresa` si voleu revisar-les totes |
| To de cada resposta | *To de la resposta per sentiment* | Més formal per a federacions, més proper per a esportistes |
| Veu de la marca | *Prompt de resposta* (primer paràgraf) i *Autor de la resposta* | «Equip de rendiment d'Elite CAR» |
| Context del client | *Prompt d'anàlisi* (primer paràgraf) | Esports o serveis concrets del vostre cas |
| Model | *Model* | Triat amb `tests/comparar-models.php` (vegeu proves) |
| Colors del frontal i del panell | `assets/elitecar.css` (variables `--elitecar-*`) | Colors corporatius de la memòria de la Part 1 |
| Missatge si cau la IA | *Missatge de cortesia* | Amb el canal real d'atenció |

Cada canvi de prompt o etiquetes s'ha de comprovar amb la comparativa de models: un prompt més
«bonic» no sempre classifica millor.

## 6. Instal·lació i ús

**Amb la imatge Docker (recomanat).** El plugin ja hi és i l'entrypoint l'activa amb WP-CLI. Vegeu `cms/`.

**En un WordPress existent.** Copiar `plugin/elitecar-sentiment` a `wp-content/plugins/`, activar-lo
(es crea o es migra la taula), anar a **Sentiment IA → Configuració** i prémer **Provar connexió amb Ollama**.

## 7. Proves fetes en desenvolupament

- `php tests/run-unit-tests.php`: 32 casos de text (multibyte, 500/200, etiquetes brutes, `<think>`, emojis, «¡» i «¿» inicials, llista amb descripcions).
- Stack complet de `cms/` aixecat amb Docker i el **simulador d'Ollama** (`tests/compose.mock-ollama.yml`):
  captura, anàlisi, resposta al frontal (tema Twenty Twenty-Five), retall d'un text de 821 caràcters a 500,
  `omitido`, mode en segon pla (el visitant rep la pàgina en 0,03 s amb un model que tarda 12 s) i síncron,
  Ollama aturat → `error` + cortesia → reprocés sense duplicar, migració d'una taula v1.0.0 amb una fila
  `pendiente`, validació d'un prompt sense `{text_usuari}`.

Les proves amb el **model real** (encert, temps i to de les respostes) són a
[`docs/proves-test.md`](proves-test.md), bloc D.
