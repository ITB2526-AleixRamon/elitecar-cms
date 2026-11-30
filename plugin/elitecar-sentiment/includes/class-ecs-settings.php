<?php
/**
 * Lectura, valors per defecte i validació dels paràmetres del plugin (Tasca 2).
 *
 * Tota la configuració es desa en UNA sola opció de WordPress (`ecs_settings`,
 * taula wp_options) en forma de matriu. Avantatges:
 *  - una sola consulta per carregar-ho tot (WordPress la guarda a la memòria cau);
 *  - en alta disponibilitat, com que viu a la BBDD compartida, els dos nodes CMS
 *    llegeixen sempre la mateixa configuració sense sincronitzar fitxers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Settings {

	public const OPTION = 'ecs_settings';

	/** Marcadors obligatoris de cada prompt. Si falten, el prompt no té sentit. */
	public const SENTIMENT_PLACEHOLDERS = array( '{llista_sentiments}', '{text_usuari}' );
	public const REPLY_PLACEHOLDERS     = array( '{sentiment}', '{text_usuari}' );

	/** @var array<string,mixed>|null Memòria cau per petició. */
	private static ?array $cache = null;

	public static function init(): void {
		// Si algú canvia l'opció (des del panell o amb WP-CLI) invalidem la memòria cau.
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Valors per defecte adaptats a Elite CAR.
	 *
	 * L'URL i el model es poden injectar per variable d'entorn (ECS_API_URL,
	 * ECS_MODEL): així la imatge Docker arrenca ja apuntant al contenidor
	 * d'Ollama correcte sense tocar codi ni entrar al panell.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		$env_url   = getenv( 'ECS_API_URL' );
		$env_model = getenv( 'ECS_MODEL' );

		return array(
			'enabled'           => 1,
			'sentiments'        => "alegria\nmalestar\nneutralitat\nenuig\nsorpresa",
			'fallback'          => 'neutralitat',
			'api_url'           => $env_url ? $env_url : 'http://ollama:11434/api/generate',
			'model'             => $env_model ? $env_model : 'qwen3:0.6b',
			'timeout'           => 60,
			'temperature'       => 0.2,
			'structured_output' => 1,
			'min_chars'         => 3,
			'bot_name'          => 'Equip Elite CAR (resposta automàtica)',
			'publish_on_error'  => 0,
			'error_reply'       => "Hem rebut el teu comentari. L'equip d'Elite CAR el revisarà i et respondrà aviat.",
			'show_badge'        => 1,
			'prompt_sentiment'  => self::default_sentiment_prompt(),
			'prompt_reply'      => self::default_reply_prompt(),
		);
	}

	public static function default_sentiment_prompt(): string {
		return <<<TXT
Ets l'analista de comunicació d'Elite CAR, un centre d'alt rendiment esportiu. Classifica el sentiment del comentari d'un usuari en UNA sola etiqueta d'aquesta llista: {llista_sentiments}.

Comentari: "{text_usuari}"

Normes:
- Respon només amb l'etiqueta, en minúscules i tal com apareix a la llista.
- No afegeixis explicacions, signes de puntuació ni cap altre text.
- Si el sentiment no és clar o el text és purament informatiu, respon "neutralitat".

Etiqueta:
TXT;
	}

	public static function default_reply_prompt(): string {
		return <<<TXT
Formes part de l'equip d'atenció a l'usuari d'Elite CAR, centre d'alt rendiment d'Astúries especialitzat en entrenament en altitud i preparació física i psicològica d'esportistes d'elit. Escriu una resposta pública breu al comentari següent.

Sentiment detectat: {sentiment}
Comentari: "{text_usuari}"

Normes:
- Màxim 200 caràcters, en el mateix idioma que el comentari i amb to professional.
- Adapta el to: alegria, agraït i proper; malestar o enuig, empàtic i oferint ajuda per un canal privat; neutralitat, informatiu i correcte; sorpresa, amable i aclaridor.
- Sense emojis.
- No repeteixis ni citis el comentari.
- Comença directament pel contingut, sense fórmules com "Gràcies pel teu missatge".
- No demanis ni mencionis mai dades mèdiques o personals en públic.

Resposta:
TXT;
	}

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

	/**
	 * Validació i sanejament de tot el que arriba del formulari.
	 * Si un camp no és vàlid es manté el valor anterior i es mostra un avís,
	 * en lloc de desar una configuració que trencaria el plugin.
	 *
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$old   = self::all();
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$out   = $old;

		$out['enabled']           = empty( $input['enabled'] ) ? 0 : 1;
		$out['structured_output'] = empty( $input['structured_output'] ) ? 0 : 1;
		$out['publish_on_error']  = empty( $input['publish_on_error'] ) ? 0 : 1;
		$out['show_badge']        = empty( $input['show_badge'] ) ? 0 : 1;

		// Llista de sentiments: entre 2 i 15 etiquetes, cadascuna de 2 a 30 caràcters i només lletres.
		$labels = ECS_Text::parse_list( (string) ( $input['sentiments'] ?? '' ) );
		$valid  = array_filter( $labels, static fn( $l ) => (bool) preg_match( '/^[\p{L}][\p{L} ·\-]{1,29}$/u', $l ) );
		if ( count( $labels ) < 2 || count( $labels ) > 15 || count( $valid ) !== count( $labels ) ) {
			self::error( 'sentiments', __( "La llista de sentiments ha de tenir entre 2 i 15 etiquetes de 2 a 30 lletres. S'ha mantingut la llista anterior.", 'elitecar-sentiment' ) );
			$labels = ECS_Text::parse_list( (string) $old['sentiments'] );
		}
		$out['sentiments'] = implode( "\n", $labels );

		$fallback = mb_strtolower( sanitize_text_field( (string) ( $input['fallback'] ?? '' ) ), 'UTF-8' );
		if ( ! in_array( $fallback, $labels, true ) ) {
			$fallback = in_array( 'neutralitat', $labels, true ) ? 'neutralitat' : $labels[0];
			self::error( 'fallback', sprintf( __( "L'etiqueta de reserva ha de ser de la llista. S'ha fixat a «%s».", 'elitecar-sentiment' ), $fallback ) );
		}
		$out['fallback'] = $fallback;

		// URL de l'API: només http/https. No es permet res més (file://, gopher://...).
		$url = esc_url_raw( trim( (string) ( $input['api_url'] ?? '' ) ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			self::error( 'api_url', __( "L'URL de l'API no és vàlida (ha de començar per http:// o https://).", 'elitecar-sentiment' ) );
		} else {
			$out['api_url'] = $url;
		}

		// Nom del model tal com l'entén Ollama: lletres, números i . : _ - /
		$model = trim( (string) ( $input['model'] ?? '' ) );
		if ( ! preg_match( '#^[A-Za-z0-9._:/\-]{1,100}$#', $model ) ) {
			self::error( 'model', __( 'El nom del model només pot contenir lletres, números i els caràcters . : _ - /', 'elitecar-sentiment' ) );
		} else {
			$out['model'] = $model;
		}

		$out['timeout']     = min( 180, max( 5, (int) ( $input['timeout'] ?? 60 ) ) );
		$out['temperature'] = min( 1.0, max( 0.0, round( (float) ( $input['temperature'] ?? 0.2 ), 2 ) ) );
		$out['min_chars']   = min( 100, max( 1, (int) ( $input['min_chars'] ?? 3 ) ) );

		$bot = sanitize_text_field( (string) ( $input['bot_name'] ?? '' ) );
		$out['bot_name'] = '' !== $bot ? mb_substr( $bot, 0, 100, 'UTF-8' ) : self::defaults()['bot_name'];

		list( $err_reply ) = ECS_Text::truncate( sanitize_textarea_field( (string) ( $input['error_reply'] ?? '' ) ), ECS_MAX_REPLY_CHARS );
		$out['error_reply'] = '' !== $err_reply ? $err_reply : self::defaults()['error_reply'];

		$out['prompt_sentiment'] = self::sanitize_prompt( (string) ( $input['prompt_sentiment'] ?? '' ), self::SENTIMENT_PLACEHOLDERS, (string) $old['prompt_sentiment'], 'prompt_sentiment' );
		$out['prompt_reply']     = self::sanitize_prompt( (string) ( $input['prompt_reply'] ?? '' ), self::REPLY_PLACEHOLDERS, (string) $old['prompt_reply'], 'prompt_reply' );

		return $out;
	}

	/**
	 * Un prompt ha de contenir els seus marcadors; si no, el model no rebria el text
	 * de l'usuari i classificaria a cegues. En aquest cas es manté el prompt anterior.
	 *
	 * @param string[] $required
	 */
	private static function sanitize_prompt( string $prompt, array $required, string $previous, string $field ): string {
		$prompt = trim( sanitize_textarea_field( $prompt ) );
		if ( '' === $prompt ) {
			return $previous;
		}
		$missing = array_filter( $required, static fn( $p ) => false === strpos( $prompt, $p ) );
		if ( $missing ) {
			self::error( $field, sprintf( __( "Al prompt li falten els marcadors %s. S'ha mantingut el prompt anterior.", 'elitecar-sentiment' ), implode( ', ', $missing ) ) );
			return $previous;
		}
		return mb_substr( $prompt, 0, 4000, 'UTF-8' );
	}

	private static function error( string $code, string $message ): void {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'ecs_' . $code, $message, 'error' );
		}
	}
}
