<?php
/**
 * Generator: erzeugt aus Komponenten-Spezifikation und Seitenfeldern
 * das BeBuilder-Array (mfn-page-items) für BeTheme 29.0.8.
 *
 * Datenmodell belegt am BeTheme-Quellcode 29.0.7, geprüft für 29.0.8:
 * Sektion { uid, attr, wraps, mfn_global_section_id },
 * Wrap { uid, size, tablet_size, mobile_size, attr, items },
 * Element { type, uid, size, tablet_size, mobile_size, used_fonts, attr }
 * (functions/builder/class-mfn-builder-admin.php 2902–3120).
 *
 * Abbildung der Spec-Typen: heading → heading; text, list, link, shortcode,
 * Platzhalterbild → column (content); button → button (Breite „Inline“);
 * image → image. Wiederholgruppen (repeat) erzeugen je Eintrag die Wraps der
 * Gruppe; Global Sections werden über einen Rückruf als Template-Beitrag
 * angelegt und per mfn_global_section_id eingebunden.
 *
 * Grundsätze:
 * - Nur Struktur, Spaltenbreiten, Projektklassen (Präfix aus der Projektkonfiguration) und Inhalte; keine Farben,
 *   Schriften oder Abstände in Builder-Feldern (Abstände über CSS-Klassen).
 * - Texte werden escaped; { } und [ ] als Entitäten, weil BeTheme Titel und
 *   Inhalte durch be_dynamic_data und do_shortcode schickt. Ausnahme: Felder
 *   mit shortcode_sicher in Shortcode-Elementen (ohne [ ] " { } validiert).
 * - Keine Datenbankzugriffe in dieser Datei; Schreiben übernimmt inc/import.php.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Liefert die Importdaten des registrierten Projekts (Filter bsi_projekt, Schlüssel daten).
 *
 * @return array|null Daten mit 'specs', 'seiten' und 'globale' oder null.
 */
function bsi_gen_daten() {
	return '' === bsi_daten_pruefen() ? bsi_projekt( 'daten' ) : null;
}

/**
 * Rückruf, der eine Formular-Kennung (formulare/<id>.json) in einen
 * Contact-Form-7-Shortcode auflöst; setzt der Import.
 *
 * @param callable|false|null $setzen Neuer Rückruf, false zum Entfernen, null zum Abfragen.
 * @return callable|null
 */
function bsi_gen_formular_rueckruf( $setzen = null ) {
	static $rueckruf = null;
	if ( false === $setzen ) {
		$rueckruf = null;
	} elseif ( null !== $setzen ) {
		$rueckruf = $setzen;
	}
	return $rueckruf;
}

/**
 * Rückruf, der eine Medien-Kennung (Projektschlüssel „medien“, Bildwert „medien:<id>“)
 * in den Pfad /wp-content/uploads/… der übernommenen Mediendatei auflöst; setzt der Import.
 * Ohne Rückruf oder ohne übernommene Datei erzeugt der Generator einen Platzhalter.
 *
 * @param callable|false|null $setzen Neuer Rückruf, false zum Entfernen, null zum Abfragen.
 * @return callable|null
 */
function bsi_gen_medien_rueckruf( $setzen = null ) {
	static $rueckruf = null;
	if ( false === $setzen ) {
		$rueckruf = null;
	} elseif ( null !== $setzen ) {
		$rueckruf = $setzen;
	}
	return $rueckruf;
}

/**
 * Prüft, ob ein Bildwert auf ein konfiguriertes Medium verweist, und liefert die Kennung.
 *
 * @param string $wert Bildwert.
 * @return string Kennung oder '' (kein Medienverweis); '!' bei unbekannter Kennung.
 */
function bsi_gen_medium( $wert ) {
	if ( ! is_string( $wert ) || ! preg_match( '/^medien:([a-z0-9-]+)$/', $wert, $m ) ) {
		return '';
	}
	$medien = bsi_projekt( 'medien', array() );
	return is_array( $medien ) && isset( $medien[ $m[1] ] ) ? $m[1] : '!';
}

/**
 * Escaped Text für BeBuilder-Felder, die BeTheme ungefiltert ausgibt.
 *
 * @param string $text Text aus dem Seiten-JSON.
 * @return string Sicherer HTML-Text.
 */
function bsi_gen_text( $text ) {
	return strtr(
		esc_html( (string) $text ),
		array(
			'{' => '&#123;',
			'}' => '&#125;',
			'[' => '&#91;',
			']' => '&#93;',
		)
	);
}

/**
 * Prüft, ob ein Wert ein Platzhalter in eckigen Klammern ist.
 *
 * @param mixed $wert Wert.
 * @return bool
 */
function bsi_gen_ist_platzhalter( $wert ) {
	return is_string( $wert ) && 1 === preg_match( '/^\[[^\]]+\]$/u', trim( $wert ) );
}

/**
 * Prüft, ob ein Wert Platzhalter in eckigen Klammern enthält.
 *
 * @param mixed $wert Wert.
 * @return bool
 */
function bsi_gen_hat_platzhalter( $wert ) {
	return is_string( $wert ) && 1 === preg_match( '/\[[^\]]+\]/u', $wert );
}

/**
 * Ersetzt {{name}} durch die Feldwerte (ohne Escaping); Listen ergeben ''.
 *
 * @param string $text   Spec-Text.
 * @param array  $felder Feldwerte der Sektion (inkl. item.* bei Wiederholgruppen).
 * @return string
 */
function bsi_gen_ersetze( $text, $felder ) {
	return trim(
		preg_replace_callback(
			'/\{\{\s*([a-z0-9-]+\.[a-z0-9_]+)\s*\}\}/',
			function ( $m ) use ( $felder ) {
				return isset( $felder[ $m[1] ] ) && is_string( $felder[ $m[1] ] ) ? $felder[ $m[1] ] : '';
			},
			(string) $text
		)
	);
}

/**
 * Liefert den Listenwert, wenn der Spec-Text genau ein Platzhalter auf ein Listenfeld ist.
 *
 * @param string $text   Spec-Text.
 * @param array  $felder Feldwerte.
 * @return array|null
 */
function bsi_gen_liste( $text, $felder ) {
	if ( preg_match( '/^\s*\{\{\s*([a-z0-9-]+\.[a-z0-9_]+)\s*\}\}\s*$/', (string) $text, $m ) && isset( $felder[ $m[1] ] ) && is_array( $felder[ $m[1] ] ) ) {
		return array_values(
			array_filter(
				$felder[ $m[1] ],
				function ( $x ) {
					return is_string( $x ) || is_array( $x );
				}
			)
		);
	}
	return null;
}

/**
 * Prüft einen Textwert (Regeln wie tools/pruefe_seite.py).
 *
 * @param string $ort    Bezeichnung für Meldungen.
 * @param mixed  $wert   Wert.
 * @param array  $def    Felddefinition (max_zeichen, shortcode_sicher).
 * @param array  $bericht Bericht mit fehler/hinweise, per Referenz.
 * @return bool true, wenn der Wert Platzhalter enthält.
 */
function bsi_gen_pruefe_text( $ort, $wert, $def, &$bericht ) {
	if ( ! is_string( $wert ) ) {
		$bericht['fehler'][] = "{$ort}: Text erwartet";
		return false;
	}
	if ( preg_match( '/<\s*[A-Za-z!\/]|&[a-zA-Z]+;|&#/', $wert ) ) {
		$bericht['fehler'][] = "{$ort} enthält HTML oder Entitäten";
	}
	if ( preg_match( '/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}\x{061C}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', $wert ) ) {
		$bericht['fehler'][] = "{$ort} enthält ein unzulässiges Steuer- oder Formatzeichen";
	}
	if ( false !== strpos( $wert, '{{' ) || false !== strpos( $wert, '}}' ) ) {
		$bericht['fehler'][] = "{$ort} enthält Template-Platzhalter";
	}
	$max = isset( $def['max_zeichen'] ) ? $def['max_zeichen'] : ( isset( $def['eintrag_max_zeichen'] ) ? $def['eintrag_max_zeichen'] : 0 );
	if ( $max && mb_strlen( $wert ) > (int) $max ) {
		$bericht['fehler'][] = "{$ort} hat " . mb_strlen( $wert ) . " Zeichen (max. {$max})";
	}
	if ( ! empty( $def['shortcode_sicher'] ) ) {
		if ( preg_match( '/[\[\]"{}]/', $wert ) ) {
			$bericht['fehler'][] = "{$ort}: Zeichen [ ] \" { } brechen den Shortcode";
		}
		return false;
	}
	if ( bsi_gen_hat_platzhalter( $wert ) ) {
		$bericht['hinweise'][] = "{$ort} enthält Platzhalter: " . mb_substr( $wert, 0, 60 );
		return true;
	}
	return false;
}

/**
 * Prüft die Anzahl der Einträge einer Liste oder Wiederholgruppe.
 *
 * @param string $ort     Bezeichnung.
 * @param array  $wert    Einträge.
 * @param array  $def     Felddefinition.
 * @param array  $bericht Bericht, per Referenz.
 */
function bsi_gen_pruefe_anzahl( $ort, $wert, $def, &$bericht ) {
	$min = isset( $def['min_eintraege'] ) ? (int) $def['min_eintraege'] : 0;
	$max = isset( $def['max_eintraege'] ) ? (int) $def['max_eintraege'] : 99;
	if ( count( $wert ) < $min || count( $wert ) > $max ) {
		$bericht['fehler'][] = "{$ort}: " . count( $wert ) . " Einträge ({$min} bis {$max})";
	}
}

/**
 * Validiert die Felder einer Sektion gegen die Spezifikation.
 * Entspricht den Kernregeln von tools/pruefe_seite.py; Platzhalter sind Hinweise.
 *
 * @param array $spec   Spezifikation.
 * @param array $felder Feldwerte.
 * @return array{fehler: string[], hinweise: string[]}
 */
function bsi_gen_pruefe_felder( $spec, $felder ) {
	$b   = array(
		'fehler'   => array(),
		'hinweise' => array(),
	);
	$tid = $spec['id'];
	// Ab 1.7.0: interne Pfade mit einfachen Abfrageparametern (?a=b&c=d, nur a-z0-9_-), z. B. zur Vorbelegung eines Formulars.
	$re_link = '~^(/([a-z0-9-]+/)*[a-z0-9-]*(\?[a-z0-9_-]+=[a-z0-9-]*(&[a-z0-9_-]+=[a-z0-9-]*)*)?(#[a-z0-9-]+)?|#[a-z0-9-]+|https://[^\s"\'<>]+|mailto:[^\s@"\'<>]+@[^\s@"\'<>]+\.[a-z]{2,})$~';
	$re_int  = '~^(/([a-z0-9-]+/)*[a-z0-9-]*(#[a-z0-9-]+)?|#[a-z0-9-]+)$~';
	$re_bild = '~^/wp-content/uploads/[a-z0-9/_.-]+\.(webp|avif|jpg|jpeg|png|svg)$~';

	foreach ( array_keys( $felder ) as $name ) {
		if ( ! isset( $spec['fields'][ $name ] ) ) {
			$b['fehler'][] = "{$tid}: unbekanntes Feld {$name}";
		}
	}
	foreach ( $spec['fields'] as $name => $def ) {
		$ort  = "{$tid}: {$name}";
		$wert = isset( $felder[ $name ] ) ? $felder[ $name ] : null;
		if ( null === $wert || '' === $wert || array() === $wert ) {
			if ( ! empty( $def['required'] ) ) {
				$b['fehler'][] = "{$tid}: Pflichtfeld {$name} fehlt";
			}
			continue;
		}
		switch ( $def['type'] ) {
			case 'list':
			case 'richtext':
				if ( ! is_array( $wert ) || array_filter( $wert, 'is_string' ) !== $wert ) {
					$b['fehler'][] = "{$ort}: Liste von Texten erwartet";
					break;
				}
				bsi_gen_pruefe_anzahl( $ort, $wert, $def, $b );
				foreach ( array_values( $wert ) as $i => $eintrag ) {
					bsi_gen_pruefe_text( $ort . '[' . ( $i + 1 ) . ']', $eintrag, $def, $b );
				}
				if ( ! empty( $def['gesamt_max_zeichen'] ) && mb_strlen( implode( '', $wert ) ) > (int) $def['gesamt_max_zeichen'] ) {
					$b['fehler'][] = "{$ort}: gesamt zu lang (max. {$def['gesamt_max_zeichen']})";
				}
				break;

			case 'repeat':
				if ( ! is_array( $wert ) || array_filter( $wert, 'is_array' ) !== $wert ) {
					$b['fehler'][] = "{$ort}: Liste von Einträgen erwartet";
					break;
				}
				bsi_gen_pruefe_anzahl( $ort, $wert, $def, $b );
				$teil = isset( $def['eintrag_felder'] ) ? $def['eintrag_felder'] : array();
				foreach ( array_values( $wert ) as $i => $eintrag ) {
					$o = $ort . '[' . ( $i + 1 ) . ']';
					foreach ( array_keys( $eintrag ) as $k ) {
						if ( ! isset( $teil[ $k ] ) ) {
							$b['fehler'][] = "{$o}: unbekannter Schlüssel {$k}";
						}
					}
					foreach ( $teil as $k => $td ) {
						if ( ! isset( $eintrag[ $k ] ) || '' === $eintrag[ $k ] ) {
							if ( ! empty( $td['required'] ) ) {
								$b['fehler'][] = "{$o}: Pflichtschlüssel {$k} fehlt";
							}
							continue;
						}
						if ( isset( $td['type'] ) && 'list' === $td['type'] ) {
							if ( ! is_array( $eintrag[ $k ] ) || array_filter( $eintrag[ $k ], 'is_string' ) !== $eintrag[ $k ] ) {
								$b['fehler'][] = "{$o}.{$k}: Liste von Texten erwartet";
								continue;
							}
							bsi_gen_pruefe_anzahl( "{$o}.{$k}", $eintrag[ $k ], $td, $b );
							foreach ( array_values( $eintrag[ $k ] ) as $j => $teiltext ) {
								bsi_gen_pruefe_text( "{$o}.{$k}[" . ( $j + 1 ) . ']', $teiltext, $td, $b );
							}
							continue;
						}
						if ( bsi_gen_pruefe_text( "{$o}.{$k}", $eintrag[ $k ], $td, $b ) || ! is_string( $eintrag[ $k ] ) ) {
							continue;
						}
						$typ = isset( $td['type'] ) ? $td['type'] : 'text';
						if ( 'link' === $typ && ! preg_match( $re_link, $eintrag[ $k ] ) ) {
							$b['fehler'][] = "{$o}.{$k}: Link-Schema unzulässig";
						}
						if ( 'link_intern' === $typ && ! preg_match( $re_int, $eintrag[ $k ] ) ) {
							$b['fehler'][] = "{$o}.{$k}: nur interner Link erlaubt (/pfad oder #anker)";
						}
					}
				}
				break;

			default:
				if ( bsi_gen_pruefe_text( $ort, $wert, $def, $b ) || ! is_string( $wert ) ) {
					break;
				}
				if ( 'link' === $def['type'] && ! preg_match( $re_link, $wert ) ) {
					$b['fehler'][] = "{$ort}: Link-Schema unzulässig";
				}
				if ( 'tel' === $def['type'] && ! preg_match( '/^tel:\+[1-9][0-9]{5,14}$/', $wert ) ) {
					$b['fehler'][] = "{$ort}: Telefonlink nicht im Format tel:+49…";
				}
				if ( 'image' === $def['type'] && '!' === bsi_gen_medium( $wert ) ) {
					$b['fehler'][] = "{$ort}: Medium nicht in der Projektkonfiguration (medien)";
				} elseif ( 'image' === $def['type'] && '' === bsi_gen_medium( $wert ) && ! preg_match( $re_bild, $wert ) ) {
					$b['fehler'][] = "{$ort}: nur lokale Mediendatei /wp-content/uploads/…, medien:<id> oder [Platzhalter]";
				}
		}
	}
	return $b;
}

/**
 * Baut ein BeBuilder-Element.
 *
 * @param string   $typ  BeTheme-Typ.
 * @param array    $attr Attribute.
 * @param callable $uid  UID-Erzeuger.
 * @return array
 */
function bsi_gen_element( $typ, $attr, $uid ) {
	return array(
		'type'        => $typ,
		'uid'         => $uid(),
		'size'        => '1/1',
		'tablet_size' => '1/1',
		'mobile_size' => '1/1',
		'used_fonts'  => '',
		'attr'        => $attr,
	);
}

/**
 * Link-Ziel: gültig übernehmen, Platzhalter oder leer als # melden.
 *
 * @param string $link    Link.
 * @param string $text    Linktext (für die Meldung).
 * @param string $tid     Template-ID.
 * @param array  $bericht Bericht, per Referenz.
 * @return string
 */
function bsi_gen_link( $link, $text, $tid, &$bericht ) {
	if ( '' === $link || bsi_gen_hat_platzhalter( $link ) ) {
		$bericht['hinweise'][] = "{$tid}: „{$text}“ ohne gültigen Link, vorläufig #";
		return '#';
	}
	return bsi_gen_interner_link( $link );
}

/**
 * Interne Pfade (/seite, /bereich/seite, optional mit ?parameter und #anker) erhalten die
 * Schreibweise der Permalink-Einstellung (user_trailingslashit), damit der
 * Link ohne Weiterleitung auf die kanonische Adresse zeigt. Anker, Startseite,
 * Dateien, externe Adressen, mailto: und tel: bleiben unverändert.
 *
 * @param string $link Link aus den Seitendaten.
 * @return string
 */
function bsi_gen_interner_link( $link ) {
	if ( ! function_exists( 'user_trailingslashit' ) || ! preg_match( '~^(/[a-z0-9/-]*[a-z0-9-])(\?[a-z0-9_=&-]+)?(#[a-z0-9-]+)?$~', (string) $link, $m ) ) {
		return $link;
	}
	return user_trailingslashit( $m[1], 'page' ) . ( isset( $m[2] ) ? $m[2] : '' ) . ( isset( $m[3] ) ? $m[3] : '' );
}

/**
 * Füllt einen Shortcode-Text: {{#feld}}…{{/feld}} je Eintrag, dann {{name}}.
 * Werte sind als shortcode_sicher validiert und werden roh eingesetzt.
 *
 * @param string $text   Spec-Text.
 * @param array  $felder Feldwerte.
 * @return string
 */
function bsi_gen_shortcode( $text, $felder ) {
	$text = preg_replace_callback(
		'/\{\{#\s*([a-z0-9-]+\.[a-z0-9_]+)\s*\}\}(.*?)\{\{\/\s*\1\s*\}\}/s',
		function ( $m ) use ( $felder ) {
			$aus = '';
			foreach ( ( isset( $felder[ $m[1] ] ) && is_array( $felder[ $m[1] ] ) ) ? $felder[ $m[1] ] : array() as $eintrag ) {
				$werte = array();
				foreach ( (array) $eintrag as $k => $v ) {
					$werte[ 'item.' . $k ] = (string) $v;
				}
				$aus .= bsi_gen_ersetze( $m[2], $werte );
			}
			return $aus;
		},
		(string) $text
	);
	return bsi_gen_ersetze( $text, $felder );
}

/**
 * Dekorative Illustration für Bildfelder ohne Bild; liefert das Projekt
 * (Konfiguration platzhalter_bild, z. B. Inline-SVG), sonst leer.
 *
 * @return string
 */
function bsi_gen_platzhalter_svg() {
	return (string) bsi_projekt( 'platzhalter_bild', '' );
}

/**
 * Bildet ein abstraktes Spec-Element auf ein BeTheme-Element ab.
 *
 * @param array    $spec    Spezifikation (für Klassenpräfix).
 * @param array    $item    Spec-Element.
 * @param array    $felder  Feldwerte (bei Wiederholgruppen inkl. item.*).
 * @param callable $uid     UID-Erzeuger.
 * @param array    $bericht Bericht (Hinweise, SEO-Text), per Referenz.
 * @return array|null Element oder null, wenn leer.
 */
function bsi_gen_item( $spec, $item, $felder, $uid, &$bericht ) {
	$klassen = isset( $item['classes'] ) ? $item['classes'] : '';
	$roh     = isset( $item['text'] ) ? $item['text'] : '';
	$text    = bsi_gen_ersetze( $roh, $felder );
	$tid     = $spec['id'];

	switch ( $item['type'] ) {
		case 'heading':
			$kicker = bsi_gen_ersetze( isset( $item['kicker'] ) ? $item['kicker'] : '', $felder );
			if ( '' === $text ) {
				return null;
			}
			$titel = bsi_gen_text( $text );
			if ( '' !== $kicker ) {
				$titel = '<span class="' . bsi_klasse( $tid . '__kicker' ) . '">' . bsi_gen_text( $kicker ) . '</span> ' . $titel;
			}
			$bericht['seo'][] = trim( $kicker . ' ' . $text );
			return bsi_gen_element(
				'heading',
				array(
					'title'      => $titel,
					'header_tag' => isset( $item['tag'] ) ? $item['tag'] : 'h2',
					'classes'    => $klassen,
				),
				$uid
			);

		case 'text':
			$liste = bsi_gen_liste( $roh, $felder );
			if ( null !== $liste ) {
				$absaetze = $liste;
			} else {
				$absaetze = '' === $text ? array() : array( $text );
			}
			if ( ! $absaetze ) {
				return null;
			}
			$html = '';
			foreach ( $absaetze as $absatz ) {
				$html            .= '<p>' . bsi_gen_text( $absatz ) . '</p>';
				$bericht['seo'][] = $absatz;
			}
			return bsi_gen_element(
				'column',
				array(
					'content' => $html,
					'classes' => $klassen,
				),
				$uid
			);

		case 'list':
			$liste = bsi_gen_liste( isset( $item['items'] ) ? $item['items'] : '', $felder );
			if ( ! $liste ) {
				return null;
			}
			$html = '';
			foreach ( $liste as $eintrag ) {
				$teile = ( isset( $item['format'] ) && 'titel_text' === $item['format'] ) ? explode( ': ', $eintrag, 2 ) : array( $eintrag );
				if ( 2 === count( $teile ) ) {
					$html .= '<li><strong>' . bsi_gen_text( $teile[0] ) . '</strong> <span>' . bsi_gen_text( $teile[1] ) . '</span></li>';
				} else {
					$html .= '<li>' . bsi_gen_text( $eintrag ) . '</li>';
				}
				$bericht['seo'][] = $eintrag;
			}
			return bsi_gen_element(
				'column',
				array( 'content' => '<ul class="' . esc_attr( $klassen ) . '">' . $html . '</ul>' ),
				$uid
			);

		case 'linkliste':
			$eintraege = bsi_gen_liste( isset( $item['items'] ) ? $item['items'] : '', $felder );
			if ( ! $eintraege ) {
				return null;
			}
			$label = '' === $text ? 'Auf dieser Seite:' : $text;
			$html  = '';
			foreach ( $eintraege as $e ) {
				$ziel  = isset( $e['link'] ) && preg_match( '~^(#[a-z0-9-]+|/[a-z0-9/#-]*)$~', $e['link'] ) ? bsi_gen_interner_link( $e['link'] ) : '#';
				$html .= '<li><a href="' . esc_url( $ziel ) . '">' . bsi_gen_text( isset( $e['text'] ) ? $e['text'] : '' ) . '</a></li>';
			}
			return bsi_gen_element(
				'column',
				array( 'content' => '<nav class="' . esc_attr( $klassen ) . '" aria-label="' . esc_attr( rtrim( $label, ': ' ) ) . '"><span>' . bsi_gen_text( $label ) . '</span><ul>' . $html . '</ul></nav>' ),
				$uid
			);

		case 'faq':
			$eintraege = bsi_gen_liste( isset( $item['items'] ) ? $item['items'] : '', $felder );
			if ( ! $eintraege ) {
				return null;
			}
			$html = '';
			foreach ( $eintraege as $e ) {
				$frage            = isset( $e['frage'] ) ? $e['frage'] : '';
				$antwort          = isset( $e['antwort'] ) ? $e['antwort'] : '';
				$html            .= '<details><summary>' . bsi_gen_text( $frage ) . '</summary><div class="' . bsi_klasse( 'faq__antwort' ) . '"><p>' . bsi_gen_text( $antwort ) . '</p></div></details>';
				$bericht['seo'][] = $frage;
				$bericht['seo'][] = $antwort;
			}
			return bsi_gen_element(
				'column',
				array( 'content' => '<div class="' . esc_attr( $klassen ) . '">' . $html . '</div>' ),
				$uid
			);

		case 'formular':
			$rueckruf = bsi_gen_formular_rueckruf();
			if ( '' === $text || ! preg_match( '/^[a-z0-9-]+$/', $text ) ) {
				$bericht['fehler'][] = "{$tid}: Formular-Kennung „{$text}“ ungültig";
				return null;
			}
			if ( ! $rueckruf ) {
				$bericht['hinweise'][] = "{$tid}: Formular {$text} wird erst beim Import angelegt";
				return null;
			}
			$code = (string) $rueckruf( $text );
			if ( '' === $code ) {
				$bericht['fehler'][] = "{$tid}: Formular {$text} konnte nicht angelegt werden";
				return null;
			}
			return bsi_gen_element(
				'column',
				array(
					'content' => $code,
					'classes' => $klassen,
				),
				$uid
			);

		case 'link':
			if ( '' === $text ) {
				return null;
			}
			$link             = bsi_gen_link( bsi_gen_ersetze( isset( $item['link'] ) ? $item['link'] : '', $felder ), $text, $tid, $bericht );
			$bericht['seo'][] = $text;
			return bsi_gen_element(
				'column',
				array( 'content' => '<a class="' . esc_attr( $klassen ) . '" href="' . esc_url( $link ) . '">' . bsi_gen_text( $text ) . '</a>' ),
				$uid
			);

		case 'button':
			if ( '' === $text ) {
				return null;
			}
			$link             = bsi_gen_link( bsi_gen_ersetze( isset( $item['link'] ) ? $item['link'] : '', $felder ), $text, $tid, $bericht );
			$bericht['seo'][] = $text;
			return bsi_gen_element(
				'button',
				array(
					'title'          => bsi_gen_text( $text ),
					'link'           => $link,
					'classes'        => $klassen,
					'width_switcher' => 'inline', // BeTheme-Option Breite „Inline“: Buttons nebeneinander.
				),
				$uid
			);

		case 'shortcode':
			$code = bsi_gen_shortcode( $roh, $felder );
			if ( '' === $code ) {
				return null;
			}
			return bsi_gen_element(
				'column',
				array(
					'content' => $code,
					'classes' => $klassen,
				),
				$uid
			);

		case 'image':
			$src = bsi_gen_ersetze( isset( $item['src'] ) ? $item['src'] : '', $felder );
			$alt = bsi_gen_ersetze( isset( $item['alt'] ) ? $item['alt'] : '', $felder );
			if ( '' === $src && ! empty( $item['optional'] ) ) {
				return null; // Optionales Bild ohne Wert: kein Element, kein Platzhalter.
			}
			$medium = bsi_gen_medium( $src );
			if ( '!' === $medium ) {
				$bericht['fehler'][] = "{$tid}: Bild {$src}: Medium nicht in der Projektkonfiguration (medien)";
				return null;
			}
			if ( '' !== $medium ) {
				$rueckruf = bsi_gen_medien_rueckruf();
				$pfad     = $rueckruf ? (string) call_user_func( $rueckruf, $medium ) : '';
				if ( '' === $pfad ) {
					$bericht['hinweise'][] = "{$tid}: Medium {$medium} wird beim Import in die Mediathek übernommen (bis dahin Platzhalter)";
					$src                   = '[Bild ' . $medium . ']';
				} else {
					$src = $pfad;
				}
			}
			if ( '' !== $src && ! bsi_gen_ist_platzhalter( $src ) && ! preg_match( '~^/wp-content/uploads/[a-z0-9/_.-]+\.(webp|avif|jpg|jpeg|png|svg)$~', $src ) ) {
				$bericht['fehler'][] = "{$tid}: Bild {$src}: nur lokale Mediendatei /wp-content/uploads/…, medien:<id> oder [Platzhalter]";
				return null;
			}
			if ( '' === $src || bsi_gen_ist_platzhalter( $src ) ) {
				$hinweis = '' === $src ? '[Bild folgt]' : $src;
				$format  = isset( $item['seitenverhaeltnis'] ) ? str_replace( ':', '-', $item['seitenverhaeltnis'] ) : '4-5';
				return bsi_gen_element(
					'column',
					array(
						'content' => '<figure class="' . bsi_klasse( 'platzhalter' ) . ' ' . bsi_klasse( 'platzhalter--' . $format ) . '">' . bsi_gen_platzhalter_svg() . '<figcaption>' . bsi_gen_text( $hinweis ) . '</figcaption></figure>',
						'classes' => trim( $klassen . ' ' . bsi_klasse( 'platzhalter-bild' ) ),
					),
					$uid
				);
			}
			return bsi_gen_element(
				'image',
				array(
					'src'       => site_url( $src ),
					'alt'       => str_replace( array( '{', '}' ), '', sanitize_text_field( $alt ) ), // BeTheme escaped alt selbst (wp_get_attachment_image).
					'lazy_load' => ( isset( $item['loading'] ) && 'eager' === $item['loading'] ) ? 'disable' : 'lazy',
					'classes'   => $klassen,
				),
				$uid
			);
	}
	$bericht['fehler'][] = "{$tid}: Elementtyp {$item['type']} unbekannt";
	return null;
}

/**
 * Baut die Wraps einer Wrap-Liste.
 *
 * @param array    $spec    Spezifikation.
 * @param array    $liste   Wraps aus der Spec.
 * @param array    $felder  Feldwerte.
 * @param callable $uid     UID-Erzeuger.
 * @param array    $bericht Bericht, per Referenz.
 * @return array
 */
function bsi_gen_wraps( $spec, $liste, $felder, $uid, &$bericht ) {
	$wraps = array();
	foreach ( $liste as $w ) {
		$items = array();
		foreach ( $w['items'] as $item ) {
			$neu = bsi_gen_item( $spec, $item, $felder, $uid, $bericht );
			if ( null !== $neu ) {
				$items[] = $neu;
			} elseif ( empty( $item['optional'] ) ) {
				$bericht['hinweise'][] = "{$spec['id']}: Pflichtelement {$item['type']} leer";
			}
		}
		$wattr = array( 'classes' => $w['classes'] );
		if ( ! empty( $w['anchor'] ) ) {
			$wattr['custom_id'] = $w['anchor'];
		}
		$wraps[] = array(
			'uid'         => $uid(),
			'size'        => $w['width']['desktop'],
			'tablet_size' => $w['width']['tablet'],
			'mobile_size' => $w['width']['mobile'],
			'attr'        => $wattr,
			'items'       => $items,
		);
	}
	return $wraps;
}

/**
 * Baut eine Sektion.
 *
 * @param array    $spec    Spezifikation.
 * @param array    $felder  Feldwerte.
 * @param callable $uid     UID-Erzeuger.
 * @param array    $bericht  Bericht, per Referenz.
 * @param int      $position Position der Sektion auf der Seite (1-basiert; gerade → <präfix>-section--gerade).
 * @return array
 */
function bsi_gen_sektion( $spec, $felder, $uid, &$bericht, $position = 1 ) {
	$sec  = $spec['section'];
	$attr = array(
		'classes' => $sec['classes'] . ' ' . bsi_klasse( 'tpl-' . $spec['id'] ) . ( 0 === $position % 2 ? ' ' . bsi_klasse( 'section--gerade' ) : '' ),
	);
	if ( ! empty( $sec['anchor'] ) ) {
		$attr['custom_id'] = $sec['anchor'];
	}
	if ( 'full_width' === $sec['container'] ) {
		$attr['width_switcher'] = 'full';
	}
	$wraps = bsi_gen_wraps( $spec, $spec['wraps'], $felder, $uid, $bericht );
	if ( ! empty( $spec['repeat'] ) ) {
		$eintraege = isset( $felder[ $spec['repeat']['field'] ] ) && is_array( $felder[ $spec['repeat']['field'] ] ) ? $felder[ $spec['repeat']['field'] ] : array();
		foreach ( $eintraege as $eintrag ) {
			$werte = $felder;
			foreach ( (array) $eintrag as $k => $v ) {
				$werte[ 'item.' . $k ] = is_array( $v ) ? $v : (string) $v;
			}
			$wraps = array_merge( $wraps, bsi_gen_wraps( $spec, $spec['repeat']['wraps'], $werte, $uid, $bericht ) );
		}
	}
	return array(
		'uid'                   => $uid(),
		'attr'                  => $attr,
		'wraps'                 => $wraps,
		'mfn_global_section_id' => '',
	);
}

/**
 * Standard-UID-Erzeuger (Mfn_Builder_Helper::unique_ID, sonst 9 Zeichen hex).
 *
 * @return callable
 */
function bsi_gen_uid_erzeuger() {
	$vergeben = array();
	return function () use ( &$vergeben ) {
		$neu        = class_exists( 'Mfn_Builder_Helper' )
			? Mfn_Builder_Helper::unique_ID( $vergeben )
			: substr( bin2hex( random_bytes( 5 ) ), 0, 9 );
		$vergeben[] = $neu;
		return $neu;
	};
}

/**
 * Leerer Bericht.
 *
 * @return array
 */
function bsi_gen_bericht() {
	return array(
		'items'         => array(),
		'flat'          => array(),
		'seo'           => array(),
		'fehler'        => array(),
		'hinweise'      => array(),
		'uebersprungen' => array(),
	);
}

/**
 * Füllt flat (für preparePostUpdate) und fasst den SEO-Text zusammen.
 *
 * @param array $bericht Bericht.
 * @return array
 */
function bsi_gen_abschluss( $bericht ) {
	if ( $bericht['fehler'] ) {
		$bericht['items'] = array();
	}
	foreach ( $bericht['items'] as $s ) {
		$bericht['flat'][] = array_diff_key( $s, array( 'wraps' => 1 ) );
		foreach ( ( isset( $s['wraps'] ) && is_array( $s['wraps'] ) ) ? $s['wraps'] : array() as $w ) {
			$bericht['flat'][] = array_diff_key( $w, array( 'items' => 1 ) );
			foreach ( ( isset( $w['items'] ) && is_array( $w['items'] ) ) ? $w['items'] : array() as $it ) {
				$bericht['flat'][] = $it;
			}
		}
	}
	// Weiche Trennzeichen (U+00AD) nur für die Darstellung; im SEO-Text stören sie die Keyword-Erkennung.
	$bericht['seo'] = str_replace( "\u{00AD}", '', implode( "\n", array_filter( $bericht['seo'] ) ) );
	return $bericht;
}

/**
 * Erzeugt das BeBuilder-Array einer Global Section (ein Abschnitt).
 *
 * @param array         $eintrag_global Daten der Global Section (template, spec_version, fields).
 * @param array         $specs  Spezifikationen nach id.
 * @param callable|null $uid    UID-Erzeuger.
 * @return array Bericht wie bsi_gen_seite.
 */
function bsi_gen_global( $eintrag_global, $specs, $uid = null ) {
	$uid     = $uid ? $uid : bsi_gen_uid_erzeuger();
	$bericht = bsi_gen_bericht();
	$tid     = isset( $eintrag_global['template'] ) ? $eintrag_global['template'] : '';
	if ( ! isset( $specs[ $tid ] ) || empty( $specs[ $tid ]['global_section'] ) ) {
		$bericht['fehler'][] = "Global Section {$tid}: keine Global-Section-Spezifikation";
		return bsi_gen_abschluss( $bericht );
	}
	$spec = $specs[ $tid ];
	if ( ! isset( $eintrag_global['spec_version'] ) || $eintrag_global['spec_version'] !== $spec['spec_version'] ) {
		$bericht['fehler'][] = "Global Section {$tid}: Spec-Version passt nicht zu {$spec['spec_version']}";
		return bsi_gen_abschluss( $bericht );
	}
	$felder  = isset( $eintrag_global['fields'] ) && is_array( $eintrag_global['fields'] ) ? $eintrag_global['fields'] : array();
	$pruef   = bsi_gen_pruefe_felder( $spec, $felder );
	$bericht = array_merge_recursive( $bericht, $pruef );
	if ( ! $pruef['fehler'] ) {
		$bericht['items'][] = bsi_gen_sektion( $spec, $felder, $uid, $bericht );
	}
	return bsi_gen_abschluss( $bericht );
}

/**
 * Erzeugt das BeBuilder-Array einer Seite.
 *
 * @param array         $seite     Seiten-JSON.
 * @param array         $specs     Spezifikationen nach id.
 * @param callable|null $uid       UID-Erzeuger; Standard: Mfn_Builder_Helper::unique_ID.
 * @param callable|null $global_id Rückruf template-id → Post-ID der Global Section (0 bei Fehler);
 *                                 ohne Rückruf werden Global Sections übersprungen.
 * @return array{items: array, flat: array, seo: string, fehler: string[], hinweise: string[], uebersprungen: string[]}
 */
function bsi_gen_seite( $seite, $specs, $uid = null, $global_id = null ) {
	if ( isset( $seite['aufbau'] ) ) {
		return bsi_gen_aufbau( $seite );
	}
	$uid       = $uid ? $uid : bsi_gen_uid_erzeuger();
	$bericht   = bsi_gen_bericht();
	$sektionen = isset( $seite['sections'] ) && is_array( $seite['sections'] ) ? $seite['sections'] : array();
	if ( ! $sektionen ) {
		$bericht['fehler'][] = 'Seite ohne Sektionen';
	}
	foreach ( $sektionen as $i => $sektion ) {
		$nr  = $i + 1;
		$tid = isset( $sektion['template'] ) ? $sektion['template'] : '';
		if ( ! isset( $specs[ $tid ] ) ) {
			$bericht['fehler'][] = "Sektion {$nr}: unbekanntes Template {$tid}";
			continue;
		}
		$spec = $specs[ $tid ];
		if ( ! isset( $sektion['spec_version'] ) || $sektion['spec_version'] !== $spec['spec_version'] ) {
			$bericht['fehler'][] = "Sektion {$nr}: Spec-Version passt nicht zu {$tid} {$spec['spec_version']}";
			continue;
		}
		if ( ! empty( $spec['global_section'] ) ) {
			if ( null === $global_id ) {
				$bericht['uebersprungen'][] = "Sektion {$nr} ({$tid}): Global Section ohne Import";
				continue;
			}
			$post_id = (int) $global_id( $tid );
			if ( $post_id <= 0 ) {
				$bericht['fehler'][] = "Sektion {$nr} ({$tid}): Global Section konnte nicht angelegt werden";
				continue;
			}
			$bericht['items'][] = array(
				'uid'                   => $uid(),
				'attr'                  => array(),
				'wraps'                 => array(),
				'mfn_global_section_id' => $post_id,
			);
			continue;
		}
		$felder  = isset( $sektion['fields'] ) && is_array( $sektion['fields'] ) ? $sektion['fields'] : array();
		$pruef   = bsi_gen_pruefe_felder( $spec, $felder );
		$bericht = array_merge_recursive( $bericht, $pruef );
		if ( $pruef['fehler'] ) {
			continue;
		}
		$bericht['items'][] = bsi_gen_sektion( $spec, $felder, $uid, $bericht, $nr );
	}
	return bsi_gen_abschluss( $bericht );
}

/**
 * Seite im nativen BeBuilder-Aufbau (Schlüssel „aufbau“, ab 1.9.0): Sektionen → Wraps → Elemente
 * genau so, wie BeTheme sie speichert (Form des Aufbau-Exports). Der Generator prüft nur die
 * Struktur und löst Medienverweise auf; alle übrigen Werte werden unverändert übernommen, damit
 * ein unveränderter Aufbau byte-gleich gespeichert wird. Für Bestandsseiten einer laufenden
 * Website und für neue Seiten, die aus vorhandenen Abschnitten zusammengesetzt werden.
 *
 * Medien: Ein Wert, der genau „medien:<kennung>“ lautet, wird durch die Adresse der übernommenen
 * Mediendatei ersetzt (Rückruf bsi_gen_medien_rueckruf mit Form „aufbau“: absolute Adresse mit
 * „#<Anhang-ID>“ wie im BeBuilder). Ohne übernommene Datei bleibt der Wert leer (Hinweis).
 *
 * @param array $seite Seiten-JSON mit „aufbau“.
 * @return array Bericht wie bsi_gen_seite.
 */
function bsi_gen_aufbau( $seite ) {
	$bericht = bsi_gen_bericht();
	if ( isset( $seite['sections'] ) ) {
		$bericht['fehler'][] = 'Seite mit „aufbau“ und „sections“: nur eines von beiden ist erlaubt.';
		return bsi_gen_abschluss( $bericht );
	}
	$aufbau = $seite['aufbau'];
	bsi_gen_aufbau_pruefen( $aufbau, $bericht );
	if ( $bericht['fehler'] ) {
		return bsi_gen_abschluss( $bericht );
	}
	$aufbau = bsi_gen_aufbau_medien( $aufbau, $bericht );
	if ( $bericht['fehler'] ) {
		return bsi_gen_abschluss( $bericht );
	}
	$gen             = bsi_gen_aufbau_bericht( $aufbau );
	$gen['hinweise'] = $bericht['hinweise'];
	return $gen;
}

/**
 * Ist der Aufbau eine einzelne Sektion statt einer Liste? BeTheme speichert Mega-Menü-Templates
 * so (Objekt mit uid und wraps); der Aufbau bleibt dann unverändert ein Objekt.
 *
 * @param mixed $aufbau Aufbau.
 * @return bool
 */
function bsi_gen_aufbau_einzeln( $aufbau ) {
	return is_array( $aufbau ) && isset( $aufbau['uid'] ) && array_key_exists( 'wraps', $aufbau );
}

/**
 * Sektionen eines Aufbaus als Liste (einzelne Sektion eingepackt).
 *
 * @param array $aufbau Aufbau.
 * @return array
 */
function bsi_gen_aufbau_sektionen( $aufbau ) {
	return bsi_gen_aufbau_einzeln( $aufbau ) ? array( $aufbau ) : $aufbau;
}

/**
 * Prüft die Struktur eines nativen Aufbaus (ohne Werte zu ändern). Verschachtelte Wraps
 * (Element mit eigenen „items“) werden mitgeprüft.
 *
 * @param mixed $aufbau  Aufbau.
 * @param array $bericht Bericht, per Referenz.
 */
function bsi_gen_aufbau_pruefen( $aufbau, &$bericht ) {
	$liste = function ( $wert ) {
		return is_array( $wert ) && ( array() === $wert || array_keys( $wert ) === range( 0, count( $wert ) - 1 ) );
	};
	if ( ! is_array( $aufbau ) || array() === $aufbau || ( ! $liste( $aufbau ) && ! bsi_gen_aufbau_einzeln( $aufbau ) ) ) {
		$bericht['fehler'][] = 'aufbau: nicht leere Liste von Sektionen erwartet.';
		return;
	}
	$uids  = array();
	$uid   = function ( $wert, $ort ) use ( &$uids, &$bericht ) {
		if ( ! is_string( $wert ) || ! preg_match( '/^[a-z0-9]{1,32}$/', $wert ) ) {
			$bericht['fehler'][] = "{$ort}: uid fehlt oder ungültig (a-z, 0-9).";
			return;
		}
		if ( isset( $uids[ $wert ] ) ) {
			$bericht['fehler'][] = "{$ort}: uid {$wert} doppelt (je Seite eindeutig).";
		}
		$uids[ $wert ] = true;
	};
	$items = function ( $liste_items, $ort ) use ( &$items, $uid, $liste, &$bericht ) {
		if ( ! $liste( $liste_items ) ) {
			$bericht['fehler'][] = "{$ort}: items muss eine Liste sein.";
			return;
		}
		foreach ( $liste_items as $i => $item ) {
			$iort = "{$ort}, Element " . ( $i + 1 );
			if ( ! is_array( $item ) ) {
				$bericht['fehler'][] = "{$iort}: Objekt erwartet.";
				continue;
			}
			$uid( isset( $item['uid'] ) ? $item['uid'] : null, $iort );
			if ( isset( $item['type'] ) && ( ! is_string( $item['type'] ) || ! preg_match( '/^[a-z0-9_]{0,40}$/', $item['type'] ) ) ) {
				$bericht['fehler'][] = "{$iort}: type ungültig.";
			}
			if ( isset( $item['items'] ) ) {
				$items( $item['items'], $iort );
			}
		}
	};
	foreach ( bsi_gen_aufbau_sektionen( $aufbau ) as $s => $sektion ) {
		$ort = 'Sektion ' . ( $s + 1 );
		if ( ! is_array( $sektion ) ) {
			$bericht['fehler'][] = "{$ort}: Objekt erwartet.";
			continue;
		}
		$uid( isset( $sektion['uid'] ) ? $sektion['uid'] : null, $ort );
		$wraps = isset( $sektion['wraps'] ) ? $sektion['wraps'] : array();
		if ( ! $liste( $wraps ) ) {
			$bericht['fehler'][] = "{$ort}: wraps muss eine Liste sein.";
			continue;
		}
		foreach ( $wraps as $w => $wrap ) {
			$wort = "{$ort}, Wrap " . ( $w + 1 );
			if ( ! is_array( $wrap ) ) {
				$bericht['fehler'][] = "{$wort}: Objekt erwartet.";
				continue;
			}
			$uid( isset( $wrap['uid'] ) ? $wrap['uid'] : null, $wort );
			$items( isset( $wrap['items'] ) ? $wrap['items'] : array(), $wort );
		}
	}
	array_walk_recursive(
		$aufbau,
		function ( $wert ) use ( &$bericht ) {
			if ( is_string( $wert ) && ( false !== strpos( $wert, "\0" ) || ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $wert, 'UTF-8' ) ) ) ) {
				$bericht['fehler'][] = 'aufbau: Wert mit Nullbyte oder ungültigem UTF-8.';
			}
		}
	);
	$bericht['fehler'] = array_values( array_unique( $bericht['fehler'] ) );
}

/**
 * Ersetzt Medienverweise „medien:<kennung>“ in einem Aufbau.
 *
 * @param array $aufbau  Aufbau.
 * @param array $bericht Bericht, per Referenz.
 * @return array
 */
function bsi_gen_aufbau_medien( $aufbau, &$bericht ) {
	$rueckruf = bsi_gen_medien_rueckruf();
	array_walk_recursive(
		$aufbau,
		function ( &$wert ) use ( $rueckruf, &$bericht ) {
			if ( ! is_string( $wert ) || 0 !== strpos( $wert, 'medien:' ) ) {
				return;
			}
			$kennung = bsi_gen_medium( $wert );
			if ( '' === $kennung ) {
				return;
			}
			if ( '!' === $kennung ) {
				$bericht['fehler'][] = "aufbau: {$wert}: Medium nicht in der Projektkonfiguration (medien).";
				return;
			}
			if ( ! $rueckruf ) {
				return;
			}
			$neu = (string) call_user_func( $rueckruf, $kennung, 'aufbau' );
			if ( '' === $neu ) {
				$bericht['hinweise'][] = "aufbau: Medium {$kennung} noch nicht in der Mediathek (Geteilte Inhalte); Wert bleibt leer.";
			}
			$wert = $neu;
		}
	);
	return $aufbau;
}

/**
 * Bericht (items, flat, seo) zu einem fertigen Aufbau, ohne Prüfung. Die flache Liste für
 * Mfn_Helper::preparePostUpdate enthält Sektionen, Wraps, verschachtelte Wraps und Elemente.
 * Der SEO-Text entsteht mit BeTheme selbst (Mfn_Builder_Admin::rankMath), wenn verfügbar,
 * sonst aus Überschriften und Texten.
 *
 * @param array $aufbau Aufbau.
 * @return array
 */
function bsi_gen_aufbau_bericht( $aufbau ) {
	$bericht          = bsi_gen_bericht();
	$bericht['items'] = $aufbau;
	$sektionen        = bsi_gen_aufbau_sektionen( $aufbau );
	$flach            = function ( $items ) use ( &$flach, &$bericht ) {
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$bericht['flat'][] = array_diff_key( $item, array( 'items' => 1 ) );
			if ( isset( $item['items'] ) ) {
				$flach( $item['items'] );
			}
		}
	};
	foreach ( $sektionen as $sektion ) {
		if ( ! is_array( $sektion ) ) {
			continue;
		}
		$bericht['flat'][] = array_diff_key( $sektion, array( 'wraps' => 1 ) );
		foreach ( ( isset( $sektion['wraps'] ) && is_array( $sektion['wraps'] ) ) ? $sektion['wraps'] : array() as $wrap ) {
			if ( ! is_array( $wrap ) ) {
				continue;
			}
			$bericht['flat'][] = array_diff_key( $wrap, array( 'items' => 1 ) );
			$flach( isset( $wrap['items'] ) ? $wrap['items'] : array() );
		}
	}
	$text = '';
	if ( class_exists( 'Mfn_Builder_Admin' ) && method_exists( 'Mfn_Builder_Admin', 'rankMath' ) ) {
		try {
			$admin = new Mfn_Builder_Admin( true );
			$text  = (string) $admin->rankMath( false, $sektionen );
		} catch ( Throwable $e ) {
			$text = '';
		}
	} else {
		foreach ( $bericht['flat'] as $item ) {
			$attr = isset( $item['attr'] ) && is_array( $item['attr'] ) ? $item['attr'] : array();
			if ( isset( $item['type'], $attr['title'], $attr['header_tag'] ) && 'heading' === $item['type'] && is_string( $attr['title'] ) ) {
				$tag   = preg_replace( '/[^a-z0-9]/', '', (string) $attr['header_tag'] );
				$text .= "\n<{$tag}>" . $attr['title'] . "</{$tag}>";
			} elseif ( isset( $attr['content'] ) && is_string( $attr['content'] ) ) {
				$text .= "\n" . $attr['content'];
			}
		}
	}
	// Weiche Trennzeichen (U+00AD) wie im Generator entfernen (Keyword-Erkennung).
	$bericht['seo'] = str_replace( "\u{00AD}", '', $text );
	return $bericht;
}
