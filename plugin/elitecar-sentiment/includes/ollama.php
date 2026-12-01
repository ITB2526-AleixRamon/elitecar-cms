<?php
/**
 * Client HTTP de l'API d'Ollama (el fan servir les Tasques 3 i 4).
 *
 * Fa servir wp_remote_post(), l'API HTTP de WordPress, i no cURL directe:
 * respecta el proxy i els certificats configurats a WordPress i retorna els
 * errors com a WP_Error, que tractem igual que una resposta no-200.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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

/**
 * Prova de connexió del panell: demana /api/tags (models descarregats) al mateix
 * servidor de l'URL configurada i comprova si el model triat hi és.
 *
 * @return array{ok:bool,missatge:string,models:string[]}
 */
function elitecar_ollama_comprovar( array $ajustos ): array {
	$parts = wp_parse_url( (string) $ajustos['api_url'] );
	if ( ! $parts || empty( $parts['host'] ) ) {
		return array( 'ok' => false, 'missatge' => 'URL no vàlida', 'models' => array() );
	}
	$base = ( $parts['scheme'] ?? 'http' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

	$resposta = wp_remote_get( $base . '/api/tags', array( 'timeout' => 10 ) );
	if ( is_wp_error( $resposta ) ) {
		return array( 'ok' => false, 'missatge' => 'Ollama no respon: ' . $resposta->get_error_message(), 'models' => array() );
	}
	$dades  = json_decode( (string) wp_remote_retrieve_body( $resposta ), true );
	$models = array();
	foreach ( (array) ( $dades['models'] ?? array() ) as $m ) {
		if ( isset( $m['name'] ) ) {
			$models[] = (string) $m['name'];
		}
	}
	$model = (string) $ajustos['model'];
	$hi_es = in_array( $model, $models, true ) || in_array( $model . ':latest', $models, true );

	return array(
		'ok'       => $hi_es,
		'missatge' => $hi_es ? "Ollama respon i el model «{$model}» està descarregat." : "Ollama respon, però el model «{$model}» no està descarregat (ollama pull {$model}).",
		'models'   => $models,
	);
}
