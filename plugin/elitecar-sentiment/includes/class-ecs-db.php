<?php
/**
 * Persistència: taula pròpia {prefix}elitecar_sentiment (Tasques 1, 3 i 4).
 *
 * Per què una taula pròpia i no comment_meta?
 *  - Cada registre té una estructura fixa (text, etiqueta, resposta, estat, temps),
 *    i en una taula amb columnes tipades es pot indexar i consultar directament
 *    ("quants comentaris amb enuig aquesta setmana?") sense JOINs sobre meta_value.
 *  - Guarda la traça completa del procés (estat, error, latència, model, node)
 *    que serveix per depurar i com a evidència a les proves d'alta disponibilitat.
 *  - Desacobla l'històric de l'anàlisi dels comentaris: si un moderador esborra
 *    la resposta publicada, el registre de l'anàlisi es manté.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_DB {

	public const STATUS_PENDING  = 'pending';   // capturat, encara sense analitzar
	public const STATUS_ANALYSED = 'analysed';  // té etiqueta, falta la resposta
	public const STATUS_REPLIED  = 'replied';   // resposta generada i publicada (o en espera de moderació)
	public const STATUS_SKIPPED  = 'skipped';   // text massa curt o plugin desactivat
	public const STATUS_ERROR    = 'error';     // fallada amb Ollama; es pot reprocessar

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'elitecar_sentiment';
	}

	/**
	 * Crea o actualitza la taula amb dbDelta(), que compara l'esquema desitjat amb
	 * l'existent i només aplica les diferències (idempotent: es pot cridar sempre).
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate(); // utf8mb4: accents i qualsevol caràcter

		// dbDelta és molt estricte amb el format: dos espais després de PRIMARY KEY, una columna per línia.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			comment_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			text_captured varchar(500) NOT NULL,
			original_length int(10) unsigned NOT NULL DEFAULT 0,
			truncated tinyint(1) NOT NULL DEFAULT 0,
			sentiment varchar(30) DEFAULT NULL,
			sentiment_raw varchar(255) DEFAULT NULL,
			sentiment_fallback tinyint(1) NOT NULL DEFAULT 0,
			reply_text varchar(255) DEFAULT NULL,
			reply_comment_id bigint(20) unsigned DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			error_message varchar(500) DEFAULT NULL,
			model varchar(100) DEFAULT NULL,
			sentiment_ms int(10) unsigned DEFAULT NULL,
			reply_ms int(10) unsigned DEFAULT NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			node varchar(64) DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY comment_id (comment_id),
			KEY post_id (post_id),
			KEY sentiment (sentiment),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};";

		dbDelta( $sql );

		add_option( ECS_Settings::OPTION, ECS_Settings::defaults() );
		update_option( 'ecs_db_version', ECS_DB_VERSION, false );
	}

	/** Si la versió de l'esquema desada no coincideix amb la del codi, s'actualitza. */
	public static function maybe_upgrade(): void {
		if ( get_option( 'ecs_db_version' ) !== ECS_DB_VERSION ) {
			self::install();
		}
	}

	/** Nom del node que ha atès la petició: evidència de quin CMS ha escrit cada fila a l'entorn HA. */
	public static function node_name(): string {
		$node = getenv( 'ECS_NODE_NAME' );
		if ( ! $node ) {
			$node = gethostname() ?: 'desconegut';
		}
		return substr( (string) $node, 0, 64 );
	}

	/**
	 * Desa un text capturat. El UNIQUE sobre comment_id evita duplicats si el hook
	 * es dispara dues vegades: INSERT IGNORE simplement no fa res la segona.
	 *
	 * @return int id del registre (0 si ja existia)
	 */
	public static function insert_capture( int $comment_id, int $post_id, string $text, int $original_length, bool $truncated ): int {
		global $wpdb;
		$now = current_time( 'mysql', true ); // UTC

		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table() . ' (comment_id, post_id, text_captured, original_length, truncated, status, model, node, created_at, updated_at) VALUES (%d, %d, %s, %d, %d, %s, %s, %s, %s, %s)',
				$comment_id,
				$post_id,
				$text,
				$original_length,
				$truncated ? 1 : 0,
				self::STATUS_PENDING,
				(string) ECS_Settings::get( 'model' ),
				self::node_name(),
				$now,
				$now
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** @param array<string,mixed> $fields */
	public static function update( int $id, array $fields ): void {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( self::table(), $fields, array( 'id' => $id ) );
	}

	/** @return array<string,mixed>|null */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
		return $row ?: null;
	}

	/** @return array<string,mixed>|null */
	public static function get_by_comment( int $comment_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE comment_id = %d', $comment_id ), ARRAY_A );
		return $row ?: null;
	}

	/** @return array<string,mixed>|null */
	public static function get_by_reply( int $reply_comment_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE reply_comment_id = %d', $reply_comment_id ), ARRAY_A );
		return $row ?: null;
	}

	/** @return array<int,array<string,mixed>> */
	public static function latest( int $limit = 50, string $status = '' ): array {
		global $wpdb;
		if ( '' !== $status ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE status = %s ORDER BY id DESC LIMIT %d', $status, $limit ), ARRAY_A ) ?: array();
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ) ?: array();
	}

	/** @return array<string,int> recompte per etiqueta, per al resum del panell */
	public static function counts_by_sentiment(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT sentiment, COUNT(*) AS n FROM ' . self::table() . ' WHERE sentiment IS NOT NULL GROUP BY sentiment ORDER BY n DESC', ARRAY_A ) ?: array();
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (string) $r['sentiment'] ] = (int) $r['n'];
		}
		return $out;
	}
}
