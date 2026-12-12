<?php
/**
 * Beiträge und Portfolio-Einträge mit HTML-Inhalt (ab 1.9.0, Importdaten-Schlüssel „beitraege“).
 *
 * Für News, Fachbeiträge und Stellenanzeigen, deren Inhalt als HTML (Block „Individuelles HTML“)
 * gepflegt wird, nicht im BeBuilder. Neue Einträge legt der Import als Entwurf an (Meta
 * <praefix>_beitrag_id); veröffentlicht werden sie ab 2.0.0 im Durchgang. Ist ein Eintrag veröffentlicht
 * oder nennt er „wp_id“ (bestehender Beitrag), gilt der Ablauf „Änderungsentwurf“ (inc/aenderung.php).
 *
 * Eintrag: typ (post|portfolio), titel, slug, inhalt (HTML), optional auszug, begriffe
 * (Taxonomie → Slugs vorhandener Begriffe), bild (medien:<kennung> oder /wp-content/uploads/…),
 * seo (title, description, keyword, og_title, og_description, index), wp_id und stand.
 * Begriffe werden nicht angelegt; unbekannte Begriffe sind ein Fehler der Vorprüfung.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Beitragseinträge der Importdaten.
 *
 * @return array<string, array>
 */
function bsi_beitr_daten() {
	$daten = bsi_gen_daten();
	return $daten && isset( $daten['beitraege'] ) && is_array( $daten['beitraege'] ) ? $daten['beitraege'] : array();
}

/**
 * Sucht den vom Import angelegten Beitrag zu einer Kennung (ohne Papierkorb).
 *
 * @param string $kennung Kennung.
 * @return int Post-ID oder 0.
 */
function bsi_beitr_finde( $kennung ) {
	return bsi_import_finde( array( 'post', 'portfolio' ), bsi_meta( 'beitrag_id' ), $kennung );
}

/**
 * Anhang-ID eines Bildwerts: medien:<kennung>, /wp-content/uploads/… oder leer (kein Bild).
 *
 * @param mixed $bild Bildwert.
 * @return int 0 ohne Bild oder wenn nicht auflösbar.
 */
function bsi_beitr_bild_id( $bild ) {
	if ( null === $bild || '' === $bild ) {
		return 0;
	}
	$kennung = bsi_gen_medium( $bild );
	if ( '' !== $kennung ) {
		return '!' === $kennung ? 0 : bsi_import_finde( 'attachment', bsi_meta( 'medien_id' ), $kennung );
	}
	if ( is_string( $bild ) && preg_match( '~^/wp-content/uploads/[^?#"<>]+$~', $bild ) ) {
		return (int) attachment_url_to_postid( home_url( $bild ) );
	}
	return 0;
}

/**
 * Prüft einen Beitragseintrag (Datenfehler und Voraussetzungen, schreibt nichts).
 *
 * @param string $kennung Kennung.
 * @param mixed  $b       Eintrag.
 * @return array{fehler: string[], hinweise: string[]}
 */
function bsi_beitr_pruefe( $kennung, $b ) {
	$erg = array(
		'fehler'   => array(),
		'hinweise' => array(),
	);
	$f   = function ( $text ) use ( &$erg, $kennung ) {
		$erg['fehler'][] = "Beitrag {$kennung}: {$text}";
	};
	if ( ! is_array( $b ) ) {
		$f( 'Objekt erwartet.' );
		return $erg;
	}
	$erlaubt = array( 'typ', 'titel', 'slug', 'inhalt', 'auszug', 'begriffe', 'bild', 'seo', 'wp_id', 'stand' );
	foreach ( array_diff( array_keys( $b ), $erlaubt ) as $k ) {
		$f( "unbekannter Schlüssel {$k}." );
	}
	$typ = isset( $b['typ'] ) ? (string) $b['typ'] : '';
	if ( ! in_array( $typ, array( 'post', 'portfolio' ), true ) ) {
		$f( 'typ muss post oder portfolio sein.' );
	} elseif ( ! post_type_exists( $typ ) ) {
		$f( "Beitragstyp {$typ} ist in dieser Installation nicht registriert." );
	}
	if ( ! isset( $b['titel'] ) || ! is_string( $b['titel'] ) || '' === trim( $b['titel'] ) ) {
		$f( 'titel fehlt.' );
	}
	if ( empty( $b['wp_id'] ) && ( ! isset( $b['slug'] ) || ! is_string( $b['slug'] ) || ! preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $b['slug'] ) || strlen( $b['slug'] ) > 200 ) ) {
		$f( 'slug fehlt oder ungültig (a-z, 0-9, Bindestrich).' );
	}
	if ( ! isset( $b['inhalt'] ) || ! is_string( $b['inhalt'] ) || '' === trim( $b['inhalt'] ) ) {
		$f( 'inhalt fehlt.' );
	} elseif ( false !== strpos( $b['inhalt'], "\0" ) || ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $b['inhalt'], 'UTF-8' ) ) ) {
		$f( 'inhalt mit Nullbyte oder ungültigem UTF-8.' );
	}
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		$f( 'HTML-Inhalte brauchen die Berechtigung unfiltered_html (Administrator einer Einzelinstallation).' );
	}
	if ( isset( $b['auszug'] ) && ! is_string( $b['auszug'] ) ) {
		$f( 'auszug muss Text sein.' );
	}
	if ( isset( $b['begriffe'] ) ) {
		if ( ! is_array( $b['begriffe'] ) ) {
			$f( 'begriffe: Objekt Taxonomie → Liste von Slugs erwartet.' );
		} else {
			foreach ( $b['begriffe'] as $tax => $slugs ) {
				$tax = (string) $tax;
				if ( ! taxonomy_exists( $tax ) || ( '' !== $typ && ! is_object_in_taxonomy( $typ, $tax ) ) ) {
					$f( "Taxonomie {$tax} gibt es für {$typ} nicht." );
					continue;
				}
				foreach ( (array) $slugs as $slug ) {
					if ( ! is_string( $slug ) || ! term_exists( $slug, $tax ) ) {
						$f( "Begriff {$tax}/" . ( is_string( $slug ) ? $slug : '?' ) . ' fehlt (wird nicht angelegt).' );
					}
				}
			}
		}
	}
	if ( isset( $b['bild'] ) && '' !== $b['bild'] && null !== $b['bild'] ) {
		$kennung_bild = bsi_gen_medium( $b['bild'] );
		if ( '!' === $kennung_bild ) {
			$f( "bild {$b['bild']}: Medium nicht in der Projektkonfiguration (medien)." );
		} elseif ( '' !== $kennung_bild ) {
			if ( ! bsi_beitr_bild_id( $b['bild'] ) ) {
				$erg['hinweise'][] = "Beitrag {$kennung}: Medium {$kennung_bild} noch nicht in der Mediathek (Geteilte Inhalte); Beitragsbild folgt nach erneutem Import.";
			}
		} elseif ( ! is_string( $b['bild'] ) || ! preg_match( '~^/wp-content/uploads/[^?#"<>]+$~', $b['bild'] ) ) {
			$f( 'bild: medien:<kennung> oder /wp-content/uploads/… erwartet.' );
		} elseif ( ! bsi_beitr_bild_id( $b['bild'] ) ) {
			$f( "bild {$b['bild']}: keine Mediendatei mit dieser Adresse." );
		}
	}
	if ( isset( $b['seo'] ) ) {
		if ( ! is_array( $b['seo'] ) ) {
			$f( 'seo: Objekt erwartet.' );
		} else {
			foreach ( $b['seo'] as $k => $v ) {
				if ( ! in_array( $k, array( 'title', 'description', 'keyword', 'og_title', 'og_description', 'index' ), true ) ) {
					$f( "seo: unbekannter Schlüssel {$k}." );
				} elseif ( 'index' === $k ? ! ( is_bool( $v ) || null === $v ) : ! is_string( $v ) ) {
					$f( "seo.{$k}: " . ( 'index' === $k ? 'true, false oder null erwartet.' : 'Text erwartet.' ) );
				}
			}
		}
	}
	$erg['hinweise'] = array_merge( $erg['hinweise'], bsi_import_seo_pruefe()['hinweise'] );
	return $erg;
}

/**
 * Zustand eines neuen Beitragseintrags (nicht im Ablauf „Änderungsentwurf“).
 *
 * @param string $kennung Kennung.
 * @param array  $b       Eintrag.
 * @return array{post_id: int, zustand: string}
 */
function bsi_beitr_status( $kennung, $b ) {
	$id = bsi_beitr_finde( $kennung );
	if ( ! $id ) {
		return array(
			'post_id' => 0,
			'zustand' => 'neu',
		);
	}
	if ( ! bsi_aend_vergleich( bsi_aend_soll( 'beitrag', $b ), $id ) && get_post_field( 'post_name', $id ) === (string) $b['slug'] ) {
		$zustand = 'aktuell';
	} elseif ( bsi_aend_entwurf_hash( $id ) !== (string) get_post_meta( $id, bsi_meta( 'entwurf_hash' ), true ) ) {
		$zustand = 'von_hand_geaendert';
	} else {
		$zustand = 'daten_geaendert';
	}
	return array(
		'post_id' => $id,
		'zustand' => $zustand,
	);
}

/**
 * Legt einen neuen Beitrag als Entwurf an oder aktualisiert den vom Import angelegten Entwurf.
 *
 * @param string $kennung  Kennung.
 * @param array  $optionen ueberschreiben.
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_beitr_schreiben( $kennung, $optionen ) {
	$erg   = array(
		'ok'        => false,
		'meldungen' => array(),
		'hinweise'  => array(),
		'post_id'   => 0,
	);
	$liste = bsi_beitr_daten();
	if ( ! isset( $liste[ $kennung ] ) ) {
		$erg['meldungen'][] = 'Eintrag nicht in den Importdaten gefunden.';
		return $erg;
	}
	$b = $liste[ $kennung ];
	if ( bsi_aend_zustaendig( 'beitrag', $kennung, $b ) ) {
		return bsi_aend_entwurf( 'beitrag', $kennung, $optionen );
	}
	$p = bsi_beitr_pruefe( $kennung, $b );
	if ( $p['fehler'] ) {
		$erg['meldungen'] = $p['fehler'];
		return $erg;
	}
	$erg['hinweise'] = $p['hinweise'];
	$st              = bsi_beitr_status( $kennung, $b );
	if ( 'aktuell' === $st['zustand'] ) {
		$erg['ok']          = true;
		$erg['post_id']     = $st['post_id'];
		$erg['meldungen'][] = 'Unverändert: Entwurf entspricht den Daten.';
		return $erg;
	}
	if ( 'von_hand_geaendert' === $st['zustand'] && empty( $optionen['ueberschreiben'] ) ) {
		$erg['meldungen'][] = 'Der Entwurf wurde von Hand bearbeitet. Abbruch; zum Ersetzen „Überschreiben“ wählen.';
		$erg['post_id']     = $st['post_id'];
		return $erg;
	}
	$id = $st['post_id'];
	if ( ! $id ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => (string) $b['typ'],
					'post_status' => 'draft',
					'post_title'  => (string) $b['titel'],
					'post_name'   => (string) $b['slug'],
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			$erg['meldungen'][] = 'Beitrag konnte nicht angelegt werden: ' . $id->get_error_message();
			return $erg;
		}
		update_post_meta( $id, bsi_meta( 'beitrag_id' ), $kennung );
	} elseif ( 'draft' !== get_post_status( $id ) ) {
		$erg['meldungen'][] = 'Der Beitrag ist kein Entwurf mehr; Änderungen laufen über einen Änderungsentwurf.';
		return $erg;
	} elseif ( get_post_field( 'post_name', $id ) !== (string) $b['slug'] ) {
		wp_update_post(
			array(
				'ID'        => (int) $id,
				'post_name' => (string) $b['slug'],
			)
		);
	}
	if ( ! bsi_aend_felder_schreiben( 'beitrag', $b, $id, null, $erg ) ) {
		$erg['post_id'] = $id;
		return $erg;
	}
	update_post_meta( $id, bsi_meta( 'entwurf_hash' ), bsi_aend_entwurf_hash( $id ) );
	update_post_meta( $id, bsi_meta( 'stand' ), bsi_aend_stand( $id ) );
	$erg['ok']          = true;
	$erg['post_id']     = $id;
	$erg['meldungen'][] = $st['post_id'] ? 'Entwurf aktualisiert.' : 'Als Entwurf angelegt. Vorschau prüfen, dann veröffentlichen (Durchgang, Schritt 3).';
	return $erg;
}
