<?php
/**
 * Elimina gli originali a piena risoluzione delle foto che WordPress ha ridimensionato ("-scaled") o raddrizzato ("-rotated").
 *
 * Uso:  docker compose run --rm wpcli eval-file /tools/rimuovi-originali.php [prova]
 *       ("prova" mostra cosa verrebbe eliminato senza toccare nulla)
 *
 * Quando si carica una foto più grande di 2560 px, WordPress crea una copia "-scaled" e usa sempre
 * quella (e le misure più piccole) sul sito: l'originale resta sul disco solo per eventuali modifiche.
 * Qui si elimina l'originale e lo si toglie dai dati della foto (original_image), così la libreria resta
 * coerente. I vecchi link diretti a un originale portano alla copia "-scaled" (tema, redirect 301).
 * Uguale nei due progetti (fullmoto-sito e fullmoto-squadracorse).
 */

defined( 'ABSPATH' ) || exit;

$prova = in_array( 'prova', $args ?? [], true );
$ids   = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'numberposts' => -1, 'fields' => 'ids' ] );
$n     = 0;
$bytes = 0;
foreach ( $ids as $id ) {
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['original_image'] ) ) {
		continue;
	}
	$usata = get_attached_file( $id );                 // la copia "-scaled" usata dal sito
	$orig  = wp_get_original_image_path( $id );        // l'originale a piena risoluzione
	if ( ! $orig || $orig === $usata || ! file_exists( $usata ) ) {
		continue;                                        // per sicurezza: mai eliminare l'unico file
	}
	if ( file_exists( $orig ) ) {
		$bytes += filesize( $orig );
		if ( ! $prova ) {
			wp_delete_file( $orig );
		}
	}
	if ( ! $prova ) {
		unset( $meta['original_image'] );
		wp_update_attachment_metadata( $id, $meta );
	}
	++$n;
}
WP_CLI::success( sprintf( '%s %d originali, %.0f MB%s', $prova ? 'Da eliminare:' : 'Eliminati', $n, $bytes / 1e6, $prova ? ' (prova, nessuna modifica)' : '' ) );
