# Annex B · Codi font comentat (funcions clau)

El codi complet és al repositori (`plugin/elitecar-sentiment/`). Aquí hi ha les funcions que demana l'enunciat, tal com són a la versió 1.0.0, amb la seva explicació.

## B.1 Lectura dels paràmetres de configuració

`includes/class-ecs-settings.php`. Tota la configuració és una sola opció de WordPress (`ecs_settings`, taula `wp_options`). `all()` la llegeix una vegada per petició, la combina amb els valors per defecte (així un paràmetre nou sempre té valor) i la guarda en memòria. `get()` i `sentiments()` són les funcions que fa servir la resta del plugin. Com que és a la BBDD compartida, els dos nodes d'HA llegeixen sempre la mateixa configuració.

```php
	/**
	 * Funció de lectura de paràmetres (apartat de l'annex de codi).
	 * Barreja el que hi ha desat amb els valors per defecte, de manera que un
	 * paràmetre nou en una versió futura sempre tingui valor.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/** @return mixed */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** @return string[] La llista de sentiments ja neta. */
	public static function sentiments(): array {
		return ECS_Text::parse_list( (string) self::get( 'sentiments' ) );
	}
```

## B.2 Captura del text (hook comment_post)

`includes/class-ecs-capture.php`. WordPress dispara `comment_post` just després de desar un comentari nou enviat per un usuari. Filtrem el que no s'ha d'analitzar (brossa, pingbacks, notes de l'editor i les nostres pròpies respostes, per evitar bucles). Després retallem a 500 caràcters reals i desem el registre. L'índex únic de la taula fa que, si el hook es disparés dues vegades, la segona no faci res.

```php
	/**
	 * Funció de captura de text (apartat de l'annex de codi).
	 *
	 * @param int        $comment_id
	 * @param int|string $approved   1, 0 o 'spam'
	 * @param array      $data       dades del comentari
	 */
	public static function on_comment_post( $comment_id, $approved, $data = array() ): void {
		$comment_id = (int) $comment_id;

		if ( ! ECS_Settings::get( 'enabled' ) ) {
			return;
		}
		// El correu brossa no s'analitza ni es respon.
		if ( 'spam' === $approved || 'trash' === $approved ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}

		// Només comentaris reals: fora pingbacks, trackbacks i les "notes" internes de l'editor de blocs.
		$type = '' === (string) $comment->comment_type ? 'comment' : (string) $comment->comment_type;
		if ( 'comment' !== $type ) {
			return;
		}

		// Protecció anti-bucle: mai processem una resposta generada per nosaltres mateixos.
		if ( ECS_Processor::AGENT === $comment->comment_agent || get_comment_meta( $comment_id, ECS_Processor::REPLY_META, true ) ) {
			return;
		}

		// Límit de 500 caràcters: el text es normalitza i, si cal, es retalla per caràcters (no bytes).
		$raw                       = wp_strip_all_tags( (string) $comment->comment_content );
		$original_length           = mb_strlen( ECS_Text::normalize_whitespace( $raw ), 'UTF-8' );
		list( $text, $truncated )  = ECS_Text::truncate( $raw, ECS_MAX_INPUT_CHARS );

		$row_id = ECS_DB::insert_capture( $comment_id, (int) $comment->comment_post_ID, $text, $original_length, $truncated );
		if ( ! $row_id ) {
			return; // ja s'havia capturat (el hook s'ha disparat dues vegades)
		}

		// Processament síncron: l'usuari veu la resposta en recarregar la pàgina.
		// Ampliem el temps màxim d'execució perquè hi caben dues crides al model.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ECS_Settings::get( 'timeout' ) * 2 + 30 ); // phpcs:ignore
		}
		ECS_Processor::process( $row_id );
	}
```

## B.3 Límit de 500 caràcters sense trencar caràcters

`includes/class-ecs-text.php`. `strlen()` compta bytes: una «à» en són 2 i un emoji 4. Tallar per bytes pot partir un caràcter i desar UTF-8 invàlid. Per això fem servir `mb_strlen` i `mb_substr` amb UTF-8.

```php
	/**
	 * Retalla un text a $max caràcters reals (no bytes).
	 *
	 * strlen() compta bytes: "à" són 2 bytes i un emoji 4. Si tallem per bytes
	 * podem partir un caràcter per la meitat i desar UTF-8 invàlid a la BBDD.
	 * Per això fem servir les funcions mb_* amb UTF-8 explícit.
	 *
	 * @return array{0:string,1:bool} [text retallat, si s'ha retallat]
	 */
	public static function truncate( string $text, int $max ): array {
		$text = self::normalize_whitespace( $text );
		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return array( $text, false );
		}
		return array( mb_substr( $text, 0, $max, 'UTF-8' ), true );
	}
```

## B.4 Petició HTTP a Ollama

`includes/class-ecs-ollama-client.php`. Construïm el cos JSON i el passem amb `wp_remote_post()` (l'API HTTP de WordPress). `stream:false` vol dir que volem la resposta sencera en un sol JSON. `think:false` desactiva el bloc de raonament de qwen3. `format` és un esquema JSON que obliga el model a respondre amb una etiqueta de la llista. `num_predict` limita la longitud de la sortida. Es tracten per separat els errors de xarxa o timeout (`WP_Error`), els codis HTTP diferents de 200 i les respostes sense el camp `response`.

```php
	/**
	 * Envia un prompt i retorna el text generat.
	 *
	 * Paràmetres clau del cos de la petició:
	 *  - stream=false: volem la resposta sencera en un sol JSON, no a trossos.
	 *  - think=false: els models amb "raonament" (qwen3) no escriuen el bloc <think>.
	 *    Si el model no ho admet, Ollama retorna un error i reintentem sense aquest camp.
	 *  - format: un JSON Schema; Ollama obliga el model a respondre amb aquesta
	 *    forma exacta (p. ex. un enum amb les etiquetes permeses).
	 *  - options.num_predict: límit de tokens de sortida; talla respostes infinites.
	 *
	 * @param array<string,mixed>|null $format JSON Schema o null per a text lliure
	 * @return array{ok:bool,text:string,error:string,ms:int}
	 */
	public function generate( string $prompt, ?array $format = null, int $max_tokens = 120 ): array {
		$body = array(
			'model'   => $this->model,
			'prompt'  => $prompt,
			'stream'  => false,
			'think'   => false,
			'options' => array(
				'temperature' => $this->temperature,
				'num_predict' => $max_tokens,
			),
		);
		if ( null !== $format ) {
			$body['format'] = $format;
		}

		$result = $this->post( $body );

		// Alguns models antics no accepten el camp "think": reintent net, una sola vegada.
		if ( ! $result['ok'] && false !== stripos( $result['error'], 'think' ) ) {
			unset( $body['think'] );
			$result = $this->post( $body );
		}
		return $result;
	}

	/** @param array<string,mixed> $body */
	private function post( array $body ): array {
		$start    = microtime( true );
		$response = wp_remote_post(
			$this->api_url,
			array(
				'timeout' => $this->timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			// Ollama apagat, DNS incorrecte, timeout...
			return array( 'ok' => false, 'text' => '', 'error' => 'Connexió: ' . $response->get_error_message(), 'ms' => $ms );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$detail = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : 'sense detall';
			return array( 'ok' => false, 'text' => '', 'error' => "HTTP {$code}: {$detail}", 'ms' => $ms );
		}
		if ( ! is_array( $data ) || ! isset( $data['response'] ) || ! is_string( $data['response'] ) ) {
			return array( 'ok' => false, 'text' => '', 'error' => 'Resposta d\'Ollama sense el camp "response"', 'ms' => $ms );
		}

		return array( 'ok' => true, 'text' => $data['response'], 'error' => '', 'ms' => $ms );
	}
```

## B.5 Anàlisi de sentiment i generació de la resposta

`includes/class-ecs-processor.php`. Substitueix els marcadors del prompt (`{llista_sentiments}`, `{text_usuari}`, `{sentiment}`), fa les dues crides i desa l'estat a la taula després de cada pas. Si Ollama falla a mig procés, el registre queda en `error` amb el motiu i es pot reprocessar sense tornar a capturar res.

```php
	/** Processa un registre de la taula. Retorna l'estat final. */
	public static function process( int $row_id ): string {
		$row = ECS_DB::get( $row_id );
		if ( ! $row ) {
			return ECS_DB::STATUS_ERROR;
		}

		$s      = ECS_Settings::all();
		$text   = (string) $row['text_captured'];
		$labels = ECS_Settings::sentiments();

		// Cas límit: text buit o massa curt ("ok", "?"). No té sentit gastar CPU en el model.
		if ( mb_strlen( $text, 'UTF-8' ) < (int) $s['min_chars'] ) {
			ECS_DB::update( $row_id, array( 'status' => ECS_DB::STATUS_SKIPPED, 'error_message' => 'Text massa curt per analitzar' ) );
			return ECS_DB::STATUS_SKIPPED;
		}

		$client   = new ECS_Ollama_Client( $s );
		$attempts = (int) $row['attempts'] + 1;

		/* ---------- Tasca 3: anàlisi de sentiment ---------- */
		$sentiment = (string) ( $row['sentiment'] ?? '' );
		if ( '' === $sentiment ) {
			$prompt = ECS_Text::render_template(
				(string) $s['prompt_sentiment'],
				array(
					'llista_sentiments' => implode( ', ', $labels ),
					'text_usuari'       => $text,
				)
			);

			// Sortida estructurada: el model només pot escriure {"sentiment": <una de les etiquetes>}.
			$format = ! empty( $s['structured_output'] ) ? array(
				'type'       => 'object',
				'properties' => array( 'sentiment' => array( 'type' => 'string', 'enum' => $labels ) ),
				'required'   => array( 'sentiment' ),
			) : null;

			$res = $client->generate( $prompt, $format, 40 );
			if ( ! $res['ok'] ) {
				return self::fail( $row_id, $row, $attempts, 'Sentiment · ' . $res['error'], $res['ms'], 'sentiment_ms' );
			}

			list( $sentiment, $used_fallback ) = ECS_Text::normalize_label( $res['text'], $labels, (string) $s['fallback'] );

			ECS_DB::update(
				$row_id,
				array(
					'sentiment'          => $sentiment,
					'sentiment_raw'      => mb_substr( $res['text'], 0, 255, 'UTF-8' ),
					'sentiment_fallback' => $used_fallback ? 1 : 0,
					'sentiment_ms'       => $res['ms'],
					'model'              => (string) $s['model'],
					'status'             => ECS_DB::STATUS_ANALYSED,
					'attempts'           => $attempts,
					'error_message'      => null,
				)
			);
		}

		/* ---------- Tasca 4: generació de la resposta ---------- */
		$prompt = ECS_Text::render_template(
			(string) $s['prompt_reply'],
			array(
				'sentiment'   => $sentiment,
				'text_usuari' => $text,
			)
		);

		$res = $client->generate( $prompt, null, 160 );
		if ( ! $res['ok'] ) {
			return self::fail( $row_id, $row, $attempts, 'Resposta · ' . $res['error'], $res['ms'], 'reply_ms' );
		}

		$reply = ECS_Text::clean_reply( $res['text'], ECS_MAX_REPLY_CHARS );
		if ( '' === $reply ) {
			return self::fail( $row_id, $row, $attempts, 'Resposta · el model ha retornat un text buit', $res['ms'], 'reply_ms' );
		}

		$reply_id = self::publish( $row, $reply, $sentiment );

		ECS_DB::update(
			$row_id,
			array(
				'reply_text'       => $reply,
				'reply_comment_id' => $reply_id ?: null,
				'reply_ms'         => $res['ms'],
				'status'           => $reply_id ? ECS_DB::STATUS_REPLIED : ECS_DB::STATUS_ERROR,
				'error_message'    => $reply_id ? null : 'No s\'ha pogut publicar el comentari de resposta',
				'attempts'         => $attempts,
			)
		);

		return $reply_id ? ECS_DB::STATUS_REPLIED : ECS_DB::STATUS_ERROR;
	}
```

## B.6 Extracció de l'etiqueta de sentiment

`includes/class-ecs-text.php`. Converteix qualsevol sortida del model en una etiqueta vàlida, en aquest ordre: JSON `{"sentiment": …}` → coincidència exacta (sense accents ni puntuació) → l'etiqueta apareix com a paraula sencera dins del text → etiqueta de reserva.

```php
	/**
	 * Converteix la sortida del model en UNA etiqueta de la llista configurada.
	 *
	 * Ordre de prioritat:
	 *  1) JSON {"sentiment": "..."} (sortida estructurada d'Ollama);
	 *  2) la resposta és exactament una etiqueta (ignorant accents, cometes i punts);
	 *  3) la resposta conté una etiqueta com a paraula sencera (la que apareix primer);
	 *  4) si no hi ha cap coincidència, l'etiqueta de reserva ($fallback).
	 *
	 * @param string[] $labels
	 * @return array{0:string,1:bool} [etiqueta, si s'ha hagut d'usar la de reserva]
	 */
	public static function normalize_label( string $raw, array $labels, string $fallback ): array {
		$raw = self::strip_think( $raw );

		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) && isset( $decoded['sentiment'] ) && is_string( $decoded['sentiment'] ) ) {
			$raw = $decoded['sentiment'];
		}

		$clean = trim( self::fold( $raw ), " \t\n\r\0\x0B\"'.,:;!?`*[]()" );
		foreach ( $labels as $label ) {
			if ( self::fold( $label ) === $clean ) {
				return array( $label, false );
			}
		}

		$best     = null;
		$best_pos = PHP_INT_MAX;
		foreach ( $labels as $label ) {
			$pattern = '/(?<![\p{L}])' . preg_quote( self::fold( $label ), '/' ) . '(?![\p{L}])/u';
			if ( preg_match( $pattern, $clean, $m, PREG_OFFSET_CAPTURE ) && $m[0][1] < $best_pos ) {
				$best     = $label;
				$best_pos = $m[0][1];
			}
		}
		if ( null !== $best ) {
			return array( $best, false );
		}

		return array( $fallback, true );
	}
```

## B.7 Límit de 200 caràcters i publicació al frontal

`includes/class-ecs-text.php` i `includes/class-ecs-processor.php`. Netegem la resposta (bloc `<think>`, prefix «Resposta:», cometes i emojis). Si passa de 200 caràcters, la tallem en la darrera frase completa o, si no n'hi ha, en la darrera paraula. Després la publiquem com a comentari fill amb `wp_insert_comment()`, que no dispara `comment_post`: la resposta no es torna a analitzar.

```php
	/**
	 * Neteja la resposta generada i garanteix el límit de caràcters.
	 *
	 * - treu el raonament <think>, cometes envoltants i prefixos tipus "Resposta:";
	 * - elimina emojis i pictogrames (l'enunciat els prohibeix);
	 * - si passa de $max, talla a la darrera frase completa i, si no n'hi ha,
	 *   a la darrera paraula, afegint "…" dins del límit.
	 */
	public static function clean_reply( string $raw, int $max ): string {
		$text = self::strip_think( $raw );
		$text = preg_replace( '/^\s*(resposta|respuesta|response)\s*:\s*/iu', '', $text ) ?? $text;
		$text = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\x{1F1E6}-\x{1F1FF}]/u', '', $text ) ?? $text;
		$text = self::normalize_whitespace( $text );
		$text = trim( $text, " \"'«»“”" );

		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return $text;
		}

		$cut      = mb_substr( $text, 0, $max, 'UTF-8' );
		$sentence = max( mb_strrpos( $cut, '. ', 0, 'UTF-8' ) ?: 0, mb_strrpos( $cut, '! ', 0, 'UTF-8' ) ?: 0, mb_strrpos( $cut, '? ', 0, 'UTF-8' ) ?: 0 );
		if ( $sentence >= (int) ( $max * 0.5 ) ) {
			return mb_substr( $cut, 0, $sentence + 1, 'UTF-8' );
		}

		$cut   = mb_substr( $text, 0, $max - 1, 'UTF-8' );
		$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $space && $space > 0 ) {
			$cut = mb_substr( $cut, 0, $space, 'UTF-8' );
		}
		return rtrim( $cut, ' ,;:' ) . '…';
	}

	/**
	 * Publica la resposta com a comentari fill del comentari original, que és el que
	 * veu qualsevol visitant al frontal sota l'entrada.
	 *
	 * - wp_insert_comment() NO dispara el hook comment_post (només ho fa
	 *   wp_new_comment), així que la nostra resposta no es torna a capturar: sense bucle.
	 *   A més, el marquem amb meta i comment_agent per si un altre plugin sí que ho fes.
	 * - Si el comentari original està pendent de moderació, la resposta també queda
	 *   pendent: no té sentit respondre en públic a un comentari que encara no es veu.
	 *
	 * @param array<string,mixed> $row
	 */
	private static function publish( array $row, string $reply, string $sentiment ): int {
		// Si ja s'havia publicat una resposta (reprocés), s'actualitza en lloc de duplicar-la.
		if ( ! empty( $row['reply_comment_id'] ) && get_comment( (int) $row['reply_comment_id'] ) ) {
			wp_update_comment( array( 'comment_ID' => (int) $row['reply_comment_id'], 'comment_content' => $reply ) );
			update_comment_meta( (int) $row['reply_comment_id'], '_ecs_sentiment', $sentiment );
			return (int) $row['reply_comment_id'];
		}

		$original = get_comment( (int) $row['comment_id'] );
		if ( ! $original ) {
			return 0;
		}

		$approved = '1' === (string) $original->comment_approved ? 1 : 0;

		$id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $original->comment_post_ID,
				'comment_parent'       => (int) $original->comment_ID,
				'comment_content'      => sanitize_textarea_field( $reply ),
				'comment_author'       => (string) ECS_Settings::get( 'bot_name' ),
				'comment_author_email' => '',
				'comment_author_url'   => '',
				'comment_author_IP'    => '',
				'comment_agent'        => self::AGENT,
				'comment_type'         => 'comment',
				'comment_approved'     => $approved,
				'user_id'              => 0,
				'comment_meta'         => array(
					self::REPLY_META => 1,
					'_ecs_sentiment' => $sentiment,
				),
			)
		);
		return (int) $id;
	}
```
