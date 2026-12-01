<?php
/**
 * TASCA 2 · Panell de configuració dins de l'administració de WordPress.
 *
 * Seguretat:
 *  - capacitat manage_options (només administradors) a pàgines i accions;
 *  - Settings API: WordPress posa el nonce al formulari i crida
 *    elitecar_validar_ajustos() abans de desar;
 *  - accions pròpies (provar connexió, restaurar prompts) amb nonce propi;
 *  - tota la sortida escapada (esc_html, esc_attr, esc_textarea).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ELITECAR_CAP  = 'manage_options';
const ELITECAR_SLUG = 'elitecar-ia';

function elitecar_admin_menu(): void {
	$registres = add_menu_page(
		__( 'Elite CAR · Sentiment IA', 'elitecar-sentiment' ),
		__( 'Sentiment IA', 'elitecar-sentiment' ),
		ELITECAR_CAP,
		ELITECAR_SLUG,
		'elitecar_pagina_registres',
		'dashicons-format-chat',
		26
	);
	add_submenu_page( ELITECAR_SLUG, __( 'Comentaris analitzats', 'elitecar-sentiment' ), __( 'Comentaris analitzats', 'elitecar-sentiment' ), ELITECAR_CAP, ELITECAR_SLUG, 'elitecar_pagina_registres' );
	$ajustos = add_submenu_page( ELITECAR_SLUG, __( 'Configuració', 'elitecar-sentiment' ), __( 'Configuració', 'elitecar-sentiment' ), ELITECAR_CAP, ELITECAR_SLUG . '-ajustos', 'elitecar_pagina_ajustos' );

	foreach ( array( $registres, $ajustos ) as $hook ) {
		add_action( 'load-' . $hook, 'elitecar_ajuda_contextual' );
	}
}

function elitecar_admin_estils( string $hook ): void {
	if ( false !== strpos( $hook, ELITECAR_SLUG ) || 'index.php' === $hook || 'edit-comments.php' === $hook ) {
		wp_enqueue_style( 'elitecar-admin', ELITECAR_URL . 'assets/elitecar.css', array(), ELITECAR_VERSION );
	}
}

function elitecar_enllacos_plugin( array $links ): array {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . ELITECAR_SLUG . '-ajustos' ) ) . '">' . esc_html__( 'Configuració', 'elitecar-sentiment' ) . '</a>' );
	return $links;
}

/* --------------------------------------------------------------------------
 * Registre dels camps (Settings API)
 * ------------------------------------------------------------------------ */

function elitecar_registrar_ajustos(): void {
	register_setting(
		'elitecar_grup',
		ELITECAR_OPCIO,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'elitecar_validar_ajustos',
			'default'           => elitecar_ajustos_per_defecte(),
		)
	);

	$seccions = array(
		'general'  => __( '1 · Funcionament', 'elitecar-sentiment' ),
		'etiq'     => __( '2 · Sentiments i significat per al negoci', 'elitecar-sentiment' ),
		'ia'       => __( "3 · Servei d'IA (Ollama)", 'elitecar-sentiment' ),
		'prompts'  => __( '4 · Prompts', 'elitecar-sentiment' ),
		'resposta' => __( '5 · Resposta publicada', 'elitecar-sentiment' ),
	);
	foreach ( $seccions as $id => $titol ) {
		add_settings_section( 'elitecar_' . $id, $titol, 'prompts' === $id ? 'elitecar_intro_prompts' : '__return_false', ELITECAR_SLUG );
	}

	// clau => [títol, secció, tipus, ajuda]
	$camps = array(
		'activat'           => array( __( 'Analitzar comentaris nous', 'elitecar-sentiment' ), 'general', 'checkbox', __( 'Desmarcat, els comentaris es publiquen sense capturar-se.', 'elitecar-sentiment' ) ),
		'mode'              => array( __( 'Quan es processa', 'elitecar-sentiment' ), 'general', 'mode', '' ),
		'min_chars'         => array( __( 'Longitud mínima', 'elitecar-sentiment' ), 'general', 'number', __( 'Els comentaris més curts ("ok", "?") es desen però no s\'envien al model.', 'elitecar-sentiment' ) ),
		'sentiments'        => array( __( 'Llista de sentiments', 'elitecar-sentiment' ), 'etiq', 'textarea_mid', __( 'Una etiqueta per línia (2-12). Opcionalment, «etiqueta: què vol dir» perquè el model l\'entengui millor. També s\'accepta el format [\'alegria\', \'malestar\'].', 'elitecar-sentiment' ) ),
		'reserva'           => array( __( 'Etiqueta de reserva', 'elitecar-sentiment' ), 'etiq', 'text', __( 'Si el model respon una cosa que no és a la llista, es desa aquesta (i queda marcat).', 'elitecar-sentiment' ) ),
		'alerta'            => array( __( 'Requereixen seguiment', 'elitecar-sentiment' ), 'etiq', 'textarea_small', __( "Etiquetes que l'escriptori destaca perquè algú de l'equip contacti l'usuari.", 'elitecar-sentiment' ) ),
		'tons'              => array( __( 'To de la resposta per sentiment', 'elitecar-sentiment' ), 'etiq', 'textarea_mid', __( '«etiqueta: to». Al prompt de resposta només s\'hi posa el to del sentiment detectat ({to_resposta}).', 'elitecar-sentiment' ) ),
		'api_url'           => array( __( "URL de l'API (api_url)", 'elitecar-sentiment' ), 'ia', 'url', __( 'Endpoint /api/generate. Dins de Docker Compose, el nom del servei: http://ollama:11434/api/generate', 'elitecar-sentiment' ) ),
		'model'             => array( __( 'Model', 'elitecar-sentiment' ), 'ia', 'model', __( "Nom exacte a Ollama. Ha d'estar descarregat: docker compose exec ollama ollama pull <model>", 'elitecar-sentiment' ) ),
		'timeout'           => array( __( 'Temps màxim per crida (s)', 'elitecar-sentiment' ), 'ia', 'number', __( 'De 5 a 170. En CPU, un model d\'1B tarda entre 3 i 20 s.', 'elitecar-sentiment' ) ),
		'temperature'       => array( __( 'Temperatura', 'elitecar-sentiment' ), 'ia', 'number_step', __( '0 = sempre la mateixa resposta; 1 = més variada. Per classificar convé un valor baix.', 'elitecar-sentiment' ) ),
		'structured_output' => array( __( 'Sortida estructurada', 'elitecar-sentiment' ), 'ia', 'checkbox', __( "Obliga el model a respondre un JSON amb una etiqueta de la llista (paràmetre format d'Ollama). Recomanat.", 'elitecar-sentiment' ) ),
		'prompt_sentiment'  => array( __( "Prompt d'anàlisi", 'elitecar-sentiment' ), 'prompts', 'textarea', __( 'Obligatoris: {llista_sentiments} i {text_usuari}. Opcionals: {guia_sentiments} i {reserva}.', 'elitecar-sentiment' ) ),
		'prompt_reply'      => array( __( 'Prompt de resposta', 'elitecar-sentiment' ), 'prompts', 'textarea', __( 'Obligatoris: {sentiment} i {text_usuari}. Opcional: {to_resposta}. La resposta es retalla sempre a 200 caràcters.', 'elitecar-sentiment' ) ),
		'bot_name'          => array( __( 'Autor de la resposta', 'elitecar-sentiment' ), 'resposta', 'text', __( 'Nom que es veu com a autor del comentari automàtic.', 'elitecar-sentiment' ) ),
		'show_badge'        => array( __( 'Etiqueta al frontal', 'elitecar-sentiment' ), 'resposta', 'checkbox', __( 'Indica al visitant que és una resposta automàtica i quin to s\'ha detectat.', 'elitecar-sentiment' ) ),
		'publish_on_error'  => array( __( 'Si la IA no respon', 'elitecar-sentiment' ), 'resposta', 'checkbox', __( 'Publica el missatge de cortesia de sota en lloc de deixar el comentari sense resposta.', 'elitecar-sentiment' ) ),
		'error_reply'       => array( __( 'Missatge de cortesia', 'elitecar-sentiment' ), 'resposta', 'textarea_small', __( 'Màxim 200 caràcters.', 'elitecar-sentiment' ) ),
	);
	foreach ( $camps as $clau => $c ) {
		add_settings_field( 'elitecar_' . $clau, $c[0], 'elitecar_pintar_camp', ELITECAR_SLUG, 'elitecar_' . $c[1], array( 'clau' => $clau, 'tipus' => $c[2], 'ajuda' => $c[3], 'label_for' => 'elitecar_' . $clau ) );
	}
}

function elitecar_intro_prompts(): void {
	echo '<p>' . esc_html__( "El text entre claus se substitueix abans d'enviar el prompt. Si es desa un prompt sense els marcadors obligatoris, es manté l'anterior.", 'elitecar-sentiment' ) . '</p>';
}

/** Pinta un camp segons el tipus. */
function elitecar_pintar_camp( array $a ): void {
	$valor = elitecar_ajust( $a['clau'] );
	$nom   = ELITECAR_OPCIO . '[' . $a['clau'] . ']';
	$id    = 'elitecar_' . $a['clau'];

	switch ( $a['tipus'] ) {
		case 'checkbox':
			printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s /> %s</label>', esc_attr( $id ), esc_attr( $nom ), checked( 1, (int) $valor, false ), esc_html__( 'Sí', 'elitecar-sentiment' ) );
			break;
		case 'mode':
			$opcions = array(
				'segon_pla' => __( 'En segon pla (recomanat): el visitant no espera el model; la resposta apareix uns segons després.', 'elitecar-sentiment' ),
				'sincron'   => __( 'Al moment: la pàgina espera les dues crides i, en carregar, la resposta ja hi és (útil per a la demo).', 'elitecar-sentiment' ),
			);
			foreach ( $opcions as $v => $text ) {
				printf( '<label style="display:block;margin-bottom:4px"><input type="radio" name="%s" value="%s" %s /> %s</label>', esc_attr( $nom ), esc_attr( $v ), checked( $v, $valor, false ), esc_html( $text ) );
			}
			if ( ! function_exists( 'fastcgi_finish_request' ) ) {
				echo '<p class="description">' . esc_html__( 'Aquest servidor no fa servir PHP-FPM: sempre es processa al moment.', 'elitecar-sentiment' ) . '</p>';
			}
			break;
		case 'textarea':
			printf( '<textarea id="%s" name="%s" rows="16" class="large-text code">%s</textarea>', esc_attr( $id ), esc_attr( $nom ), esc_textarea( (string) $valor ) );
			break;
		case 'textarea_mid':
			printf( '<textarea id="%s" name="%s" rows="6" class="large-text">%s</textarea>', esc_attr( $id ), esc_attr( $nom ), esc_textarea( (string) $valor ) );
			break;
		case 'textarea_small':
			printf( '<textarea id="%s" name="%s" rows="3" class="regular-text">%s</textarea>', esc_attr( $id ), esc_attr( $nom ), esc_textarea( (string) $valor ) );
			break;
		case 'number':
			printf( '<input type="number" id="%s" name="%s" value="%s" class="small-text" min="1" />', esc_attr( $id ), esc_attr( $nom ), esc_attr( (string) $valor ) );
			break;
		case 'number_step':
			printf( '<input type="number" id="%s" name="%s" value="%s" class="small-text" min="0" max="1" step="0.05" />', esc_attr( $id ), esc_attr( $nom ), esc_attr( (string) $valor ) );
			break;
		case 'url':
			printf( '<input type="url" id="%s" name="%s" value="%s" class="regular-text code" />', esc_attr( $id ), esc_attr( $nom ), esc_attr( (string) $valor ) );
			break;
		case 'model':
			// datalist: suggeriments de l'enunciat, però es pot escriure qualsevol model.
			printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text code" list="elitecar-models" />', esc_attr( $id ), esc_attr( $nom ), esc_attr( (string) $valor ) );
			echo '<datalist id="elitecar-models"><option value="llama3.2:1b"><option value="qwen3:0.6b"><option value="gemma2:2b"></datalist>';
			break;
		default:
			printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text" />', esc_attr( $id ), esc_attr( $nom ), esc_attr( (string) $valor ) );
	}
	if ( '' !== $a['ajuda'] ) {
		echo '<p class="description">' . esc_html( $a['ajuda'] ) . '</p>';
	}
}

/* --------------------------------------------------------------------------
 * Pàgina de configuració
 * ------------------------------------------------------------------------ */

function elitecar_pagina_ajustos(): void {
	if ( ! current_user_can( ELITECAR_CAP ) ) {
		return;
	}
	?>
	<div class="wrap elitecar-wrap">
		<h1><?php esc_html_e( 'Sentiment IA · Configuració', 'elitecar-sentiment' ); ?></h1>
		<p class="elitecar-intro"><?php esc_html_e( "Cada comentari nou es desa, se n'analitza el to amb el model local i es publica una resposta de 200 caràcters com a màxim. Cap text surt dels servidors d'Elite CAR.", 'elitecar-sentiment' ); ?></p>

		<?php
		settings_errors( ELITECAR_OPCIO ); // els menús propis no mostren els avisos de validació sols
		elitecar_mostrar_avis();
		?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="elitecar-prova">
			<input type="hidden" name="action" value="elitecar_provar" />
			<?php wp_nonce_field( 'elitecar_provar' ); ?>
			<?php submit_button( __( 'Provar connexió amb Ollama', 'elitecar-sentiment' ), 'secondary', 'elitecar_provar', false ); ?>
			<span class="description"><?php esc_html_e( 'Fa servir els valors desats: URL i model.', 'elitecar-sentiment' ); ?></span>
		</form>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'elitecar_grup' );
			do_settings_sections( ELITECAR_SLUG );
			submit_button( __( 'Desar la configuració', 'elitecar-sentiment' ) );
			?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="elitecar_restaurar" />
			<?php wp_nonce_field( 'elitecar_restaurar' ); ?>
			<?php submit_button( __( 'Restaurar els prompts per defecte', 'elitecar-sentiment' ), 'link', 'elitecar_restaurar', false ); ?>
		</form>
	</div>
	<?php
}

/** Pestanya "Ajuda" (a dalt a la dreta): ajuda contextual sense sortir del panell. */
function elitecar_ajuda_contextual(): void {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$pestanyes = array(
		'flux'    => array( __( 'Com funciona', 'elitecar-sentiment' ), __( '1) Algú publica un comentari. 2) Se\'n desa el text (màx. 500 caràcters). 3) Ollama hi assigna una etiqueta de la llista. 4) Ollama escriu una resposta (màx. 200) amb el to d\'aquella etiqueta, que es desa i es publica com a resposta al comentari.', 'elitecar-sentiment' ) ),
		'model'   => array( __( 'Triar el model', 'elitecar-sentiment' ), __( 'Els models de 0,6 a 2B paràmetres funcionen en CPU amb 2-4 GB de RAM. Com més grans, més encert i més lents. Compareu-los amb tests/comparar-models.php abans de canviar el de producció.', 'elitecar-sentiment' ) ),
		'errors'  => array( __( 'Errors i reprocés', 'elitecar-sentiment' ), __( 'Si Ollama no respon, el comentari queda en estat «error» amb el motiu. Quan torni a funcionar, es reprocessa des de Comentaris analitzats sense duplicar la resposta.', 'elitecar-sentiment' ) ),
		'privacy' => array( __( 'Privacitat', 'elitecar-sentiment' ), __( "El model s'executa en servidors propis. La taula del plugin no desa ni el correu ni la IP de l'autor.", 'elitecar-sentiment' ) ),
	);
	foreach ( $pestanyes as $id => $p ) {
		$screen->add_help_tab( array( 'id' => 'elitecar_' . $id, 'title' => $p[0], 'content' => '<p>' . esc_html( $p[1] ) . '</p>' ) );
	}
}

/* --------------------------------------------------------------------------
 * Accions i avisos
 * ------------------------------------------------------------------------ */

/** Desa un avís per a la pàgina següent i hi redirigeix (patró Post/Redirect/Get). */
function elitecar_redirigir( string $pagina, bool $ok, string $missatge, array $args = array() ): void {
	set_transient( 'elitecar_avis_' . get_current_user_id(), array( $ok, $missatge ), 60 );
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $pagina ) ) );
	exit;
}

function elitecar_mostrar_avis(): void {
	$avis = get_transient( 'elitecar_avis_' . get_current_user_id() );
	if ( ! is_array( $avis ) ) {
		return;
	}
	delete_transient( 'elitecar_avis_' . get_current_user_id() );
	printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $avis[0] ? 'success' : 'error', esc_html( (string) $avis[1] ) );
}

function elitecar_comprovar_permis( string $nonce ): void {
	if ( ! current_user_can( ELITECAR_CAP ) ) {
		wp_die( esc_html__( 'No tens permís per fer això.', 'elitecar-sentiment' ), 403 );
	}
	check_admin_referer( $nonce );
}

function elitecar_accio_provar(): void {
	elitecar_comprovar_permis( 'elitecar_provar' );
	$r   = elitecar_ollama_comprovar( elitecar_ajustos() );
	$msg = $r['missatge'];
	if ( $r['models'] ) {
		$msg .= ' ' . __( 'Models descarregats:', 'elitecar-sentiment' ) . ' ' . implode( ', ', $r['models'] ) . '.';
	}
	elitecar_redirigir( ELITECAR_SLUG . '-ajustos', $r['ok'], $msg );
}

function elitecar_accio_restaurar(): void {
	elitecar_comprovar_permis( 'elitecar_restaurar' );
	$tots                     = elitecar_ajustos();
	$tots['prompt_sentiment'] = elitecar_prompt_sentiment_per_defecte();
	$tots['prompt_reply']     = elitecar_prompt_resposta_per_defecte();
	// Desem sense passar per la validació del formulari: els valors per defecte ja són vàlids.
	remove_filter( 'sanitize_option_' . ELITECAR_OPCIO, 'elitecar_validar_ajustos' );
	update_option( ELITECAR_OPCIO, $tots );
	elitecar_redirigir( ELITECAR_SLUG . '-ajustos', true, __( 'Prompts restaurats.', 'elitecar-sentiment' ) );
}
