<?php
/**
 * Comparativa de models amb el MATEIX codi del plugin (prompt, guia d'etiquetes,
 * sortida estructurada i normalització): el resultat és representatiu del que
 * passarà en producció, no d'un prompt copiat a part que es pot desfasar.
 *
 * Execució (des de cms/, amb els models ja descarregats a Ollama):
 *   docker compose exec -T wordpress wp eval-file - qwen3:0.6b llama3.2:1b < ../tests/comparar-models.php
 *
 * No desa res a la BBDD ni publica cap comentari. Les frases són inventades i
 * etiquetades a mà pel grup (castellà, que és l'idioma del lloc, i català).
 */
if ( ! function_exists( 'elitecar_ajustos' ) ) {
	fwrite( STDERR, "Cal executar-lo amb wp eval-file i el plugin actiu.\n" );
	exit( 1 );
}

$frases = array(
	array( 'alegria', 'Las instalaciones en altitud son espectaculares, he mejorado muchísimo mi rendimiento.' ),
	array( 'alegria', 'El equipo de fisioterapia me dejó como nueva para el campeonato. ¡Gracias!' ),
	array( 'alegria', 'La concentració de juliol va ser genial, repetirem segur.' ),
	array( 'alegria', 'Hemos vuelto con las mejores marcas de la temporada.' ),
	array( 'malestar', 'Me esperaba más seguimiento del nutricionista, me he sentido un poco solo.' ),
	array( 'malestar', 'El horario de la piscina cambia cada semana y cuesta organizarse.' ),
	array( 'malestar', 'Estic una mica decebut amb la readaptació, encara tinc dolor.' ),
	array( 'malestar', 'La habitación era pequeña y hacía frío por la noche.' ),
	array( 'enuig', 'Es inaceptable: llevo tres días esperando la prueba de esfuerzo y nadie responde.' ),
	array( 'enuig', 'Nos cobraron dos veces la estancia y todavía no nos lo han devuelto. Vergonzoso.' ),
	array( 'enuig', 'Estic indignat, ens van canviar el grup sense avisar.' ),
	array( 'enuig', 'Pésima organización, el autobús nos dejó tirados en el aeropuerto.' ),
	array( 'neutralitat', '¿Hay plazas para el programa de julio para triatletas sub-23?' ),
	array( 'neutralitat', 'Quin és el preu de la concentració de tres setmanes?' ),
	array( 'neutralitat', '¿El centro tiene cámara hipobárica o solo altitud natural?' ),
	array( 'neutralitat', 'Llegaremos el lunes por la tarde con el equipo de remo.' ),
	array( 'sorpresa', 'No me esperaba que hicierais análisis de lactato cada día, ¡qué nivel!' ),
	array( 'sorpresa', 'Wow, no sabia que es podia entrenar a 2.100 metres a Astúries.' ),
	array( 'sorpresa', '¿En serio el programa incluye psicólogo deportivo sin coste extra?' ),
	array( 'sorpresa', 'Me ha sorprendido lo rápido que me he adaptado a la altitud.' ),
);

$models = $args ?: array( (string) elitecar_ajust( 'model' ) );
$base   = elitecar_ajustos();
WP_CLI::log( sprintf( '== %s · %s · %d frases ==', gethostname(), date( 'Y-m-d H:i:s' ), count( $frases ) ) );

foreach ( $models as $model ) {
	$ajustos          = $base;
	$ajustos['model'] = $model;
	$encerts          = 0;
	$ms               = 0;
	$errors           = array();
	elitecar_ollama_generar( $ajustos, 'hola', null, 1 ); // carrega el model a memòria; no compta
	foreach ( $frases as $i => list( $esperat, $text ) ) {
		$fila = array( 'id' => 0, 'texto_capturado' => $text );
		// Mateixa funció que la Tasca 3, però sense desar res (id 0 = cap fila).
		$inici = microtime( true );
		$obt   = elitecar_analitzar_sentiment( $fila, $ajustos );
		$ms   += (int) round( ( microtime( true ) - $inici ) * 1000 );
		$obt   = is_wp_error( $obt ) ? 'ERROR' : $obt;
		if ( $obt === $esperat ) {
			$encerts++;
		} else {
			$errors[] = sprintf( '   #%02d esperat %-11s obtingut %-11s %s', $i + 1, $esperat, $obt, mb_substr( $text, 0, 50 ) );
		}
	}
	WP_CLI::log( sprintf( '%-14s encert %2d/%d (%3d%%)  temps mitjà %5d ms', $model, $encerts, count( $frases ), $encerts * 100 / count( $frases ), $ms / count( $frases ) ) );
	foreach ( $errors as $e ) {
		WP_CLI::log( $e );
	}
}
