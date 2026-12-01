<?php
/**
 * Bacheca → "Foto del sito": tutte le foto usate nelle pagine (e nelle news), per sostituirle con un clic.
 *
 * Elenca, pagina per pagina e sezione per sezione, le foto dei blocchi Immagine, Galleria, Copertina e
 * Media e testo, l'immagine in evidenza, il logo e l'icona del sito. "Cambia foto" apre la libreria media
 * (si può anche caricare una foto nuova); "Salva" sostituisce la foto solo in quel punto della pagina,
 * con il testo alternativo. Ogni salvataggio crea una revisione della pagina: si torna indietro da
 * Modifica pagina → Revisioni.
 *
 * Stesso file nei due temi (fullmoto e fullmoto-sc).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'Foto del sito', 'Foto del sito', 'edit_pages', 'fm-foto', 'fm_foto_pagina', 'dashicons-format-gallery', 20 );
} );

/** Testo leggibile di un blocco (per i titoli delle sezioni). */
function fm_foto_testo( $html ) {
	return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $html ) ) );
}

/** Attributo alt del primo <img> dell'HTML (null se non c'è). */
function fm_foto_alt( $html ) {
	return preg_match( '/<img\b[^>]*\balt="([^"]*)"/i', (string) $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : '';
}

/**
 * Tutti i punti con una foto in un contenuto: [path, tipo, sezione, id, alt].
 * path = posizione del blocco (es. "3.0.2"), "thumb" per l'immagine in evidenza.
 */
function fm_foto_punti( $post ) {
	$punti = [];
	if ( post_type_supports( $post->post_type, 'thumbnail' ) ) {
		$tid     = (int) get_post_thumbnail_id( $post );
		$punti[] = [ 'path' => 'thumb', 'tipo' => 'Immagine in evidenza', 'sez' => 'anteprima nei social, nei motori di ricerca e negli elenchi', 'id' => $tid, 'alt' => $tid ? (string) get_post_meta( $tid, '_wp_attachment_image_alt', true ) : '' ];
	}
	$sez  = '';
	$gal  = 0;
	$walk = function ( $blocks, $prefix, $in_gal ) use ( &$walk, &$punti, &$sez, &$gal ) {
		$k = 0;
		foreach ( $blocks as $i => $b ) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$name = $b['blockName'] ?? '';
			$a    = $b['attrs'] ?? [];
			if ( 'core/heading' === $name ) {
				$sez = fm_foto_testo( $b['innerHTML'] );
			} elseif ( 'core/image' === $name && ! empty( $a['id'] ) ) {
				++$k;
				$punti[] = [ 'path' => $path, 'tipo' => $in_gal ? 'Galleria ' . $gal . ' · foto ' . $k : 'Immagine', 'sez' => $sez, 'id' => (int) $a['id'], 'alt' => fm_foto_alt( $b['innerHTML'] ) ];
			} elseif ( 'core/cover' === $name && ! empty( $a['id'] ) ) {
				$punti[] = [ 'path' => $path, 'tipo' => 'Foto di sfondo', 'sez' => $sez, 'id' => (int) $a['id'], 'alt' => (string) ( $a['alt'] ?? '' ) ];
			} elseif ( 'core/media-text' === $name && ! empty( $a['mediaId'] ) && 'image' === ( $a['mediaType'] ?? 'image' ) ) {
				$punti[] = [ 'path' => $path, 'tipo' => 'Media e testo', 'sez' => $sez, 'id' => (int) $a['mediaId'], 'alt' => fm_foto_alt( $b['innerHTML'] ) ];
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				if ( 'core/gallery' === $name ) {
					++$gal;
				}
				$walk( $b['innerBlocks'], $path, 'core/gallery' === $name );
			}
		}
	};
	$walk( parse_blocks( $post->post_content ), '', false );
	return $punti;
}

/** Sostituisce la foto $old con $new nell'HTML di un blocco (src, classe wp-image-ID, alt, link al file). */
function fm_foto_html( $html, $old, $new, $url, $alt ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	$old_url = (string) wp_get_attachment_url( $old );
	$old_base = $old_url ? preg_replace( '/(-scaled|-rotated)?\.\w+$/', '', wp_basename( $old_url ) ) : '';
	$html = preg_replace( '/\bwp-image-' . (int) $old . '\b/', 'wp-image-' . (int) $new, $html );
	$html = preg_replace( '/\bdata-id="' . (int) $old . '"/', 'data-id="' . (int) $new . '"', $html );
	$html = preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( $url, $alt, $new ) {
		$tag = $m[0];
		if ( ! preg_match( '/\bwp-image-' . (int) $new . '\b/', $tag ) && ! preg_match( '/wp-block-cover__image-background|<img\b(?![^>]*wp-image-)/', $tag ) ) {
			return $tag;   // un'altra foto nello stesso blocco
		}
		$tag = preg_replace( '/\s(srcset|sizes|width|height)="[^"]*"/i', '', $tag );   // WordPress li rigenera per la foto nuova
		$tag = preg_replace( '/\ssrc="[^"]*"/i', ' src="' . esc_url( $url ) . '"', $tag );
		if ( null !== $alt ) {
			$tag = preg_match( '/\salt="[^"]*"/i', $tag )
				? preg_replace( '/\salt="[^"]*"/i', ' alt="' . esc_attr( $alt ) . '"', $tag )
				: preg_replace( '/<img\b/i', '<img alt="' . esc_attr( $alt ) . '"', $tag );
		}
		return $tag;
	}, $html );
	if ( $old_base ) {   // link alla foto (es. "apri l'immagine") e sfondi con url(...)
		$full = esc_url( (string) wp_get_attachment_url( $new ) );
		$html = preg_replace( '#href="[^"]*/' . preg_quote( $old_base, '#' ) . '[^"/]*"#', 'href="' . $full . '"', $html );
		$html = preg_replace( '#url\(([\'"]?)[^)\'"]*/' . preg_quote( $old_base, '#' ) . '[^)\'"]*\1\)#', 'url(' . $full . ')', $html );
	}
	return $html;
}

/** Applica $fn al blocco in posizione $idx (array di indici). */
function fm_foto_applica( array &$blocks, array $idx, callable $fn ) {
	$i = array_shift( $idx );
	if ( ! isset( $blocks[ $i ] ) ) {
		return false;
	}
	if ( ! $idx ) {
		$blocks[ $i ] = $fn( $blocks[ $i ] );
		return true;
	}
	return fm_foto_applica( $blocks[ $i ]['innerBlocks'], $idx, $fn );
}

/** Sostituisce una foto in un blocco già analizzato (parse_blocks). */
function fm_foto_blocco( array $b, $new, $alt ) {
	$a    = $b['attrs'] ?? [];
	$name = $b['blockName'];
	$old  = (int) ( 'core/media-text' === $name ? ( $a['mediaId'] ?? 0 ) : ( $a['id'] ?? 0 ) );
	if ( 'core/cover' === $name ) {
		$url        = (string) wp_get_attachment_image_url( $new, 'full' );
		$a['id']    = $new;
		$a['url']   = $url;
		if ( null !== $alt ) {
			$a['alt'] = $alt;
		}
	} elseif ( 'core/media-text' === $name ) {
		$url            = (string) wp_get_attachment_image_url( $new, $a['mediaSizeSlug'] ?? 'full' );
		$a['mediaId']   = $new;
		$a['mediaLink'] = get_attachment_link( $new );
		unset( $a['mediaUrl'] );
	} else {
		$url     = (string) wp_get_attachment_image_url( $new, $a['sizeSlug'] ?? 'full' );
		$a['id'] = $new;
		unset( $a['width'], $a['height'] );
	}
	$b['attrs']        = $a;
	$b['innerHTML']    = fm_foto_html( $b['innerHTML'], $old, $new, $url, $alt );
	$b['innerContent'] = array_map( fn( $c ) => is_string( $c ) ? fm_foto_html( $c, $old, $new, $url, $alt ) : $c, $b['innerContent'] );
	return $b;
}

/* ------------------------------------------------------------------ *
 * Salvataggio (un modulo per ogni pagina)
 * ------------------------------------------------------------------ */
add_action( 'admin_post_fm_foto_salva', function () {
	check_admin_referer( 'fm_foto_salva' );
	$ritorno = wp_get_referer() ?: admin_url( 'admin.php?page=fm-foto' );
	$cambi   = 0;
	$errori  = [];

	// logo e icona del sito
	if ( isset( $_POST['sito'] ) && current_user_can( 'edit_theme_options' ) ) {
		$sito = array_map( 'absint', (array) wp_unslash( $_POST['sito'] ) );
		if ( ! empty( $sito['logo'] ) && wp_attachment_is_image( $sito['logo'] ) && (int) get_theme_mod( 'custom_logo' ) !== $sito['logo'] ) {
			set_theme_mod( 'custom_logo', $sito['logo'] );
			++$cambi;
		}
		if ( ! empty( $sito['icona'] ) && wp_attachment_is_image( $sito['icona'] ) && (int) get_option( 'site_icon' ) !== $sito['icona'] ) {
			update_option( 'site_icon', $sito['icona'] );
			++$cambi;
		}
	}

	$pid  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$post = $pid ? get_post( $pid ) : null;
	if ( $post && current_user_can( 'edit_post', $pid ) && ! empty( $_POST['foto'] ) && is_array( $_POST['foto'] ) ) {
		if ( ! hash_equals( md5( $post->post_content ), sanitize_key( wp_unslash( $_POST['hash'] ?? '' ) ) ) ) {
			$errori[] = 'la pagina «' . get_the_title( $post ) . '» è stata modificata nel frattempo: ricarica e riprova';
		} else {
			$blocks = parse_blocks( $post->post_content );
			$mod    = false;
			foreach ( wp_unslash( $_POST['foto'] ) as $path => $f ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ripulito sotto
				$path = (string) $path;
				if ( 'thumb' !== $path && ! preg_match( '/^\d+(\.\d+)*$/', $path ) ) {
					continue;
				}
				$new    = absint( $f['id'] ?? 0 );
				$old    = absint( $f['old'] ?? 0 );
				$alt    = isset( $f['alt'] ) ? sanitize_text_field( $f['alt'] ) : null;
				$oldalt = isset( $f['oldalt'] ) ? sanitize_text_field( $f['oldalt'] ) : null;
				if ( ! $new || ! wp_attachment_is_image( $new ) ) {
					continue;
				}
				if ( 'thumb' === $path ) {
					if ( $new !== $old ) {
						set_post_thumbnail( $pid, $new );
						++$cambi;
					}
					if ( null !== $alt && $alt !== $oldalt ) {
						update_post_meta( $new, '_wp_attachment_image_alt', $alt );   // alt della foto in libreria
						++$cambi;
					}
					continue;
				}
				if ( $new === $old && $alt === $oldalt ) {
					continue;
				}
				$ok = fm_foto_applica( $blocks, array_map( 'intval', explode( '.', $path ) ), function ( $b ) use ( $new, $old, $alt ) {
					$cur = (int) ( 'core/media-text' === $b['blockName'] ? ( $b['attrs']['mediaId'] ?? 0 ) : ( $b['attrs']['id'] ?? 0 ) );
					return $cur === $old ? fm_foto_blocco( $b, $new, $alt ) : $b;   // il blocco deve contenere ancora la foto di partenza
				} );
				if ( $ok ) {
					$mod = true;
					++$cambi;
				}
			}
			if ( $mod ) {
				// gallerie nel vecchio formato con l'elenco "ids"
				$fix = function ( array $bs ) use ( &$fix ) {
					foreach ( $bs as &$b ) {
						if ( 'core/gallery' === $b['blockName'] && ! empty( $b['attrs']['ids'] ) && ! empty( $b['innerBlocks'] ) ) {
							$b['attrs']['ids'] = array_values( array_filter( array_map( fn( $x ) => (int) ( $x['attrs']['id'] ?? 0 ), $b['innerBlocks'] ) ) );
						}
						if ( ! empty( $b['innerBlocks'] ) ) {
							$b['innerBlocks'] = $fix( $b['innerBlocks'] );
						}
					}
					return $bs;
				};
				$res = wp_update_post( wp_slash( [ 'ID' => $pid, 'post_content' => serialize_blocks( $fix( $blocks ) ) ] ), true );
				if ( is_wp_error( $res ) ) {
					$errori[] = $res->get_error_message();
				}
			}
		}
	}
	$args = [ 'fm_cambi' => $cambi ];
	if ( $errori ) {
		$args['fm_errore'] = rawurlencode( implode( '; ', $errori ) );
	}
	if ( $pid ) {
		$args['aperta'] = $pid;
	}
	wp_safe_redirect( add_query_arg( $args, remove_query_arg( [ 'fm_cambi', 'fm_errore', 'aperta' ], $ritorno ) ) . ( $pid ? '#fm-p' . $pid : '' ) );
	exit;
} );

/* ------------------------------------------------------------------ *
 * Pagina della bacheca
 * ------------------------------------------------------------------ */
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_fm-foto' === $hook ) {
		wp_enqueue_media();
	}
} );

function fm_foto_riga( $nome, $p, $etichetta_extra = '' ) {
	$thumb = $p['id'] ? wp_get_attachment_image_url( $p['id'], 'medium' ) : '';
	$file  = $p['id'] ? wp_basename( (string) get_attached_file( $p['id'] ) ) : '';
	?>
	<tr class="fm-foto-riga">
		<td class="fm-foto-anteprima">
			<button type="button" class="fm-foto-cambia fm-foto-img" aria-label="Cambia questa foto">
				<?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy"><?php else : ?><span>nessuna foto</span><?php endif; ?>
			</button>
		</td>
		<td>
			<strong><?php echo esc_html( $p['tipo'] ); ?></strong><?php echo $etichetta_extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup fisso ?>
			<?php if ( '' !== $p['sez'] ) : ?><br><span class="description"><?php echo esc_html( $p['sez'] ); ?></span><?php endif; ?>
			<br><code class="fm-foto-file"><?php echo esc_html( $file ); ?></code>
		</td>
		<td class="fm-foto-alt-c">
			<?php if ( null !== $p['alt'] ) : ?>
				<label class="screen-reader-text">Testo alternativo</label>
				<input type="text" class="large-text fm-foto-alt" name="<?php echo esc_attr( $nome ); ?>[alt]" value="<?php echo esc_attr( $p['alt'] ); ?>" placeholder="Descrivi la foto (per Google e per chi non vede)">
				<input type="hidden" name="<?php echo esc_attr( $nome ); ?>[oldalt]" value="<?php echo esc_attr( $p['alt'] ); ?>">
			<?php endif; ?>
		</td>
		<td class="fm-foto-azioni">
			<input type="hidden" class="fm-foto-id" name="<?php echo esc_attr( $nome ); ?>[id]" value="<?php echo (int) $p['id']; ?>">
			<input type="hidden" class="fm-foto-old" name="<?php echo esc_attr( $nome ); ?>[old]" value="<?php echo (int) $p['id']; ?>">
			<button type="button" class="button fm-foto-cambia">Cambia foto</button>
			<button type="button" class="button-link fm-foto-annulla" hidden>Annulla</button>
		</td>
	</tr>
	<?php
}

function fm_foto_pagina() {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	$tipi = [ 'page' => 'Pagine' ];
	if ( wp_count_posts( 'post' )->publish ) {
		$tipi['post'] = 'News';
	}
	$tipo   = sanitize_key( wp_unslash( $_GET['tipo'] ?? 'page' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tipo   = isset( $tipi[ $tipo ] ) ? $tipo : 'page';
	$pag    = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$aperta = absint( $_GET['aperta'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$per    = 'post' === $tipo ? 20 : -1;
	$q      = new WP_Query( [
		'post_type'      => $tipo,
		'post_status'    => [ 'publish', 'draft', 'private' ],
		'posts_per_page' => $per,
		'paged'          => $pag,
		'orderby'        => 'page' === $tipo ? [ 'menu_order' => 'ASC', 'title' => 'ASC' ] : [ 'date' => 'DESC' ],
	] );
	?>
	<div class="wrap fm-foto">
		<h1>Foto del sito</h1>
		<?php if ( isset( $_GET['fm_cambi'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php echo absint( $_GET['fm_cambi'] ) ? 'Foto aggiornate: ' . absint( $_GET['fm_cambi'] ) . ' modifiche, il sito è già aggiornato.' : 'Nessuna modifica da salvare.'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
		<?php endif; ?>
		<?php if ( ! empty( $_GET['fm_errore'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-error"><p><?php echo esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['fm_errore'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
		<?php endif; ?>
		<p>Tutte le foto del sito, pagina per pagina. Clicca su una foto o su <strong>Cambia foto</strong> per sceglierne
			un'altra dalla libreria (o caricarne una nuova), correggi se serve il testo alternativo e premi <strong>Salva</strong>
			sotto la pagina. Per tornare indietro: apri la pagina con <em>Modifica</em> → <em>Revisioni</em>.</p>

		<?php if ( current_user_can( 'edit_theme_options' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fm-foto-form">
				<input type="hidden" name="action" value="fm_foto_salva"><?php wp_nonce_field( 'fm_foto_salva' ); ?>
				<h2>Logo e icona</h2>
				<table class="widefat fm-foto-tab"><tbody>
				<?php
				foreach ( [ 'logo' => [ 'Logo del sito', (int) get_theme_mod( 'custom_logo' ), 'in alto in ogni pagina' ], 'icona' => [ 'Icona del sito', (int) get_option( 'site_icon' ), 'nella scheda del browser e sui telefoni: quadrata, almeno 512 × 512 px' ] ] as $k => [ $t, $id, $d ] ) {
					$p = [ 'tipo' => $t, 'sez' => $d, 'id' => $id, 'alt' => null ];
					ob_start();
					fm_foto_riga( 'x', $p );
					echo str_replace( [ 'name="x[id]"', 'name="x[old]"' ], [ 'name="sito[' . $k . ']"', 'data-x=""' ], ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup di fm_foto_riga
				}
				?>
				</tbody></table>
				<p><button type="submit" class="button button-primary">Salva logo e icona</button></p>
			</form>
		<?php endif; ?>

		<h2 class="nav-tab-wrapper">
			<?php foreach ( $tipi as $k => $l ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=fm-foto&tipo=' . $k ) ); ?>" class="nav-tab<?php echo $k === $tipo ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $l ); ?></a>
			<?php endforeach; ?>
		</h2>

		<?php
		$primo = ! $aperta;
		foreach ( $q->posts as $post ) :
			$punti = fm_foto_punti( $post );
			$nfoto = count( array_filter( $punti, fn( $p ) => 'thumb' !== $p['path'] ) );
			$open  = $aperta === $post->ID || ( $primo && $nfoto );
			$primo = $primo && ! $nfoto;
			?>
			<details class="fm-foto-pag" id="fm-p<?php echo (int) $post->ID; ?>"<?php echo $open ? ' open' : ''; ?>>
				<summary>
					<span class="fm-foto-titolo"><?php echo esc_html( get_the_title( $post ) ?: '(senza titolo)' ); ?></span>
					<span class="fm-foto-n"><?php echo (int) $nfoto; ?> foto<?php echo 'post' === $tipo ? ' · ' . esc_html( get_the_date( '', $post ) ) : ''; ?></span>
				</summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fm-foto-form">
					<input type="hidden" name="action" value="fm_foto_salva"><?php wp_nonce_field( 'fm_foto_salva' ); ?>
					<input type="hidden" name="post_id" value="<?php echo (int) $post->ID; ?>">
					<input type="hidden" name="hash" value="<?php echo esc_attr( md5( $post->post_content ) ); ?>">
					<p class="fm-foto-link">
						<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank">Vedi la pagina ↗</a> ·
						<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>">Modifica la pagina</a>
					</p>
					<table class="widefat striped fm-foto-tab"><tbody>
						<?php foreach ( $punti as $p ) { fm_foto_riga( 'foto[' . $p['path'] . ']', $p ); } ?>
					</tbody></table>
					<p class="fm-foto-salva"><button type="submit" class="button button-primary">Salva le foto di «<?php echo esc_html( get_the_title( $post ) ); ?>»</button> <span class="fm-foto-mod description"></span></p>
				</form>
			</details>
		<?php endforeach; ?>

		<?php if ( $q->max_num_pages > 1 ) : ?>
			<p class="fm-foto-pagine"><?php
			echo paginate_links( [ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				'base'    => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=fm-foto&tipo=' . $tipo ) ),
				'current' => $pag,
				'total'   => $q->max_num_pages,
			] );
			?></p>
		<?php endif; ?>
	</div>
	<style>
		.fm-foto .fm-foto-pag { background: #fff; border: 1px solid #c3c4c7; margin: 0 0 8px; }
		.fm-foto .fm-foto-pag > summary { cursor: pointer; padding: 12px 16px; display: flex; gap: 12px; align-items: baseline; font-size: 14px; }
		.fm-foto .fm-foto-titolo { font-weight: 600; font-size: 15px; }
		.fm-foto .fm-foto-n { color: #646970; }
		.fm-foto .fm-foto-pag form { padding: 0 16px 8px; }
		.fm-foto .fm-foto-tab td { vertical-align: middle; }
		.fm-foto .fm-foto-anteprima { width: 150px; }
		.fm-foto .fm-foto-img { display: block; width: 140px; height: 94px; padding: 0; border: 1px solid #dcdcde; background: #f6f7f7; cursor: pointer; overflow: hidden; }
		.fm-foto .fm-foto-img img { width: 100%; height: 100%; object-fit: contain; display: block; }
		.fm-foto .fm-foto-img:hover, .fm-foto .fm-foto-img:focus { outline: 2px solid #2271b1; }
		.fm-foto .fm-foto-alt-c { width: 38%; }
		.fm-foto .fm-foto-azioni { width: 170px; }
		.fm-foto .fm-foto-file { font-size: 11px; color: #646970; background: none; padding: 0; }
		.fm-foto .fm-foto-riga.is-cambiata td { background: #fcf9e8; }
		.fm-foto .fm-foto-salva { position: sticky; bottom: 0; background: #fff; padding: 10px 0; margin: 0; }
	</style>
	<script>
	(function () {
		document.querySelectorAll('.fm-foto-riga').forEach(function (row) {
			var id = row.querySelector('.fm-foto-id'), old = row.querySelector('.fm-foto-old'),
				alt = row.querySelector('.fm-foto-alt'), box = row.querySelector('.fm-foto-img'),
				undo = row.querySelector('.fm-foto-annulla'), orig = box.innerHTML, origAlt = alt ? alt.value : null, frame;
			function segna() {
				var cambiata = id.value !== old.value || (alt && alt.value !== origAlt);
				row.classList.toggle('is-cambiata', cambiata);
				undo.hidden = !cambiata;
				var form = row.closest('form'), n = form.querySelectorAll('.is-cambiata').length, out = form.querySelector('.fm-foto-mod');
				if (out) { out.textContent = n ? n + (n === 1 ? ' foto da salvare' : ' foto da salvare') : ''; }
			}
			row.querySelectorAll('.fm-foto-cambia').forEach(function (b) {
				b.addEventListener('click', function () {
					if (!frame) {
						frame = wp.media({ title: 'Scegli la foto', library: { type: 'image' }, multiple: false, button: { text: 'Usa questa foto' } });
						frame.on('select', function () {
							var a = frame.state().get('selection').first().toJSON(), s = a.sizes || {};
							id.value = a.id;
							box.innerHTML = '<img src="' + ((s.medium || s.large || s.full || a).url) + '" alt="">';
							if (alt && a.alt) { alt.value = a.alt; }
							segna();
						});
					}
					frame.open();
				});
			});
			undo.addEventListener('click', function () { id.value = old.value; box.innerHTML = orig; if (alt) { alt.value = origAlt; } segna(); });
			if (alt) { alt.addEventListener('input', segna); }
		});
		// si inviano solo le righe cambiate (le pagine con molte foto supererebbero il limite di campi di PHP)
		document.querySelectorAll('.fm-foto-form').forEach(function (form) {
			form.addEventListener('submit', function () {
				form.querySelectorAll('.fm-foto-riga:not(.is-cambiata) input').forEach(function (i) { i.disabled = true; });
			});
		});
	})();
	</script>
	<?php
}
