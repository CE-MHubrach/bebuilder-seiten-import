<?php
/**
 * Änderungen an bestehenden Inhalten (ab 1.9.0).
 *
 * Betrifft Einträge, deren Ziel in WordPress schon existiert und live ist: Seiten und
 * Templates mit „wp_id“ (Bestand einer laufenden Website), Beiträge mit „wp_id“ sowie
 * vom Import angelegte Seiten („aufbau“) und Beiträge, die inzwischen veröffentlicht sind.
 * Der Import ändert das Original nie direkt: Er legt einen Änderungsentwurf an (eigener
 * Beitrag im Status Entwurf, Meta <praefix>_entwurf_von). Erst der Knopf „Änderung
 * veröffentlichen“ überträgt den geprüften Entwurf auf das Original; der Stand davor
 * bleibt in <praefix>_bestand_vorher und lässt sich wiederherstellen.
 *
 * Schutz vor Handänderungen: Der Zustand eines Originals (Titel, Slug, Eltern, BeBuilder-
 * Aufbau, Inhalt, Auszug, Begriffe, Beitragsbild, SEO-Felder) ergibt eine Prüfsumme („Stand“).
 * Entwurf und Veröffentlichung sind nur erlaubt, wenn der Live-Stand dem Stand in den Daten
 * (aus dem Inhalte-Export) oder dem Stand nach der letzten Veröffentlichung durch den Import
 * entspricht. Sonst wurde live von Hand geändert: erst exportieren und die Daten abgleichen.
 * Originale im Status Entwurf oder ausstehend werden direkt aktualisiert (gleicher Schutz).
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Beitragstypen, die als Bestand gepflegt werden dürfen.
 *
 * @return string[]
 */
function bsi_aend_typen() {
	return array( 'page', 'template', 'post', 'portfolio' );
}

/**
 * Status, in denen ein Original als live gilt (Änderung nur über Änderungsentwurf).
 *
 * @return string[]
 */
function bsi_aend_live_status() {
	return array( 'publish', 'private', 'future' );
}

/**
 * Meta-Schlüssel, die beim Anlegen eines Änderungsentwurfs nicht vom Original kopiert werden
 * (Aufbau, abgeleitete Daten, Revisionen, Bearbeitungssperren, Template-Bedingungen, eigene Schlüssel).
 *
 * @param string $schluessel Meta-Schlüssel.
 * @return bool
 */
function bsi_aend_meta_kopieren( $schluessel ) {
	$nie   = array( 'mfn-page-items', 'mfn-builder-preview', 'mfn-page-items-seo', 'mfn-page-object', 'mfn-page-local-style', 'mfn-builder-preview-local-style', 'mfn-builder-revision-update', 'mfn-builder-revision-autosave', 'mfn-page-items-backup', 'mfn_template_conditions', 'mfn_publication_options', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_thumbnail_id' );
	$eigen = (string) bsi_projekt( 'meta_praefix', '_bsi' ) . '_';
	return ! in_array( $schluessel, $nie, true ) && 0 !== strpos( $schluessel, $eigen ) && 0 !== strpos( $schluessel, '_yoast_wpseo_' ) && 0 !== strpos( $schluessel, 'rank_math_' );
}

/**
 * SEO-Felder des konfigurierten SEO-Plugins: Datenschlüssel → Meta-Schlüssel.
 *
 * @return array<string,string>
 */
function bsi_aend_seo_schluessel() {
	if ( 'yoast' === bsi_import_seo_plugin() ) {
		return array(
			'title'          => '_yoast_wpseo_title',
			'description'    => '_yoast_wpseo_metadesc',
			'keyword'        => '_yoast_wpseo_focuskw',
			'og_title'       => '_yoast_wpseo_opengraph-title',
			'og_description' => '_yoast_wpseo_opengraph-description',
			'index'          => '_yoast_wpseo_meta-robots-noindex',
		);
	}
	return array(
		'title'          => 'rank_math_title',
		'description'    => 'rank_math_description',
		'keyword'        => 'rank_math_focus_keyword',
		'og_title'       => 'rank_math_facebook_title',
		'og_description' => 'rank_math_facebook_description',
		'index'          => 'rank_math_robots',
	);
}

/**
 * SEO-Werte eines Beitrags in Datenform: Texte als String, index true (index), false (noindex)
 * oder null (Vorgabe des SEO-Plugins, kein eigener Wert).
 *
 * @param int $post_id Post-ID.
 * @return array
 */
function bsi_aend_seo_lesen( $post_id ) {
	$aus = array();
	foreach ( bsi_aend_seo_schluessel() as $k => $meta ) {
		$wert = get_post_meta( $post_id, $meta, true );
		if ( 'index' !== $k ) {
			$aus[ $k ] = is_scalar( $wert ) ? (string) $wert : '';
			continue;
		}
		if ( 'yoast' === bsi_import_seo_plugin() ) {
			$aus[ $k ] = '1' === (string) $wert ? false : ( '2' === (string) $wert ? true : null );
		} else {
			$liste     = is_array( $wert ) ? $wert : array();
			$aus[ $k ] = in_array( 'noindex', $liste, true ) ? false : ( in_array( 'index', $liste, true ) ? true : null );
		}
	}
	return $aus;
}

/**
 * Schreibt die SEO-Felder, die ein Eintrag nennt. Fehlende Schlüssel bleiben unverändert;
 * leerer Text löscht den Wert; index null entfernt den eigenen Wert (Vorgabe des SEO-Plugins).
 *
 * @param int   $post_id Post-ID.
 * @param array $seo     SEO-Daten des Eintrags.
 */
function bsi_aend_seo_schreiben( $post_id, $seo ) {
	if ( ! is_array( $seo ) ) {
		return;
	}
	foreach ( bsi_aend_seo_schluessel() as $k => $meta ) {
		if ( ! array_key_exists( $k, $seo ) ) {
			continue;
		}
		if ( 'index' === $k ) {
			if ( 'yoast' === bsi_import_seo_plugin() ) {
				if ( null === $seo[ $k ] ) {
					delete_post_meta( $post_id, $meta );
				} else {
					update_post_meta( $post_id, $meta, true === $seo[ $k ] ? '2' : '1' );
				}
				continue;
			}
			$liste = get_post_meta( $post_id, $meta, true );
			$liste = array_values( array_diff( is_array( $liste ) ? $liste : array(), array( 'index', 'noindex' ) ) );
			if ( null !== $seo[ $k ] ) {
				array_unshift( $liste, true === $seo[ $k ] ? 'index' : 'noindex' );
			}
			if ( $liste ) {
				update_post_meta( $post_id, $meta, $liste );
			} else {
				delete_post_meta( $post_id, $meta );
			}
			continue;
		}
		$text = sanitize_text_field( (string) $seo[ $k ] );
		if ( '' === $text ) {
			delete_post_meta( $post_id, $meta );
		} else {
			update_post_meta( $post_id, $meta, $text );
		}
	}
}

/**
 * Taxonomien, deren Begriffe zum Zustand eines Beitragstyps gehören (öffentlich, ohne Formate und Sprachen).
 *
 * @param string $typ Beitragstyp.
 * @return string[]
 */
function bsi_aend_taxonomien( $typ ) {
	$aus = array();
	foreach ( get_object_taxonomies( $typ, 'objects' ) as $name => $tax ) {
		if ( ! empty( $tax->public ) && ! in_array( $name, array( 'post_format', 'language', 'post_translations', 'term_language', 'term_translations' ), true ) ) {
			$aus[] = (string) $name;
		}
	}
	sort( $aus );
	return $aus;
}

/**
 * Begriffe eines Beitrags je Taxonomie (Slugs, sortiert).
 *
 * @param WP_Post $post Beitrag.
 * @return array<string,string[]>
 */
function bsi_aend_begriffe( $post ) {
	$aus = array();
	foreach ( bsi_aend_taxonomien( $post->post_type ) as $tax ) {
		$slugs = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'slugs' ) );
		$slugs = is_wp_error( $slugs ) ? array() : array_map( 'strval', $slugs );
		sort( $slugs );
		$aus[ $tax ] = $slugs;
	}
	return $aus;
}

/**
 * IDs vorhandener Begriffe zu Slugs (unbekannte entfallen; es werden keine Begriffe angelegt).
 *
 * @param string[] $slugs Slugs.
 * @param string   $tax   Taxonomie.
 * @return int[]
 */
function bsi_aend_begriff_ids( $slugs, $tax ) {
	$ids = array();
	foreach ( (array) $slugs as $slug ) {
		$term = get_term_by( 'slug', (string) $slug, $tax );
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		}
	}
	return $ids;
}

/**
 * Zustand eines Beitrags: alle Felder, die der Import pflegt oder deren Änderung von Hand
 * eine Übernahme verhindern soll. Grundlage der Prüfsumme „Stand“.
 *
 * @param int $post_id Post-ID.
 * @return array|null
 */
function bsi_aend_zustand( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}
	$seo = array();
	foreach ( bsi_aend_seo_schluessel() as $k => $meta ) {
		$seo[ $k ] = (string) maybe_serialize( get_post_meta( $post->ID, $meta, true ) );
	}
	return array(
		'typ'      => (string) $post->post_type,
		'titel'    => (string) $post->post_title,
		'slug'     => (string) $post->post_name,
		'eltern'   => (int) $post->post_parent,
		'aufbau'   => (string) maybe_serialize( get_post_meta( $post->ID, 'mfn-page-items', true ) ),
		'inhalt'   => (string) $post->post_content,
		'auszug'   => (string) $post->post_excerpt,
		'begriffe' => bsi_aend_begriffe( $post ),
		'bild'     => max( 0, (int) get_post_thumbnail_id( $post ) ),
		'seo'      => $seo,
	);
}

/**
 * Prüfsumme des Zustands („Stand“), wie sie der Inhalte-Export liefert.
 *
 * @param int $post_id Post-ID.
 * @return string 32 Hex-Zeichen oder '' ohne Beitrag.
 */
function bsi_aend_stand( $post_id ) {
	$z = bsi_aend_zustand( $post_id );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- deterministische Prüfsumme über einfache Werte.
	return null === $z ? '' : md5( serialize( $z ) );
}

/**
 * BeBuilder-Wert, wie BeTheme ihn mit der eingestellten Speicherart ablegt (für Vergleiche).
 *
 * @param array $items BeBuilder-Array.
 * @return string
 */
function bsi_aend_aufbau_kodiert( $items ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- BeTheme-Speicherformat.
	$wert = serialize( $items );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- BeTheme-Speicherformat "encode".
	return 'encode' === bsi_import_speicherart() ? base64_encode( $wert ) : $wert;
}

/**
 * Inhalt eines Beitrags wie gespeichert: HTML ohne Blockkommentar wird als Block „Individuelles HTML“ eingefasst.
 *
 * @param string $html Inhalt aus den Daten.
 * @return string
 */
function bsi_aend_beitrag_inhalt( $html ) {
	$html = (string) $html;
	return 0 === strpos( ltrim( $html ), '<!-- wp:' ) ? $html : "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/**
 * Ziel eines Eintrags im Ablauf „Änderungsentwurf“: wp_id oder der vom Import angelegte, inzwischen
 * live geschaltete Beitrag (Seiten nur mit „aufbau“). 0, wenn der Eintrag nicht in diesen Ablauf gehört.
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @param array  $eintrag Daten.
 * @return int
 */
function bsi_aend_ziel_id( $art, $kennung, $eintrag ) {
	if ( ! empty( $eintrag['wp_id'] ) ) {
		return (int) $eintrag['wp_id'];
	}
	if ( 'seite' === $art ) {
		if ( ! isset( $eintrag['aufbau'] ) ) {
			return 0;
		}
		$id = bsi_import_finde_seite( $kennung );
		return $id && in_array( get_post_status( $id ), bsi_aend_live_status(), true ) && ! bsi_import_beschreibbar( $id ) ? $id : 0;
	}
	$id = bsi_beitr_finde( $kennung );
	return $id && in_array( get_post_status( $id ), bsi_aend_live_status(), true ) ? $id : 0;
}

/**
 * Gehört der Eintrag in den Ablauf „Änderungsentwurf“?
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @param array  $eintrag Daten.
 * @return bool
 */
function bsi_aend_zustaendig( $art, $kennung, $eintrag ) {
	return ! empty( $eintrag['wp_id'] ) || bsi_aend_ziel_id( $art, $kennung, $eintrag ) > 0;
}

/**
 * Sucht den Änderungsentwurf zu einem Original.
 *
 * @param int $ziel Post-ID des Originals.
 * @return int Post-ID oder 0.
 */
function bsi_aend_finde_entwurf( $ziel ) {
	$post = get_post( $ziel );
	if ( ! $post ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => $post->post_type,
			'post_status'    => 'draft',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => bsi_meta( 'entwurf_von' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- einmaliger Admin-Aufruf.
			'meta_value'     => (string) (int) $ziel, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmaliger Admin-Aufruf.
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Aufbau eines Eintrags mit aufgelösten Medienverweisen (ohne SEO-Text, schreibt nichts).
 *
 * @param array $eintrag Seiten-JSON mit „aufbau“.
 * @return array{items: array, fehler: string[], hinweise: string[]}
 */
function bsi_aend_aufbau_aufgeloest( $eintrag ) {
	$bericht = bsi_gen_bericht();
	bsi_gen_aufbau_pruefen( $eintrag['aufbau'], $bericht );
	$items = $eintrag['aufbau'];
	if ( ! $bericht['fehler'] ) {
		bsi_gen_medien_rueckruf( 'bsi_medien_pfad' );
		$items = bsi_gen_aufbau_medien( $items, $bericht );
		bsi_gen_medien_rueckruf( false );
	}
	return array(
		'items'    => is_array( $items ) ? $items : array(),
		'fehler'   => $bericht['fehler'],
		'hinweise' => $bericht['hinweise'],
	);
}

/**
 * Erzeugt den vollständigen Generator-Bericht (Aufbau, flache Liste, SEO-Text) eines Seiteneintrags.
 *
 * @param array $eintrag Seiten-JSON.
 * @param array $daten   Importdaten.
 * @return array Bericht wie bsi_gen_seite.
 */
function bsi_aend_gen( $eintrag, $daten ) {
	bsi_gen_medien_rueckruf( 'bsi_medien_pfad' );
	$gen = bsi_gen_seite( $eintrag, isset( $daten['specs'] ) ? $daten['specs'] : array(), null, null );
	bsi_gen_medien_rueckruf( false );
	return $gen;
}

/**
 * Soll-Werte eines Eintrags (nur die Felder, die er pflegt), in der Form von bsi_aend_vergleich().
 * Für Seiten mit „sections“ entsteht der Aufbau mit dem Generator (zufällige UIDs) und wird
 * deshalb nicht verglichen; dieser Ablauf ist für „aufbau“ gedacht.
 *
 * @param string $art     seite oder beitrag.
 * @param array  $eintrag Daten.
 * @return array
 */
function bsi_aend_soll( $art, $eintrag ) {
	$soll = array();
	if ( 'seite' === $art ) {
		$soll['titel'] = (string) ( $eintrag['title'] ?? '' );
		if ( isset( $eintrag['aufbau'] ) && is_array( $eintrag['aufbau'] ) ) {
			$soll['aufbau'] = bsi_aend_aufbau_kodiert( bsi_aend_aufbau_aufgeloest( $eintrag )['items'] );
		}
	} else {
		$soll['titel']  = is_string( $eintrag['titel'] ?? null ) ? $eintrag['titel'] : '';
		$soll['inhalt'] = bsi_aend_beitrag_inhalt( is_string( $eintrag['inhalt'] ?? null ) ? $eintrag['inhalt'] : '' );
		if ( array_key_exists( 'auszug', $eintrag ) && is_string( $eintrag['auszug'] ) ) {
			$soll['auszug'] = $eintrag['auszug'];
		}
		if ( ! empty( $eintrag['begriffe'] ) && is_array( $eintrag['begriffe'] ) ) {
			$soll['begriffe'] = array();
			foreach ( $eintrag['begriffe'] as $tax => $slugs ) {
				$slugs = array_map( 'strval', (array) $slugs );
				sort( $slugs );
				$soll['begriffe'][ (string) $tax ] = $slugs;
			}
		}
		if ( array_key_exists( 'bild', $eintrag ) ) {
			$soll['bild'] = bsi_beitr_bild_id( $eintrag['bild'] );
		}
	}
	if ( isset( $eintrag['seo'] ) && is_array( $eintrag['seo'] ) ) {
		$soll['seo'] = array();
		foreach ( array_keys( bsi_aend_seo_schluessel() ) as $k ) {
			if ( array_key_exists( $k, $eintrag['seo'] ) ) {
				$wert              = $eintrag['seo'][ $k ];
				$soll['seo'][ $k ] = 'index' === $k ? ( is_bool( $wert ) ? $wert : null ) : sanitize_text_field( is_scalar( $wert ) ? (string) $wert : '' );
			}
		}
	}
	return $soll;
}

/**
 * Vergleicht Soll-Werte mit einem Beitrag.
 *
 * @param array $soll    bsi_aend_soll().
 * @param int   $post_id Post-ID.
 * @return string[] Namen der abweichenden Felder (leer = gleich).
 */
function bsi_aend_vergleich( $soll, $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return array( 'beitrag' );
	}
	$ist  = array(
		'titel'  => (string) $post->post_title,
		'aufbau' => (string) maybe_serialize( get_post_meta( $post->ID, 'mfn-page-items', true ) ),
		'inhalt' => (string) $post->post_content,
		'auszug' => (string) $post->post_excerpt,
		'bild'   => max( 0, (int) get_post_thumbnail_id( $post ) ),
	);
	$diff = array();
	foreach ( $soll as $k => $wert ) {
		if ( 'seo' === $k ) {
			$seo = bsi_aend_seo_lesen( $post->ID );
			foreach ( $wert as $sk => $sv ) {
				if ( $seo[ $sk ] !== $sv ) {
					$diff[] = 'seo.' . $sk;
				}
			}
		} elseif ( 'begriffe' === $k ) {
			$begriffe = bsi_aend_begriffe( $post );
			foreach ( $wert as $tax => $slugs ) {
				if ( ! isset( $begriffe[ $tax ] ) || $begriffe[ $tax ] !== $slugs ) {
					$diff[] = 'begriffe.' . $tax;
				}
			}
		} elseif ( $ist[ $k ] !== $wert ) {
			$diff[] = $k;
		}
	}
	return $diff;
}

/**
 * Prüfsumme des gepflegten Inhalts eines Entwurfs (Erkennung von Handänderungen im Entwurf).
 *
 * @param int $post_id Post-ID.
 * @return string
 */
function bsi_aend_entwurf_hash( $post_id ) {
	$z = bsi_aend_zustand( $post_id );
	if ( null === $z ) {
		return '';
	}
	unset( $z['slug'], $z['eltern'] );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- deterministische Prüfsumme.
	return md5( serialize( $z ) );
}

/**
 * Zustand eines Eintrags im Ablauf „Änderungsentwurf“ (schreibt nichts).
 *
 * Zustände: ziel_fehlt, aktuell, bereit (Entwurf anlegen), bereit_direkt (Original ist kein Live-Inhalt,
 * wird direkt aktualisiert), entwurf_veraltet, entwurf_von_hand, entwurf_bereit (zum Veröffentlichen),
 * live_geaendert (gesperrt, erst abgleichen).
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @param array  $eintrag Daten.
 * @return array{ziel: int, entwurf: int, zustand: string, unterschiede: string[], grund: string, stand: string, hat_vorher: bool}
 */
function bsi_aend_status( $art, $kennung, $eintrag ) {
	// Ab 2.0.0: beim Aufbau der Werkzeugseite (nichts wird geschrieben) je Eintrag nur einmal berechnen.
	if ( isset( $GLOBALS['bsi_status_zwischenspeicher'] ) && is_array( $GLOBALS['bsi_status_zwischenspeicher'] ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Schlüssel des Zwischenspeichers.
		$schluessel = $art . '|' . $kennung . '|' . md5( serialize( $eintrag ) );
		if ( ! isset( $GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ] ) ) {
			$GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ] = bsi_aend_status_berechnen( $art, $kennung, $eintrag );
		}
		return $GLOBALS['bsi_status_zwischenspeicher'][ $schluessel ];
	}
	return bsi_aend_status_berechnen( $art, $kennung, $eintrag );
}

/**
 * Berechnet den Zustand (siehe bsi_aend_status()).
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @param array  $eintrag Daten.
 * @return array
 */
function bsi_aend_status_berechnen( $art, $kennung, $eintrag ) {
	$erg  = array(
		'ziel'         => 0,
		'entwurf'      => 0,
		'zustand'      => 'ziel_fehlt',
		'unterschiede' => array(),
		'grund'        => '',
		'stand'        => '',
		'hat_vorher'   => false,
	);
	$ziel = bsi_aend_ziel_id( $art, $kennung, $eintrag );
	$post = $ziel ? get_post( $ziel ) : null;
	$erw  = 'seite' === $art ? array( 'page', 'template' ) : array( isset( $eintrag['typ'] ) ? (string) $eintrag['typ'] : '' );
	if ( ! $post || 'trash' === $post->post_status || 'auto-draft' === $post->post_status || ! in_array( $post->post_type, $erw, true ) ) {
		$erg['grund'] = sprintf( 'WordPress-ID %d nicht gefunden, im Papierkorb oder nicht vom Typ %s.', $ziel, implode( '/', $erw ) );
		return $erg;
	}
	$erg['ziel']         = $ziel;
	$erg['stand']        = bsi_aend_stand( $ziel );
	$erg['hat_vorher']   = is_array( get_post_meta( $ziel, bsi_meta( 'bestand_vorher' ), true ) );
	$soll                = bsi_aend_soll( $art, $eintrag );
	$erg['unterschiede'] = bsi_aend_vergleich( $soll, $ziel );
	$entwurf             = bsi_aend_finde_entwurf( $ziel );
	$erg['entwurf']      = $entwurf;
	if ( ! $erg['unterschiede'] ) {
		$erg['zustand'] = 'aktuell';
		$erg['grund']   = $entwurf ? 'Änderungsentwurf ist überflüssig; „Auswahl importieren …“ mit diesem Eintrag (oder „Alle Seiten und Beiträge …“) löscht ihn.' : '';
		return $erg;
	}
	$erlaubt = array_filter( array( isset( $eintrag['stand'] ) ? (string) $eintrag['stand'] : '', (string) get_post_meta( $ziel, bsi_meta( 'stand' ), true ) ) );
	if ( ! in_array( $erg['stand'], $erlaubt, true ) ) {
		$erg['zustand'] = 'live_geaendert';
		$erg['grund']   = 'In WordPress seit dem Datenstand geändert. Inhalte-Export herunterladen und die Daten abgleichen; erst dann ist eine Änderung möglich.';
		return $erg;
	}
	if ( ! in_array( $post->post_status, bsi_aend_live_status(), true ) ) {
		$erg['zustand'] = 'bereit_direkt';
		$erg['grund']   = 'Original ist nicht veröffentlicht (' . $post->post_status . ') und wird direkt aktualisiert.';
		return $erg;
	}
	if ( ! $entwurf ) {
		$erg['zustand'] = 'bereit';
		return $erg;
	}
	if ( bsi_aend_entwurf_hash( $entwurf ) !== (string) get_post_meta( $entwurf, bsi_meta( 'entwurf_hash' ), true ) ) {
		$erg['zustand'] = 'entwurf_von_hand';
		$erg['grund']   = 'Der Änderungsentwurf wurde von Hand bearbeitet. Änderungen in die Daten übernehmen oder den Entwurf mit „Überschreiben“ neu erzeugen.';
		return $erg;
	}
	$erg['zustand'] = bsi_aend_vergleich( $soll, $entwurf ) ? 'entwurf_veraltet' : 'entwurf_bereit';
	return $erg;
}

/**
 * Vorprüfung eines Eintrags im Ablauf „Änderungsentwurf“ (Datenfehler, schreibt nichts).
 *
 * @param string $art     seite oder beitrag.
 * @param string $kennung Kennung.
 * @param array  $eintrag Daten.
 * @param array  $daten   Importdaten.
 * @return array{fehler: string[], hinweise: string[], gen: array|null}
 */
function bsi_aend_vorpruefung( $art, $kennung, $eintrag, $daten ) {
	$erg = array(
		'fehler'   => array(),
		'hinweise' => array(),
		'gen'      => null,
	);
	if ( 'seite' === $art ) {
		if ( ! isset( $eintrag['aufbau'] ) ) {
			$erg['fehler'][] = 'Bestehende Seiten und Templates (wp_id) brauchen „aufbau“; „sections“ ist dafür nicht vorgesehen.';
			return $erg;
		}
		$gen             = bsi_import_vorpruefung( $eintrag, $daten );
		$erg['fehler']   = $gen['fehler'];
		$erg['hinweise'] = $gen['hinweise'];
		$erg['gen']      = $gen;
	} else {
		$p               = bsi_beitr_pruefe( $kennung, $eintrag );
		$erg['fehler']   = $p['fehler'];
		$erg['hinweise'] = $p['hinweise'];
	}
	if ( ! empty( $eintrag['wp_id'] ) && ( ! isset( $eintrag['stand'] ) || ! preg_match( '/^[0-9a-f]{32}$/', (string) $eintrag['stand'] ) ) ) {
		$erg['fehler'][] = 'Mit wp_id ist „stand“ Pflicht (32 Hex-Zeichen aus dem Inhalte-Export).';
	}
	return $erg;
}

/**
 * Schreibt die gepflegten Felder eines Eintrags in einen Beitrag (Entwurf oder Original).
 * Reihenfolge: zuerst Beitragsfelder (wp_update_post, löst Hooks aus), dann Meta, dann Rücklesen.
 *
 * @param string $art     seite oder beitrag.
 * @param array  $eintrag Daten.
 * @param int    $post_id Ziel.
 * @param array  $gen     Generator-Bericht (Seiten) oder null.
 * @param array  $erg     Ergebnis, per Referenz.
 * @return bool
 */
function bsi_aend_felder_schreiben( $art, $eintrag, $post_id, $gen, &$erg ) {
	$soll   = bsi_aend_soll( $art, $eintrag );
	$update = array(
		'ID'         => (int) $post_id,
		'post_title' => $soll['titel'],
	);
	if ( 'beitrag' === $art ) {
		$update['post_content'] = $soll['inhalt'];
		if ( isset( $soll['auszug'] ) ) {
			$update['post_excerpt'] = $soll['auszug'];
		}
	}
	$r = wp_update_post( wp_slash( $update ), true );
	if ( is_wp_error( $r ) ) {
		$erg['meldungen'][] = 'Speichern fehlgeschlagen: ' . $r->get_error_message();
		return false;
	}
	if ( 'seite' === $art && null !== $gen ) {
		if ( ! bsi_import_schreibe( $post_id, $gen, $erg ) ) {
			$erg['meldungen'][] = 'Rücklesen fehlgeschlagen: gespeicherter Aufbau weicht ab. Bitte melden.';
			return false;
		}
	}
	if ( 'beitrag' === $art ) {
		foreach ( isset( $soll['begriffe'] ) ? $soll['begriffe'] : array() as $tax => $slugs ) {
			// Vorhandene Begriffe über ihre ID setzen: wp_set_object_terms legt unbekannte Namen sonst neu an.
			$term_ids = array();
			foreach ( $slugs as $slug ) {
				$term = get_term_by( 'slug', $slug, $tax );
				if ( ! $term ) {
					$erg['meldungen'][] = "Begriff {$tax}/{$slug} fehlt (wird nicht angelegt).";
					return false;
				}
				$term_ids[] = (int) $term->term_id;
			}
			$t = wp_set_object_terms( $post_id, $term_ids, $tax, false );
			if ( is_wp_error( $t ) ) {
				$erg['meldungen'][] = "Begriffe {$tax}: " . $t->get_error_message();
				return false;
			}
		}
		if ( isset( $soll['bild'] ) ) {
			if ( $soll['bild'] ) {
				set_post_thumbnail( $post_id, $soll['bild'] );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}
	}
	bsi_aend_seo_schreiben( $post_id, isset( $eintrag['seo'] ) ? $eintrag['seo'] : array() );
	clean_post_cache( $post_id );
	$diff = bsi_aend_vergleich( $soll, $post_id );
	if ( $diff ) {
		$erg['meldungen'][] = 'Nach dem Speichern weichen ab: ' . implode( ', ', $diff ) . ' (Hook eines Themes oder Plugins?). Bitte prüfen.';
		return false;
	}
	return true;
}

/**
 * Legt den Änderungsentwurf an oder aktualisiert ihn; bei Originalen, die nicht live sind,
 * wird das Original direkt aktualisiert (Stand davor wird gesichert).
 *
 * @param string $art      seite oder beitrag.
 * @param string $kennung  Kennung.
 * @param array  $optionen ueberschreiben, version_ok.
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_aend_entwurf( $art, $kennung, $optionen ) {
	$erg     = array(
		'ok'        => false,
		'meldungen' => array(),
		'hinweise'  => array(),
		'post_id'   => 0,
	);
	$daten   = bsi_gen_daten();
	$liste   = 'seite' === $art ? 'seiten' : 'beitraege';
	$eintrag = isset( $daten[ $liste ][ $kennung ] ) ? $daten[ $liste ][ $kennung ] : null;
	if ( ! $eintrag ) {
		$erg['meldungen'][] = 'Eintrag nicht in den Importdaten gefunden.';
		return $erg;
	}
	if ( 'seite' === $art ) {
		$fehler = bsi_import_betheme_fehler( $optionen );
		if ( '' !== $fehler ) {
			$erg['meldungen'][] = $fehler;
			return $erg;
		}
	}
	$vor = bsi_aend_vorpruefung( $art, $kennung, $eintrag, $daten );
	if ( $vor['fehler'] ) {
		$erg['meldungen'] = $vor['fehler'];
		return $erg;
	}
	$erg['hinweise'] = $vor['hinweise'];
	$st              = bsi_aend_status( $art, $kennung, $eintrag );
	if ( 'aktuell' === $st['zustand'] ) {
		if ( $st['entwurf'] ) {
			wp_delete_post( $st['entwurf'], true );
			$erg['hinweise'][] = 'Überflüssigen Änderungsentwurf gelöscht.';
		}
		$erg['ok']          = true;
		$erg['post_id']     = $st['ziel'];
		$erg['meldungen'][] = 'Unverändert: WordPress entspricht den Daten.';
		return $erg;
	}
	if ( in_array( $st['zustand'], array( 'ziel_fehlt', 'live_geaendert' ), true ) || ( 'entwurf_von_hand' === $st['zustand'] && empty( $optionen['ueberschreiben'] ) ) ) {
		$erg['meldungen'][] = $st['grund'];
		return $erg;
	}
	$gen = null;
	if ( 'seite' === $art ) {
		$gen = bsi_aend_gen( $eintrag, $daten );
		if ( $gen['fehler'] ) {
			$erg['meldungen'] = $gen['fehler'];
			return $erg;
		}
	}
	if ( 'bereit_direkt' === $st['zustand'] ) {
		bsi_aend_vorher_sichern( $st['ziel'] );
		if ( ! bsi_aend_felder_schreiben( $art, $eintrag, $st['ziel'], $gen, $erg ) ) {
			return $erg;
		}
		update_post_meta( $st['ziel'], bsi_meta( 'stand' ), bsi_aend_stand( $st['ziel'] ) );
		$erg['ok']          = true;
		$erg['post_id']     = $st['ziel'];
		$erg['meldungen'][] = 'Original (nicht veröffentlicht) direkt aktualisiert; der Stand davor lässt sich wiederherstellen.';
		return $erg;
	}
	if ( 'entwurf_bereit' === $st['zustand'] ) {
		$erg['ok']          = true;
		$erg['post_id']     = $st['entwurf'];
		$erg['meldungen'][] = 'Änderungsentwurf ist aktuell und wartet auf die Veröffentlichung (Durchgang, Schritt 3).';
		return $erg;
	}
	$original = get_post( $st['ziel'] );
	$entwurf  = $st['entwurf'];
	if ( ! $entwurf ) {
		$entwurf = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $original->post_type,
					'post_status'  => 'draft',
					'post_title'   => 'seite' === $art ? (string) $eintrag['title'] : (string) $eintrag['titel'],
					'post_parent'  => (int) $original->post_parent,
					'post_content' => 'seite' === $art ? (string) $original->post_content : '',
					'menu_order'   => (int) $original->menu_order,
				)
			),
			true
		);
		if ( is_wp_error( $entwurf ) ) {
			$erg['meldungen'][] = 'Änderungsentwurf konnte nicht angelegt werden: ' . $entwurf->get_error_message();
			return $erg;
		}
		foreach ( (array) get_post_meta( $original->ID ) as $schluessel => $werte ) {
			if ( bsi_aend_meta_kopieren( (string) $schluessel ) ) {
				foreach ( $werte as $wert ) {
					add_post_meta( $entwurf, (string) $schluessel, wp_slash( maybe_unserialize( $wert ) ) );
				}
			}
		}
		foreach ( bsi_aend_seo_schluessel() as $meta ) {
			$wert = get_post_meta( $original->ID, $meta, true );
			if ( '' !== $wert && array() !== $wert ) {
				update_post_meta( $entwurf, $meta, wp_slash( $wert ) );
			}
		}
		if ( 'beitrag' === $art ) {
			foreach ( bsi_aend_begriffe( $original ) as $tax => $slugs ) {
				wp_set_object_terms( $entwurf, bsi_aend_begriff_ids( $slugs, $tax ), $tax, false );
			}
			$bild = max( 0, (int) get_post_thumbnail_id( $original ) );
			if ( $bild ) {
				set_post_thumbnail( $entwurf, $bild );
			}
		}
		update_post_meta( $entwurf, bsi_meta( 'entwurf_von' ), (string) (int) $original->ID );
		update_post_meta( $entwurf, bsi_meta( 'entwurf_kennung' ), $art . ':' . $kennung );
		update_post_meta( $entwurf, BSI_AENDERUNGSENTWURF, (string) (int) $original->ID );
	}
	if ( ! bsi_aend_felder_schreiben( $art, $eintrag, $entwurf, $gen, $erg ) ) {
		$erg['post_id'] = $entwurf;
		return $erg;
	}
	update_post_meta( $entwurf, bsi_meta( 'entwurf_hash' ), bsi_aend_entwurf_hash( $entwurf ) );
	$erg['ok']          = true;
	$erg['post_id']     = $entwurf;
	$erg['meldungen'][] = ( $st['entwurf'] ? 'Änderungsentwurf aktualisiert' : 'Änderungsentwurf angelegt' ) . ' (geändert: ' . implode( ', ', $st['unterschiede'] ) . '). Vorschau prüfen, dann veröffentlichen (Durchgang, Schritt 3).';
	return $erg;
}

/**
 * Sichert den aktuellen Zustand eines Originals für „Vorherigen Stand wiederherstellen“.
 *
 * @param int $post_id Post-ID.
 */
function bsi_aend_vorher_sichern( $post_id ) {
	$post = get_post( $post_id );
	$roh  = array();
	foreach ( bsi_aend_seo_schluessel() as $meta ) {
		$roh[ $meta ] = get_post_meta( $post_id, $meta, true );
	}
	$items = bsi_import_dekodiere( get_post_meta( $post_id, 'mfn-page-items', true ) );
	update_post_meta(
		$post_id,
		bsi_meta( 'bestand_vorher' ),
		wp_slash(
			array(
				'zeit'     => current_time( 'mysql' ),
				'titel'    => (string) $post->post_title,
				'inhalt'   => (string) $post->post_content,
				'auszug'   => (string) $post->post_excerpt,
				'items'    => is_array( $items ) ? $items : null,
				'begriffe' => bsi_aend_begriffe( $post ),
				'bild'     => max( 0, (int) get_post_thumbnail_id( $post ) ),
				'seo'      => $roh,
			)
		)
	);
}

/**
 * Veröffentlicht einen geprüften Änderungsentwurf: überträgt ihn auf das Original, sichert den Stand
 * davor und löscht den Entwurf.
 *
 * @param string $art      seite oder beitrag.
 * @param string $kennung  Kennung.
 * @param array  $optionen version_ok.
 * @return array{ok: bool, meldungen: string[], hinweise: string[], post_id: int}
 */
function bsi_aend_veroeffentlichen( $art, $kennung, $optionen ) {
	$erg     = array(
		'ok'        => false,
		'meldungen' => array(),
		'hinweise'  => array(),
		'post_id'   => 0,
	);
	$daten   = bsi_gen_daten();
	$liste   = 'seite' === $art ? 'seiten' : 'beitraege';
	$eintrag = isset( $daten[ $liste ][ $kennung ] ) ? $daten[ $liste ][ $kennung ] : null;
	if ( ! $eintrag ) {
		$erg['meldungen'][] = 'Eintrag nicht in den Importdaten gefunden.';
		return $erg;
	}
	if ( 'seite' === $art ) {
		$fehler = bsi_import_betheme_fehler( $optionen );
		if ( '' !== $fehler ) {
			$erg['meldungen'][] = $fehler;
			return $erg;
		}
	}
	$vor = bsi_aend_vorpruefung( $art, $kennung, $eintrag, $daten );
	if ( $vor['fehler'] ) {
		$erg['meldungen'] = $vor['fehler'];
		return $erg;
	}
	$st = bsi_aend_status( $art, $kennung, $eintrag );
	if ( 'entwurf_bereit' !== $st['zustand'] ) {
		$erg['meldungen'][] = 'Nicht veröffentlicht: ' . bsi_aend_zustand_text( $st['zustand'] ) . ( '' !== $st['grund'] ? ' – ' . $st['grund'] : '' );
		return $erg;
	}
	$gen = null;
	if ( 'seite' === $art ) {
		// Aufbau erneut erzeugen: Medienverweise lösen sich wie beim Entwurf auf.
		$gen = bsi_aend_gen( $eintrag, $daten );
		if ( $gen['fehler'] ) {
			$erg['meldungen'] = $gen['fehler'];
			return $erg;
		}
	}
	bsi_aend_vorher_sichern( $st['ziel'] );
	if ( ! bsi_aend_felder_schreiben( $art, $eintrag, $st['ziel'], $gen, $erg ) ) {
		$erg['post_id']    = $st['ziel'];
		$erg['hinweise'][] = 'Der Stand davor ist gesichert („Vorherigen Stand wiederherstellen“).';
		return $erg;
	}
	update_post_meta( $st['ziel'], bsi_meta( 'stand' ), bsi_aend_stand( $st['ziel'] ) );
	update_post_meta(
		$st['ziel'],
		bsi_meta( 'import' ),
		wp_slash(
			wp_json_encode(
				array(
					'zeit'           => current_time( 'mysql' ),
					'kennung'        => $art . ':' . $kennung,
					'quellen_sha256' => isset( $daten['quellen_sha256'] ) ? $daten['quellen_sha256'] : '',
					'version'        => bsi_versionskennung(),
					'betheme'        => bsi_import_betheme_version(),
				)
			)
		)
	);
	wp_delete_post( $st['entwurf'], true );
	$erg['ok']          = true;
	$erg['post_id']     = $st['ziel'];
	$erg['meldungen'][] = 'Veröffentlicht (geändert: ' . implode( ', ', $st['unterschiede'] ) . '). Änderungsentwurf gelöscht; der Stand davor lässt sich wiederherstellen.';
	return $erg;
}

/**
 * Stellt den vor der letzten Veröffentlichung gesicherten Stand wieder her (erneut ausgeführt
 * stellt es den neueren Stand wieder her).
 *
 * @param int $post_id Post-ID des Originals.
 * @return string Leer bei Erfolg, sonst Grund.
 */
function bsi_aend_wiederherstellen( $post_id ) {
	$post   = get_post( $post_id );
	$vorher = $post ? get_post_meta( $post_id, bsi_meta( 'bestand_vorher' ), true ) : null;
	if ( ! $post || ! is_array( $vorher ) || ! in_array( $post->post_type, bsi_aend_typen(), true ) ) {
		return 'Kein gesicherter Stand vorhanden.';
	}
	if ( is_array( $vorher['items'] ) && ! bsi_import_betheme_bereit() ) {
		return 'BeTheme ist nicht aktiv.';
	}
	// Ab 2.0.0: Aufbau vorab erzeugen; die bisherige Sicherung wird erst nach erfolgreichem Schreiben ersetzt.
	$gen = is_array( $vorher['items'] ) ? bsi_gen_aufbau_bericht( $vorher['items'] ) : null;
	if ( $gen && ! empty( $gen['fehler'] ) ) {
		return 'Gesicherter Aufbau ist ungültig: ' . implode( '; ', array_slice( $gen['fehler'], 0, 3 ) );
	}
	$jetzt       = get_post( $post_id );
	$items_jetzt = bsi_import_dekodiere( get_post_meta( $post_id, 'mfn-page-items', true ) );
	bsi_aend_vorher_sichern( $post_id );
	$neue_sicherung = get_post_meta( $post_id, bsi_meta( 'bestand_vorher' ), true );
	update_post_meta( $post_id, bsi_meta( 'bestand_vorher' ), wp_slash( $vorher ) );
	$r = wp_update_post(
		wp_slash(
			array(
				'ID'           => (int) $post_id,
				'post_title'   => $vorher['titel'],
				'post_content' => $vorher['inhalt'],
				'post_excerpt' => $vorher['auszug'],
			)
		),
		true
	);
	if ( is_wp_error( $r ) ) {
		return 'Wiederherstellen fehlgeschlagen: ' . $r->get_error_message();
	}
	if ( $gen ) {
		$erg = array( 'hinweise' => array() );
		if ( ! bsi_import_schreibe( $post_id, $gen, $erg ) ) {
			// Titel, Inhalt und Auszug zurück; die bisherige Sicherung bleibt.
			wp_update_post(
				wp_slash(
					array(
						'ID'           => (int) $post_id,
						'post_title'   => $jetzt->post_title,
						'post_content' => $jetzt->post_content,
						'post_excerpt' => $jetzt->post_excerpt,
					)
				)
			);
			$zurueck = is_array( $items_jetzt ) && bsi_import_schreibe( $post_id, bsi_gen_aufbau_bericht( $items_jetzt ), $erg );
			return $zurueck ? 'Rücklesen des Aufbaus fehlgeschlagen; der Stand davor ist wieder geschrieben, die Sicherung bleibt.' : 'Rücklesen des Aufbaus fehlgeschlagen; Titel und Inhalt sind zurückgesetzt, der Aufbau ist möglicherweise teilweise geschrieben. Die Sicherung bleibt; bitte erneut wiederherstellen.';
		}
	}
	update_post_meta( $post_id, bsi_meta( 'bestand_vorher' ), wp_slash( $neue_sicherung ) );
	foreach ( (array) $vorher['begriffe'] as $tax => $slugs ) {
		wp_set_object_terms( $post_id, bsi_aend_begriff_ids( $slugs, $tax ), $tax, false );
	}
	if ( (int) $vorher['bild'] ) {
		set_post_thumbnail( $post_id, (int) $vorher['bild'] );
	} else {
		delete_post_thumbnail( $post_id );
	}
	foreach ( (array) $vorher['seo'] as $meta => $wert ) {
		if ( '' === $wert || array() === $wert || null === $wert ) {
			delete_post_meta( $post_id, $meta );
		} else {
			update_post_meta( $post_id, $meta, wp_slash( $wert ) );
		}
	}
	clean_post_cache( $post_id );
	update_post_meta( $post_id, bsi_meta( 'stand' ), bsi_aend_stand( $post_id ) );
	return '';
}

/**
 * Hinweis im Editor eines Änderungsentwurfs: nicht dort veröffentlichen.
 */
function bsi_aend_hinweis_editor() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$post   = get_post();
	if ( ! $screen || 'post' !== $screen->base || ! $post ) {
		return;
	}
	$original = (int) get_post_meta( $post->ID, BSI_AENDERUNGSENTWURF, true );
	if ( ! $original ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html(
		sprintf(
			/* translators: %s: Titel des Originals */
			__( 'Änderungsentwurf zu „%s“. Hier nicht veröffentlichen (bleibt Entwurf): Änderungen gehören in die Projektdaten; veröffentlicht wird unter Werkzeuge → Seiten-Import (Durchgang, Schritt 3).', 'bebuilder-seiten-import' ),
			get_the_title( $original )
		)
	) . '</p></div>';
}
add_action( 'admin_notices', 'bsi_aend_hinweis_editor' );

/**
 * Lesbare Bezeichnung eines Zustands im Ablauf „Änderungsentwurf“.
 *
 * @param string $zustand Zustand.
 * @return string
 */
function bsi_aend_zustand_text( $zustand ) {
	$texte = array(
		'ziel_fehlt'       => __( 'Ziel fehlt', 'bebuilder-seiten-import' ),
		'aktuell'          => __( 'aktuell', 'bebuilder-seiten-import' ),
		'bereit'           => __( 'Änderung bereit (Entwurf anlegen)', 'bebuilder-seiten-import' ),
		'bereit_direkt'    => __( 'Änderung bereit (Original ist Entwurf)', 'bebuilder-seiten-import' ),
		'entwurf_veraltet' => __( 'Entwurf veraltet', 'bebuilder-seiten-import' ),
		'entwurf_von_hand' => __( 'Entwurf von Hand geändert', 'bebuilder-seiten-import' ),
		'entwurf_bereit'   => __( 'Entwurf bereit zum Veröffentlichen', 'bebuilder-seiten-import' ),
		'live_geaendert'   => __( 'live von Hand geändert (gesperrt)', 'bebuilder-seiten-import' ),
	);
	return isset( $texte[ $zustand ] ) ? $texte[ $zustand ] : $zustand;
}

/**
 * Alle Einträge im Ablauf „Änderungsentwurf“ mit Zustand (für Oberfläche und Plan).
 *
 * @return array<int, array{art: string, kennung: string, titel: string, status: array}>
 */
function bsi_aend_liste() {
	$daten = bsi_gen_daten();
	$liste = array();
	foreach ( array(
		'seite'   => 'seiten',
		'beitrag' => 'beitraege',
	) as $art => $schluessel ) {
		foreach ( ( isset( $daten[ $schluessel ] ) && is_array( $daten[ $schluessel ] ) ) ? $daten[ $schluessel ] : array() as $kennung => $eintrag ) {
			$kennung = (string) $kennung;
			if ( ! bsi_aend_zustaendig( $art, $kennung, $eintrag ) ) {
				continue;
			}
			$liste[] = array(
				'art'     => $art,
				'kennung' => $kennung,
				'titel'   => (string) ( 'seite' === $art ? ( $eintrag['title'] ?? $kennung ) : ( $eintrag['titel'] ?? $kennung ) ),
				'status'  => bsi_aend_status( $art, $kennung, $eintrag ),
			);
		}
	}
	return $liste;
}

/**
 * Zeile des Trockenlaufs für einen Eintrag im Ablauf „Änderungsentwurf“.
 *
 * @param string $art      seite oder beitrag.
 * @param string $kennung  Kennung.
 * @param array  $eintrag  Daten.
 * @param array  $optionen ueberschreiben.
 * @return array{art: string, page_id: string, titel: string, pfad: string, aktion: string, grund: string, post_id: int}
 */
function bsi_aend_plan_zeile( $art, $kennung, $eintrag, $optionen ) {
	$daten = bsi_gen_daten();
	$st    = bsi_aend_status( $art, $kennung, $eintrag );
	$zeile = array(
		'art'          => $art,
		'page_id'      => $kennung,
		'titel'        => (string) ( 'seite' === $art ? ( $eintrag['title'] ?? $kennung ) : ( $eintrag['titel'] ?? $kennung ) ),
		'pfad'         => $st['ziel'] ? bsi_aend_pfad( $st['ziel'] ) : '',
		'aktion'       => 'unveraendert',
		'grund'        => $st['grund'],
		'post_id'      => $st['ziel'],
		'unterschiede' => $st['unterschiede'], // Ab 2.0.0 strukturiert für die Anzeige im Durchgang.
		'loeschen'     => 'aktuell' === $st['zustand'] && $st['entwurf'] > 0,
	);
	$diff  = $st['unterschiede'] ? ' (geändert: ' . implode( ', ', $st['unterschiede'] ) . ')' : '';
	switch ( $st['zustand'] ) {
		case 'aktuell':
			$zeile['aktion'] = $st['entwurf'] ? 'entwurf' : 'unveraendert';
			$zeile['grund']  = $st['entwurf'] ? 'Website entspricht den Daten: überflüssigen Änderungsentwurf löschen.' : $zeile['grund'];
			break;
		case 'bereit':
			$zeile['aktion'] = 'entwurf';
			$zeile['grund']  = 'Änderungsentwurf anlegen' . $diff;
			break;
		case 'entwurf_veraltet':
			$zeile['aktion'] = 'entwurf';
			$zeile['grund']  = 'Änderungsentwurf aktualisieren' . $diff;
			break;
		case 'bereit_direkt':
			$zeile['aktion'] = 'aktualisieren';
			$zeile['grund'] .= $diff;
			break;
		case 'entwurf_von_hand':
			$zeile['aktion'] = empty( $optionen['ueberschreiben'] ) ? 'gesperrt' : 'entwurf';
			break;
		case 'entwurf_bereit':
			$zeile['grund'] = 'Änderungsentwurf bereit: unter „Änderungen an veröffentlichten Inhalten“ prüfen und veröffentlichen.';
			break;
		case 'live_geaendert':
			$zeile['aktion'] = 'gesperrt';
			break;
		default:
			$zeile['aktion'] = 'fehler';
	}
	if ( in_array( $zeile['aktion'], array( 'entwurf', 'aktualisieren' ), true ) ) {
		$v = bsi_aend_vorpruefung( $art, $kennung, $eintrag, $daten );
		if ( $v['fehler'] ) {
			$zeile['aktion'] = 'fehler';
			$zeile['grund']  = implode( '; ', array_slice( $v['fehler'], 0, 3 ) );
		}
	}
	return $zeile;
}

/**
 * Anzeigepfad eines Beitrags (Seiten: Pfad, Templates: Typ, Beiträge: Adresse).
 *
 * @param int $post_id Post-ID.
 * @return string
 */
function bsi_aend_pfad( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return '';
	}
	if ( 'page' === $post->post_type ) {
		return '/' . get_page_uri( $post );
	}
	if ( 'template' === $post->post_type ) {
		return 'Template: ' . (string) get_post_meta( $post->ID, 'mfn_template_type', true );
	}
	return (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH );
}
