<?php
/**
 * Desinstal·lació: s'esborren la taula i les opcions del plugin.
 * Només s'executa en ESBORRAR el plugin, no en desactivar-lo, perquè desactivar-lo
 * temporalment no ha de fer perdre l'històric d'anàlisis.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'elitecar_sentiment' ); // phpcs:ignore
delete_option( 'ecs_settings' );
delete_option( 'ecs_db_version' );
