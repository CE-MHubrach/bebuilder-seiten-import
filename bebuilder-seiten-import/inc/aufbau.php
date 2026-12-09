<?php
/**
 * Aufbau-Export (nur lesend): BeBuilder-Aufbau vorhandener Seiten, Beiträge und Templates.
 *
 * Grundlage, um für eine bestehende Website Komponenten-Spezifikationen aus dem tatsächlichen
 * Aufbau abzuleiten, statt ihn nachzubauen. Der Export liest mfn-page-items wie BeTheme
 * (serialisiert oder „encode“), dazu Seitenoptionen (Meta-Schlüssel mfn…, nur einfache Werte).
 * Er schreibt nichts, stellt keine externen Anfragen und enthält keine Benutzer- oder
 * Formulareinsendungsdaten. Download unter admin-post.php?action=bsi_aufbau (Nonce,
 * manage_options), einzeln (id) oder für alle Beiträge mit BeBuilder (alle=1).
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
	return array( 'page', 'post', 'template' );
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
 * Aufbau eines Beitrags oder null, wenn Typ unzulässig oder kein BeBuilder-Aufbau vorhanden ist.
 *
 * @param int $post_id Post-ID.
 * @return array|null
 */
function bsi_aufbau_daten( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! in_array( $post->post_type, bsi_aufbau_typen(), true ) || 'trash' === $post->post_status ) {
		return null;
	}
	$items = bsi_import_dekodiere( get_post_meta( $post->ID, 'mfn-page-items', true ) );
	if ( ! is_array( $items ) || array() === $items ) {
		return null;
	}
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
		'uebersicht'     => bsi_aufbau_uebersicht( $items ),
		'aufbau'         => $items,
	);
}

/**
 * IDs aller Beiträge der zulässigen Typen mit BeBuilder-Aufbau.
 *
 * @return int[]
 */
function bsi_aufbau_alle_ids() {
	$ids = get_posts(
		array(
			'post_type'      => bsi_aufbau_typen(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmaliger Export in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			'meta_key'       => 'mfn-page-items', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmaliger Export in der Verwaltung.
		)
	);
	return array_map( 'intval', $ids );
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
		wp_die( esc_html__( 'Kein BeBuilder-Aufbau für diese ID (oder Typ nicht zulässig).', 'bebuilder-seiten-import' ), 404 );
	}
	$host = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="aufbau-' . $host . '-' . ( $alle ? 'alle' : $id ) . '-' . gmdate( 'Ymd-Hi' ) . '.json"' );
	echo wp_json_encode(
		array(
			'erstellt'    => gmdate( 'c' ),
			'plugin'      => BSI_VERSION,
			'betheme'     => bsi_import_betheme_version(),
			'speicherart' => '' === bsi_import_speicherart() ? 'serialisiert' : bsi_import_speicherart(),
			'eintraege'   => $liste,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	exit;
}
add_action( 'admin_post_bsi_aufbau', 'bsi_aufbau_herunterladen' );
