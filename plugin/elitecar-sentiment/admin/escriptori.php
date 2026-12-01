<?php
/**
 * Escriptori de WordPress: el "pols" dels comentaris dels últims 30 dies.
 *
 * L'objectiu no és només ensenyar dades, sinó dir a l'equip què ha de fer:
 * quants comentaris requereixen seguiment i quins són, amb enllaç directe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function elitecar_registrar_widget(): void {
	if ( current_user_can( ELITECAR_CAP ) ) {
		wp_add_dashboard_widget( 'elitecar_pols', __( 'Elite CAR · Pols dels comentaris', 'elitecar-sentiment' ), 'elitecar_pintar_widget' );
	}
}

function elitecar_pintar_widget(): void {
	global $wpdb;
	$taula  = elitecar_taula();
	$des_de = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );

	$per_etiqueta = wp_list_pluck(
		$wpdb->get_results( $wpdb->prepare( "SELECT sentimiento, COUNT(*) AS n FROM {$taula} WHERE fecha_creacion >= %s AND sentimiento NOT IN ('pendiente', 'omitido') GROUP BY sentimiento ORDER BY n DESC", $des_de ), ARRAY_A ) ?: array(), // phpcs:ignore WordPress.DB
		'n',
		'sentimiento'
	);
	$total   = array_sum( $per_etiqueta );
	$alertes = elitecar_etiquetes_alerta();
	$errors  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$taula} WHERE estado = %s", ELITECAR_ESTAT_ERROR ) ); // phpcs:ignore WordPress.DB
	$base    = admin_url( 'admin.php?page=' . ELITECAR_SLUG );

	if ( ! $total ) {
		echo '<p>' . esc_html__( 'Encara no hi ha cap comentari analitzat en els últims 30 dies.', 'elitecar-sentiment' ) . '</p>';
	} else {
		$n_alerta = array_sum( array_intersect_key( $per_etiqueta, array_flip( $alertes ) ) );
		echo '<p class="elitecar-resum"><strong>' . (int) $total . '</strong> ' . esc_html__( 'comentaris analitzats', 'elitecar-sentiment' )
			. ' · <strong class="elitecar-text-alerta">' . (int) $n_alerta . '</strong> ' . esc_html__( 'requereixen seguiment', 'elitecar-sentiment' ) . '</p>';

		// Una barra per etiqueta, amb el mateix codi de colors que la taula de registres.
		echo '<ul class="elitecar-barres">';
		foreach ( $per_etiqueta as $label => $n ) {
			$pct = (int) round( $n * 100 / $total );
			printf(
				'<li><a href="%1$s">%2$s</a><span class="elitecar-barra"><span class="elitecar-barra__omple elitecar-barra__omple--%3$s" style="width:%4$d%%"></span></span><span class="elitecar-barra__n">%5$d</span></li>',
				esc_url( add_query_arg( 'sentiment', rawurlencode( (string) $label ), $base ) ),
				esc_html( (string) $label ),
				in_array( $label, $alertes, true ) ? 'alerta' : ( elitecar_ajust( 'reserva' ) === $label ? 'neutre' : 'ok' ),
				max( 2, $pct ),
				(int) $n
			);
		}
		echo '</ul>';
	}

	// Els últims comentaris que requereixen que algú de l'equip contacti l'usuari.
	if ( $alertes ) {
		$marques = implode( ', ', array_fill( 0, count( $alertes ), '%s' ) );
		$files   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$taula} WHERE sentimiento IN ({$marques}) ORDER BY id DESC LIMIT 4", $alertes ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB
		if ( $files ) {
			echo '<h3 class="elitecar-subtitol">' . esc_html__( 'Per contactar', 'elitecar-sentiment' ) . '</h3><ul class="elitecar-alertes">';
			foreach ( $files as $f ) {
				printf(
					'<li>%1$s <a href="%2$s">%3$s</a><span class="elitecar-meta">%4$s · %5$s</span></li>',
					wp_kses_post( elitecar_xip( (string) $f['sentimiento'] ) ),
					esc_url( admin_url( 'comment.php?action=editcomment&c=' . (int) $f['comment_id'] ) ),
					esc_html( wp_trim_words( (string) $f['texto_capturado'], 14 ) ),
					esc_html( elitecar_data_local( $f['fecha_creacion'] ) ),
					esc_html( get_the_title( (int) $f['post_id'] ) )
				);
			}
			echo '</ul>';
		}
	}

	echo '<p class="elitecar-peu"><a href="' . esc_url( $base ) . '">' . esc_html__( 'Tots els comentaris analitzats', 'elitecar-sentiment' ) . '</a>';
	if ( $errors ) {
		/* translators: %d: nombre d'errors */
		echo ' · <a class="elitecar-text-alerta" href="' . esc_url( add_query_arg( 'estat', ELITECAR_ESTAT_ERROR, $base ) ) . '">' . esc_html( sprintf( _n( '%d amb error', '%d amb error', $errors, 'elitecar-sentiment' ), $errors ) ) . '</a>';
	}
	echo ' · ' . esc_html__( 'Model:', 'elitecar-sentiment' ) . ' <code>' . esc_html( (string) elitecar_ajust( 'model' ) ) . '</code></p>';
}

/* Columna "Sentiment IA" a la llista de Comentaris de WordPress. */

function elitecar_columna_comentaris( array $columns ): array {
	$columns['elitecar_sentiment'] = __( 'Sentiment IA', 'elitecar-sentiment' );
	return $columns;
}

function elitecar_valor_columna( string $column, $comment_id ): void {
	if ( 'elitecar_sentiment' !== $column ) {
		return;
	}
	if ( elitecar_es_resposta_ia( get_comment( (int) $comment_id ) ) ) {
		echo '<em>' . esc_html__( 'resposta automàtica', 'elitecar-sentiment' ) . '</em>';
		return;
	}
	$fila = elitecar_fila_per_comentari( (int) $comment_id );
	echo $fila ? wp_kses_post( elitecar_xip( (string) $fila['sentimiento'] ) ) : '—';
}
