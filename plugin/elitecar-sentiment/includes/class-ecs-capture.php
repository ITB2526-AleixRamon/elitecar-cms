<?php
/**
 * Tasca 1 · Captura de contingut.
 *
 * Element triat: els COMENTARIS que els usuaris deixen a les entrades del blog
 * tècnic i a les fitxes de programes d'Elite CAR (justificació a docs/).
 *
 * Hook utilitzat: comment_post. WordPress el dispara des de wp_new_comment()
 * just després de desar un comentari nou enviat per un usuari (formulari públic,
 * API REST o resposta des de l'escriptori). Rep l'ID, l'estat d'aprovació i les dades.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Capture {

	public static function init(): void {
		add_action( 'comment_post', array( __CLASS__, 'on_comment_post' ), 20, 3 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
	}

	/**
	 * Funció de captura de text (apartat de l'annex de codi).
	 *
	 * @param int        $comment_id
	 * @param int|string $approved   1, 0 o 'spam'
	 * @param array      $data       dades del comentari
	 */
	public static function on_comment_post( $comment_id, $approved, $data = array() ): void {
		$comment_id = (int) $comment_id;

		if ( ! ECS_Settings::get( 'enabled' ) ) {
			return;
		}
		// El correu brossa no s'analitza ni es respon.
		if ( 'spam' === $approved || 'trash' === $approved ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}

		// Només comentaris reals: fora pingbacks, trackbacks i les "notes" internes de l'editor de blocs.
		$type = '' === (string) $comment->comment_type ? 'comment' : (string) $comment->comment_type;
		if ( 'comment' !== $type ) {
			return;
		}

		// Protecció anti-bucle: mai processem una resposta generada per nosaltres mateixos.
		if ( ECS_Processor::AGENT === $comment->comment_agent || get_comment_meta( $comment_id, ECS_Processor::REPLY_META, true ) ) {
			return;
		}

		// Límit de 500 caràcters: el text es normalitza i, si cal, es retalla per caràcters (no bytes).
		$raw                       = wp_strip_all_tags( (string) $comment->comment_content );
		$original_length           = mb_strlen( ECS_Text::normalize_whitespace( $raw ), 'UTF-8' );
		list( $text, $truncated )  = ECS_Text::truncate( $raw, ECS_MAX_INPUT_CHARS );

		$row_id = ECS_DB::insert_capture( $comment_id, (int) $comment->comment_post_ID, $text, $original_length, $truncated );
		if ( ! $row_id ) {
			return; // ja s'havia capturat (el hook s'ha disparat dues vegades)
		}

		// Processament síncron: l'usuari veu la resposta en recarregar la pàgina.
		// Ampliem el temps màxim d'execució perquè hi caben dues crides al model.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( (int) ECS_Settings::get( 'timeout' ) * 2 + 30 ); // phpcs:ignore
		}
		ECS_Processor::process( $row_id );
	}

	/**
	 * Manté la resposta automàtica coherent amb el comentari original:
	 * si el moderador aprova l'original, s'aprova la resposta; si el marca com a
	 * brossa o el treu, la resposta va a la paperera.
	 */
	public static function on_status_change( $new_status, $old_status, $comment ): void {
		if ( ! $comment instanceof WP_Comment || $new_status === $old_status ) {
			return;
		}
		$row = ECS_DB::get_by_comment( (int) $comment->comment_ID );
		if ( ! $row || empty( $row['reply_comment_id'] ) ) {
			return;
		}
		$reply_id = (int) $row['reply_comment_id'];

		if ( 'approved' === $new_status ) {
			wp_set_comment_status( $reply_id, 'approve' );
		} elseif ( 'unapproved' === $new_status ) {
			wp_set_comment_status( $reply_id, 'hold' );
		} elseif ( in_array( $new_status, array( 'spam', 'trash' ), true ) ) {
			wp_set_comment_status( $reply_id, 'trash' );
		}
	}
}
