<?php
/**
 * Catalogo moto nuove (Fantic e QJMotor), modificabile dalla bacheca.
 *
 * - Tipo di contenuto "fm_moto": una voce per ogni versione (titolo = nome, immagine in evidenza = foto).
 * - Bacheca → "Catalogo moto": panoramica con tutte le moto in una tabella (stato, visibile, anno, ordine,
 *   nota) e un solo pulsante Salva; scheda di ogni moto con il riquadro "Dati della moto".
 * - Sito: shortcode [fm_catalogo], una sezione apribile per ogni anno indicato in "Anni mostrati sul sito".
 * - I dati iniziali vengono da tools/content/catalogo.json (tools/import-catalogo.php).
 */

defined( 'ABSPATH' ) || exit;

const FM_MOTO = 'fm_moto';

function fm_catalogo_marche() {
	return [
		'fantic'  => [ 'nome' => 'Fantic', 'logo' => 'logo-fantic.png', 'sito' => 'https://www.fantic.com/it-it/index', 'foto' => 'Foto: Fantic Motor' ],
		'qjmotor' => [ 'nome' => 'QJMotor', 'logo' => 'logo-qjmotor.png', 'sito' => 'https://qjmotoritaly.com/', 'foto' => 'Foto: QJMotor Italia' ],
	];
}

function fm_catalogo_stati() {
	return [
		'in_sede'        => 'In sede',
		'su_ordinazione' => 'Su ordinazione',
		'in_arrivo'      => 'In arrivo',
	];
}

/** Campi della moto: chiave => [etichetta, tipo, opzioni/suggerimenti, aiuto]. */
function fm_catalogo_campi() {
	return [
		'fm_marca'     => [ 'Marca', 'select', array_map( fn( $m ) => $m['nome'], fm_catalogo_marche() ), '' ],
		'fm_categoria' => [ 'Categoria', 'text', [ 'Street', 'Enduro', 'Motard', 'Caballero', 'Fantic Racing', 'Scooter', 'Adventure', 'Naked', 'Sportive', 'Custom' ], 'Come nel listino: le moto della stessa categoria compaiono insieme.' ],
		'fm_anno'      => [ 'Anno del catalogo', 'number', [], 'Il listino in cui compare la moto (es. 2026).' ],
		'fm_cc'        => [ 'Cilindrata (cc)', 'text', [], '' ],
		'fm_tempi'     => [ 'Motore', 'select', [ '' => '—', '2T' => '2 tempi', '4T' => '4 tempi', 'elettrico' => 'Elettrico' ], '' ],
		'fm_patente'   => [ 'Patente', 'text', [ 'AM', 'A1', 'A2', 'A', 'A · versione A2 35 kW', 'Non omologata · solo competizione' ], '' ],
		'fm_colori'    => [ 'Colori', 'text', [], 'Separati da virgola, es. «Bianco/Rosso, Nero/Giallo».' ],
		'fm_link'      => [ 'Pagina ufficiale', 'url', [], 'Scheda della moto sul sito del costruttore.' ],
		'fm_stato'     => [ 'Disponibilità', 'select', fm_catalogo_stati(), '' ],
		'fm_novita'    => [ 'Novità', 'checkbox', [], 'Mostra l’etichetta «Novità».' ],
		'fm_nota'      => [ 'Nota pubblica', 'text', [], 'Breve, accanto alla disponibilità (es. «MY 2024, km 0»).' ],
		'fm_verifica'  => [ 'Da verificare', 'textarea', [], 'Promemoria interno: finché è compilato, sul sito compare evidenziato in giallo.' ],
	];
}

function fm_catalogo_pulisci( $key, $value ) {
	switch ( $key ) {
		case 'fm_marca':
			return array_key_exists( $value, fm_catalogo_marche() ) ? $value : 'fantic';
		case 'fm_stato':
			return array_key_exists( $value, fm_catalogo_stati() ) ? $value : 'su_ordinazione';
		case 'fm_tempi':
			return in_array( $value, [ '', '2T', '4T', 'elettrico' ], true ) ? $value : '';
		case 'fm_anno':
			$y = absint( $value );
			return ( $y >= 2000 && $y <= 2100 ) ? $y : (int) wp_date( 'Y' );
		case 'fm_novita':
			return $value ? 1 : 0;
		case 'fm_link':
			return esc_url_raw( (string) $value );
		case 'fm_verifica':
			return sanitize_textarea_field( (string) $value );
		default:
			return sanitize_text_field( (string) $value );
	}
}

/** Anni mostrati sul sito (opzione fm_catalogo_anni, es. "2026" o "2027, 2026"), dal più recente. */
function fm_catalogo_anni() {
	preg_match_all( '/\d{4}/', (string) get_option( 'fm_catalogo_anni', '2026' ), $m );
	$anni = array_unique( array_map( 'intval', $m[0] ) );
	rsort( $anni );
	return $anni ?: [ (int) wp_date( 'Y' ) ];
}

/* ------------------------------------------------------------------ *
 * Tipo di contenuto e campi
 * ------------------------------------------------------------------ */
add_action( 'init', function () {
	register_post_type( FM_MOTO, [
		'labels'              => [
			'name'               => 'Moto del catalogo',
			'singular_name'      => 'Moto',
			'menu_name'          => 'Catalogo moto',
			'all_items'          => 'Tutte le moto',
			'add_new'            => 'Aggiungi moto',
			'add_new_item'       => 'Aggiungi una moto al catalogo',
			'edit_item'          => 'Modifica moto',
			'new_item'           => 'Nuova moto',
			'search_items'       => 'Cerca moto',
			'not_found'          => 'Nessuna moto trovata',
			'not_found_in_trash' => 'Nessuna moto nel cestino',
			'featured_image'     => 'Foto della moto',
			'set_featured_image' => 'Imposta la foto',
			'remove_featured_image' => 'Rimuovi la foto',
			'use_featured_image' => 'Usa come foto della moto',
		],
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => 'fm-catalogo',
		'show_in_rest'        => false,   // editor classico: riquadri semplici per chi aggiorna il catalogo
		'supports'            => [ 'title', 'thumbnail', 'page-attributes' ],
		'capability_type'     => 'post',
		'hierarchical'        => false,
		'rewrite'             => false,
		'query_var'           => false,
	] );
	foreach ( fm_catalogo_campi() as $key => $c ) {
		register_post_meta( FM_MOTO, $key, [
			'type'              => in_array( $key, [ 'fm_anno', 'fm_novita' ], true ) ? 'integer' : 'string',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => fn( $v ) => fm_catalogo_pulisci( $key, $v ),
			'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
		] );
	}
} );
add_action( 'after_setup_theme', function () {
	add_theme_support( 'post-thumbnails' );
}, 20 );

/* ------------------------------------------------------------------ *
 * Menu della bacheca: Catalogo moto → Panoramica / Tutte le moto / Aggiungi moto
 * ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_menu_page( 'Catalogo moto', 'Catalogo moto', 'edit_posts', 'fm-catalogo', 'fm_catalogo_panoramica', 'dashicons-store', 21 );
	add_submenu_page( 'fm-catalogo', 'Catalogo moto', 'Panoramica e disponibilità', 'edit_posts', 'fm-catalogo', 'fm_catalogo_panoramica' );
}, 9 );
add_action( 'admin_menu', function () {
	add_submenu_page( 'fm-catalogo', 'Aggiungi moto', 'Aggiungi moto', 'edit_posts', 'post-new.php?post_type=' . FM_MOTO );
}, 11 );

/** Tutte le moto del catalogo, nell'ordine del listino. */
function fm_catalogo_tutte( $status = [ 'publish', 'draft' ] ) {
	return get_posts( [
		'post_type'      => FM_MOTO,
		'post_status'    => $status,
		'posts_per_page' => -1,
		'orderby'        => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
		'no_found_rows'  => true,
	] );
}

/* ------------------------------------------------------------------ *
 * Panoramica: tutte le moto in una tabella, un solo Salva
 * ------------------------------------------------------------------ */
function fm_catalogo_panoramica() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$moto   = fm_catalogo_tutte();
	$marche = fm_catalogo_marche();
	$stati  = fm_catalogo_stati();
	$visib  = 0;
	$sede   = 0;
	foreach ( $moto as $m ) {
		if ( 'publish' === $m->post_status ) {
			++$visib;
			$sede += ( 'in_sede' === get_post_meta( $m->ID, 'fm_stato', true ) ) ? 1 : 0;
		}
	}
	?>
	<div class="wrap fm-cat-admin">
		<h1 class="wp-heading-inline">Catalogo moto</h1>
		<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . FM_MOTO ) ); ?>" class="page-title-action">Aggiungi moto</a>
		<hr class="wp-header-end">
		<?php if ( isset( $_GET['fm_salvato'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p>Modifiche salvate: il sito è già aggiornato.</p></div>
		<?php endif; ?>
		<p>
			Qui aggiorni in un colpo solo la disponibilità di tutte le moto mostrate nella pagina
			<a href="<?php echo esc_url( home_url( '/moto-nuove/' ) ); ?>" target="_blank">Moto nuove</a>.
			Per cambiare nome, foto, colori, patente o link apri la moto con <strong>Modifica</strong>.
			<br><strong><?php echo (int) $visib; ?></strong> moto visibili sul sito, di cui <strong><?php echo (int) $sede; ?></strong> in sede.
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fm_catalogo_salva">
			<?php wp_nonce_field( 'fm_catalogo_salva' ); ?>
			<p class="fm-cat-anni">
				<label for="fm_catalogo_anni"><strong>Anni mostrati sul sito</strong></label>
				<input type="text" id="fm_catalogo_anni" name="fm_catalogo_anni" value="<?php echo esc_attr( implode( ', ', fm_catalogo_anni() ) ); ?>" class="regular-text" style="width:12em">
				<span class="description">Uno o più anni separati da virgola (es. «2027, 2026»): ogni anno è una sezione apribile, la più recente aperta.</span>
			</p>
			<?php
			$gruppo = null;
			foreach ( $moto as $m ) :
				$marca = get_post_meta( $m->ID, 'fm_marca', true );
				$cat   = get_post_meta( $m->ID, 'fm_categoria', true );
				$key   = $marca . '|' . $cat;
				if ( $key !== $gruppo ) :
					if ( null !== $gruppo ) {
						echo '</tbody></table>';
					}
					$gruppo = $key;
					?>
					<h2 class="fm-cat-gruppo"><?php echo esc_html( ( $marche[ $marca ]['nome'] ?? $marca ) . ( $cat ? ' · ' . $cat : '' ) ); ?></h2>
					<table class="widefat striped fm-cat-tab">
						<thead><tr>
							<th class="fm-c-foto">Foto</th><th>Moto</th><th>Disponibilità</th><th>Visibile</th>
							<th>Anno</th><th>Ordine</th><th>Nota pubblica</th>
						</tr></thead><tbody>
				<?php endif; ?>
				<?php
				$stato = get_post_meta( $m->ID, 'fm_stato', true ) ?: 'su_ordinazione';
				$n     = 'moto[' . (int) $m->ID . ']';
				?>
				<tr>
					<td class="fm-c-foto"><?php echo has_post_thumbnail( $m ) ? get_the_post_thumbnail( $m, [ 72, 48 ] ) : '<span class="fm-c-nofoto">—</span>'; ?></td>
					<td>
						<strong><a href="<?php echo esc_url( get_edit_post_link( $m->ID ) ); ?>"><?php echo esc_html( get_the_title( $m ) ); ?></a></strong>
						<?php if ( get_post_meta( $m->ID, 'fm_verifica', true ) ) : ?><span class="fm-c-verifica" title="<?php echo esc_attr( get_post_meta( $m->ID, 'fm_verifica', true ) ); ?>">da verificare</span><?php endif; ?>
						<div class="row-actions"><a href="<?php echo esc_url( get_edit_post_link( $m->ID ) ); ?>">Modifica</a></div>
						<input type="hidden" name="<?php echo esc_attr( $n ); ?>[c]" value="1">
					</td>
					<td>
						<select name="<?php echo esc_attr( $n ); ?>[stato]" class="fm-c-stato is-<?php echo esc_attr( $stato ); ?>" aria-label="Disponibilità di <?php echo esc_attr( get_the_title( $m ) ); ?>">
							<?php foreach ( $stati as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $stato, $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
					<td><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[visibile]" value="1" <?php checked( 'publish', $m->post_status ); ?> aria-label="Visibile sul sito"></td>
					<td><input type="number" name="<?php echo esc_attr( $n ); ?>[anno]" value="<?php echo esc_attr( get_post_meta( $m->ID, 'fm_anno', true ) ); ?>" min="2000" max="2100" style="width:6em" aria-label="Anno"></td>
					<td><input type="number" name="<?php echo esc_attr( $n ); ?>[ordine]" value="<?php echo esc_attr( $m->menu_order ); ?>" style="width:5em" aria-label="Ordine"></td>
					<td><input type="text" name="<?php echo esc_attr( $n ); ?>[nota]" value="<?php echo esc_attr( get_post_meta( $m->ID, 'fm_nota', true ) ); ?>" class="regular-text" style="width:100%" aria-label="Nota pubblica"></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( null !== $gruppo ) : ?></tbody></table><?php endif; ?>
			<?php if ( ! $moto ) : ?><p><em>Il catalogo è vuoto: aggiungi la prima moto.</em></p><?php endif; ?>
			<p class="submit fm-cat-salva"><button type="submit" class="button button-primary button-hero">Salva modifiche</button></p>
		</form>
	</div>
	<style>
		.fm-cat-admin .fm-cat-gruppo { margin: 2em 0 .5em; font-size: 1.15em; }
		.fm-cat-admin .fm-cat-tab td { vertical-align: middle; }
		.fm-cat-admin .fm-c-foto { width: 80px; }
		.fm-cat-admin .fm-c-foto img { width: 72px; height: 48px; object-fit: contain; background: #fff; display: block; }
		.fm-cat-admin .fm-c-nofoto { color: #8c8f94; }
		.fm-cat-admin .fm-c-verifica { margin-left: .5em; background: #fff1b8; padding: 0 .4em; border-radius: 3px; font-size: 12px; cursor: help; }
		.fm-cat-admin select.fm-c-stato.is-in_sede { border-color: #1a7f37; box-shadow: inset 4px 0 0 #1a7f37; }
		.fm-cat-admin select.fm-c-stato.is-in_arrivo { border-color: #9a6700; box-shadow: inset 4px 0 0 #9a6700; }
		.fm-cat-admin .fm-cat-salva { position: sticky; bottom: 0; background: #f0f0f1; padding: 12px 0; margin: 0; }
	</style>
	<script>
		document.querySelectorAll('.fm-c-stato').forEach(function (s) {
			s.addEventListener('change', function () { s.className = 'fm-c-stato is-' + s.value; });
		});
	</script>
	<?php
}

add_action( 'admin_post_fm_catalogo_salva', function () {
	check_admin_referer( 'fm_catalogo_salva' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Permessi insufficienti.', 403 );
	}
	if ( isset( $_POST['fm_catalogo_anni'] ) ) {
		preg_match_all( '/\d{4}/', sanitize_text_field( wp_unslash( $_POST['fm_catalogo_anni'] ) ), $m );
		$anni = array_unique( array_filter( array_map( 'intval', $m[0] ), fn( $y ) => $y >= 2000 && $y <= 2100 ) );
		rsort( $anni );
		if ( $anni ) {
			update_option( 'fm_catalogo_anni', implode( ', ', $anni ) );
		}
	}
	$righe = isset( $_POST['moto'] ) && is_array( $_POST['moto'] ) ? wp_unslash( $_POST['moto'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ogni campo è ripulito sotto
	foreach ( $righe as $id => $r ) {
		$id = absint( $id );
		if ( ! $id || FM_MOTO !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || empty( $r['c'] ) ) {
			continue;
		}
		foreach ( [ 'stato' => 'fm_stato', 'anno' => 'fm_anno', 'nota' => 'fm_nota' ] as $campo => $meta ) {
			if ( isset( $r[ $campo ] ) ) {
				$val = fm_catalogo_pulisci( $meta, $r[ $campo ] );
				if ( (string) get_post_meta( $id, $meta, true ) !== (string) $val ) {
					update_post_meta( $id, $meta, $val );
				}
			}
		}
		$post   = get_post( $id );
		$status = empty( $r['visibile'] ) ? 'draft' : 'publish';
		$order  = isset( $r['ordine'] ) ? (int) $r['ordine'] : $post->menu_order;
		if ( $post->post_status !== $status || (int) $post->menu_order !== $order ) {
			wp_update_post( [ 'ID' => $id, 'post_status' => $status, 'menu_order' => $order ] );
		}
	}
	wp_safe_redirect( admin_url( 'admin.php?page=fm-catalogo&fm_salvato=1' ) );
	exit;
} );

/* ------------------------------------------------------------------ *
 * Scheda della moto: riquadro "Dati della moto"
 * ------------------------------------------------------------------ */
add_action( 'add_meta_boxes_' . FM_MOTO, function () {
	add_meta_box( 'fm_moto_dati', 'Dati della moto', 'fm_catalogo_metabox', FM_MOTO, 'normal', 'high' );
} );

function fm_catalogo_metabox( $post ) {
	wp_nonce_field( 'fm_moto_salva', 'fm_moto_nonce' );
	$is_new = 'auto-draft' === $post->post_status;
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( fm_catalogo_campi() as $key => [ $label, $type, $opts, $help ] ) {
		$val = get_post_meta( $post->ID, $key, true );
		if ( $is_new && '' === $val ) {
			$val = [ 'fm_anno' => fm_catalogo_anni()[0], 'fm_stato' => 'su_ordinazione', 'fm_marca' => 'fantic' ][ $key ] ?? '';
		}
		$id = esc_attr( $key );
		echo '<tr><th scope="row"><label for="' . $id . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'select':
				echo '<select id="' . $id . '" name="' . $id . '">';
				foreach ( $opts as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select>';
				break;
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . $id . '" name="' . $id . '" value="1"' . checked( (int) $val, 1, false ) . '> ' . esc_html( $help ) . '</label>';
				$help = '';
				break;
			case 'textarea':
				echo '<textarea id="' . $id . '" name="' . $id . '" rows="2" class="large-text">' . esc_textarea( $val ) . '</textarea>';
				break;
			default:
				$list = $opts ? ' list="' . $id . '_opts"' : '';
				$cls  = 'number' === $type ? 'small-text' : 'regular-text';
				echo '<input type="' . esc_attr( $type ) . '" id="' . $id . '" name="' . $id . '" value="' . esc_attr( $val ) . '" class="' . $cls . '"' . $list . '>';
				if ( $opts ) {
					echo '<datalist id="' . $id . '_opts">';
					foreach ( $opts as $o ) {
						echo '<option value="' . esc_attr( $o ) . '">';
					}
					echo '</datalist>';
				}
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">La foto si imposta nel riquadro «Foto della moto» a destra. «Pubblica» = visibile sul sito, «Bozza» = nascosta.</p>';
}

add_action( 'save_post_' . FM_MOTO, function ( $post_id ) {
	if ( ! isset( $_POST['fm_moto_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['fm_moto_nonce'] ), 'fm_moto_salva' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	foreach ( array_keys( fm_catalogo_campi() ) as $key ) {
		$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- fm_catalogo_pulisci
		update_post_meta( $post_id, $key, fm_catalogo_pulisci( $key, $raw ) );
	}
} );

/* ------------------------------------------------------------------ *
 * Elenco "Tutte le moto": colonne, ordine del listino, azioni di gruppo
 * ------------------------------------------------------------------ */
add_filter( 'manage_' . FM_MOTO . '_posts_columns', function ( $cols ) {
	return [
		'cb'           => $cols['cb'],
		'fm_foto'      => 'Foto',
		'title'        => 'Moto',
		'fm_marca'     => 'Marca',
		'fm_categoria' => 'Categoria',
		'fm_anno'      => 'Anno',
		'fm_stato'     => 'Disponibilità',
	];
} );
add_action( 'manage_' . FM_MOTO . '_posts_custom_column', function ( $col, $id ) {
	switch ( $col ) {
		case 'fm_foto':
			echo has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, [ 64, 43 ], [ 'style' => 'width:64px;height:43px;object-fit:contain;background:#fff' ] ) : '—';
			break;
		case 'fm_marca':
			echo esc_html( fm_catalogo_marche()[ get_post_meta( $id, 'fm_marca', true ) ]['nome'] ?? '' );
			break;
		case 'fm_stato':
			echo esc_html( fm_catalogo_stati()[ get_post_meta( $id, 'fm_stato', true ) ] ?? '' );
			break;
		default:
			echo esc_html( (string) get_post_meta( $id, $col, true ) );
	}
}, 10, 2 );
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() && $q->is_main_query() && FM_MOTO === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
		$q->set( 'orderby', [ 'menu_order' => 'ASC', 'title' => 'ASC' ] );
	}
} );
add_filter( 'bulk_actions-edit-' . FM_MOTO, function ( $actions ) {
	foreach ( fm_catalogo_stati() as $k => $label ) {
		$actions[ 'fm_stato_' . $k ] = 'Segna «' . $label . '»';
	}
	return $actions;
} );
add_filter( 'handle_bulk_actions-edit-' . FM_MOTO, function ( $redirect, $action, $ids ) {
	if ( ! str_starts_with( $action, 'fm_stato_' ) ) {
		return $redirect;
	}
	$stato = fm_catalogo_pulisci( 'fm_stato', substr( $action, 9 ) );
	foreach ( $ids as $id ) {
		if ( current_user_can( 'edit_post', $id ) ) {
			update_post_meta( $id, 'fm_stato', $stato );
		}
	}
	return add_query_arg( 'fm_aggiornate', count( $ids ), $redirect );
}, 10, 3 );
add_action( 'admin_notices', function () {
	if ( isset( $_GET['fm_aggiornate'] ) && FM_MOTO === get_current_screen()->post_type ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf( '<div class="notice notice-success is-dismissible"><p>Disponibilità aggiornata per %d moto.</p></div>', absint( $_GET['fm_aggiornate'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
} );

/* ------------------------------------------------------------------ *
 * Sito: [fm_catalogo]
 * ------------------------------------------------------------------ */
add_shortcode( 'fm_catalogo', 'fm_catalogo_render' );

function fm_catalogo_render() {
	$anni = fm_catalogo_anni();
	$per  = []; // anno => marca => categoria => [post]
	foreach ( fm_catalogo_tutte( 'publish' ) as $m ) {
		$anno = (int) get_post_meta( $m->ID, 'fm_anno', true );
		if ( in_array( $anno, $anni, true ) ) {
			$per[ $anno ][ get_post_meta( $m->ID, 'fm_marca', true ) ][ get_post_meta( $m->ID, 'fm_categoria', true ) ?: 'Altri modelli' ][] = $m;
		}
	}
	if ( ! $per ) {
		return '<p>Il catalogo è in aggiornamento: chiamaci per conoscere i modelli disponibili.</p>';
	}
	$marche = fm_catalogo_marche();
	$stati  = fm_catalogo_stati();
	$logo   = fn( $file ) => esc_url( get_stylesheet_directory_uri() . '/assets/' . $file );

	ob_start();
	echo '<div class="fm-catalogo alignwide">';
	echo '<div class="fm-cat-tools"><p class="fm-cat-legenda"><span class="screen-reader-text">Legenda: </span>';
	foreach ( $stati as $k => $label ) {
		echo '<span class="fm-badge is-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</span> ';
	}
	echo '</p><label class="fm-cat-filtro" hidden><input type="checkbox"> Mostra solo le moto in sede</label></div>';

	$primo = true;
	foreach ( $anni as $anno ) {
		if ( empty( $per[ $anno ] ) ) {
			continue;
		}
		$tot  = 0;
		$sede = 0;
		array_walk_recursive( $per[ $anno ], function ( $m ) use ( &$tot, &$sede ) {
			++$tot;
			$sede += ( 'in_sede' === get_post_meta( $m->ID, 'fm_stato', true ) ) ? 1 : 0;
		} );
		printf(
			'<details class="fm-cat-anno"%s><summary><span class="fm-cat-anno-t">Gamma %d</span><span class="fm-cat-anno-n">%d modelli · %d in sede</span></summary>',
			$primo ? ' open' : '',
			(int) $anno,
			(int) $tot,
			(int) $sede
		);
		$primo = false;
		foreach ( $marche as $mk => $marca ) {
			if ( empty( $per[ $anno ][ $mk ] ) ) {
				continue;
			}
			echo '<section class="fm-cat-marca">';
			echo '<header class="fm-cat-marca-h"><h3><img src="' . $logo( $marca['logo'] ) . '" alt="' . esc_attr( $marca['nome'] ) . '" width="120" height="40" loading="lazy"></h3>';
			echo '<a href="' . esc_url( $marca['sito'] ) . '" target="_blank" rel="noopener">Sito ufficiale ' . esc_html( $marca['nome'] ) . ' ↗</a></header>';
			foreach ( $per[ $anno ][ $mk ] as $cat => $lista ) {
				echo '<div class="fm-cat-gruppo"><h4>' . esc_html( $cat ) . '</h4><ul class="fm-cat-grid">';
				foreach ( $lista as $m ) {
					echo fm_catalogo_card( $m, $marca, $logo( $marca['logo'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escape in fm_catalogo_card
				}
				echo '</ul></div>';
			}
			echo '</section>';
		}
		echo '</details>';
	}
	echo '</div>';

	// Filtro "solo in sede": senza JavaScript resta nascosto e si vedono tutte le moto.
	wp_register_script( 'fm-catalogo', false, [], '1', true );
	wp_enqueue_script( 'fm-catalogo' );
	wp_add_inline_script( 'fm-catalogo', "document.querySelectorAll('.fm-catalogo').forEach(function(r){var f=r.querySelector('.fm-cat-filtro');if(!f){return;}f.hidden=false;f.querySelector('input').addEventListener('change',function(e){r.classList.toggle('is-solo-sede',e.target.checked);});});" );
	return ob_get_clean();
}

function fm_catalogo_card( $m, $marca, $logo_url ) {
	$stato = get_post_meta( $m->ID, 'fm_stato', true ) ?: 'su_ordinazione';
	$nome  = get_the_title( $m );
	$dati  = array_filter( [
		( $cc = get_post_meta( $m->ID, 'fm_cc', true ) ) ? $cc . ' cc' : '',
		( $t = get_post_meta( $m->ID, 'fm_tempi', true ) ) ? ( 'elettrico' === $t ? 'Elettrica' : $t ) : '',
		( $p = get_post_meta( $m->ID, 'fm_patente', true ) ) ? ( preg_match( '/^(AM|A1|A2|A)\b/', $p ) ? 'Patente ' . $p : $p ) : '',
	] );
	$colori = get_post_meta( $m->ID, 'fm_colori', true );
	$nota   = get_post_meta( $m->ID, 'fm_nota', true );
	$verif  = get_post_meta( $m->ID, 'fm_verifica', true );
	$link   = get_post_meta( $m->ID, 'fm_link', true );

	$foto = has_post_thumbnail( $m )
		? get_the_post_thumbnail( $m, 'medium_large', [ 'loading' => 'lazy', 'alt' => $nome . ' – ' . $marca['foto'], 'sizes' => '(max-width: 600px) 100vw, 360px' ] )
		: '<span class="fm-moto-ph"><img src="' . esc_url( $logo_url ) . '" alt="" width="120" height="40" loading="lazy"><span>Foto in arrivo</span></span>';

	$h  = '<li class="fm-moto is-' . esc_attr( $stato ) . '">';
	$h .= '<div class="fm-moto-foto">' . $foto . ( get_post_meta( $m->ID, 'fm_novita', true ) ? '<span class="fm-moto-novita">Novità</span>' : '' ) . '</div>';
	$h .= '<div class="fm-moto-body"><h5 class="fm-moto-nome">' . esc_html( $nome ) . '</h5>';
	if ( $dati ) {
		$h .= '<p class="fm-moto-dati">' . esc_html( implode( ' · ', $dati ) ) . '</p>';
	}
	if ( $colori ) {
		$h .= '<p class="fm-moto-colori"><span>Colori:</span> ' . esc_html( $colori ) . '</p>';
	}
	$h .= '<p class="fm-moto-stato"><span class="fm-badge is-' . esc_attr( $stato ) . '">' . esc_html( fm_catalogo_stati()[ $stato ] ?? '' ) . '</span>';
	if ( $nota ) {
		$h .= ' <span class="fm-moto-nota">' . esc_html( $nota ) . '</span>';
	}
	$h .= '</p>';
	if ( $verif ) {
		$h .= '<p class="fm-moto-verifica"><mark class="fm-verify">' . esc_html( $verif ) . '</mark></p>';
	}
	if ( $link ) {
		$h .= '<a class="fm-moto-link" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">Scheda ufficiale<span class="screen-reader-text"> di ' . esc_html( $nome ) . '</span> ↗</a>';
	}
	return $h . '</div></li>';
}
