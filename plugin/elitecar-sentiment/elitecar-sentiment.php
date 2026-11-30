<?php
/**
 * Plugin Name:       Elite CAR · Anàlisi de sentiment
 * Description:       Captura els comentaris nous, n'analitza el sentiment amb un model local (Ollama) i publica una resposta automàtica de 200 caràcters com a màxim.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Grup 26 · ASIXc2 · ITB (Eduardo Perales, Steven Ramírez, Aleix Ramon)
 * License:           GPL-2.0-or-later
 * Text Domain:       elitecar-sentiment
 *
 * Punt d'entrada del plugin. Aquí només es defineixen constants, es carreguen
 * les classes i es connecten als hooks de WordPress. La lògica viu a includes/.
 */

// Si algú crida el fitxer directament (fora de WordPress), no fem res.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECS_VERSION', '1.0.0' );
define( 'ECS_DB_VERSION', '1.0.0' );
define( 'ECS_FILE', __FILE__ );
define( 'ECS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECS_URL', plugin_dir_url( __FILE__ ) );

// Límits de l'enunciat (Tasca 1: 500 caràcters, Tasca 4: 200 caràcters).
define( 'ECS_MAX_INPUT_CHARS', 500 );
define( 'ECS_MAX_REPLY_CHARS', 200 );

require_once ECS_DIR . 'includes/class-ecs-text.php';
require_once ECS_DIR . 'includes/class-ecs-settings.php';
require_once ECS_DIR . 'includes/class-ecs-db.php';
require_once ECS_DIR . 'includes/class-ecs-ollama-client.php';
require_once ECS_DIR . 'includes/class-ecs-processor.php';
require_once ECS_DIR . 'includes/class-ecs-capture.php';
require_once ECS_DIR . 'includes/class-ecs-frontend.php';

if ( is_admin() ) {
	require_once ECS_DIR . 'admin/class-ecs-admin.php';
}

/*
 * Activació: crea la taula pròpia i desa la configuració per defecte.
 * També es crida des de plugins_loaded (vegeu més avall) perquè, si la imatge
 * Docker activa el plugin amb WP-CLI o s'actualitza la versió, la taula
 * sempre quedi creada i al dia.
 */
register_activation_hook( __FILE__, array( 'ECS_DB', 'install' ) );

add_action(
	'plugins_loaded',
	static function () {
		ECS_DB::maybe_upgrade();
		ECS_Settings::init();
		ECS_Capture::init();
		ECS_Frontend::init();
		if ( is_admin() ) {
			ECS_Admin::init();
		}
	}
);
