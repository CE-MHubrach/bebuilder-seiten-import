<?php
/**
 * Oberfläche Werkzeuge → Seiten-Import: Übersicht aller Seiten, Beiträge und geteilten
 * Inhalte, Trockenlauf und Stapelimport („Alles“, „Nur Geänderte“, Auswahl),
 * Zurücksetzen, Startseite/404 festlegen, Protokoll; ab 1.9.0 Änderungen an
 * veröffentlichten Inhalten (Änderungsentwurf prüfen, veröffentlichen, wiederherstellen).
 * Ab 2.0.0 steht oben der Durchgang (inc/durchgang.php) mit den Knöpfen des normalen Ablaufs;
 * alles Weitere liegt zugeklappt unter „Erweitert“. Schreibende Aktionen nur im offenen Durchgang.
 *
 * Alle Aktionen laufen über ein Formular an admin-post.php (Aktion bsi_import)
 * mit Nonce und manage_options; Ergebnisse kommen per Transient zurück.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registriert die Seite unter Werkzeuge.
 */
function bsi_admin_menu() {
	add_management_page(
		__( 'Seiten-Import', 'bebuilder-seiten-import' ),
		__( 'Seiten-Import', 'bebuilder-seiten-import' ),
		'manage_options',
		'bsi-seiten-import',
		'bsi_admin_seite'
	);
}
add_action( 'admin_menu', 'bsi_admin_menu' );

/**
 * Link „Seiten-Import“ in der Plugin-Liste.
 *
 * @param array $links Aktionslinks.
 * @return array
 */
function bsi_admin_plugin_links( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=bsi-seiten-import' ) ) . '">' . esc_html__( 'Seiten-Import', 'bebuilder-seiten-import' ) . '</a>' );
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( BSI_DATEI ), 'bsi_admin_plugin_links' );

/**
 * Text nur für Screenreader (WordPress-Klasse screen-reader-text).
 *
 * @param string $text Text.
 * @return string HTML.
 */
function bsi_admin_sr( $text ) {
	return '<span class="screen-reader-text">' . esc_html( $text ) . '</span>';
}

/**
 * Link zur Bearbeitung oder '' (get_edit_post_link liefert null ohne Bearbeitungsrecht oder Oberfläche).
 *
 * @param int    $post_id Post-ID.
 * @param string $text    Linktext.
 * @param string $wofuer  Bezug für Screenreader.
 * @return string HTML.
 */
function bsi_admin_bearbeiten_link( $post_id, $text, $wofuer ) {
	$url = get_edit_post_link( $post_id );
	return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . bsi_admin_sr( ' ' . $wofuer ) . '</a>' : '';
}

/**
 * Vorschau-Link in neuem Tab.
 *
 * @param int    $post_id Post-ID.
 * @param string $wofuer  Bezug für Screenreader.
 * @return string HTML.
 */
function bsi_admin_vorschau_link( $post_id, $wofuer ) {
	$url = get_preview_post_link( $post_id );
	return $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Vorschau', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $wofuer . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>' : '';
}

/**
 * Öffnet einen waagerecht scrollbaren Tabellenbereich (WCAG 1.4.10: Tabellen dürfen in sich scrollen,
 * die Seite nicht); per Tastatur erreichbar und benannt.
 *
 * @param string $name Bezeichnung des Bereichs.
 */
function bsi_admin_tabelle_auf( $name ) {
	echo '<div class="bsi-tabelle" role="region" tabindex="0" aria-label="' . esc_attr( $name ) . '">';
}

/**
 * Rückfrage (onclick) für Aktionen, die sofort auf alle Seiten wirken.
 *
 * @param string $frage Frage.
 * @return string Attribut.
 */
function bsi_admin_rueckfrage( $frage ) {
	return ' onclick="return window.confirm(' . esc_attr( wp_json_encode( $frage ) ) . ')"';
}

/**
 * Lesbare Bezeichnung eines Zustands.
 *
 * @param string $zustand Zustand.
 * @return string
 */
function bsi_admin_zustand_text( $zustand ) {
	$texte = array(
		'neu'                => __( 'noch nicht importiert', 'bebuilder-seiten-import' ),
		'aktuell'            => __( 'aktuell', 'bebuilder-seiten-import' ),
		'daten_geaendert'    => __( 'Daten geändert', 'bebuilder-seiten-import' ),
		'von_hand_geaendert' => __( 'von Hand geändert', 'bebuilder-seiten-import' ),
		'veroeffentlicht'    => __( 'veröffentlicht (gesperrt)', 'bebuilder-seiten-import' ),
		'anlegen'            => __( 'wird angelegt', 'bebuilder-seiten-import' ),
		'aktualisieren'      => __( 'wird aktualisiert', 'bebuilder-seiten-import' ),
		'unveraendert'       => __( 'unverändert, wird übersprungen', 'bebuilder-seiten-import' ),
		'gesperrt'           => __( 'gesperrt, wird übersprungen', 'bebuilder-seiten-import' ),
		'fehler'             => __( 'Fehler in den Daten', 'bebuilder-seiten-import' ),
		'entwurf'            => __( 'Änderungsentwurf anlegen oder aktualisieren', 'bebuilder-seiten-import' ),
		'entwurf_bereit'     => __( 'Änderungsentwurf bereit zum Veröffentlichen', 'bebuilder-seiten-import' ),
		'live_geaendert'     => __( 'live von Hand geändert (gesperrt, erst abgleichen)', 'bebuilder-seiten-import' ),
	);
	return isset( $texte[ $zustand ] ) ? $texte[ $zustand ] : bsi_aend_zustand_text( $zustand );
}

/**
 * Markierung eines Zustands (Farbe über WordPress-Hinweisklassen, Text immer sichtbar).
 *
 * @param string $zustand Zustand.
 * @return string HTML.
 */
function bsi_admin_marke( $zustand ) {
	$art    = array(
		'aktuell'            => 'success',
		'unveraendert'       => 'success',
		'anlegen'            => 'info',
		'aktualisieren'      => 'info',
		'neu'                => 'info',
		'daten_geaendert'    => 'warning',
		'von_hand_geaendert' => 'warning',
		'gesperrt'           => 'warning',
		'veroeffentlicht'    => 'warning',
		'fehler'             => 'error',
		'entwurf'            => 'info',
		'entwurf_bereit'     => 'info',
		'bereit'             => 'info',
		'bereit_direkt'      => 'info',
		'entwurf_veraltet'   => 'warning',
		'entwurf_von_hand'   => 'warning',
		'live_geaendert'     => 'error',
		'ziel_fehlt'         => 'error',
	);
	$klasse = isset( $art[ $zustand ] ) ? $art[ $zustand ] : 'info';
	return '<span class="bsi-marke bsi-marke--' . esc_attr( $klasse ) . '">' . esc_html( bsi_admin_zustand_text( $zustand ) ) . '</span>';
}

/**
 * Rang eines Zustands für die Sortierung der Tabellen: was Aufmerksamkeit braucht, steht oben.
 *
 * @param string $zustand Zustand.
 * @return int Kleiner = weiter oben.
 */
function bsi_admin_rang( $zustand ) {
	$rang = array(
		'entwurf_bereit'     => 0,
		'live_geaendert'     => 1,
		'entwurf_von_hand'   => 1,
		'von_hand_geaendert' => 1,
		'ziel_fehlt'         => 1,
		'fehler'             => 1,
		'bereit'             => 2,
		'bereit_direkt'      => 2,
		'entwurf_veraltet'   => 2,
		'daten_geaendert'    => 2,
		'neu'                => 2,
		'veroeffentlicht'    => 3,
		'aktuell'            => 4,
	);
	return isset( $rang[ $zustand ] ) ? $rang[ $zustand ] : 3;
}

/**
 * Sortiert stabil nach Rang des Zustands.
 *
 * @param array    $liste   Zeilen.
 * @param callable $zustand Liefert den Zustand einer Zeile.
 * @return array
 */
function bsi_admin_sortiert( $liste, $zustand ) {
	$nr = 0;
	foreach ( $liste as $k => $z ) {
		$liste[ $k ] = array( bsi_admin_rang( $zustand( $z ) ), $nr++, $z );
	}
	usort(
		$liste,
		function ( $a, $b ) {
			return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
		}
	);
	return array_column( $liste, 2 );
}

/**
 * Titel eines Eintrags der Importdaten (für Meldungen).
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @return string
 */
function bsi_admin_titel( $art, $kennung ) {
	$daten = bsi_gen_daten();
	if ( 'seite' === $art ) {
		return isset( $daten['seiten'][ $kennung ]['title'] ) ? (string) $daten['seiten'][ $kennung ]['title'] : $kennung;
	}
	$liste = bsi_beitr_daten();
	return isset( $liste[ $kennung ]['titel'] ) ? (string) $liste[ $kennung ]['titel'] : $kennung;
}

/**
 * Muss ein Beitragseintrag importiert werden (nicht aktuell, kein fertiger Änderungsentwurf)?
 *
 * @param string $kennung Kennung.
 * @return bool
 */
function bsi_admin_beitrag_offen( $kennung ) {
	$liste = bsi_beitr_daten();
	if ( ! isset( $liste[ $kennung ] ) ) {
		return false;
	}
	if ( bsi_aend_zustaendig( 'beitrag', (string) $kennung, $liste[ $kennung ] ) ) {
		return ! in_array( bsi_aend_status( 'beitrag', (string) $kennung, $liste[ $kennung ] )['zustand'], array( 'aktuell', 'entwurf_bereit' ), true );
	}
	return 'aktuell' !== bsi_beitr_status( (string) $kennung, $liste[ $kennung ] )['zustand'];
}

/**
 * Tabelle „Änderungen an veröffentlichten Inhalten“ (ab 1.9.0): Änderungsentwürfe prüfen,
 * veröffentlichen, vorherigen Stand wiederherstellen. Steht im Formular der Seite.
 */
function bsi_admin_aenderungen() {
	$liste = bsi_admin_sortiert( bsi_aend_liste(), fn( $z ) => $z['status']['zustand'] );
	if ( ! $liste ) {
		return;
	}
	$arten  = array(
		'page'      => __( 'Seite', 'bebuilder-seiten-import' ),
		'template'  => __( 'Template', 'bebuilder-seiten-import' ),
		'post'      => __( 'Beitrag', 'bebuilder-seiten-import' ),
		'portfolio' => __( 'Portfolio', 'bebuilder-seiten-import' ),
	);
	$bereit = 0;
	echo '<h2>' . esc_html__( 'Änderungen an veröffentlichten Inhalten', 'bebuilder-seiten-import' ) . '</h2>';
	echo '<p>' . esc_html__( 'Bestehende und veröffentlichte Inhalte ändert der Import nie direkt: Er legt einen Änderungsentwurf an. Vorschau prüfen, dann „Änderung veröffentlichen“. Der Stand davor bleibt gesichert und lässt sich wiederherstellen. Wurde ein Inhalt live von Hand geändert, ist er gesperrt, bis die Daten abgeglichen sind (Inhalte-Export).', 'bebuilder-seiten-import' ) . '</p>';
	bsi_admin_tabelle_auf( __( 'Änderungen an veröffentlichten Inhalten', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped"><thead><tr><td class="manage-column column-cb check-column"><span class="screen-reader-text">' . esc_html__( 'Auswahl', 'bebuilder-seiten-import' ) . '</span></td><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Art', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Zustand', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Geändert', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aktionen', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
	foreach ( $liste as $z ) {
		$st      = $z['status'];
		$wert    = $z['art'] . ':' . $z['kennung'];
		$typ     = $st['ziel'] ? (string) get_post_type( $st['ziel'] ) : '';
		$live    = $st['ziel'] && in_array( get_post_status( $st['ziel'] ), array( 'publish', 'private' ), true );
		$fertig  = 'entwurf_bereit' === $st['zustand'];
		$bereit += $fertig ? 1 : 0;
		echo '<tr><th class="check-column">' . ( $fertig ? '<input type="checkbox" name="bsi_aenderungen[]" value="' . esc_attr( $wert ) . '" aria-label="' . esc_attr( $z['titel'] ) . '">' : '' ) . '</th>';
		echo '<td><strong>' . esc_html( $z['titel'] ) . '</strong>' . ( $st['ziel'] && ( $live || 'template' === $typ ) ? ' <code>' . esc_html( bsi_aend_pfad( $st['ziel'] ) ) . '</code>' : '' ) . '</td><td>' . esc_html( isset( $arten[ $typ ] ) ? $arten[ $typ ] : $typ ) . '</td><td>' . bsi_admin_marke( $st['zustand'] ) . ( '' !== $st['grund'] ? ' <span class="description">' . esc_html( $st['grund'] ) . '</span>' : '' ) . '</td><td>' . esc_html( implode( ', ', $st['unterschiede'] ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bsi_admin_marke escaped.
		$aktionen = array();
		if ( $st['entwurf'] ) {
			$aktionen[] = bsi_admin_vorschau_link( $st['entwurf'], __( 'Änderungsentwurf', 'bebuilder-seiten-import' ) . ' ' . $z['titel'] );
			$aktionen[] = bsi_admin_bearbeiten_link( $st['entwurf'], __( 'Entwurf öffnen', 'bebuilder-seiten-import' ), $z['titel'] );
		}
		if ( $st['ziel'] && 'template' !== $typ && ! $live ) {
			$aktionen[] = bsi_admin_vorschau_link( $st['ziel'], $z['titel'] );
		} elseif ( $st['ziel'] && 'template' !== $typ ) {
			$url = get_permalink( $st['ziel'] );
			if ( $url ) {
				$aktionen[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Live ansehen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $z['titel'] . ' ' . __( '(öffnet in neuem Tab)', 'bebuilder-seiten-import' ) ) . '</a>';
			}
		}
		if ( $fertig ) {
			$aktionen[] = '<button class="button button-primary" name="bsi_aktion" value="' . esc_attr( 'veroeffentlichen:' . $wert ) . '"' . bsi_admin_rueckfrage( sprintf( /* translators: %s: Titel */ __( 'Änderung an „%s“ jetzt veröffentlichen? Sie ist sofort live; der Stand davor bleibt gesichert.', 'bebuilder-seiten-import' ), $z['titel'] ) ) . '>' . esc_html__( 'Änderung veröffentlichen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $z['titel'] ) . '</button>';
		}
		if ( $st['hat_vorher'] ) {
			$aktionen[] = '<button class="button-link" name="bsi_aktion" value="' . esc_attr( 'wiederherstellen:' . $st['ziel'] ) . '"' . bsi_admin_rueckfrage( __( 'Den vor der letzten Veröffentlichung gesicherten Stand wiederherstellen? Wirkt sofort live.', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Vorherigen Stand wiederherstellen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $z['titel'] ) . '</button>';
		}
		echo implode( ' · ', array_filter( $aktionen ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
	if ( $bereit ) {
		echo '<p><button class="button" name="bsi_aktion" value="veroeffentlichen_auswahl"' . bsi_admin_rueckfrage( __( 'Die ausgewählten Änderungen sind sofort live; der Stand davor bleibt je Inhalt gesichert. Fortfahren?', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Ausgewählte Änderungen veröffentlichen', 'bebuilder-seiten-import' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	}
}

/**
 * Tabelle „Beiträge“ (ab 1.9.0): neue Beiträge und Portfolio-Einträge aus den Importdaten.
 *
 * @return int Anzahl der Einträge, die importiert werden müssen.
 */
function bsi_admin_beitraege() {
	$liste = bsi_beitr_daten();
	if ( ! $liste ) {
		return 0;
	}
	$offen  = 0;
	$zeilen = array();
	foreach ( $liste as $kennung => $b ) {
		$kennung = (string) $kennung;
		if ( bsi_aend_zustaendig( 'beitrag', $kennung, $b ) ) {
			$st       = bsi_aend_status( 'beitrag', $kennung, $b );
			$zeilen[] = array( $kennung, $b, $st['zustand'], $st['entwurf'] ? $st['entwurf'] : $st['ziel'] );
		} else {
			$st       = bsi_beitr_status( $kennung, $b );
			$zeilen[] = array( $kennung, $b, $st['zustand'], $st['post_id'] );
		}
	}
	$zeilen = bsi_admin_sortiert( $zeilen, fn( $z ) => $z[2] );
	echo '<h2>' . esc_html__( 'Beiträge und Portfolio', 'bebuilder-seiten-import' ) . '</h2>';
	echo '<p>' . esc_html__( 'Neue Einträge legt der Import als Entwurf an; veröffentlicht werden sie im Durchgang. Veröffentlichte und bestehende Einträge erhalten einen Änderungsentwurf (Tabelle oben).', 'bebuilder-seiten-import' ) . '</p>';
	bsi_admin_tabelle_auf( __( 'Beiträge und Portfolio', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped"><thead><tr><td class="manage-column column-cb check-column"><span class="screen-reader-text">' . esc_html__( 'Auswahl', 'bebuilder-seiten-import' ) . '</span></td><th>' . esc_html__( 'Titel', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Typ', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Zustand', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aktionen', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
	foreach ( $zeilen as $zeile ) {
		list( $kennung, $b, $zustand, $post_id ) = $zeile;

		$titel  = is_array( $b ) && isset( $b['titel'] ) ? (string) $b['titel'] : $kennung;
		$offen += in_array( $zustand, array( 'aktuell', 'entwurf_bereit' ), true ) ? 0 : 1;
		echo '<tr><th class="check-column"><input class="bsi-wahl" type="checkbox" name="bsi_beitraege[]" value="' . esc_attr( $kennung ) . '" aria-label="' . esc_attr( $titel ) . '"></th>';
		echo '<td><strong>' . esc_html( $titel ) . '</strong></td><td>' . esc_html( is_array( $b ) && isset( $b['typ'] ) ? (string) $b['typ'] : '?' ) . '</td><td>' . bsi_admin_marke( $zustand ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bsi_admin_marke escaped.
		if ( $post_id ) {
			echo implode( ' · ', array_filter( array( bsi_admin_bearbeiten_link( $post_id, __( 'Bearbeiten', 'bebuilder-seiten-import' ), $titel ), bsi_admin_vorschau_link( $post_id, $titel ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
	return $offen;
}

/**
 * Verarbeitet alle Aktionen der Seite (admin-post.php?action=bsi_import).
 */
function bsi_admin_verarbeiten() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Keine Berechtigung.', 'bebuilder-seiten-import' ), 403 );
	}
	check_admin_referer( 'bsi_import' );
	$daten    = bsi_gen_daten();
	$aktion   = isset( $_POST['bsi_aktion'] ) ? sanitize_text_field( wp_unslash( $_POST['bsi_aktion'] ) ) : '';
	$teile    = explode( ':', $aktion );
	$dg       = bsi_dg_aktuell();
	$optionen = array(
		'ueberschreiben' => ! empty( $_POST['bsi_ueberschreiben'] ),
		'globale'        => ! empty( $_POST['bsi_globale'] ),
		// Ab 2.0.0 bestätigt der Start des Durchgangs eine abweichende BeTheme-Version für den ganzen Durchgang.
		'version_ok'     => $dg && ! empty( $dg['version_ok'] ),
	);
	$backup   = ( $dg && ! empty( $dg['backup'] ) ) || ! empty( $_POST['bsi_backup'] ) || bsi_import_gab_import();
	$bericht  = array(
		'art'      => 'meldung',
		'ok'       => false,
		'text'     => '',
		'optionen' => $optionen,
	);

	$schreibend = ! in_array( $teile[0], array( 'plan_alle', 'plan_geaendert', 'plan_auswahl' ), true );
	$gesperrt   = $daten && $schreibend && bsi_import_sperren();
	if ( $gesperrt ) {
		// Einzige Freigabe: am Ende der Anfrage, auch bei einem Abbruch (kein zweites Freigeben einer fremden Sperre).
		register_shutdown_function( 'bsi_import_entsperren' );
	}
	if ( $daten && $schreibend && ! $gesperrt ) {
		// Paralleler Lauf (z. B. Doppelklick): warten, bis der erste fertig ist, und dessen Bericht zeigen.
		$frei = false;
		for ( $i = 0; $i < 30 && ! $frei; $i++ ) {
			sleep( 1 );
			$frei = false === bsi_admin_sperre_aktiv();
		}
		if ( ! $frei ) {
			$bericht['text'] = __( 'Ein anderer Import läuft noch. Bitte die Seite später neu laden; eine verwaiste Sperre verfällt nach zehn Minuten.', 'bebuilder-seiten-import' );
			set_transient( 'bsi_bericht_' . get_current_user_id(), $bericht, 30 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=bsi-seiten-import' ) );
		exit;
	}

	if ( ! $daten ) {
		$bericht['text'] = bsi_daten_pruefen();
	} elseif ( 'durchgang_start' === $teile[0] ) {
		$fehler          = bsi_dg_starten( ! empty( $_POST['bsi_backup'] ) );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Durchgang gestartet. Weiter mit Schritt 2.', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( in_array( $teile[0], array( 'durchgang_rueckgaengig', 'durchgang_ende' ), true ) && bsi_dg_gespeichert() ) {
		// Auch für einen abgelaufenen Durchgang: Rückgängig bleibt bis zum Abschließen möglich.
		if ( 'durchgang_ende' === $teile[0] ) {
			bsi_dg_beenden();
			$bericht['ok']   = true;
			$bericht['text'] = __( 'Durchgang abgeschlossen.', 'bebuilder-seiten-import' );
		} else {
			$ergebnis = bsi_dg_rueckgaengig();
			$bericht  = array(
				'art'      => 'ergebnis',
				'ok'       => $ergebnis['ok'],
				'ergebnis' => $ergebnis,
				'optionen' => $optionen,
			);
		}
	} elseif ( 'geteilt_behalten' === $teile[0] && ! $dg ) {
		// Ohne Durchgang: setzt nur Prüfsummen, ändert keinen Inhalt (sonst sperrt eine Handänderung den Start auf Dauer).
		$fehler          = bsi_dg_geteilt_behalten( isset( $teile[1] ) ? $teile[1] : '', isset( $teile[2] ) ? $teile[2] : '' );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Handänderung als Stand übernommen. Den Inhalte-Export für den Abgleich der Projektdaten herunterladen.', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( 'geteilt_behalten' === $teile[0] ) {
		$bericht['text'] = __( '„Handänderung als Stand übernehmen“ ist nur ohne offenen Durchgang möglich: zuerst den Durchgang abschließen.', 'bebuilder-seiten-import' );
	} elseif ( $schreibend && ! $dg ) {
		$bericht['text'] = '' !== bsi_dg_ungueltig_grund() ? bsi_dg_ungueltig_grund() : __( 'Bitte zuerst oben „Durchgang starten“: Schreibende Aktionen laufen nur in einem offenen Durchgang.', 'bebuilder-seiten-import' );
	} elseif ( 'durchgang_import' === $teile[0] ) {
		$ergebnis = bsi_dg_importieren( $dg );
		$bericht  = array(
			'art'      => 'ergebnis',
			'ok'       => $ergebnis['ok'],
			'ergebnis' => $ergebnis,
			'optionen' => $optionen,
		);
	} elseif ( 'durchgang_veroeffentlichen' === $teile[0] ) {
		$auswahl = isset( $_POST['bsi_freigabe'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['bsi_freigabe'] ) ) : array();
		if ( ! $auswahl ) {
			$bericht['text'] = __( 'Nichts ausgewählt.', 'bebuilder-seiten-import' );
		} else {
			$ergebnis = bsi_dg_veroeffentlichen( $auswahl );
			$bericht  = array(
				'art'      => 'ergebnis',
				'ok'       => $ergebnis['ok'],
				'ergebnis' => $ergebnis,
				'optionen' => $optionen,
			);
		}
	} elseif ( in_array( $teile[0], array( 'plan_alle', 'plan_geaendert', 'plan_auswahl' ), true ) ) {
		$ids  = array_map( 'strval', array_keys( $daten['seiten'] ) );
		$bids = array_map( 'strval', array_keys( bsi_beitr_daten() ) );
		if ( 'plan_geaendert' === $teile[0] ) {
			$ids  = array_values(
				array_filter(
					$ids,
					function ( $id ) use ( $daten ) {
						return ! in_array( bsi_import_seite_status( $id, $daten )['zustand'], array( 'aktuell', 'entwurf_bereit' ), true );
					}
				)
			);
			$bids = array_values( array_filter( $bids, 'bsi_admin_beitrag_offen' ) );
		} elseif ( 'plan_auswahl' === $teile[0] ) {
			$gewaehlt = isset( $_POST['bsi_seiten'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bsi_seiten'] ) ) : array();
			$ids      = array_values( array_intersect( $ids, $gewaehlt ) );
			$gewaehlt = isset( $_POST['bsi_beitraege'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bsi_beitraege'] ) ) : array();
			$bids     = array_values( array_intersect( $bids, $gewaehlt ) );
		}
		$bericht = array(
			'art'      => 'plan',
			'ok'       => true,
			'ids'      => $ids,
			'bids'     => $bids,
			'plan'     => bsi_import_plan( $ids, $optionen, $bids ),
			'optionen' => $optionen,
			'geteilte' => $optionen['globale'] ? array_values(
				array_filter(
					bsi_import_geteilte_status(),
					function ( $o ) use ( $optionen ) {
						return 'aktuell' !== $o['zustand'] && ( 'von_hand_geaendert' !== $o['zustand'] || $optionen['ueberschreiben'] );
					}
				)
			) : array(),
			'behalten' => $optionen['globale'] && ! $optionen['ueberschreiben'] ? wp_list_pluck( wp_list_filter( bsi_import_geteilte_status(), array( 'zustand' => 'von_hand_geaendert' ) ), 'titel' ) : array(),
		);
	} elseif ( 'ausfuehren' === $teile[0] ) {
		$ids  = isset( $_POST['bsi_ids'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['bsi_ids'] ) ) ) ) : array();
		$ids  = array_values( array_intersect( array_map( 'strval', array_keys( $daten['seiten'] ) ), $ids ) );
		$bids = isset( $_POST['bsi_bids'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['bsi_bids'] ) ) ) ) : array();
		$bids = array_values( array_intersect( array_map( 'strval', array_keys( bsi_beitr_daten() ) ), $bids ) );
		if ( ! $backup ) {
			$bericht['text'] = __( 'Bitte bestätigen, dass vorher ein Backup erstellt wurde (Durchgang starten).', 'bebuilder-seiten-import' );
		} else {
			$ergebnis = bsi_import_stapel( $ids, $optionen, $bids );
			$ok       = count(
				array_filter(
					$ergebnis['seiten'],
					function ( $s ) {
						return ! empty( $s['ok'] );
					}
				)
			);
			bsi_import_protokolliere( 'Stapelimport (' . count( $ids ) . ' Seiten' . ( $bids ? ', ' . count( $bids ) . ' Beiträge' : '' ) . ( $optionen['globale'] ? ', geteilte Inhalte' : '' ) . ')', $ok, count( $ergebnis['seiten'] ) );
			$bericht = array(
				'art'      => 'ergebnis',
				'ok'       => $ergebnis['ok'],
				'ergebnis' => $ergebnis,
				'optionen' => $optionen,
			);
		}
	} elseif ( 'geteilt' === $teile[0] || 'geteilte_alle' === $teile[0] ) {
		$fehler = bsi_import_betheme_fehler( $optionen );
		if ( '' !== $fehler ) {
			$bericht['text'] = $fehler;
		} elseif ( ! $backup ) {
			$bericht['text'] = __( 'Bitte bestätigen, dass vorher ein Backup erstellt wurde (Durchgang starten).', 'bebuilder-seiten-import' );
		} else {
			$nur   = 'geteilt' === $teile[0] && isset( $teile[2] ) ? array(
				'typ'     => sanitize_key( $teile[1] ),
				'kennung' => sanitize_key( $teile[2] ),
			) : null;
			$liste = bsi_import_geteilte_aktualisieren( $nur, false );
			$ok    = count( wp_list_filter( $liste, array( 'ok' => true ) ) );
			bsi_import_protokolliere( $nur ? 'Geteilter Inhalt ' . $nur['typ'] . ' ' . $nur['kennung'] : 'Geteilte Inhalte', $ok, count( $liste ) );
			$bericht = array(
				'art'      => 'ergebnis',
				'ok'       => count( $liste ) === $ok,
				'ergebnis' => array(
					'ok'       => count( $liste ) === $ok,
					'geteilte' => $liste,
					'seiten'   => array(),
				),
				'optionen' => $optionen,
			);
		}
	} elseif ( 'zuruecksetzen' === $teile[0] && isset( $teile[1] ) ) {
		$fehler = bsi_import_zuruecksetzen( absint( $teile[1] ) );
		bsi_import_protokolliere( 'Zurückgesetzt #' . absint( $teile[1] ), '' === $fehler ? 1 : 0, 1 );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Auf den Stand vor dem letzten Import zurückgesetzt (erneut klicken stellt den neueren Stand wieder her). Bitte den Beitrag einmal im BeBuilder öffnen und speichern, damit BeTheme die Styles neu erzeugt.', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( 'veroeffentlichen' === $teile[0] || 'veroeffentlichen_auswahl' === $teile[0] ) {
		$auswahl = 'veroeffentlichen' === $teile[0] && isset( $teile[2] ) ? array( $teile[1] . ':' . $teile[2] ) : ( isset( $_POST['bsi_aenderungen'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['bsi_aenderungen'] ) ) : array() );
		if ( ! $backup ) {
			$bericht['text'] = __( 'Erste Veröffentlichung: Bitte bestätigen, dass vorher ein Backup erstellt wurde.', 'bebuilder-seiten-import' );
		} elseif ( ! $auswahl ) {
			$bericht['text'] = __( 'Keine Änderung ausgewählt.', 'bebuilder-seiten-import' );
		} else {
			$zeilen = array();
			foreach ( $auswahl as $eintrag ) {
				$t       = explode( ':', (string) $eintrag, 2 );
				$art     = isset( $t[0] ) && in_array( $t[0], array( 'seite', 'beitrag' ), true ) ? $t[0] : '';
				$kennung = isset( $t[1] ) ? sanitize_key( $t[1] ) : '';
				if ( '' === $art || '' === $kennung ) {
					continue;
				}
				$erg            = bsi_dg_aenderung_veroeffentlichen( $art, $kennung, bsi_admin_titel( $art, $kennung ), $optionen );
				$erg['art']     = $art;
				$erg['page_id'] = $kennung;
				$erg['aktion']  = 'veroeffentlichen';
				$erg['titel']   = bsi_admin_titel( $art, $kennung );
				$zeilen[]       = $erg;
			}
			$ok = count( wp_list_filter( $zeilen, array( 'ok' => true ) ) );
			bsi_import_protokolliere( 'Änderungen veröffentlicht (' . implode( ', ', wp_list_pluck( $zeilen, 'page_id' ) ) . ')', $ok, count( $zeilen ) );
			$bericht = array(
				'art'      => 'ergebnis',
				'ok'       => count( $zeilen ) === $ok,
				'ergebnis' => array(
					'ok'       => count( $zeilen ) === $ok,
					'geteilte' => array(),
					'seiten'   => $zeilen,
				),
				'optionen' => $optionen,
			);
		}
	} elseif ( 'wiederherstellen' === $teile[0] && isset( $teile[1] ) ) {
		$fehler = bsi_aend_wiederherstellen( absint( $teile[1] ) );
		bsi_import_protokolliere( 'Vorherigen Stand wiederhergestellt #' . absint( $teile[1] ), '' === $fehler ? 1 : 0, 1 );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Vorherigen Stand wiederhergestellt (erneut klicken stellt den neueren Stand wieder her). Die Daten weichen jetzt von WordPress ab; der nächste Import legt wieder einen Änderungsentwurf an.', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( 'startseite' === $teile[0] && isset( $teile[1] ) ) {
		$fehler          = bsi_import_startseite_setzen( sanitize_key( $teile[1] ) );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Als Startseite festgelegt (Einstellungen → Lesen). Sichtbar erst, wenn die Seite veröffentlicht ist.', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( 'einstellungen' === $teile[0] ) {
		if ( ! $backup ) {
			$bericht['text'] = __( 'Bitte bestätigen, dass vorher ein Backup erstellt wurde (Durchgang starten).', 'bebuilder-seiten-import' );
		} else {
			$erg             = bsi_einst_uebernehmen();
			$bericht['ok']   = $erg['ok'];
			$bericht['text'] = $erg['text'];
		}
	} elseif ( 'einstellungen_zurueck' === $teile[0] ) {
		$fehler          = bsi_einst_zuruecksetzen();
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'Einstellungen auf den Stand vor dem letzten Übernehmen zurückgesetzt (erneut klicken stellt den neueren Stand wieder her).', 'bebuilder-seiten-import' ) : $fehler;
	} elseif ( 'seite404' === $teile[0] && isset( $teile[1] ) ) {
		$fehler          = bsi_import_404_setzen( sanitize_key( $teile[1] ) );
		$bericht['ok']   = '' === $fehler;
		$bericht['text'] = '' === $fehler ? __( 'In BeTheme als 404-Seite gesetzt, Header und Footer eingeblendet. Bitte eine unbekannte Adresse aufrufen und prüfen.', 'bebuilder-seiten-import' ) : $fehler;
	} else {
		$bericht['text'] = __( 'Unbekannte Aktion.', 'bebuilder-seiten-import' );
	}

	if ( $schreibend ) {
		bsi_dg_beruehrt();
	}
	set_transient( 'bsi_bericht_' . get_current_user_id(), $bericht, 30 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'tools.php?page=bsi-seiten-import' ) );
	exit;
}
add_action( 'admin_post_bsi_import', 'bsi_admin_verarbeiten' );

/**
 * Liest die Import-Sperre frisch aus der Datenbank.
 *
 * @return string|false Zeitstempel oder false.
 */
function bsi_admin_sperre_aktiv() {
	wp_cache_delete( 'bsi_import.lock', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return get_option( 'bsi_import.lock' );
}

/**
 * Ausgabe der Optionen (Häkchen) für Plan und Ausführen.
 *
 * @param array $optionen Vorbelegung.
 * @param bool  $versteckt Nur als versteckte Felder ausgeben.
 */
function bsi_admin_optionen( $optionen, $versteckt = false ) {
	$felder = array(
		'bsi_globale'        => array( 'globale', __( 'Geteilte Inhalte aktualisieren (Global Sections, Formulare, Header/Footer, Medien) – wirkt sofort auf alle Seiten, auch veröffentlichte', 'bebuilder-seiten-import' ) ),
		'bsi_ueberschreiben' => array( 'ueberschreiben', __( 'Überschreiben: auch von Hand geänderte Inhalte ersetzen (Seiten und Templates lassen sich danach zurücksetzen, Formulare nicht)', 'bebuilder-seiten-import' ) ),
	);
	foreach ( $felder as $name => $f ) {
		$an = ! empty( $optionen[ $f[0] ] );
		if ( $versteckt ) {
			if ( $an ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="1">';
			}
			continue;
		}
		echo '<label style="display:block;margin:.3em 0"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $an, true, false ) . '> ' . esc_html( $f[1] ) . '</label>';
	}
}

/**
 * Häufigster Schritt oben auf der Seite: alle Seiten und geteilten Inhalte importieren
 * und dabei auch Änderungen von Hand ersetzen. Es folgt wie immer zuerst der Trockenlauf.
 *
 * @param string $ziel Formularziel (escaped).
 */
function bsi_admin_hauptaktion( $ziel ) {
	echo '<div class="bsi-haupt" style="max-width:720px;margin:1.5em 0;padding:1em 1.25em;border:1px solid #c3c4c7;background:#fff">';
	echo '<h3 style="margin-top:0">' . esc_html__( 'Alles importieren (Neubau)', 'bebuilder-seiten-import' ) . '</h3>';
	echo '<p>' . esc_html__( 'Übernimmt alle Seiten, Global Sections, Formulare, Header/Footer und Medien aus den Projektdaten und ersetzt dabei auch Änderungen von Hand. Für Neubauten gedacht, nicht für laufende Websites. Zuerst zeigt ein Trockenlauf, was geschrieben wird.', 'bebuilder-seiten-import' ) . '</p>';
	echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
	wp_nonce_field( 'bsi_import' );
	echo '<input type="hidden" name="action" value="bsi_import"><input type="hidden" name="bsi_globale" value="1"><input type="hidden" name="bsi_ueberschreiben" value="1">';
	echo '<button class="button" name="bsi_aktion" value="plan_alle">' . esc_html__( 'Alles importieren und übernehmen …', 'bebuilder-seiten-import' ) . '</button>';
	echo '</form></div>';
}

/**
 * Gibt die Seite aus.
 */
function bsi_admin_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// Beim Aufbau der Seite wird nichts geschrieben: Zustände je Eintrag nur einmal berechnen.
	$GLOBALS['bsi_status_zwischenspeicher'] = array();

	$daten   = bsi_gen_daten();
	$version = bsi_import_betheme_version();
	$bereit  = bsi_import_betheme_bereit();
	$bericht = get_transient( 'bsi_bericht_' . get_current_user_id() );
	if ( $bericht ) {
		delete_transient( 'bsi_bericht_' . get_current_user_id() );
	}
	$ziel = esc_url( admin_url( 'admin-post.php' ) );

	echo '<div class="wrap bsi"><style>.bsi-marke{display:inline-block;padding:1px 8px;border-radius:10px;border:1px solid;font-size:12px}.bsi-marke--success{border-color:#00a32a;background:#edfaef}.bsi-marke--info{border-color:#72aee6;background:#f0f6fc}.bsi-marke--warning{border-color:#dba617;background:#fcf9e8}.bsi-marke--error{border-color:#d63638;background:#fcf0f1}.bsi table.widefat{max-width:1100px}.bsi .bsi-knopfreihe{display:flex;flex-wrap:wrap;gap:8px;margin:1em 0}.bsi-tabelle{overflow-x:auto;max-width:100%}.bsi-tabelle code{white-space:nowrap}.bsi .button{white-space:normal;height:auto;min-height:30px;max-width:100%;text-align:start}.bsi-tabelle:focus{outline:2px solid #2271b1;outline-offset:2px}.bsi-dg{max-width:1100px;margin:1em 0 2em}.bsi-schritt{background:#fff;border:1px solid #c3c4c7;border-left:4px solid #c3c4c7;padding:.75em 1.25em;margin:0 0 .75em}.bsi-schritt h3{margin:.3em 0 .6em;font-size:1.15em}.bsi-schritt--aktiv{border-left-color:#2271b1}.bsi-schritt--fertig{border-left-color:#007017}.bsi-erledigt{font-weight:400;color:#007017}.bsi-problem{color:#b32d2e}.bsi-nr{display:inline-block;min-width:1.6em;height:1.6em;line-height:1.6em;border-radius:50%;background:#2271b1;color:#fff;text-align:center;margin-right:.4em;font-size:.9em}.bsi-schritt--fertig .bsi-nr{background:#007017}.bsi-pruefung{margin:.5em 0 1em}.bsi-pruefung li{margin:.3em 0}.bsi-erweitert{margin-top:2em;max-width:1100px}.bsi-erweitert>summary{cursor:pointer;padding:.6em 0;font-size:1.1em}.bsi .notice.inline{margin:.5em 0}</style>';
	echo '<h1>' . esc_html__( 'BeBuilder Seiten-Import', 'bebuilder-seiten-import' ) . ( $daten ? ' – ' . esc_html( (string) bsi_projekt( 'name', '' ) ) : '' ) . '</h1>';

	bsi_admin_tabelle_auf( __( 'Übersicht', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped" style="max-width:720px;margin:1em 0"><tbody>';
	echo '<tr><th>' . esc_html__( 'Projekt', 'bebuilder-seiten-import' ) . '</th><td>' . esc_html( $daten ? bsi_projekt( 'name', '–' ) . ' ' . bsi_projekt( 'version', '' ) : __( 'nicht registriert', 'bebuilder-seiten-import' ) ) . '</td></tr>';
	echo '<tr><th>' . esc_html__( 'Plugin', 'bebuilder-seiten-import' ) . '</th><td>' . esc_html( BSI_VERSION ) . ' · ' . esc_html__( 'Datenformat', 'bebuilder-seiten-import' ) . ' ' . (int) BSI_DATENFORMAT . ( '' === bsi_daten_pruefen() ? ' ✓' : '' ) . '</td></tr>';
	echo '<tr><th>BeTheme</th><td>' . esc_html( $version ? $version : '–' ) . ( BSI_BETHEME_GETESTET === $version ? ' ✓' : ' (' . esc_html__( 'getestet:', 'bebuilder-seiten-import' ) . ' ' . esc_html( BSI_BETHEME_GETESTET ) . ')' ) . '</td></tr>';
	echo '<tr><th>' . esc_html__( 'BeBuilder-Speicherart', 'bebuilder-seiten-import' ) . '</th><td>' . esc_html( $bereit ? ( '' === bsi_import_speicherart() ? 'serialisiert (Standard)' : bsi_import_speicherart() ) : '–' ) . '</td></tr>';
	echo '<tr><th>' . esc_html__( 'Datenstand', 'bebuilder-seiten-import' ) . '</th><td>' . esc_html( $daten && isset( $daten['quellen_sha256'] ) ? substr( $daten['quellen_sha256'], 0, 12 ) : '–' ) . '</td></tr>';
	echo '</tbody></table></div>';

	if ( ! $daten || ! $bereit ) {
		$grund = bsi_daten_pruefen();
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Import nicht möglich:', 'bebuilder-seiten-import' ) . ' ' . esc_html( '' !== $grund ? $grund : __( 'BeTheme ist nicht aktiv.', 'bebuilder-seiten-import' ) ) . '</p></div>';
		bsi_bestand_abschnitt();
		echo '</div>';
		return;
	}

	if ( is_array( $bericht ) ) {
		bsi_admin_bericht( $bericht, $ziel );
	}

	bsi_dg_bereich( $ziel );

	echo '<details class="bsi-erweitert"><summary><strong>' . esc_html__( 'Erweitert', 'bebuilder-seiten-import' ) . '</strong> <span class="description">' . esc_html__( 'Einzelne Seiten und Beiträge, geteilte Inhalte, Einstellungen, Wiederherstellen, Bestandsanalyse, Protokoll', 'bebuilder-seiten-import' ) . '</span></summary>';
	echo '<p class="description">' . esc_html__( 'Für einzelne Anpassungen. Schreibende Knöpfe wirken nur in einem offenen Durchgang (oben starten); die BeTheme-Bestätigung gilt aus dem Start.', 'bebuilder-seiten-import' ) . '</p>';
	bsi_bestand_abschnitt();
	bsi_admin_hauptaktion( $ziel );

	echo '<form method="post" action="' . $ziel . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben mit esc_url.
	wp_nonce_field( 'bsi_import' );
	echo '<input type="hidden" name="action" value="bsi_import">';

	bsi_admin_einstellungen();

	// Geteilte Inhalte.
	$geteilte = bsi_import_geteilte_status();
	$offen    = 0;
	if ( $geteilte ) {
		echo '<h2>' . esc_html__( 'Geteilte Inhalte', 'bebuilder-seiten-import' ) . '</h2>';
		echo '<p>' . esc_html__( 'Erscheinen auf mehreren Seiten. Änderungen wirken sofort überall, auch auf veröffentlichten Seiten.', 'bebuilder-seiten-import' ) . '</p>';
		bsi_admin_tabelle_auf( __( 'Geteilte Inhalte', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Inhalt', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Art', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Zustand', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aktion', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( $geteilte as $o ) {
			$offen += in_array( $o['zustand'], array( 'neu', 'daten_geaendert' ), true ) ? 1 : 0;
			$arten  = array(
				'global'   => 'Global Section',
				'formular' => 'Contact Form 7',
				'layout'   => 'Header/Footer-Template',
				'medium'   => __( 'Medium (Mediathek)', 'bebuilder-seiten-import' ),
			);
			$link   = $o['post_id'] ? bsi_admin_bearbeiten_link( $o['post_id'], '#' . (int) $o['post_id'], $o['titel'] ) : '';
			echo '<tr><td>' . esc_html( $o['titel'] ) . ( $link ? ' ' . $link : '' ) . '</td><td>' . esc_html( $arten[ $o['typ'] ] ) . '</td><td>' . bsi_admin_marke( $o['zustand'] ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bsi_admin_marke und Link escaped.
			if ( ! in_array( $o['zustand'], array( 'aktuell', 'fehler' ), true ) ) {
				$texte = array(
					'neu'                => __( 'Anlegen', 'bebuilder-seiten-import' ),
					'von_hand_geaendert' => __( 'Überschreiben', 'bebuilder-seiten-import' ),
				);
				$frage = 'von_hand_geaendert' === $o['zustand']
					? __( 'Die Handänderung wird ersetzt und wirkt sofort auf allen Seiten, auch veröffentlichten. Fortfahren?', 'bebuilder-seiten-import' )
					: __( 'Die Änderung wirkt sofort auf allen Seiten, auch veröffentlichten. Fortfahren?', 'bebuilder-seiten-import' );
				echo '<button class="button" name="bsi_aktion" value="' . esc_attr( 'geteilt:' . $o['typ'] . ':' . $o['kennung'] ) . '"' . ( 'neu' === $o['zustand'] ? '' : bsi_admin_rueckfrage( $frage ) ) . '>' . esc_html( isset( $texte[ $o['zustand'] ] ) ? $texte[ $o['zustand'] ] : __( 'Aktualisieren', 'bebuilder-seiten-import' ) ) . bsi_admin_sr( ' ' . $o['titel'] ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
			}
			if ( $o['post_id'] && 'formular' !== $o['typ'] && ! empty( get_post_meta( $o['post_id'], bsi_meta( 'import_vorher' ), true ) ) ) {
				echo ' <button class="button-link" name="bsi_aktion" value="' . esc_attr( 'zuruecksetzen:' . $o['post_id'] ) . '"' . bsi_admin_rueckfrage( __( 'Den Stand vor dem letzten Import wiederherstellen? Wirkt sofort auf allen Seiten.', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Zurücksetzen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $o['titel'] ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $offen ) {
			echo '<p><button class="button" name="bsi_aktion" value="geteilte_alle"' . bsi_admin_rueckfrage( __( 'Geteilte Inhalte wirken sofort auf allen Seiten, auch veröffentlichten. Fortfahren?', 'bebuilder-seiten-import' ) ) . '>' . esc_html( sprintf( /* translators: %d: Anzahl */ __( 'Alle %d geänderten geteilten Inhalte aktualisieren', 'bebuilder-seiten-import' ), $offen ) ) . '</button> <span class="description">' . esc_html__( 'Von Hand geänderte bleiben; sie lassen sich einzeln überschreiben.', 'bebuilder-seiten-import' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
	}

	bsi_admin_aenderungen();

	// Seiten.
	echo '<h2>' . esc_html__( 'Seiten', 'bebuilder-seiten-import' ) . '</h2>';
	echo '<p>' . ( 'publish' === bsi_import_zielstatus()
		? esc_html__( 'Das Projekt importiert veröffentlicht (Wartungsmodus aktiv): neue Seiten werden veröffentlicht, vom Import angelegte Seiten aktualisiert, solange sie im BeBuilder unverändert sind. Startseite und 404-Seite werden automatisch festgelegt.', 'bebuilder-seiten-import' )
		: esc_html__( 'Der Import legt Seiten als Entwurf an und ändert nur Entwürfe.', 'bebuilder-seiten-import' ) )
		. ' ' . esc_html__( 'Vor dem Ausführen zeigt ein Trockenlauf, was passiert; die Reihenfolge (Elternseiten zuerst) ergibt sich automatisch.', 'bebuilder-seiten-import' ) . '</p>';
	bsi_admin_tabelle_auf( __( 'Seiten', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped"><thead><tr><td class="manage-column column-cb check-column"><input id="bsi-alle" type="checkbox"><label for="bsi-alle"><span class="screen-reader-text">' . esc_html__( 'Alle auswählen', 'bebuilder-seiten-import' ) . '</span></label></td><th>' . esc_html__( 'Seite', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Pfad', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Zustand', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aktionen', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
	$geaendert = 0;
	$zeilen    = array();
	foreach ( $daten['seiten'] as $page_id => $seite ) {
		$zeilen[] = array( (string) $page_id, $seite, bsi_import_seite_status( $page_id, $daten ) );
	}
	foreach ( bsi_admin_sortiert( $zeilen, fn( $z ) => $z[2]['zustand'] ) as $zeile ) {
		list( $page_id, $seite, $st ) = $zeile;

		$geaendert += in_array( $st['zustand'], array( 'aktuell', 'entwurf_bereit' ), true ) ? 0 : 1;
		$pfad       = bsi_import_pfad( $seite );
		echo '<tr><th class="check-column"><input class="bsi-wahl" type="checkbox" name="bsi_seiten[]" value="' . esc_attr( $page_id ) . '" aria-label="' . esc_attr( $seite['title'] ) . '"></th>';
		echo '<td><strong>' . esc_html( $seite['title'] ) . '</strong></td><td><code>/' . esc_html( bsi_projekt( 'startseite' ) === $page_id ? '' : $pfad ) . '</code></td><td>' . bsi_admin_marke( $st['zustand'] ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bsi_admin_marke escaped.
		if ( $st['post_id'] ) {
			$aktionen = array_filter( array( bsi_admin_bearbeiten_link( $st['post_id'], __( 'Bearbeiten', 'bebuilder-seiten-import' ), $seite['title'] ), bsi_admin_vorschau_link( $st['post_id'], $seite['title'] ) ) );
			if ( $st['hat_vorher'] && bsi_import_beschreibbar( $st['post_id'] ) ) {
				$aktionen[] = '<button class="button-link" name="bsi_aktion" value="' . esc_attr( 'zuruecksetzen:' . $st['post_id'] ) . '">' . esc_html__( 'Zurücksetzen', 'bebuilder-seiten-import' ) . bsi_admin_sr( ' ' . $seite['title'] ) . '</button>';
			}
			if ( bsi_projekt( 'startseite' ) === $page_id && (int) get_option( 'page_on_front' ) !== $st['post_id'] ) {
				$aktionen[] = '<button class="button-link" name="bsi_aktion" value="' . esc_attr( 'startseite:' . $page_id ) . '">' . esc_html__( 'Als Startseite festlegen', 'bebuilder-seiten-import' ) . '</button>';
			}
			if ( bsi_projekt( 'seite_404' ) === $page_id && (string) bsi_import_option_404() !== (string) $st['post_id'] ) {
				$aktionen[] = '<button class="button-link" name="bsi_aktion" value="' . esc_attr( 'seite404:' . $page_id ) . '">' . esc_html__( 'Als 404-Seite in BeTheme setzen', 'bebuilder-seiten-import' ) . '</button>';
			}
			echo implode( ' · ', $aktionen ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
	$geaendert += (int) bsi_admin_beitraege();

	echo '<fieldset style="margin:1em 0"><legend class="screen-reader-text">' . esc_html__( 'Optionen', 'bebuilder-seiten-import' ) . '</legend>';
	bsi_admin_optionen( array( 'globale' => $offen > 0 ) );
	echo '</fieldset><div class="bsi-knopfreihe">';
	echo '<button class="button" name="bsi_aktion" value="plan_alle">' . esc_html__( 'Alle Seiten und Beiträge mit diesen Optionen …', 'bebuilder-seiten-import' ) . '</button>';
	echo '<button class="button" name="bsi_aktion" value="plan_geaendert"' . disabled( 0, $geaendert, false ) . '>' . esc_html( sprintf( /* translators: %d: Anzahl */ __( 'Nur Geänderte importieren (%d) …', 'bebuilder-seiten-import' ), $geaendert ) ) . '</button>';
	echo '<button class="button" name="bsi_aktion" value="plan_auswahl">' . esc_html__( 'Auswahl importieren …', 'bebuilder-seiten-import' ) . '</button>';
	echo '</div><p class="description">' . esc_html__( '„…“: Es folgt zuerst ein Trockenlauf; geschrieben wird erst nach „Ausführen“.', 'bebuilder-seiten-import' ) . '</p></form>';

	// Protokoll.
	$protokoll = get_option( 'bsi_protokoll', array() );
	if ( is_array( $protokoll ) && $protokoll ) {
		echo '<details style="margin-top:2em"><summary><strong>' . esc_html__( 'Protokoll (letzte 20 Läufe)', 'bebuilder-seiten-import' ) . '</strong></summary>';
		bsi_admin_tabelle_auf( __( 'Protokoll', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><th>Zeit</th><th>Nutzer</th><th>Aktion</th><th>OK</th><th>Version</th><th>BeTheme</th></tr></thead><tbody>';
		foreach ( array_reverse( $protokoll ) as $p ) {
			echo '<tr><td>' . esc_html( $p['zeit'] ) . '</td><td>' . esc_html( $p['nutzer'] ) . '</td><td>' . esc_html( $p['aktion'] ) . '</td><td>' . (int) $p['ok'] . '/' . (int) $p['gesamt'] . '</td><td>' . esc_html( $p['version'] ) . '</td><td>' . esc_html( $p['betheme'] ) . '</td></tr>';
		}
		echo '</tbody></table></div></details>';
	}
	echo '</details></div>';
}

/**
 * Abschnitt „Einstellungen“: Trockenlauf (Ist/Soll) und Knöpfe; nur, wenn das Projekt
 * den Schlüssel „einstellungen“ setzt. Steht innerhalb des Formulars der Seite.
 */
function bsi_admin_einstellungen() {
	$plan = bsi_einst_plan();
	if ( ! $plan ) {
		return;
	}
	$texte   = array(
		'gleich'    => array( __( 'gesetzt', 'bebuilder-seiten-import' ), 'success' ),
		'aendern'   => array( __( 'wird geändert', 'bebuilder-seiten-import' ), 'info' ),
		'neu'       => array( __( 'neuer Schlüssel', 'bebuilder-seiten-import' ), 'warning' ),
		'abgelehnt' => array( __( 'abgelehnt', 'bebuilder-seiten-import' ), 'error' ),
	);
	$offen   = 0;
	$bereich = array(
		'wordpress' => 'WordPress',
		'betheme'   => 'BeTheme',
	);
	echo '<h2>' . esc_html__( 'Einstellungen', 'bebuilder-seiten-import' ) . '</h2>';
	echo '<p>' . esc_html__( 'Grundeinstellungen aus der Projektkonfiguration. Die Tabelle ist der Trockenlauf; geschrieben wird erst mit „Einstellungen übernehmen“. Der Stand davor wird gesichert.', 'bebuilder-seiten-import' ) . '</p>';
	bsi_admin_tabelle_auf( __( 'Einstellungen', 'bebuilder-seiten-import' ) );
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Bereich', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Schlüssel', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Ist', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Soll', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Zustand', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
	foreach ( $plan as $z ) {
		$offen += in_array( $z['zustand'], array( 'aendern', 'neu' ), true ) ? 1 : 0;
		$t      = $texte[ $z['zustand'] ];
		echo '<tr><td>' . esc_html( $bereich[ $z['bereich'] ] ) . '</td><td><code>' . esc_html( $z['schluessel'] ) . '</code></td><td>' . esc_html( bsi_einst_anzeige( $z['ist'] ) ) . '</td><td>' . esc_html( bsi_einst_anzeige( $z['soll'] ) ) . '</td><td><span class="bsi-marke bsi-marke--' . esc_attr( $t[1] ) . '">' . esc_html( $t[0] ) . '</span>' . ( '' !== $z['grund'] ? ' <span class="description">' . esc_html( $z['grund'] ) . '</span>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div><div class="bsi-knopfreihe">';
	echo '<button class="button" name="bsi_aktion" value="einstellungen"' . disabled( 0, $offen, false ) . bsi_admin_rueckfrage( __( 'Die markierten Einstellungen werden sofort für die ganze Website geändert. Fortfahren?', 'bebuilder-seiten-import' ) ) . '>' . esc_html( sprintf( /* translators: %d: Anzahl */ __( 'Einstellungen übernehmen (%d)', 'bebuilder-seiten-import' ), $offen ) ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	if ( is_array( get_option( 'bsi_einstellungen_vorher' ) ) ) {
		echo '<button class="button-link" name="bsi_aktion" value="einstellungen_zurueck"' . bsi_admin_rueckfrage( __( 'Einstellungen auf den Stand vor dem letzten Übernehmen zurücksetzen?', 'bebuilder-seiten-import' ) ) . '>' . esc_html__( 'Einstellungen zurücksetzen', 'bebuilder-seiten-import' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
	}
	echo '</div>';
}

/**
 * Liest die gesetzte 404-Seite aus den BeTheme-Optionen.
 *
 * @return string
 */
function bsi_import_option_404() {
	return function_exists( 'mfn_opts_get' ) ? (string) mfn_opts_get( 'error404-page' ) : '';
}

/**
 * Gibt Plan, Ergebnis oder Meldung aus.
 *
 * @param array  $bericht Bericht aus dem Transient.
 * @param string $ziel    Formularziel (bereits escaped).
 */
function bsi_admin_bericht( $bericht, $ziel ) {
	if ( 'meldung' === $bericht['art'] ) {
		echo '<div class="notice ' . ( $bericht['ok'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $bericht['text'] ) . '</p></div>';
		return;
	}
	if ( 'plan' === $bericht['art'] ) {
		$schreiben = array_filter(
			$bericht['plan'],
			function ( $z ) {
				return in_array( $z['aktion'], array( 'anlegen', 'aktualisieren', 'entwurf' ), true );
			}
		);
		echo '<div class="notice notice-info" style="padding-bottom:1em"><h2>' . esc_html__( 'Trockenlauf – noch nichts geschrieben', 'bebuilder-seiten-import' ) . '</h2>';
		if ( $bericht['geteilte'] ) {
			$namen = array();
			foreach ( $bericht['geteilte'] as $g ) {
				$namen[] = $g['titel'] . ( 'von_hand_geaendert' === $g['zustand'] ? ' ' . __( '(ersetzt eine Handänderung)', 'bebuilder-seiten-import' ) : '' );
			}
			echo '<p><strong>' . esc_html__( 'Geteilte Inhalte werden zuerst aktualisiert:', 'bebuilder-seiten-import' ) . '</strong> ' . esc_html( implode( ', ', $namen ) ) . '</p>';
		}
		if ( ! empty( $bericht['behalten'] ) ) {
			echo '<p><strong>' . esc_html__( 'Bleiben unverändert (von Hand geändert, nur mit „Überschreiben“):', 'bebuilder-seiten-import' ) . '</strong> ' . esc_html( implode( ', ', $bericht['behalten'] ) ) . '</p>';
		}
		bsi_admin_tabelle_auf( __( 'Trockenlauf', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><th>#</th><th>' . esc_html__( 'Seite', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Pfad', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Aktion', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Grund', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( $bericht['plan'] as $nr => $z ) {
			echo '<tr><td>' . ( (int) $nr + 1 ) . '</td><td>' . esc_html( $z['titel'] ) . '</td><td><code>' . esc_html( $z['pfad'] ) . '</code></td><td>' . bsi_admin_marke( $z['aktion'] ) . '</td><td>' . esc_html( $z['grund'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bsi_admin_marke escaped.
		}
		echo '</tbody></table></div>';
		echo '<form method="post" action="' . $ziel . '" style="margin-top:1em">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped vom Aufrufer.
		wp_nonce_field( 'bsi_import' );
		echo '<input type="hidden" name="action" value="bsi_import"><input type="hidden" name="bsi_ids" value="' . esc_attr( implode( ',', $bericht['ids'] ) ) . '"><input type="hidden" name="bsi_bids" value="' . esc_attr( implode( ',', isset( $bericht['bids'] ) ? $bericht['bids'] : array() ) ) . '">';
		bsi_admin_optionen( $bericht['optionen'], true );
		if ( ! bsi_import_gab_import() ) {
			echo '<label style="display:block;margin:.5em 0"><input type="checkbox" name="bsi_backup" value="1" required> ' . esc_html__( 'Backup ist erstellt (Pflicht vor dem ersten Import)', 'bebuilder-seiten-import' ) . '</label>';
		}
		$knopf = $schreiben
			? sprintf( /* translators: %d: Anzahl */ __( 'Ausführen: %d Eintrag/Einträge schreiben (veröffentlichte Inhalte nur als Änderungsentwurf)', 'bebuilder-seiten-import' ), count( $schreiben ) )
			: __( 'Ausführen: nur geteilte Inhalte schreiben', 'bebuilder-seiten-import' );
		if ( ! bsi_dg_aktuell() ) {
			echo '<p class="description">' . esc_html__( 'Ausführen ist nur in einem offenen Durchgang möglich (oben starten).', 'bebuilder-seiten-import' ) . '</p>';
		}
		echo '<button class="button button-primary" name="bsi_aktion" value="ausfuehren"' . disabled( ( ! $schreiben && ! $bericht['geteilte'] ) || ! bsi_dg_aktuell(), true, false ) . '>' . esc_html( $knopf ) . '</button> <a class="button-link" href="' . esc_url( admin_url( 'tools.php?page=bsi-seiten-import' ) ) . '">' . esc_html__( 'Abbrechen', 'bebuilder-seiten-import' ) . '</a></form></div>';
		return;
	}
	$e        = $bericht['ergebnis'];
	$aktionen = array_unique( wp_list_pluck( $e['seiten'], 'aktion' ) );
	$was      = array( 'veroeffentlichen' ) === array_values( $aktionen ) ? __( 'Veröffentlichen', 'bebuilder-seiten-import' ) : ( array( 'zurueck' ) === array_values( $aktionen ) ? __( 'Rückgängig', 'bebuilder-seiten-import' ) : __( 'Import', 'bebuilder-seiten-import' ) );
	/* translators: %s: Import, Veröffentlichen oder Rückgängig */
	echo '<div class="notice ' . ( $e['ok'] ? 'notice-success' : 'notice-warning' ) . '" style="padding-bottom:1em"><h2>' . esc_html( sprintf( $e['ok'] ? __( '%s abgeschlossen', 'bebuilder-seiten-import' ) : __( '%s mit Hinweisen abgeschlossen', 'bebuilder-seiten-import' ), $was ) ) . '</h2>';
	if ( ! empty( $e['geteilte'] ) ) {
		echo '<h3>' . esc_html__( 'Geteilte Inhalte', 'bebuilder-seiten-import' ) . '</h3><ul>';
		foreach ( $e['geteilte'] as $g ) {
			echo '<li>' . ( $g['ok'] ? '✓ ' : '✗ ' ) . esc_html( $g['typ'] . ' ' . $g['kennung'] . ': ' . implode( ' ', array_merge( $g['meldungen'], $g['hinweise'] ) ) ) . '</li>';
		}
		echo '</ul>';
	}
	if ( ! empty( $e['seiten'] ) ) {
		$daten     = bsi_gen_daten();
		$vergangen = array(
			'anlegen'          => __( 'angelegt', 'bebuilder-seiten-import' ),
			'aktualisieren'    => __( 'aktualisiert', 'bebuilder-seiten-import' ),
			'unveraendert'     => __( 'unverändert', 'bebuilder-seiten-import' ),
			'gesperrt'         => __( 'übersprungen (gesperrt)', 'bebuilder-seiten-import' ),
			'fehler'           => __( 'Fehler', 'bebuilder-seiten-import' ),
			'entwurf'          => __( 'Änderungsentwurf geschrieben', 'bebuilder-seiten-import' ),
			'veroeffentlichen' => __( 'veröffentlicht', 'bebuilder-seiten-import' ),
			'zurueck'          => __( 'zurückgesetzt', 'bebuilder-seiten-import' ),
		);
		bsi_admin_tabelle_auf( __( 'Ergebnis', 'bebuilder-seiten-import' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Seite', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Ergebnis', 'bebuilder-seiten-import' ) . '</th><th>' . esc_html__( 'Meldungen', 'bebuilder-seiten-import' ) . '</th></tr></thead><tbody>';
		foreach ( $e['seiten'] as $s ) {
			$titel = isset( $s['titel'] ) && $s['titel'] !== $s['page_id'] ? $s['titel'] : ( isset( $daten['seiten'][ $s['page_id'] ]['title'] ) && ( ! isset( $s['art'] ) || 'seite' === $s['art'] ) ? $daten['seiten'][ $s['page_id'] ]['title'] : $s['page_id'] );
			$links = ! empty( $s['post_id'] ) ? ' ' . bsi_admin_vorschau_link( $s['post_id'], $titel ) : '';
			$text  = isset( $vergangen[ $s['aktion'] ] ) ? $vergangen[ $s['aktion'] ] : $s['aktion'];
			$fehlt = 'veroeffentlichen' === $s['aktion'] ? __( 'nicht veröffentlicht', 'bebuilder-seiten-import' ) : ( 'zurueck' === $s['aktion'] ? __( 'nicht zurückgesetzt', 'bebuilder-seiten-import' ) : __( 'nicht importiert', 'bebuilder-seiten-import' ) );
			echo '<tr><td>' . esc_html( $titel ) . $links . '</td><td>' . ( ! empty( $s['ok'] ) ? '✓ ' : '✗ ' ) . esc_html( ! empty( $s['ok'] ) || 'gesperrt' === $s['aktion'] ? $text : $fehlt ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $links escaped.
			$alle = array_merge( $s['meldungen'], $s['hinweise'] );
			echo $alle ? '<details><summary>' . esc_html( $alle[0] ) . '</summary><ul>' : '';
			foreach ( array_slice( $alle, 1 ) as $m ) {
				echo '<li>' . esc_html( $m ) . '</li>';
			}
			echo $alle ? '</ul></details>' : '';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	echo '</div>';
}
