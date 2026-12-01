<?php
/**
 * Plugin Name: Elite CAR - Analizador de Sentimientos IA
 * Description: Captura comentarios en el portal público de Elite CAR, analiza su sentimiento con Ollama y genera respuestas contextualizadas.
 * Version: 1.0.0
 * Author: Grupo Elite CAR
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// 1. Creación de la tabla de persistencia al activar el plugin
register_activation_hook( __FILE__, 'elitecar_crear_tabla_sentimientos' );
function elitecar_crear_tabla_sentimientos() {
    global $wpdb;
    $nombre_tabla = $wpdb->prefix . 'elitecar_sentiments';
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE $nombre_tabla (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        comment_id bigint(20) unsigned NOT NULL,
        texto_capturado varchar(500) NOT NULL,
        sentimiento varchar(50) DEFAULT 'pendiente' NOT NULL,
        respuesta_ia varchar(200) DEFAULT '' NOT NULL,
        fecha_creacion datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );
}
// 2. Captura automática de nuevos comentarios (Tasca 1)
add_action( 'comment_post', 'elitecar_capturar_comentario', 10, 3 );
function elitecar_capturar_comentario( $comment_ID, $comment_approved, $commentdata ) {
    // Evitamos capturar comentarios marcados como spam o respuestas generadas por la propia IA en la Tasca 4
    if ( 'spam' === $comment_approved || ( isset( $commentdata['comment_type'] ) && 'elitecar_ia_reply' === $commentdata['comment_type'] ) ) {
        return;
    }
    global $wpdb;
    $nombre_tabla = $wpdb->prefix . 'elitecar_sentiments';
    // Extraemos el contenido, eliminamos etiquetas HTML y recortamos a 500 caracteres
    $texto_bruto  = isset( $commentdata['comment_content'] ) ? $commentdata['comment_content'] : '';
    $texto_limpio = trim( wp_strip_all_tags( $texto_bruto ) );
    $texto_500    = mb_substr( $texto_limpio, 0, 500, 'UTF-8' );
    if ( empty( $texto_500 ) ) {
        return;
    }
    // Insertamos el registro en la tabla personalizada usando consultas preparadas
    $wpdb->insert(
        $nombre_tabla,
        array(
            'comment_id'      => $comment_ID,
            'texto_capturado' => $texto_500,
            'sentimiento'     => 'pendiente',
            'respuesta_ia'    => '',
        ),
        array( '%d', '%s', '%s', '%s' )
    );
}
