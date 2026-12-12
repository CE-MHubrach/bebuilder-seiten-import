<?php
/**
 * Plugin Name:       BeBuilder Seiten-Import
 * Plugin URI:        https://github.com/CE-MHubrach/bebuilder-seiten-import
 * Description:       Erzeugt BeBuilder-Seiten (BeTheme) aus Komponenten-Spezifikationen und Seiten-JSON eines Projekts und importiert sie in Schritten (Durchgang: Entwurf, Vorschau, Veröffentlichen). Projektdaten liefert ein Child-Theme oder Projekt-Plugin über den Filter bsi_projekt.
 * Version:           2.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Website-Produktionssystem
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bebuilder-seiten-import
 * Update URI:        false
 *
 * Teil des Website-Produktionssystems: Der Claude-Skill „website-produktionssystem“
 * (ab 1.10.0, Referenz 04) erzeugt Specs, Seiten-JSON und Importdaten; dieses
 * Plugin setzt sie in WordPress um. Quelle und Releases:
 * https://github.com/CE-MHubrach/bebuilder-seiten-import
 * Verbindlich ist die Schnittstelle in README.md (Datenformat, Projektkonfiguration,
 * Elementtypen); beide Seiten ändern sie nur gemeinsam.
 *
 * Aufbau: inc/generator.php (Spec + Seitenfelder → BeBuilder-Array, ohne
 * Datenbank), inc/import.php (Schreiben wie BeTheme, Stapel, Status,
 * Zurücksetzen, Protokoll), inc/einstellungen.php (Grundeinstellungen),
 * inc/bestand.php (Bestandsanalyse, nur lesend), inc/aufbau.php (Aufbau- und Inhalte-Export,
 * nur lesend), inc/aenderung.php (Änderungsentwürfe für bestehende und veröffentlichte Inhalte),
 * inc/beitraege.php (Beiträge und Portfolio-Einträge mit HTML-Inhalt), inc/durchgang.php
 * (ab 2.0.0: normaler Ablauf in Schritten), inc/admin.php (Werkzeuge → Seiten-Import).
 *
 * Projektkonfiguration (Filter bsi_projekt, Array):
 *   name             Anzeigename des Projekts.
 *   version          Version der Projektdaten (z. B. Child-Theme-Version).
 *   daten            Importdaten: specs, seiten, globale, formulare, beitraege (ab 1.9.0),
 *                    quellen_sha256.
 *   praefix          CSS-Präfix der Projektklassen (Standard „bsi“).
 *   meta_praefix     Präfix der Post-Meta-Schlüssel (Standard „_bsi“).
 *   platzhalter_bild Markup für Bildplatzhalter (optional).
 *   honeypot_name    Name des CF7-Honeypot-Felds (Standard „website-url“).
 *   layout           optional: header/footer je { shortcode, titel }, klassen.
 *   startseite       page_id der Startseite (optional).
 *   seite_404        page_id der 404-Seite (optional).
 *   einstellungen    optional: Grundeinstellungen für WordPress (feste Liste) und
 *                    BeTheme, je Schlüssel → Wert (Aufbau: README.md, Schnittstelle).
 *   medien           optional: Kennung → { datei (relativ zu medien_basis), alt, titel };
 *                    Bildfelder verweisen mit „medien:<kennung>“ darauf.
 *   medien_basis     optional: absoluter Ordner der Mediendateien unter wp-content
 *                    (Standard: aktives Child-Theme), z. B. Ordner eines Projekt-Plugins.
 *   seo_plugin       optional: rank_math (Standard) oder yoast.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

define( 'BSI_VERSION', '2.0.0' );
/** Hauptdatei (für plugin_basename). */
define( 'BSI_DATEI', __FILE__ );
/** Datenformat der Importdaten (tools/baue_importdaten.py, Schlüssel „format“), README.md. */
define( 'BSI_DATENFORMAT', 1 );
/** Getestete BeTheme-Version. */
define( 'BSI_BETHEME_GETESTET', '29.0.8' );

/**
 * Liefert die Projektkonfiguration oder einen Schlüssel daraus.
 *
 * @param string|null $schluessel Schlüssel oder null für alles.
 * @param mixed       $standard   Rückgabe, wenn der Schlüssel fehlt.
 * @return mixed
 */
function bsi_projekt( $schluessel = null, $standard = null ) {
	static $konfig = null;
	if ( null === $konfig || ( defined( 'BSI_TEST' ) && BSI_TEST ) ) {
		$neu = apply_filters( 'bsi_projekt', array() );
		$neu = is_array( $neu ) ? $neu : array();
		// Erst nach dem Laden des Themes zwischenspeichern; vorher ist der Filter noch nicht registriert.
		if ( ! ( defined( 'BSI_TEST' ) && BSI_TEST ) && ! did_action( 'after_setup_theme' ) ) {
			return null === $schluessel ? $neu : ( array_key_exists( $schluessel, $neu ) ? $neu[ $schluessel ] : $standard );
		}
		$konfig = $neu;
	}
	if ( null === $schluessel ) {
		return $konfig;
	}
	return array_key_exists( $schluessel, $konfig ) ? $konfig[ $schluessel ] : $standard;
}

/**
 * Prüft, ob die Importdaten des Projekts zum Plugin passen.
 *
 * @return string Leer, wenn passend; sonst Grund.
 */
function bsi_daten_pruefen() {
	$daten = bsi_projekt( 'daten' );
	// Ab 1.9.0 dürfen specs leer sein (Seiten mit „aufbau“) und seiten leer, wenn beitraege Einträge hat.
	if ( ! is_array( $daten ) || ! isset( $daten['seiten'], $daten['specs'] ) || ! is_array( $daten['seiten'] ) || ! is_array( $daten['specs'] )
		|| ( empty( $daten['seiten'] ) && empty( $daten['beitraege'] ) ) || ( isset( $daten['beitraege'] ) && ! is_array( $daten['beitraege'] ) ) ) {
		return 'Kein Projekt registriert oder Importdaten fehlen (Filter bsi_projekt, Schlüssel daten mit seiten, specs und optional beitraege).';
	}
	if ( ! isset( $daten['format'] ) || BSI_DATENFORMAT !== (int) $daten['format'] ) {
		return sprintf( 'Importdaten im Format %s, dieses Plugin erwartet Format %d. Importdaten mit dem passenden tools/baue_importdaten.py neu bauen oder Plugin aktualisieren (README.md, Schnittstelle).', isset( $daten['format'] ) ? (string) $daten['format'] : 'unbekannt', BSI_DATENFORMAT );
	}
	return '';
}

/**
 * CSS-Klasse mit Projektpräfix (z. B. abc-tpl-hero).
 *
 * @param string $name Klassenname ohne Präfix.
 * @return string
 */
function bsi_klasse( $name ) {
	return sanitize_html_class( (string) bsi_projekt( 'praefix', 'bsi' ) ) . '-' . $name;
}

/**
 * Post-Meta-Schlüssel mit Projektpräfix (z. B. _abc_page_id).
 *
 * @param string $name Schlüssel ohne Präfix.
 * @return string
 */
function bsi_meta( $name ) {
	return (string) bsi_projekt( 'meta_praefix', '_bsi' ) . '_' . $name;
}

/**
 * Versionskennung für Prüfsummen: Projektdaten und Plugin.
 *
 * @return string
 */
function bsi_versionskennung() {
	return (string) bsi_projekt( 'version', '' ) . '/' . BSI_VERSION;
}

/** Meta-Schlüssel an Änderungsentwürfen (ab 1.9.0), unabhängig vom Projektpräfix: Post-ID des Originals. */
define( 'BSI_AENDERUNGSENTWURF', '_bsi_aenderungsentwurf' );

/**
 * Ein Änderungsentwurf bleibt ein Entwurf, auch wenn er im Editor, im BeBuilder (Ajax) oder per REST
 * veröffentlicht werden soll: Veröffentlicht wird nur über „Änderung veröffentlichen“ (Werkzeuge →
 * Seiten-Import), das den Entwurf auf das Original überträgt. Läuft in allen Anfragen, prüft aber nur
 * beim Speichern eines bestehenden Beitrags mit einem Live-Status. Keine Ausgabe im Frontend.
 *
 * @param array $daten   Bereinigte Beitragsdaten.
 * @param array $postarr Übergebene Daten.
 * @return array
 */
function bsi_entwurf_bleibt_entwurf( $daten, $postarr ) {
	if ( empty( $postarr['ID'] ) || ! isset( $daten['post_status'] ) || ! in_array( $daten['post_status'], array( 'publish', 'future', 'private', 'pending' ), true ) ) {
		return $daten;
	}
	if ( '' !== (string) get_post_meta( (int) $postarr['ID'], BSI_AENDERUNGSENTWURF, true ) ) {
		$daten['post_status'] = 'draft';
	}
	return $daten;
}
add_filter( 'wp_insert_post_data', 'bsi_entwurf_bleibt_entwurf', 10, 2 );

/**
 * Vorschau eines Änderungsentwurfs: Body-Klassen des Originals ergänzen.
 *
 * Der Entwurf ist ein eigener Beitrag mit eigener ID. Zusatz-CSS, das mit `page-id-<ID>` bzw.
 * `postid-<ID>` auf das Original zielt, griffe in der Vorschau sonst nicht, und die Vorschau sähe
 * anders aus als die veröffentlichte Seite. Nur in der Vorschau eines Änderungsentwurfs für
 * Benutzer, die ihn bearbeiten dürfen; veröffentlichte Seiten bleiben unberührt. Läuft im Frontend,
 * daher hier und nicht in inc/aenderung.php (nur in der Verwaltung geladen).
 *
 * @param string[] $klassen Body-Klassen.
 * @return string[]
 */
function bsi_entwurf_vorschau_klassen( $klassen ) {
	if ( ! is_preview() || ! is_singular() ) {
		return $klassen;
	}
	$id       = (int) get_queried_object_id();
	$original = (int) get_post_meta( $id, BSI_AENDERUNGSENTWURF, true );
	if ( $original <= 0 || ! current_user_can( 'edit_post', $id ) ) {
		return $klassen;
	}
	$post = get_post( $original );
	if ( ! $post ) {
		return $klassen;
	}
	$klassen[] = 'page' === $post->post_type ? 'page-id-' . $original : 'postid-' . $original;
	$klassen[] = 'bsi-aenderungsentwurf';
	return array_values( array_unique( $klassen ) );
}
add_filter( 'body_class', 'bsi_entwurf_vorschau_klassen' );

// Nur in der Verwaltung laden (inkl. admin-post.php), nicht im Frontend und nicht bei admin-ajax.php (z. B. Heartbeat).
if ( ( defined( 'BSI_TEST' ) && BSI_TEST ) || ( is_admin() && ! wp_doing_ajax() ) ) {
	require_once __DIR__ . '/inc/generator.php';
	require_once __DIR__ . '/inc/import.php';
	require_once __DIR__ . '/inc/sprache.php';
	require_once __DIR__ . '/inc/einstellungen.php';
	require_once __DIR__ . '/inc/medien.php';
	require_once __DIR__ . '/inc/bestand.php';
	require_once __DIR__ . '/inc/aufbau.php';
	require_once __DIR__ . '/inc/aenderung.php';
	require_once __DIR__ . '/inc/beitraege.php';
	require_once __DIR__ . '/inc/durchgang.php';
	require_once __DIR__ . '/inc/admin.php';
}
