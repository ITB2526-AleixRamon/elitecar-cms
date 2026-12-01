<?php
/**
 * Desinstal·lació: només en ESBORRAR el plugin, no en desactivar-lo (desactivar-lo
 * una estona no ha de fer perdre l'històric d'anàlisis).
 *
 * Les respostes ja publicades es queden: són contingut del lloc i un moderador
 * les pot esborrar des de Comentaris si cal.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'elitecar_sentiments' ); // phpcs:ignore WordPress.DB
delete_option( 'elitecar_ajustos' );
delete_option( 'elitecar_db_version' );
