<?php
/**
 * Orquestra el flux complet d'un registre capturat:
 *   text desat → anàlisi de sentiment (Tasca 3) → resposta (Tasca 4) → publicació.
 *
 * Cada pas deixa l'estat a la taula abans de passar al següent. Així, si Ollama
 * falla a mig procés, el registre queda en "error" amb el motiu i es pot
 * reprocessar des del panell sense tornar a capturar res.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Processor {

	public const REPLY_META = '_ecs_auto_reply';
	public const AGENT      = 'EliteCAR-Sentiment/' . ECS_VERSION;

	/** Processa un registre de la taula. Retorna l'estat final. */
	public static function process( int $row_id ): string {
		$row = ECS_DB::get( $row_id );
		if ( ! $row ) {
			return ECS_DB::STATUS_ERROR;
		}

		$s      = ECS_Settings::all();
		$text   = (string) $row['text_captured'];
		$labels = ECS_Settings::sentiments();

		// Cas límit: text buit o massa curt ("ok", "?"). No té sentit gastar CPU en el model.
		if ( mb_strlen( $text, 'UTF-8' ) < (int) $s['min_chars'] ) {
			ECS_DB::update( $row_id, array( 'status' => ECS_DB::STATUS_SKIPPED, 'error_message' => 'Text massa curt per analitzar' ) );
			return ECS_DB::STATUS_SKIPPED;
		}

		$client   = new ECS_Ollama_Client( $s );
		$attempts = (int) $row['attempts'] + 1;

		/* ---------- Tasca 3: anàlisi de sentiment ---------- */
		$sentiment = (string) ( $row['sentiment'] ?? '' );
		if ( '' === $sentiment ) {
			$prompt = ECS_Text::render_template(
				(string) $s['prompt_sentiment'],
				array(
					'llista_sentiments' => implode( ', ', $labels ),
					'text_usuari'       => $text,
				)
			);

			// Sortida estructurada: el model només pot escriure {"sentiment": <una de les etiquetes>}.
			$format = ! empty( $s['structured_output'] ) ? array(
				'type'       => 'object',
				'properties' => array( 'sentiment' => array( 'type' => 'string', 'enum' => $labels ) ),
				'required'   => array( 'sentiment' ),
			) : null;

			$res = $client->generate( $prompt, $format, 40 );
			if ( ! $res['ok'] ) {
				return self::fail( $row_id, $row, $attempts, 'Sentiment · ' . $res['error'], $res['ms'], 'sentiment_ms' );
			}

			list( $sentiment, $used_fallback ) = ECS_Text::normalize_label( $res['text'], $labels, (string) $s['fallback'] );

			ECS_DB::update(
				$row_id,
				array(
					'sentiment'          => $sentiment,
					'sentiment_raw'      => mb_substr( $res['text'], 0, 255, 'UTF-8' ),
					'sentiment_fallback' => $used_fallback ? 1 : 0,
					'sentiment_ms'       => $res['ms'],
					'model'              => (string) $s['model'],
					'status'             => ECS_DB::STATUS_ANALYSED,
					'attempts'           => $attempts,
					'error_message'      => null,
				)
			);
		}

		/* ---------- Tasca 4: generació de la resposta ---------- */
		$prompt = ECS_Text::render_template(
			(string) $s['prompt_reply'],
			array(
				'sentiment'   => $sentiment,
				'text_usuari' => $text,
			)
		);

		$res = $client->generate( $prompt, null, 160 );
		if ( ! $res['ok'] ) {
			return self::fail( $row_id, $row, $attempts, 'Resposta · ' . $res['error'], $res['ms'], 'reply_ms' );
		}

		$reply = ECS_Text::clean_reply( $res['text'], ECS_MAX_REPLY_CHARS );
		if ( '' === $reply ) {
			return self::fail( $row_id, $row, $attempts, 'Resposta · el model ha retornat un text buit', $res['ms'], 'reply_ms' );
		}

		$reply_id = self::publish( $row, $reply, $sentiment );

		ECS_DB::update(
			$row_id,
			array(
				'reply_text'       => $reply,
				'reply_comment_id' => $reply_id ?: null,
				'reply_ms'         => $res['ms'],
				'status'           => $reply_id ? ECS_DB::STATUS_REPLIED : ECS_DB::STATUS_ERROR,
				'error_message'    => $reply_id ? null : 'No s\'ha pogut publicar el comentari de resposta',
				'attempts'         => $attempts,
			)
		);

		return $reply_id ? ECS_DB::STATUS_REPLIED : ECS_DB::STATUS_ERROR;
	}

	/**
	 * Registra un error. Si està configurat, publica el missatge de cortesia perquè
	 * l'usuari no es quedi sense resposta quan el servei d'IA està caigut.
	 */
	private static function fail( int $row_id, array $row, int $attempts, string $error, int $ms, string $ms_field ): string {
		ECS_DB::update(
			$row_id,
			array(
				'status'        => ECS_DB::STATUS_ERROR,
				'error_message' => mb_substr( $error, 0, 500, 'UTF-8' ),
				'attempts'      => $attempts,
				$ms_field       => $ms,
			)
		);

		if ( ECS_Settings::get( 'publish_on_error' ) && empty( $row['reply_comment_id'] ) ) {
			$reply    = (string) ECS_Settings::get( 'error_reply' );
			$reply_id = self::publish( $row, $reply, '' );
			if ( $reply_id ) {
				ECS_DB::update( $row_id, array( 'reply_text' => $reply, 'reply_comment_id' => $reply_id ) );
			}
		}
		error_log( '[elitecar-sentiment] registre ' . $row_id . ': ' . $error );
		return ECS_DB::STATUS_ERROR;
	}

	/**
	 * Publica la resposta com a comentari fill del comentari original, que és el que
	 * veu qualsevol visitant al frontal sota l'entrada.
	 *
	 * - wp_insert_comment() NO dispara el hook comment_post (només ho fa
	 *   wp_new_comment), així que la nostra resposta no es torna a capturar: sense bucle.
	 *   A més, el marquem amb meta i comment_agent per si un altre plugin sí que ho fes.
	 * - Si el comentari original està pendent de moderació, la resposta també queda
	 *   pendent: no té sentit respondre en públic a un comentari que encara no es veu.
	 *
	 * @param array<string,mixed> $row
	 */
	private static function publish( array $row, string $reply, string $sentiment ): int {
		// Si ja s'havia publicat una resposta (reprocés), s'actualitza en lloc de duplicar-la.
		if ( ! empty( $row['reply_comment_id'] ) && get_comment( (int) $row['reply_comment_id'] ) ) {
			wp_update_comment( array( 'comment_ID' => (int) $row['reply_comment_id'], 'comment_content' => $reply ) );
			update_comment_meta( (int) $row['reply_comment_id'], '_ecs_sentiment', $sentiment );
			return (int) $row['reply_comment_id'];
		}

		$original = get_comment( (int) $row['comment_id'] );
		if ( ! $original ) {
			return 0;
		}

		$approved = '1' === (string) $original->comment_approved ? 1 : 0;

		$id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $original->comment_post_ID,
				'comment_parent'       => (int) $original->comment_ID,
				'comment_content'      => sanitize_textarea_field( $reply ),
				'comment_author'       => (string) ECS_Settings::get( 'bot_name' ),
				'comment_author_email' => '',
				'comment_author_url'   => '',
				'comment_author_IP'    => '',
				'comment_agent'        => self::AGENT,
				'comment_type'         => 'comment',
				'comment_approved'     => $approved,
				'user_id'              => 0,
				'comment_meta'         => array(
					self::REPLY_META => 1,
					'_ecs_sentiment' => $sentiment,
				),
			)
		);
		return (int) $id;
	}
}
