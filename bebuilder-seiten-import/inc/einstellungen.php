<?php
/**
 * Grundeinstellungen aus der Projektkonfiguration (Schlüssel „einstellungen“):
 * WordPress-Optionen aus einer festen Liste und Schlüssel der BeTheme-Option „betheme“.
 * Erst Trockenlauf (Ist/Soll), dann Übernehmen mit Sicherung; Zurücksetzen stellt
 * den Stand vor dem letzten Übernehmen wieder her.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress-Optionen, die das Plugin setzen darf (Einstellungen → Allgemein, Diskussion,
 * Lesen, Medien, Permalinks). Namen laut wp-admin/includes/schema.php. Bewusst nicht
 * enthalten: siteurl, home, admin_email, default_role, active_plugins, template u. ä.
 *
 * @return string[]
 */
function bsi_einst_wp_erlaubt() {
	return array(
		'blogname',
		'blogdescription',
		'timezone_string',
		'date_format',
		'time_format',
		'start_of_week',
		'permalink_structure',
		'default_comment_status',
		'default_ping_status',
		'default_pingback_flag',
		'comment_registration',
		'comment_moderation',
		'comments_notify',
		'moderation_notify',
		'close_comments_for_old_posts',
		'close_comments_days_old',
		'show_comments_cookies_opt_in',
		'show_avatars',
		'avatar_default',
		'users_can_register',
		'blog_public',
		'rss_use_excerpt',
		'uploads_use_yearmonth_folders',
	);
}

/**
 * Prüft einen Sollwert: Text, Zahl oder Liste von Texten (nur BeTheme).
 *
 * @param mixed $wert  Wert.
 * @param bool  $liste Liste zulässig.
 * @return bool
 */
function bsi_einst_wert_ok( $wert, $liste ) {
	if ( is_string( $wert ) || is_int( $wert ) ) {
		return true;
	}
	if ( $liste && is_array( $wert ) ) {
		foreach ( $wert as $k => $v ) {
			if ( ! is_string( $k ) || ! is_string( $v ) ) {
				return false;
			}
		}
		return true;
	}
	return false;
}

/**
 * Vergleicht Ist und Soll ohne Typunterschiede zwischen '1' und 1.
 *
 * @param mixed $ist  Ist.
 * @param mixed $soll Soll.
 * @return bool
 */
function bsi_einst_gleich( $ist, $soll ) {
	if ( is_array( $soll ) || is_array( $ist ) ) {
		$a = is_array( $ist ) ? $ist : array();
		$b = is_array( $soll ) ? $soll : array();
		ksort( $a );
		ksort( $b );
		return $a === $b;
	}
	return (string) $ist === (string) $soll;
}

/**
 * Trockenlauf: eine Zeile je konfiguriertem Schlüssel.
 *
 * @return array[] Je Zeile bereich, schluessel, ist, soll, zustand (gleich|aendern|neu|abgelehnt), grund.
 */
function bsi_einst_plan() {
	$konfig = bsi_projekt( 'einstellungen', array() );
	$konfig = is_array( $konfig ) ? $konfig : array();
	$zeilen = array();

	$wp = isset( $konfig['wordpress'] ) && is_array( $konfig['wordpress'] ) ? $konfig['wordpress'] : array();
	foreach ( $wp as $schluessel => $soll ) {
		$z = array(
			'bereich'    => 'wordpress',
			'schluessel' => (string) $schluessel,
			'ist'        => null,
			'soll'       => $soll,
			'zustand'    => 'abgelehnt',
			'grund'      => '',
		);
		if ( ! in_array( $schluessel, bsi_einst_wp_erlaubt(), true ) ) {
			$z['grund'] = __( 'Option nicht in der erlaubten Liste.', 'bebuilder-seiten-import' );
		} elseif ( ! bsi_einst_wert_ok( $soll, false ) ) {
			$z['grund'] = __( 'Wert muss Text oder Zahl sein.', 'bebuilder-seiten-import' );
		} else {
			$z['ist']     = get_option( $schluessel, null );
			$z['zustand'] = bsi_einst_gleich( $z['ist'], $soll ) ? 'gleich' : 'aendern';
		}
		$zeilen[] = $z;
	}

	$be = isset( $konfig['betheme'] ) && is_array( $konfig['betheme'] ) ? $konfig['betheme'] : array();
	if ( $be ) {
		$optionen = get_option( 'betheme' );
		foreach ( $be as $schluessel => $soll ) {
			$z = array(
				'bereich'    => 'betheme',
				'schluessel' => (string) $schluessel,
				'ist'        => null,
				'soll'       => $soll,
				'zustand'    => 'abgelehnt',
				'grund'      => '',
			);
			if ( ! is_array( $optionen ) ) {
				$z['grund'] = __( 'BeTheme-Optionen nicht gefunden (Option „betheme“).', 'bebuilder-seiten-import' );
			} elseif ( ! is_string( $schluessel ) || ! preg_match( '/^[a-z0-9_-]+$/', $schluessel ) ) {
				$z['grund'] = __( 'Ungültiger Schlüssel.', 'bebuilder-seiten-import' );
			} elseif ( ! bsi_einst_wert_ok( $soll, true ) ) {
				$z['grund'] = __( 'Wert muss Text, Zahl oder Liste von Texten sein.', 'bebuilder-seiten-import' );
			} elseif ( ! array_key_exists( $schluessel, $optionen ) ) {
				$z['zustand'] = 'neu';
				$z['grund']   = __( 'Schlüssel ist in den gespeicherten Theme Options noch nicht vorhanden (Schreibweise prüfen).', 'bebuilder-seiten-import' );
			} else {
				$z['ist']     = $optionen[ $schluessel ];
				$z['zustand'] = bsi_einst_gleich( $z['ist'], $soll ) ? 'gleich' : 'aendern';
			}
			$zeilen[] = $z;
		}
	}
	return $zeilen;
}

/**
 * Übernimmt alle Zeilen mit Zustand „aendern“ oder „neu“ und sichert die vorherigen Werte.
 * Schreibt die BeTheme-Option direkt, ohne die Validierungs-Hooks der Theme Options.
 *
 * @return array{ok: bool, geaendert: int, abgelehnt: int, text: string}
 */
function bsi_einst_uebernehmen() {
	$plan      = bsi_einst_plan();
	$vorher    = array(
		'wordpress' => array(),
		'betheme'   => array(),
	);
	$geaendert = 0;
	$abgelehnt = count( wp_list_filter( $plan, array( 'zustand' => 'abgelehnt' ) ) );
	$permalink = false;
	$optionen  = get_option( 'betheme' );

	foreach ( $plan as $z ) {
		if ( ! in_array( $z['zustand'], array( 'aendern', 'neu' ), true ) ) {
			continue;
		}
		if ( 'wordpress' === $z['bereich'] ) {
			$vorher['wordpress'][ $z['schluessel'] ] = $z['ist'];
			update_option( $z['schluessel'], $z['soll'] );
			$permalink = $permalink || 'permalink_structure' === $z['schluessel'];
		} elseif ( is_array( $optionen ) ) {
			$vorher['betheme'][ $z['schluessel'] ] = array_key_exists( $z['schluessel'], $optionen ) ? $optionen[ $z['schluessel'] ] : null;
			$optionen[ $z['schluessel'] ]          = $z['soll'];
		}
		++$geaendert;
	}
	if ( $vorher['betheme'] && is_array( $optionen ) ) {
		update_option( 'betheme', $optionen );
	}
	if ( $permalink ) {
		flush_rewrite_rules();
	}
	if ( $geaendert ) {
		update_option( 'bsi_einstellungen_vorher', $vorher, false );
	}
	bsi_import_protokolliere( 'Einstellungen übernommen', $geaendert, $geaendert + $abgelehnt );
	return array(
		'ok'        => 0 === $abgelehnt,
		'geaendert' => $geaendert,
		'abgelehnt' => $abgelehnt,
		'text'      => sprintf(
			/* translators: 1: geänderte, 2: abgelehnte Einstellungen */
			__( 'Einstellungen übernommen: %1$d geändert, %2$d abgelehnt. Zurücksetzen stellt den Stand davor wieder her.', 'bebuilder-seiten-import' ),
			$geaendert,
			$abgelehnt
		),
	);
}

/**
 * Stellt den Stand vor dem letzten Übernehmen wieder her (Werte ohne Vorgänger werden entfernt).
 * Der zurückgesetzte Stand wird seinerseits gesichert, ein zweiter Klick stellt ihn wieder her.
 *
 * @return string Leer bei Erfolg, sonst Fehlermeldung.
 */
function bsi_einst_zuruecksetzen() {
	$vorher = get_option( 'bsi_einstellungen_vorher' );
	if ( ! is_array( $vorher ) ) {
		return __( 'Kein gesicherter Stand vorhanden.', 'bebuilder-seiten-import' );
	}
	$jetzt     = array(
		'wordpress' => array(),
		'betheme'   => array(),
	);
	$permalink = false;
	foreach ( isset( $vorher['wordpress'] ) ? (array) $vorher['wordpress'] : array() as $k => $v ) {
		if ( ! in_array( $k, bsi_einst_wp_erlaubt(), true ) ) {
			continue;
		}
		$jetzt['wordpress'][ $k ] = get_option( $k, null );
		if ( null === $v ) {
			delete_option( $k );
		} else {
			update_option( $k, $v );
		}
		$permalink = $permalink || 'permalink_structure' === $k;
	}
	$optionen = get_option( 'betheme' );
	if ( is_array( $optionen ) && ! empty( $vorher['betheme'] ) ) {
		foreach ( (array) $vorher['betheme'] as $k => $v ) {
			$jetzt['betheme'][ $k ] = array_key_exists( $k, $optionen ) ? $optionen[ $k ] : null;
			if ( null === $v ) {
				unset( $optionen[ $k ] );
			} else {
				$optionen[ $k ] = $v;
			}
		}
		update_option( 'betheme', $optionen );
	}
	if ( $permalink ) {
		flush_rewrite_rules();
	}
	update_option( 'bsi_einstellungen_vorher', $jetzt, false );
	bsi_import_protokolliere( 'Einstellungen zurückgesetzt', 1, 1 );
	return '';
}

/**
 * Zeigt einen Wert in der Tabelle an.
 *
 * @param mixed $wert Wert.
 * @return string
 */
function bsi_einst_anzeige( $wert ) {
	if ( null === $wert ) {
		return '–';
	}
	if ( is_array( $wert ) ) {
		return implode( ', ', array_map( 'strval', $wert ) );
	}
	return '' === (string) $wert ? '„“' : (string) $wert;
}
