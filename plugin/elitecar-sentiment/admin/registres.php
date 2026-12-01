<?php
/**
 * Pàgina "Comentaris analitzats": el que s'ha desat a les Tasques 1, 3 i 4.
 * És l'evidència que el text s'ha capturat, quina etiqueta té i què s'ha respost.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Noms en català dels estats que es desen a la BBDD (columna estado). */
function elitecar_noms_estat(): array {
	return array(
		ELITECAR_ESTAT_PENDENT    => __( 'pendent', 'elitecar-sentiment' ),
		ELITECAR_ESTAT_ANALITZAT  => __( 'analitzat', 'elitecar-sentiment' ),
		ELITECAR_ESTAT_RESPOST    => __( 'respost', 'elitecar-sentiment' ),
		ELITECAR_ESTAT_OMES       => __( 'omès', 'elitecar-sentiment' ),
		ELITECAR_ESTAT_ERROR      => __( 'error', 'elitecar-sentiment' ),
	);
}

/**
 * "Xip" de color per a una etiqueta. El color té significat de negoci:
 * vermell = requereix seguiment, gris = reserva o sense to clar, verd = la resta.
 */
function elitecar_xip( string $sentiment ): string {
	if ( '' === $sentiment || 'pendiente' === $sentiment || 'omitido' === $sentiment ) {
		return '<span class="elitecar-xip elitecar-xip--buit">' . esc_html( 'omitido' === $sentiment ? '—' : __( 'pendent', 'elitecar-sentiment' ) ) . '</span>';
	}
	$classe = 'ok';
	if ( in_array( $sentiment, elitecar_etiquetes_alerta(), true ) ) {
		$classe = 'alerta';
	} elseif ( elitecar_ajust( 'reserva' ) === $sentiment ) {
		$classe = 'neutre';
	}
	return '<span class="elitecar-xip elitecar-xip--' . $classe . '">' . esc_html( $sentiment ) . '</span>';
}

function elitecar_data_local( ?string $utc ): string {
	return $utc ? get_date_from_gmt( $utc, 'd/m/Y H:i' ) : '';
}

function elitecar_pagina_registres(): void {
	if ( ! current_user_can( ELITECAR_CAP ) ) {
		return;
	}
	global $wpdb;
	$taula = elitecar_taula();

	// Filtres (només lectura, sense efectes: no cal nonce).
	$estat     = isset( $_GET['estat'] ) ? sanitize_key( wp_unslash( $_GET['estat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$sentiment = isset( $_GET['sentiment'] ) ? sanitize_text_field( wp_unslash( $_GET['sentiment'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$pagina    = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
	$per_pag   = 20;

	$where = array( '1=1' );
	$args  = array();
	if ( isset( elitecar_noms_estat()[ $estat ] ) ) {
		$where[] = 'estado = %s';
		$args[]  = $estat;
	}
	if ( '' !== $sentiment ) {
		$where[] = 'sentimiento = %s';
		$args[]  = $sentiment;
	}
	$sql_where = implode( ' AND ', $where );
	$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM {$taula} WHERE {$sql_where}", $args ) : "SELECT COUNT(*) FROM {$taula}" ); // phpcs:ignore WordPress.DB
	$files     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$taula} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_pag, ( $pagina - 1 ) * $per_pag ) ) ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB
	$pendents  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$taula} WHERE estado IN (%s, %s)", ELITECAR_ESTAT_PENDENT, ELITECAR_ESTAT_ERROR ) ); // phpcs:ignore WordPress.DB
	$per_estat = wp_list_pluck( $wpdb->get_results( "SELECT estado, COUNT(*) AS n FROM {$taula} GROUP BY estado", ARRAY_A ) ?: array(), 'n', 'estado' ); // phpcs:ignore WordPress.DB
	$base      = admin_url( 'admin.php?page=' . ELITECAR_SLUG );
	?>
	<div class="wrap elitecar-wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Sentiment IA · Comentaris analitzats', 'elitecar-sentiment' ); ?></h1>
		<?php if ( $pendents ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="elitecar_pendents" />
				<?php wp_nonce_field( 'elitecar_pendents' ); ?>
				<button class="page-title-action">
					<?php
					/* translators: %d: nombre de comentaris pendents o amb error */
					echo esc_html( sprintf( _n( 'Processar %d pendent', 'Processar %d pendents', min( $pendents, 5 ), 'elitecar-sentiment' ), min( $pendents, 5 ) ) );
					?>
				</button>
			</form>
		<?php endif; ?>
		<hr class="wp-header-end">
		<?php elitecar_mostrar_avis(); ?>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $base ); ?>" <?php echo '' === $estat ? 'class="current"' : ''; ?>><?php esc_html_e( 'Tots', 'elitecar-sentiment' ); ?> <span class="count">(<?php echo (int) array_sum( $per_estat ); ?>)</span></a></li>
			<?php foreach ( elitecar_noms_estat() as $clau => $nom ) : ?>
				<?php if ( empty( $per_estat[ $clau ] ) ) { continue; } ?>
				<li>| <a href="<?php echo esc_url( add_query_arg( 'estat', $clau, $base ) ); ?>" <?php echo $clau === $estat ? 'class="current"' : ''; ?>><?php echo esc_html( $nom ); ?> <span class="count">(<?php echo (int) $per_estat[ $clau ]; ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( '' !== $sentiment ) : ?>
			<p class="elitecar-filtre"><?php echo wp_kses_post( sprintf( /* translators: %s: etiqueta */ __( 'Filtrant per sentiment %s', 'elitecar-sentiment' ), elitecar_xip( $sentiment ) ) ); ?> · <a href="<?php echo esc_url( remove_query_arg( 'sentiment' ) ); ?>"><?php esc_html_e( 'treure filtre', 'elitecar-sentiment' ); ?></a></p>
		<?php endif; ?>

		<table class="widefat striped elitecar-taula">
			<thead><tr>
				<th class="col-data"><?php esc_html_e( 'Data', 'elitecar-sentiment' ); ?></th>
				<th><?php esc_html_e( 'Comentari capturat (Tasca 1)', 'elitecar-sentiment' ); ?></th>
				<th class="col-sentiment"><?php esc_html_e( 'Sentiment (Tasca 3)', 'elitecar-sentiment' ); ?></th>
				<th><?php esc_html_e( 'Resposta publicada (Tasca 4)', 'elitecar-sentiment' ); ?></th>
				<th class="col-estat"><?php esc_html_e( 'Estat', 'elitecar-sentiment' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $files ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'Encara no hi ha cap comentari. Publiqueu-ne un a qualsevol entrada.', 'elitecar-sentiment' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $files as $f ) : ?>
				<?php
				$post_title = $f['post_id'] ? get_the_title( (int) $f['post_id'] ) : '';
				$len        = mb_strlen( (string) $f['texto_capturado'], 'UTF-8' );
				$estat_f    = (string) $f['estado'];
				?>
				<tr>
					<td class="col-data">
						<?php echo esc_html( elitecar_data_local( $f['fecha_creacion'] ) ); ?>
						<br><small>#<?php echo (int) $f['id']; ?></small>
					</td>
					<td>
						<?php echo esc_html( (string) $f['texto_capturado'] ); ?>
						<div class="elitecar-meta">
							<a href="<?php echo esc_url( (string) get_comment_link( (int) $f['comment_id'] ) ); ?>"><?php echo esc_html( sprintf( /* translators: 1: id comentari 2: títol entrada */ __( 'comentari #%1$d · %2$s', 'elitecar-sentiment' ), (int) $f['comment_id'], $post_title ) ); ?></a>
							· <?php echo esc_html( $len . '/' . ELITECAR_MAX_TEXT ); ?>
							<?php if ( (int) $f['longitud_original'] > ELITECAR_MAX_TEXT ) : ?>
								· <strong><?php echo esc_html( sprintf( /* translators: %d: longitud original */ __( 'retallat (original: %d)', 'elitecar-sentiment' ), (int) $f['longitud_original'] ) ); ?></strong>
							<?php endif; ?>
						</div>
					</td>
					<td class="col-sentiment">
						<a href="<?php echo esc_url( add_query_arg( 'sentiment', rawurlencode( (string) $f['sentimiento'] ), $base ) ); ?>"><?php echo wp_kses_post( elitecar_xip( (string) $f['sentimiento'] ) ); ?></a>
						<?php if ( (int) $f['reserva'] ) : ?>
							<br><small title="<?php esc_attr_e( 'El model ha respost una cosa que no era a la llista', 'elitecar-sentiment' ); ?>"><?php esc_html_e( 'etiqueta de reserva', 'elitecar-sentiment' ); ?></small>
						<?php endif; ?>
						<?php if ( '' !== $f['salida_modelo'] ) : ?>
							<br><code class="elitecar-raw" title="<?php esc_attr_e( 'Sortida literal del model', 'elitecar-sentiment' ); ?>"><?php echo esc_html( (string) $f['salida_modelo'] ); ?></code>
						<?php endif; ?>
					</td>
					<td>
						<?php echo esc_html( (string) $f['respuesta_ia'] ); ?>
						<?php if ( '' !== $f['respuesta_ia'] ) : ?>
							<div class="elitecar-meta"><?php echo esc_html( mb_strlen( (string) $f['respuesta_ia'], 'UTF-8' ) . '/' . ELITECAR_MAX_RESPOSTA ); ?>
							<?php if ( (int) $f['respuesta_comment_id'] ) : ?>
								· <a href="<?php echo esc_url( (string) get_comment_link( (int) $f['respuesta_comment_id'] ) ); ?>"><?php esc_html_e( 'veure al frontal', 'elitecar-sentiment' ); ?></a>
							<?php endif; ?>
							</div>
						<?php endif; ?>
					</td>
					<td class="col-estat">
						<span class="elitecar-estat elitecar-estat--<?php echo esc_attr( $estat_f ); ?>"><?php echo esc_html( elitecar_noms_estat()[ $estat_f ] ?? $estat_f ); ?></span>
						<?php if ( '' !== $f['error'] ) : ?>
							<br><small class="elitecar-error"><?php echo esc_html( (string) $f['error'] ); ?></small>
						<?php endif; ?>
						<div class="elitecar-meta">
							<?php echo esc_html( (string) $f['modelo'] ); ?>
							<?php if ( (int) $f['ms_analisis'] || (int) $f['ms_respuesta'] ) : ?>
								<br><span title="<?php esc_attr_e( 'Temps de l\'anàlisi + temps de la resposta', 'elitecar-sentiment' ); ?>"><?php echo esc_html( number_format_i18n( (int) $f['ms_analisis'] / 1000, 1 ) . ' s + ' . number_format_i18n( (int) $f['ms_respuesta'] / 1000, 1 ) . ' s' ); ?></span>
							<?php endif; ?>
						</div>
						<?php if ( ELITECAR_ESTAT_RESPOST !== $estat_f ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="elitecar_reprocessar" />
								<input type="hidden" name="fila" value="<?php echo (int) $f['id']; ?>" />
								<?php wp_nonce_field( 'elitecar_reprocessar_' . (int) $f['id'] ); ?>
								<button class="button button-small"><?php esc_html_e( 'Reprocessar', 'elitecar-sentiment' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php
		$pagines = (int) ceil( $total / $per_pag );
		if ( $pagines > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $pagina,
						'total'   => $pagines,
					)
				)
			) . '</div></div>';
		}
		?>
		<p class="description"><?php esc_html_e( "Hores en la zona horària del lloc. El temps és el de l'anàlisi més el de la resposta.", 'elitecar-sentiment' ); ?></p>
	</div>
	<?php
}

/** Botó "Reprocessar" d'una fila: torna a executar el flux de manera síncrona. */
function elitecar_accio_reprocessar(): void {
	$id = isset( $_POST['fila'] ) ? absint( $_POST['fila'] ) : 0;
	elitecar_comprovar_permis( 'elitecar_reprocessar_' . $id );
	elitecar_ampliar_temps();
	$estat = $id ? elitecar_processar( $id ) : ELITECAR_ESTAT_ERROR;
	$fila  = elitecar_fila( $id );
	/* translators: 1: id 2: estat */
	$msg = sprintf( __( 'Fila #%1$d reprocessada: %2$s.', 'elitecar-sentiment' ), $id, elitecar_noms_estat()[ $estat ] ?? $estat );
	if ( $fila && '' !== $fila['error'] ) {
		$msg .= ' ' . $fila['error'];
	}
	elitecar_redirigir( ELITECAR_SLUG, ELITECAR_ESTAT_RESPOST === $estat, $msg );
}

/**
 * Processa fins a 5 files pendents o amb error. Serveix per a les files que la
 * v1.0.0 va deixar en 'pendiente' i per recuperar-se després d'una caiguda d'Ollama.
 * Màxim 5 per clic perquè la petició no superi el temps màxim de PHP.
 */
function elitecar_accio_pendents(): void {
	elitecar_comprovar_permis( 'elitecar_pendents' );
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . elitecar_taula() . ' WHERE estado IN (%s, %s) ORDER BY id ASC LIMIT 5', ELITECAR_ESTAT_PENDENT, ELITECAR_ESTAT_ERROR ) );
	elitecar_ampliar_temps();
	$ok = 0;
	foreach ( $ids as $id ) {
		$ok += ELITECAR_ESTAT_RESPOST === elitecar_processar( (int) $id ) ? 1 : 0;
	}
	/* translators: 1: respostes publicades 2: files processades */
	elitecar_redirigir( ELITECAR_SLUG, count( $ids ) === $ok, sprintf( __( '%1$d de %2$d comentaris processats amb resposta publicada.', 'elitecar-sentiment' ), $ok, count( $ids ) ) );
}
