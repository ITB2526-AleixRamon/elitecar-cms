<?php
/**
 * Plugin "must-use" de la imatge Docker d'Elite CAR (es carrega sempre, no es pot desactivar).
 *
 * Contenidors immutables: el codi (nucli, plugins, temes) només canvia construint
 * una nova versió de la imatge. Per això es bloqueja instal·lar o editar plugins
 * des del panell: en un entorn amb dos nodes, un plugin instal·lat a mà només
 * existiria en un dels dos i el comportament seria diferent segons el node.
 * Es pot desactivar en desenvolupament amb ELITECAR_ALLOW_FILE_MODS=1.
 */
if ( '1' !== getenv( 'ELITECAR_ALLOW_FILE_MODS' ) ) {
	if ( ! defined( 'DISALLOW_FILE_MODS' ) ) {
		define( 'DISALLOW_FILE_MODS', true );
	}
	if ( ! defined( 'AUTOMATIC_UPDATER_DISABLED' ) ) {
		define( 'AUTOMATIC_UPDATER_DISABLED', true );
	}
}
