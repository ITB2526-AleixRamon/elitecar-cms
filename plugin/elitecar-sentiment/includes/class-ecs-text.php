<?php
/**
 * Funcions de text pures (sense dependències de WordPress).
 *
 * Les separem en una classe pròpia per dos motius:
 *  1) es poden provar amb PHP pla (tests/run-unit-tests.php) sense aixecar WordPress;
 *  2) tot el tractament de casos límit (multibyte, emojis, respostes brutes del
 *     model) queda en un sol lloc fàcil d'explicar a la memòria.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'ECS_UNIT_TESTS' ) ) {
	exit;
}

final class ECS_Text {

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

	/** Converteix salts de línia i espais repetits en un sol espai. */
	public static function normalize_whitespace( string $text ): string {
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * Converteix el text de configuració (una etiqueta per línia o separades per comes)
	 * en una llista neta: minúscules, sense duplicats ni buits.
	 *
	 * @return string[]
	 */
	public static function parse_list( string $raw ): array {
		$parts = preg_split( '/[\r\n,;]+/u', $raw ) ?: array();
		$out   = array();
		foreach ( $parts as $part ) {
			$label = mb_strtolower( trim( $part, " \t\"'[]" ), 'UTF-8' );
			if ( '' !== $label && ! in_array( $label, $out, true ) ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/**
	 * Substitueix els marcadors {nom} d'una plantilla de prompt.
	 * Els marcadors desconeguts es deixen tal qual perquè l'error sigui visible.
	 *
	 * @param array<string,string> $vars
	 */
	public static function render_template( string $template, array $vars ): string {
		$search  = array();
		$replace = array();
		foreach ( $vars as $key => $value ) {
			$search[]  = '{' . $key . '}';
			$replace[] = $value;
		}
		return str_replace( $search, $replace, $template );
	}

	/**
	 * Elimina el bloc de "raonament" que alguns models (qwen3, deepseek-r1)
	 * escriuen entre <think> i </think> abans de la resposta real.
	 */
	public static function strip_think( string $text ): string {
		$text = preg_replace( '#<think>.*?</think>#is', '', $text ) ?? $text;
		// Si el model s'ha tallat a mig raonament, descartem tot el que hi ha abans del tancament.
		$pos = stripos( $text, '</think>' );
		if ( false !== $pos ) {
			$text = substr( $text, $pos + 8 );
		}
		return trim( $text );
	}

	/** Treu accents per comparar "alegría" amb "alegria" o "sorprès" amb "sorpres". */
	public static function fold( string $text ): string {
		$text = mb_strtolower( $text, 'UTF-8' );
		$map  = array(
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a',
			'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
			'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
			'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
			'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
			'ç' => 'c', 'ñ' => 'n', '·' => '',
		);
		return strtr( $text, $map );
	}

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
}
