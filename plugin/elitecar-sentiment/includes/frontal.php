<?php
/**
 * Frontal públic: com es veu la resposta automàtica i el límit al formulari.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function elitecar_es_resposta_ia( $comment ): bool {
	return $comment instanceof WP_Comment && ELITECAR_TIPUS_RESPOSTA === $comment->comment_type;
}

/**
 * Transparència: el visitant ha de saber que la resposta l'ha escrit un assistent.
 * S'afegeix una etiqueta sota el text: "Resposta automàtica · to detectat: alegria".
 */
function elitecar_etiqueta_frontal( $text, $comment = null ) {
	if ( is_admin() || ! elitecar_ajust( 'show_badge' ) || ! elitecar_es_resposta_ia( $comment ) ) {
		return $text;
	}
	$sentiment = (string) get_comment_meta( (int) $comment->comment_ID, 'elitecar_sentimiento', true );
	$etiqueta  = '' !== $sentiment
		/* translators: %s: etiqueta de sentiment */
		? sprintf( __( 'Resposta automàtica · to detectat: %s', 'elitecar-sentiment' ), $sentiment )
		: __( 'Resposta automàtica', 'elitecar-sentiment' );

	return $text . '<p class="elitecar-badge" data-sentiment="' . esc_attr( $sentiment ) . '">' . esc_html( $etiqueta ) . '</p>';
}

function elitecar_classe_frontal( $classes, $css_class, $comment_id ) {
	if ( elitecar_es_resposta_ia( get_comment( (int) $comment_id ) ) ) {
		$classes[] = 'elitecar-ia-reply';
	}
	return $classes;
}

/**
 * Primera línia de defensa del límit de 500: el navegador no deixa escriure'n més
 * i un comptador ho mostra. La que compta de veritat és el retall de la Tasca 1,
 * que també cobreix comentaris que arriben per l'API REST.
 */
function elitecar_limit_formulari( $field ) {
	$field = (string) $field;
	if ( ! elitecar_ajust( 'activat' ) || false === strpos( $field, '<textarea' ) ) {
		return $field;
	}
	// WordPress ja hi posa maxlength="65525": el substituïm pel nostre límit (o l'afegim).
	if ( preg_match( '/<textarea[^>]*maxlength=/', $field ) ) {
		$field = preg_replace( '/(<textarea[^>]*maxlength=")\d+(")/', '${1}' . ELITECAR_MAX_TEXT . '${2}', $field, 1 );
	} else {
		$field = preg_replace( '/<textarea/', '<textarea maxlength="' . ELITECAR_MAX_TEXT . '"', $field, 1 );
	}
	// Array.from() compta caràcters reals (un emoji = 1), igual que mb_strlen al servidor.
	return $field
		. '<p class="elitecar-comptador" aria-live="polite"><span>0</span>/' . ELITECAR_MAX_TEXT . '</p>'
		. '<script>(function(){var t=document.getElementById("comment"),c=document.querySelector(".elitecar-comptador span");'
		. 'if(!t||!c)return;var u=function(){c.textContent=Array.from(t.value).length;};t.addEventListener("input",u);u();})();</script>';
}

function elitecar_estils_frontal(): void {
	if ( is_singular() ) {
		wp_enqueue_style( 'elitecar-frontal', ELITECAR_URL . 'assets/elitecar.css', array(), ELITECAR_VERSION );
	}
}
