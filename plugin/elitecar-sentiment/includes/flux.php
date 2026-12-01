<?php
/**
 * Flux complet d'un comentari: Tasca 1 (ja desat) → Tasca 3 → Tasca 4.
 *
 * Cada pas deixa l'estat a la taula abans de passar al següent. Si Ollama cau a
 * mig procés, la fila queda en 'error' amb el motiu i es pot reprocessar des del
 * panell sense tornar a capturar res ni duplicar la resposta.
 *
 * Estats (columna estado):
 *   pendiente  -> capturat, encara sense analitzar (el que deixava la v1.0.0)
 *   analizado  -> té etiqueta, falta la resposta
 *   respondido -> resposta desada i publicada
 *   omitido    -> text massa curt per analitzar ("ok", "?")
 *   error      -> Ollama ha fallat; el missatge és a la columna error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decideix QUAN es processa el comentari.
 *
 * Mode "segon_pla" (per defecte): amb PHP-FPM (el nostre stack Nginx + php-fpm)
 * existeix fastcgi_finish_request(), que envia la resposta al navegador i tanca
 * la connexió, però deixa PHP treballant. L'usuari no espera les dues crides al
 * model, i Nginx no talla la petició amb un 504 si el model triga més de 60 s.
 * No depèn de WP-Cron, que només s'executa si algú visita la web.
 *
 * Mode "sincron": tot dins la mateixa petició; en recarregar ja hi ha la resposta.
 * Útil per gravar la demo. Fora de PHP-FPM (WP-CLI) també es fa així.
 */
function elitecar_programar_processament( int $fila_id ): void {
	if ( 'sincron' === elitecar_ajust( 'mode' ) || ! function_exists( 'fastcgi_finish_request' ) ) {
		elitecar_ampliar_temps();
		elitecar_processar( $fila_id );
		return;
	}
	$GLOBALS['elitecar_cua'][] = $fila_id;
}

/** S'executa en acabar la petició (hook shutdown). */
function elitecar_processar_cua(): void {
	$cua = $GLOBALS['elitecar_cua'] ?? array();
	if ( ! $cua ) {
		return;
	}
	$GLOBALS['elitecar_cua'] = array();

	ignore_user_abort( true );  // si l'usuari tanca la pestanya, seguim igualment
	elitecar_ampliar_temps();
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request(); // a partir d'aquí el navegador ja té la resposta
	}
	foreach ( $cua as $fila_id ) {
		elitecar_processar( (int) $fila_id );
	}
}

/** Dues crides al model poden superar el max_execution_time per defecte. */
function elitecar_ampliar_temps(): void {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( (int) elitecar_ajust( 'timeout' ) * 2 + 30 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}

/**
 * Processa una fila de principi a fi. Retorna l'estat final.
 */
function elitecar_processar( int $fila_id ): string {
	$fila = elitecar_fila( $fila_id );
	if ( ! $fila ) {
		return ELITECAR_ESTAT_ERROR;
	}
	$ajustos = elitecar_ajustos();

	// Cas límit: "ok", "?"... no val la pena gastar CPU en el model.
	if ( mb_strlen( (string) $fila['texto_capturado'], 'UTF-8' ) < (int) $ajustos['min_chars'] ) {
		elitecar_actualitzar_fila( $fila_id, array( 'estado' => ELITECAR_ESTAT_OMES, 'sentimiento' => 'omitido', 'error' => 'Text massa curt per analitzar' ) );
		return ELITECAR_ESTAT_OMES;
	}

	// Tasca 3. Si la fila ja tenia etiqueta (reprocés després d'un error a la Tasca 4), no es repeteix.
	$sentiment = (string) $fila['sentimiento'];
	if ( in_array( $sentiment, array( '', 'pendiente', 'omitido' ), true ) ) {
		$sentiment = elitecar_analitzar_sentiment( $fila, $ajustos );
		if ( is_wp_error( $sentiment ) ) {
			return elitecar_registrar_error( $fila, $sentiment );
		}
	}

	// Tasca 4: generar, desar i publicar.
	$text = elitecar_generar_resposta( $fila, $sentiment, $ajustos );
	if ( is_wp_error( $text ) ) {
		return elitecar_registrar_error( $fila, $text );
	}

	$resposta_id = elitecar_publicar_resposta( $fila, $text, $sentiment );
	elitecar_actualitzar_fila(
		$fila_id,
		array(
			'respuesta_ia'         => $text,
			'respuesta_comment_id' => $resposta_id,
			'estado'               => $resposta_id ? ELITECAR_ESTAT_RESPOST : ELITECAR_ESTAT_ERROR,
			'error'                => $resposta_id ? '' : "No s'ha pogut publicar la resposta (s'ha esborrat el comentari original?)",
		)
	);
	return $resposta_id ? ELITECAR_ESTAT_RESPOST : ELITECAR_ESTAT_ERROR;
}

/**
 * Desa l'error a la fila i, si l'administrador ho ha triat, publica el missatge de
 * cortesia perquè l'usuari no es quedi sense resposta quan la IA no està disponible.
 *
 * @param array<string,mixed> $fila
 */
function elitecar_registrar_error( array $fila, WP_Error $error ): string {
	$missatge = mb_substr( $error->get_error_message(), 0, 255, 'UTF-8' );
	elitecar_actualitzar_fila( (int) $fila['id'], array( 'estado' => ELITECAR_ESTAT_ERROR, 'error' => $missatge ) );

	if ( elitecar_ajust( 'publish_on_error' ) && ! (int) $fila['respuesta_comment_id'] ) {
		$cortesia = (string) elitecar_ajust( 'error_reply' );
		$id       = elitecar_publicar_resposta( $fila, $cortesia, '' );
		if ( $id ) {
			elitecar_actualitzar_fila( (int) $fila['id'], array( 'respuesta_ia' => $cortesia, 'respuesta_comment_id' => $id ) );
		}
	}
	error_log( '[elitecar-sentiment] fila ' . $fila['id'] . ': ' . $missatge ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	return ELITECAR_ESTAT_ERROR;
}
