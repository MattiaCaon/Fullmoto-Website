<?php
/**
 * Importa nella Libreria Media le foto scaricate dal vecchio sito.
 * Uso: docker compose run --rm wpcli eval-file /tools/import-media.php
 *
 * - mantiene i percorsi originali uploads/AAAA/MM/... (gli URL restano uguali)
 * - riporta titolo, didascalia, testo alternativo e data originali
 * - salta le immagini demo del vecchio tema e i .bmp (tutti duplicati di un .jpg)
 * - idempotente: rilanciandolo non crea doppioni
 * - salva la mappa vecchio ID -> nuovo ID nell'opzione "fm_media_map"
 */

require_once ABSPATH . 'wp-admin/includes/image.php';

const SRC_BASE = '/old-site/media/wp-content/uploads/';
const SKIP_RE  = '#^2013/09/(forbes|nyt|wsj|techcrunch|shutterstock_|img-[1-4]\.png|car-\d+\.jpg)|\.bmp$#i';

$items = [];
foreach ( glob( '/old-site/json/media-*.json' ) as $f ) {
	$items = array_merge( $items, json_decode( file_get_contents( $f ), true ) );
}
usort( $items, fn( $a, $b ) => $a['id'] <=> $b['id'] );

$up      = wp_upload_dir();
$map     = get_option( 'fm_media_map', [] );
$done    = 0;
$skipped = 0;
$failed  = [];

// Un titolo tipo "DSCN2766" o "IMG_2014..." non descrive niente: niente alt.
$is_meaningful = fn( $t ) => $t !== '' && ! preg_match( '/^(dscn|img|image|photo|psx|\d)[\w\- ]*$/i', $t );

foreach ( $items as $i => $m ) {
	$old_id = (int) $m['id'];
	$rel    = rawurldecode( preg_replace( '#^.*/wp-content/uploads/#', '', $m['source_url'] ) );

	if ( preg_match( SKIP_RE, $rel ) ) { $skipped++; continue; }
	if ( isset( $map[ $old_id ] ) && get_post( $map[ $old_id ] ) ) { continue; }

	$src = SRC_BASE . $rel;
	$dst = trailingslashit( $up['basedir'] ) . $rel;
	if ( ! is_file( $src ) ) { $failed[] = "manca $rel"; continue; }

	wp_mkdir_p( dirname( $dst ) );
	if ( ! is_file( $dst ) && ! copy( $src, $dst ) ) { $failed[] = "copia $rel"; continue; }

	$title   = trim( wp_strip_all_tags( html_entity_decode( $m['title']['rendered'], ENT_QUOTES ) ) );
	$caption = trim( wp_strip_all_tags( html_entity_decode( $m['caption']['rendered'] ?? '', ENT_QUOTES ) ) );
	$type    = wp_check_filetype( $dst );

	$att_id = wp_insert_attachment( [
		'post_mime_type' => $type['type'] ?: $m['mime_type'],
		'post_title'     => $title,
		'post_excerpt'   => $caption,
		'post_content'   => '',
		'post_status'    => 'inherit',
		'post_date'      => str_replace( 'T', ' ', $m['date'] ),
		'guid'           => trailingslashit( $up['baseurl'] ) . $rel,
	], $dst, 0, true );

	if ( is_wp_error( $att_id ) ) { $failed[] = "$rel: " . $att_id->get_error_message(); continue; }

	wp_update_attachment_metadata( $att_id, wp_generate_attachment_metadata( $att_id, $dst ) );

	$alt = trim( $m['alt_text'] ?? '' );
	if ( $alt === '' && $is_meaningful( $title ) ) {
		$alt = ucfirst( trim( preg_replace( '/[_\-]+/', ' ', $title ) ) );
	}
	if ( $alt !== '' ) { update_post_meta( $att_id, '_wp_attachment_image_alt', $alt ); }

	update_post_meta( $att_id, '_fm_old_id', $old_id );
	update_post_meta( $att_id, '_fm_old_parent', (int) $m['post'] );

	$map[ $old_id ] = $att_id;
	$done++;
	if ( $done % 50 === 0 ) {
		update_option( 'fm_media_map', $map, false );
		WP_CLI::log( sprintf( '%d/%d importati...', $done, count( $items ) ) );
	}
}

update_option( 'fm_media_map', $map, false );
WP_CLI::success( sprintf( 'Importati %d, saltati %d (demo/bmp), totale in mappa %d.', $done, $skipped, count( $map ) ) );
foreach ( $failed as $f ) { WP_CLI::warning( $f ); }
