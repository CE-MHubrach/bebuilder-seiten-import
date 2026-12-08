<?php
/**
 * Sprache und Übersetzungen der importierten Seiten (ab 1.7.0).
 *
 * Seiten-JSON optional: `sprache` (Sprachkürzel, z. B. de, en) und `uebersetzung_von`
 * (page_id der Originalseite in einer anderen Sprache). Ist Polylang aktiv, setzt der
 * Import die Sprache und verknüpft die Übersetzungen über die öffentlichen Funktionen
 * pll_set_post_language(), pll_get_post_translations() und pll_save_post_translations().
 * Ohne Polylang bleibt die Seite ohne Sprache; der Import meldet einen Hinweis.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sprachkürzel einer Seite aus dem Seiten-JSON ('' = ohne Sprache).
 *
 * @param array $seite Seiten-JSON.
 * @return string
 */
function bsi_sprache_von( $seite ) {
	return isset( $seite['sprache'] ) && is_string( $seite['sprache'] ) ? $seite['sprache'] : '';
}

/**
 * Ist Polylang mit den benötigten Funktionen aktiv?
 *
 * @return bool
 */
function bsi_sprache_polylang_aktiv() {
	return function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' ) && function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_languages_list' );
}

/**
 * Prüft Sprache und Übersetzungsbezug einer Seite gegen die Importdaten.
 *
 * Fehler: ungültiges Kürzel, Übersetzung ohne eigene Sprache, Bezug auf unbekannte Seite,
 * auf eine Seite ohne Sprache oder mit gleicher Sprache, Ketten (Original ist selbst eine
 * Übersetzung) und bei aktivem Polylang eine dort nicht angelegte Sprache.
 *
 * @param array $seite Seiten-JSON.
 * @param array $daten Importdaten.
 * @return array{fehler: string[], hinweise: string[]}
 */
function bsi_sprache_pruefe( $seite, $daten ) {
	$aus     = array(
		'fehler'   => array(),
		'hinweise' => array(),
	);
	$sprache = bsi_sprache_von( $seite );
	$hat_s   = array_key_exists( 'sprache', $seite );
	$bezug   = isset( $seite['uebersetzung_von'] ) ? $seite['uebersetzung_von'] : null;
	if ( $hat_s && ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $sprache ) ) {
		$aus['fehler'][] = 'Sprache: Kürzel ungültig (z. B. de, en, pt_BR).';
		return $aus;
	}
	if ( null !== $bezug ) {
		if ( ! is_string( $bezug ) || '' === $bezug ) {
			$aus['fehler'][] = 'uebersetzung_von: page_id als Text erwartet.';
		} elseif ( '' === $sprache ) {
			$aus['fehler'][] = 'uebersetzung_von ohne eigene Sprache (Schlüssel sprache fehlt).';
		} elseif ( empty( $daten['seiten'][ $bezug ] ) ) {
			$aus['fehler'][] = "uebersetzung_von: Seite {$bezug} ist nicht in den Daten.";
		} else {
			$original = $daten['seiten'][ $bezug ];
			if ( '' === bsi_sprache_von( $original ) ) {
				$aus['fehler'][] = "uebersetzung_von: Seite {$bezug} hat keine Sprache.";
			} elseif ( bsi_sprache_von( $original ) === $sprache ) {
				$aus['fehler'][] = "uebersetzung_von: Seite {$bezug} hat dieselbe Sprache {$sprache}.";
			} elseif ( isset( $original['uebersetzung_von'] ) ) {
				$aus['fehler'][] = "uebersetzung_von: Seite {$bezug} ist selbst eine Übersetzung; auf die Originalseite verweisen.";
			}
		}
	}
	if ( '' === $sprache ) {
		return $aus;
	}
	if ( bsi_sprache_polylang_aktiv() ) {
		$vorhanden = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		if ( ! in_array( $sprache, $vorhanden, true ) ) {
			$aus['fehler'][] = "Sprache {$sprache} ist in Polylang nicht angelegt (Sprachen → Sprachen).";
		}
	} else {
		$aus['hinweise'][] = "Sprache {$sprache}: Polylang ist nicht aktiv, die Seite wird ohne Sprache angelegt.";
	}
	$pfad = bsi_import_pfad( $seite );
	foreach ( $daten['seiten'] as $id => $andere ) {
		if ( (string) $id !== (string) $seite['page_id'] && bsi_import_pfad( $andere ) === $pfad && bsi_sprache_von( $andere ) !== $sprache ) {
			$aus['hinweise'][] = "Pfad /{$pfad} gibt es auch in Sprache " . bsi_sprache_von( $andere ) . ': Polylang ohne gemeinsame Slugs hängt -2 an; eigene Slugs je Sprache empfohlen.';
			break;
		}
	}
	return $aus;
}

/**
 * Setzt die Sprache der importierten Seite und verknüpft alle Seiten derselben
 * Übersetzungsgruppe, die bereits importiert sind (Original und Übersetzungen).
 *
 * @param string $page_id Kennung.
 * @param int    $post_id Post-ID der importierten Seite.
 * @param array  $daten   Importdaten.
 * @param array  $erg     Ergebnis, per Referenz (Hinweise).
 */
function bsi_sprache_setzen( $page_id, $post_id, $daten, &$erg ) {
	$seite   = $daten['seiten'][ $page_id ];
	$sprache = bsi_sprache_von( $seite );
	if ( '' === $sprache ) {
		return;
	}
	if ( ! bsi_sprache_polylang_aktiv() ) {
		$erg['hinweise'][] = "Sprache {$sprache} nicht gesetzt: Polylang ist nicht aktiv.";
		return;
	}
	pll_set_post_language( (int) $post_id, $sprache );
	$wurzel = isset( $seite['uebersetzung_von'] ) ? (string) $seite['uebersetzung_von'] : (string) $page_id;
	$gruppe = array();
	foreach ( $daten['seiten'] as $id => $kandidat ) {
		$id = (string) $id;
		if ( $id !== $wurzel && ( ! isset( $kandidat['uebersetzung_von'] ) || (string) $kandidat['uebersetzung_von'] !== $wurzel ) ) {
			continue;
		}
		$s = bsi_sprache_von( $kandidat );
		$p = bsi_import_finde_seite( $id );
		if ( '' === $s || ! $p ) {
			continue;
		}
		if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $p ) !== $s ) {
			$erg['hinweise'][] = "Übersetzung {$id} hat in WordPress nicht die Sprache {$s}; bitte neu importieren.";
			continue;
		}
		$gruppe[ $s ] = (int) $p;
	}
	if ( count( $gruppe ) < 2 ) {
		$erg['hinweise'][] = "Sprache {$sprache} gesetzt" . ( isset( $seite['uebersetzung_von'] ) ? '; Verknüpfung folgt mit dem Import der Originalseite.' : '.' );
		return;
	}
	$vorhanden = array_map( 'intval', (array) pll_get_post_translations( (int) $post_id ) );
	pll_save_post_translations( array_merge( $vorhanden, $gruppe ) );
	ksort( $gruppe );
	$erg['hinweise'][] = 'Sprache ' . $sprache . ' gesetzt, Übersetzungen verknüpft: ' . implode( ', ', array_keys( $gruppe ) ) . '.';
}
