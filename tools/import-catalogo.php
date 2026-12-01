<?php
/**
 * Importa il catalogo moto (tools/content/catalogo.json) nel tipo di contenuto fm_moto.
 *
 * Uso:  docker compose run --rm wpcli eval-file /tools/import-catalogo.php [reset]
 *
 * Il file JSON è solo il punto di partenza: le moto si modificano poi dalla bacheca (Catalogo moto).
 * Rilanciando lo script si aggiungono le moto nuove del file e si completano solo i campi ancora vuoti
 * (e la foto, se manca): quello che è stato cambiato in bacheca non viene toccato.
 * Con "reset" tutti i campi, lo stato, l'ordine e la visibilità tornano come nel file.
 * Le foto vengono da tools/content/catalogo-foto/<slug>.jpg (tools/prepara-foto-catalogo.py).
 */

defined( 'ABSPATH' ) || exit;
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$reset = in_array( 'reset', $args ?? [], true );
$data  = json_decode( file_get_contents( '/tools/content/catalogo.json' ), true );
if ( empty( $data['moto'] ) ) {
	WP_CLI::error( 'catalogo.json vuoto o non leggibile' );
}
add_option( 'fm_catalogo_anni', '2026' );

$marche = fm_catalogo_marche();
$campi  = [
	'fm_marca' => 'marca', 'fm_categoria' => 'categoria', 'fm_anno' => 'anno', 'fm_cc' => 'cc', 'fm_tempi' => 'tempi',
	'fm_patente' => 'patente', 'fm_colori' => 'colori', 'fm_link' => 'link', 'fm_stato' => 'stato',
	'fm_novita' => 'novita', 'fm_nota' => 'nota', 'fm_verifica' => 'verifica',
];
$nuove = $agg = $foto = 0;

foreach ( $data['moto'] as $m ) {
	$found = get_posts( [ 'post_type' => FM_MOTO, 'name' => $m['slug'], 'post_status' => 'any', 'numberposts' => 1 ] );
	$id    = $found ? $found[0]->ID : 0;
	$new   = ! $id;
	if ( $new || $reset ) {
		$id = wp_insert_post( wp_slash( [
			'ID'          => $id,
			'post_type'   => FM_MOTO,
			'post_status' => ( false === ( $m['visibile'] ?? true ) ) ? 'draft' : 'publish',   // "visibile": false = nascosta (bozza)
			'post_title'  => $m['nome'],
			'post_name'   => $m['slug'],
			'menu_order'  => (int) $m['ordine'],
		] ), true );
		if ( is_wp_error( $id ) ) {
			WP_CLI::warning( $m['slug'] . ': ' . $id->get_error_message() );
			continue;
		}
		$new ? ++$nuove : ++$agg;
	}
	foreach ( $campi as $meta => $k ) {
		$val = fm_catalogo_pulisci( $meta, $m[ $k ] ?? '' );
		// sulle moto già presenti si completa solo ciò che è vuoto (stato e novità sono sempre valorizzati: restano come in bacheca)
		if ( $new || $reset || ( '' === (string) get_post_meta( $id, $meta, true ) && ! in_array( $meta, [ 'fm_stato', 'fm_novita' ], true ) ) ) {
			update_post_meta( $id, $meta, $val );
		}
	}

	// Foto: una sola copia nella libreria (segnata con _fm_catalogo_foto), riusata se esiste già
	$file = '/tools/content/catalogo-foto/' . $m['slug'] . '.jpg';
	if ( ( $reset || ! has_post_thumbnail( $id ) ) && file_exists( $file ) ) {
		$hash = md5_file( $file );
		$att  = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_fm_catalogo_foto', 'meta_value' => $m['slug'], 'numberposts' => 1, 'fields' => 'ids' ] );
		$att  = $att ? $att[0] : 0;
		if ( $att && get_post_meta( $att, '_fm_catalogo_hash', true ) !== $hash ) {
			wp_delete_attachment( $att, true );
			$att = 0;
		}
		if ( ! $att ) {
			$tmp = wp_tempnam( $m['slug'] . '.jpg' );
			copy( $file, $tmp );
			$credit = $marche[ $m['marca'] ]['foto'] ?? '';
			$att    = media_handle_sideload( [ 'name' => 'catalogo-' . $m['slug'] . '.jpg', 'tmp_name' => $tmp ], $id, $m['nome'] . ' – ' . $credit );
			if ( is_wp_error( $att ) ) {
				WP_CLI::warning( $m['slug'] . ' (foto): ' . $att->get_error_message() );
				continue;
			}
			update_post_meta( $att, '_fm_catalogo_foto', $m['slug'] );
			update_post_meta( $att, '_fm_catalogo_hash', $hash );
			update_post_meta( $att, '_wp_attachment_image_alt', $m['nome'] . ' – ' . $credit );
			wp_update_post( [ 'ID' => $att, 'post_excerpt' => $credit . ( ! empty( $m['foto_fonte'] ) ? ' (' . $m['foto_fonte'] . ')' : '' ) ] );
			++$foto;
		}
		set_post_thumbnail( $id, $att );
	}
}

$tot = wp_count_posts( FM_MOTO );
WP_CLI::success( sprintf(
	'Catalogo: %d moto nuove, %d ripristinate, %d foto importate · in bacheca %d pubblicate e %d nascoste%s',
	$nuove, $agg, $foto, $tot->publish, $tot->draft, $reset ? ' (reset)' : ''
) );
