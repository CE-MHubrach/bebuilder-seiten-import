<?php
/**
 * Durchgang (ab 2.0.0): der normale Ablauf in vier Schritten oben auf der Werkzeugseite.
 *
 * 1. Starten: Ist-Analyse (stimmt WordPress mit den Daten überein?), BeTheme-Version und Backup
 *    werden einmal für den ganzen Durchgang bestätigt.
 * 2. Importieren: neue oder geänderte Medien, dann alle geänderten Seiten und Beiträge in einem
 *    Schritt; bestehende und veröffentlichte Inhalte nur als Änderungsentwurf, neue als Entwurf.
 * 3. Prüfen und veröffentlichen: fertige Entwürfe mit Vorschau; ein Klick überträgt Änderungen und
 *    veröffentlicht neue Seiten und Beiträge.
 * 4. Abschließen: Inhalte-Export für den Abgleich; „Durchgang rückgängig“ stellt alle in diesem
 *    Durchgang veröffentlichten Einträge wieder her.
 *
 * Schreibende Aktionen der Werkzeugseite laufen nur in einem offenen Durchgang. Er gilt für einen
 * Datenstand (Prüfsumme der Importdaten) und eine BeTheme-Version und endet nach BSI_DURCHGANG_DAUER
 * Sekunden ohne Aktion. Rückgängig und Abschließen bleiben auch danach möglich, bis der Durchgang
 * abgeschlossen ist; ein neuer Start übernimmt nicht zurückgenommene Veröffentlichungen.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/** Option des Durchgangs (nicht automatisch geladen). */
define( 'BSI_DURCHGANG_OPTION', 'bsi_durchgang' );
/** Höchstdauer eines Durchgangs ohne Aktion in Sekunden. */
define( 'BSI_DURCHGANG_DAUER', 12 * HOUR_IN_SECONDS );

/**
 * Prüfsumme der Importdaten, an die ein Durchgang gebunden ist.
 *
 * @return string
 */
function bsi_dg_datenstand() {
	$daten = bsi_gen_daten();
	return is_array( $daten ) && isset( $daten['quellen_sha256'] ) ? (string) $daten['quellen_sha256'] : '';
}

/**
 * Gespeicherter Durchgang, auch abgelaufen oder zu anderen Daten.
 *
 * @return array|null
 */
function bsi_dg_gespeichert() {
	$dg = get_option( BSI_DURCHGANG_OPTION );
	if ( ! is_array( $dg ) || ! isset( $dg['start'], $dg['datenstand'] ) ) {
		return null;
	}
	$dg['veroeffentlicht'] = isset( $dg['veroeffentlicht'] ) && is_array( $dg['veroeffentlicht'] ) ? $dg['veroeffentlicht'] : array();
	return $dg;
}

/**
 * Speichert den Durchgang (ohne Autoload).
 *
 * @param array $dg Durchgang.
 */
function bsi_dg_speichern( $dg ) {
	update_option( BSI_DURCHGANG_OPTION, $dg, false );
}

/**
 * Warum ein gespeicherter Durchgang nicht mehr gilt ('' = gilt oder keiner gespeichert).
 *
 * @param array|null $dg Gespeicherter Durchgang.
 * @return string
 */
function bsi_dg_grund( $dg ) {
	if ( ! $dg ) {
		return '';
	}
	if ( bsi_dg_datenstand() !== (string) $dg['datenstand'] ) {
		return __( 'Seit dem Start des Durchgangs wurden neue Projektdaten eingespielt.', 'bebuilder-seiten-import' );
	}
	if ( isset( $dg['betheme'] ) && bsi_import_betheme_version() !== (string) $dg['betheme'] ) {
		return __( 'Seit dem Start des Durchgangs hat sich die BeTheme-Version geändert.', 'bebuilder-seiten-import' );
	}
	$zuletzt = max( (int) $dg['start'], isset( $dg['zuletzt'] ) ? (int) $dg['zuletzt'] : 0 );
	if ( time() - $zuletzt > BSI_DURCHGANG_DAUER ) {
		return __( 'Der Durchgang ist abgelaufen (zwölf Stunden ohne Aktion).', 'bebuilder-seiten-import' );
	}
	return '';
}

/**
 * Offener, gültiger Durchgang oder null.
 *
 * @return array|null
 */
function bsi_dg_aktuell() {
	$dg = bsi_dg_gespeichert();
	return $dg && '' === bsi_dg_grund( $dg ) ? $dg : null;
}

/**
 * Warum der gespeicherte Durchgang nicht mehr gilt ('' = gilt oder keiner gespeichert).
 *
 * @return string
 */
function bsi_dg_ungueltig_grund() {
	return bsi_dg_grund( bsi_dg_gespeichert() );
}

/**
 * Veröffentlichungen eines Durchgangs, die noch nicht zurückgenommen sind.
 *
 * @param array|null $dg Durchgang.
 * @return array
 */
function bsi_dg_offen( $dg ) {
	return $dg ? array_values( array_filter( $dg['veroeffentlicht'], fn( $v ) => empty( $v['zurueck'] ) ) ) : array();
}

/**
 * Merkt die letzte Aktion (die Dauer zählt ab der letzten Aktion).
 */
function bsi_dg_beruehrt() {
	$dg = bsi_dg_aktuell();
	if ( $dg ) {
		$dg['zuletzt'] = time();
		bsi_dg_speichern( $dg );
	}
}

/**
 * Optionen für Import und Veröffentlichen im Durchgang: BeTheme-Bestätigung kommt aus dem Start.
 *
 * @param array|null $dg Durchgang.
 * @return array
 */
function bsi_dg_optionen( $dg ) {
	return array(
		'ueberschreiben' => false,
		'globale'        => false,
		'version_ok'     => is_array( $dg ) && ! empty( $dg['version_ok'] ),
	);
}

/**
 * Datum und Zeit im Format der Website.
 *
 * @param int $zeit Unix-Zeit.
 * @return string
 */
function bsi_dg_zeit( $zeit ) {
	return (string) wp_date( get_option( 'date_format', 'd.m.Y' ) . ' ' . get_option( 'time_format', 'H:i' ), (int) $zeit );
}

/**
 * Zeitpunkt der letzten erfolgreichen UpdraftPlus-Sicherung (0, wenn unbekannt).
 *
 * @return int Unix-Zeit.
 */
function bsi_dg_letztes_backup() {
	$u = get_option( 'updraft_last_backup' );
	if ( ! is_array( $u ) || empty( $u['backup_time'] ) || ! is_numeric( $u['backup_time'] ) ) {
		return 0;
	}
	if ( isset( $u['success'] ) && ! $u['success'] ) {
		return 0;
	}
	return (int) $u['backup_time'];
}

/**
 * Ist das letzte bekannte Backup höchstens 24 Stunden alt?
 *
 * @return bool
 */
function bsi_dg_backup_frisch() {
	$t = bsi_dg_letztes_backup();
	return $t > 0 && time() - $t <= DAY_IN_SECONDS;
}

/**
 * Ist-Analyse: Einträge, die WordPress und Daten auseinanderlaufen lassen (Handänderungen).
 * Solange es welche gibt, startet kein Durchgang: erst Inhalte-Export und Abgleich.
 *
 * @return array<int, array{titel: string, grund: string}>
 */
function bsi_dg_hindernisse() {
	$daten = bsi_gen_daten();
	$liste = array();
	if ( ! is_array( $daten ) ) {
		return $liste;
	}
	foreach ( bsi_aend_liste() as $z ) {
		if ( in_array( $z['status']['zustand'], array( 'live_geaendert', 'entwurf_von_hand', 'ziel_fehlt' ), true ) ) {
			$liste[] = array(
				'titel' => $z['titel'],
				'grund' => bsi_aend_zustand_text( $z['status']['zustand'] ) . ( '' !== $z['status']['grund'] ? ' – ' . $z['status']['grund'] : '' ),
			);
		}
	}
	foreach ( $daten['seiten'] as $page_id => $seite ) {
		if ( bsi_aend_zustaendig( 'seite', (string) $page_id, $seite ) ) {
			continue;
		}
		if ( 'von_hand_geaendert' === bsi_import_seite_status( $page_id, $daten )['zustand'] ) {
			$liste[] = array(
				'titel' => (string) $seite['title'],
				'grund' => __( 'Entwurf im BeBuilder von Hand geändert', 'bebuilder-seiten-import' ),
			);
		}
	}
	foreach ( bsi_beitr_daten() as $kennung => $b ) {
		if ( bsi_aend_zustaendig( 'beitrag', (string) $kennung, $b ) ) {
			continue;
		}
		if ( 'von_hand_geaendert' === bsi_beitr_status( (string) $kennung, $b )['zustand'] ) {
			$liste[] = array(
				'titel' => is_array( $b ) && isset( $b['titel'] ) ? (string) $b['titel'] : (string) $kennung,
				'grund' => __( 'Entwurf von Hand geändert', 'bebuilder-seiten-import' ),
			);
		}
	}
	foreach ( bsi_import_geteilte_status() as $o ) {
		if ( 'von_hand_geaendert' === $o['zustand'] ) {
			$liste[] = array(
				'titel'   => (string) $o['titel'],
				/* translators: %s: Art des geteilten Inhalts */
				'grund'   => sprintf( __( '%s von Hand geändert (wirkt auf alle Seiten)', 'bebuilder-seiten-import' ), bsi_dg_geteilt_art( $o ) ),
				'geteilt' => $o['typ'] . ':' . $o['kennung'],
			);
		}
	}
	return $liste;
}

/**
 * Übernimmt die Handänderung an einem geteilten Inhalt als neuen Stand: setzt nur die Prüfsummen des
 * Plugins, ändert keinen Inhalt. Ohne Durchgang erlaubt, damit eine Handänderung den Start nicht auf
 * Dauer sperrt. Die Projektdaten sind danach über den Inhalte-Export abzugleichen.
 *
 * @param string $typ     formular, global oder layout.
 * @param string $kennung Kennung aus den Daten.
 * @return string Leer bei Erfolg, sonst Grund.
 */
function bsi_dg_geteilt_behalten( $typ, $kennung ) {
	foreach ( bsi_import_geteilte_status() as $o ) {
		if ( $o['typ'] !== $typ || (string) $o['kennung'] !== (string) $kennung ) {
			continue;
		}
		if ( 'von_hand_geaendert' !== $o['zustand'] || ! $o['post_id'] ) {
			return __( 'Dieser Inhalt ist nicht (mehr) von Hand geändert.', 'bebuilder-seiten-import' );
		}
		if ( 'formular' === $typ ) {
			update_post_meta( $o['post_id'], bsi_meta( 'import_form_hash' ), md5( (string) get_post_meta( $o['post_id'], '_form', true ) ) );
			update_post_meta( $o['post_id'], bsi_meta( 'import_formular_hash' ), bsi_import_formular_stand( $o['post_id'] ) );
		} else {
			update_post_meta( $o['post_id'], bsi_meta( 'import_items_hash' ), bsi_import_items_hash( $o['post_id'] ) );
		}
		bsi_import_protokolliere( 'Handänderung als Stand übernommen: ' . $o['titel'] . ' (' . $typ . ' ' . $kennung . ')', 1, 1 );
		return '';
	}
	return __( 'Geteilter Inhalt nicht gefunden.', 'bebuilder-seiten-import' );
}

/**
 * Lesbarer Name des Beitragstyps eines Eintrags (z. B. „Seite“).
 *
 * @param int $id Post-ID.
 * @return string
 */
function bsi_dg_typ_name( $id ) {
	$typ    = (string) get_post_type( $id );
	$objekt = function_exists( 'get_post_type_object' ) ? get_post_type_object( $typ ) : null;
	return $objekt && isset( $objekt->labels->singular_name ) ? (string) $objekt->labels->singular_name : $typ;
}

/**
 * Geteilte Inhalte mit Handlungsbedarf. Schritt 2 übernimmt selbst, was erst über Seiten und Beiträge
 * wirkt: Medien sowie neue Formulare und Global Sections. Bestehende, geänderte Global Sections,
 * Formulare und Header/Footer sowie neue Header/Footer wirken sofort auf alle Seiten und gehören nicht
 * in den Durchgang – solange einer davon offen ist, wartet Schritt 2. Von Hand geänderte geteilte
 * Inhalte verhindern schon den Start (Ist-Analyse); treten sie im Durchgang auf, sind sie nur Hinweis.
 *
 * @return array{medien: array, fehler: array, andere: array, hand: array}
 */
function bsi_dg_geteilte() {
	$aus = array(
		'medien' => array(),
		'fehler' => array(),
		'andere' => array(),
		'hand'   => array(),
	);
	foreach ( bsi_import_geteilte_status() as $o ) {
		if ( 'aktuell' === $o['zustand'] ) {
			continue;
		}
		if ( 'fehler' === $o['zustand'] ) {
			$aus['fehler'][] = $o;
		} elseif ( 'von_hand_geaendert' === $o['zustand'] ) {
			$aus['hand'][] = $o;
		} elseif ( 'medium' === $o['typ'] || ( 'neu' === $o['zustand'] && in_array( $o['typ'], array( 'formular', 'global' ), true ) ) ) {
			$aus['medien'][] = $o;
		} else {
			$aus['andere'][] = $o;
		}
	}
	return $aus;
}

/**
 * Bezeichnung eines geteilten Inhalts für die Tabelle in Schritt 2.
 *
 * @param array $o Eintrag aus bsi_import_geteilte_status().
 * @return string
 */
function bsi_dg_geteilt_art( $o ) {
	$arten = array(
		'medium'   => __( 'Medium', 'bebuilder-seiten-import' ),
		'formular' => __( 'Formular', 'bebuilder-seiten-import' ),
		'global'   => __( 'Global Section', 'bebuilder-seiten-import' ),
		'layout'   => __( 'Header/Footer', 'bebuilder-seiten-import' ),
	);
	return isset( $arten[ $o['typ'] ] ) ? $arten[ $o['typ'] ] : (string) $o['typ'];
}

/**
 * Plan für Schritt 2: alle geänderten Seiten und Beiträge (wie „Nur Geänderte“), ohne geteilte Inhalte.
 * Veröffentlichte Seiten mit „sections“ (gesperrt) gehören nicht dazu.
 *
 * @return array{ids: string[], bids: string[], plan: array}
 */
function bsi_dg_import_plan() {
	$daten = bsi_gen_daten();
	$ids   = array_values(
		array_filter(
			array_map( 'strval', array_keys( $daten['seiten'] ) ),
			function ( $id ) use ( $daten ) {
				return ! in_array( bsi_import_seite_status( $id, $daten )['zustand'], array( 'aktuell', 'entwurf_bereit', 'veroeffentlicht' ), true );
			}
		)
	);
	$bids  = array_values( array_filter( array_map( 'strval', array_keys( bsi_beitr_daten() ) ), 'bsi_admin_beitrag_offen' ) );
	return array(
		'ids'  => $ids,
		'bids' => $bids,
		'plan' => $ids || $bids ? bsi_import_plan( $ids, bsi_dg_optionen( bsi_dg_aktuell() ), $bids ) : array(),
	);
}

/**
 * Schritt 2: Medien übernehmen, dann Seiten und Beiträge importieren.
 *
 * @param array $dg Durchgang.
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_dg_importieren( $dg ) {
	$geteilte = bsi_dg_geteilte();
	if ( $geteilte['andere'] ) {
		return array(
			'ok'       => false,
			'geteilte' => array(),
			'seiten'   => array(
				array(
					'page_id'   => '',
					'titel'     => __( 'Geteilte Inhalte', 'bebuilder-seiten-import' ),
					'aktion'    => 'fehler',
					'ok'        => false,
					'meldungen' => array( __( 'Bestehende Global Sections, Formulare oder Header/Footer sind geändert (oder Header/Footer neu). Sie wirken sofort auf alle Seiten und werden unter „Erweitert“ → „Geteilte Inhalte“ übernommen; danach Schritt 2 erneut.', 'bebuilder-seiten-import' ) ),
					'hinweise'  => array(),
					'post_id'   => 0,
				),
			),
		);
	}
	$medien = array();
	foreach ( $geteilte['medien'] as $m ) {
		$medien = array_merge(
			$medien,
			bsi_import_geteilte_aktualisieren(
				array(
					'typ'     => $m['typ'],
					'kennung' => $m['kennung'],
				)
			)
		);
	}
	$p        = bsi_dg_import_plan();
	$ergebnis = $p['ids'] || $p['bids'] ? bsi_import_stapel( $p['ids'], bsi_dg_optionen( $dg ), $p['bids'] ) : array(
		'ok'       => true,
		'geteilte' => array(),
		'seiten'   => array(),
	);

	$ergebnis['geteilte'] = $medien;
	$ergebnis['ok']       = $ergebnis['ok'] && ! wp_list_filter( $medien, array( 'ok' => false ) );
	bsi_import_protokolliere( 'Durchgang: Import (' . count( $medien ) . ' Medien/Formulare/Global Sections, ' . count( $p['ids'] ) . ' Seiten, ' . count( $p['bids'] ) . ' Beiträge)', count( wp_list_filter( $ergebnis['seiten'], array( 'ok' => true ) ) ), count( $ergebnis['seiten'] ) );
	return $ergebnis;
}

/**
 * Ist die Adresse eines neuen Entwurfs beim Veröffentlichen frei? WordPress macht Slugs erst beim
 * Veröffentlichen eindeutig und hängt sonst „-2“ an.
 *
 * @param int $post_id Post-ID des Entwurfs.
 * @return string Leer, wenn frei; sonst Grund.
 */
function bsi_dg_adresse_belegt( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || '' === (string) $post->post_name ) {
		return '';
	}
	$name  = (string) $post->post_name;
	$hilfe = __( 'Den belegenden Eintrag umbenennen oder löschen oder den Slug in den Daten ändern.', 'bebuilder-seiten-import' );
	$fremd = bsi_dg_fremd_belegt_entwurf( $post );
	if ( '' !== $fremd ) {
		return $fremd . ' ' . ( 'page' === $post->post_type ? __( 'Schon dieser Entwurf verdeckt ihn.', 'bebuilder-seiten-import' ) . ' ' : '' ) . __( 'Den Slug in den Daten ändern (Schritt 2 passt die Adresse des Entwurfs dann an) oder den Entwurf löschen; den veröffentlichten Eintrag nicht ändern.', 'bebuilder-seiten-import' );
	}
	// Gleicher Typ (bei Seiten: gleiche Elternseite): WordPress würde „-2“ anhängen.
	if ( function_exists( 'wp_unique_post_slug' ) && wp_unique_post_slug( $name, $post->ID, 'publish', $post->post_type, (int) $post->post_parent ) !== $name ) {
		$gleich = get_posts(
			array(
				'post_type'      => $post->post_type,
				'name'           => $name,
				'post_parent'    => (int) $post->post_parent,
				'post_status'    => 'any',
				'posts_per_page' => 2,
				'fields'         => 'ids',
			)
		);
		$gleich = array_values( array_diff( array_map( 'intval', $gleich ), array( (int) $post->ID ) ) );
		if ( $gleich ) {
			/* translators: 1: Slug, 2: Titel des belegenden Eintrags */
			return sprintf( __( 'Adresse „%1$s“ ist schon belegt durch „%2$s“.', 'bebuilder-seiten-import' ), $name, get_the_title( $gleich[0] ) ) . ' ' . $hilfe;
		}
		/* translators: %s: Slug */
		return sprintf( __( 'Adresse „%s“ ist in WordPress reserviert (z. B. für Feeds oder Archive). Den Slug in den Daten ändern.', 'bebuilder-seiten-import' ), $name );
	}
	return '';
}

/**
 * Anderer Beitragstyp unter derselben Adresse wie ein Entwurf (z. B. Beitrag neben gleichnamiger Seite
 * bei /%postname%/).
 *
 * @param WP_Post $post Entwurf.
 * @return string Leer oder Meldung ohne Handlungshinweis.
 */
function bsi_dg_fremd_belegt_entwurf( $post ) {
	if ( ! function_exists( 'get_sample_permalink' ) ) {
		return '';
	}
	$muster = get_sample_permalink( $post->ID );
	$url    = is_array( $muster ) && isset( $muster[0] ) ? str_replace( array( '%pagename%', '%postname%' ), (string) $post->post_name, (string) $muster[0] ) : '';
	if ( '' === $url || false !== strpos( $url, '?' ) ) {
		return '';
	}
	return bsi_import_adresse_fremd_meldung( (string) $post->post_type, (string) wp_parse_url( $url, PHP_URL_PATH ), (int) $post->ID );
}

/**
 * Einträge, die bereit zum Veröffentlichen sind (Schritt 3): fertige Änderungsentwürfe und vom
 * Import angelegte, unveränderte Entwürfe neuer Seiten und Beiträge. Reihenfolge: Änderungen, dann neue
 * Seiten (Elternseiten zuerst), dann neue Beiträge.
 *
 * @return array<int, array{schluessel: string, typ: string, art: string, kennung: string, titel: string, post_id: int, ziel: int, geaendert: string[], pfad: string, problem: string}>
 */
function bsi_dg_freigabe_liste() {
	$daten = bsi_gen_daten();
	$liste = array();
	foreach ( bsi_aend_liste() as $z ) {
		$st = $z['status'];
		if ( 'entwurf_bereit' !== $st['zustand'] ) {
			continue;
		}
		$liste[] = array(
			'schluessel' => 'aenderung:' . $z['art'] . ':' . $z['kennung'],
			'typ'        => 'aenderung',
			'art'        => $z['art'],
			'kennung'    => $z['kennung'],
			'titel'      => $z['titel'],
			'post_id'    => (int) $st['entwurf'],
			'ziel'       => (int) $st['ziel'],
			'geaendert'  => $st['unterschiede'],
			'pfad'       => bsi_aend_pfad( $st['ziel'] ),
			'problem'    => '',
		);
	}
	$seiten = array();
	foreach ( $daten['seiten'] as $page_id => $seite ) {
		if ( ! bsi_aend_zustaendig( 'seite', (string) $page_id, $seite ) ) {
			$seiten[] = (string) $page_id;
		}
	}
	foreach ( bsi_import_reihenfolge( $seiten, $daten ) as $page_id ) {
		$st = bsi_import_seite_status( $page_id, $daten );
		if ( $st['post_id'] && 'draft' === $st['wp_status'] && 'aktuell' === $st['zustand'] ) {
			$liste[] = array(
				'schluessel' => 'neu:seite:' . $page_id,
				'typ'        => 'neu',
				'art'        => 'seite',
				'kennung'    => (string) $page_id,
				'titel'      => (string) $daten['seiten'][ $page_id ]['title'],
				'post_id'    => (int) $st['post_id'],
				'ziel'       => (int) $st['post_id'],
				'geaendert'  => array(),
				'pfad'       => '/' . ( bsi_projekt( 'startseite' ) === $page_id ? '' : bsi_import_pfad( $daten['seiten'][ $page_id ] ) ),
				'problem'    => bsi_dg_adresse_belegt( (int) $st['post_id'] ),
			);
		}
	}
	foreach ( bsi_beitr_daten() as $kennung => $b ) {
		$kennung = (string) $kennung;
		if ( bsi_aend_zustaendig( 'beitrag', $kennung, $b ) ) {
			continue;
		}
		$st = bsi_beitr_status( $kennung, $b );
		if ( $st['post_id'] && 'draft' === get_post_status( $st['post_id'] ) && 'aktuell' === $st['zustand'] ) {
			$liste[] = array(
				'schluessel' => 'neu:beitrag:' . $kennung,
				'typ'        => 'neu',
				'art'        => 'beitrag',
				'kennung'    => $kennung,
				'titel'      => is_array( $b ) && isset( $b['titel'] ) ? (string) $b['titel'] : $kennung,
				'post_id'    => (int) $st['post_id'],
				'ziel'       => (int) $st['post_id'],
				'geaendert'  => array(),
				'pfad'       => ( is_array( $b ) && isset( $b['typ'] ) ? (string) $b['typ'] : '' ) . ': ' . ( is_array( $b ) && isset( $b['slug'] ) ? (string) $b['slug'] : '' ),
				'problem'    => bsi_dg_adresse_belegt( (int) $st['post_id'] ),
			);
		}
	}
	return $liste;
}

/**
 * Startet einen Durchgang. Ein offener Durchgang wird nie ersetzt; nicht zurückgenommene
 * Veröffentlichungen eines abgelaufenen Durchgangs übernimmt der neue.
 *
 * @param bool $backup_bestaetigt Häkchen „Backup von heute ist vorhanden“.
 * @return string Leer bei Erfolg, sonst Grund.
 */
function bsi_dg_starten( $backup_bestaetigt ) {
	if ( '' !== bsi_daten_pruefen() ) {
		return bsi_daten_pruefen();
	}
	if ( ! bsi_import_betheme_bereit() ) {
		return __( 'BeTheme ist nicht aktiv.', 'bebuilder-seiten-import' );
	}
	$offen = bsi_dg_aktuell();
	if ( $offen ) {
		/* translators: 1: Zeit, 2: Benutzer */
		return sprintf( __( 'Es läuft bereits ein Durchgang (gestartet %1$s von %2$s). Seite neu laden und dort weitermachen.', 'bebuilder-seiten-import' ), bsi_dg_zeit( (int) $offen['start'] ), (string) $offen['nutzer'] );
	}
	if ( bsi_dg_hindernisse() ) {
		return __( 'Durchgang nicht gestartet: In WordPress wurde seit dem letzten Abgleich von Hand geändert. Bitte den Inhalte-Export herunterladen und abgleichen lassen; bei geteilten Inhalten danach „Handänderung als Stand übernehmen“.', 'bebuilder-seiten-import' );
	}
	if ( ! bsi_dg_backup_frisch() && ! $backup_bestaetigt ) {
		return __( 'Durchgang nicht gestartet: Kein Backup der letzten 24 Stunden gefunden. Bitte ein Backup erstellen und bestätigen.', 'bebuilder-seiten-import' );
	}
	$nutzer = wp_get_current_user();
	bsi_dg_speichern(
		array(
			'start'           => time(),
			'zuletzt'         => time(),
			'nutzer'          => $nutzer && isset( $nutzer->display_name ) ? (string) $nutzer->display_name : '',
			'datenstand'      => bsi_dg_datenstand(),
			'betheme'         => bsi_import_betheme_version(),
			'version_ok'      => true,
			'backup'          => true,
			'veroeffentlicht' => bsi_dg_offen( bsi_dg_gespeichert() ),
		)
	);
	bsi_import_protokolliere( 'Durchgang gestartet', 1, 1 );
	return '';
}

/**
 * Hält eine Veröffentlichung im offenen Durchgang fest (für „Durchgang rückgängig“).
 *
 * @param array $eintrag typ, art, kennung, titel, post_id, stand, stand_vor, vorher.
 */
function bsi_dg_merken( $eintrag ) {
	$dg = bsi_dg_aktuell();
	if ( ! $dg ) {
		return;
	}
	$eintrag['zurueck']      = false;
	$dg['veroeffentlicht'][] = $eintrag;
	$dg['zuletzt']           = time();
	bsi_dg_speichern( $dg );
}

/**
 * Überträgt einen Änderungsentwurf und hält ihn im Durchgang fest (auch für „Erweitert“).
 * Die Sicherung des Stands davor wird im Durchgang mitgeführt, damit „Durchgang rückgängig“ auch nach
 * mehreren Veröffentlichungen desselben Eintrags den richtigen Stand herstellt.
 *
 * @param string $art      seite oder beitrag.
 * @param string $kennung  Kennung.
 * @param string $titel    Titel für Meldungen.
 * @param array  $optionen Optionen.
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_dg_aenderung_veroeffentlichen( $art, $kennung, $titel, $optionen ) {
	$liste   = 'seite' === $art ? 'seiten' : 'beitraege';
	$daten   = bsi_gen_daten();
	$eintrag = isset( $daten[ $liste ][ $kennung ] ) ? $daten[ $liste ][ $kennung ] : array();
	$ziel    = bsi_aend_ziel_id( $art, $kennung, $eintrag );
	$vor     = $ziel ? bsi_aend_stand( $ziel ) : '';
	$erg     = bsi_aend_veroeffentlichen( $art, $kennung, $optionen );
	if ( $erg['ok'] && $ziel ) {
		bsi_dg_merken(
			array(
				'typ'       => 'aenderung',
				'art'       => $art,
				'kennung'   => $kennung,
				'titel'     => $titel,
				'post_id'   => (int) $ziel,
				'stand'     => bsi_aend_stand( $ziel ),
				'stand_vor' => $vor,
				'vorher'    => get_post_meta( $ziel, bsi_meta( 'bestand_vorher' ), true ),
			)
		);
	}
	return $erg;
}

/**
 * Veröffentlicht einen vom Import angelegten Entwurf einer neuen Seite oder eines neuen Beitrags.
 * Abgelehnt, wenn die Adresse belegt ist oder die Elternseite nicht veröffentlicht ist. Beiträge erhalten
 * das aktuelle Datum; Startseite und 404-Seite des Projekts werden danach festgelegt. Der Stand wird
 * neu gemerkt (Grundlage für spätere Änderungsentwürfe).
 *
 * @param array $z Eintrag der Freigabeliste.
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_dg_neu_veroeffentlichen( $z ) {
	$erg  = array(
		'ok'        => false,
		'meldungen' => array(),
		'hinweise'  => array(),
		'post_id'   => (int) $z['post_id'],
	);
	$post = get_post( $z['post_id'] );
	if ( ! $post || 'draft' !== $post->post_status ) {
		$erg['meldungen'][] = __( 'Kein Entwurf (mehr).', 'bebuilder-seiten-import' );
		return $erg;
	}
	$belegt = bsi_dg_adresse_belegt( $post->ID );
	if ( '' !== $belegt ) {
		$erg['meldungen'][] = $belegt;
		return $erg;
	}
	if ( $post->post_parent && 'publish' !== get_post_status( $post->post_parent ) ) {
		/* translators: %s: Titel der Elternseite */
		$erg['meldungen'][] = sprintf( __( 'Die Elternseite „%s“ ist nicht veröffentlicht. Bitte mit auswählen (sie wird zuerst veröffentlicht).', 'bebuilder-seiten-import' ), get_the_title( $post->post_parent ) );
		return $erg;
	}
	$werte = array(
		'ID'          => (int) $post->ID,
		'post_status' => 'publish',
	);
	if ( 'page' !== $post->post_type ) {
		$werte['post_date']     = current_time( 'mysql' );
		$werte['post_date_gmt'] = current_time( 'mysql', true );
		$werte['edit_date']     = true;
	}
	$r = wp_update_post( $werte, true );
	if ( is_wp_error( $r ) ) {
		$erg['meldungen'][] = __( 'Veröffentlichen fehlgeschlagen:', 'bebuilder-seiten-import' ) . ' ' . $r->get_error_message();
		return $erg;
	}
	clean_post_cache( $post->ID );
	$optionen_vor = array(
		'show_on_front' => (string) get_option( 'show_on_front' ),
		'page_on_front' => (int) get_option( 'page_on_front' ),
		'error404_page' => (string) bsi_import_option_404_wert(),
	);
	if ( 'seite' === $z['art'] ) {
		bsi_import_sonderseiten( $z['kennung'], $post->ID, $erg );
	}
	$stand = bsi_aend_stand( $post->ID );
	update_post_meta( $post->ID, bsi_meta( 'stand' ), $stand );
	bsi_dg_merken(
		array(
			'typ'       => 'neu',
			'art'       => $z['art'],
			'kennung'   => $z['kennung'],
			'titel'     => $z['titel'],
			'post_id'   => (int) $post->ID,
			'stand'     => $stand,
			'stand_vor' => '',
			'vorher'    => null,
			'optionen'  => $optionen_vor,
		)
	);
	$erg['ok']          = true;
	$erg['meldungen'][] = __( 'Neu veröffentlicht.', 'bebuilder-seiten-import' );
	return $erg;
}

/**
 * Schritt 3: veröffentlicht die gewählten Einträge der Freigabeliste. Gewählte Einträge, die nicht
 * (mehr) bereit sind, erscheinen als „nicht veröffentlicht“.
 *
 * @param string[] $auswahl Schlüssel aus bsi_dg_freigabe_liste().
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_dg_veroeffentlichen( $auswahl ) {
	$optionen = bsi_dg_optionen( bsi_dg_aktuell() );
	$zeilen   = array();
	$gefunden = array();
	foreach ( bsi_dg_freigabe_liste() as $z ) {
		if ( ! in_array( $z['schluessel'], $auswahl, true ) ) {
			continue;
		}
		$gefunden[] = $z['schluessel'];
		$erg        = 'aenderung' === $z['typ'] ? bsi_dg_aenderung_veroeffentlichen( $z['art'], $z['kennung'], $z['titel'], $optionen ) : bsi_dg_neu_veroeffentlichen( $z );

		$erg['art']     = $z['art'];
		$erg['page_id'] = $z['kennung'];
		$erg['titel']   = $z['titel'];
		$erg['aktion']  = 'veroeffentlichen';
		$erg['post_id'] = (int) $z['ziel'];
		$zeilen[]       = $erg;
	}
	foreach ( array_diff( $auswahl, $gefunden ) as $rest ) {
		$zeilen[] = array(
			'art'       => '',
			'page_id'   => (string) $rest,
			'titel'     => '' !== (string) $rest ? (string) $rest : __( '(ungültige Auswahl)', 'bebuilder-seiten-import' ),
			'aktion'    => 'veroeffentlichen',
			'ok'        => false,
			'meldungen' => array( __( 'Nicht mehr bereit (inzwischen geändert oder veröffentlicht). Seite neu laden.', 'bebuilder-seiten-import' ) ),
			'hinweise'  => array(),
			'post_id'   => 0,
		);
	}
	$ok = count( wp_list_filter( $zeilen, array( 'ok' => true ) ) );
	bsi_import_protokolliere( 'Durchgang: veröffentlicht (' . implode( ', ', wp_list_pluck( $zeilen, 'page_id' ) ) . ')', $ok, count( $zeilen ) );
	return array(
		'ok'       => count( $zeilen ) === $ok,
		'geteilte' => array(),
		'seiten'   => $zeilen,
	);
}

/**
 * Macht alle im Durchgang veröffentlichten Einträge rückgängig (neueste zuerst), auch wenn der
 * Durchgang abgelaufen ist: Änderungen erhalten den Stand vor ihrer Veröffentlichung zurück, neue
 * Einträge werden wieder Entwurf. Übersprungen wird, was seitdem anders geändert wurde, und eine
 * Elternseite, solange veröffentlichte Unterseiten bleiben.
 *
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_dg_rueckgaengig() {
	$dg     = bsi_dg_gespeichert();
	$zeilen = array();
	if ( ! $dg ) {
		return array(
			'ok'       => false,
			'geteilte' => array(),
			'seiten'   => array(),
		);
	}
	for ( $i = count( $dg['veroeffentlicht'] ) - 1; $i >= 0; $i-- ) {
		$v = $dg['veroeffentlicht'][ $i ];
		if ( ! empty( $v['zurueck'] ) ) {
			continue;
		}
		$id      = (int) $v['post_id'];
		$stand   = bsi_aend_stand( $id );
		$fehler  = '';
		$text    = '';
		$hinweis = '';
		if ( 'aenderung' === $v['typ'] && '' !== (string) $v['stand_vor'] && $stand === (string) $v['stand_vor'] ) {
			$text = __( 'Bereits auf dem Stand davor.', 'bebuilder-seiten-import' );
		} elseif ( 'neu' === $v['typ'] && 'draft' === get_post_status( $id ) ) {
			$text = __( 'Bereits Entwurf.', 'bebuilder-seiten-import' );
		} elseif ( $stand !== (string) $v['stand'] ) {
			$fehler = __( 'Seit der Veröffentlichung geändert; nicht zurückgesetzt.', 'bebuilder-seiten-import' );
		} elseif ( 'aenderung' === $v['typ'] ) {
			if ( is_array( $v['vorher'] ) ) {
				update_post_meta( $id, bsi_meta( 'bestand_vorher' ), wp_slash( $v['vorher'] ) );
			}
			$fehler = bsi_aend_wiederherstellen( $id );
			$text   = __( 'Vorheriger Stand wiederhergestellt.', 'bebuilder-seiten-import' );
		} elseif ( get_posts(
			array(
				'post_type'      => (string) get_post_type( $id ),
				'post_parent'    => $id,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		) ) {
			$fehler = __( 'Hat veröffentlichte Unterseiten; bleibt veröffentlicht.', 'bebuilder-seiten-import' );
		} elseif ( 'page' === get_post_type( $id ) && ( (int) get_option( 'page_on_front' ) === $id || (string) bsi_import_option_404_wert() === (string) $id ) && ! bsi_dg_sonderseite_zurueck( $id, isset( $v['optionen'] ) ? $v['optionen'] : null, $hinweis ) ) {
			$fehler = isset( $v['optionen'] ) ? __( 'War schon vor dem Durchgang als Start- oder 404-Seite eingestellt; bleibt veröffentlicht.', 'bebuilder-seiten-import' ) : __( 'Ist als Start- oder 404-Seite eingestellt (vorherige Einstellung nicht gesichert); bleibt veröffentlicht.', 'bebuilder-seiten-import' );
		} else {
			$r      = wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				),
				true
			);
			$fehler = is_wp_error( $r ) ? $r->get_error_message() : '';
			$text   = __( 'Wieder Entwurf.', 'bebuilder-seiten-import' );
		}
		if ( '' === $fehler ) {
			$dg['veroeffentlicht'][ $i ]['zurueck'] = true;
		}
		$zeilen[] = array(
			'art'       => $v['art'],
			'page_id'   => $v['kennung'],
			'titel'     => $v['titel'],
			'aktion'    => 'zurueck',
			'ok'        => '' === $fehler,
			'meldungen' => array( '' === $fehler ? trim( $text . ' ' . $hinweis ) : $fehler ),
			'hinweise'  => array(),
			'post_id'   => $id,
		);
	}
	bsi_dg_speichern( $dg );
	$ok = count( wp_list_filter( $zeilen, array( 'ok' => true ) ) );
	bsi_import_protokolliere( 'Durchgang rückgängig', $ok, count( $zeilen ) );
	return array(
		'ok'       => count( $zeilen ) === $ok,
		'geteilte' => array(),
		'seiten'   => $zeilen,
	);
}

/**
 * Setzt Start- und 404-Seite auf die Werte vor der Veröffentlichung zurück, wenn sie erst durch den
 * Durchgang auf diese Seite gestellt wurden.
 *
 * @param int        $id       Post-ID der Seite.
 * @param array|null $optionen Gesicherte Werte (show_on_front, page_on_front, error404_page).
 * @param string     $hinweis  Ausgabe: was zurückgestellt wurde.
 * @return bool true, wenn die Seite danach weder Start- noch 404-Seite ist.
 */
function bsi_dg_sonderseite_zurueck( $id, $optionen, &$hinweis = '' ) {
	if ( ! is_array( $optionen ) ) {
		return false;
	}
	$start   = (int) get_option( 'page_on_front' ) === (int) $id;
	$f404    = (string) bsi_import_option_404_wert() === (string) $id;
	$betheme = get_option( 'betheme' );
	// Erst prüfen, dann schreiben: nichts halb zurückstellen.
	if ( ( $start && (int) $optionen['page_on_front'] === (int) $id ) || ( $f404 && ( (string) $optionen['error404_page'] === (string) $id || ! is_array( $betheme ) ) ) ) {
		return false;
	}
	$teile = array();
	if ( $start ) {
		update_option( 'page_on_front', (int) $optionen['page_on_front'] );
		update_option( 'show_on_front', '' !== $optionen['show_on_front'] ? $optionen['show_on_front'] : 'posts' );
		$teile[] = __( 'Startseite', 'bebuilder-seiten-import' );
	}
	if ( $f404 ) {
		$betheme['error404-page'] = (string) $optionen['error404_page'];
		update_option( 'betheme', $betheme );
		$teile[] = __( '404-Seite', 'bebuilder-seiten-import' );
	}
	/* translators: %s: Startseite und/oder 404-Seite */
	$hinweis = $teile ? sprintf( __( 'Einstellung %s auf den Stand vor dem Durchgang zurückgestellt.', 'bebuilder-seiten-import' ), implode( ' und ', $teile ) ) : '';
	return true;
}

/**
 * Beendet den Durchgang (auch einen abgelaufenen).
 */
function bsi_dg_beenden() {
	delete_option( BSI_DURCHGANG_OPTION );
	bsi_import_protokolliere( 'Durchgang abgeschlossen', 1, 1 );
}

/**
 * Kurze Beschreibung einer Planzeile für Schritt 2.
 *
 * @param array $z Zeile aus bsi_import_plan().
 * @return string
 */
function bsi_dg_was( $z ) {
	$diff = ! empty( $z['unterschiede'] ) ? ' (' . __( 'geändert:', 'bebuilder-seiten-import' ) . ' ' . implode( ', ', $z['unterschiede'] ) . ')' : '';
	switch ( $z['aktion'] ) {
		case 'entwurf':
			return ! empty( $z['loeschen'] ) ? __( 'Überflüssigen Änderungsentwurf löschen', 'bebuilder-seiten-import' ) : __( 'Änderungsentwurf', 'bebuilder-seiten-import' ) . $diff;
		case 'anlegen':
			return __( 'Neu, als Entwurf', 'bebuilder-seiten-import' );
		case 'aktualisieren':
			return __( 'Entwurf aktualisieren', 'bebuilder-seiten-import' ) . $diff . ( ! empty( $z['grund'] ) ? ' – ' . $z['grund'] : '' );
		case 'gesperrt':
			return __( 'Übersprungen:', 'bebuilder-seiten-import' ) . ' ' . $z['grund'];
		default:
			return __( 'Fehler in den Daten:', 'bebuilder-seiten-import' ) . ' ' . $z['grund'];
	}
}

/**
 * Formular mit Nonce für einen Schritt (Anfang; schließen mit </form>).
 *
 * @param string $ziel Formularziel (bereits escaped).
 */
function bsi_dg_formular( $ziel ) {
	echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
	wp_nonce_field( 'bsi_import' );
	echo '<input type="hidden" name="action" value="bsi_import">';
}

/**
 * Kopf eines Schritts; der Zustand steht auch als Text in der Überschrift.
 *
 * @param int    $nr      Nummer.
 * @param string $titel   Titel.
 * @param string $zustand aktiv, fertig oder ''.
 */
function bsi_dg_schritt( $nr, $titel, $zustand ) {
	echo '<section class="bsi-schritt' . ( '' !== $zustand ? ' bsi-schritt--' . esc_attr( $zustand ) : '' ) . '"><h3><span class="bsi-nr">' . (int) $nr . '</span> ' . esc_html( $titel ) . ( 'fertig' === $zustand ? ' <span class="bsi-erledigt">' . esc_html__( '– erledigt', 'bebuilder-seiten-import' ) . '</span>' : '' ) . '</h3>';
}

/**
 * Knöpfe „Durchgang rückgängig“ und „Durchgang abschließen“ bzw. „beenden“.
 *
 * @param int  $offen        Zahl rücknehmbarer Veröffentlichungen.
 * @param bool $abschliessen Abschließen als Hauptknopf (sonst als Link mit Rückfrage).
 */
function bsi_dg_abschluss_knoepfe( $offen, $abschliessen ) {
	if ( $offen ) {
		/* translators: %d: Anzahl */
		echo '<button class="button" name="bsi_aktion" value="durchgang_rueckgaengig"' . bsi_admin_rueckfrage( __( 'Alle in diesem Durchgang veröffentlichten Einträge auf den Stand davor zurücksetzen (neue wieder als Entwurf)? Wirkt sofort live.', 'bebuilder-seiten-import' ) ) . '>' . esc_html( sprintf( _n( 'Durchgang rückgängig (%d Veröffentlichung)', 'Durchgang rückgängig (%d Veröffentlichungen)', $offen, 'bebuilder-seiten-import' ), $offen ) ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	}
	if ( $abschliessen ) {
		echo '<button class="button button-primary" name="bsi_aktion" value="durchgang_ende">' . esc_html__( 'Durchgang abschließen', 'bebuilder-seiten-import' ) . '</button>';
		return;
	}
	echo '<button class="button-link" name="bsi_aktion" value="durchgang_ende"' . bsi_admin_rueckfrage( __( 'Durchgang jetzt beenden? Bereits importierte Entwürfe bleiben erhalten; Rückgängig ist danach nicht mehr möglich.', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Durchgang beenden', 'bebuilder-seiten-import' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
}

/**
 * Bereich „Durchgang“ oben auf der Werkzeugseite.
 *
 * @param string $ziel Formularziel (bereits escaped).
 */
function bsi_dg_bereich( $ziel ) {
	$dg          = bsi_dg_aktuell();
	$offen       = (bool) $dg;
	$gespeichert = bsi_dg_gespeichert();
	$grund       = bsi_dg_ungueltig_grund();
	$version     = bsi_import_betheme_version();

	echo '<div class="bsi-dg">';
	echo '<h2>' . esc_html__( 'Durchgang', 'bebuilder-seiten-import' ) . '</h2>';
	if ( '' !== $grund ) {
		$rest = count( bsi_dg_offen( $gespeichert ) );
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $grund ) . ' ';
		if ( $rest ) {
			/* translators: %d: Anzahl */
			echo esc_html( sprintf( _n( '%d Veröffentlichung lässt sich noch zurücknehmen; ein neuer Durchgang übernimmt sie.', '%d Veröffentlichungen lassen sich noch zurücknehmen; ein neuer Durchgang übernimmt sie.', $rest, 'bebuilder-seiten-import' ), $rest ) ) . '</p>';
			bsi_dg_formular( $ziel );
			echo '<p>';
			bsi_dg_abschluss_knoepfe( $rest, false );
			echo '</p></form>';
		} else {
			echo esc_html__( 'Bitte einen neuen Durchgang starten.', 'bebuilder-seiten-import' ) . '</p>';
		}
		echo '</div>';
	}

	// Schritt 1: Starten.
	bsi_dg_schritt( 1, __( 'Durchgang starten', 'bebuilder-seiten-import' ), $offen ? 'fertig' : 'aktiv' );
	if ( $offen ) {
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: Zeit, 2: Benutzer */
				__( 'Gestartet %1$s von %2$s. Gilt bis zum Abschließen; nach zwölf Stunden ohne Aktion endet er.', 'bebuilder-seiten-import' ),
				bsi_dg_zeit( (int) $dg['start'] ),
				(string) $dg['nutzer']
			)
		) . '</p>';
	} else {
		$hindernisse = bsi_dg_hindernisse();
		if ( $hindernisse ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Erst abgleichen: In WordPress wurde seit dem letzten Abgleich von Hand geändert.', 'bebuilder-seiten-import' ) . '</strong></p><ul>';
			$geteilt_da = false;
			foreach ( $hindernisse as $h ) {
				echo '<li>' . esc_html( $h['titel'] . ': ' . $h['grund'] );
				if ( ! empty( $h['geteilt'] ) ) {
					$geteilt_da = true;
					bsi_dg_formular( $ziel );
					echo ' <button class="button button-small" name="bsi_aktion" value="' . esc_attr( 'geteilt_behalten:' . $h['geteilt'] ) . '">' . esc_html__( 'Handänderung als Stand übernehmen', 'bebuilder-seiten-import' ) . '</button></form>';
				}
				echo '</li>';
			}
			echo '</ul><p><a class="button button-primary" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export herunterladen', 'bebuilder-seiten-import' ) . '</a> ' . esc_html__( 'und abgleichen lassen; danach mit den neuen Projektdaten starten.', 'bebuilder-seiten-import' ) . '</p>';
			if ( $geteilt_da ) {
				echo '<p class="description">' . esc_html__( 'Geteilte Inhalte (Formulare, Global Sections, Header/Footer): Nach dem Abgleich – oder wenn die Handänderung bleiben soll – „Handänderung als Stand übernehmen“. Das ändert keinen Inhalt; ein späterer Import mit abweichenden Projektdaten würde sie überschreiben, daher vorher den Inhalte-Export abgleichen. Mail-Einstellungen von Formularen (Empfänger, Betreff) enthält der Export nicht; sie von Hand in die Projektdaten übernehmen.', 'bebuilder-seiten-import' ) . '</p>';
			}
			echo '</div>';
		} else {
			echo '<p>' . esc_html__( 'Prüft, ob WordPress den Projektdaten entspricht, und merkt sich die Bestätigungen für diesen Durchgang.', 'bebuilder-seiten-import' ) . '</p>';
			bsi_dg_formular( $ziel );
			echo '<ul class="bsi-pruefung">';
			echo '<li>✓ ' . esc_html__( 'Keine Handänderungen seit dem letzten Abgleich.', 'bebuilder-seiten-import' ) . '</li>';
			$backup = bsi_dg_letztes_backup();
			if ( bsi_dg_backup_frisch() ) {
				/* translators: %s: Zeit */
				echo '<li>✓ ' . esc_html( sprintf( __( 'Letztes Backup: %s', 'bebuilder-seiten-import' ), bsi_dg_zeit( $backup ) ) ) . '</li>';
			} else {
				/* translators: %s: Zeit */
				$text = $backup ? sprintf( __( 'Letztes Backup: %s. Ein neues Backup ist erstellt.', 'bebuilder-seiten-import' ), bsi_dg_zeit( $backup ) ) : __( 'Ein Backup von heute ist erstellt.', 'bebuilder-seiten-import' );
				echo '<li><label><input type="checkbox" name="bsi_backup" value="1" required> ' . esc_html( $text ) . '</label></li>';
			}
			if ( BSI_BETHEME_GETESTET !== $version ) {
				/* translators: 1: installierte Version, 2: getestete Version */
				echo '<li>' . esc_html( sprintf( __( 'BeTheme %1$s (getestet: %2$s): Mit dem Start wird diese Version für den Durchgang bewusst verwendet.', 'bebuilder-seiten-import' ), $version, BSI_BETHEME_GETESTET ) ) . '</li>';
			}
			echo '</ul><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_start">' . esc_html__( 'Durchgang starten', 'bebuilder-seiten-import' ) . '</button></form>';
		}
	}
	echo '</section>';

	// Schritt 2: Importieren.
	$plan      = $offen ? bsi_dg_import_plan() : array( 'plan' => array() );
	$geteilte  = $offen ? bsi_dg_geteilte() : array(
		'medien' => array(),
		'fehler' => array(),
		'andere' => array(),
		'hand'   => array(),
	);
	$schreiben = array_values( array_filter( $plan['plan'], fn( $z ) => in_array( $z['aktion'], array( 'anlegen', 'aktualisieren', 'entwurf' ), true ) ) );
	$andere    = array_values( array_filter( $plan['plan'], fn( $z ) => in_array( $z['aktion'], array( 'gesperrt', 'fehler' ), true ) ) );
	$zu_tun    = count( $schreiben ) + count( $geteilte['medien'] );
	$hinweise  = $andere || $geteilte['fehler'] || $geteilte['andere'] || $geteilte['hand'];
	bsi_dg_schritt( 2, __( 'Änderungen importieren', 'bebuilder-seiten-import' ), $offen ? ( $zu_tun || $hinweise ? 'aktiv' : 'fertig' ) : '' );
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Start.', 'bebuilder-seiten-import' ) . '</p>';
	} elseif ( ! $zu_tun && ! $hinweise ) {
		echo '<p>' . esc_html__( 'Alles importiert: WordPress enthält alle Änderungen der Projektdaten (als Entwurf oder live).', 'bebuilder-seiten-import' ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'Veröffentlichte Inhalte ändert der Import nicht direkt: Er legt Entwürfe an. Live geht erst Schritt 3.', 'bebuilder-seiten-import' ) . '</p>';
		if ( $geteilte['andere'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Die unten markierten geteilten Inhalte wirken sofort auf alle Seiten und werden daher nicht im Durchgang übernommen: unter „Erweitert“ → „Geteilte Inhalte“ aktualisieren, dann hier weiter.', 'bebuilder-seiten-import' ) . '</p></div>';
		}
		bsi_admin_tabelle_auf( __( 'Zu importieren', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped bsi-dg-tabelle"><thead><tr><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Was passiert', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( array( 'medien', 'fehler', 'andere', 'hand' ) as $gruppe ) {
			foreach ( $geteilte[ $gruppe ] as $m ) {
				if ( 'fehler' === $gruppe ) {
					$was = __( 'Fehler in den Daten (bei Medien: Datei fehlt oder Pfad unzulässig)', 'bebuilder-seiten-import' );
				} elseif ( 'andere' === $gruppe ) {
					$was = ( 'neu' === $m['zustand'] ? __( 'Neu', 'bebuilder-seiten-import' ) : __( 'Geändert', 'bebuilder-seiten-import' ) ) . ' – ' . __( 'wirkt sofort auf alle Seiten: unter „Erweitert“ übernehmen', 'bebuilder-seiten-import' );
				} elseif ( 'hand' === $gruppe ) {
					$was = __( 'Von Hand geändert: Inhalte-Export herunterladen und abgleichen lassen (wird nicht überschrieben)', 'bebuilder-seiten-import' );
				} elseif ( 'medium' === $m['typ'] ) {
					$was = 'neu' === $m['zustand'] ? __( 'In die Mediathek übernehmen', 'bebuilder-seiten-import' ) : __( 'In der Mediathek aktualisieren', 'bebuilder-seiten-import' );
				} else {
					$was = __( 'Neu anlegen (wirkt erst über die Seiten, die es einbinden)', 'bebuilder-seiten-import' );
				}
				echo '<tr><td><strong>' . esc_html( $m['titel'] ) . '</strong><br><span class="description">' . esc_html( bsi_dg_geteilt_art( $m ) ) . '</span></td><td>' . esc_html( $was ) . '</td></tr>';
			}
		}
		foreach ( array_merge( $schreiben, $andere ) as $z ) {
			echo '<tr><td><strong>' . esc_html( $z['titel'] ) . '</strong><br><code>' . esc_html( $z['pfad'] ) . '</code></td><td>' . esc_html( bsi_dg_was( $z ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $zu_tun && ! $geteilte['andere'] ) {
			bsi_dg_formular( $ziel );
			/* translators: %d: Anzahl */
			echo '<p><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_import">' . esc_html( sprintf( _n( '%d Änderung importieren', '%d Änderungen importieren', $zu_tun, 'bebuilder-seiten-import' ), $zu_tun ) ) . '</button></p></form>';
		}
	}
	echo '</section>';

	// Schritt 3: Prüfen und veröffentlichen.
	$freigabe = $offen ? bsi_dg_freigabe_liste() : array();
	$waehlbar = array_filter( $freigabe, fn( $z ) => '' === $z['problem'] );
	$live     = $offen ? bsi_dg_offen( $dg ) : array();
	if ( $offen && $waehlbar ) {
		$zustand3 = $zu_tun ? '' : 'aktiv';
	} else {
		$zustand3 = $offen && $live && ! $zu_tun ? 'fertig' : '';
	}
	bsi_dg_schritt( 3, __( 'Vorschau prüfen und veröffentlichen', 'bebuilder-seiten-import' ), $zustand3 );
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Import.', 'bebuilder-seiten-import' ) . '</p>';
	} elseif ( ! $freigabe ) {
		echo '<p>' . esc_html__( 'Nichts wartet auf die Veröffentlichung.', 'bebuilder-seiten-import' ) . '</p>';
	} else {
		bsi_dg_formular( $ziel );
		bsi_admin_tabelle_auf( __( 'Bereit zum Veröffentlichen', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped bsi-dg-tabelle"><thead><tr><td class="manage-column column-cb check-column"><span class="screen-reader-text">' . esc_html__( 'Veröffentlichen', 'bebuilder-seiten-import' ) . '</span></td><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( $freigabe as $z ) {
			$typ   = (string) get_post_type( $z['ziel'] );
			$links = array();
			if ( 'template' === $typ ) {
				$links[] = '<span class="description">' . esc_html__( 'Template: keine Vorschau; wirkt nach dem Veröffentlichen auf alle Seiten.', 'bebuilder-seiten-import' ) . '</span>';
			} else {
				$links[] = bsi_admin_vorschau_link( $z['post_id'], $z['titel'] );
				$url     = 'aenderung' === $z['typ'] ? get_permalink( $z['ziel'] ) : '';
				if ( $url ) {
					$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Live (vorher)', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $z['titel'] . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>';
				}
			}
			$art = 'aenderung' === $z['typ'] ? __( 'Änderung', 'bebuilder-seiten-import' ) . ( $z['geaendert'] ? ' (' . implode( ', ', $z['geaendert'] ) . ')' : '' ) : __( 'Neu', 'bebuilder-seiten-import' );
			echo '<tr><th class="check-column"><input type="checkbox" name="bsi_freigabe[]" value="' . esc_attr( $z['schluessel'] ) . '"' . ( '' === $z['problem'] ? ' checked' : ' disabled' ) . ' aria-label="' . esc_attr( $z['titel'] ) . '"></th>';
			echo '<td><strong>' . esc_html( $z['titel'] ) . '</strong> <code>' . esc_html( $z['pfad'] ) . '</code><br><span class="description">' . esc_html( $art ) . '</span><br>' . implode( ' · ', array_filter( $links ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
			if ( '' !== $z['problem'] ) {
				echo '<br><span class="bsi-problem">' . esc_html( $z['problem'] ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $waehlbar ) {
			echo '<p class="description">' . esc_html__( 'Mit dem Klick sind die gewählten Einträge sofort live. „Durchgang rückgängig“ in Schritt 4 stellt den Stand davor wieder her.', 'bebuilder-seiten-import' ) . '</p>';
			echo '<p><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_veroeffentlichen">' . esc_html__( 'Ausgewählte veröffentlichen', 'bebuilder-seiten-import' ) . '</button></p>';
		}
		echo '</form>';
	}
	echo '</section>';

	// Schritt 4: Abschließen.
	$bereit = $offen && ! $zu_tun && ! $waehlbar;
	bsi_dg_schritt( 4, __( 'Abschließen', 'bebuilder-seiten-import' ), $bereit ? 'aktiv' : '' );
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Veröffentlichen.', 'bebuilder-seiten-import' ) . '</p>';
	} else {
		if ( $live ) {
			echo '<p>' . esc_html__( 'In diesem Durchgang veröffentlicht:', 'bebuilder-seiten-import' ) . '</p><ul class="bsi-liste">';
			foreach ( $live as $v ) {
				$url = 'template' === get_post_type( $v['post_id'] ) ? '' : get_permalink( $v['post_id'] );
				echo '<li>' . esc_html( $v['titel'] ) . ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'ansehen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $v['titel'] . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
			}
			echo '</ul>';
		}
		if ( $bereit ) {
			echo '<p>' . esc_html__( 'Den Inhalte-Export herunterladen und für den Abgleich weitergeben, dann den Durchgang abschließen. Danach ist „Durchgang rückgängig“ nicht mehr möglich; vorher die Live-Seiten prüfen.', 'bebuilder-seiten-import' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export herunterladen', 'bebuilder-seiten-import' ) . '</a></p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Nach dem Veröffentlichen.', 'bebuilder-seiten-import' ) . '</p>';
		}
		bsi_dg_formular( $ziel );
		echo '<p class="bsi-knopfreihe">';
		bsi_dg_abschluss_knoepfe( count( $live ), $bereit );
		echo '</p></form>';
	}
	echo '</section></div>';
}
