<?php
/**
 * Visibilitat al frontal (Tasca 4): la resposta automàtica es publica com a
 * comentari fill i aquí només la identifiquem visualment perquè el visitant
 * sàpiga que l'ha escrit un assistent automàtic (transparència cap a l'usuari).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Frontend {

	public static function init(): void {
		add_filter( 'comment_text', array( __CLASS__, 'badge' ), 20, 2 );
		add_filter( 'comment_class', array( __CLASS__, 'css_class' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_filter( 'comment_form_field_comment', array( __CLASS__, 'limit_textarea' ) );
	}

	/**
	 * Primera línia de defensa del límit de 500 caràcters: el navegador no deixa
	 * escriure'n més i un comptador avisa l'usuari. La segona línia (la que
	 * compta de debò) és el retall a ECS_Capture, que també cobreix l'API REST.
	 */
	public static function limit_textarea( $field ) {
		if ( ! ECS_Settings::get( 'enabled' ) || false === strpos( (string) $field, '<textarea' ) ) {
			return $field;
		}
		// WordPress ja posa maxlength="65525"; el substituïm pel nostre límit (o l'afegim si no hi és).
		$field = (string) $field;
		if ( preg_match( '/<textarea[^>]*maxlength=/', $field ) ) {
			$field = preg_replace( '/(<textarea[^>]*maxlength=")\d+(")/', '${1}' . ECS_MAX_INPUT_CHARS . '${2}', $field, 1 );
		} else {
			$field = preg_replace( '/<textarea/', '<textarea maxlength="' . ECS_MAX_INPUT_CHARS . '"', $field, 1 );
		}
		$field .= '<p class="ecs-counter" aria-live="polite"><span>0</span>/' . ECS_MAX_INPUT_CHARS . '</p>'
			. '<script>(function(){var t=document.getElementById("comment"),c=document.querySelector(".ecs-counter span");'
			. 'if(!t||!c)return;var u=function(){c.textContent=Array.from(t.value).length;};t.addEventListener("input",u);u();})();</script>';
		return $field;
	}

	private static function is_auto_reply( $comment ): bool {
		return $comment instanceof WP_Comment && (bool) get_comment_meta( (int) $comment->comment_ID, ECS_Processor::REPLY_META, true );
	}

	/** Afegeix l'etiqueta "Resposta automàtica · sentiment detectat: X" sota el text. */
	public static function badge( $text, $comment = null ) {
		if ( is_admin() || ! ECS_Settings::get( 'show_badge' ) || ! self::is_auto_reply( $comment ) ) {
			return $text;
		}
		$sentiment = (string) get_comment_meta( (int) $comment->comment_ID, '_ecs_sentiment', true );
		$label     = '' !== $sentiment
			? sprintf( __( 'Resposta automàtica · sentiment detectat: %s', 'elitecar-sentiment' ), $sentiment )
			: __( 'Resposta automàtica', 'elitecar-sentiment' );

		return $text . '<p class="ecs-badge" data-sentiment="' . esc_attr( $sentiment ) . '">' . esc_html( $label ) . '</p>';
	}

	public static function css_class( $classes, $css_class, $comment_id ) {
		if ( self::is_auto_reply( get_comment( (int) $comment_id ) ) ) {
			$classes[] = 'ecs-auto-reply';
		}
		return $classes;
	}

	public static function styles(): void {
		if ( is_singular() ) {
			wp_enqueue_style( 'ecs-frontend', ECS_URL . 'assets/frontend.css', array(), ECS_VERSION );
		}
	}
}
