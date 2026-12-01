<?php
/**
 * TASCA 1 · Captura de contingut i persistència.
 *
 * Element triat: els COMENTARIS que esportistes, entrenadors i federacions deixen
 * al portal públic d'Elite CAR (blog tècnic i fitxes de programes). Són el canal
 * on el client rep valoracions i queixes en públic, i en WordPress la resposta a
 * un comentari es publica de forma natural com a comentari fill (Tasca 4).
 *
 * Aquest fitxer parteix del codi de la v1.0.0 (el que ja funciona a la MV) i el
 * manté compatible: mateixa taula, mateixes columnes i mateix valor 'pendiente'.
 * Les columnes noves s'afegeixen sense tocar les existents (vegeu més avall).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Nom complet de la taula: el prefix depèn de la instal·lació (wp_ a la MV). */
function elitecar_taula(): string {
	global $wpdb;
	return $wpdb->prefix . 'elitecar_sentiments';
}

/**
 * Crea o actualitza la taula de persistència.
 *
 * dbDelta() compara l'esquema escrit aquí amb el que hi ha a la BBDD i només
 * aplica les diferències. Per això és segur cridar-la sempre:
 *  - instal·lació nova  -> CREATE TABLE complet;
 *  - MV amb la v1.0.0   -> ALTER TABLE ADD COLUMN de les columnes noves, sense
 *                          perdre cap fila (les sis primeres són idèntiques).
 *
 * dbDelta és molt estricte amb el format: una columna per línia i DOS espais
 * després de PRIMARY KEY. Si no, no detecta bé les diferències.
 */
function elitecar_crear_tabla_sentimientos(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$taula   = elitecar_taula();
	$charset = $wpdb->get_charset_collate(); // utf8mb4: accents i qualsevol caràcter

	$sql = "CREATE TABLE {$taula} (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		comment_id bigint(20) unsigned NOT NULL,
		texto_capturado varchar(500) NOT NULL,
		sentimiento varchar(50) DEFAULT 'pendiente' NOT NULL,
		respuesta_ia varchar(200) DEFAULT '' NOT NULL,
		fecha_creacion datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
		post_id bigint(20) unsigned DEFAULT 0 NOT NULL,
		longitud_original int(10) unsigned DEFAULT 0 NOT NULL,
		estado varchar(20) DEFAULT 'pendiente' NOT NULL,
		respuesta_comment_id bigint(20) unsigned DEFAULT 0 NOT NULL,
		modelo varchar(100) DEFAULT '' NOT NULL,
		salida_modelo varchar(255) DEFAULT '' NOT NULL,
		reserva tinyint(1) DEFAULT 0 NOT NULL,
		ms_analisis int(10) unsigned DEFAULT 0 NOT NULL,
		ms_respuesta int(10) unsigned DEFAULT 0 NOT NULL,
		error varchar(255) DEFAULT '' NOT NULL,
		fecha_actualizacion datetime DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY comment_id (comment_id),
		KEY estado (estado),
		KEY sentimiento (sentimiento),
		KEY fecha_creacion (fecha_creacion)
	) {$charset};";

	dbDelta( $sql );

	// Files de la v1.0.0: no tenien post_id ni longitud. Les completem un sol cop
	// a partir de la taula de comentaris perquè el panell i les estadístiques quadrin.
	$wpdb->query( "UPDATE {$taula} t JOIN {$wpdb->comments} c ON c.comment_ID = t.comment_id SET t.post_id = c.comment_post_ID WHERE t.post_id = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL
	$wpdb->query( "UPDATE {$taula} SET longitud_original = CHAR_LENGTH(texto_capturado) WHERE longitud_original = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL

	add_option( ELITECAR_OPCIO, elitecar_ajustos_per_defecte() );
	update_option( 'elitecar_db_version', ELITECAR_DB_VERSION, false );
}

/**
 * register_activation_hook només s'executa en ACTIVAR. Si el plugin s'actualitza
 * copiant fitxers (com fa la imatge Docker), cal aquesta comprovació per migrar.
 */
function elitecar_comprovar_esquema(): void {
	if ( get_option( 'elitecar_db_version' ) !== ELITECAR_DB_VERSION ) {
		elitecar_crear_tabla_sentimientos();
	}
}

/**
 * Hook comment_post: WordPress el dispara des de wp_new_comment() just després de
 * desar un comentari nou (formulari públic, API REST o resposta des de l'escriptori).
 *
 * @param int        $comment_ID       ID del comentari acabat de desar
 * @param int|string $comment_approved 1, 0, 'spam' o 'trash'
 * @param array      $commentdata      dades del comentari
 */
function elitecar_capturar_comentario( $comment_ID, $comment_approved, $commentdata = array() ): void {
	if ( ! elitecar_ajust( 'activat' ) ) {
		return;
	}
	// La brossa no s'analitza ni es respon.
	if ( in_array( $comment_approved, array( 'spam', 'trash' ), true ) ) {
		return;
	}

	// Només comentaris escrits per persones: fora pingbacks, trackbacks, les notes
	// de l'editor de blocs i, sobretot, les respostes de la Tasca 4. Si capturéssim
	// la nostra pròpia resposta, el plugin es respondria a si mateix en bucle.
	$tipus = (string) ( $commentdata['comment_type'] ?? '' );
	if ( ELITECAR_TIPUS_RESPOSTA === $tipus || ! in_array( $tipus, array( '', 'comment' ), true ) ) {
		return;
	}

	global $wpdb;
	$comment_ID = (int) $comment_ID;

	// Si el hook es dispara dues vegades per al mateix comentari, no el dupliquem.
	$ja_hi_es = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . elitecar_taula() . ' WHERE comment_id = %d', $comment_ID ) );
	if ( $ja_hi_es ) {
		return;
	}

	// Text net: sense HTML ni espais repetits. Retallat a 500 caràcters REALS.
	$brut                    = wp_strip_all_tags( (string) ( $commentdata['comment_content'] ?? '' ) );
	$longitud                = mb_strlen( elitecar_text_espais( $brut ), 'UTF-8' );
	list( $text_500 )        = elitecar_text_retallar( $brut, ELITECAR_MAX_TEXT ); // si longitud > 500, s'ha retallat
	if ( '' === $text_500 ) {
		return;
	}

	// Inserció amb el format de cada camp (%d, %s): $wpdb->insert escapa els valors.
	$wpdb->insert(
		elitecar_taula(),
		array(
			'comment_id'        => $comment_ID,
			'post_id'           => (int) ( $commentdata['comment_post_ID'] ?? 0 ),
			'texto_capturado'   => $text_500,
			'longitud_original' => $longitud,
			'sentimiento'       => 'pendiente',
			'respuesta_ia'      => '',
			'estado'            => ELITECAR_ESTAT_PENDENT,
			'modelo'            => (string) elitecar_ajust( 'model' ),
			'fecha_creacion'    => current_time( 'mysql', true ), // UTC, com el DEFAULT de MariaDB
		),
		array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
	);

	$fila_id = (int) $wpdb->insert_id;
	if ( $fila_id ) {
		// Passem el relleu a les Tasques 3 i 4 (al moment o en segon pla, vegeu flux.php).
		elitecar_programar_processament( $fila_id );
	}
}

/**
 * Accés a les files. Totes les consultes amb valors externs passen per prepare().
 *
 * @return array<string,mixed>|null
 */
function elitecar_fila( int $id ): ?array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . elitecar_taula() . ' WHERE id = %d', $id ), ARRAY_A );
	return $row ?: null;
}

/** @return array<string,mixed>|null */
function elitecar_fila_per_comentari( int $comment_id ): ?array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . elitecar_taula() . ' WHERE comment_id = %d', $comment_id ), ARRAY_A );
	return $row ?: null;
}

/**
 * Actualitza una fila i n'apunta l'hora. Les Tasques 3 i 4 hi desen el resultat.
 *
 * @param array<string,mixed> $camps
 */
function elitecar_actualitzar_fila( int $id, array $camps ): void {
	global $wpdb;
	$camps['fecha_actualizacion'] = current_time( 'mysql', true ); // UTC
	$wpdb->update( elitecar_taula(), $camps, array( 'id' => $id ) );
}
