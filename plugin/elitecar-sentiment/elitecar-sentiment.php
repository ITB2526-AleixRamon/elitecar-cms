<?php
/**
 * Plugin Name:       Elite CAR - Analizador de Sentimientos IA
 * Description:       Captura comentarios en el portal público de Elite CAR, analiza su sentimiento con Ollama y genera respuestas contextualizadas.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Grupo Elite CAR
 * License:           GPL-2.0-or-later
 * Text Domain:       elitecar-sentiment
 *
 * Punt d'entrada. Aquí només hi ha constants, la càrrega dels fitxers i la
 * connexió amb els hooks de WordPress. Cada fitxer d'includes/ correspon a una
 * tasca de l'enunciat, perquè el codi es pugui seguir amb l'enunciat al costat:
 *
 *   includes/tasca1-captura.php       Tasca 1 · captura del comentari i taula
 *   includes/tasca2-configuracio.php  Tasca 2 · paràmetres (pantalla a admin/ajustos.php)
 *   includes/tasca3-analisi.php       Tasca 3 · sentiment amb Ollama
 *   includes/tasca4-resposta.php      Tasca 4 · resposta i publicació
 *   includes/flux.php                 ordre 1 → 3 → 4 i gestió d'errors
 *
 * Historial: la v1.0.0 era la Tasca 1 (captura en estat 'pendiente'). La v1.1.0
 * hi afegeix les Tasques 2-4 sense canviar cap columna existent de la taula.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // ningú ha de poder executar el fitxer directament
}

define( 'ELITECAR_VERSION', '1.1.0' );
define( 'ELITECAR_DB_VERSION', '1.1.0' );
define( 'ELITECAR_FILE', __FILE__ );
define( 'ELITECAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'ELITECAR_URL', plugin_dir_url( __FILE__ ) );
define( 'ELITECAR_OPCIO', 'elitecar_ajustos' );

// Límits de l'enunciat: 500 caràcters capturats (Tasca 1), 200 de resposta (Tasca 4).
define( 'ELITECAR_MAX_TEXT', 500 );
define( 'ELITECAR_MAX_RESPOSTA', 200 );

// Tipus de comentari de les respostes automàtiques (ja el feia servir la v1.0.0).
define( 'ELITECAR_TIPUS_RESPOSTA', 'elitecar_ia_reply' );

// Valors de la columna estado (en castellà, com el 'pendiente' original de la taula).
define( 'ELITECAR_ESTAT_PENDENT', 'pendiente' );
define( 'ELITECAR_ESTAT_ANALITZAT', 'analizado' );
define( 'ELITECAR_ESTAT_RESPOST', 'respondido' );
define( 'ELITECAR_ESTAT_OMES', 'omitido' );
define( 'ELITECAR_ESTAT_ERROR', 'error' );

require_once ELITECAR_DIR . 'includes/text.php';
require_once ELITECAR_DIR . 'includes/tasca1-captura.php';
require_once ELITECAR_DIR . 'includes/tasca2-configuracio.php';
require_once ELITECAR_DIR . 'includes/ollama.php';
require_once ELITECAR_DIR . 'includes/tasca3-analisi.php';
require_once ELITECAR_DIR . 'includes/tasca4-resposta.php';
require_once ELITECAR_DIR . 'includes/flux.php';
require_once ELITECAR_DIR . 'includes/frontal.php';

// Activació: crea (o migra) la taula. Mateixa funció que a la v1.0.0.
register_activation_hook( __FILE__, 'elitecar_crear_tabla_sentimientos' );
add_action( 'plugins_loaded', 'elitecar_comprovar_esquema' );

// Tasca 1: captura. Prioritat 10, com a la v1.0.0.
add_action( 'comment_post', 'elitecar_capturar_comentario', 10, 3 );

// Tasques 3 i 4 en segon pla: s'executen quan la petició ja ha respost (vegeu flux.php).
add_action( 'shutdown', 'elitecar_processar_cua', 100 );

// Tasca 4: la resposta segueix l'estat de moderació de l'original.
add_action( 'transition_comment_status', 'elitecar_sincronitzar_moderacio', 10, 3 );

// Frontal.
add_filter( 'comment_text', 'elitecar_etiqueta_frontal', 20, 2 );
add_filter( 'comment_class', 'elitecar_classe_frontal', 10, 3 );
add_filter( 'comment_form_field_comment', 'elitecar_limit_formulari' );
add_action( 'wp_enqueue_scripts', 'elitecar_estils_frontal' );

// Administració (Tasca 2 i panell de resultats).
if ( is_admin() ) {
	require_once ELITECAR_DIR . 'admin/ajustos.php';
	require_once ELITECAR_DIR . 'admin/registres.php';
	require_once ELITECAR_DIR . 'admin/escriptori.php';

	add_action( 'admin_menu', 'elitecar_admin_menu' );
	add_action( 'admin_init', 'elitecar_registrar_ajustos' );
	add_action( 'admin_enqueue_scripts', 'elitecar_admin_estils' );
	add_action( 'wp_dashboard_setup', 'elitecar_registrar_widget' );
	add_action( 'admin_post_elitecar_provar', 'elitecar_accio_provar' );
	add_action( 'admin_post_elitecar_restaurar', 'elitecar_accio_restaurar' );
	add_action( 'admin_post_elitecar_reprocessar', 'elitecar_accio_reprocessar' );
	add_action( 'admin_post_elitecar_pendents', 'elitecar_accio_pendents' );
	add_filter( 'manage_edit-comments_columns', 'elitecar_columna_comentaris' );
	add_action( 'manage_comments_custom_column', 'elitecar_valor_columna', 10, 2 );
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'elitecar_enllacos_plugin' );
}
