<?php
/**
 * Durchgang (ab 2.0.0): der normale Ablauf in fünf Schritten oben auf der Werkzeugseite.
 *
 * 1. Starten: Ist-Analyse (stimmt WordPress mit den Daten überein?), BeTheme-Version und Backup
 *    werden einmal für den ganzen Durchgang bestätigt.
 * 2. Importieren: alle geänderten Einträge in einem Schritt; bestehende und veröffentlichte Inhalte
 *    nur als Änderungsentwurf, neue als Entwurf.
 * 3. Prüfen: Liste der fertigen Entwürfe mit Vorschau.
 * 4. Veröffentlichen: Änderungsentwürfe übertragen, neue Seiten und Beiträge veröffentlichen.
 * 5. Abschließen: Inhalte-Export für den Abgleich; „Durchgang rückgängig“ stellt alle in diesem
 *    Durchgang veröffentlichten Einträge wieder her.
 *
 * Schreibende Aktionen der Werkzeugseite laufen nur in einem offenen Durchgang. Er gilt für einen
 * Datenstand (Prüfsumme der Importdaten) und höchstens BSI_DURCHGANG_DAUER Sekunden.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/** Option des offenen Durchgangs (nicht automatisch geladen). */
define( 'BSI_DURCHGANG_OPTION', 'bsi_durchgang' );
/** Höchstdauer eines Durchgangs in Sekunden. */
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
 * Gespeicherter Durchgang, auch abgelaufen oder zu anderen Daten (für Hinweise).
 *
 * @return array|null
 */
function bsi_dg_gespeichert() {
	$dg = get_option( BSI_DURCHGANG_OPTION );
	return is_array( $dg ) && isset( $dg['start'], $dg['datenstand'] ) ? $dg : null;
}

/**
 * Offener, gültiger Durchgang oder null.
 *
 * @return array|null
 */
function bsi_dg_aktuell() {
	$dg = bsi_dg_gespeichert();
	if ( ! $dg ) {
		return null;
	}
	if ( time() - (int) $dg['start'] > BSI_DURCHGANG_DAUER || bsi_dg_datenstand() !== (string) $dg['datenstand'] ) {
		return null;
	}
	return $dg;
}

/**
 * Warum der gespeicherte Durchgang nicht mehr gilt ('' = gilt oder keiner gespeichert).
 *
 * @return string
 */
function bsi_dg_ungueltig_grund() {
	$dg = bsi_dg_gespeichert();
	if ( ! $dg || bsi_dg_aktuell() ) {
		return '';
	}
	if ( bsi_dg_datenstand() !== (string) $dg['datenstand'] ) {
		return __( 'Seit dem Start des letzten Durchgangs wurden neue Projektdaten eingespielt. Bitte einen neuen Durchgang starten.', 'bebuilder-seiten-import' );
	}
	return __( 'Der letzte Durchgang ist abgelaufen (nach zwölf Stunden). Bitte einen neuen Durchgang starten.', 'bebuilder-seiten-import' );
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
	return $liste;
}

/**
 * Plan für Schritt 2: alle geänderten Seiten und Beiträge (wie „Nur Geänderte“), ohne geteilte Inhalte.
 *
 * @return array{ids: string[], bids: string[], plan: array}
 */
function bsi_dg_import_plan() {
	$daten = bsi_gen_daten();
	$ids   = array_values(
		array_filter(
			array_map( 'strval', array_keys( $daten['seiten'] ) ),
			function ( $id ) use ( $daten ) {
				return ! in_array( bsi_import_seite_status( $id, $daten )['zustand'], array( 'aktuell', 'entwurf_bereit' ), true );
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
 * Einträge, die bereit zum Veröffentlichen sind (Schritt 3 und 4): fertige Änderungsentwürfe und vom
 * Import angelegte, unveränderte Entwürfe neuer Seiten und Beiträge. Reihenfolge: Änderungen, dann neue
 * Seiten (Elternseiten zuerst), dann neue Beiträge.
 *
 * @return array<int, array{schluessel: string, typ: string, art: string, kennung: string, titel: string, post_id: int, ziel: int, geaendert: string[], pfad: string}>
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
			);
		}
	}
	return $liste;
}

/**
 * Startet einen Durchgang.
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
	$hindernisse = bsi_dg_hindernisse();
	if ( $hindernisse ) {
		return __( 'Durchgang nicht gestartet: In WordPress wurde seit dem letzten Abgleich von Hand geändert. Bitte den Inhalte-Export herunterladen und abgleichen lassen.', 'bebuilder-seiten-import' );
	}
	$backup = bsi_dg_backup_frisch() || $backup_bestaetigt;
	if ( ! $backup ) {
		return __( 'Durchgang nicht gestartet: Kein Backup der letzten 24 Stunden gefunden. Bitte ein Backup erstellen und bestätigen.', 'bebuilder-seiten-import' );
	}
	$nutzer = wp_get_current_user();
	update_option(
		BSI_DURCHGANG_OPTION,
		array(
			'start'           => time(),
			'nutzer'          => $nutzer && isset( $nutzer->display_name ) ? (string) $nutzer->display_name : '',
			'datenstand'      => bsi_dg_datenstand(),
			'betheme'         => bsi_import_betheme_version(),
			'version_ok'      => true,
			'backup'          => true,
			'importiert'      => 0,
			'veroeffentlicht' => array(),
		),
		false
	);
	bsi_import_protokolliere( 'Durchgang gestartet', 1, 1 );
	return '';
}

/**
 * Veröffentlicht einen vom Import angelegten Entwurf einer neuen Seite oder eines neuen Beitrags.
 * Beiträge erhalten das aktuelle Datum. Der Stand wird danach neu gemerkt (Grundlage für spätere
 * Änderungsentwürfe).
 *
 * @param int $post_id Post-ID.
 * @return string Leer bei Erfolg, sonst Grund.
 */
function bsi_dg_neu_veroeffentlichen( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'draft' !== $post->post_status ) {
		return __( 'Kein Entwurf (mehr).', 'bebuilder-seiten-import' );
	}
	$werte = array(
		'ID'          => (int) $post_id,
		'post_status' => 'publish',
	);
	if ( 'page' !== $post->post_type ) {
		$werte['post_date']     = current_time( 'mysql' );
		$werte['post_date_gmt'] = current_time( 'mysql', true );
		$werte['edit_date']     = true;
	}
	$r = wp_update_post( $werte, true );
	if ( is_wp_error( $r ) ) {
		return __( 'Veröffentlichen fehlgeschlagen:', 'bebuilder-seiten-import' ) . ' ' . $r->get_error_message();
	}
	clean_post_cache( $post_id );
	update_post_meta( $post_id, bsi_meta( 'stand' ), bsi_aend_stand( $post_id ) );
	return '';
}

/**
 * Schritt 4: veröffentlicht die gewählten Einträge der Freigabeliste.
 *
 * @param string[] $auswahl Schlüssel aus bsi_dg_freigabe_liste().
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_dg_veroeffentlichen( $auswahl ) {
	$dg       = bsi_dg_aktuell();
	$optionen = bsi_dg_optionen( $dg );
	$zeilen   = array();
	foreach ( bsi_dg_freigabe_liste() as $z ) {
		if ( ! in_array( $z['schluessel'], $auswahl, true ) ) {
			continue;
		}
		if ( 'aenderung' === $z['typ'] ) {
			$erg = bsi_aend_veroeffentlichen( $z['art'], $z['kennung'], $optionen );
		} else {
			$fehler = bsi_dg_neu_veroeffentlichen( $z['post_id'] );
			$erg    = array(
				'ok'        => '' === $fehler,
				'meldungen' => array( '' === $fehler ? __( 'Neu veröffentlicht.', 'bebuilder-seiten-import' ) : $fehler ),
				'hinweise'  => array(),
				'post_id'   => $z['post_id'],
			);
		}
		if ( $erg['ok'] && $dg ) {
			$dg['veroeffentlicht'][] = array(
				'typ'       => $z['typ'],
				'art'       => $z['art'],
				'kennung'   => $z['kennung'],
				'titel'     => $z['titel'],
				'post_id'   => (int) $z['ziel'],
				'stand'     => bsi_aend_stand( (int) $z['ziel'] ),
				'zurueck'   => false,
			);
		}
		$erg['art']     = $z['art'];
		$erg['page_id'] = $z['kennung'];
		$erg['titel']   = $z['titel'];
		$erg['aktion']  = 'veroeffentlichen';
		$erg['post_id'] = (int) $z['ziel'];
		$zeilen[]       = $erg;
	}
	if ( $dg ) {
		update_option( BSI_DURCHGANG_OPTION, $dg, false );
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
 * Macht alle in diesem Durchgang veröffentlichten Einträge rückgängig (neueste zuerst): Änderungen
 * erhalten den vorherigen Stand zurück, neue Einträge werden wieder Entwurf. Übersprungen wird, was
 * seitdem anders geändert wurde.
 *
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_dg_rueckgaengig() {
	$dg     = bsi_dg_aktuell();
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
		$id = (int) $v['post_id'];
		if ( bsi_aend_stand( $id ) !== (string) $v['stand'] ) {
			$fehler = __( 'Seit der Veröffentlichung geändert; nicht zurückgesetzt.', 'bebuilder-seiten-import' );
		} elseif ( 'aenderung' === $v['typ'] ) {
			$fehler = bsi_aend_wiederherstellen( $id );
		} else {
			$r      = wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				),
				true
			);
			$fehler = is_wp_error( $r ) ? $r->get_error_message() : '';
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
			'meldungen' => array( '' === $fehler ? ( 'aenderung' === $v['typ'] ? __( 'Vorheriger Stand wiederhergestellt.', 'bebuilder-seiten-import' ) : __( 'Wieder Entwurf.', 'bebuilder-seiten-import' ) ) : $fehler ),
			'hinweise'  => array(),
			'post_id'   => $id,
		);
	}
	update_option( BSI_DURCHGANG_OPTION, $dg, false );
	$ok = count( wp_list_filter( $zeilen, array( 'ok' => true ) ) );
	bsi_import_protokolliere( 'Durchgang rückgängig', $ok, count( $zeilen ) );
	return array(
		'ok'       => count( $zeilen ) === $ok,
		'geteilte' => array(),
		'seiten'   => $zeilen,
	);
}

/**
 * Beendet den Durchgang.
 */
function bsi_dg_beenden() {
	$dg = bsi_dg_gespeichert();
	delete_option( BSI_DURCHGANG_OPTION );
	bsi_import_protokolliere( 'Durchgang abgeschlossen', 1, 1 );
	return $dg;
}

/**
 * Kurze Beschreibung einer Planzeile für Schritt 2.
 *
 * @param array $z Zeile aus bsi_import_plan().
 * @return string
 */
function bsi_dg_was( $z ) {
	$diff = preg_match( '/\(geändert: ([^)]*)\)/u', (string) $z['grund'], $m ) ? ' (' . __( 'geändert:', 'bebuilder-seiten-import' ) . ' ' . $m[1] . ')' : '';
	switch ( $z['aktion'] ) {
		case 'entwurf':
			return 0 === strpos( (string) $z['grund'], 'Website entspricht' ) ? __( 'Überflüssigen Änderungsentwurf löschen', 'bebuilder-seiten-import' ) : __( 'Änderungsentwurf', 'bebuilder-seiten-import' ) . $diff;
		case 'anlegen':
			return __( 'Neu, als Entwurf', 'bebuilder-seiten-import' );
		case 'aktualisieren':
			return __( 'Entwurf aktualisieren', 'bebuilder-seiten-import' ) . $diff;
		case 'gesperrt':
			return __( 'Übersprungen:', 'bebuilder-seiten-import' ) . ' ' . $z['grund'];
		default:
			return __( 'Fehler in den Daten:', 'bebuilder-seiten-import' ) . ' ' . $z['grund'];
	}
}

/**
 * Bereich „Durchgang“ oben auf der Werkzeugseite.
 *
 * @param string $ziel Formularziel (bereits escaped).
 */
function bsi_dg_bereich( $ziel ) {
	$dg      = bsi_dg_aktuell();
	$offen   = (bool) $dg;
	$grund   = bsi_dg_ungueltig_grund();
	$version = bsi_import_betheme_version();

	echo '<div class="bsi-dg">';
	echo '<h2>' . esc_html__( 'Durchgang', 'bebuilder-seiten-import' ) . '</h2>';
	if ( '' !== $grund ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $grund ) . '</p></div>';
	}

	// Schritt 1: Starten.
	echo '<section class="bsi-schritt' . ( $offen ? ' bsi-schritt--fertig' : ' bsi-schritt--aktiv' ) . '"><h3><span class="bsi-nr">1</span> ' . esc_html__( 'Durchgang starten', 'bebuilder-seiten-import' ) . '</h3>';
	if ( $offen ) {
		echo '<p>✓ ' . esc_html(
			sprintf(
				/* translators: 1: Zeit, 2: Benutzer */
				__( 'Gestartet %1$s von %2$s. Gilt bis zum Abschließen, höchstens zwölf Stunden.', 'bebuilder-seiten-import' ),
				wp_date( 'd.m.Y H:i', (int) $dg['start'] ),
				(string) $dg['nutzer']
			)
		) . '</p>';
	} else {
		$hindernisse = bsi_dg_hindernisse();
		if ( $hindernisse ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Erst abgleichen: In WordPress wurde seit dem letzten Abgleich von Hand geändert.', 'bebuilder-seiten-import' ) . '</strong></p><ul>';
			foreach ( $hindernisse as $h ) {
				echo '<li>' . esc_html( $h['titel'] . ': ' . $h['grund'] ) . '</li>';
			}
			echo '</ul><p><a class="button button-primary" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export herunterladen', 'bebuilder-seiten-import' ) . '</a> ' . esc_html__( 'und abgleichen lassen; danach mit neuen Projektdaten starten.', 'bebuilder-seiten-import' ) . '</p></div>';
		} else {
			echo '<p>' . esc_html__( 'Prüft, ob WordPress den Projektdaten entspricht, und merkt sich die Bestätigungen für diesen Durchgang.', 'bebuilder-seiten-import' ) . '</p>';
			echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
			wp_nonce_field( 'bsi_import' );
			echo '<input type="hidden" name="action" value="bsi_import"><ul class="bsi-pruefung">';
			echo '<li>✓ ' . esc_html__( 'Keine Handänderungen seit dem letzten Abgleich.', 'bebuilder-seiten-import' ) . '</li>';
			$backup = bsi_dg_letztes_backup();
			if ( bsi_dg_backup_frisch() ) {
				echo '<li>✓ ' . esc_html( sprintf( /* translators: %s: Zeit */ __( 'Letztes Backup: %s', 'bebuilder-seiten-import' ), wp_date( 'd.m.Y H:i', $backup ) ) ) . '</li>';
			} else {
				echo '<li><label><input type="checkbox" name="bsi_backup" value="1" required> ' . esc_html( $backup ? sprintf( /* translators: %s: Zeit */ __( 'Letztes Backup: %s. Ein neues Backup ist erstellt.', 'bebuilder-seiten-import' ), wp_date( 'd.m.Y H:i', $backup ) ) : __( 'Ein Backup von heute ist erstellt.', 'bebuilder-seiten-import' ) ) . '</label></li>';
			}
			if ( BSI_BETHEME_GETESTET !== $version ) {
				echo '<li>' . esc_html( sprintf( /* translators: 1: installierte Version, 2: getestete Version */ __( 'BeTheme %1$s (getestet: %2$s): Mit dem Start wird diese Version für den Durchgang bewusst verwendet.', 'bebuilder-seiten-import' ), $version, BSI_BETHEME_GETESTET ) ) . '</li>';
			}
			echo '</ul><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_start">' . esc_html__( 'Durchgang starten', 'bebuilder-seiten-import' ) . '</button></form>';
		}
	}
	echo '</section>';

	// Schritt 2: Importieren.
	$plan      = $offen ? bsi_dg_import_plan() : array( 'plan' => array() );
	$schreiben = array_values(
		array_filter(
			$plan['plan'],
			function ( $z ) {
				return in_array( $z['aktion'], array( 'anlegen', 'aktualisieren', 'entwurf' ), true );
			}
		)
	);
	$andere    = array_values(
		array_filter(
			$plan['plan'],
			function ( $z ) {
				return in_array( $z['aktion'], array( 'gesperrt', 'fehler' ), true );
			}
		)
	);
	echo '<section class="bsi-schritt' . ( $offen && $schreiben ? ' bsi-schritt--aktiv' : ( $offen && ! $andere ? ' bsi-schritt--fertig' : '' ) ) . '"><h3><span class="bsi-nr">2</span> ' . esc_html__( 'Änderungen importieren', 'bebuilder-seiten-import' ) . '</h3>';
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Start.', 'bebuilder-seiten-import' ) . '</p>';
	} elseif ( ! $schreiben && ! $andere ) {
		echo '<p>✓ ' . esc_html__( 'Alles importiert: WordPress enthält alle Änderungen der Projektdaten (als Entwurf oder live).', 'bebuilder-seiten-import' ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'Veröffentlichte Inhalte ändert der Import nicht direkt: Er legt Entwürfe an. Live geht erst Schritt 3.', 'bebuilder-seiten-import' ) . '</p>';
		bsi_admin_tabelle_auf( __( 'Zu importieren', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Adresse', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Was passiert', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( array_merge( $schreiben, $andere ) as $z ) {
			echo '<tr><td><strong>' . esc_html( $z['titel'] ) . '</strong></td><td><code>' . esc_html( $z['pfad'] ) . '</code></td><td>' . esc_html( bsi_dg_was( $z ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $schreiben ) {
			echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
			wp_nonce_field( 'bsi_import' );
			echo '<input type="hidden" name="action" value="bsi_import"><p><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_import">' . esc_html( sprintf( /* translators: %d: Anzahl */ _n( '%d Änderung importieren', '%d Änderungen importieren', count( $schreiben ), 'bebuilder-seiten-import' ), count( $schreiben ) ) ) . '</button></p></form>';
		}
	}
	echo '</section>';

	// Schritt 3 und 4: Prüfen und veröffentlichen.
	$freigabe = $offen ? bsi_dg_freigabe_liste() : array();
	echo '<section class="bsi-schritt' . ( $offen && ! $schreiben && $freigabe ? ' bsi-schritt--aktiv' : '' ) . '"><h3><span class="bsi-nr">3</span> ' . esc_html__( 'Vorschau prüfen und veröffentlichen', 'bebuilder-seiten-import' ) . '</h3>';
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Import.', 'bebuilder-seiten-import' ) . '</p>';
	} elseif ( ! $freigabe ) {
		echo '<p>' . esc_html__( 'Nichts wartet auf die Veröffentlichung.', 'bebuilder-seiten-import' ) . '</p>';
	} else {
		echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
		wp_nonce_field( 'bsi_import' );
		echo '<input type="hidden" name="action" value="bsi_import">';
		bsi_admin_tabelle_auf( __( 'Bereit zum Veröffentlichen', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><td class="manage-column column-cb check-column"><span class="screen-reader-text">' . esc_html__( 'Veröffentlichen', 'bebuilder-seiten-import' ) . '</span></td><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Art', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Geändert', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Prüfen', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( $freigabe as $z ) {
			$typ    = (string) get_post_type( $z['ziel'] );
			$links  = array();
			if ( 'template' !== $typ ) {
				$links[] = bsi_admin_vorschau_link( $z['post_id'], $z['titel'] );
			}
			if ( 'aenderung' === $z['typ'] && 'template' !== $typ ) {
				$url = get_permalink( $z['ziel'] );
				if ( $url ) {
					$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Live (vorher)', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $z['titel'] . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>';
				}
			}
			if ( 'template' === $typ ) {
				$links[] = '<span class="description">' . esc_html__( 'Template: keine Vorschau; wirkt nach dem Veröffentlichen auf alle Seiten.', 'bebuilder-seiten-import' ) . '</span>';
			}
			echo '<tr><th class="check-column"><input type="checkbox" name="bsi_freigabe[]" value="' . esc_attr( $z['schluessel'] ) . '" checked aria-label="' . esc_attr( $z['titel'] ) . '"></th>';
			echo '<td><strong>' . esc_html( $z['titel'] ) . '</strong> <code>' . esc_html( $z['pfad'] ) . '</code></td><td>' . esc_html( 'aenderung' === $z['typ'] ? __( 'Änderung', 'bebuilder-seiten-import' ) : __( 'Neu', 'bebuilder-seiten-import' ) ) . '</td><td>' . esc_html( $z['geaendert'] ? implode( ', ', $z['geaendert'] ) : '–' ) . '</td><td>' . implode( ' · ', array_filter( $links ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
		echo '</tbody></table></div>';
		echo '<p><button class="button button-primary button-hero" name="bsi_aktion" value="durchgang_veroeffentlichen"' . bsi_admin_rueckfrage( __( 'Die ausgewählten Einträge sind sofort live. Der Stand davor bleibt gesichert; „Durchgang rückgängig“ stellt ihn wieder her. Veröffentlichen?', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Ausgewählte veröffentlichen', 'bebuilder-seiten-import' ) . '</button></p></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	}
	echo '</section>';

	// Schritt 5: Abschließen.
	$live = $offen ? array_values( array_filter( $dg['veroeffentlicht'], fn( $v ) => empty( $v['zurueck'] ) ) ) : array();
	echo '<section class="bsi-schritt' . ( $offen && ! $schreiben && ! $freigabe ? ' bsi-schritt--aktiv' : '' ) . '"><h3><span class="bsi-nr">4</span> ' . esc_html__( 'Abschließen', 'bebuilder-seiten-import' ) . '</h3>';
	if ( ! $offen ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Veröffentlichen.', 'bebuilder-seiten-import' ) . '</p>';
	} elseif ( $schreiben || $freigabe ) {
		echo '<p class="description">' . esc_html__( 'Nach dem Veröffentlichen.', 'bebuilder-seiten-import' ) . '</p>';
		echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
		wp_nonce_field( 'bsi_import' );
		echo '<input type="hidden" name="action" value="bsi_import">';
		if ( $live ) {
			echo '<button class="button" name="bsi_aktion" value="durchgang_rueckgaengig"' . bsi_admin_rueckfrage( __( 'Alle in diesem Durchgang veröffentlichten Einträge auf den Stand davor zurücksetzen (neue wieder als Entwurf)? Wirkt sofort live.', 'bebuilder-seiten-import' ) ) . '>' . esc_html( sprintf( /* translators: %d: Anzahl */ __( 'Durchgang rückgängig (%d veröffentlicht)', 'bebuilder-seiten-import' ), count( $live ) ) ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
		echo '<button class="button-link" name="bsi_aktion" value="durchgang_ende"' . bsi_admin_rueckfrage( __( 'Durchgang jetzt beenden? Bereits importierte Entwürfe bleiben erhalten.', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Durchgang vorzeitig beenden', 'bebuilder-seiten-import' ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	} else {
		if ( $live ) {
			echo '<p>' . esc_html__( 'In diesem Durchgang veröffentlicht:', 'bebuilder-seiten-import' ) . '</p><ul class="bsi-liste">';
			foreach ( $live as $v ) {
				$url = 'template' === get_post_type( $v['post_id'] ) ? '' : get_permalink( $v['post_id'] );
				echo '<li>' . esc_html( $v['titel'] ) . ( $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'ansehen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $v['titel'] . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>' : '' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
			}
			echo '</ul>';
		}
		echo '<p>' . esc_html__( 'Den Inhalte-Export herunterladen und für den Abgleich weitergeben, dann den Durchgang abschließen.', 'bebuilder-seiten-import' ) . '</p>';
		echo '<form method="post" action="' . $ziel . '" class="bsi-knopfreihe">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
		wp_nonce_field( 'bsi_import' );
		echo '<input type="hidden" name="action" value="bsi_import">';
		echo '<a class="button button-primary" href="' . esc_url( bsi_aufbau_url() ) . '">' . esc_html__( 'Inhalte-Export herunterladen', 'bebuilder-seiten-import' ) . '</a>';
		echo '<button class="button button-primary" name="bsi_aktion" value="durchgang_ende">' . esc_html__( 'Durchgang abschließen', 'bebuilder-seiten-import' ) . '</button>';
		if ( $live ) {
			echo '<button class="button" name="bsi_aktion" value="durchgang_rueckgaengig"' . bsi_admin_rueckfrage( __( 'Alle in diesem Durchgang veröffentlichten Einträge auf den Stand davor zurücksetzen (neue wieder als Entwurf)? Wirkt sofort live.', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Durchgang rückgängig', 'bebuilder-seiten-import' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
		echo '</form>';
	}
	echo '</section></div>';
}
