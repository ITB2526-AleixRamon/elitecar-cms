<?php
/**
 * Plugin "must-use" de la imatge Docker d'Elite CAR (es carrega sempre i no es pot
 * desactivar des del panell).
 *
 * Contenidor immutable: el codi (nucli, plugins, temes) només canvia construint i
 * publicant una versió nova de la imatge. Per això es bloqueja instal·lar o editar
 * plugins des del panell: un canvi fet a mà no seria a Docker Hub, es perdria en
 * desplegar la imatge en una altra màquina i ningú sabria quina versió hi ha.
 * En desenvolupament es pot desactivar amb ELITECAR_ALLOW_FILE_MODS=1.
 */
if ( '1' !== getenv( 'ELITECAR_ALLOW_FILE_MODS' ) ) {
	if ( ! defined( 'DISALLOW_FILE_MODS' ) ) {
		define( 'DISALLOW_FILE_MODS', true );
	}
	if ( ! defined( 'AUTOMATIC_UPDATER_DISABLED' ) ) {
		define( 'AUTOMATIC_UPDATER_DISABLED', true );
	}
}
