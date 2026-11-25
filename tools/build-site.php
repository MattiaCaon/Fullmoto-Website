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
		. fm_img_block( $id, 'large', '' ) . "\n"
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
			case 'img':
				return fm_img_block( fm_new_id( $parts[0] ), $parts[1] ?? 'large', $parts[2] ?? null, [ 'attrs' => [ 'style' => [ 'border' => [ 'radius' => '6px' ] ] ] ] );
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
				$ids = isset( $opt['parent'] ) ? fm_children_of_old( $opt['parent'] ) : array_map( 'fm_new_id', explode( ',', $opt['ids'] ) );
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
	$ids[ $p['slug'] ] = $id;
}
$GLOBALS['fm_ids'] = $ids;
WP_CLI::log( 'Pagine: ' . count( $ids ) );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ids['home'] );
update_option( 'page_for_posts', $ids['news'] );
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

$nav = implode( "\n", [
	fm_sub( 'moto-nuove', 'Moto', [ fm_link( 'moto-nuove' ), fm_link( 'moto-usate' ) ] ),
	fm_sub( 'officina', 'Officina', [
		fm_link( 'officina' ),
		fm_link( 'sospensioni-moto' ),
		fm_link( 'preparazioni-motori' ),
		fm_link( 'banco-prova-dynojet' ),
		fm_link( 'centraline-moto' ),
		fm_link( 'assistenza-in-pista' ),
	] ),
	fm_sub( 'squadra-corse', 'Squadra corse', [
		'<!-- wp:navigation-link {"label":"Sito Fullmoto Squadra Corse","url":"https://fm-sister.invalid/","kind":"custom","className":"fm-sister-link"} /-->',
		fm_link( 'squadra-corse', 'Palmarès' ),
		fm_link( 'collaborazioni-racing' ),
		fm_link( 'galleria-racing' ),
		fm_link( 'galleria-clienti-privati' ),
		fm_link( 'dicono-di-noi' ),
	] ),
	fm_link( 'news' ),
	fm_link( 'chi-siamo' ),
	fm_link( 'contatti' ),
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
 * News: articoli dal vecchio sito, ripuliti
 * ------------------------------------------------------------------ */
$old_posts = json_decode( file_get_contents( '/old-site/json/posts-1.json' ), true );
$titles    = json_decode( file_get_contents( CONTENT_DIR . 'post-titles.json' ), true );

$cats = [
	'civ-junior'  => 'CIV Junior',
	'civ'         => 'CIV – Campionato Italiano Velocità',
	'mondiale'    => 'Mondiale',
	'eventi'      => 'Eventi e premiazioni',
	'squadra'     => 'Squadra corse',
];
$cat_ids = [];
foreach ( $cats as $slug => $name ) {
	$t = term_exists( $slug, 'category' ) ?: wp_insert_term( $name, 'category', [ 'slug' => $slug ] );
	$cat_ids[ $slug ] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
}
// "Senza categoria" -> rinomina in "Squadra corse" non serve: la eliminiamo come default
update_option( 'default_category', $cat_ids['squadra'] );
$uncat = get_term_by( 'slug', 'uncategorized', 'category' ) ?: get_term_by( 'slug', 'senza-categoria', 'category' );
if ( $uncat && (int) $uncat->term_id !== $cat_ids['squadra'] ) {
	wp_delete_term( $uncat->term_id, 'category' );
}

function fm_category_for( $title, $text, $date ) {
	$t = mb_strtolower( $title . ' ' . $text );
	if ( preg_match( '/eicma|premiazion|coni|grafica|sponsor|parlano|ricordi|miglior responsabile|expo/', $t ) ) return 'eventi';
	if ( preg_match( '/minigp|junior|ohvale/', mb_strtolower( $title ) ) ) return 'civ-junior';
	if ( preg_match( '/\bwss\b|world supersport|sbk ssp|mondial|moto ?2|phillip|tailandia|assen|donington|parkingo/', $t ) ) return 'mondiale';
	if ( preg_match( '/\bciv\b|premoto|ss ?600|stock|mes 600|campionato italiano/', $t ) ) return 'civ';
	return 'squadra';
}

function fm_clean_html( $html ) {
	$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#si', '', $html );
	$html = preg_replace( '#\[/?[a-z_]+[^\]]*\]#i', '', $html );                       // shortcode del vecchio page builder
	$html = preg_replace( '#</?(span|div|font)[^>]*>#i', '', $html );                 // wrapper inutili
	$html = preg_replace( '#<(p|strong|em|b|i|a)\s+(?!href)[^>]*>#i', '<$1>', $html );   // via classi/stili inline
	$html = preg_replace( '#<a\s+[^>]*?href="([^"]+)"[^>]*>#i', '<a href="$1">', $html );
	$html = str_replace( [ '<b>', '</b>', '<i>', '</i>' ], [ '<strong>', '</strong>', '<em>', '</em>' ], $html );
	$html = preg_replace( '#<pre[^>]*>(.*?)</pre>#si', '<p>$1</p>', $html );
	$html = preg_replace( '#(<br\s*/?>\s*){2,}#i', '</p><p>', $html );
	$html = preg_replace( '#https?://(www\.)?fullmoto\.it/(index\.php/)?#i', '/', $html );
	return $html;
}

// Correzioni di testo ricorrenti (abbreviazioni e refusi del vecchio sito)
function fm_fix_text( $s ) {
	$rep = [
		'/\b(il|dal|del|nel|sul|al)[\s\x{A0}]+ns\.?(?=\s)/iu'   => '$1 nostro',
		'/\b(la|dalla|della|nella|sulla|alla)[\s\x{A0}]+ns\.?(?=\s)/iu' => '$1 nostra',
		'/\b(i|dai|dei|nei|sui|ai)[\s\x{A0}]+ns\.?(?=\s)/iu'    => '$1 nostri',
		'/\b(le|dalle|delle|nelle|sulle|alle)[\s\x{A0}]+ns\.?(?=\s)/iu' => '$1 nostre',
		'/ x (il|la|i|le|lo|gli|un|una) /u' => ' per $1 ',
		'/\barivata\b/u'     => 'arrivata',
		'/monopolizzatto/u'  => 'monopolizzato',
		'/incoveniente/u'    => 'inconveniente',
		'/\s+([,.;:!?])/u'   => '$1',
		'/([!?.]){3,}/u'     => '$1',
		'/ {2,}/u'           => ' ',
	];
	return preg_replace( array_keys( $rep ), array_values( $rep ), $s );
}

function fm_to_blocks( $html ) {
	$html = fm_clean_html( $html );
	preg_match_all( '#<p>(.*?)</p>#si', $html, $m );
	$out = [];
	foreach ( $m[1] as $p ) {
		$p = trim( preg_replace( '#^(<br\s*/?>|\s|&nbsp;)+|(<br\s*/?>|\s|&nbsp;)+$#i', '', $p ) );
		$text = trim( html_entity_decode( wp_strip_all_tags( $p ) ) );
		if ( $text === '' ) continue;
		$p = fm_fix_text( $p );
		// paragrafo che è solo un'etichetta in grassetto ("Gara-1") -> sottotitolo
		if ( preg_match( '#^<strong>([^<]{2,40})</strong>$#', $p, $h ) ) {
			$out[] = "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">" . $h[1] . "</h3>\n<!-- /wp:heading -->";
			continue;
		}
		// citazione di un pilota: "Nome: “...”"
		if ( preg_match( '#^<strong>([^<]{3,40}):?</strong>:?\s*<em>(.+)</em>$#s', $p, $q ) ) {
			$out[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>" . trim( $q[2] ) . "</p>\n<!-- /wp:paragraph --><cite>" . trim( $q[1], ' :' ) . "</cite></blockquote>\n<!-- /wp:quote -->";
			continue;
		}
		$out[] = "<!-- wp:paragraph -->\n<p>" . $p . "</p>\n<!-- /wp:paragraph -->";
	}
	return $out;
}

$n = 0;
foreach ( $old_posts as $op ) {
	$old_id = (int) $op['id'];
	$title  = $titles[ (string) $old_id ] ?? fm_fix_text( html_entity_decode( $op['title']['rendered'], ENT_QUOTES ) );
	$blocks = fm_to_blocks( $op['content']['rendered'] );

	// foto collegate all'articolo (oltre all'immagine in evidenza) -> galleria
	$featured = $op['featured_media'] ? fm_new_id( $op['featured_media'] ) : 0;
	$extra    = array_values( array_diff( fm_children_of_old( $old_id ), [ $featured ] ) );
	if ( $extra ) {
		$blocks[] = fm_gallery_block( $extra, min( 3, max( 2, count( $extra ) ) ) );
	}
	if ( ! $blocks && $featured ) {
		$blocks[] = "<!-- wp:paragraph -->\n<p>Le immagini della giornata.</p>\n<!-- /wp:paragraph -->";
	}

	$plain   = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( implode( ' ', $blocks ) ) ) ) );
	$excerpt = $plain !== '' && $plain !== 'Le immagini della giornata.' ? wp_trim_words( $plain, 30, '…' ) : $title . '.';

	$existing = get_posts( [ 'post_type' => 'post', 'meta_key' => '_fm_old_id', 'meta_value' => $old_id, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ] );
	$data = [
		'ID'             => $existing ? $existing[0] : 0,
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'post_name'      => $op['slug'],
		'post_title'     => $title,
		'post_content'   => implode( "\n\n", $blocks ),
		'post_excerpt'   => $excerpt,
		'post_date'      => str_replace( 'T', ' ', $op['date'] ),
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
		'post_category'  => [ $cat_ids[ fm_category_for( $title, $plain, $op['date'] ) ] ],
	];
	$pid = wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $pid ) ) {
		WP_CLI::warning( "post $old_id: " . $pid->get_error_message() );
		continue;
	}
	update_post_meta( $pid, '_fm_old_id', $old_id );
	if ( $featured ) {
		set_post_thumbnail( $pid, $featured );
	}
	// collega le foto all'articolo come allegati
	foreach ( array_merge( [ $featured ], $extra ) as $aid ) {
		if ( $aid && ! wp_get_post_parent_id( $aid ) ) {
			wp_update_post( [ 'ID' => $aid, 'post_parent' => $pid ] );
		}
	}
	$n++;
}
WP_CLI::log( "News: $n" );

flush_rewrite_rules( false );
WP_CLI::success( 'Sito costruito.' );
