# Annex B · Codi font comentat (funcions clau)

El codi complet és a `plugin/elitecar-sentiment/` (versió 1.1.0). Aquí hi ha les tres funcions que
demana l'enunciat, copiades del codi real, amb l'explicació de què fan i per què. Cada fitxer
d'`includes/` correspon a una tasca, de manera que es pot seguir amb l'enunciat al costat.

> Per a la memòria: expliqueu-ho amb les vostres paraules. Aquest annex és la base tècnica, no un text per copiar.

## B.1 Lectura dels paràmetres de configuració

Fitxer `includes/tasca2-configuracio.php`. Tota la configuració és una sola opció de WordPress
(`elitecar_ajustos`, taula `wp_options`) que el panell desa amb la Settings API.

- `elitecar_ajustos()` la llegeix **una vegada per petició** (variable `static`) i la combina amb
  els valors per defecte amb `array_merge`: si una versió nova afegeix un paràmetre, ja té valor.
- `elitecar_ajust()` en retorna un; `elitecar_sentiments()` converteix el text del panell
  (`alegria: significat`, una per línia, o el format `['alegria', 'malestar']`) en la llista d'etiquetes.
- L'URL de l'API i el model es poden injectar per variable d'entorn (`ECS_API_URL`, `ECS_MODEL`) als valors per defecte: la imatge Docker arrenca ja apuntant a `http://ollama:11434`.

```php
/**
 * FUNCIÓ DE LECTURA DE PARÀMETRES (annex de codi).
 *
 * Barreja el que hi ha desat amb els valors per defecte: si una versió nova del
 * plugin afegeix un paràmetre, ja té valor encara que ningú hagi tornat a desar.
 * El resultat es guarda en una variable estàtica: una sola lectura per petició.
 *
 * @param bool $refrescar true després de desar, per no fer servir la còpia antiga
 * @return array<string,mixed>
 */
function elitecar_ajustos( bool $refrescar = false ): array {
	static $cache = null;
	if ( null === $cache || $refrescar ) {
		$desat = get_option( ELITECAR_OPCIO, array() );
		$cache = array_merge( elitecar_ajustos_per_defecte(), is_array( $desat ) ? $desat : array() );
	}
	return $cache;
}

/** @return mixed Un sol paràmetre. */
function elitecar_ajust( string $clau ) {
	$tots = elitecar_ajustos();
	return $tots[ $clau ] ?? null;
}

/** @return string[] Etiquetes de sentiment, netes. */
function elitecar_sentiments(): array {
	return elitecar_text_llista( (string) elitecar_ajust( 'sentiments' ) );
}
```

La validació (`elitecar_validar_ajustos()`) és el callback de `register_setting`: si un camp no és
vàlid (un prompt sense `{text_usuari}`, una URL que no és http/https, menys de 2 etiquetes…),
manté el valor anterior i mostra un avís. Així mai es desa una configuració que deixi el plugin sense funcionar.

## B.2 Captura del text (hook `comment_post`)

Fitxer `includes/tasca1-captura.php`. És la funció de la v1.0.0, amb el mateix nom i ampliada.
WordPress dispara `comment_post` des de `wp_new_comment()` just després de desar un comentari
(formulari públic, API REST o escriptori) i li passa l'ID, l'estat d'aprovació i les dades.

1. Descarta la brossa, els pingbacks i, sobretot, les respostes del propi plugin (tipus `elitecar_ia_reply`): sense aquest filtre es respondria a si mateix en bucle.
2. Evita duplicats si el hook es dispara dues vegades.
3. Treu l'HTML, normalitza els espais i retalla a **500 caràcters reals** (`mb_substr` amb UTF-8: un accent o un emoji no es parteix).
4. Desa la fila amb `$wpdb->insert()` indicant el format de cada camp (`%d`, `%s`), que escapa els valors.
5. Passa el relleu a les Tasques 3 i 4 (`elitecar_programar_processament`).

```php
/**
 * Hook comment_post: WordPress el dispara des de wp_new_comment() just després de
 * desar un comentari nou (formulari públic, API REST o resposta des de l'escriptori).
 *
 * @param int        $comment_ID       ID del comentari acabat de desar
 * @param int|string $comment_approved 1, 0, 'spam' o 'trash'
 * @param array      $commentdata      dades del comentari
 */
function elitecar_capturar_comentario( $comment_ID, $comment_approved, $commentdata = array() ): void {
	if ( ! elitecar_ajust( 'activat' ) ) {
		return;
	}
	// La brossa no s'analitza ni es respon.
	if ( in_array( $comment_approved, array( 'spam', 'trash' ), true ) ) {
		return;
	}

	// Només comentaris escrits per persones: fora pingbacks, trackbacks, les notes
	// de l'editor de blocs i, sobretot, les respostes de la Tasca 4. Si capturéssim
	// la nostra pròpia resposta, el plugin es respondria a si mateix en bucle.
	$tipus = (string) ( $commentdata['comment_type'] ?? '' );
	if ( ELITECAR_TIPUS_RESPOSTA === $tipus || ! in_array( $tipus, array( '', 'comment' ), true ) ) {
		return;
	}

	global $wpdb;
	$comment_ID = (int) $comment_ID;

	// Si el hook es dispara dues vegades per al mateix comentari, no el dupliquem.
	$ja_hi_es = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . elitecar_taula() . ' WHERE comment_id = %d', $comment_ID ) );
	if ( $ja_hi_es ) {
		return;
	}

	// Text net: sense HTML ni espais repetits. Retallat a 500 caràcters REALS.
	$brut                    = wp_strip_all_tags( (string) ( $commentdata['comment_content'] ?? '' ) );
	$longitud                = mb_strlen( elitecar_text_espais( $brut ), 'UTF-8' );
	list( $text_500 )        = elitecar_text_retallar( $brut, ELITECAR_MAX_TEXT ); // si longitud > 500, s'ha retallat
	if ( '' === $text_500 ) {
		return;
	}

	// Inserció amb el format de cada camp (%d, %s): $wpdb->insert escapa els valors.
	$wpdb->insert(
		elitecar_taula(),
		array(
			'comment_id'        => $comment_ID,
			'post_id'           => (int) ( $commentdata['comment_post_ID'] ?? 0 ),
			'texto_capturado'   => $text_500,
			'longitud_original' => $longitud,
			'sentimiento'       => 'pendiente',
			'respuesta_ia'      => '',
			'estado'            => ELITECAR_ESTAT_PENDENT,
			'modelo'            => (string) elitecar_ajust( 'model' ),
			'fecha_creacion'    => current_time( 'mysql', true ), // UTC, com el DEFAULT de MariaDB
		),
		array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
	);

	$fila_id = (int) $wpdb->insert_id;
	if ( $fila_id ) {
		// Passem el relleu a les Tasques 3 i 4 (al moment o en segon pla, vegeu flux.php).
		elitecar_programar_processament( $fila_id );
	}
}
```

## B.3 Enviament a l'API d'IA i extracció del resultat

Fitxers `includes/ollama.php` (petició HTTP) i `includes/tasca3-analisi.php` (anàlisi).

**Petició.** `elitecar_ollama_generar()` construeix el JSON per a `POST /api/generate`:
`stream:false` (una sola resposta), `think:false` (qwen3 no escriu el seu raonament),
`options.num_predict` (límit de tokens) i, a l'anàlisi, `format` amb un JSON Schema.
`elitecar_ollama_post()` fa la crida amb `wp_remote_post()` i converteix qualsevol fallada
(Ollama aturat, temps esgotat, HTTP 404 per un model no descarregat, JSON sense `response`) en
un resultat amb `ok = false` i el motiu, que acaba a la columna `error`.

```php
/**
 * FUNCIÓ D'ENVIAMENT A L'API D'IA (annex de codi).
 *
 * Camps del cos JSON que s'envia a /api/generate:
 *  - model, prompt      el que s'ha configurat a la Tasca 2;
 *  - stream=false       volem tota la resposta en un sol JSON, no a trossos;
 *  - think=false        els models amb "raonament" (qwen3) no escriuen <think>;
 *  - format             JSON Schema opcional: Ollama obliga el model a respondre
 *                       amb aquesta forma (p. ex. un enum amb les etiquetes);
 *  - options.num_predict límit de tokens de sortida: talla respostes sense fi.
 *
 * @param array<string,mixed>      $ajustos     configuració (Tasca 2)
 * @param array<string,mixed>|null $format      JSON Schema o null per a text lliure
 * @return array{ok:bool,text:string,error:string,ms:int}
 */
function elitecar_ollama_generar( array $ajustos, string $prompt, ?array $format = null, int $max_tokens = 120 ): array {
	$cos = array(
		'model'   => (string) $ajustos['model'],
		'prompt'  => $prompt,
		'stream'  => false,
		'think'   => false,
		'options' => array(
			'temperature' => (float) $ajustos['temperature'],
			'num_predict' => $max_tokens,
		),
	);
	if ( null !== $format ) {
		$cos['format'] = $format;
	}

	$resultat = elitecar_ollama_post( (string) $ajustos['api_url'], $cos, (int) $ajustos['timeout'] );

	// Alguns models no accepten el camp "think" i Ollama ho diu a l'error: reintent net, un sol cop.
	if ( ! $resultat['ok'] && false !== stripos( $resultat['error'], 'think' ) ) {
		unset( $cos['think'] );
		$resultat = elitecar_ollama_post( (string) $ajustos['api_url'], $cos, (int) $ajustos['timeout'] );
	}
	return $resultat;
}

/**
 * Fa el POST i tradueix totes les maneres de fallar a un sol format de resposta.
 *
 * @param array<string,mixed> $cos
 * @return array{ok:bool,text:string,error:string,ms:int}
 */
function elitecar_ollama_post( string $url, array $cos, int $timeout ): array {
	$inici    = microtime( true );
	$resposta = wp_remote_post(
		$url,
		array(
			'timeout' => $timeout,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $cos ),
		)
	);
	$ms = (int) round( ( microtime( true ) - $inici ) * 1000 );

	if ( is_wp_error( $resposta ) ) {
		// Ollama aturat, nom de servei incorrecte, temps esgotat...
		return array( 'ok' => false, 'text' => '', 'error' => 'Connexió: ' . $resposta->get_error_message(), 'ms' => $ms );
	}

	$codi  = (int) wp_remote_retrieve_response_code( $resposta );
	$dades = json_decode( (string) wp_remote_retrieve_body( $resposta ), true );

	if ( 200 !== $codi ) {
		// P. ex. 404 "model not found" si el model no s'ha descarregat amb ollama pull.
		$detall = is_array( $dades ) && isset( $dades['error'] ) ? (string) $dades['error'] : 'sense detall';
		return array( 'ok' => false, 'text' => '', 'error' => "HTTP {$codi}: {$detall}", 'ms' => $ms );
	}
	if ( ! is_array( $dades ) || ! isset( $dades['response'] ) || ! is_string( $dades['response'] ) ) {
		return array( 'ok' => false, 'text' => '', 'error' => 'Resposta d\'Ollama sense el camp "response"', 'ms' => $ms );
	}
	return array( 'ok' => true, 'text' => $dades['response'], 'error' => '', 'ms' => $ms );
}
```

**Anàlisi i extracció de l'etiqueta.** `elitecar_analitzar_sentiment()` omple el prompt amb la llista,
el significat de cada etiqueta i el text, i demana a Ollama una sortida estructurada: el JSON Schema
amb `enum` fa que el model **només** pugui respondre una etiqueta de la llista. Per si la sortida
estructurada està desactivada o el model no la respecta, `elitecar_text_etiqueta()` (a `text.php`)
normalitza la resposta (JSON → coincidència exacta sense accents → paraula sencera → etiqueta de reserva).
L'etiqueta es desa a la mateixa fila (`sentimiento`) juntament amb la sortida literal del model.

```php
/**
 * Analitza una fila i en desa el sentiment.
 *
 * Doble xarxa de seguretat perquè l'etiqueta sigui SEMPRE una de la llista:
 *  1) sortida estructurada: un JSON Schema amb "enum" obliga el model a triar
 *     una etiqueta (Ollama no el deixa escriure res més);
 *  2) normalització en PHP (elitecar_text_etiqueta), per si la sortida
 *     estructurada està desactivada o el model no la respecta.
 *
 * @param array<string,mixed> $fila
 * @param array<string,mixed> $ajustos
 * @return string|WP_Error etiqueta desada o error
 */
function elitecar_analitzar_sentiment( array $fila, array $ajustos ) {
	$etiquetes = elitecar_sentiments();
	$guia      = elitecar_text_guia( (string) $ajustos['sentiments'] );

	// Una línia "- etiqueta: significat" per a cada etiqueta que tingui descripció.
	$linies = array();
	foreach ( $guia as $label => $desc ) {
		$linies[] = '- ' . $label . ( '' !== $desc ? ': ' . $desc : '' );
	}

	$prompt = elitecar_text_plantilla(
		(string) $ajustos['prompt_sentiment'],
		array(
			'llista_sentiments' => implode( ', ', $etiquetes ),
			'guia_sentiments'   => implode( "\n", $linies ),
			'reserva'           => (string) $ajustos['reserva'],
			'text_usuari'       => (string) $fila['texto_capturado'],
		)
	);

	$format = ! empty( $ajustos['structured_output'] ) ? array(
		'type'       => 'object',
		'properties' => array( 'sentiment' => array( 'type' => 'string', 'enum' => $etiquetes ) ),
		'required'   => array( 'sentiment' ),
	) : null;

	// 40 tokens sobren per a una etiqueta; si el model s'enrotlla, es talla abans.
	$r = elitecar_ollama_generar( $ajustos, $prompt, $format, 40 );
	if ( ! $r['ok'] ) {
		elitecar_actualitzar_fila( (int) $fila['id'], array( 'ms_analisis' => $r['ms'] ) );
		return new WP_Error( 'elitecar_analisi', 'Anàlisi · ' . $r['error'] );
	}

	list( $sentiment, $reserva ) = elitecar_text_etiqueta( $r['text'], $etiquetes, (string) $ajustos['reserva'] );

	// Persistència de la Tasca 3: l'etiqueta va a la columna 'sentimiento' de la mateixa fila.
	elitecar_actualitzar_fila(
		(int) $fila['id'],
		array(
			'sentimiento'   => $sentiment,
			'salida_modelo' => mb_substr( $r['text'], 0, 255, 'UTF-8' ), // literal, per auditar
			'reserva'       => $reserva ? 1 : 0,
			'ms_analisis'   => $r['ms'],
			'modelo'        => (string) $ajustos['model'],
			'estado'        => ELITECAR_ESTAT_ANALITZAT,
			'error'         => '',
		)
	);
	return $sentiment;
}
```

**Resposta.** `elitecar_generar_resposta()` (a `tasca4-resposta.php`) fa servir el mateix client
sense `format`, amb el to configurat per a l'etiqueta detectada, i `elitecar_text_resposta()` neteja
el text (fora `<think>`, prefixos i emojis) i el talla a 200 caràcters en una frase o paraula completa.
