<?php
/**
 * Costruisce pagine, menu, impostazioni e news del nuovo sito.
 * Uso: docker compose run --rm wpcli eval-file /tools/build-site.php
 *
 * Idempotente: pagine e articoli vengono aggiornati (per slug), non duplicati.
 * Richiede di aver già eseguito import-media.php (usa la mappa fm_media_map).
 *
 * Segnaposto disponibili nei file tools/content/*.html:
 *   {{src:OLD_ID|size}}             URL dell'immagine (size: thumbnail, medium, large, full)
 *   {{id:OLD_ID}}                   ID nuovo dell'allegato
 *   {{img:OLD_ID|size|alt}}         blocco immagine completo
 *   {{gallery:parent=OLD|cols=4}}   galleria con tutte le foto di una vecchia pagina
 *   {{gallery:ids=1,2,3|cols=3}}    galleria con foto scelte
 *   {{file:OLD_ID|Titolo}}          blocco file (PDF)
 */

const CONTENT_DIR = '/tools/content/';

$map = get_option( 'fm_media_map', [] );
$GLOBALS['fm_map'] = $map;
if ( ! $map ) {
	WP_CLI::error( 'Mappa media vuota: esegui prima import-media.php' );
}

/* ------------------------------------------------------------------ *
 * Helper segnaposto
 * ------------------------------------------------------------------ */
function fm_new_id( $old ) {
	$map = $GLOBALS['fm_map'];
	if ( ! isset( $map[ (int) $old ] ) ) {
		WP_CLI::warning( "immagine vecchia $old non trovata nella mappa" );
		return 0;
	}
	return (int) $map[ (int) $old ];
}

// Foto 2026 importate da import-foto-2026.php (chiave → ID)
$GLOBALS['fm_map26'] = get_option( 'fm_media_2026', [] );
function fm_id26( $key ) {
	$key = trim( $key );
	if ( empty( $GLOBALS['fm_map26'][ $key ] ) ) {
		WP_CLI::warning( "foto 2026 $key non trovata: esegui import-foto-2026.php" );
		return 0;
	}
	return (int) $GLOBALS['fm_map26'][ $key ];
}

function fm_alt( $id ) {
	return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
}

function fm_img_block( $id, $size = 'large', $alt = null, $extra = [] ) {
	$src = wp_get_attachment_image_url( $id, $size );
	$alt = $alt ?? fm_alt( $id );
	$cap = $extra['caption'] ?? '';
	$attrs = array_merge( [ 'id' => $id, 'sizeSlug' => $size, 'linkDestination' => 'none' ], $extra['attrs'] ?? [] );
	$cls  = 'wp-block-image size-' . $size . ( isset( $attrs['className'] ) ? ' ' . $attrs['className'] : '' );
	$style = isset( $attrs['style']['border']['radius'] ) ? ' style="border-radius:' . $attrs['style']['border']['radius'] . '"' : '';
	$imgcls = 'wp-image-' . $id . ( $style ? ' has-custom-border' : '' );
	$fig  = '<figure class="' . $cls . '"><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" class="' . $imgcls . '"' . $style . '/>';
	if ( $cap !== '' ) {
		$fig .= '<figcaption class="wp-element-caption">' . esc_html( $cap ) . '</figcaption>';
	}
	$fig .= '</figure>';
	return '<!-- wp:image ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . " -->\n" . $fig . "\n<!-- /wp:image -->";
}

function fm_gallery_block( array $ids, $cols = 4, $captions = [] ) {
	$inner = '';
	foreach ( $ids as $id ) {
		$inner .= fm_img_block( $id, 'large', null, [ 'caption' => $captions[ $id ] ?? '' ] ) . "\n";
	}
	$attrs = [ 'columns' => (int) $cols, 'linkTo' => 'none', 'sizeSlug' => 'large', 'className' => 'fm-gallery', 'align' => 'wide' ];
	return '<!-- wp:gallery ' . wp_json_encode( $attrs ) . " -->\n"
		. '<figure class="wp-block-gallery alignwide has-nested-images columns-' . (int) $cols . ' is-cropped fm-gallery">' . "\n"
		. $inner . "</figure>\n<!-- /wp:gallery -->";
}

function fm_children_of_old( $old_parent ) {
	$q = get_posts( [
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => 'image',
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'meta_key'       => '_fm_old_parent',
		'meta_value'     => (int) $old_parent,
		'fields'         => 'ids',
	] );
	return $q;
}

function fm_card( $slug, $old_img, $title, $text ) {
	$id  = fm_new_id( $old_img );
	$url = home_url( '/' . $slug . '/' );
	return '<!-- wp:group {"className":"fm-card","style":{"border":{"radius":"6px"},"spacing":{"blockGap":"0"}},"backgroundColor":"base","layout":{"type":"default"}} -->' . "\n"
		. '<div class="wp-block-group fm-card has-base-background-color has-background" style="border-radius:6px">' . "\n"
		. fm_img_block( $id, 'large', '', [ 'attrs' => [ 'lightbox' => [ 'enabled' => false ] ] ] ) . "\n"   // la card è un link: niente ingrandimento
		. '<!-- wp:group {"style":{"spacing":{"padding":{"top":"1.3rem","bottom":"1.6rem","left":"1.5rem","right":"1.5rem"},"blockGap":"0.5rem"}},"layout":{"type":"default"}} -->' . "\n"
		. '<div class="wp-block-group" style="padding-top:1.3rem;padding-right:1.5rem;padding-bottom:1.6rem;padding-left:1.5rem">' . "\n"
		. '<!-- wp:heading {"level":3} -->' . "\n" . '<h3 class="wp-block-heading"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></h3>' . "\n<!-- /wp:heading -->\n"
		. '<!-- wp:paragraph {"textColor":"accent-4","fontSize":"small"} -->' . "\n" . '<p class="has-accent-4-color has-text-color has-small-font-size">' . esc_html( $text ) . '</p>' . "\n<!-- /wp:paragraph -->\n"
		. "</div>\n<!-- /wp:group -->\n</div>\n<!-- /wp:group -->";
}

function fm_render( $html ) {
	$html = preg_replace_callback( '/<!-- FM_CARD ([^|]+)\|(\d+)\|([^|]+)\|(.+?) -->/', fn( $m ) => fm_card( trim( $m[1] ), $m[2], $m[3], $m[4] ), $html );
	return preg_replace_callback( '/\{\{(\w+):([^}]*)\}\}/', function ( $m ) {
		[ , $kind, $arg ] = $m;
		$parts = explode( '|', $arg );
		switch ( $kind ) {
			case 'src':
				return esc_url( wp_get_attachment_image_url( fm_new_id( $parts[0] ), $parts[1] ?? 'large' ) );
			case 'id':
				return (string) fm_new_id( $parts[0] );
			case 'src26':
				return esc_url( wp_get_attachment_image_url( fm_id26( $parts[0] ), $parts[1] ?? 'large' ) );
			case 'id26':
				return (string) fm_id26( $parts[0] );
			case 'img26':
				return fm_img_block( fm_id26( $parts[0] ), $parts[1] ?? 'large', $parts[2] ?? null, [ 'attrs' => [ 'style' => [ 'border' => [ 'radius' => '6px' ] ] ] ] );
			case 'img':
				return fm_img_block( fm_new_id( $parts[0] ), $parts[1] ?? 'large', $parts[2] ?? null, [ 'attrs' => [ 'style' => [ 'border' => [ 'radius' => '6px' ] ] ] ] );
			case 'brand':   // {{brand:file|alt}}: logo da theme/fullmoto/assets/, importato nella libreria media
				return fm_img_block( fm_brand_asset( 'brand-' . $parts[0], $parts[0], $parts[1] ?? '' ), 'full', $parts[1] ?? null, [ 'attrs' => [ 'lightbox' => [ 'enabled' => false ] ] ] );
			case 'file':
				$id  = fm_new_id( $parts[0] );
				$url = wp_get_attachment_url( $id );
				$t   = esc_html( $parts[1] ?? get_the_title( $id ) );
				return '<!-- wp:file {"id":' . $id . ',"href":"' . esc_url( $url ) . '"} -->' . "\n"
					. '<div class="wp-block-file"><a href="' . esc_url( $url ) . '">' . $t . '</a><a href="' . esc_url( $url ) . '" class="wp-block-file__button wp-element-button" download>Scarica PDF</a></div>' . "\n<!-- /wp:file -->";
			case 'gallery':
				$opt = [];
				foreach ( $parts as $p ) {
					[ $k, $v ] = array_pad( explode( '=', $p, 2 ), 2, '' );
					$opt[ $k ] = $v;
				}
				$ids = isset( $opt['parent'] ) ? fm_children_of_old( $opt['parent'] ) : array_map( fn( $x ) => str_starts_with( $x, 'brand:' ) ? fm_brand_asset( 'brand-' . substr( $x, 6 ), substr( $x, 6 ), '' ) : fm_new_id( $x ), explode( ',', $opt['ids'] ) );   // brand:file = logo da theme/fullmoto/assets/
				$caps = [];
				if ( isset( $opt['caps'] ) ) {
					$caps = array_combine( array_slice( $ids, 0, count( explode( ';', $opt['caps'] ) ) ), explode( ';', $opt['caps'] ) );
				} elseif ( isset( $opt['captions'] ) ) {
					foreach ( $ids as $id ) {
						$caps[ $id ] = wp_get_attachment_caption( $id ) ?: '';
					}
				}
				return fm_gallery_block( array_filter( $ids ), $opt['cols'] ?? 4, $caps );
		}
		return $m[0];
	}, $html );
}

/* ------------------------------------------------------------------ *
 * Pagine
 * ------------------------------------------------------------------ */
$pages = json_decode( file_get_contents( CONTENT_DIR . 'pages.json' ), true );
$ids   = [];
foreach ( $pages as $i => $p ) {
	$file    = CONTENT_DIR . 'pages/' . $p['slug'] . '.html';
	$content = is_file( $file ) ? fm_render( file_get_contents( $file ) ) : '';
	// get_page_by_path() cerca anche tra gli allegati: qui vogliamo solo pagine
	$existing = get_posts( [ 'post_type' => 'page', 'name' => $p['slug'], 'post_status' => 'any', 'numberposts' => 1 ] );
	$existing = $existing ? $existing[0] : null;
	$data = [
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_name'      => $p['slug'],
		'post_title'     => $p['title'],
		'post_excerpt'   => $p['excerpt'] ?? '',
		'post_content'   => $content,
		'menu_order'     => $i,
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
		'page_template'  => $p['template'] ?? '',
	];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
	}
	$id = wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::warning( $p['slug'] . ': ' . $id->get_error_message() );
		continue;
	}
	if ( ! empty( $p['featured'] ) ) {
		set_post_thumbnail( $id, fm_new_id( $p['featured'] ) );
	}
	// titolo per Google (tag <title>), se diverso dal titolo della pagina: vedi pre_get_document_title nel tema
	if ( ! empty( $p['seo_title'] ) ) {
		update_post_meta( $id, '_fm_seo_title', $p['seo_title'] );
	} else {
		delete_post_meta( $id, '_fm_seo_title' );
	}
	// estratto nascosto sotto il titolo (resta come descrizione per Google): vedi render_block_core/post-excerpt nel tema
	if ( ! empty( $p['hide_excerpt'] ) ) {
		update_post_meta( $id, '_fm_hide_excerpt', 1 );
	} else {
		delete_post_meta( $id, '_fm_hide_excerpt' );
	}
	$ids[ $p['slug'] ] = $id;
}
$GLOBALS['fm_ids'] = $ids;

// Le pagine sulla squadra corse ora stanno sul sito della squadra: qui le eliminiamo
// e il tema reindirizza i vecchi indirizzi (opzione fm_moved_pages, vedi functions.php).
$moved_pages = [ 'squadra-corse' => '', 'collaborazioni-racing' => 'collaborazioni-racing/', 'galleria-racing' => 'galleria/' ];
update_option( 'fm_moved_pages', $moved_pages, false );
foreach ( array_keys( $moved_pages ) as $slug ) {
	foreach ( get_posts( [ 'post_type' => 'page', 'name' => $slug, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ] ) as $pid ) {
		wp_delete_post( $pid, true );
	}
}
// Pagine tolte dal sito (dicembre 2026): il tema reindirizza i vecchi indirizzi (fullmoto_legacy_redirect)
foreach ( [ 'assistenza-in-pista', 'galleria-clienti-privati', 'dicono-di-noi' ] as $slug ) {
	foreach ( get_posts( [ 'post_type' => 'page', 'name' => $slug, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ] ) as $pid ) {
		wp_delete_post( $pid, true );
	}
}
WP_CLI::log( 'Pagine: ' . count( $ids ) );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ids['home'] );
update_option( 'page_for_posts', 0 );
update_option( 'wp_page_for_privacy_policy', $ids['privacy-policy'] );
update_option( 'posts_per_page', 12 );

/* ------------------------------------------------------------------ *
 * Menu di navigazione (blocco Navigation)
 * ------------------------------------------------------------------ */
function fm_link( $slug, $label = null ) {
	$ids = $GLOBALS['fm_ids'];
	$id = $ids[ $slug ];
	return '<!-- wp:navigation-link ' . wp_json_encode( [
		'label' => $label ?? get_the_title( $id ),
		'type'  => 'page',
		'id'    => $id,
		'url'   => get_permalink( $id ),
		'kind'  => 'post-type',
	], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
}
function fm_sub( $slug, $label, array $children ) {
	$ids = $GLOBALS['fm_ids'];
	$id = $ids[ $slug ];
	return '<!-- wp:navigation-submenu ' . wp_json_encode( [
		'label' => $label,
		'type'  => 'page',
		'id'    => $id,
		'url'   => get_permalink( $id ),
		'kind'  => 'post-type',
	], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . " -->\n" . implode( "\n", $children ) . "\n<!-- /wp:navigation-submenu -->";
}

// Voce verso il sito della squadra corse: link esterno (indirizzo fittizio sostituito dal tema), con stile proprio
function fm_sister_item() {
	return '<!-- wp:navigation-link ' . wp_json_encode( [
		'label'     => 'Squadra corse',
		'url'       => 'https://fm-sister.invalid/',
		'kind'      => 'custom',
		'className' => 'fm-nav-racing',
		'title'     => 'Il sito di Fullmoto Squadra Corse',
	], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
}

$nav = implode( "\n", [
	fm_sub( 'moto-nuove', 'Moto', [ fm_link( 'moto-nuove' ), fm_link( 'moto-usate' ) ] ),
	fm_sub( 'officina', 'Officina', [
		fm_link( 'officina' ),
		fm_link( 'sospensioni-moto' ),
		fm_link( 'preparazioni-motori' ),
		fm_link( 'banco-prova-dynojet' ),
		fm_link( 'centraline-moto' ),
	] ),
	fm_link( 'chi-siamo' ),
	fm_link( 'contatti' ),
	fm_sister_item(),
] );

$nav_post = get_posts( [ 'post_type' => 'wp_navigation', 'name' => 'menu-principale', 'post_status' => 'any', 'numberposts' => 1 ] );
$nav_id   = wp_insert_post( wp_slash( [
	'ID'           => $nav_post ? $nav_post[0]->ID : 0,
	'post_type'    => 'wp_navigation',
	'post_status'  => 'publish',
	'post_name'    => 'menu-principale',
	'post_title'   => 'Menu principale',
	'post_content' => $nav,
] ) );
WP_CLI::log( "Menu: $nav_id" );

/* ------------------------------------------------------------------ *
 * News: le news del vecchio sito parlano tutte di corse e ora stanno sul
 * sito della squadra (stessi indirizzi). Qui le eliminiamo e salviamo gli
 * slug: il tema reindirizza i vecchi link al sito gemello (vedi functions.php).
 * ------------------------------------------------------------------ */
$old_posts = json_decode( file_get_contents( '/old-site/json/posts-1.json' ), true );
update_option( 'fm_moved_to_sister', array_values( array_map( fn( $op ) => $op['slug'], $old_posts ) ), false );
$del = 0;
foreach ( get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ] ) as $pid ) {
	// le foto restano nella libreria media (servono alle gallerie racing)
	wp_delete_post( $pid, true );
	$del++;
}
WP_CLI::log( "News eliminate (spostate sul sito della squadra): $del" );
foreach ( get_posts( [ 'post_type' => 'page', 'name' => 'news', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ] ) as $pid ) {
	wp_delete_post( $pid, true );   // /news/ ora porta al sito della squadra
}
foreach ( [ 'civ-junior', 'civ', 'mondiale', 'eventi' ] as $slug ) {
	$t = get_term_by( 'slug', $slug, 'category' );
	if ( $t && (int) get_option( 'default_category' ) !== (int) $t->term_id ) {
		wp_delete_term( $t->term_id, 'category' );
	}
}

/* ------------------------------------------------------------------ *
 * Logo e icona del sito dal tema (assets/logo-fullmoto.png, assets/icona-fullmoto.png).
 * Se il file cambia (hash diverso) l'allegato viene sostituito.
 * ------------------------------------------------------------------ */
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
function fm_brand_asset( $role, $file, $alt ) {
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$path = get_stylesheet_directory() . '/assets/' . $file;
	$hash = md5_file( $path );
	$old  = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_fm_brand', 'meta_value' => $role, 'numberposts' => -1, 'fields' => 'ids' ] );
	foreach ( $old as $id ) {
		if ( get_post_meta( $id, '_fm_brand_hash', true ) === $hash ) {
			return $id;
		}
		wp_delete_attachment( $id, true );
	}
	$tmp = wp_tempnam( $file );
	copy( $path, $tmp );
	$id = media_handle_sideload( [ 'name' => $file, 'tmp_name' => $tmp ], 0, $alt );
	update_post_meta( $id, '_fm_brand', $role );
	update_post_meta( $id, '_fm_brand_hash', $hash );
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	return $id;
}
set_theme_mod( 'custom_logo', fm_brand_asset( 'logo', 'logo-fullmoto.png', 'Fullmoto' ) );
update_option( 'site_icon', fm_brand_asset( 'icon', 'icona-fullmoto.png', 'Fullmoto' ) );

flush_rewrite_rules( false );
WP_CLI::success( 'Sito costruito.' );
