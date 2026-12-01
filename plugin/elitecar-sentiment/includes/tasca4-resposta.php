<?php
/**
 * TASCA 4 · Generació, desament i publicació de la resposta automàtica.
 *
 * La resposta es publica com a COMENTARI FILL del comentari original, de tipus
 * 'elitecar_ia_reply' (el tipus que la Tasca 1 ja ignorava a la v1.0.0). Així:
 *  - es veu al frontal, a sota del comentari, amb el tema que hi hagi;
 *  - es distingeix d'un comentari humà sense consultar cap taula;
 *  - la Tasca 1 no la torna a capturar (cap bucle).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demana la resposta al model i la deixa a punt (≤ 200 caràcters).
 *
 * @param array<string,mixed> $fila
 * @param array<string,mixed> $ajustos
 * @return string|WP_Error
 */
function elitecar_generar_resposta( array $fila, string $sentiment, array $ajustos ) {
	$prompt = elitecar_text_plantilla(
		(string) $ajustos['prompt_reply'],
		array(
			'sentiment'   => $sentiment,
			'to_resposta' => elitecar_to_per( $sentiment ),
			'text_usuari' => (string) $fila['texto_capturado'],
		)
	);

	// num_predict 80: 200 caràcters en castellà són ~50 tokens. Amb 160, llama3.2:1b
	// s'allargava igualment i la resposta s'havia de tallar; 80 dona la mateixa
	// qualitat i limita el temps si el model s'enrotlla (docs/proves-test.md, bloc D).
	$r = elitecar_ollama_generar( $ajustos, $prompt, null, 80 );
	elitecar_actualitzar_fila( (int) $fila['id'], array( 'ms_respuesta' => $r['ms'] ) );
	if ( ! $r['ok'] ) {
		return new WP_Error( 'elitecar_resposta', 'Resposta · ' . $r['error'] );
	}

	$text = elitecar_text_resposta( $r['text'], ELITECAR_MAX_RESPOSTA );
	if ( '' === $text ) {
		return new WP_Error( 'elitecar_resposta', 'Resposta · el model ha retornat un text buit' );
	}
	return $text;
}

/**
 * Publica (o actualitza, si és un reprocés) la resposta al frontal.
 *
 * - wp_insert_comment() NO dispara comment_post (només ho fa wp_new_comment), i
 *   a més el tipus elitecar_ia_reply el filtra la Tasca 1: doble protecció anti-bucle.
 * - La resposta hereta l'estat de moderació de l'original: no té sentit respondre
 *   en públic un comentari que encara no es veu.
 *
 * @param array<string,mixed> $fila
 * @return int ID del comentari de resposta (0 si no s'ha pogut publicar)
 */
function elitecar_publicar_resposta( array $fila, string $text, string $sentiment ): int {
	$anterior = (int) $fila['respuesta_comment_id'];
	if ( $anterior && get_comment( $anterior ) ) {
		wp_update_comment( array( 'comment_ID' => $anterior, 'comment_content' => $text ) );
		update_comment_meta( $anterior, 'elitecar_sentimiento', $sentiment );
		return $anterior;
	}

	$original = get_comment( (int) $fila['comment_id'] );
	if ( ! $original ) {
		return 0; // l'original s'ha esborrat mentrestant
	}

	$id = wp_insert_comment(
		array(
			'comment_post_ID'      => (int) $original->comment_post_ID,
			'comment_parent'       => (int) $original->comment_ID,
			'comment_content'      => sanitize_textarea_field( $text ),
			'comment_author'       => (string) elitecar_ajust( 'bot_name' ),
			'comment_author_email' => '',
			'comment_author_url'   => '',
			'comment_author_IP'    => '',
			'comment_agent'        => 'EliteCAR-IA/' . ELITECAR_VERSION,
			'comment_type'         => ELITECAR_TIPUS_RESPOSTA,
			'comment_approved'     => '1' === (string) $original->comment_approved ? 1 : 0,
			'user_id'              => 0,
			'comment_meta'         => array( 'elitecar_sentimiento' => $sentiment ),
		)
	);
	return (int) $id;
}

/**
 * Manté la resposta coherent amb l'original quan un moderador el canvia d'estat:
 * aprovar l'original aprova la resposta; brossa o paperera l'envien a la paperera.
 */
function elitecar_sincronitzar_moderacio( $nou, $vell, $comentari ): void {
	if ( ! $comentari instanceof WP_Comment || $nou === $vell ) {
		return;
	}
	$fila = elitecar_fila_per_comentari( (int) $comentari->comment_ID );
	if ( ! $fila || ! (int) $fila['respuesta_comment_id'] ) {
		return;
	}
	$resposta = (int) $fila['respuesta_comment_id'];
	$accions  = array(
		'approved'   => 'approve',
		'unapproved' => 'hold',
		'spam'       => 'trash',
		'trash'      => 'trash',
	);
	if ( isset( $accions[ $nou ] ) ) {
		wp_set_comment_status( $resposta, $accions[ $nou ] );
	}
}
