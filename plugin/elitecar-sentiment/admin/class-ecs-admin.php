<?php
/**
 * Tasca 2 · Panell de configuració dins de l'administració de WordPress.
 *
 * Seguretat aplicada:
 *  - capacitat manage_options (només administradors) a totes les pàgines i accions;
 *  - Settings API: WordPress gestiona el nonce del formulari i crida la nostra
 *    funció de sanejament (ECS_Settings::sanitize) abans de desar;
 *  - accions pròpies (provar connexió, reprocessar) amb nonce i check_admin_referer;
 *  - tota sortida escapada amb esc_html / esc_attr / esc_textarea.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ECS_Admin {

	private const CAP  = 'manage_options';
	private const SLUG = 'elitecar-sentiment';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_ecs_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_ecs_reprocess', array( __CLASS__, 'reprocess' ) );
		add_action( 'admin_post_ecs_reset_prompts', array( __CLASS__, 'reset_prompts' ) );
		add_filter( 'manage_edit-comments_columns', array( __CLASS__, 'comments_column' ) );
		add_action( 'manage_comments_custom_column', array( __CLASS__, 'comments_column_value' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( ECS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		$hook = add_menu_page(
			__( 'Elite CAR · Sentiment', 'elitecar-sentiment' ),
			__( 'Sentiment IA', 'elitecar-sentiment' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_settings' ),
			'dashicons-format-chat',
			26
		);
		add_submenu_page( self::SLUG, __( 'Configuració', 'elitecar-sentiment' ), __( 'Configuració', 'elitecar-sentiment' ), self::CAP, self::SLUG, array( __CLASS__, 'render_settings' ) );
		$log = add_submenu_page( self::SLUG, __( 'Registres', 'elitecar-sentiment' ), __( 'Registres', 'elitecar-sentiment' ), self::CAP, self::SLUG . '-log', array( __CLASS__, 'render_log' ) );

		add_action( 'load-' . $hook, array( __CLASS__, 'help_tabs' ) );
		add_action( 'load-' . $log, array( __CLASS__, 'help_tabs' ) );
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Configuració', 'elitecar-sentiment' ) . '</a>' );
		return $links;
	}

	/* ------------------------------------------------------------------ */
	/* Registre dels camps amb la Settings API                             */
	/* ------------------------------------------------------------------ */

	public static function register(): void {
		register_setting(
			'ecs_settings_group',
			ECS_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'ECS_Settings', 'sanitize' ),
				'default'           => ECS_Settings::defaults(),
			)
		);

		add_settings_section( 'ecs_general', __( 'Funcionament', 'elitecar-sentiment' ), '__return_false', self::SLUG );
		add_settings_section( 'ecs_ai', __( "Servei d'IA (Ollama)", 'elitecar-sentiment' ), '__return_false', self::SLUG );
		add_settings_section( 'ecs_prompts', __( 'Prompts', 'elitecar-sentiment' ), array( __CLASS__, 'prompts_intro' ), self::SLUG );
		add_settings_section( 'ecs_reply', __( 'Publicació de la resposta', 'elitecar-sentiment' ), '__return_false', self::SLUG );

		$f = array(
			// clau, títol, secció, tipus, ajuda
			array( 'enabled', __( 'Activar anàlisi', 'elitecar-sentiment' ), 'ecs_general', 'checkbox', __( "Si està desmarcat, els comentaris es publiquen sense capturar-se ni analitzar-se.", 'elitecar-sentiment' ) ),
			array( 'sentiments', __( 'Llista de sentiments', 'elitecar-sentiment' ), 'ecs_general', 'textarea_small', __( "Una etiqueta per línia (de 2 a 15). El model només podrà triar-ne una d'aquestes.", 'elitecar-sentiment' ) ),
			array( 'fallback', __( 'Etiqueta de reserva', 'elitecar-sentiment' ), 'ecs_general', 'text', __( "S'aplica si la resposta del model no coincideix amb cap etiqueta. Ha de ser de la llista.", 'elitecar-sentiment' ) ),
			array( 'min_chars', __( 'Longitud mínima', 'elitecar-sentiment' ), 'ecs_general', 'number', __( 'Els comentaris més curts (p. ex. "ok") es desen però no s\'envien al model.', 'elitecar-sentiment' ) ),
			array( 'api_url', __( 'URL de l\'API (api_url)', 'elitecar-sentiment' ), 'ecs_ai', 'url', __( "Endpoint /api/generate d'Ollama. A Docker, el nom del servei: http://ollama:11434/api/generate", 'elitecar-sentiment' ) ),
			array( 'model', __( 'Model', 'elitecar-sentiment' ), 'ecs_ai', 'text', __( 'Nom exacte a Ollama, p. ex. qwen3:0.6b, llama3.2:1b o gemma2:2b. Ha d\'estar descarregat (ollama pull).', 'elitecar-sentiment' ) ),
			array( 'timeout', __( 'Temps màxim (s)', 'elitecar-sentiment' ), 'ecs_ai', 'number', __( "Segons d'espera per crida (5-180). En CPU sense GPU, un model d'1B pot trigar 5-20 s.", 'elitecar-sentiment' ) ),
			array( 'temperature', __( 'Temperatura', 'elitecar-sentiment' ), 'ecs_ai', 'number_step', __( '0 = respostes deterministes; 1 = més variades. Per classificar convé un valor baix.', 'elitecar-sentiment' ) ),
			array( 'structured_output', __( 'Sortida estructurada', 'elitecar-sentiment' ), 'ecs_ai', 'checkbox', __( "Obliga el model a respondre en JSON amb una etiqueta de la llista (paràmetre format d'Ollama). Recomanat.", 'elitecar-sentiment' ) ),
			array( 'prompt_sentiment', __( "Prompt d'anàlisi de sentiment", 'elitecar-sentiment' ), 'ecs_prompts', 'textarea', __( 'Marcadors obligatoris: {llista_sentiments} i {text_usuari}.', 'elitecar-sentiment' ) ),
			array( 'prompt_reply', __( 'Prompt de generació de resposta', 'elitecar-sentiment' ), 'ecs_prompts', 'textarea', __( 'Marcadors obligatoris: {sentiment} i {text_usuari}. La resposta es retalla sempre a 200 caràcters.', 'elitecar-sentiment' ) ),
			array( 'bot_name', __( 'Autor de la resposta', 'elitecar-sentiment' ), 'ecs_reply', 'text', __( 'Nom que es mostra com a autor del comentari automàtic.', 'elitecar-sentiment' ) ),
			array( 'show_badge', __( 'Mostrar etiqueta al frontal', 'elitecar-sentiment' ), 'ecs_reply', 'checkbox', __( 'Indica al visitant que és una resposta automàtica i quin sentiment s\'ha detectat.', 'elitecar-sentiment' ) ),
			array( 'publish_on_error', __( 'Resposta si falla la IA', 'elitecar-sentiment' ), 'ecs_reply', 'checkbox', __( 'Si Ollama no respon, publica el missatge de cortesia de sota en lloc de no respondre.', 'elitecar-sentiment' ) ),
			array( 'error_reply', __( 'Missatge de cortesia', 'elitecar-sentiment' ), 'ecs_reply', 'textarea_small', __( 'Màxim 200 caràcters.', 'elitecar-sentiment' ) ),
		);

		foreach ( $f as $field ) {
			add_settings_field(
				'ecs_' . $field[0],
				$field[1],
				array( __CLASS__, 'render_field' ),
				self::SLUG,
				$field[2],
				array( 'key' => $field[0], 'type' => $field[3], 'help' => $field[4], 'label_for' => 'ecs_' . $field[0] )
			);
		}
	}

	public static function prompts_intro(): void {
		echo '<p>' . esc_html__( 'El text entre claus es substitueix abans d\'enviar el prompt al model. Si deseu un prompt sense els marcadors obligatoris, es manté l\'anterior.', 'elitecar-sentiment' ) . '</p>';
	}

	/** Pinta un camp segons el tipus. */
	public static function render_field( array $args ): void {
		$key   = $args['key'];
		$value = ECS_Settings::get( $key );
		$name  = ECS_Settings::OPTION . '[' . $key . ']';
		$id    = 'ecs_' . $key;

		switch ( $args['type'] ) {
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s /> %s</label>', esc_attr( $id ), esc_attr( $name ), checked( 1, (int) $value, false ), esc_html__( 'Sí', 'elitecar-sentiment' ) );
				break;
			case 'textarea':
				printf( '<textarea id="%s" name="%s" rows="14" class="large-text code">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			case 'textarea_small':
				printf( '<textarea id="%s" name="%s" rows="5" class="regular-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			case 'number':
				printf( '<input type="number" id="%s" name="%s" value="%s" class="small-text" min="1" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			case 'number_step':
				printf( '<input type="number" id="%s" name="%s" value="%s" class="small-text" min="0" max="1" step="0.05" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			case 'url':
				printf( '<input type="url" id="%s" name="%s" value="%s" class="regular-text code" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			default:
				printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
		}
		if ( ! empty( $args['help'] ) ) {
			echo '<p class="description">' . esc_html( $args['help'] ) . '</p>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Pàgina de configuració                                              */
	/* ------------------------------------------------------------------ */

	public static function render_settings(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$notice = isset( $_GET['ecs_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['ecs_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$detail = get_transient( 'ecs_notice_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Elite CAR · Anàlisi de sentiment', 'elitecar-sentiment' ); ?></h1>
			<p><?php esc_html_e( "Cada comentari nou es desa, se n'analitza el sentiment amb el model local i es publica una resposta automàtica de 200 caràcters com a màxim. Cap text surt de la infraestructura d'Elite CAR.", 'elitecar-sentiment' ); ?></p>

			<?php
			// Les pàgines de menú propi no mostren els avisos de validació automàticament.
			settings_errors( ECS_Settings::OPTION );
			?>
			<?php if ( $notice && $detail ) : ?>
				<div class="notice notice-<?php echo 'ok' === $notice ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( (string) $detail ); ?></p></div>
				<?php delete_transient( 'ecs_notice_' . get_current_user_id() ); ?>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:1em 0">
				<input type="hidden" name="action" value="ecs_test_connection" />
				<?php wp_nonce_field( 'ecs_test_connection' ); ?>
				<?php submit_button( __( 'Provar connexió amb Ollama', 'elitecar-sentiment' ), 'secondary', 'ecs_test', false ); ?>
				<span class="description"><?php esc_html_e( "Comprova que l'URL respon i que el model configurat està descarregat (amb els valors desats).", 'elitecar-sentiment' ); ?></span>
			</form>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'ecs_settings_group' );
				do_settings_sections( self::SLUG );
				submit_button( __( 'Desar la configuració', 'elitecar-sentiment' ) );
				?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ecs_reset_prompts" />
				<?php wp_nonce_field( 'ecs_reset_prompts' ); ?>
				<?php submit_button( __( 'Restaurar els prompts per defecte', 'elitecar-sentiment' ), 'link', 'ecs_reset', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Ajuda contextual a la pestanya "Ajuda" de la part superior de la pantalla. */
	public static function help_tabs(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'ecs_flow',
				'title'   => __( 'Com funciona', 'elitecar-sentiment' ),
				'content' => '<p>' . esc_html__( '1) Un usuari publica un comentari. 2) El plugin en desa el text (màx. 500 caràcters) a la taula pròpia. 3) Envia el text i la llista de sentiments a Ollama i desa l\'etiqueta. 4) Demana una resposta de màx. 200 caràcters adaptada al sentiment, la desa i la publica com a resposta al comentari.', 'elitecar-sentiment' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'ecs_models',
				'title'   => __( 'Triar el model', 'elitecar-sentiment' ),
				'content' => '<p>' . esc_html__( 'Models petits (0,5-2B paràmetres) funcionen en CPU amb 2-4 GB de RAM. Com més gran, més encert però més latència. Per descarregar-ne un al servidor: docker exec ollama ollama pull <model>.', 'elitecar-sentiment' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'ecs_errors',
				'title'   => __( 'Errors i reprocés', 'elitecar-sentiment' ),
				'content' => '<p>' . esc_html__( 'Si Ollama no respon, el registre queda en estat "error" amb el motiu. Quan el servei torni a funcionar, es pot reprocessar des de la pàgina Registres sense duplicar la resposta.', 'elitecar-sentiment' ) . '</p>',
			)
		);
		$screen->set_help_sidebar( '<p><strong>' . esc_html__( 'Privacitat', 'elitecar-sentiment' ) . '</strong></p><p>' . esc_html__( 'El model s\'executa en servidors propis. No es desa el correu ni la IP de l\'autor a la taula del plugin.', 'elitecar-sentiment' ) . '</p>' );
	}

	/* ------------------------------------------------------------------ */
	/* Accions                                                              */
	/* ------------------------------------------------------------------ */

	private static function redirect( string $page, string $type, string $message ): void {
		set_transient( 'ecs_notice_' . get_current_user_id(), $message, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . '&ecs_notice=' . $type ) );
		exit;
	}

	public static function test_connection(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sense permisos.', 'elitecar-sentiment' ), 403 );
		}
		check_admin_referer( 'ecs_test_connection' );

		$check = ( new ECS_Ollama_Client() )->check();
		$msg   = $check['message'];
		if ( $check['models'] ) {
			$msg .= ' · ' . __( 'Models instal·lats:', 'elitecar-sentiment' ) . ' ' . implode( ', ', $check['models'] );
		}
		self::redirect( self::SLUG, $check['ok'] ? 'ok' : 'error', $msg );
	}

	public static function reset_prompts(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sense permisos.', 'elitecar-sentiment' ), 403 );
		}
		check_admin_referer( 'ecs_reset_prompts' );

		$all                     = ECS_Settings::all();
		$all['prompt_sentiment'] = ECS_Settings::default_sentiment_prompt();
		$all['prompt_reply']     = ECS_Settings::default_reply_prompt();
		// Desem directament per no passar pel sanejament del formulari (els valors per defecte ja són vàlids).
		remove_filter( 'sanitize_option_' . ECS_Settings::OPTION, array( 'ECS_Settings', 'sanitize' ) );
		update_option( ECS_Settings::OPTION, $all );
		self::redirect( self::SLUG, 'ok', __( 'Prompts restaurats.', 'elitecar-sentiment' ) );
	}

	public static function reprocess(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sense permisos.', 'elitecar-sentiment' ), 403 );
		}
		$id = isset( $_POST['row'] ) ? absint( $_POST['row'] ) : 0;
		check_admin_referer( 'ecs_reprocess_' . $id );

		@set_time_limit( (int) ECS_Settings::get( 'timeout' ) * 2 + 30 ); // phpcs:ignore
		$status = $id ? ECS_Processor::process( $id ) : ECS_DB::STATUS_ERROR;
		$row    = ECS_DB::get( $id );
		$msg    = sprintf( __( 'Registre %1$d reprocessat: %2$s', 'elitecar-sentiment' ), $id, $status );
		if ( $row && $row['error_message'] ) {
			$msg .= ' · ' . $row['error_message'];
		}
		self::redirect( self::SLUG . '-log', ECS_DB::STATUS_REPLIED === $status ? 'ok' : 'error', $msg );
	}

	/* ------------------------------------------------------------------ */
	/* Pàgina de registres                                                  */
	/* ------------------------------------------------------------------ */

	public static function render_log(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$rows     = ECS_DB::latest( 50, $status );
		$counts   = ECS_DB::counts_by_sentiment();
		$notice   = isset( $_GET['ecs_notice'] ) ? sanitize_key( wp_unslash( $_GET['ecs_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$detail   = get_transient( 'ecs_notice_' . get_current_user_id() );
		$statuses = array( '', ECS_DB::STATUS_REPLIED, ECS_DB::STATUS_ANALYSED, ECS_DB::STATUS_ERROR, ECS_DB::STATUS_SKIPPED, ECS_DB::STATUS_PENDING );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( "Registres d'anàlisi", 'elitecar-sentiment' ); ?></h1>

			<?php if ( $notice && $detail ) : ?>
				<div class="notice notice-<?php echo 'ok' === $notice ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( (string) $detail ); ?></p></div>
				<?php delete_transient( 'ecs_notice_' . get_current_user_id() ); ?>
			<?php endif; ?>

			<?php if ( $counts ) : ?>
				<p><strong><?php esc_html_e( 'Resum per sentiment:', 'elitecar-sentiment' ); ?></strong>
				<?php
				$parts = array();
				foreach ( $counts as $label => $n ) {
					$parts[] = esc_html( $label ) . ' (' . (int) $n . ')';
				}
				echo implode( ' · ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput -- ja escapat
				?>
				</p>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php foreach ( $statuses as $i => $st ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-log' . ( $st ? '&status=' . $st : '' ) ) ); ?>" <?php echo $st === $status ? 'class="current"' : ''; ?>><?php echo esc_html( $st ? $st : __( 'tots', 'elitecar-sentiment' ) ); ?></a><?php echo $i < count( $statuses ) - 1 ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>

			<table class="widefat striped" style="margin-top:1em">
				<thead><tr>
					<th>#</th><th><?php esc_html_e( 'Data (UTC)', 'elitecar-sentiment' ); ?></th><th><?php esc_html_e( 'Comentari', 'elitecar-sentiment' ); ?></th>
					<th><?php esc_html_e( 'Text capturat', 'elitecar-sentiment' ); ?></th><th><?php esc_html_e( 'Sentiment', 'elitecar-sentiment' ); ?></th>
					<th><?php esc_html_e( 'Resposta publicada', 'elitecar-sentiment' ); ?></th><th><?php esc_html_e( 'Estat', 'elitecar-sentiment' ); ?></th>
					<th><?php esc_html_e( 'Temps (ms)', 'elitecar-sentiment' ); ?></th><th><?php esc_html_e( 'Node', 'elitecar-sentiment' ); ?></th><th></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="10"><?php esc_html_e( 'Encara no hi ha cap comentari capturat.', 'elitecar-sentiment' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo (int) $r['id']; ?></td>
						<td><?php echo esc_html( (string) $r['created_at'] ); ?></td>
						<td><a href="<?php echo esc_url( (string) get_comment_link( (int) $r['comment_id'] ) ); ?>">#<?php echo (int) $r['comment_id']; ?></a></td>
						<td style="max-width:28em"><?php echo esc_html( (string) $r['text_captured'] ); ?>
							<br><small><?php echo esc_html( sprintf( '%d/%d car.%s', mb_strlen( (string) $r['text_captured'], 'UTF-8' ), ECS_MAX_INPUT_CHARS, $r['truncated'] ? ' · retallat (original ' . (int) $r['original_length'] . ')' : '' ) ); ?></small></td>
						<td><strong><?php echo esc_html( (string) $r['sentiment'] ); ?></strong>
							<?php if ( $r['sentiment_fallback'] ) : ?><br><small><?php esc_html_e( 'reserva', 'elitecar-sentiment' ); ?></small><?php endif; ?>
							<?php if ( $r['sentiment_raw'] ) : ?><br><small title="<?php esc_attr_e( 'Sortida literal del model', 'elitecar-sentiment' ); ?>"><code><?php echo esc_html( (string) $r['sentiment_raw'] ); ?></code></small><?php endif; ?></td>
						<td style="max-width:24em"><?php echo esc_html( (string) $r['reply_text'] ); ?>
							<?php if ( $r['reply_text'] ) : ?><br><small><?php echo esc_html( mb_strlen( (string) $r['reply_text'], 'UTF-8' ) . '/' . ECS_MAX_REPLY_CHARS . ' car.' ); ?></small><?php endif; ?></td>
						<td><?php echo esc_html( (string) $r['status'] ); ?>
							<?php if ( $r['error_message'] ) : ?><br><small style="color:#b32d2e"><?php echo esc_html( (string) $r['error_message'] ); ?></small><?php endif; ?></td>
						<td><?php echo esc_html( trim( ( $r['sentiment_ms'] ? 'S ' . $r['sentiment_ms'] : '' ) . ' ' . ( $r['reply_ms'] ? 'R ' . $r['reply_ms'] : '' ) ) ); ?><br><small><?php echo esc_html( (string) $r['model'] ); ?></small></td>
						<td><?php echo esc_html( (string) $r['node'] ); ?></td>
						<td>
							<?php if ( in_array( $r['status'], array( ECS_DB::STATUS_ERROR, ECS_DB::STATUS_ANALYSED, ECS_DB::STATUS_PENDING ), true ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="ecs_reprocess" />
								<input type="hidden" name="row" value="<?php echo (int) $r['id']; ?>" />
								<?php wp_nonce_field( 'ecs_reprocess_' . (int) $r['id'] ); ?>
								<button class="button button-small"><?php esc_html_e( 'Reprocessar', 'elitecar-sentiment' ); ?></button>
							</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Es mostren els 50 registres més recents. S = temps de l\'anàlisi, R = temps de la resposta. Node = servidor CMS que ha atès la petició.', 'elitecar-sentiment' ); ?></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Columna "Sentiment" a la llista de comentaris                        */
	/* ------------------------------------------------------------------ */

	public static function comments_column( array $columns ): array {
		$columns['ecs_sentiment'] = __( 'Sentiment', 'elitecar-sentiment' );
		return $columns;
	}

	public static function comments_column_value( string $column, $comment_id ): void {
		if ( 'ecs_sentiment' !== $column ) {
			return;
		}
		if ( get_comment_meta( (int) $comment_id, ECS_Processor::REPLY_META, true ) ) {
			echo '<em>' . esc_html__( 'resposta automàtica', 'elitecar-sentiment' ) . '</em>';
			return;
		}
		$row = ECS_DB::get_by_comment( (int) $comment_id );
		echo $row ? esc_html( (string) ( $row['sentiment'] ?: $row['status'] ) ) : '—';
	}
}
