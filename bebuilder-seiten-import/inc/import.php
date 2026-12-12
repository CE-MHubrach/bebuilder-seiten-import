<?php
/**
 * Import: legt Seiten aus den gebündelten Seiten-JSON als Entwurf an
 * und speichert das vom Generator erzeugte BeBuilder-Array wie BeTheme selbst.
 *
 * Global Sections (z. B. CTA-Band) legt der Import als veröffentlichtes
 * BeTheme-Template (Typ section) an und bindet sie per mfn_global_section_id ein.
 *
 * Werkzeuge → Seiten-Import (inc/admin.php). Nur für Administratoren
 * (manage_options), mit Nonce; vor dem ersten Import Bestätigung des Backups.
 * Schreibt nur Entwürfe; veröffentlichte Seiten nur mit Projektschlüssel
 * seitenstatus = publish (bsi_import_zielstatus). Ab 1.9.0 gehen bestehende (wp_id)
 * und veröffentlichte Seiten mit „aufbau“ an inc/aenderung.php (Änderungsentwurf). Ablauf: erst ein
 * Durchlauf ohne Schreiben (Generatorfehler, Entwurf,
 * Elternseite, BeBuilder-Änderung), erst danach werden Global Sections,
 * Formulare und die Seite geschrieben. Bestehende Global Sections und
 * Formulare wirken auf alle Seiten; sie werden nur mit der eigenen Option
 * „Global Sections und Formulare aktualisieren“ geändert.
 * Idempotent über das Post-Meta <meta_praefix>_page_id; unveränderte Daten werden nicht
 * neu geschrieben. Wurde die Seite seit dem letzten Import im BeBuilder
 * geändert, bricht der Import ab, außer „Überschreiben“ ist gesetzt
 * (der vorherige Stand bleibt in <meta_praefix>_import_vorher).
 *
 * Speicherweg nach BeTheme 29.0.8 (Belege zeilengleich mit 29.0.7): builder-storage lesen und gleich
 * kodieren, mfn-page-items, mfn-builder-preview (Vorschau) und mfn-page-items-seo
 * schreiben, mfn-page-object löschen, Mfn_Helper::preparePostUpdate aufrufen
 * (functions/builder/class-mfn-builder-admin.php 3309–3367; visual-builder/visual-builder.php 395–416).
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Liefert die installierte BeTheme-Version (Eltern-Theme) oder ''.
 *
 * @return string
 */
function bsi_import_betheme_version() {
	$theme = wp_get_theme( get_template() );
	return $theme->exists() ? (string) $theme->get( 'Version' ) : '';
}

/**
 * Prüft, ob die benötigten BeTheme-Klassen vorhanden sind.
 *
 * @return bool
 */
function bsi_import_betheme_bereit() {
	return class_exists( 'Mfn_Builder_Helper' ) && class_exists( 'Mfn_Helper' ) && function_exists( 'mfn_opts_get' );
}

/**
 * Prüft, ob mit dieser BeTheme-Installation geschrieben werden darf.
 *
 * @param array $optionen Optionen (version_ok: abweichende Version bewusst verwenden).
 * @return string Leer, wenn zulässig; sonst Grund.
 */
function bsi_import_betheme_fehler( $optionen ) {
	if ( ! bsi_import_betheme_bereit() ) {
		return 'BeTheme ist nicht aktiv (Mfn_Builder_Helper, Mfn_Helper oder mfn_opts_get fehlen).';
	}
	$version = bsi_import_betheme_version();
	if ( BSI_BETHEME_GETESTET !== $version && empty( $optionen['version_ok'] ) ) {
		return 'BeTheme ' . $version . ' ist nicht die getestete Version ' . BSI_BETHEME_GETESTET . '. Schreiben nur in einem Durchgang, dessen Start die Version bestätigt (danach Regressionslauf).';
	}
	return '';
}

/**
 * Sperrt schreibende Aktionen gegen parallele Läufe (z. B. Doppelklick).
 * WordPress-eigene Sperre (WP_Upgrader::create_lock, Option „bsi_import.lock“),
 * verfällt nach zehn Minuten.
 *
 * @return bool true, wenn die Sperre gesetzt wurde.
 */
function bsi_import_sperren() {
	if ( ! class_exists( 'WP_Upgrader' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}
	return WP_Upgrader::create_lock( 'bsi_import', 10 * MINUTE_IN_SECONDS );
}

/**
 * Hebt die Sperre auf.
 */
function bsi_import_entsperren() {
	WP_Upgrader::release_lock( 'bsi_import' );
}

/**
 * Liest die BeTheme-Option builder-storage ('' = serialisiert, 'encode' = base64).
 *
 * @return string
 */
function bsi_import_speicherart() {
	return function_exists( 'mfn_opts_get' ) ? (string) mfn_opts_get( 'builder-storage' ) : '';
}

/**
 * Sucht die zu einer page_id importierte Seite (ohne Papierkorb).
 *
 * @param string $page_id Kennung aus dem Seiten-JSON.
 * @return int Post-ID oder 0.
 */
function bsi_import_finde_seite( $page_id ) {
	return bsi_import_finde( 'page', bsi_meta( 'page_id' ), $page_id );
}

/**
 * Post-ID einer Elternseite: vom Import angelegt oder Bestandsseite mit „wp_id“ in den Daten.
 *
 * @param string $page_id Kennung der Elternseite.
 * @param array  $daten   Importdaten.
 * @return int Post-ID oder 0.
 */
function bsi_import_eltern_id( $page_id, $daten ) {
	$id = bsi_import_finde_seite( $page_id );
	if ( ! $id && ! empty( $daten['seiten'][ $page_id ]['wp_id'] ) && 'page' === get_post_type( (int) $daten['seiten'][ $page_id ]['wp_id'] ) ) {
		$id = (int) $daten['seiten'][ $page_id ]['wp_id'];
	}
	return (int) $id;
}

/**
 * Seitenstatus beim Import: Das Projekt meldet über bsi_projekt( 'seitenstatus' )
 * „publish“, solange die Website im Wartungsmodus ist; sonst gilt „draft“.
 *
 * @return string publish oder draft.
 */
function bsi_import_zielstatus() {
	return 'publish' === bsi_projekt( 'seitenstatus', 'draft' ) ? 'publish' : 'draft';
}

/**
 * Darf der Import diese Seite beschreiben? Entwürfe immer; veröffentlichte Seiten nur,
 * wenn das Projekt veröffentlicht importiert und die Seite vom Import angelegt wurde.
 * Handänderungen im BeBuilder schützt weiterhin der Items-Hash.
 *
 * @param int $post_id Post-ID.
 * @return bool
 */
function bsi_import_beschreibbar( $post_id ) {
	$status = get_post_status( $post_id );
	if ( 'draft' === $status ) {
		return true;
	}
	return 'publish' === $status && 'publish' === bsi_import_zielstatus() && '' !== (string) get_post_meta( $post_id, bsi_meta( 'page_id' ), true );
}

/**
 * Setzt Startseite und 404-Seite des Projekts, sobald die Seiten importiert sind
 * und die Einstellung noch nicht stimmt.
 *
 * @param string $page_id Kennung der gerade importierten Seite.
 * @param int    $post_id Post-ID.
 * @param array  $erg     Ergebnis, per Referenz (Hinweise).
 */
function bsi_import_sonderseiten( $page_id, $post_id, &$erg ) {
	if ( 'publish' !== get_post_status( $post_id ) ) {
		// Ab 2.0.0: nie eine Website-Einstellung auf einen Entwurf setzen; das geschieht beim Veröffentlichen.
		if ( in_array( $page_id, array( bsi_projekt( 'startseite' ), bsi_projekt( 'seite_404' ) ), true ) ) {
			$erg['hinweise'][] = 'Start- bzw. 404-Seite wird beim Veröffentlichen festgelegt.';
		}
		return;
	}
	if ( bsi_projekt( 'startseite' ) === $page_id && ( 'page' !== get_option( 'show_on_front' ) || (int) get_option( 'page_on_front' ) !== (int) $post_id ) ) {
		if ( '' === bsi_import_startseite_setzen( $page_id ) ) {
			$erg['hinweise'][] = 'Als Startseite festgelegt (Einstellungen → Lesen).';
		}
	}
	if ( bsi_projekt( 'seite_404' ) === $page_id && (string) bsi_import_option_404_wert() !== (string) $post_id ) {
		$fehler            = bsi_import_404_setzen( $page_id );
		$erg['hinweise'][] = '' === $fehler ? 'Als 404-Seite in BeTheme festgelegt.' : $fehler;
	}
}

/**
 * Aktuell in BeTheme gesetzte 404-Seite.
 *
 * @return string
 */
function bsi_import_option_404_wert() {
	$optionen = get_option( 'betheme' );
	return is_array( $optionen ) && isset( $optionen['error404-page'] ) ? (string) $optionen['error404-page'] : '';
}

/**
 * Sucht einen vom Import angelegten Beitrag über ein Kennungs-Meta (ohne Papierkorb).
 *
 * @param string $post_type Beitragstyp.
 * @param string $schluessel Meta-Schlüssel.
 * @param string $wert       Kennung.
 * @return int Post-ID oder 0.
 */
function bsi_import_finde( $post_type, $schluessel, $wert ) {
	$ids = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => $schluessel, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmaliger Admin-Aufruf.
			'meta_value'     => $wert, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmaliger Admin-Aufruf.
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Prüft, ob schon eine Seite über den Import angelegt wurde (Backup-Bestätigung nur vor dem ersten Import Pflicht).
 *
 * @return bool
 */
function bsi_import_gab_import() {
	// Ab 1.9.0 zählen auch Änderungsentwürfe, veröffentlichte Änderungen und importierte Beiträge.
	foreach ( array( 'page_id', 'stand', 'entwurf_von', 'beitrag_id' ) as $schluessel ) {
		$ids = get_posts(
			array(
				'post_type'      => 'page_id' === $schluessel ? 'page' : 'any',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => bsi_meta( $schluessel ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmaliger Admin-Aufruf.
			)
		);
		if ( $ids ) {
			return true;
		}
	}
	return false;
}

/**
 * Prüfsumme des gespeicherten BeBuilder-Werts (Erkennung manueller Änderungen).
 *
 * @param int $post_id Post-ID.
 * @return string
 */
function bsi_import_items_hash( $post_id ) {
	return md5( maybe_serialize( get_post_meta( $post_id, 'mfn-page-items', true ) ) );
}

/**
 * Dekodiert einen gespeicherten BeBuilder-Wert wie Mfn_Builder_Helper::filter_builder_get.
 *
 * @param mixed $wert Meta-Wert.
 * @return array|false
 */
function bsi_import_dekodiere( $wert ) {
	if ( is_array( $wert ) ) {
		return $wert;
	}
	if ( ! is_string( $wert ) || '' === $wert ) {
		return false;
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- BeTheme-Speicherformat "encode".
	$roh = base64_decode( $wert, true );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- ohne Klassen, wie BeTheme (visual-builder-class.php 962).
	return false === $roh ? false : unserialize( $roh, array( 'allowed_classes' => false ) );
}

/**
 * Speichert ein BeBuilder-Array an einem Beitrag wie BeTheme und liest es zurück.
 *
 * @param int   $post_id Post-ID.
 * @param array $gen     Generator-Bericht (items, flat, seo).
 * @param array $erg     Ergebnis (hinweise), per Referenz.
 * @return bool true, wenn der gespeicherte Wert dem erzeugten entspricht.
 */
function bsi_import_schreibe( $post_id, $gen, &$erg ) {
	if ( 'encode' === bsi_import_speicherart() ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- BeTheme-Speicherformat "encode".
		$wert = base64_encode( serialize( $gen['items'] ) );
	} else {
		$wert = wp_slash( $gen['items'] );
	}
	$vorher = get_post_meta( $post_id, 'mfn-page-items', true );
	if ( $vorher ) {
		update_post_meta( $post_id, bsi_meta( 'import_vorher' ), wp_slash( $vorher ) );
	}
	update_post_meta( $post_id, 'mfn-page-items', $wert );
	// Die Vorschau (?preview=true) liest mfn-builder-preview statt mfn-page-items (class-mfn-builder-front.php 291–299).
	update_post_meta( $post_id, 'mfn-builder-preview', $wert );
	update_post_meta( $post_id, 'mfn-page-items-seo', wp_slash( $gen['seo'] ) );
	delete_post_meta( $post_id, 'mfn-page-object' );
	try {
		Mfn_Helper::preparePostUpdate( $gen['flat'], $post_id );
		Mfn_Helper::preparePostUpdate( $gen['flat'], $post_id, 'mfn-builder-preview-local-style' );
	} catch ( Throwable $e ) {
		$erg['hinweise'][] = 'Mfn_Helper::preparePostUpdate meldet: ' . $e->getMessage() . ' (Beitrag einmal im BeBuilder speichern).';
	}
	if ( bsi_import_dekodiere( get_post_meta( $post_id, 'mfn-page-items', true ) ) !== $gen['items'] ) {
		return false;
	}
	update_post_meta( $post_id, bsi_meta( 'import_items_hash' ), bsi_import_items_hash( $post_id ) );
	return true;
}

/**
 * Entscheidet, ob ein bestehender geteilter Inhalt (wirkt auf alle Seiten) unverändert bleibt.
 *
 * @param bool   $hand     Seit dem letzten Import von Hand geändert.
 * @param array  $optionen globale (geteilte Inhalte aktualisieren), ueberschreiben (Handänderungen ersetzen).
 * @param string $wo       Ort der Handänderung für die Meldung.
 * @return string Leer, wenn geschrieben werden darf; sonst Grund.
 */
function bsi_import_geteilt_behalten( $hand, $optionen, $wo ) {
	if ( empty( $optionen['globale'] ) ) {
		return 'geteilte Inhalte werden nur mit der Option „Geteilte Inhalte aktualisieren“ geändert.';
	}
	if ( $hand && empty( $optionen['ueberschreiben'] ) ) {
		return "{$wo} von Hand geändert; ersetzen nur mit „Überschreiben“.";
	}
	return '';
}

/**
 * Legt eine Global Section als BeTheme-Template (Typ section) an oder aktualisiert sie.
 * Templates müssen veröffentlicht sein, sonst blendet BeTheme sie aus
 * (class-mfn-builder-front.php 467); sie sind keine Seiten.
 *
 * @param string $tid      Template-ID der Spezifikation.
 * @param array  $daten    Importdaten.
 * @param array  $optionen Optionen (globale: bestehende Global Sections aktualisieren).
 * @param array  $erg      Ergebnis, per Referenz.
 * @return int Post-ID oder 0.
 */
function bsi_import_global( $tid, $daten, $optionen, &$erg ) {
	if ( empty( $daten['globale'][ $tid ] ) ) {
		$erg['meldungen'][] = "Global Section {$tid}: keine Daten in pages/global/.";
		return 0;
	}
	$global  = $daten['globale'][ $tid ];
	$spec    = $daten['specs'][ $tid ];
	$hash    = bsi_import_hash_global( $tid, $daten );
	$post_id = bsi_import_finde( 'template', bsi_meta( 'global_id' ), $tid );
	if ( $post_id ) {
		$geaendert = bsi_import_items_hash( $post_id ) !== get_post_meta( $post_id, bsi_meta( 'import_items_hash' ), true );
		if ( ! $geaendert && get_post_meta( $post_id, bsi_meta( 'import_hash' ), true ) === $hash ) {
			return $post_id;
		}
		$grund = bsi_import_geteilt_behalten( $geaendert, $optionen, 'im BeBuilder' );
		if ( '' !== $grund ) {
			$erg['hinweise'][] = "Global Section {$tid} weicht von den Daten ab und bleibt unverändert: {$grund}";
			return $post_id;
		}
	}
	$gen             = bsi_gen_global( $global, $daten['specs'] );
	$erg['hinweise'] = array_merge( $erg['hinweise'], $gen['hinweise'] );
	if ( $gen['fehler'] ) {
		$erg['meldungen'] = array_merge( $erg['meldungen'], $gen['fehler'] );
		return 0;
	}
	if ( ! $post_id ) {
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'template',
				'post_status'  => 'publish',
				'post_title'   => sanitize_text_field( $spec['template_name'] ),
				'post_content' => '',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			$erg['meldungen'][] = "Global Section {$tid} konnte nicht angelegt werden: " . $post_id->get_error_message();
			return 0;
		}
		update_post_meta( $post_id, 'mfn_template_type', 'section' );
		update_post_meta( $post_id, bsi_meta( 'global_id' ), $tid );
	}
	if ( ! bsi_import_schreibe( $post_id, $gen, $erg ) ) {
		$erg['meldungen'][] = "Global Section {$tid}: Rücklesen fehlgeschlagen.";
		return 0;
	}
	update_post_meta( $post_id, bsi_meta( 'import_hash' ), $hash );
	$erg['hinweise'][] = "Global Section {$tid} geschrieben (Template #{$post_id}).";
	return $post_id;
}

/**
 * Prüft, ob ein Plugin den CF7-Tag „honeypot“ registriert (z. B. CF7 Apps).
 * CF7 6.2.6: WPCF7_FormTagsManager::tag_type_exists().
 *
 * @return bool
 */
function bsi_import_honeypot_verfuegbar() {
	return class_exists( 'WPCF7_FormTagsManager' ) && WPCF7_FormTagsManager::get_instance()->tag_type_exists( 'honeypot' );
}

/**
 * Fehlermeldung, wenn das Formular den Platzhalter {{honeypot}} enthält, aber kein
 * Plugin den CF7-Tag „honeypot“ registriert. Ohne Platzhalter oder mit Tag: ''.
 * Das Formular würde sonst ohne den vorgesehenen Spamschutz angelegt.
 *
 * @param string $kennung Formular-Kennung.
 * @param array  $daten   Importdaten.
 * @return string
 */
function bsi_import_honeypot_fehler( $kennung, $daten ) {
	$form = isset( $daten['formulare'][ $kennung ]['form'] ) ? (string) $daten['formulare'][ $kennung ]['form'] : '';
	if ( false === strpos( $form, '{{honeypot}}' ) || bsi_import_honeypot_verfuegbar() ) {
		return '';
	}
	return "Formular {$kennung}: Platzhalter {{honeypot}} vorhanden, aber kein Plugin mit dem Contact-Form-7-Tag „honeypot“ aktiv (z. B. CF7 Apps). Plugin aktivieren und erneut prüfen.";
}

/**
 * Legt ein Contact-Form-7-Formular aus formulare/<id>.json an oder aktualisiert es
 * und liefert den Shortcode. Weg wie CF7 selbst: wpcf7_save_contact_form(),
 * WPCF7_ContactForm::shortcode() (contact-form-7 6.2.6, includes/contact-form-functions.php 297 ff.,
 * includes/contact-form.php 1261 ff. und 1350 ff.).
 *
 * @param string $kennung  Formular-Kennung.
 * @param array  $daten    Importdaten.
 * @param array  $optionen Optionen (ueberschreiben).
 * @param array  $erg      Ergebnis, per Referenz.
 * @return string Shortcode oder ''.
 */
function bsi_import_formular( $kennung, $daten, $optionen, &$erg ) {
	if ( ! function_exists( 'wpcf7_save_contact_form' ) || ! function_exists( 'wpcf7_contact_form' ) || ! class_exists( 'WPCF7_ContactFormTemplate' ) ) {
		$erg['meldungen'][] = 'Contact Form 7 ist nicht aktiv.';
		return '';
	}
	if ( empty( $daten['formulare'][ $kennung ] ) ) {
		$erg['meldungen'][] = "Formular {$kennung}: keine Daten in formulare/.";
		return '';
	}
	$honig_fehler = bsi_import_honeypot_fehler( $kennung, $daten );
	if ( '' !== $honig_fehler ) {
		$erg['meldungen'][] = $honig_fehler;
		return '';
	}
	$f       = bsi_import_formulardaten( $kennung, $daten );
	$honig   = false !== strpos( (string) $daten['formulare'][ $kennung ]['form'], '{{honeypot}}' );
	$hash    = bsi_import_hash_formular( $kennung, $daten );
	$post_id = bsi_import_finde( 'wpcf7_contact_form', bsi_meta( 'formular_id' ), $kennung );
	if ( $post_id ) {
		$geaendert = bsi_import_formular_hand_geaendert( $post_id );
		$formular  = wpcf7_contact_form( $post_id );
		if ( $formular && ( get_post_meta( $post_id, bsi_meta( 'import_hash' ), true ) === $hash && ! $geaendert ) ) {
			return $formular->shortcode();
		}
		$grund = bsi_import_geteilt_behalten( $geaendert, $optionen, 'in Contact Form 7 (Formular, Mail oder Meldungen)' );
		if ( $formular && '' !== $grund ) {
			$erg['hinweise'][] = "Formular {$kennung} weicht von den Daten ab und bleibt unverändert: {$grund}";
			return $formular->shortcode();
		}
	}
	$formular = wpcf7_save_contact_form(
		array(
			'id'                  => $post_id ? $post_id : -1,
			'title'               => $f['titel'],
			'locale'              => get_locale(),
			'form'                => $f['form'],
			'mail'                => array_merge( (array) WPCF7_ContactFormTemplate::get_default( 'mail' ), $f['mail'] ),
			'messages'            => array_merge( (array) WPCF7_ContactFormTemplate::get_default( 'messages' ), isset( $f['messages'] ) ? $f['messages'] : array() ),
			'additional_settings' => bsi_import_formular_zusatz( $f ),
		)
	);
	if ( ! $formular || ! $formular->id() ) {
		$erg['meldungen'][] = "Formular {$kennung} konnte nicht gespeichert werden.";
		return '';
	}
	update_post_meta( $formular->id(), bsi_meta( 'formular_id' ), $kennung );
	update_post_meta( $formular->id(), bsi_meta( 'import_hash' ), $hash );
	update_post_meta( $formular->id(), bsi_meta( 'import_form_hash' ), md5( (string) get_post_meta( $formular->id(), '_form', true ) ) );
	update_post_meta( $formular->id(), bsi_meta( 'import_formular_hash' ), bsi_import_formular_stand( $formular->id() ) );
	$verworfen = array_diff( array_keys( isset( $f['zusatz'] ) && is_array( $f['zusatz'] ) ? $f['zusatz'] : array() ), array_keys( bsi_import_formular_zusatz_erlaubt() ) );
	if ( $verworfen ) {
		$erg['hinweise'][] = "Formular {$kennung}: Zusatzeinstellungen nicht übernommen (nicht erlaubt): " . implode( ', ', $verworfen ) . '.';
	}
	$erg['hinweise'][] = "Formular {$kennung} geschrieben (Contact Form 7 #{$formular->id()}); Zustellung im Formular testen; Honeypot " . ( $honig ? 'eingefügt' : 'nicht vorgesehen (kein Platzhalter {{honeypot}})' ) . '.';
	return $formular->shortcode();
}

/**
 * Erlaubte Zusatzeinstellungen von Contact Form 7 (Schlüssel → erlaubte Werte).
 * acceptance_as_validation: Senden-Knopf bleibt aktiv, fehlende Zustimmung wird als
 * Fehler gemeldet; do_not_store: Einsendungen nicht speichern (z. B. Flamingo).
 *
 * @return array<string, string[]>
 */
function bsi_import_formular_zusatz_erlaubt() {
	return array(
		'acceptance_as_validation' => array( 'on', 'off' ),
		'do_not_store'             => array( 'on', 'off' ),
	);
}

/**
 * Zusatzeinstellungen eines Formulars aus dem Schlüssel „zusatz“ (Objekt Schlüssel → Wert)
 * als Text für Contact Form 7. Nur erlaubte Schlüssel und Werte; alles andere entfällt.
 *
 * @param array $f Formulardaten.
 * @return string
 */
function bsi_import_formular_zusatz( $f ) {
	$zeilen = array();
	foreach ( isset( $f['zusatz'] ) && is_array( $f['zusatz'] ) ? $f['zusatz'] : array() as $schluessel => $wert ) {
		$erlaubt = bsi_import_formular_zusatz_erlaubt();
		if ( isset( $erlaubt[ $schluessel ] ) && in_array( (string) $wert, $erlaubt[ $schluessel ], true ) ) {
			$zeilen[] = $schluessel . ': ' . $wert;
		}
	}
	return implode( "\n", $zeilen );
}

/**
 * Prüfsumme der von Hand änderbaren Formulareigenschaften
 * (Contact Form 7 speichert sie als Post-Meta _form, _mail, _mail_2, _messages, _additional_settings).
 *
 * @param int $post_id Formular-ID.
 * @return string
 */
function bsi_import_formular_stand( $post_id ) {
	$teile = array();
	foreach ( array( '_form', '_mail', '_mail_2', '_messages', '_additional_settings' ) as $schluessel ) {
		$teile[ $schluessel ] = get_post_meta( $post_id, $schluessel, true );
	}
	return md5( maybe_serialize( $teile ) );
}

/**
 * Wurde ein importiertes Formular in Contact Form 7 geändert (Formular, Mail, Meldungen, Zusatzeinstellungen)?
 *
 * @param int $post_id Formular-ID.
 * @return bool
 */
function bsi_import_formular_hand_geaendert( $post_id ) {
	$soll = (string) get_post_meta( $post_id, bsi_meta( 'import_formular_hash' ), true );
	if ( '' !== $soll ) {
		return bsi_import_formular_stand( $post_id ) !== $soll;
	}
	// Importe vor 1.2.0 haben nur das Formular-Markup festgehalten.
	return md5( (string) get_post_meta( $post_id, '_form', true ) ) !== get_post_meta( $post_id, bsi_meta( 'import_form_hash' ), true );
}

/**
 * Layout-Konfiguration (Header/Footer-Template) aus dem Projekt oder null.
 *
 * @param string $art header oder footer.
 * @return array{shortcode: string, titel: string, klassen: string}|null
 */
function bsi_import_layout_konfig( $art ) {
	$layout = bsi_projekt( 'layout', array() );
	if ( ! is_array( $layout ) || empty( $layout[ $art ]['shortcode'] ) ) {
		return null;
	}
	return array(
		'shortcode' => (string) $layout[ $art ]['shortcode'],
		'titel'     => isset( $layout[ $art ]['titel'] ) ? (string) $layout[ $art ]['titel'] : ucfirst( $art ),
		'klassen'   => sanitize_html_class( isset( $layout['klassen'] ) ? (string) $layout['klassen'] : bsi_klasse( 'layout' ) ),
	);
}

/**
 * Prüfsumme der Daten einer Global Section.
 *
 * @param string $tid   Template-ID.
 * @param array  $daten Importdaten.
 * @return string
 */
function bsi_import_hash_global( $tid, $daten ) {
	return md5( wp_json_encode( $daten['globale'][ $tid ] ) . $daten['specs'][ $tid ]['spec_version'] . bsi_versionskennung() );
}

/**
 * Formulardaten mit eingesetztem Honeypot. Ohne registrierten Tag entfernt die Funktion den
 * Platzhalter; der Import bricht in diesem Fall vorher ab (bsi_import_honeypot_fehler).
 *
 * @param string $kennung Formular-Kennung.
 * @param array  $daten   Importdaten.
 * @return array
 */
function bsi_import_formulardaten( $kennung, $daten ) {
	$f         = $daten['formulare'][ $kennung ];
	$f['form'] = str_replace( '{{honeypot}}', bsi_import_honeypot_verfuegbar() ? '[honeypot ' . sanitize_key( (string) bsi_projekt( 'honeypot_name', 'website-url' ) ) . ']' : '', $f['form'] );
	return $f;
}

/**
 * Prüfsumme eines Formulars.
 *
 * @param string $kennung Formular-Kennung.
 * @param array  $daten   Importdaten.
 * @return string
 */
function bsi_import_hash_formular( $kennung, $daten ) {
	return md5( wp_json_encode( bsi_import_formulardaten( $kennung, $daten ) ) . bsi_versionskennung() );
}

/**
 * Prüfsumme eines Layout-Templates.
 *
 * @param string $art header oder footer.
 * @return string
 */
function bsi_import_hash_layout( $art ) {
	$layout = bsi_import_layout_konfig( $art );
	return md5( ( $layout ? $layout['shortcode'] . $layout['klassen'] : '' ) . bsi_versionskennung() );
}

/**
 * Legt das BeTheme-Template für Header oder Footer an (ein Abschnitt mit
 * dem Shortcode aus der Projektkonfiguration layout.<art>.shortcode) oder aktualisiert es. Zuordnung zu Seiten
 * über die Seitenoptionen mfn_header_template/mfn_footer_template.
 *
 * @param string $art      header oder footer.
 * @param array  $optionen Optionen (ueberschreiben).
 * @param array  $erg      Ergebnis, per Referenz.
 * @return int Post-ID oder 0.
 */
function bsi_import_layout( $art, $optionen, &$erg ) {
	$layout = bsi_import_layout_konfig( $art );
	if ( ! $layout ) {
		return 0;
	}
	$uid   = bsi_gen_uid_erzeuger();
	$items = array(
		array(
			'uid'                   => $uid(),
			'attr'                  => array(
				'classes'        => $layout['klassen'] . ' ' . $layout['klassen'] . '--' . $art,
				'width_switcher' => 'full',
			),
			'wraps'                 => array(
				array(
					'uid'         => $uid(),
					'size'        => '1/1',
					'tablet_size' => '1/1',
					'mobile_size' => '1/1',
					'attr'        => array( 'classes' => $layout['klassen'] . '__wrap' ),
					'items'       => array(
						bsi_gen_element( 'column', array( 'content' => $layout['shortcode'] ), $uid ),
					),
				),
			),
			'mfn_global_section_id' => '',
		),
	);
	$gen   = bsi_gen_abschluss( array_merge( bsi_gen_bericht(), array( 'items' => $items ) ) );
	$hash  = bsi_import_hash_layout( $art );
	$id    = bsi_import_finde( 'template', bsi_meta( 'layout_id' ), $art );
	if ( $id ) {
		$geaendert = bsi_import_items_hash( $id ) !== get_post_meta( $id, bsi_meta( 'import_items_hash' ), true );
		if ( ! $geaendert && get_post_meta( $id, bsi_meta( 'import_hash' ), true ) === $hash ) {
			return $id;
		}
		$grund = bsi_import_geteilt_behalten( $geaendert, $optionen, 'im BeBuilder' );
		if ( '' !== $grund ) {
			$erg['hinweise'][] = "Template {$art} weicht von den Daten ab und bleibt unverändert: {$grund}";
			return $id;
		}
	} else {
		$id = wp_insert_post(
			array(
				'post_type'    => 'template',
				'post_status'  => 'publish',
				'post_title'   => sanitize_text_field( $layout['titel'] ),
				'post_content' => '',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			$erg['meldungen'][] = "Template {$art} konnte nicht angelegt werden: " . $id->get_error_message();
			return 0;
		}
		update_post_meta( $id, 'mfn_template_type', $art );
		update_post_meta( $id, bsi_meta( 'layout_id' ), $art );
	}
	if ( ! bsi_import_schreibe( $id, $gen, $erg ) ) {
		$erg['meldungen'][] = "Template {$art}: Rücklesen fehlgeschlagen.";
		return 0;
	}
	update_post_meta( $id, bsi_meta( 'import_hash' ), $hash );
	$erg['hinweise'][] = "Template {$art} geschrieben (#{$id}).";
	return $id;
}

/**
 * Setzt Seitenoptionen (BeTheme) und SEO-Felder (Rank Math oder Yoast SEO) einer importierten Seite.
 * BeTheme 29.0.8: mfn_header_template, mfn_footer_template, mfn-post-hide-title,
 * mfn-post-remove-padding (class-mfn-post-type-page.php). SEO: bsi_import_seo_schreiben().
 *
 * @param int   $post_id  Post-ID.
 * @param array $seite    Seiten-JSON.
 * @param array $optionen Optionen.
 * @param array $erg      Ergebnis, per Referenz.
 */
function bsi_import_seitenoptionen( $post_id, $seite, $optionen, &$erg ) {
	foreach ( array( 'header', 'footer' ) as $art ) {
		$id = bsi_import_layout_konfig( $art ) ? bsi_import_layout( $art, $optionen, $erg ) : 0;
		if ( $id ) {
			update_post_meta( $post_id, 'mfn_' . $art . '_template', (string) $id );
		}
	}
	update_post_meta( $post_id, 'mfn-post-hide-title', '1' );
	update_post_meta( $post_id, 'mfn-post-remove-padding', '1' );

	if ( isset( $seite['aufbau'] ) ) {
		// Ab 2.0.0: Seiten mit „aufbau“ schreiben SEO wie der Ablauf „Änderungsentwurf“ (index null = Vorgabe des
		// SEO-Plugins, dazu Open-Graph-Felder). Sonst meldete der Vergleich nach dem Veröffentlichen „seo.index“.
		bsi_aend_seo_schreiben( $post_id, isset( $seite['seo'] ) && is_array( $seite['seo'] ) ? $seite['seo'] : array() );
		return;
	}
	bsi_import_seo_schreiben( $post_id, isset( $seite['seo'] ) && is_array( $seite['seo'] ) ? $seite['seo'] : array() );
}

/**
 * SEO-Plugin, für das der Import die Felder schreibt (Projektschlüssel „seo_plugin“).
 *
 * @return string rank_math (Standard), yoast oder '' bei unbekanntem Wert.
 */
function bsi_import_seo_plugin() {
	$wert = bsi_projekt( 'seo_plugin', 'rank_math' );
	return in_array( $wert, array( 'rank_math', 'yoast' ), true ) ? $wert : '';
}

/**
 * Prüft die SEO-Konfiguration (für Vorprüfung und Trockenlauf).
 *
 * @return array{fehler: string[], hinweise: string[]}
 */
function bsi_import_seo_pruefe() {
	$erg    = array(
		'fehler'   => array(),
		'hinweise' => array(),
	);
	$plugin = bsi_import_seo_plugin();
	if ( '' === $plugin ) {
		$erg['fehler'][] = 'Projektschlüssel seo_plugin: erlaubt sind rank_math und yoast.';
	} elseif ( 'yoast' === $plugin && ! defined( 'WPSEO_VERSION' ) ) {
		$erg['hinweise'][] = 'SEO-Felder für Yoast SEO: Yoast SEO ist nicht aktiv, die Felder werden gespeichert, aber nicht ausgegeben.';
	} elseif ( 'rank_math' === $plugin && ! defined( 'RANK_MATH_VERSION' ) && defined( 'WPSEO_VERSION' ) ) {
		$erg['hinweise'][] = 'SEO-Felder für Rank Math, aktiv ist aber Yoast SEO: Projektschlüssel seo_plugin auf yoast setzen.';
	}
	return $erg;
}

/**
 * Schreibt die SEO-Felder einer importierten Seite.
 * Rank Math 1.0.283: rank_math_title, rank_math_description, rank_math_focus_keyword,
 * rank_math_robots (includes/class-metadata.php, Präfix rank_math_; robots als Liste).
 * Yoast SEO (WPSEO_Meta, Präfix _yoast_wpseo_): title, metadesc, focuskw,
 * meta-robots-noindex ('1' = noindex, '2' = index). Nicht geprüft: ob Yoast seine Indexables
 * nach direkt geschriebenen Meta-Werten sofort aktualisiert; im Pilot an der Yoast-Box prüfen.
 *
 * @param int   $post_id Post-ID.
 * @param array $seo     Schlüssel title, description, keyword, index.
 */
function bsi_import_seo_schreiben( $post_id, $seo ) {
	$yoast  = 'yoast' === bsi_import_seo_plugin();
	$felder = $yoast
		? array(
			'title'       => '_yoast_wpseo_title',
			'description' => '_yoast_wpseo_metadesc',
			'keyword'     => '_yoast_wpseo_focuskw',
		)
		: array(
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
			'keyword'     => 'rank_math_focus_keyword',
		);
	$index  = isset( $seo['index'] ) && true === $seo['index'];
	foreach ( array( 'title', 'description' ) as $k ) {
		if ( ! empty( $seo[ $k ] ) ) {
			update_post_meta( $post_id, $felder[ $k ], sanitize_text_field( $seo[ $k ] ) );
		}
	}
	if ( ! empty( $seo['keyword'] ) ) {
		update_post_meta( $post_id, $felder['keyword'], sanitize_text_field( $seo['keyword'] ) );
	} else {
		delete_post_meta( $post_id, $felder['keyword'] );
	}
	if ( $yoast ) {
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', $index ? '2' : '1' );
	} else {
		update_post_meta( $post_id, 'rank_math_robots', $index ? array( 'index' ) : array( 'noindex' ) );
	}
}

/**
 * Führt den Import einer Seite aus.
 *
 * @param string $page_id   Kennung aus dem Seiten-JSON.
 * @param array  $optionen  Schlüssel ueberschreiben, version_ok (bool).
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_import_ausfuehren( $page_id, $optionen ) {
	$erg   = array(
		'ok'        => false,
		'meldungen' => array(),
		'hinweise'  => array(),
		'post_id'   => 0,
	);
	$daten = bsi_gen_daten();
	if ( ! $daten || ! isset( $daten['seiten'][ $page_id ] ) ) {
		$erg['meldungen'][] = 'Seite nicht in den Importdaten gefunden.';
		return $erg;
	}
	$fehler = bsi_import_betheme_fehler( $optionen );
	if ( '' !== $fehler ) {
		$erg['meldungen'][] = $fehler;
		return $erg;
	}
	$version = bsi_import_betheme_version();
	$seite   = $daten['seiten'][ $page_id ];

	// Ab 1.9.0: bestehende (wp_id) oder veröffentlichte Seiten mit „aufbau“ nur über einen Änderungsentwurf.
	if ( bsi_aend_zustaendig( 'seite', (string) $page_id, $seite ) ) {
		return bsi_aend_entwurf( 'seite', (string) $page_id, $optionen );
	}

	// 1. Durchlauf ohne Schreiben.
	$gen = bsi_import_vorpruefung( $seite, $daten );
	foreach ( $gen['uebersprungen'] as $u ) {
		$erg['hinweise'][] = 'Übersprungen: ' . $u;
	}
	$erg['hinweise'] = array_merge( $erg['hinweise'], $gen['hinweise'] );
	if ( $gen['fehler'] ) {
		$erg['meldungen'] = array_merge( $erg['meldungen'], $gen['fehler'] );
		return $erg;
	}
	if ( ! $gen['items'] ) {
		$erg['meldungen'][] = 'Keine Sektion dieser Seite wird vom Generator bisher unterstützt.';
		return $erg;
	}

	$benutzt    = bsi_import_benutzte_specs( $seite, $daten );
	$daten_hash = bsi_import_daten_hash( $page_id, $daten );

	$neu     = null;
	$post_id = bsi_import_finde_seite( $page_id );
	if ( $post_id ) {
		if ( ! bsi_import_beschreibbar( $post_id ) ) {
			$erg['meldungen'][] = 'Die Seite ist kein Entwurf mehr; der Import ändert nur Entwürfe (veröffentlichte Seiten nur im Wartungsmodus).';
			return $erg;
		}
		$geaendert = bsi_import_items_hash( $post_id ) !== get_post_meta( $post_id, bsi_meta( 'import_items_hash' ), true );
		if ( $geaendert && empty( $optionen['ueberschreiben'] ) ) {
			$erg['meldungen'][] = 'Die Seite wurde seit dem letzten Import im BeBuilder geändert. Abbruch; zum Ersetzen „Überschreiben“ wählen.';
			return $erg;
		}
		// Ab 2.0.0: Adresse eines unveröffentlichten Entwurfs den Daten nachziehen (Slug oder Elternseite geändert).
		$adr = bsi_import_adresse_abgleich( $post_id, $seite, $daten );
		if ( $adr['abweichend'] && '' !== $adr['problem'] ) {
			$erg['meldungen'][] = $adr['problem'];
			return $erg;
		}
		if ( $adr['abweichend'] ) {
			$r = wp_update_post(
				array(
					'ID'          => (int) $post_id,
					'post_name'   => $adr['name'],
					'post_parent' => (int) $adr['eltern'],
				),
				true
			);
			if ( is_wp_error( $r ) ) {
				$erg['meldungen'][] = 'Adresse des Entwurfs konnte nicht angepasst werden: ' . $r->get_error_message();
				return $erg;
			}
			$erg['hinweise'][] = 'Adresse des Entwurfs an die Daten angepasst: /' . bsi_import_pfad( $seite );
		}
		$alt = json_decode( (string) get_post_meta( $post_id, bsi_meta( 'import' ), true ), true );
		if ( ! $geaendert && empty( $optionen['globale'] ) && is_array( $alt ) && isset( $alt['daten_hash'] ) && $alt['daten_hash'] === $daten_hash ) {
			$erg['ok']          = true;
			$erg['post_id']     = $post_id;
			$erg['meldungen'][] = $adr['abweichend'] ? 'Adresse des Entwurfs an die Daten angepasst: /' . bsi_import_pfad( $seite ) . '; Inhalt unverändert.' : 'Unverändert: Daten und Seite entsprechen dem letzten Import, nichts geschrieben.';
			bsi_import_status_setzen( $post_id, $erg );
			bsi_sprache_setzen( $page_id, $post_id, $daten, $erg );
			bsi_import_sonderseiten( $page_id, $post_id, $erg );
			return $erg;
		}
	} else {
		$pfad   = bsi_import_pfad( $seite );
		$eltern = 0;
		$e      = bsi_import_eltern( $seite, $daten );
		if ( $e ) {
			$eltern = '' !== $e['page_id'] ? bsi_import_eltern_id( $e['page_id'], $daten ) : 0;
			if ( ! $eltern ) {
				$erg['meldungen'][] = "Bitte zuerst die Elternseite /{$e['pfad']} importieren.";
				return $erg;
			}
		}
		$neu = array(
			'pfad'   => $pfad,
			'eltern' => $eltern,
		);
	}

	// 2. Vorbedingungen erfüllt: Global Sections und Formulare schreiben, Seite erzeugen.
	$anzahl_vorher = count( $erg['meldungen'] );
	bsi_gen_formular_rueckruf(
		function ( $kennung ) use ( $daten, $optionen, &$erg ) {
			return bsi_import_formular( $kennung, $daten, $optionen, $erg );
		}
	);
	bsi_gen_medien_rueckruf( 'bsi_medien_pfad' );
	$gen = bsi_gen_seite(
		$seite,
		$daten['specs'],
		null,
		function ( $tid ) use ( $daten, $optionen, &$erg ) {
			return bsi_import_global( $tid, $daten, $optionen, $erg );
		}
	);
	bsi_gen_formular_rueckruf( false );
	bsi_gen_medien_rueckruf( false );
	if ( $gen['fehler'] || count( $erg['meldungen'] ) > $anzahl_vorher ) {
		$erg['meldungen'] = array_merge( $erg['meldungen'], $gen['fehler'] );
		return $erg;
	}

	if ( ! $post_id ) {
		$pfad    = $neu['pfad'];
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => bsi_import_zielstatus(),
				'post_title'   => sanitize_text_field( $seite['title'] ),
				'post_name'    => sanitize_title( basename( $pfad ) ),
				'post_parent'  => $neu['eltern'],
				'post_content' => '',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			$erg['meldungen'][] = 'Seite konnte nicht angelegt werden: ' . $post_id->get_error_message();
			return $erg;
		}
		update_post_meta( $post_id, bsi_meta( 'page_id' ), $page_id );
	}

	// Status vor dem Schreiben der Items setzen: Hooks beim Statuswechsel (save_post) laufen so vor dem Rücklesen.
	bsi_import_status_setzen( $post_id, $erg );
	$speicherart = bsi_import_speicherart();
	if ( ! bsi_import_schreibe( $post_id, $gen, $erg ) ) {
		$erg['meldungen'][] = 'Rücklesen fehlgeschlagen: gespeicherter Wert weicht vom erzeugten ab. Bitte melden.';
		$erg['post_id']     = $post_id;
		return $erg;
	}
	bsi_import_seitenoptionen( $post_id, $seite, $optionen, $erg );
	bsi_sprache_setzen( $page_id, $post_id, $daten, $erg );
	if ( isset( $seite['aufbau'] ) ) {
		// Grundlage für spätere Änderungen, sobald die Seite veröffentlicht ist (Änderungsentwurf).
		update_post_meta( $post_id, bsi_meta( 'stand' ), bsi_aend_stand( $post_id ) );
	}
	update_post_meta(
		$post_id,
		bsi_meta( 'import' ),
		wp_slash(
			wp_json_encode(
				array(
					'zeit'            => current_time( 'mysql' ),
					'daten_hash'      => $daten_hash,
					'quellen_sha256'  => isset( $daten['quellen_sha256'] ) ? $daten['quellen_sha256'] : '',
					'specs'           => $benutzt,
					'version'         => bsi_versionskennung(),
					'betheme'         => $version,
					'builder_storage' => $speicherart,
				)
			)
		)
	);
	bsi_import_sonderseiten( $page_id, $post_id, $erg );
	$erg['ok']          = true;
	$erg['post_id']     = $post_id;
	$erg['meldungen'][] = sprintf( 'Importiert: %d Sektion(en), Speicherart „%s“, BeTheme %s.', count( $gen['items'] ), '' === $speicherart ? 'serialisiert (Standard)' : $speicherart, $version );
	return $erg;
}

/**
 * Veröffentlicht einen Entwurf, wenn das Projekt veröffentlicht importiert.
 * Nach dem Livegang (Zielstatus draft) bleibt der Status unverändert.
 *
 * @param int   $post_id Post-ID.
 * @param array $erg     Ergebnis, per Referenz (Hinweise).
 */
function bsi_import_status_setzen( $post_id, &$erg ) {
	if ( 'publish' === bsi_import_zielstatus() && 'draft' === get_post_status( $post_id ) ) {
		$r                 = wp_update_post(
			array(
				'ID'          => (int) $post_id,
				'post_status' => 'publish',
			),
			true
		);
		$erg['hinweise'][] = is_wp_error( $r ) ? 'Veröffentlichen fehlgeschlagen: ' . $r->get_error_message() : 'Veröffentlicht (Wartungsmodus aktiv).';
		if ( ! is_wp_error( $r ) && bsi_import_items_hash( $post_id ) !== get_post_meta( $post_id, bsi_meta( 'import_items_hash' ), true ) && '' !== (string) get_post_meta( $post_id, bsi_meta( 'import_items_hash' ), true ) ) {
			$erg['hinweise'][] = 'Achtung: Beim Veröffentlichen hat sich der Seiteninhalt geändert (Hook eines Themes oder Plugins). Bitte Seite prüfen und neu importieren.';
		}
	}
}

/**
 * Spec-Versionen der Sektionen einer Seite.
 *
 * @param array $seite Seiten-JSON.
 * @param array $daten Importdaten.
 * @return array<string,string>
 */
function bsi_import_benutzte_specs( $seite, $daten ) {
	$benutzt = array();
	foreach ( ( isset( $seite['sections'] ) && is_array( $seite['sections'] ) ) ? $seite['sections'] : array() as $s ) {
		if ( isset( $s['template'], $daten['specs'][ $s['template'] ] ) ) {
			$benutzt[ $s['template'] ] = $daten['specs'][ $s['template'] ]['spec_version'];
		}
	}
	return $benutzt;
}

/**
 * Prüfsumme aller Daten, von denen eine Seite abhängt.
 *
 * @param string $page_id Kennung.
 * @param array  $daten   Importdaten.
 * @return string
 */
function bsi_import_daten_hash( $page_id, $daten ) {
	$seite = $daten['seiten'][ $page_id ];
	return md5( wp_json_encode( $seite ) . wp_json_encode( bsi_import_benutzte_specs( $seite, $daten ) ) . wp_json_encode( $daten['globale'] ) . wp_json_encode( isset( $daten['formulare'] ) ? $daten['formulare'] : array() ) . wp_json_encode( bsi_medien_zuordnung() ) . bsi_versionskennung() );
}

/**
 * Pfad einer Seite aus dem Seiten-JSON (ohne Schrägstriche außen).
 *
 * @param array $seite Seiten-JSON.
 * @return string
 */
function bsi_import_pfad( $seite ) {
	return trim( '' !== (string) $seite['slug'] ? (string) $seite['slug'] : (string) $seite['page_id'], '/' );
}

/**
 * Elternseite einer Seite aus dem Pfad (gleiche Regel für Trockenlauf und Import).
 *
 * @param array $seite Seiten-JSON.
 * @param array $daten Importdaten.
 * @return array{pfad: string, page_id: string}|null null bei Seiten ohne Elternseite; page_id '' wenn nicht in den Daten.
 */
function bsi_import_eltern( $seite, $daten ) {
	$pfad = bsi_import_pfad( $seite );
	if ( false === strpos( $pfad, '/' ) ) {
		return null;
	}
	$eltern_pfad = substr( $pfad, 0, strrpos( $pfad, '/' ) );
	foreach ( $daten['seiten'] as $id => $kandidat ) {
		// Ab 1.7.0: Elternseite in derselben Sprache (Seiten ohne Sprache untereinander).
		if ( bsi_import_pfad( $kandidat ) === $eltern_pfad && bsi_sprache_von( $kandidat ) === bsi_sprache_von( $seite ) ) {
			return array(
				'pfad'    => $eltern_pfad,
				'page_id' => (string) $id,
			);
		}
	}
	return array(
		'pfad'    => $eltern_pfad,
		'page_id' => '',
	);
}

/**
 * Erzeugt eine Seite ohne zu schreiben und prüft dabei, ob Formulare und Global
 * Sections angelegt werden könnten (Contact Form 7 aktiv, Daten vorhanden).
 * Grundlage für Trockenlauf und ersten Durchlauf des Imports (erst prüfen, dann schreiben).
 *
 * @param array $seite Seiten-JSON.
 * @param array $daten Importdaten.
 * @return array Generator-Bericht; fehler enthält auch fehlende Voraussetzungen.
 */
function bsi_import_vorpruefung( $seite, $daten ) {
	$fehlt = array();
	bsi_gen_formular_rueckruf(
		function ( $kennung ) use ( $daten, &$fehlt ) {
			if ( ! function_exists( 'wpcf7_save_contact_form' ) ) {
				$fehlt[] = "Formular {$kennung}: Contact Form 7 ist nicht aktiv.";
				return '';
			}
			if ( empty( $daten['formulare'][ $kennung ] ) ) {
				$fehlt[] = "Formular {$kennung}: keine Daten in formulare/.";
				return '';
			}
			$honig_fehler = bsi_import_honeypot_fehler( $kennung, $daten );
			if ( '' !== $honig_fehler ) {
				$fehlt[] = $honig_fehler;
				return '';
			}
			return '[contact-form-7 id="0"]';
		}
	);
	bsi_gen_medien_rueckruf( 'bsi_medien_pfad' );
	$gen = bsi_gen_seite(
		$seite,
		$daten['specs'],
		null,
		function ( $tid ) use ( $daten, &$fehlt ) {
			if ( empty( $daten['globale'][ $tid ] ) ) {
				$fehlt[] = "Global Section {$tid}: keine Daten in pages/global/.";
				return 0;
			}
			return 1;
		}
	);
	bsi_gen_formular_rueckruf( false );
	bsi_gen_medien_rueckruf( false );
	$sprache         = bsi_sprache_pruefe( $seite, $daten );
	$seo             = bsi_import_seo_pruefe();
	$gen['fehler']   = array_merge( $fehlt, $sprache['fehler'], $seo['fehler'], $gen['fehler'] );
	$gen['hinweise'] = array_merge( $gen['hinweise'], $sprache['hinweise'], $seo['hinweise'] );
	return $gen;
}

/**
 * Zustand einer Seite in WordPress gegenüber den Daten (ohne Schreiben).
 *
 * @param string $page_id Kennung.
 * @param array  $daten   Importdaten.
 * @return array{post_id: int, wp_status: string, zustand: string, hat_vorher: bool}
 */
function bsi_import_seite_status( $page_id, $daten ) {
	// Ab 2.0.0: beim Aufbau der Werkzeugseite (nichts wird geschrieben) je Seite nur einmal berechnen.
	if ( isset( $GLOBALS['bsi_status_zwischenspeicher'] ) && is_array( $GLOBALS['bsi_status_zwischenspeicher'] ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Schlüssel des Zwischenspeichers.
		$schluessel = 'seite_status|' . $page_id . '|' . md5( serialize( isset( $daten['seiten'][ $page_id ] ) ? $daten['seiten'][ $page_id ] : null ) ) . '|' . ( isset( $daten['quellen_sha256'] ) ? $daten['quellen_sha256'] : '' );
		if ( ! isset( $GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ] ) ) {
			$GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ] = bsi_import_seite_status_berechnen( $page_id, $daten );
		}
		return $GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ];
	}
	return bsi_import_seite_status_berechnen( $page_id, $daten );
}

/**
 * Berechnet den Zustand einer Seite (siehe bsi_import_seite_status()).
 *
 * @param string $page_id Kennung.
 * @param array  $daten   Importdaten.
 * @return array
 */
function bsi_import_seite_status_berechnen( $page_id, $daten ) {
	$seite = isset( $daten['seiten'][ $page_id ] ) ? $daten['seiten'][ $page_id ] : array();
	if ( bsi_aend_zustaendig( 'seite', (string) $page_id, $seite ) ) {
		$st    = bsi_aend_status( 'seite', (string) $page_id, $seite );
		$karte = array(
			'aktuell'          => 'aktuell',
			'bereit'           => 'daten_geaendert',
			'bereit_direkt'    => 'daten_geaendert',
			'entwurf_veraltet' => 'daten_geaendert',
			'entwurf_von_hand' => 'von_hand_geaendert',
			'entwurf_bereit'   => 'entwurf_bereit',
			'live_geaendert'   => 'live_geaendert',
		);
		return array(
			'post_id'    => $st['ziel'],
			'wp_status'  => $st['ziel'] ? (string) get_post_status( $st['ziel'] ) : '',
			'zustand'    => isset( $karte[ $st['zustand'] ] ) ? $karte[ $st['zustand'] ] : 'fehler',
			'hat_vorher' => false,
		);
	}
	$post_id = bsi_import_finde_seite( $page_id );
	if ( ! $post_id ) {
		return array(
			'post_id'    => 0,
			'wp_status'  => '',
			'zustand'    => 'neu',
			'hat_vorher' => false,
		);
	}
	$wp_status = (string) get_post_status( $post_id );
	$alt       = json_decode( (string) get_post_meta( $post_id, bsi_meta( 'import' ), true ), true );
	if ( ! bsi_import_beschreibbar( $post_id ) ) {
		$zustand = 'veroeffentlicht';
	} elseif ( bsi_import_items_hash( $post_id ) !== get_post_meta( $post_id, bsi_meta( 'import_items_hash' ), true ) ) {
		$zustand = 'von_hand_geaendert';
	} elseif ( is_array( $alt ) && isset( $alt['daten_hash'] ) && bsi_import_daten_hash( $page_id, $daten ) === $alt['daten_hash'] && ! bsi_import_adresse_abgleich( $post_id, $seite, $daten )['abweichend'] ) {
		$zustand = 'aktuell';
	} else {
		$zustand = 'daten_geaendert';
	}
	return array(
		'post_id'    => $post_id,
		'wp_status'  => $wp_status,
		'zustand'    => $zustand,
		'hat_vorher' => ! empty( get_post_meta( $post_id, bsi_meta( 'import_vorher' ), true ) ),
	);
}

/**
 * Sortiert Seiten so, dass Elternseiten vor Unterseiten kommen (stabil).
 *
 * @param string[] $ids   Kennungen.
 * @param array    $daten Importdaten.
 * @return string[]
 */
function bsi_import_reihenfolge( $ids, $daten ) {
	$liste = array();
	foreach ( array_keys( $daten['seiten'] ) as $nr => $id ) {
		if ( in_array( $id, $ids, true ) ) {
			$liste[] = array( substr_count( bsi_import_pfad( $daten['seiten'][ $id ] ), '/' ), $nr, $id );
		}
	}
	sort( $liste );
	return array_column( $liste, 2 );
}

/**
 * Trockenlauf: was würde ein Stapelimport je Seite und Beitrag tun? Schreibt nichts.
 *
 * Aktionen: anlegen, aktualisieren, entwurf (Änderungsentwurf anlegen/aktualisieren, ab 1.9.0),
 * unveraendert, gesperrt, fehler.
 *
 * @param string[] $ids      Kennungen der Seiten.
 * @param array    $optionen ueberschreiben, globale, version_ok.
 * @param string[] $bids     Kennungen der Beiträge (ab 1.9.0).
 * @return array<int, array{art: string, page_id: string, titel: string, pfad: string, aktion: string, grund: string, post_id: int}>
 */
function bsi_import_plan( $ids, $optionen, $bids = array() ) {
	$daten = bsi_gen_daten();
	$plan  = array();
	$neu   = array();
	foreach ( bsi_import_reihenfolge( $ids, $daten ) as $page_id ) {
		$seite = $daten['seiten'][ $page_id ];
		if ( bsi_aend_zustaendig( 'seite', (string) $page_id, $seite ) ) {
			$plan[] = bsi_aend_plan_zeile( 'seite', (string) $page_id, $seite, $optionen );
			continue;
		}
		$pfad   = bsi_import_pfad( $seite );
		$status = bsi_import_seite_status( $page_id, $daten );
		$zeile  = array(
			'art'     => 'seite',
			'page_id' => $page_id,
			'titel'   => (string) $seite['title'],
			'pfad'    => '/' . ( bsi_projekt( 'startseite' ) === $page_id ? '' : $pfad ),
			'aktion'  => '',
			'grund'   => '',
			'post_id' => $status['post_id'],
		);
		if ( 'veroeffentlicht' === $status['zustand'] ) {
			$zeile['aktion'] = 'gesperrt';
			$zeile['grund']  = 'nicht mehr Entwurf (' . $status['wp_status'] . ')';
		} elseif ( 'von_hand_geaendert' === $status['zustand'] && empty( $optionen['ueberschreiben'] ) ) {
			$zeile['aktion'] = 'gesperrt';
			$zeile['grund']  = 'im BeBuilder geändert (nur mit „Überschreiben“)';
		} elseif ( 'aktuell' === $status['zustand'] ) {
			$zeile['aktion'] = 'unveraendert';
		} elseif ( 'neu' === $status['zustand'] ) {
			$zeile['aktion'] = 'anlegen';
			$e               = bsi_import_eltern( $seite, $daten );
			if ( $e && ( '' === $e['page_id'] || ( ! bsi_import_eltern_id( $e['page_id'], $daten ) && ! in_array( $e['page_id'], $neu, true ) ) ) ) {
				$zeile['aktion'] = 'gesperrt';
				$zeile['grund']  = "Elternseite /{$e['pfad']} fehlt (mit auswählen oder zuerst importieren)";
			}
		} else {
			$zeile['aktion'] = 'aktualisieren';
			$zeile['grund']  = 'von_hand_geaendert' === $status['zustand'] ? 'überschreibt Änderungen im BeBuilder' : '';
			$adr             = bsi_import_adresse_abgleich( (int) $status['post_id'], $seite, $daten );
			$e               = bsi_import_eltern( $seite, $daten );
			if ( $e && '' !== $e['page_id'] && ! $adr['eltern'] && in_array( $e['page_id'], $neu, true ) ) {
				// Elternseite wird im selben Lauf vorher angelegt.
				$adr['problem'] = '';
			}
			if ( $adr['abweichend'] && '' !== $adr['problem'] ) {
				$zeile['aktion'] = 'gesperrt';
				$zeile['grund']  = $adr['problem'];
			} elseif ( $adr['abweichend'] ) {
				$zeile['grund'] = trim( $zeile['grund'] . ' Adresse des Entwurfs wird angepasst.' );
			}
		}
		if ( in_array( $zeile['aktion'], array( 'anlegen', 'aktualisieren' ), true ) ) {
			$gen = bsi_import_vorpruefung( $seite, $daten );
			if ( $gen['fehler'] ) {
				$zeile['aktion'] = 'fehler';
				$zeile['grund']  = implode( '; ', array_slice( $gen['fehler'], 0, 3 ) );
			}
		}
		if ( 'anlegen' === $zeile['aktion'] ) {
			$fremd = bsi_import_adresse_fremd_meldung( 'page', bsi_import_url_pfad( $pfad ), 0 );
			if ( '' !== $fremd ) {
				$zeile['aktion'] = 'gesperrt';
				$zeile['grund']  = $fremd . ' Nicht angelegt; den Slug in den Daten ändern.';
			} else {
				$neu[] = $page_id;
			}
		}
		$plan[] = $zeile;
	}
	$beitraege = bsi_beitr_daten();
	foreach ( $bids as $kennung ) {
		if ( ! isset( $beitraege[ $kennung ] ) ) {
			continue;
		}
		$b = $beitraege[ $kennung ];
		if ( bsi_aend_zustaendig( 'beitrag', (string) $kennung, $b ) ) {
			$plan[] = bsi_aend_plan_zeile( 'beitrag', (string) $kennung, $b, $optionen );
			continue;
		}
		$st    = bsi_beitr_status( (string) $kennung, $b );
		$karte = array(
			'neu'                => 'anlegen',
			'aktuell'            => 'unveraendert',
			'daten_geaendert'    => 'aktualisieren',
			'von_hand_geaendert' => empty( $optionen['ueberschreiben'] ) ? 'gesperrt' : 'aktualisieren',
		);
		$zeile = array(
			'art'     => 'beitrag',
			'page_id' => (string) $kennung,
			'titel'   => is_array( $b ) && isset( $b['titel'] ) ? (string) $b['titel'] : (string) $kennung,
			'pfad'    => ( is_array( $b ) && isset( $b['typ'] ) ? $b['typ'] : '?' ) . ': ' . ( is_array( $b ) && isset( $b['slug'] ) ? $b['slug'] : '' ),
			'aktion'  => $karte[ $st['zustand'] ],
			'grund'   => 'von_hand_geaendert' === $st['zustand'] ? ( empty( $optionen['ueberschreiben'] ) ? 'im Entwurf von Hand geändert (nur mit „Überschreiben“)' : 'überschreibt Änderungen im Entwurf' ) : '',
			'post_id' => $st['post_id'],
		);
		if ( in_array( $zeile['aktion'], array( 'anlegen', 'aktualisieren' ), true ) ) {
			$p = bsi_beitr_pruefe( (string) $kennung, $b );
			if ( $p['fehler'] ) {
				$zeile['aktion'] = 'fehler';
				$zeile['grund']  = implode( '; ', array_slice( $p['fehler'], 0, 3 ) );
			}
		}
		if ( 'anlegen' === $zeile['aktion'] && is_array( $b ) && 'post' === ( isset( $b['typ'] ) ? $b['typ'] : '' ) && ! empty( $b['slug'] ) ) {
			$struktur = (string) get_option( 'permalink_structure' );
			$rest     = str_replace( '%postname%', '', $struktur );
			if ( '' !== $struktur && false !== strpos( $struktur, '%postname%' ) && false === strpos( $rest, '%' ) ) {
				$fremd = bsi_import_adresse_fremd_meldung( 'post', bsi_import_url_pfad( str_replace( '%postname%', sanitize_title( (string) $b['slug'] ), $struktur ) ), 0 );
				if ( '' !== $fremd ) {
					$zeile['aktion'] = 'gesperrt';
					$zeile['grund']  = $fremd . ' Nicht angelegt; den Slug in den Daten ändern.';
				}
			}
		}
		$plan[] = $zeile;
	}
	return $plan;
}

/**
 * Vergleicht die Adresse eines unveröffentlichten Seitenentwurfs mit den Daten (Slug, Elternseite) und
 * prüft die Zieladresse, bevor der Entwurf umbenannt wird: Ein Entwurf unter der Adresse eines
 * veröffentlichten Eintrags anderen Typs würde diesen verdecken.
 *
 * @param int   $post_id Post-ID des Entwurfs (0: nichts zu tun).
 * @param array $seite   Seiten-JSON.
 * @param array $daten   Importdaten.
 * @return array{abweichend: bool, name: string, eltern: int, problem: string}
 */
function bsi_import_adresse_abgleich( $post_id, $seite, $daten ) {
	$aus = array(
		'abweichend' => false,
		'name'       => '',
		'eltern'     => 0,
		'problem'    => '',
	);
	if ( ! $post_id || 'draft' !== get_post_status( $post_id ) ) {
		return $aus;
	}
	$pfad        = bsi_import_pfad( $seite );
	$aus['name'] = sanitize_title( basename( $pfad ) );
	$e           = bsi_import_eltern( $seite, $daten );
	if ( $e ) {
		$aus['eltern'] = '' !== $e['page_id'] ? (int) bsi_import_eltern_id( $e['page_id'], $daten ) : 0;
		if ( ! $aus['eltern'] ) {
			$aus['problem'] = "Elternseite /{$e['pfad']} fehlt (mit auswählen oder zuerst importieren).";
		}
	}
	$aus['abweichend'] = '' !== $aus['problem'] || get_post_field( 'post_name', $post_id ) !== $aus['name'] || (int) get_post_field( 'post_parent', $post_id ) !== $aus['eltern'];
	if ( $aus['abweichend'] && '' === $aus['problem'] ) {
		$fremd = bsi_import_adresse_fremd_meldung( 'page', bsi_import_url_pfad( $pfad ), (int) $post_id );
		if ( '' !== $fremd ) {
			$aus['problem'] = $fremd . ' Entwurf nicht umbenannt (er würde den Eintrag verdecken); den Slug in den Daten ändern.';
		}
	}
	return $aus;
}

/**
 * URL-Pfad einer Adresse unterhalb der Website (mit Unterverzeichnis der Installation).
 *
 * @param string $pfad Pfad relativ zur Startseite, z. B. „leistungen/it-sicherheit“.
 * @return string
 */
function bsi_import_url_pfad( $pfad ) {
	$pfad = trim( (string) $pfad, '/' );
	// PATHINFO-Permalinks (/index.php/%postname%/): auch Seiten liegen unter /index.php/.
	if ( 0 === strpos( (string) get_option( 'permalink_structure' ), '/index.php/' ) && 0 !== strpos( $pfad, 'index.php/' ) ) {
		$pfad = 'index.php/' . $pfad;
	}
	return (string) wp_parse_url( home_url( '/' . $pfad . '/' ), PHP_URL_PATH );
}

/**
 * Belegt ein veröffentlichter Eintrag eines anderen Beitragstyps diese Adresse? WordPress löst dann nur
 * einen der beiden auf (bei /%postname%/ verdeckt schon ein Seitenentwurf einen gleichnamigen Beitrag).
 * Anhänge zählen nicht (sie haben eigene Adressen).
 *
 * @param string $typ       Beitragstyp des eigenen Eintrags.
 * @param string $url_pfad  URL-Pfad der eigenen Adresse.
 * @param int    $eigene_id Eigene Post-ID oder 0.
 * @return string Leer oder Meldung mit dem belegenden Eintrag.
 */
function bsi_import_adresse_fremd_meldung( $typ, $url_pfad, $eigene_id ) {
	$ziel = trim( (string) $url_pfad, '/' );
	if ( '' === $ziel || '' === (string) get_option( 'permalink_structure' ) || ! function_exists( 'get_post_types' ) ) {
		return '';
	}
	$teile = explode( '/', $ziel );
	$typen = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( $typ, 'attachment' ) ) );
	if ( ! $typen ) {
		return '';
	}
	$kandidaten = get_posts(
		array(
			'post_type'        => $typen,
			'name'             => sanitize_title( end( $teile ) ),
			'post_status'      => 'publish',
			'posts_per_page'   => 5,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $kandidaten as $id ) {
		if ( (int) $id === (int) $eigene_id ) {
			continue;
		}
		if ( trim( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ), '/' ) === $ziel ) {
			$objekt = get_post_type_object( (string) get_post_type( $id ) );
			return sprintf( 'Adresse „/%1$s/“ gehört schon zu „%2$s“ (%3$s).', $ziel, get_the_title( $id ), $objekt && isset( $objekt->labels->singular_name ) ? $objekt->labels->singular_name : (string) get_post_type( $id ) );
		}
	}
	return '';
}

/**
 * Stapelimport: geteilte Inhalte (falls gewählt) zuerst, dann Seiten in Plan-Reihenfolge, dann Beiträge.
 * Gesperrte, fehlerhafte und unveränderte Einträge werden übersprungen. Bestehende und veröffentlichte
 * Inhalte erhalten nur einen Änderungsentwurf; veröffentlicht wird nie im Stapel.
 *
 * @param string[] $ids      Kennungen der Seiten.
 * @param array    $optionen ueberschreiben, globale, version_ok.
 * @param string[] $bids     Kennungen der Beiträge (ab 1.9.0).
 * @return array{ok: bool, geteilte: array, seiten: array}
 */
function bsi_import_stapel( $ids, $optionen, $bids = array() ) {
	$ergebnis = array(
		'ok'       => true,
		'geteilte' => array(),
		'seiten'   => array(),
	);
	$fehler   = bsi_import_betheme_fehler( $optionen );
	if ( '' !== $fehler ) {
		$ergebnis['ok']       = false;
		$ergebnis['seiten'][] = array(
			'page_id'   => '',
			'aktion'    => 'fehler',
			'meldungen' => array( $fehler ),
			'hinweise'  => array(),
			'post_id'   => 0,
		);
		return $ergebnis;
	}
	$plan = bsi_import_plan( $ids, $optionen, $bids );
	if ( ! empty( $optionen['globale'] ) ) {
		$ergebnis['geteilte'] = bsi_import_geteilte_aktualisieren( null, ! empty( $optionen['ueberschreiben'] ) );
	}
	$seitenoptionen            = $optionen;
	$seitenoptionen['globale'] = false; // geteilte Inhalte sind oben bereits geschrieben.
	$daten_seiten              = bsi_gen_daten()['seiten'] ?? array();
	foreach ( $plan as $zeile ) {
		if ( ! in_array( $zeile['aktion'], array( 'anlegen', 'aktualisieren', 'entwurf' ), true ) ) {
			$zusatz = array( 'hinweise' => array() );
			if ( 'unveraendert' === $zeile['aktion'] && $zeile['post_id'] && 'seite' === $zeile['art'] && ! bsi_aend_zustaendig( 'seite', (string) $zeile['page_id'], $daten_seiten[ $zeile['page_id'] ] ?? array() ) ) {
				// Auch unveränderte Seiten veröffentlichen und Startseite/404 festlegen.
				bsi_import_status_setzen( $zeile['post_id'], $zusatz );
				bsi_import_sonderseiten( $zeile['page_id'], $zeile['post_id'], $zusatz );
			}
			$ergebnis['seiten'][] = array(
				'art'       => $zeile['art'],
				'titel'     => $zeile['titel'],
				'page_id'   => $zeile['page_id'],
				'aktion'    => $zeile['aktion'],
				'meldungen' => '' !== $zeile['grund'] ? array( $zeile['grund'] ) : array(),
				'hinweise'  => $zusatz['hinweise'],
				'post_id'   => $zeile['post_id'],
				'ok'        => 'unveraendert' === $zeile['aktion'],
			);
			if ( 'fehler' === $zeile['aktion'] ) {
				$ergebnis['ok'] = false;
			}
			continue;
		}
		$erg                  = 'beitrag' === $zeile['art'] ? bsi_beitr_schreiben( (string) $zeile['page_id'], $seitenoptionen ) : bsi_import_ausfuehren( $zeile['page_id'], $seitenoptionen );
		$erg['art']           = $zeile['art'];
		$erg['titel']         = $zeile['titel'];
		$erg['page_id']       = $zeile['page_id'];
		$erg['aktion']        = $zeile['aktion'];
		$ergebnis['seiten'][] = $erg;
		if ( ! $erg['ok'] ) {
			$ergebnis['ok'] = false;
		}
	}
	return $ergebnis;
}

/**
 * Zustand aller geteilten Inhalte (Global Sections, Formulare, Layout-Templates).
 *
 * @return array<int, array{typ: string, kennung: string, titel: string, post_id: int, zustand: string}>
 */
function bsi_import_geteilte_status() {
	$daten = bsi_gen_daten();
	$liste = array();
	foreach ( isset( $daten['globale'] ) ? $daten['globale'] : array() as $tid => $global ) {
		if ( empty( $daten['specs'][ $tid ]['global_section'] ) ) {
			continue;
		}
		$id      = bsi_import_finde( 'template', bsi_meta( 'global_id' ), $tid );
		$liste[] = array(
			'typ'     => 'global',
			'kennung' => $tid,
			'titel'   => (string) $daten['specs'][ $tid ]['template_name'],
			'post_id' => $id,
			'zustand' => bsi_import_zustand_template( $id, bsi_import_hash_global( $tid, $daten ) ),
		);
	}
	foreach ( isset( $daten['formulare'] ) ? $daten['formulare'] : array() as $kennung => $f ) {
		$id = bsi_import_finde( 'wpcf7_contact_form', bsi_meta( 'formular_id' ), $kennung );
		if ( ! $id ) {
			$zustand = 'neu';
		} elseif ( bsi_import_formular_hand_geaendert( $id ) ) {
			$zustand = 'von_hand_geaendert';
		} else {
			$zustand = get_post_meta( $id, bsi_meta( 'import_hash' ), true ) === bsi_import_hash_formular( $kennung, $daten ) ? 'aktuell' : 'daten_geaendert';
		}
		$liste[] = array(
			'typ'     => 'formular',
			'kennung' => $kennung,
			'titel'   => (string) $f['titel'],
			'post_id' => $id,
			'zustand' => $zustand,
		);
	}
	foreach ( array( 'header', 'footer' ) as $art ) {
		$layout = bsi_import_layout_konfig( $art );
		if ( ! $layout ) {
			continue;
		}
		$id      = bsi_import_finde( 'template', bsi_meta( 'layout_id' ), $art );
		$liste[] = array(
			'typ'     => 'layout',
			'kennung' => $art,
			'titel'   => $layout['titel'],
			'post_id' => $id,
			'zustand' => bsi_import_zustand_template( $id, bsi_import_hash_layout( $art ) ),
		);
	}
	return array_merge( bsi_medien_status(), $liste );
}

/**
 * Zustand eines vom Import angelegten Templates.
 *
 * @param int    $id   Post-ID oder 0.
 * @param string $hash Soll-Prüfsumme der Daten.
 * @return string neu, aktuell, daten_geaendert, von_hand_geaendert.
 */
function bsi_import_zustand_template( $id, $hash ) {
	if ( ! $id ) {
		return 'neu';
	}
	if ( bsi_import_items_hash( $id ) !== get_post_meta( $id, bsi_meta( 'import_items_hash' ), true ) ) {
		return 'von_hand_geaendert';
	}
	return get_post_meta( $id, bsi_meta( 'import_hash' ), true ) === $hash ? 'aktuell' : 'daten_geaendert';
}

/**
 * Schreibt geteilte Inhalte (einen ausdrücklich gewählten oder alle nicht aktuellen).
 * Von Hand geänderte werden bei „alle“ nur mit $ueberschreiben ersetzt; ein einzeln
 * gewählter Inhalt gilt als ausdrückliche Entscheidung (Rückfrage in der Oberfläche).
 *
 * @param array{typ: string, kennung: string}|null $nur            Nur dieses Objekt, sonst alle nicht aktuellen.
 * @param bool                                     $ueberschreiben Handänderungen ersetzen.
 * @return array<int, array{typ: string, kennung: string, ok: bool, meldungen: string[], hinweise: string[]}>
 */
function bsi_import_geteilte_aktualisieren( $nur, $ueberschreiben = false ) {
	$daten    = bsi_gen_daten();
	$optionen = array(
		'globale'        => true,
		'ueberschreiben' => $nur ? true : (bool) $ueberschreiben,
	);
	$liste    = array();
	foreach ( bsi_import_geteilte_status() as $obj ) {
		if ( $nur && ( $nur['typ'] !== $obj['typ'] || $nur['kennung'] !== $obj['kennung'] ) ) {
			continue;
		}
		if ( ! $nur && 'aktuell' === $obj['zustand'] ) {
			continue;
		}
		$erg = array(
			'meldungen' => array(),
			'hinweise'  => array(),
		);
		if ( 'global' === $obj['typ'] ) {
			$ok = (bool) bsi_import_global( $obj['kennung'], $daten, $optionen, $erg );
		} elseif ( 'formular' === $obj['typ'] ) {
			$ok = '' !== bsi_import_formular( $obj['kennung'], $daten, $optionen, $erg );
		} elseif ( 'medium' === $obj['typ'] ) {
			$ok = 'fehler' !== $obj['zustand'] && (bool) bsi_medien_uebernehmen( $obj['kennung'], $erg );
			if ( 'fehler' === $obj['zustand'] ) {
				$erg['meldungen'][] = "Medium {$obj['kennung']}: Datei fehlt oder Pfad unzulässig.";
			}
		} else {
			$ok = (bool) bsi_import_layout( $obj['kennung'], $optionen, $erg );
		}
		$liste[] = array(
			'typ'       => $obj['typ'],
			'kennung'   => $obj['kennung'],
			'ok'        => $ok && ! $erg['meldungen'],
			'meldungen' => $erg['meldungen'],
			'hinweise'  => $erg['hinweise'],
		);
	}
	return $liste;
}

/**
 * Setzt einen vom Import beschriebenen Entwurf oder ein Template auf den Stand vor
 * dem letzten Import zurück (Tausch, also selbst wieder umkehrbar).
 *
 * @param int $post_id Post-ID.
 * @return string Leer bei Erfolg, sonst Fehlermeldung.
 */
function bsi_import_zuruecksetzen( $post_id ) {
	$post_id = (int) $post_id;
	$typ     = get_post_type( $post_id );
	$eigen   = get_post_meta( $post_id, bsi_meta( 'page_id' ), true ) || get_post_meta( $post_id, bsi_meta( 'global_id' ), true ) || get_post_meta( $post_id, bsi_meta( 'layout_id' ), true );
	if ( ! $eigen || ! in_array( $typ, array( 'page', 'template' ), true ) ) {
		return 'Kein vom Import angelegter Beitrag.';
	}
	if ( 'page' === $typ && ! bsi_import_beschreibbar( $post_id ) ) {
		return 'Nur Entwürfe können zurückgesetzt werden.';
	}
	$vorher = get_post_meta( $post_id, bsi_meta( 'import_vorher' ), true );
	if ( empty( $vorher ) || false === bsi_import_dekodiere( $vorher ) ) {
		return 'Kein vorheriger Stand gespeichert.';
	}
	$jetzt = get_post_meta( $post_id, 'mfn-page-items', true );
	update_post_meta( $post_id, 'mfn-page-items', wp_slash( $vorher ) );
	update_post_meta( $post_id, 'mfn-builder-preview', wp_slash( $vorher ) );
	update_post_meta( $post_id, bsi_meta( 'import_vorher' ), wp_slash( $jetzt ) );
	delete_post_meta( $post_id, 'mfn-page-object' );
	update_post_meta( $post_id, bsi_meta( 'import_items_hash' ), bsi_import_items_hash( $post_id ) );
	update_post_meta( $post_id, bsi_meta( 'import_hash' ), '' );
	$alt = json_decode( (string) get_post_meta( $post_id, bsi_meta( 'import' ), true ), true );
	if ( is_array( $alt ) ) {
		$alt['daten_hash'] = '';
		update_post_meta( $post_id, bsi_meta( 'import' ), wp_slash( wp_json_encode( $alt ) ) );
	}
	return '';
}

/**
 * Hängt einen Eintrag an das Protokoll (letzte 20 Läufe).
 *
 * @param string $aktion Beschreibung.
 * @param int    $ok     Anzahl erfolgreich.
 * @param int    $gesamt Anzahl gesamt.
 */
function bsi_import_protokolliere( $aktion, $ok, $gesamt ) {
	$liste   = get_option( 'bsi_protokoll', array() );
	$liste   = is_array( $liste ) ? $liste : array();
	$nutzer  = wp_get_current_user();
	$liste[] = array(
		'zeit'    => current_time( 'mysql' ),
		'nutzer'  => $nutzer && $nutzer->exists() ? $nutzer->user_login : '',
		'aktion'  => $aktion,
		'ok'      => (int) $ok,
		'gesamt'  => (int) $gesamt,
		'version' => bsi_versionskennung(),
		'betheme' => bsi_import_betheme_version(),
	);
	update_option( 'bsi_protokoll', array_slice( $liste, -20 ), false );
}

/**
 * Legt die importierte Seite als statische Startseite fest (Einstellungen → Lesen).
 *
 * @param string $page_id Kennung.
 * @return string Leer bei Erfolg, sonst Fehlermeldung.
 */
function bsi_import_startseite_setzen( $page_id ) {
	$post_id = bsi_import_finde_seite( $page_id );
	if ( ! $post_id ) {
		return 'Seite ist noch nicht importiert.';
	}
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $post_id );
	return '';
}

/**
 * Setzt die importierte Seite als 404-Seite in den BeTheme-Optionen
 * (Option „betheme“, Schlüssel error404-page; Header und Footer anzeigen:
 * error404-header/-footer = 1). Beleg BeTheme 29.0.8: muffin-options/options.php
 * 38 und 77 (opt_name betheme, get_option), theme-options.php 5985–6020, 404.php 12.
 * Schreibt direkt, ohne die Validierungs-Hooks der Theme Options.
 *
 * @param string $page_id Kennung.
 * @return string Leer bei Erfolg, sonst Fehlermeldung.
 */
function bsi_import_404_setzen( $page_id ) {
	$post_id = bsi_import_finde_seite( $page_id );
	if ( ! $post_id ) {
		return 'Seite ist noch nicht importiert.';
	}
	$optionen = get_option( 'betheme' );
	if ( ! is_array( $optionen ) ) {
		return 'BeTheme-Optionen nicht gefunden (Option „betheme“); bitte in den Theme Options setzen.';
	}
	$optionen['error404-page']   = (string) $post_id;
	$optionen['error404-header'] = '1';
	$optionen['error404-footer'] = '1';
	update_option( 'betheme', $optionen );
	return '';
}
