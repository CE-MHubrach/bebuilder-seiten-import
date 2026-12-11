<?php
/**
 * Aufbau- und Inhalte-Export (nur lesend): BeBuilder-Aufbau und Inhalte vorhandener Seiten,
 * Beiträge, Portfolio-Einträge und Templates.
 *
 * Grundlage, um eine bestehende Website als Daten zu führen (Schlüssel „aufbau“, „beitraege“,
 * „wp_id“ und „stand“ der Importdaten, ab 1.9.0) und um Handänderungen wieder abzugleichen.
 * Der Export liest mfn-page-items wie BeTheme (serialisiert oder „encode“), dazu Seitenoptionen
 * (Meta-Schlüssel mfn…, nur einfache Werte), Titel, Slug, Inhalt, Auszug, Begriffe, Beitragsbild,
 * SEO-Felder und den Stand (Prüfsumme, bsi_aend_stand). Er schreibt nichts, stellt keine externen
 * Anfragen und enthält keine Benutzer- oder Formulareinsendungsdaten. Download unter
 * admin-post.php?action=bsi_aufbau (Nonce, manage_options), einzeln (id) oder alle (alle=1).
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post-Typen, deren Aufbau exportiert werden darf.
 *
 * @return string[]
 */
function bsi_aufbau_typen() {
	return array( 'page', 'post', 'portfolio', 'template' );
}

/**
 * Meta-Schlüssel, die nicht als Seitenoption gelten (Aufbau, Vorschau, abgeleitete Daten).
 *
 * @return string[]
 */
function bsi_aufbau_ausgenommen() {
	return array( 'mfn-page-items', 'mfn-builder-preview', 'mfn-page-items-seo', 'mfn-page-object', 'mfn-page-local-style', 'mfn-builder-preview-local-style' );
}

/**
 * Kurzübersicht eines Aufbaus: je Sektion Klassen, Global Section und Elementtypen je Wrap.
 *
 * @param array $items Dekodierter Wert von mfn-page-items.
 * @return array
 */
function bsi_aufbau_uebersicht( $items ) {
	$liste = array();
	foreach ( $items as $sektion ) {
		if ( ! is_array( $sektion ) ) {
			continue;
		}
		$attr  = isset( $sektion['attr'] ) && is_array( $sektion['attr'] ) ? $sektion['attr'] : array();
		$wraps = array();
		foreach ( ( isset( $sektion['wraps'] ) && is_array( $sektion['wraps'] ) ) ? $sektion['wraps'] : array() as $wrap ) {
			$typen = array();
			foreach ( ( is_array( $wrap ) && isset( $wrap['items'] ) && is_array( $wrap['items'] ) ) ? $wrap['items'] : array() as $item ) {
				$typen[] = is_array( $item ) && isset( $item['type'] ) ? (string) $item['type'] : '?';
			}
			$wraps[] = array(
				'size'  => is_array( $wrap ) && isset( $wrap['size'] ) ? (string) $wrap['size'] : '',
				'items' => $typen,
			);
		}
		$liste[] = array(
			'uid'            => isset( $sektion['uid'] ) ? (string) $sektion['uid'] : '',
			'classes'        => isset( $attr['classes'] ) ? (string) $attr['classes'] : '',
			'global_section' => isset( $sektion['mfn_global_section_id'] ) ? (string) $sektion['mfn_global_section_id'] : '',
			'wraps'          => $wraps,
		);
	}
	return $liste;
}

/**
 * Aufbau und Inhalt eines Beitrags oder null, wenn der Typ unzulässig ist. Ohne BeBuilder-Aufbau
 * (ab 1.9.0 mit exportiert) sind „aufbau“ null und „uebersicht“ leer.
 *
 * @param int $post_id Post-ID.
 * @return array|null
 */
function bsi_aufbau_daten( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! in_array( $post->post_type, bsi_aufbau_typen(), true ) || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
		return null;
	}
	$items    = bsi_import_dekodiere( get_post_meta( $post->ID, 'mfn-page-items', true ) );
	$items    = is_array( $items ) && array() !== $items ? $items : null;
	$bild     = max( 0, (int) get_post_thumbnail_id( $post ) );
	$optionen = array();
	foreach ( (array) get_post_meta( $post->ID ) as $schluessel => $werte ) {
		$schluessel = (string) $schluessel;
		if ( 0 !== strpos( $schluessel, 'mfn' ) || in_array( $schluessel, bsi_aufbau_ausgenommen(), true ) ) {
			continue;
		}
		$wert = reset( $werte );
		if ( is_scalar( $wert ) && ! is_serialized( (string) $wert ) && strlen( (string) $wert ) <= 500 ) {
			$optionen[ $schluessel ] = (string) $wert;
		}
	}
	return array(
		'id'             => (int) $post->ID,
		'typ'            => $post->post_type,
		'template_typ'   => 'template' === $post->post_type ? (string) get_post_meta( $post->ID, 'mfn_template_type', true ) : '',
		'titel'          => get_the_title( $post ),
		'pfad'           => 'page' === $post->post_type ? '/' . get_page_uri( $post ) : (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ),
		'status'         => $post->post_status,
		'geaendert'      => get_post_modified_time( 'Y-m-d H:i', false, $post ),
		'seitenoptionen' => $optionen,
		'uebersicht'     => null === $items ? array() : bsi_aufbau_uebersicht( $items ),
		'aufbau'         => $items,
		'stand'          => bsi_aend_stand( $post->ID ),
		'slug'           => (string) $post->post_name,
		'eltern'         => (int) $post->post_parent,
		'datum'          => (string) $post->post_date,
		'inhalt'         => (string) $post->post_content,
		'auszug'         => (string) $post->post_excerpt,
		'begriffe'       => bsi_aend_begriffe( $post ),
		'bild'           => $bild ? (string) wp_parse_url( (string) wp_get_attachment_url( $bild ), PHP_URL_PATH ) : '',
		'seo'            => bsi_aend_seo_lesen( $post->ID ),
		'titel_roh'      => (string) $post->post_title,
		'kennung'        => (string) get_post_meta( $post->ID, bsi_meta( in_array( $post->post_type, array( 'post', 'portfolio' ), true ) ? 'beitrag_id' : 'page_id' ), true ),
		'entwurf_von'    => (int) get_post_meta( $post->ID, BSI_AENDERUNGSENTWURF, true ),
	);
}

/**
 * IDs aller Beiträge der zulässigen Typen (ab 1.9.0 auch ohne BeBuilder-Aufbau).
 *
 * @return int[]
 */
function bsi_aufbau_alle_ids() {
	$ids = get_posts(
		array(
			'post_type'      => bsi_aufbau_typen(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 2000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmaliger Export in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	return array_map( 'intval', $ids );
}

/**
 * Mediathek für den Gesamtexport (ab 1.9.0): ID, Pfad, Alt-Text, Typ, Titel, Maße.
 * Grundlage für Bildprüfungen in den Projektdaten.
 *
 * @return array<int, array>
 */
function bsi_aufbau_medien() {
	$liste = array();
	$ids   = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 5000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmaliger Export in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	foreach ( $ids as $id ) {
		$meta    = wp_get_attachment_metadata( $id );
		$liste[] = array(
			'id'     => (int) $id,
			'pfad'   => (string) wp_parse_url( (string) wp_get_attachment_url( $id ), PHP_URL_PATH ),
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'typ'    => (string) get_post_mime_type( $id ),
			'titel'  => (string) get_post_field( 'post_title', $id ),
			'breite' => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'hoehe'  => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
		);
	}
	return $liste;
}

/**
 * Menüs mit Einträgen für den Gesamtexport (ab 1.9.0): Grundlage für Linkprüfungen.
 *
 * @return array<int, array>
 */
function bsi_aufbau_menues() {
	$orte  = get_nav_menu_locations();
	$liste = array();
	foreach ( wp_get_nav_menus() as $menue ) {
		$eintraege = array();
		foreach ( (array) wp_get_nav_menu_items( $menue->term_id, array( 'post_status' => 'any' ) ) as $e ) {
			$eintraege[] = array(
				'id'          => (int) $e->ID,
				'titel'       => (string) $e->post_title,
				'url'         => (string) $e->url,
				'typ'         => (string) $e->type,
				'objekt'      => (string) $e->object,
				'objekt_id'   => (int) $e->object_id,
				'eltern'      => (int) $e->menu_item_parent,
				'reihenfolge' => (int) $e->menu_order,
				'klassen'     => trim( implode( ' ', array_filter( (array) $e->classes ) ) ),
				'ziel'        => (string) $e->target,
			);
		}
		$liste[] = array(
			'id'        => (int) $menue->term_id,
			'name'      => (string) $menue->name,
			'orte'      => array_keys( array_filter( (array) $orte, fn( $m ) => (int) $m === (int) $menue->term_id ) ),
			'eintraege' => $eintraege,
		);
	}
	return $liste;
}

/**
 * Contact-Form-7-Formulare für den Gesamtexport (ab 1.9.0): nur Formular-Markup, ohne
 * Empfänger, Mailtexte und Einsendungen.
 *
 * @return array<int, array>
 */
function bsi_aufbau_formulare() {
	$liste = array();
	if ( ! post_type_exists( 'wpcf7_contact_form' ) ) {
		return $liste;
	}
	foreach ( get_posts(
		array(
			'post_type'      => 'wpcf7_contact_form',
			'post_status'    => 'any',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmaliger Export in der Verwaltung.
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	) as $f ) {
		$liste[] = array(
			'id'     => (int) $f->ID,
			'titel'  => (string) $f->post_title,
			'slug'   => (string) $f->post_name,
			'status' => (string) $f->post_status,
			'form'   => (string) get_post_meta( $f->ID, '_form', true ),
		);
	}
	return $liste;
}

/**
 * Begriffe der Taxonomien von Beiträgen und Portfolio für den Gesamtexport (ab 1.9.0), auch ungenutzte:
 * Grundlage für die Prüfung, ob ein Begriff in WordPress existiert (der Import legt keine an).
 *
 * @return array<string, array>
 */
function bsi_aufbau_begriffe() {
	$liste = array();
	foreach ( array( 'post', 'portfolio' ) as $typ ) {
		foreach ( bsi_aend_taxonomien( $typ ) as $tax ) {
			if ( isset( $liste[ $tax ] ) ) {
				continue;
			}
			$terme         = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => false,
				)
			);
			$liste[ $tax ] = array();
			foreach ( is_wp_error( $terme ) ? array() : $terme as $t ) {
				$liste[ $tax ][] = array(
					'slug'   => (string) $t->slug,
					'name'   => (string) $t->name,
					'anzahl' => (int) $t->count,
				);
			}
		}
	}
	return $liste;
}

/**
 * Zusätzliches CSS des aktiven Themes (Customizer) für den Gesamtexport (ab 1.9.0).
 *
 * @return string
 */
function bsi_aufbau_zusatz_css() {
	$post = wp_get_custom_css_post();
	return $post ? (string) $post->post_content : '';
}

/**
 * Adresse des Downloads (einzeln oder alle).
 *
 * @param int $post_id Post-ID oder 0 für alle.
 * @return string
 */
function bsi_aufbau_url( $post_id = 0 ) {
	$args = $post_id ? array( 'id' => (int) $post_id ) : array( 'alle' => 1 );
	return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'bsi_aufbau' ), $args ), admin_url( 'admin-post.php' ) ), 'bsi_aufbau' );
}

/**
 * Download des Aufbaus als JSON (admin-post.php?action=bsi_aufbau).
 */
function bsi_aufbau_herunterladen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Keine Berechtigung.', 'bebuilder-seiten-import' ), 403 );
	}
	check_admin_referer( 'bsi_aufbau' );
	$alle  = isset( $_GET['alle'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['alle'] ) );
	$id    = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
	$ids   = $alle ? bsi_aufbau_alle_ids() : array( $id );
	$liste = array();
	foreach ( $ids as $einzel ) {
		$daten = $einzel ? bsi_aufbau_daten( $einzel ) : null;
		if ( null !== $daten ) {
			$liste[] = $daten;
		}
	}
	if ( ! $alle && ! $liste ) {
		wp_die( esc_html__( 'Kein Beitrag dieser ID oder Typ nicht zulässig.', 'bebuilder-seiten-import' ), 404 );
	}
	$host  = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$extra = $alle ? array(
		'medien'     => bsi_aufbau_medien(),
		'menues'     => bsi_aufbau_menues(),
		'formulare'  => bsi_aufbau_formulare(),
		'begriffe'   => bsi_aufbau_begriffe(),
		'zusatz_css' => bsi_aufbau_zusatz_css(),
	) : array();
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="aufbau-' . $host . '-' . ( $alle ? 'alle' : $id ) . '-' . gmdate( 'Ymd-Hi' ) . '.json"' );
	echo wp_json_encode(
		array_merge(
			array(
				'erstellt'    => gmdate( 'c' ),
				'plugin'      => BSI_VERSION,
				'betheme'     => bsi_import_betheme_version(),
				'speicherart' => '' === bsi_import_speicherart() ? 'serialisiert' : bsi_import_speicherart(),
				'seo_plugin'  => bsi_import_seo_plugin(),
				'home'        => home_url( '/' ),
				'eintraege'   => $liste,
			),
			$extra
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	exit;
}
add_action( 'admin_post_bsi_aufbau', 'bsi_aufbau_herunterladen' );
