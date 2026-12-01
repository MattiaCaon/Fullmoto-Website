<?php
/**
 * Fullmoto — funzioni del tema figlio.
 *
 * Dati aziendali in un solo punto (usati da schema.org e dai pattern).
 */

defined( 'ABSPATH' ) || exit;

function fullmoto_business() {
	return [
		'name'      => 'Full Moto sas',
		'brand'     => 'Fullmoto',
		'street'    => 'Via Boscaccio, 2',
		'zip'       => '21012',
		'city'      => 'Cassano Magnago',
		'province'  => 'VA',
		'phone'     => '+39 0331 202471',
		'mobile'    => '+39 348 6547344',
		'email'     => 'info@fullmoto.it',
		'vat'       => 'IT02348390127',
		'founded'   => '1997',
		'facebook'  => 'https://www.facebook.com/fullmoto.it',
		'facebook2' => 'https://www.facebook.com/FullmotoSquadraCorse.it',
		'instagram' => 'https://www.instagram.com/fullmoto_squadracorse/',
	];
}

require_once __DIR__ . '/inc/catalogo.php';
require_once __DIR__ . '/inc/foto.php';       // bacheca → Foto del sito: sostituire le foto delle pagine   // catalogo moto nuove (Fantic, QJMotor), modificabile dalla bacheca

/* ------------------------------------------------------------------ *
 * Stili
 * ------------------------------------------------------------------ */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'fullmoto', get_stylesheet_uri(), [], (string) filemtime( get_stylesheet_directory() . '/style.css' ) );
} );
add_action( 'after_setup_theme', function () {
	add_editor_style( 'style.css' );
} );

/*
 * Estratto sotto il titolo della pagina: si può nascondere pagina per pagina (meta _fm_hide_excerpt,
 * da tools/content/pages.json "hide_excerpt") e resta comunque la descrizione per Google.
 */
add_filter( 'render_block_core/post-excerpt', function ( $html, $block, $instance ) {
	$id = $instance->context['postId'] ?? get_the_ID();
	return ( $id && 'page' === get_post_type( $id ) && get_post_meta( $id, '_fm_hide_excerpt', true ) ) ? '' : $html;
}, 10, 3 );

/* ------------------------------------------------------------------ *
 * SEO di base: meta description dall'estratto + dati strutturati
 * (se in futuro si installa un plugin SEO, queste si disattivano da sole)
 * ------------------------------------------------------------------ */
function fullmoto_has_seo_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || class_exists( 'The_SEO_Framework\Load' );
}

add_action( 'wp_head', function () {
	if ( fullmoto_has_seo_plugin() ) {
		return;
	}
	$desc = '';
	if ( is_front_page() ) {
		$desc = get_bloginfo( 'description' );
		$front = get_option( 'page_on_front' );
		if ( $front && has_excerpt( $front ) ) {
			$desc = get_the_excerpt( $front );
		}
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		$desc = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 28, '…' );
	} elseif ( is_category() || is_tag() ) {
		$desc = term_description();
	}
	$desc = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $desc ) ) );
	if ( $desc !== '' ) {
		printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( mb_substr( $desc, 0, 160 ) ) );
	}
	if ( is_singular() || is_front_page() ) {
		printf( "<meta property=\"og:title\" content=\"%s\">\n", esc_attr( wp_get_document_title() ) );
		printf( "<meta property=\"og:type\" content=\"%s\">\n", is_singular( 'post' ) ? 'article' : 'website' );
		printf( "<meta property=\"og:url\" content=\"%s\">\n", esc_url( is_front_page() ? home_url( '/' ) : get_permalink() ) );
		printf( "<meta property=\"og:locale\" content=\"it_IT\">\n" );
		if ( $desc !== '' ) {
			printf( "<meta property=\"og:description\" content=\"%s\">\n", esc_attr( mb_substr( $desc, 0, 200 ) ) );
		}
		$img = is_singular() && has_post_thumbnail() ? get_the_post_thumbnail_url( null, 'large' ) : '';
		if ( $img ) {
			printf( "<meta property=\"og:image\" content=\"%s\">\n", esc_url( $img ) );
		}
	}
}, 1 );

add_action( 'wp_head', function () {
	if ( ! is_front_page() && ! is_page( 'contatti' ) ) {
		return;
	}
	$b    = fullmoto_business();
	$logo = get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' ) : '';
	$data = [
		'@context'     => 'https://schema.org',
		'@type'        => [ 'MotorcycleDealer', 'MotorcycleRepair' ],
		'name'         => $b['brand'],
		'legalName'    => $b['name'],
		'url'          => home_url( '/' ),
		'telephone'    => $b['phone'],
		'email'        => $b['email'],
		'vatID'        => $b['vat'],
		'foundingDate' => $b['founded'],
		'address'      => [
			'@type'           => 'PostalAddress',
			'streetAddress'   => $b['street'],
			'postalCode'      => $b['zip'],
			'addressLocality' => $b['city'],
			'addressRegion'   => $b['province'],
			'addressCountry'  => 'IT',
		],
		'openingHoursSpecification' => [
			[ '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => [ 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ], 'opens' => '08:30', 'closes' => '12:30' ],
			[ '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => [ 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ], 'opens' => '15:00', 'closes' => '19:00' ],
			[ '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Saturday', 'opens' => '09:00', 'closes' => '12:30' ],
			[ '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Saturday', 'opens' => '15:30', 'closes' => '18:30' ],
		],
		'brand'  => [ [ '@type' => 'Brand', 'name' => 'Fantic' ], [ '@type' => 'Brand', 'name' => 'QJMotor' ] ],
		'sameAs' => [ $b['facebook'], $b['facebook2'], $b['instagram'] ],
	];
	if ( $logo ) {
		$data['logo']  = $logo;
		$data['image'] = $logo;
	}
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
} );

/* ------------------------------------------------------------------ *
 * Pulizia e sicurezza
 * ------------------------------------------------------------------ */
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'the_generator', '__return_empty_string' );

// Il sito non usa i commenti: li disattiviamo ovunque.
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'pings_open', '__return_false', 20 );
add_filter( 'comments_array', '__return_empty_array', 10 );
add_action( 'admin_menu', function () {
	remove_menu_page( 'edit-comments.php' );
} );
add_action( 'init', function () {
	foreach ( [ 'post', 'page' ] as $type ) {
		remove_post_type_support( $type, 'comments' );
		remove_post_type_support( $type, 'trackbacks' );
	}
} );
add_action( 'wp_before_admin_bar_render', function () {
	global $wp_admin_bar;
	$wp_admin_bar->remove_menu( 'comments' );
} );

// Niente pagine autore pubbliche (rivelano gli username).
add_action( 'template_redirect', function () {
	if ( is_author() ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
} );

/* ------------------------------------------------------------------ *
 * Redirect dai vecchi indirizzi (sito precedente con /index.php/...)
 * ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	$path = preg_replace( '#^index\.php/?#', '', $path, 1, $had_index );

	$renamed = [
		'contact-us'             => 'contatti',
		'blog-2'                 => 'news',
		'accessori'              => 'chi-siamo',
		'blog-cards-3-columns'   => 'news',
		'blog-cards-5-columns'   => 'news',
		'blog-classic-1-column'  => 'news',
		'blog-classic-2-columns' => 'news',
	];

	if ( isset( $renamed[ $path ] ) ) {
		wp_safe_redirect( home_url( '/' . $renamed[ $path ] . '/' ), 301 );
		exit;
	}
	if ( $had_index && $path !== '' && is_404() ) {
		wp_safe_redirect( home_url( '/' . $path . '/' ), 301 );
		exit;
	}
} );

/* ------------------------------------------------------------------ *
 * Shortcode-free helper: anno corrente nel footer
 * ------------------------------------------------------------------ */
add_filter( 'render_block_core/paragraph', function ( $html ) {
	return str_replace( '{{anno}}', esc_html( wp_date( 'Y' ) ), $html );
} );

/* ------------------------------------------------------------------ *
 * In italiano i mesi e i giorni si scrivono in minuscolo ("12 maggio 2015")
 * ------------------------------------------------------------------ */
add_filter( 'wp_date', function ( $date ) {
	static $re = '/\b(Gennaio|Febbraio|Marzo|Aprile|Maggio|Giugno|Luglio|Agosto|Settembre|Ottobre|Novembre|Dicembre|Lunedì|Martedì|Mercoledì|Giovedì|Venerdì|Sabato|Domenica)\b/u';
	return preg_replace_callback( $re, fn( $m ) => mb_strtolower( $m[1] ), $date );
} );

/* ------------------------------------------------------------------ *
 * Collegamento al sito gemello Fullmoto Squadra Corse.
 * Nei blocchi si usa l'indirizzo fittizio https://fm-sister.invalid/ ,
 * sostituito qui con il valore dell'opzione "fm_sister_url".
 * In produzione: wp option update fm_sister_url https://<dominio-squadra-corse>/
 * ------------------------------------------------------------------ */
function fullmoto_sister_url() {
	return trailingslashit( get_option( 'fm_sister_url', 'https://squadracorse.fullmoto.it/' ) );
}
add_filter( 'render_block', function ( $html ) {
	return strpos( $html, 'fm-sister.invalid' ) === false
		? $html
		: str_replace( 'https://fm-sister.invalid/', esc_url( fullmoto_sister_url() ), $html );
} );

/* ------------------------------------------------------------------ *
 * Le news racing ora stanno solo sul sito della squadra, con gli stessi
 * indirizzi: i vecchi link (/slug-news/, /news/, /category/...) ci arrivano
 * con un redirect permanente. Elenco degli slug: opzione fm_moved_to_sister.
 * Lo stesso vale per le pagine Squadra corse, Collaborazioni racing e Galleria
 * racing (opzione fm_moved_pages).
 * ------------------------------------------------------------------ */
/*
 * Indirizzi del vecchio sito che non esistono più (o hanno un nome diverso) → nuova pagina,
 * con un solo redirect 301 (il vecchio sito usava /index.php/<pagina>/).
 * Elenco completo dei vecchi indirizzi e verifica: tools/content/vecchi-url.txt, tools/verifica-redirect.sh.
 */
function fullmoto_legacy_redirect( $path ) {
	$local = [
		'contact-us'               => 'contatti/',
		'accessori'                => 'officina/',
		// pagine tolte dal sito (dicembre 2026)
		'assistenza-in-pista'      => 'officina/',
		'galleria-clienti-privati' => 'officina/',
		'dicono-di-noi'            => 'chi-siamo/',
	];
	if ( isset( $local[ $path ] ) ) {
		return home_url( '/' . $local[ $path ] );
	}
	// annunci dell'usato del vecchio tema "car dealer" (car-listing, manufacturer, body-type) → moto usate
	if ( preg_match( '#^(car-listing|manufacturer|body-type)(/|$)#', $path ) ) {
		return home_url( '/moto-usate/' );
	}
	if ( preg_match( '#^author(/|$)#', $path ) ) {
		return home_url( '/' );
	}
	// pagine demo del vecchio tema con l'elenco delle news → news del sito della squadra
	if ( preg_match( '#^blog-(2|cards-[35]-columns|classic-[12]-columns?)$#', $path ) ) {
		return fullmoto_sister_url() . 'news/';
	}
	return null;
}

add_action( 'template_redirect', function () {
	$path  = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	$path  = trim( preg_replace( '#^index\.php/?#', '', $path ), '/' );
	// prima di tutto: WordPress potrebbe "indovinare" un contenuto a caso (es. body-type/pista → una foto)
	$local = fullmoto_legacy_redirect( $path );
	if ( $local ) {
		wp_redirect( $local, 301 );   // può puntare anche al sito della squadra
		exit;
	}
	if ( ! is_404() && ! is_home() && ! is_category() && ! is_date() ) {
		return;
	}
	$moved = (array) get_option( 'fm_moved_to_sister', [] );
	$pages = (array) get_option( 'fm_moved_pages', [] );   // pagina => percorso sul sito della squadra
	// categorie del vecchio sito → categorie del sito della squadra (che hanno nomi diversi)
	$cats  = [ 'civ' => 'civ', 'junior-civ' => 'civ-junior', 'civ-ohave-gp-0' => 'civ-junior', 'trofeo-600-mes' => 'civ', 'wss' => 'mondiale', 'gp' => 'mondiale' ];
	// slug numerici rinominati da WordPress sul sito della squadra (un numero da solo sembra un anno)
	$renamed = [ '2396' => '2396-2' ];
	$dest  = null;
	if ( isset( $pages[ $path ] ) ) {
		$dest = $pages[ $path ];
	} elseif ( $path === 'news' || str_starts_with( $path, 'news/' ) || is_home() ) {
		$dest = 'news/';
	} elseif ( preg_match( '#^category/([a-z0-9-]+)#', $path, $m ) ) {
		$dest = isset( $cats[ $m[1] ] ) ? 'category/' . $cats[ $m[1] ] . '/' : 'news/';
	} elseif ( isset( $renamed[ $path ] ) ) {
		$dest = $renamed[ $path ] . '/';
	} elseif ( in_array( $path, $moved, true ) ) {
		$dest = $path . '/';
	} elseif ( preg_match( '#^\d{4}(/\d{2})?$#', $path ) ) {
		$dest = 'news/';
	}
	if ( null !== $dest ) {
		wp_redirect( fullmoto_sister_url() . $dest, 301 );   // dominio esterno: wp_redirect, non wp_safe_redirect
		exit;
	}
}, 5 );

/* ------------------------------------------------------------------ *
 * SEO: titolo personalizzato per pagina (meta _fm_seo_title, da tools/content/pages.json "seo_title"),
 * sitemap senza l'elenco utenti, avviso se il sito online è nascosto ai motori di ricerca.
 * ------------------------------------------------------------------ */
add_filter( 'pre_get_document_title', function ( $title ) {
	$id = is_front_page() ? (int) get_option( 'page_on_front' ) : ( is_singular() ? get_queried_object_id() : 0 );
	$seo = $id ? (string) get_post_meta( $id, '_fm_seo_title', true ) : '';
	return '' !== $seo ? $seo : $title;
} );
add_filter( 'wp_sitemaps_add_provider', fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
add_action( 'admin_notices', function () {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( get_option( 'blog_public' ) || ! current_user_can( 'manage_options' ) || in_array( $host, [ 'localhost', '127.0.0.1' ], true ) || str_ends_with( $host, '.local' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p><strong>Il sito è nascosto ai motori di ricerca</strong> (tag «noindex» su tutte le pagine, nessuna sitemap): Google lo toglierà dai risultati. Se il sito è online, togli la spunta in <a href="%s">Impostazioni → Lettura → Visibilità per i motori di ricerca</a>.</p></div>',
		esc_url( admin_url( 'options-reading.php' ) )
	);
} );

/* Nella pagina del singolo articolo la foto in evidenza si ingrandisce al clic come le altre immagini:
   la si rende come blocco immagine, così usa il lightbox di WordPress (theme.json, core/image). */
add_filter( 'render_block_core/post-featured-image', function ( $html, $block, $instance ) {
	$pid = $instance->context['postId'] ?? 0;
	if ( ! is_singular( 'post' ) || (int) $pid !== get_queried_object_id() || ! has_post_thumbnail( $pid ) || '' === $html ) {
		return $html;
	}
	$id    = get_post_thumbnail_id( $pid );
	$attrs = [ 'id' => $id, 'sizeSlug' => 'large', 'linkDestination' => 'none', 'align' => 'wide', 'lightbox' => [ 'enabled' => true ], 'style' => [ 'border' => [ 'radius' => '6px' ] ] ];
	$img   = '<img src="' . esc_url( wp_get_attachment_image_url( $id, 'large' ) ) . '" alt="' . esc_attr( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '" class="wp-image-' . $id . ' has-custom-border" style="border-radius:6px"/>';
	return do_blocks( '<!-- wp:image ' . wp_json_encode( $attrs ) . ' --><figure class="wp-block-image alignwide size-large has-custom-border">' . $img . '</figure><!-- /wp:image -->' );
}, 10, 3 );

/* Tabelle larghe (4 colonne o più) su smartphone: ogni riga diventa una scheda con le etichette
   delle colonne. Qui si copia l'intestazione di ogni colonna in data-label; il resto è CSS (style.css). */
add_filter( 'render_block_core/table', function ( $html ) {
	if ( ! preg_match( '#<thead.*?</thead>#is', $html, $head ) ) {
		return $html;
	}
	preg_match_all( '#<th\b[^>]*>(.*?)</th>#is', $head[0], $th );
	$labels = array_map( fn( $t ) => trim( wp_strip_all_tags( $t ) ), $th[1] );
	if ( count( $labels ) < 4 ) {
		return $html;
	}
	$html = preg_replace_callback( '#<tbody.*?</tbody>#is', fn( $body ) => preg_replace_callback( '#<tr\b.*?</tr>#is', function ( $row ) use ( $labels ) {
		$i = 0;
		return preg_replace_callback( '#<td\b([^>]*)>#i', function ( $td ) use ( &$i, $labels ) {
			return '<td' . $td[1] . ' data-label="' . esc_attr( $labels[ $i++ ] ?? '' ) . '">';
		}, $row[0] );
	}, $body[0] ), $html );
	return preg_replace( '#<figure class="wp-block-table#', '<figure class="wp-block-table fm-table-stack', $html, 1 );
} );

/* ------------------------------------------------------------------ *
 * Foto: gli originali a piena risoluzione delle foto ridimensionate sono stati eliminati
 * (tools/rimuovi-originali.php). Un vecchio link diretto all'originale porta alla copia "-scaled".
 * ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
	if ( ! preg_match( '#/wp-content/uploads/(\d{4}/\d{2}/[^/]+?)\.(jpe?g|png|webp)$#i', $path, $m ) || preg_match( '#-(scaled|rotated)$#', $m[1] ) ) {
		return;
	}
	$up = wp_get_upload_dir();
	foreach ( [ '-scaled', '-rotated' ] as $suffix ) {   // copia ridimensionata o raddrizzata da WordPress
		$rel = $m[1] . $suffix . '.' . $m[2];
		if ( file_exists( $up['basedir'] . '/' . rawurldecode( $rel ) ) ) {
			wp_safe_redirect( $up['baseurl'] . '/' . $rel, 301 );
			exit;
		}
	}
}, 4 );
