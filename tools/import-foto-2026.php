<?php
/**
 * Importa alcune foto 2026 di Fullmoto Squadra Corse (le copie web stanno nel progetto
 * ../fullmoto-squadracorse, vedi tools/prepara-foto-2026.py lì).
 * Uso: docker compose run --rm wpcli eval-file /tools/import-foto-2026.php
 *
 * Idempotente: ogni foto è riconosciuta dalla meta _fm_2026 (es. "valencia-8508").
 * La mappa chiave → ID allegato finisce nell'opzione fm_media_2026, usata da build-site.php
 * per i segnaposto {{img26:...}}, {{src26:...}}, {{id26:...}} e {{gallery:ids26=...}}.
 */

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$alts   = array_intersect_key(
	json_decode( file_get_contents( '/foto2026.json' ), true ),
	array_flip( [ 'misano-5836', 'valencia-9446', 'aragon-1689-2', 'misano-5163', 'valencia-8508', 'misano-5406' ] )
);
$events = [
	'valencia' => [ 'Moto4 European Cup, Circuit Ricardo Tormo (Valencia), settembre 2026', '2026-09-06 12:00:00' ],
	'aragon'   => [ 'Moto4 European Cup, MotorLand Aragón, settembre 2026', '2026-09-27 12:00:00' ],
	'misano'   => [ 'Moto4 European Cup, Misano World Circuit, ottobre 2026', '2026-10-18 12:00:00' ],
];

$map = [];
foreach ( $alts as $key => $alt ) {
	$file = "/foto2026/2026-$key.jpg";
	if ( ! is_file( $file ) ) {
		WP_CLI::warning( "manca $file (esegui prima tools/prepara-foto-2026.py in ../fullmoto-squadracorse)" );
		continue;
	}
	[ $circuit ] = explode( '-', $key );
	[ $caption, $date ] = $events[ $circuit ];

	$found = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_fm_2026', 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids' ] );
	if ( $found ) {
		$id = $found[0];
	} else {
		$tmp = wp_tempnam( "2026-$key.jpg" );
		copy( $file, $tmp );
		$id = media_handle_sideload( [ 'name' => "fullmoto-squadra-corse-2026-$key.jpg", 'tmp_name' => $tmp ], 0, $alt, [ 'post_date' => $date ] );
		if ( is_wp_error( $id ) ) {
			WP_CLI::warning( "$key: " . $id->get_error_message() );
			continue;
		}
		update_post_meta( $id, '_fm_2026', $key );
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	wp_update_post( [ 'ID' => $id, 'post_title' => $alt, 'post_excerpt' => $caption ] );
	$map[ $key ] = $id;
}
update_option( 'fm_media_2026', $map, false );
WP_CLI::success( 'Foto 2026: ' . count( $map ) );
