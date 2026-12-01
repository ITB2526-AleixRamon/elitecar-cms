<?php
/**
 * Proves unitàries de les funcions de text del plugin (sense WordPress).
 * Execució:  php tests/run-unit-tests.php
 * Cobreixen els casos límit de les Tasques 1, 3 i 4: multibyte, límits de
 * 500/200 caràcters, sortides "brutes" del model i emojis.
 */
define( 'ELITECAR_TESTS', true );
require __DIR__ . '/../plugin/elitecar-sentiment/includes/text.php';

$pass = 0; $fail = 0;
function check( string $name, bool $ok, string $extra = '' ): void {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? "  OK   " : "  FAIL " ) . $name . ( $extra && ! $ok ? "  -> $extra" : '' ) . PHP_EOL;
}

$labels = array( 'alegria', 'malestar', 'neutralitat', 'enuig', 'sorpresa' );

echo "Tasca 1 · límit de 500 caràcters\n";
list( $t, $cut ) = elitecar_text_retallar( str_repeat( 'à', 600 ), 500 );
check( '600 "à" (2 bytes) es retallen a 500 caràcters', 500 === mb_strlen( $t ) && $cut );
check( 'el resultat continua sent UTF-8 vàlid', mb_check_encoding( $t, 'UTF-8' ) );
list( $t, $cut ) = elitecar_text_retallar( str_repeat( '😀', 501 ), 500 );
check( 'emojis (4 bytes) no es parteixen', 500 === mb_strlen( $t ) && mb_check_encoding( $t, 'UTF-8' ) );
list( $t, $cut ) = elitecar_text_retallar( "  hola\n\n  món  ", 500 );
check( 'espais i salts de línia normalitzats', 'hola món' === $t && ! $cut, $t );
list( $t, $cut ) = elitecar_text_retallar( str_repeat( 'a', 500 ), 500 );
check( 'exactament 500 no es marca com a retallat', ! $cut );

echo "Tasca 2 · llista de sentiments i plantilles\n";
check( 'llista per línies i comes, sense duplicats', array( 'alegria', 'enuig', 'sorpresa' ) === elitecar_text_llista( "Alegria\nenuig, sorpresa\n\nalegria" ) );
check( 'format tipus enunciat [\'a\', \'b\']', array( 'alegria', 'malestar' ) === elitecar_text_llista( "['alegria', 'malestar']" ) );
$guia = elitecar_text_guia( "Alegria: satisfacció amb l'estada, l'equip i els resultats\nenuig\n\nmalestar:   decepció  " );
check( 'etiqueta amb descripció (la coma de la descripció no la parteix)', array( 'alegria', 'enuig', 'malestar' ) === array_keys( $guia ), implode( '|', array_keys( $guia ) ) );
check( 'la descripció es conserva i es neteja', "satisfacció amb l'estada, l'equip i els resultats" === $guia['alegria'] && 'decepció' === $guia['malestar'] && '' === $guia['enuig'] );
check( 'marcador desconegut es deixa visible', 'Hola {nom}' === elitecar_text_plantilla( 'Hola {nom}', array( 'text_usuari' => 'x' ) ) );
check( 'plantilla substitueix marcadors', 'X: a, b / hola' === elitecar_text_plantilla( 'X: {llista_sentiments} / {text_usuari}', array( 'llista_sentiments' => 'a, b', 'text_usuari' => 'hola' ) ) );

echo "Tasca 3 · normalització de l'etiqueta\n";
$cases = array(
	'{"sentiment":"enuig"}'                         => 'enuig',
	'Alegria.'                                      => 'alegria',
	'"sorpresa"'                                    => 'sorpresa',
	"<think>mmm, crec que...</think>\nmalestar"     => 'malestar',
	'Etiqueta de sentiment: neutralitat'            => 'neutralitat',
	'El sentiment és ENUIG perquè l\'usuari...'     => 'enuig',
	'alegría'                                       => 'alegria',
	'**Neutralitat**'                               => 'neutralitat',
);
foreach ( $cases as $raw => $expected ) {
	list( $got, $fb ) = elitecar_text_etiqueta( $raw, $labels, 'neutralitat' );
	check( 'sortida ' . json_encode( $raw, JSON_UNESCAPED_UNICODE ) . " -> $expected", $got === $expected && ! $fb, $got );
}
list( $got, $fb ) = elitecar_text_etiqueta( 'happy', $labels, 'neutralitat' );
check( 'etiqueta desconeguda -> reserva', 'neutralitat' === $got && $fb );
list( $got, $fb ) = elitecar_text_etiqueta( '', $labels, 'neutralitat' );
check( 'sortida buida -> reserva', 'neutralitat' === $got && $fb );
list( $got, $fb ) = elitecar_text_etiqueta( 'malestarós', $labels, 'neutralitat' );
check( 'no confon paraules que només contenen l\'etiqueta', $fb );

echo "Tasca 4 · neteja i límit de 200 caràcters\n";
$long = str_repeat( 'Entenem la teva situació i volem ajudar-te. ', 10 );
$r    = elitecar_text_resposta( $long, 200 );
check( 'resposta llarga <= 200', mb_strlen( $r ) <= 200, (string) mb_strlen( $r ) );
check( 'es talla en una frase completa', '.' === mb_substr( $r, -1 ), $r );
$r = elitecar_text_resposta( str_repeat( 'paraula ', 60 ), 200 );
check( 'sense punts: talla a paraula i afegeix …', mb_strlen( $r ) <= 200 && '…' === mb_substr( $r, -1 ), $r );
$r = elitecar_text_resposta( 'Resposta: "Ens alegra molt 😀🎉 saber-ho!"', 200 );
check( 'treu prefix, cometes i emojis', 'Ens alegra molt saber-ho!' === $r, $r );
$r = elitecar_text_resposta( "<think>planificant</think> Ho revisem de seguida.", 200 );
check( 'treu el bloc <think>', 'Ho revisem de seguida.' === $r, $r );
check( 'buit continua buit (el processador ho tracta com a error)', '' === elitecar_text_resposta( '   ', 200 ) );
$r = elitecar_text_resposta( str_repeat( 'àéíòú ', 50 ), 200 );
check( 'multibyte: <= 200 caràcters i UTF-8 vàlid', mb_strlen( $r ) <= 200 && mb_check_encoding( $r, 'UTF-8' ) );
// Sortides reals de llama3.2:1b: trim() per bytes trencava "¡" i "¿" inicials.
$r = elitecar_text_resposta( '¡Gracias por compartir tu recuperación!', 200 );
check( 'conserva "¡" inicial (UTF-8 vàlid)', '¡Gracias por compartir tu recuperación!' === $r, bin2hex( mb_substr( $r, 0, 2 ) ) );
$r = elitecar_text_resposta( '"¿Quieres que te llamemos?"', 200 );
check( 'treu cometes i conserva "¿"', '¿Quieres que te llamemos?' === $r, $r );
$r = elitecar_text_resposta( '«Us esperem aviat»', 200 );
check( 'treu cometes angulars «»', 'Us esperem aviat' === $r, $r );

echo PHP_EOL . "Resultat: $pass correctes, $fail fallades" . PHP_EOL;
exit( $fail ? 1 : 0 );
