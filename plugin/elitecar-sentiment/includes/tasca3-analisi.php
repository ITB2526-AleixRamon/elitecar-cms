<?php
/**
 * TASCA 3 · Anàlisi de sentiment amb IA i desament de l'etiqueta.
 *
 * Agafa el text capturat a la Tasca 1 i la llista de sentiments de la Tasca 2,
 * els envia a Ollama i desa l'etiqueta a la mateixa fila de la taula.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
