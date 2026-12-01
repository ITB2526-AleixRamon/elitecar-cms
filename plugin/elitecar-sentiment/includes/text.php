<?php
/**
 * Funcions de text "pures": no depenen de WordPress ni de la base de dades.
 *
 * Per què en un fitxer a part?
 *  1) Es poden provar amb PHP pla (tests/run-unit-tests.php) sense aixecar WordPress.
 *  2) Tots els casos límit de text (accents, emojis, sortides brutes del model)
 *     queden en un sol lloc, fàcil d'explicar a la defensa.
 *
 * Regla d'or: per comptar o retallar caràcters fem servir SEMPRE les funcions mb_*
 * amb 'UTF-8'. strlen() compta bytes: "à" ocupa 2 bytes i un emoji 4. Si es talla
 * per bytes es pot partir una lletra per la meitat i desar UTF-8 invàlid a la BBDD.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'ELITECAR_TESTS' ) ) {
	exit;
}

/** Converteix salts de línia, tabulacions i espais repetits en un sol espai. */
function elitecar_text_espais( string $text ): string {
	$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
	return trim( $text );
}

/**
 * Retalla un text a $max caràcters reals.
 *
 * @return array{0:string,1:bool} [text retallat, si s'ha hagut de retallar]
 */
function elitecar_text_retallar( string $text, int $max ): array {
	$text = elitecar_text_espais( $text );
	if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
		return array( $text, false );
	}
	return array( mb_substr( $text, 0, $max, 'UTF-8' ), true );
}

/**
 * Llegeix la llista de sentiments tal com l'escriu l'administrador.
 *
 * Formats acceptats (es poden barrejar):
 *   alegria                                  una etiqueta per línia
 *   alegria: satisfacció amb l'estada        etiqueta + descripció per al model
 *   ['alegria', 'malestar']                  format de l'enunciat
 *
 * La descripció és opcional i no és cap etiqueta: només ajuda els models petits
 * (0,6-1B) a entendre què vol dir cada paraula en el context d'Elite CAR.
 *
 * @return array<string,string> etiqueta (en minúscules) => descripció (pot ser '')
 */
function elitecar_text_guia( string $raw ): array {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/u', $raw ) ?: array() as $line ) {
		$desc = '';
		// Si la línia porta ":", el que hi ha a la dreta és la descripció.
		if ( false !== strpos( $line, ':' ) ) {
			list( $line, $desc ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$line                = array( $line );
		} else {
			// Sense descripció, una línia pot dur diverses etiquetes separades per comes.
			$line = preg_split( '/[,;]+/u', $line ) ?: array();
		}
		foreach ( $line as $part ) {
			$label = mb_strtolower( trim( $part, " \t\"'[]" ), 'UTF-8' );
			if ( '' !== $label && ! isset( $out[ $label ] ) ) {
				$out[ $label ] = $desc;
			}
		}
	}
	return $out;
}

/** @return string[] Només les etiquetes, en l'ordre escrit, sense duplicats. */
function elitecar_text_llista( string $raw ): array {
	return array_keys( elitecar_text_guia( $raw ) );
}

/**
 * Substitueix els marcadors {nom} d'una plantilla de prompt.
 * Un marcador desconegut es deixa tal qual perquè l'error es vegi al registre.
 *
 * @param array<string,string> $vars
 */
function elitecar_text_plantilla( string $template, array $vars ): string {
	$map = array();
	foreach ( $vars as $key => $value ) {
		$map[ '{' . $key . '}' ] = (string) $value;
	}
	return strtr( $template, $map );
}

/**
 * Treu el bloc de "raonament" que alguns models (qwen3, deepseek-r1) escriuen
 * entre <think> i </think> abans de la resposta de veritat.
 */
function elitecar_text_sense_think( string $text ): string {
	$text = preg_replace( '#<think>.*?</think>#is', '', $text ) ?? $text;
	// Si el model s'ha tallat a mig raonament, descartem tot el que hi ha abans del tancament.
	$pos = stripos( $text, '</think>' );
	if ( false !== $pos ) {
		$text = substr( $text, $pos + 8 );
	}
	return trim( $text );
}

/** Minúscules i sense accents: "Alegría" i "alegria" han de comptar com la mateixa etiqueta. */
function elitecar_text_plegar( string $text ): string {
	$text = mb_strtolower( $text, 'UTF-8' );
	return strtr(
		$text,
		array(
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
			'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
			'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
			'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
			'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
			'ç' => 'c', 'ñ' => 'n', '·' => '',
		)
	);
}

/**
 * Converteix la sortida del model en UNA etiqueta de la llista configurada (Tasca 3).
 *
 * Ordre de prioritat:
 *  1) JSON {"sentiment": "..."} (sortida estructurada d'Ollama);
 *  2) la resposta és exactament una etiqueta (ignorant accents, cometes i punts);
 *  3) la resposta conté una etiqueta com a paraula sencera (guanya la que surt primer);
 *  4) cap coincidència: etiqueta de reserva i ho marquem perquè quedi constància.
 *
 * @param string[] $labels
 * @return array{0:string,1:bool} [etiqueta, si s'ha fet servir la de reserva]
 */
function elitecar_text_etiqueta( string $raw, array $labels, string $fallback ): array {
	$raw = elitecar_text_sense_think( $raw );

	$json = json_decode( $raw, true );
	if ( is_array( $json ) && isset( $json['sentiment'] ) && is_string( $json['sentiment'] ) ) {
		$raw = $json['sentiment'];
	}

	$clean = trim( elitecar_text_plegar( $raw ), " \t\n\r\0\x0B\"'.,:;!?`*[]()" );
	foreach ( $labels as $label ) {
		if ( elitecar_text_plegar( $label ) === $clean ) {
			return array( $label, false );
		}
	}

	$best     = null;
	$best_pos = PHP_INT_MAX;
	foreach ( $labels as $label ) {
		// (?<!\p{L}) i (?!\p{L}): l'etiqueta ha de ser una paraula sencera ("malestarós" no és "malestar").
		$pattern = '/(?<!\p{L})' . preg_quote( elitecar_text_plegar( $label ), '/' ) . '(?!\p{L})/u';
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

/**
 * Deixa la resposta generada a punt per publicar i garanteix el límit (Tasca 4).
 *
 *  - treu el bloc <think>, prefixos tipus "Resposta:" i cometes envoltants;
 *  - treu emojis i pictogrames (l'enunciat els prohibeix);
 *  - si passa de $max, talla a la darrera frase completa; si no n'hi ha cap prou
 *    llarga, a la darrera paraula, i afegeix "…" DINS del límit.
 */
function elitecar_text_resposta( string $raw, int $max ): string {
	$text = elitecar_text_sense_think( $raw );
	$text = preg_replace( '/^\s*(resposta|respuesta|response)\s*:\s*/iu', '', $text ) ?? $text;
	$text = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\x{1F1E6}-\x{1F1FF}]/u', '', $text ) ?? $text;
	$text = elitecar_text_espais( $text );
	// Cometes envoltants amb una regex /u i NO amb trim(): trim() treballa per bytes i,
	// amb «»“” a la llista, arrencava el byte C2 de "¡" o "¿" i deixava UTF-8 invàlid.
	$text = preg_replace( '/^["\'«»“”\s]+|["\'«»“”\s]+$/u', '', $text ) ?? $text;

	if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
		return $text;
	}

	$cut  = mb_substr( $text, 0, $max, 'UTF-8' );
	$ends = array( 0 );
	foreach ( array( '. ', '! ', '? ' ) as $mark ) {
		$ends[] = (int) mb_strrpos( $cut, $mark, 0, 'UTF-8' );
	}
	// Tallar en una frase només si conserva almenys la meitat del text: si no, millor per paraula.
	$sentence = max( $ends );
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
