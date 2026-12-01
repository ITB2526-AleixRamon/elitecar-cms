<?php
/**
 * TASCA 2 · Paràmetres de configuració: valors per defecte, lectura i validació.
 * (La pantalla de l'administració que els edita és a admin/ajustos.php.)
 *
 * Tota la configuració es desa en UNA sola opció de WordPress (`elitecar_ajustos`,
 * taula wp_options) en forma de matriu:
 *  - una sola consulta ho carrega tot i WordPress la guarda a la memòria cau;
 *  - és a la BBDD, no en un fitxer: si demà hi ha dos servidors de CMS, tots dos
 *    llegeixen la mateixa configuració sense sincronitzar res.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Marcadors obligatoris de cada prompt: sense ells el model no rebria el comentari. */
const ELITECAR_MARCADORS_SENTIMENT = array( '{llista_sentiments}', '{text_usuari}' );
const ELITECAR_MARCADORS_RESPOSTA  = array( '{sentiment}', '{text_usuari}' );

/**
 * Valors per defecte pensats per a Elite CAR (no els genèrics de l'enunciat).
 *
 * L'URL i el model es poden injectar per variable d'entorn (ECS_API_URL, ECS_MODEL):
 * la imatge Docker arrenca apuntant al contenidor d'Ollama sense entrar al panell.
 *
 * @return array<string,mixed>
 */
function elitecar_ajustos_per_defecte(): array {
	$env_url   = getenv( 'ECS_API_URL' );
	$env_model = getenv( 'ECS_MODEL' );

	return array(
		'activat'           => 1,
		'mode'              => 'segon_pla',
		'sentiments'        => implode(
			"\n",
			array(
				"alegria: satisfacció amb les instal·lacions, l'equip tècnic o els resultats",
				'malestar: decepció, cansament, preocupació o una experiència millorable',
				'neutralitat: preguntes, informació pràctica o to indefinit',
				'enuig: queixa forta, indignació o exigència de solucions',
				'sorpresa: alguna cosa ha superat o ha trencat les expectatives',
			)
		),
		'reserva'           => 'neutralitat',
		'alerta'            => "malestar\nenuig",
		'tons'              => implode(
			"\n",
			array(
				'alegria: agraït i proper; reforça el que ha valorat i convida a tornar',
				'malestar: empàtic i resolutiu; reconeix el problema i ofereix parlar-ne en privat',
				"enuig: molt respectuós i sense excuses; assumeix la queixa i ofereix contacte directe amb l'equip",
				'neutralitat: informatiu i concís; respon o orienta cap al canal adequat',
				'sorpresa: amable i aclaridor; confirma o explica breument',
			)
		),
		'min_chars'         => 3,
		'api_url'           => $env_url ? $env_url : 'http://ollama:11434/api/generate',
		'model'             => $env_model ? $env_model : 'llama3.2:1b',
		'timeout'           => 60,
		'temperature'       => 0.1,
		'structured_output' => 1,
		'prompt_sentiment'  => elitecar_prompt_sentiment_per_defecte(),
		'prompt_reply'      => elitecar_prompt_resposta_per_defecte(),
		'bot_name'          => 'Equip Elite CAR',
		'show_badge'        => 1,
		'publish_on_error'  => 0,
		'error_reply'       => "Hem rebut el teu comentari. L'equip d'Elite CAR el revisarà i et respondrà aviat.",
	);
}

/**
 * Prompt d'anàlisi. Diferències amb el de l'enunciat, i per què:
 *  - context del client (altitud, rendiment esportiu): el model sap qui escriu;
 *  - {guia_sentiments}: una línia per etiqueta amb el significat de negoci;
 *  - "el to, no el tema": parlar d'una lesió no vol dir que el comentari sigui negatiu;
 *  - el comentari va AL FINAL, just abans de "Etiqueta:". Provat amb el model real:
 *    si l'última etiqueta que apareix al prompt és la de reserva ("si dubtes, respon
 *    neutralitat"), qwen3:0.6b la copia SEMPRE (1/7 encerts); així, 5/7. Les preguntes
 *    ja queden cobertes per la descripció de "neutralitat" a {guia_sentiments}.
 */
function elitecar_prompt_sentiment_per_defecte(): string {
	return <<<'TXT'
Ets l'analista d'experiència d'usuari d'Elite CAR, un centre d'alt rendiment esportiu d'Astúries amb instal·lacions d'entrenament en altitud. Classifica el sentiment del comentari que un esportista, entrenador o federació ha deixat al portal públic en UNA sola etiqueta d'aquesta llista: {llista_sentiments}.

Què vol dir cada etiqueta:
{guia_sentiments}

Valora el to de qui escriu, no el tema: parlar d'una lesió no és sempre negatiu. Respon només amb l'etiqueta.

Comentari: "{text_usuari}"
Etiqueta:
TXT;
}

/**
 * Prompt de resposta. En lloc de posar al prompt el to de TOTS els sentiments
 * (com l'exemple de l'enunciat), s'hi injecta només el que toca ({to_resposta}):
 * un model d'1B segueix molt millor una instrucció que una llista de condicions.
 *
 * En castellà perquè el portal és es_ES i els comentaris arriben en castellà. Provat
 * amb el model real: amb el prompt en català, el model responia en català a comentaris
 * en castellà i copiava literalment els exemples ("us esperem", "ho revisem").
 * "No inventis dates" perquè, davant d'una pregunta, el model s'inventava terminis.
 */
function elitecar_prompt_resposta_per_defecte(): string {
	return <<<'TXT'
Eres el equipo de atención a deportistas de Elite CAR, un centro de alto rendimiento en Asturias (entrenamiento en altitud, preparación física y readaptación de lesiones).

Un deportista ha escrito este comentario en nuestra web:
"{text_usuari}"

El comentario expresa {sentiment}. Responde con un tono {to_resposta}.

Escribe la respuesta pública del equipo:
- Una o dos frases, como máximo 200 caracteres.
- En el mismo idioma que el comentario.
- En primera persona del plural y sobre lo que cuenta el deportista.
- No inventes fechas, precios ni datos: si no lo sabes, invita a escribirnos por privado.
- Sin emojis y sin pedir datos personales ni de salud en público.

Respuesta:
TXT;
}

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

/** @return string[] Etiquetes que l'escriptori marca com a "requereixen seguiment". */
function elitecar_etiquetes_alerta(): array {
	return array_values( array_intersect( elitecar_text_llista( (string) elitecar_ajust( 'alerta' ) ), elitecar_sentiments() ) );
}

/** To de resposta per a una etiqueta concreta (o un de genèric si no n'hi ha cap). */
function elitecar_to_per( string $sentiment ): string {
	$tons = elitecar_text_guia( (string) elitecar_ajust( 'tons' ) );
	return '' !== ( $tons[ $sentiment ] ?? '' ) ? $tons[ $sentiment ] : 'professional, proper i breu';
}

/**
 * Validació de tot el que arriba del formulari (callback de register_setting).
 *
 * Criteri: si un camp no és vàlid, es MANTÉ el valor anterior i es mostra un avís.
 * Desar una configuració trencada deixaria el plugin sense funcionar sense que
 * ningú se n'adonés fins al següent comentari.
 *
 * @param mixed $input
 * @return array<string,mixed>
 */
function elitecar_validar_ajustos( $input ): array {
	$abans = elitecar_ajustos( true );
	$input = is_array( $input ) ? wp_unslash( $input ) : array();
	$out   = $abans;

	foreach ( array( 'activat', 'structured_output', 'show_badge', 'publish_on_error' ) as $check ) {
		$out[ $check ] = empty( $input[ $check ] ) ? 0 : 1;
	}
	$out['mode'] = 'sincron' === ( $input['mode'] ?? '' ) ? 'sincron' : 'segon_pla';

	// Sentiments: de 2 a 12 etiquetes; cada etiqueta, de 2 a 30 lletres; descripció opcional (màx. 150).
	$guia      = elitecar_text_guia( sanitize_textarea_field( (string) ( $input['sentiments'] ?? '' ) ) );
	$correctes = array_filter(
		$guia,
		static fn( $desc, $label ) => (bool) preg_match( '/^\p{L}[\p{L} ·\-]{1,29}$/u', $label ) && mb_strlen( $desc, 'UTF-8' ) <= 150,
		ARRAY_FILTER_USE_BOTH
	);
	if ( count( $guia ) < 2 || count( $guia ) > 12 || count( $correctes ) !== count( $guia ) ) {
		elitecar_avis( 'sentiments', __( "La llista de sentiments ha de tenir de 2 a 12 etiquetes (2-30 lletres) i descripcions de 150 caràcters com a màxim. S'ha mantingut l'anterior.", 'elitecar-sentiment' ) );
		$guia = elitecar_text_guia( (string) $abans['sentiments'] );
	}
	$linies = array();
	foreach ( $guia as $label => $desc ) {
		$linies[] = '' !== $desc ? "{$label}: {$desc}" : $label;
	}
	$out['sentiments'] = implode( "\n", $linies );
	$etiquetes         = array_keys( $guia );

	$reserva = mb_strtolower( sanitize_text_field( (string) ( $input['reserva'] ?? '' ) ), 'UTF-8' );
	if ( ! in_array( $reserva, $etiquetes, true ) ) {
		$reserva = in_array( 'neutralitat', $etiquetes, true ) ? 'neutralitat' : $etiquetes[0];
		/* translators: %s: etiqueta triada automàticament */
		elitecar_avis( 'reserva', sprintf( __( "L'etiqueta de reserva ha de ser una de la llista. S'ha fixat a «%s».", 'elitecar-sentiment' ), $reserva ) );
	}
	$out['reserva'] = $reserva;

	// Alertes: només etiquetes que existeixin (si no, el quadre de l'escriptori no les trobaria mai).
	$alerta        = elitecar_text_llista( sanitize_textarea_field( (string) ( $input['alerta'] ?? '' ) ) );
	$out['alerta'] = implode( "\n", array_values( array_intersect( $alerta, $etiquetes ) ) );

	// Tons: "etiqueta: to", una per línia. Les línies d'etiquetes que no existeixen es descarten.
	$tons  = elitecar_text_guia( sanitize_textarea_field( (string) ( $input['tons'] ?? '' ) ) );
	$lines = array();
	foreach ( $tons as $label => $to ) {
		if ( in_array( $label, $etiquetes, true ) && '' !== $to ) {
			$lines[] = $label . ': ' . mb_substr( $to, 0, 200, 'UTF-8' );
		}
	}
	$out['tons'] = implode( "\n", $lines );

	// URL de l'API: només http o https (res de file://, gopher://...).
	$url = esc_url_raw( trim( (string) ( $input['api_url'] ?? '' ) ), array( 'http', 'https' ) );
	if ( '' === $url ) {
		elitecar_avis( 'api_url', __( "L'URL de l'API no és vàlida: ha de començar per http:// o https://.", 'elitecar-sentiment' ) );
	} else {
		$out['api_url'] = $url;
	}

	// Nom del model tal com l'entén Ollama: lletres, números i . : _ - /
	$model = trim( (string) ( $input['model'] ?? '' ) );
	if ( ! preg_match( '#^[A-Za-z0-9._:/\-]{1,100}$#', $model ) ) {
		elitecar_avis( 'model', __( 'El nom del model només pot tenir lletres, números i els caràcters . : _ - /', 'elitecar-sentiment' ) );
	} else {
		$out['model'] = $model;
	}

	// Números: es forcen a un rang raonable en lloc de rebutjar-los.
	$out['timeout']     = min( 170, max( 5, (int) ( $input['timeout'] ?? 60 ) ) );
	$out['temperature'] = min( 1.0, max( 0.0, round( (float) ( $input['temperature'] ?? 0.1 ), 2 ) ) );
	$out['min_chars']   = min( 100, max( 1, (int) ( $input['min_chars'] ?? 3 ) ) );

	$bot             = sanitize_text_field( (string) ( $input['bot_name'] ?? '' ) );
	$out['bot_name'] = '' !== $bot ? mb_substr( $bot, 0, 60, 'UTF-8' ) : elitecar_ajustos_per_defecte()['bot_name'];

	list( $cortesia )   = elitecar_text_retallar( sanitize_textarea_field( (string) ( $input['error_reply'] ?? '' ) ), ELITECAR_MAX_RESPOSTA );
	$out['error_reply'] = '' !== $cortesia ? $cortesia : elitecar_ajustos_per_defecte()['error_reply'];

	$out['prompt_sentiment'] = elitecar_validar_prompt( (string) ( $input['prompt_sentiment'] ?? '' ), ELITECAR_MARCADORS_SENTIMENT, (string) $abans['prompt_sentiment'], 'prompt_sentiment' );
	$out['prompt_reply']     = elitecar_validar_prompt( (string) ( $input['prompt_reply'] ?? '' ), ELITECAR_MARCADORS_RESPOSTA, (string) $abans['prompt_reply'], 'prompt_reply' );

	return $out;
}

/**
 * Un prompt sense els seus marcadors obligatoris no té sentit (el model
 * classificaria a cegues). En aquest cas es manté l'anterior.
 *
 * @param string[] $obligatoris
 */
function elitecar_validar_prompt( string $prompt, array $obligatoris, string $anterior, string $camp ): string {
	$prompt = trim( sanitize_textarea_field( $prompt ) );
	if ( '' === $prompt ) {
		return $anterior;
	}
	$falten = array_filter( $obligatoris, static fn( $m ) => false === strpos( $prompt, $m ) );
	if ( $falten ) {
		/* translators: %s: marcadors que falten */
		elitecar_avis( $camp, sprintf( __( "Al prompt li falten els marcadors %s. S'ha mantingut el prompt anterior.", 'elitecar-sentiment' ), implode( ', ', $falten ) ) );
		return $anterior;
	}
	return mb_substr( $prompt, 0, 4000, 'UTF-8' );
}

function elitecar_avis( string $codi, string $missatge ): void {
	if ( function_exists( 'add_settings_error' ) ) {
		add_settings_error( ELITECAR_OPCIO, 'elitecar_' . $codi, $missatge, 'error' );
	}
}
