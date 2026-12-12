<?php
/**
 * Bestandsanalyse (nur lesend): Was ist auf dieser Website vorhanden, bevor importiert wird?
 *
 * Werkzeuge → Seiten-Import zeigt die Analyse auch ohne registriertes Projekt und bietet sie
 * als JSON-Datei zum Herunterladen an. Die Analyse schreibt nichts, stellt keine externen
 * Anfragen und enthält keine Benutzer- oder Kontaktdaten aus Formulareinsendungen.
 *
 * Inhalt: WordPress, PHP, Themes und Plugins mit Versionen, Grundeinstellungen, Seiten mit
 * Pfad, Status, BeBuilder-Nutzung und Import-Kennung, doppelte Pfade (Entwurf und
 * veröffentlichte Seite mit gleichem Slug), Menüs und ihre Positionen, theme_mods des aktiven
 * Themes, ausgewählte BeTheme-Optionen und externe Adressen in den BeTheme-Optionen,
 * Contact-Form-7-Formulare mit ihren Feldtypen, BeTheme-Templates und Medien ohne Alt-Text.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * BeTheme-Optionen, deren Wert die Analyse zeigt (Schlüssel der Option „betheme“, im
 * Plugin bereits verwendet oder in der Generalprobe als wirksam auf neue Seiten belegt).
 *
 * @return string[]
 */
function bsi_bestand_betheme_schluessel() {
	return array( 'google-font-mode', 'background-body', 'color-text', 'error404-page', 'error404-header', 'error404-footer' );
}

/**
 * BeTheme-Optionen mit freiem Code; die Analyse zeigt Länge und Auffälligkeiten, nicht den Inhalt.
 *
 * @return string[]
 */
function bsi_bestand_betheme_code() {
	return array( 'custom-css', 'custom-js', 'footer-copy' );
}

/**
 * Hostnamen externer Adressen in einem Text (ohne die eigene Domain).
 *
 * @param string $text Text.
 * @return string[]
 */
function bsi_bestand_hosts( $text ) {
	$eigen = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	preg_match_all( '~(?:https?:)?//([a-z0-9.-]+\.[a-z]{2,})~i', (string) $text, $m );
	$hosts = array_unique( array_map( 'strtolower', $m[1] ) );
	return array_values(
		array_filter(
			$hosts,
			function ( $h ) use ( $eigen ) {
				return $h !== $eigen && 'www.' . $h !== $eigen && 'www.' . $eigen !== $h;
			}
		)
	);
}

/**
 * Seiten (alle Status außer Papierkorb und automatischen Entwürfen).
 *
 * @return array
 */
function bsi_bestand_seiten() {
	$ids    = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmalige Analyse in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
	$start  = (int) get_option( 'page_on_front' );
	$seiten = array();
	foreach ( $ids as $id ) {
		$items = get_post_meta( $id, 'mfn-page-items', true );
		// Import-Kennung: Meta-Schlüssel des registrierten Projekts, sonst jeder Schlüssel „_<präfix>_page_id“.
		$import = (string) get_post_meta( $id, bsi_meta( 'page_id' ), true );
		if ( '' === $import ) {
			foreach ( (array) get_post_meta( $id ) as $schluessel => $werte ) {
				if ( preg_match( '/^_[a-z0-9]+_page_id$/', (string) $schluessel ) ) {
					$import = (string) reset( $werte );
					break;
				}
			}
		}
		$seiten[] = array(
			'id'         => (int) $id,
			'pfad'       => '/' . get_page_uri( $id ),
			'titel'      => get_the_title( $id ),
			'status'     => get_post_status( $id ),
			'geaendert'  => get_post_modified_time( 'Y-m-d H:i', false, $id ),
			'bebuilder'  => '' !== $items && null !== $items && array() !== $items,
			'import'     => $import,
			'startseite' => $start === (int) $id,
			'eltern'     => (int) wp_get_post_parent_id( $id ),
		);
	}
	return $seiten;
}

/**
 * Pfade, die mehrere Seiten tragen (etwa ein Entwurf aus dem Import neben der veröffentlichten
 * Altseite). Beim Veröffentlichen erhält die neue Seite sonst einen Slug mit „-2“.
 *
 * @param array $seiten Ergebnis von bsi_bestand_seiten().
 * @return array Pfad → Liste von „#ID (Status)“.
 */
function bsi_bestand_doppelte_pfade( $seiten ) {
	$pfade = array();
	foreach ( $seiten as $s ) {
		$pfade[ $s['pfad'] ][] = '#' . $s['id'] . ' (' . $s['status'] . ')';
	}
	return array_filter(
		$pfade,
		function ( $liste ) {
			return count( $liste ) > 1;
		}
	);
}

/**
 * Aktive Plugins mit Name und Version, dazu Must-Use-Plugins.
 *
 * @return array
 */
function bsi_bestand_plugins() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$alle  = get_plugins();
	$aktiv = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $datei ) {
		$aktiv[] = array(
			'datei'   => (string) $datei,
			'name'    => isset( $alle[ $datei ]['Name'] ) ? (string) $alle[ $datei ]['Name'] : '',
			'version' => isset( $alle[ $datei ]['Version'] ) ? (string) $alle[ $datei ]['Version'] : '',
		);
	}
	$mu = array();
	foreach ( get_mu_plugins() as $datei => $info ) {
		$mu[] = array(
			'datei' => (string) $datei,
			'name'  => (string) $info['Name'],
		);
	}
	return array(
		'aktiv'    => $aktiv,
		'inaktiv'  => count( $alle ) - count( $aktiv ),
		'must_use' => $mu,
	);
}

/**
 * Menüs mit Anzahl der Einträge und zugeordneten Positionen.
 *
 * @return array
 */
function bsi_bestand_menues() {
	$positionen = get_nav_menu_locations();
	$menues     = array();
	foreach ( wp_get_nav_menus() as $menue ) {
		$menues[] = array(
			'name'       => $menue->name,
			'eintraege'  => (int) $menue->count,
			'positionen' => array_keys( array_filter( $positionen, fn( $id ) => (int) $id === (int) $menue->term_id ) ),
		);
	}
	return $menues;
}

/**
 * Ausgewählte BeTheme-Optionen, Code-Optionen nur als Kennzahlen, externe Adressen.
 *
 * @return array
 */
function bsi_bestand_betheme() {
	$o = get_option( 'betheme' );
	if ( ! is_array( $o ) ) {
		return array();
	}
	$werte = array();
	foreach ( bsi_bestand_betheme_schluessel() as $k ) {
		$werte[ $k ] = isset( $o[ $k ] ) ? ( is_scalar( $o[ $k ] ) ? (string) $o[ $k ] : wp_json_encode( $o[ $k ] ) ) : null;
	}
	$code = array();
	foreach ( bsi_bestand_betheme_code() as $k ) {
		$t          = isset( $o[ $k ] ) && is_string( $o[ $k ] ) ? $o[ $k ] : '';
		$code[ $k ] = array(
			'zeichen' => strlen( $t ),
			'skript'  => false !== stripos( $t, '<script' ),
			'json_ld' => false !== stripos( $t, 'application/ld+json' ),
			'hosts'   => bsi_bestand_hosts( $t ),
		);
	}
	$extern = array();
	foreach ( $o as $k => $v ) {
		$hosts = bsi_bestand_hosts( is_scalar( $v ) ? (string) $v : (string) wp_json_encode( $v ) );
		if ( $hosts ) {
			$extern[ (string) $k ] = $hosts;
		}
	}
	return array(
		'werte'            => $werte,
		'code'             => $code,
		'externe_adressen' => $extern,
	);
}

/**
 * Contact-Form-7-Formulare mit Feldtypen (ohne Empfänger und Inhalte).
 *
 * @return array
 */
function bsi_bestand_formulare() {
	if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
		return array();
	}
	$liste = array();
	foreach ( WPCF7_ContactForm::find() as $f ) {
		$typen = array();
		foreach ( $f->scan_form_tags() as $tag ) {
			$typen[] = rtrim( (string) $tag->type, '*' );
		}
		$liste[] = array(
			'id'     => (int) $f->id(),
			'titel'  => $f->title(),
			'felder' => array_values( array_unique( $typen ) ),
		);
	}
	return $liste;
}

/**
 * BeTheme-Templates nach Typ und Medien ohne Alt-Text.
 *
 * @return array
 */
function bsi_bestand_inhalte() {
	$templates = array();
	foreach ( get_posts(
		array(
			'post_type'      => 'template',
			'post_status'    => 'any',
			'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmalige Analyse in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	) as $id ) {
		$typ               = (string) get_post_meta( $id, 'mfn_template_type', true );
		$typ               = '' === $typ ? 'ohne Typ' : $typ;
		$templates[ $typ ] = isset( $templates[ $typ ] ) ? $templates[ $typ ] + 1 : 1;
	}
	$bilder   = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- einmalige Analyse in der Verwaltung, nur IDs.
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$ohne_alt = 0;
	foreach ( $bilder as $id ) {
		$ohne_alt += '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ? 1 : 0;
	}
	return array(
		'templates'       => $templates,
		'bilder'          => count( $bilder ),
		'bilder_ohne_alt' => $ohne_alt,
	);
}

/**
 * Gesamte Analyse.
 *
 * @return array
 */
function bsi_bestand_analyse() {
	global $wp_version;
	$theme  = wp_get_theme();
	$seiten = bsi_bestand_seiten();
	$mods   = get_theme_mods();
	return array(
		'erstellt'       => gmdate( 'c' ),
		'plugin'         => BSI_VERSION,
		'umgebung'       => array(
			'wordpress' => (string) $wp_version,
			'php'       => PHP_VERSION,
			'theme'     => $theme->get_stylesheet() . ' ' . $theme->get( 'Version' ),
			'eltern'    => $theme->parent() ? $theme->parent()->get_stylesheet() . ' ' . $theme->parent()->get( 'Version' ) : '',
			'betheme'   => function_exists( 'bsi_import_betheme_version' ) ? bsi_import_betheme_version() : '',
		),
		'einstellungen'  => array(
			'show_on_front'          => (string) get_option( 'show_on_front' ),
			'page_on_front'          => (int) get_option( 'page_on_front' ),
			'permalink_structure'    => (string) get_option( 'permalink_structure' ),
			'blog_public'            => (string) get_option( 'blog_public' ),
			'default_comment_status' => (string) get_option( 'default_comment_status' ),
			'show_avatars'           => (string) get_option( 'show_avatars' ),
			'timezone_string'        => (string) get_option( 'timezone_string' ),
		),
		'plugins'        => bsi_bestand_plugins(),
		'seiten'         => $seiten,
		'doppelte_pfade' => bsi_bestand_doppelte_pfade( $seiten ),
		'menues'         => bsi_bestand_menues(),
		'theme_mods'     => array(
			'schluessel'         => is_array( $mods ) ? array_map( 'strval', array_keys( $mods ) ) : array(),
			'nav_menu_locations' => get_nav_menu_locations(),
		),
		'betheme'        => bsi_bestand_betheme(),
		'formulare'      => bsi_bestand_formulare(),
		'inhalte'        => bsi_bestand_inhalte(),
	);
}

/**
 * Download der Analyse als JSON (admin-post.php?action=bsi_bestand).
 */
function bsi_bestand_herunterladen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Keine Berechtigung.', 'bebuilder-seiten-import' ), 403 );
	}
	check_admin_referer( 'bsi_bestand' );
	$host = sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="bestand-' . $host . '-' . gmdate( 'Ymd-Hi' ) . '.json"' );
	echo wp_json_encode( bsi_bestand_analyse(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}
add_action( 'admin_post_bsi_bestand', 'bsi_bestand_herunterladen' );

/**
 * Abschnitt auf der Werkzeugseite (zugeklappt); auch ohne registriertes Projekt.
 */
function bsi_bestand_abschnitt() {
	// Ab 2.0.0 nur auf Anforderung berechnet (rund 270 Abfragen); die Downloads stehen immer bereit.
	$zeigen = isset( $_GET['bsi_bestand'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige, nichts wird geschrieben.
	echo '<details id="bsi-bestand" style="margin:1em 0 2em"' . ( $zeigen ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Bestandsanalyse (nur lesend)', 'bebuilder-seiten-import' ) . '</strong></summary>';
	if ( ! $zeigen ) {
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bsi_bestand' ), 'bsi_bestand' ) ) . '">' . esc_html__( 'Als JSON herunterladen', 'bebuilder-seiten-import' ) . '</a> <a class="button" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export: Aufbau und Inhalte aller Seiten, Beiträge, Portfolio-Einträge und Templates (JSON)', 'bebuilder-seiten-import' ) . '</a></p>';
		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=bsi-seiten-import&bsi_bestand=1#bsi-bestand' ) ) . '">' . esc_html__( 'Analyse hier anzeigen', 'bebuilder-seiten-import' ) . '</a></p></details>';
		return;
	}
	$a = bsi_bestand_analyse();
	echo '<p>' . esc_html__( 'Zeigt, was auf dieser Website vorhanden ist. Die Analyse ändert nichts und stellt keine externen Anfragen.', 'bebuilder-seiten-import' ) . '</p>';
	echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bsi_bestand' ), 'bsi_bestand' ) ) . '">' . esc_html__( 'Als JSON herunterladen', 'bebuilder-seiten-import' ) . '</a> <a class="button" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export: Aufbau und Inhalte aller Seiten, Beiträge, Portfolio-Einträge und Templates (JSON)', 'bebuilder-seiten-import' ) . '</a></p>';
	echo '<p>' . esc_html__( 'Der Inhalte-Export liest BeBuilder-Aufbau, Inhalte, SEO-Felder und den Stand (Prüfsumme) jedes Eintrags. Grundlage, um die Website als Daten zu führen und Änderungen von Hand abzugleichen. Er ändert nichts.', 'bebuilder-seiten-import' ) . '</p>';

	echo '<h3>' . esc_html__( 'Umgebung', 'bebuilder-seiten-import' ) . '</h3><ul>';
	foreach ( array_merge( $a['umgebung'], $a['einstellungen'] ) as $k => $v ) {
		echo '<li><code>' . esc_html( $k ) . '</code>: ' . esc_html( (string) $v ) . '</li>';
	}
	echo '<li>' . esc_html__( 'Aktive Plugins:', 'bebuilder-seiten-import' ) . ' ' . esc_html( implode( ', ', array_map( fn( $p ) => trim( $p['name'] . ' ' . $p['version'] ), $a['plugins']['aktiv'] ) ) ) . '</li>';
	echo '<li>' . esc_html__( 'Must-Use-Plugins:', 'bebuilder-seiten-import' ) . ' ' . esc_html( implode( ', ', array_map( fn( $p ) => '' !== $p['name'] ? $p['name'] : $p['datei'], $a['plugins']['must_use'] ) ) ) . '</li></ul>';

	echo '<h3>' . esc_html__( 'Seiten', 'bebuilder-seiten-import' ) . '</h3>';
	bsi_admin_tabelle_auf( __( 'Seiten im Bestand', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html__( 'Pfad', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Titel', 'bebuilder-seiten-import' ) . '</th><th>Status</th><th>BeBuilder</th><th>Import</th><th>' . esc_html__( 'Geändert', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aufbau', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
	foreach ( $a['seiten'] as $s ) {
		echo '<tr><td>' . (int) $s['id'] . '</td><td><code>' . esc_html( $s['pfad'] ) . '</code>' . ( $s['startseite'] ? ' ' . esc_html__( '(Startseite)', 'bebuilder-seiten-import' ) : '' ) . '</td><td>' . esc_html( $s['titel'] ) . '</td><td>' . esc_html( $s['status'] ) . '</td><td>' . ( $s['bebuilder'] ? '✓' : '–' ) . '</td><td>' . esc_html( '' !== $s['import'] ? $s['import'] : '–' ) . '</td><td>' . esc_html( $s['geaendert'] ) . '</td><td>' . ( $s['bebuilder'] ? '<a href="' . esc_url( bsi_aufbau_url( $s['id'] ) ) . '">JSON</a>' : '–' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
	if ( $a['doppelte_pfade'] ) {
		echo '<p><strong>' . esc_html__( 'Pfade mit mehreren Seiten:', 'bebuilder-seiten-import' ) . '</strong> ';
		$teile = array();
		foreach ( $a['doppelte_pfade'] as $pfad => $liste ) {
			$teile[] = $pfad . ' → ' . implode( ', ', $liste );
		}
		echo esc_html( implode( '; ', $teile ) ) . '. ' . esc_html__( 'Beim Veröffentlichen erhält eine Seite neben einer anderen mit gleichem Pfad einen Slug mit „-2“; die andere Seite vorher in den Papierkorb legen.', 'bebuilder-seiten-import' ) . '</p>';
	}

	echo '<h3>' . esc_html__( 'Theme, Menüs, Formulare, Medien', 'bebuilder-seiten-import' ) . '</h3><ul>';
	foreach ( $a['menues'] as $m ) {
		echo '<li>' . esc_html__( 'Menü', 'bebuilder-seiten-import' ) . ' „' . esc_html( $m['name'] ) . '“: ' . (int) $m['eintraege'] . ' ' . esc_html__( 'Einträge', 'bebuilder-seiten-import' ) . ', ' . esc_html__( 'Position', 'bebuilder-seiten-import' ) . ' ' . esc_html( $m['positionen'] ? implode( ', ', $m['positionen'] ) : '–' ) . '</li>';
	}
	echo '<li>theme_mods: ' . esc_html( implode( ', ', $a['theme_mods']['schluessel'] ) ) . '</li>';
	if ( $a['betheme'] ) {
		foreach ( $a['betheme']['werte'] as $k => $v ) {
			echo '<li>BeTheme <code>' . esc_html( $k ) . '</code>: ' . esc_html( null === $v ? '–' : $v ) . '</li>';
		}
		foreach ( $a['betheme']['code'] as $k => $c ) {
			echo '<li>BeTheme <code>' . esc_html( $k ) . '</code>: ' . (int) $c['zeichen'] . ' ' . esc_html__( 'Zeichen', 'bebuilder-seiten-import' ) . ( $c['skript'] ? ', Skript' : '' ) . ( $c['json_ld'] ? ', JSON-LD' : '' ) . ( $c['hosts'] ? ', ' . esc_html( implode( ', ', $c['hosts'] ) ) : '' ) . '</li>';
		}
		if ( $a['betheme']['externe_adressen'] ) {
			echo '<li>' . esc_html__( 'Externe Adressen in BeTheme-Optionen:', 'bebuilder-seiten-import' ) . ' ' . esc_html( implode( '; ', array_map( fn( $k, $h ) => $k . ' → ' . implode( ', ', $h ), array_keys( $a['betheme']['externe_adressen'] ), $a['betheme']['externe_adressen'] ) ) ) . '</li>';
		}
	}
	foreach ( $a['formulare'] as $f ) {
		echo '<li>' . esc_html__( 'Formular', 'bebuilder-seiten-import' ) . ' #' . (int) $f['id'] . ' „' . esc_html( $f['titel'] ) . '“: ' . esc_html( implode( ', ', $f['felder'] ) ) . '</li>';
	}
	foreach ( $a['inhalte']['templates'] as $typ => $n ) {
		echo '<li>BeTheme-Templates ' . esc_html( $typ ) . ': ' . (int) $n . '</li>';
	}
	echo '<li>' . esc_html__( 'Bilder in der Mediathek:', 'bebuilder-seiten-import' ) . ' ' . (int) $a['inhalte']['bilder'] . ', ' . esc_html__( 'ohne Alt-Text:', 'bebuilder-seiten-import' ) . ' ' . (int) $a['inhalte']['bilder_ohne_alt'] . '</li>';
	echo '</ul></details>';
}
