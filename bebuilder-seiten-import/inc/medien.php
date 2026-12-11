<?php
/**
 * Medien aus dem Child-Theme oder dem Ordner „medien_basis“ in die Mediathek übernehmen
 * (Projektschlüssel „medien“).
 * Jedes Medium hat eine Kennung; Seiten-JSON verweisen mit „medien:<kennung>“ darauf.
 * Die Übernahme ist ein geteilter Inhalt (Werkzeuge → Seiten-Import, Abschnitt
 * „Geteilte Inhalte“): Datei einmal hochladen, bei geänderter Datei oder geändertem
 * Alt-Text als neue Mediendatei; ältere Dateien bleiben in der Mediathek.
 *
 * @package bebuilder-seiten-import
 */

defined( 'ABSPATH' ) || exit;

/**
 * Basisordner der Mediendateien mit abschließendem Schrägstrich: Projektschlüssel
 * „medien_basis“ (absoluter Pfad, z. B. Ordner eines Projekt-Plugins) oder das aktive
 * (Child-)Theme. Der Ordner muss existieren und unter wp-content liegen; sonst ''.
 *
 * @return string
 */
function bsi_medien_basis() {
	$basis = bsi_projekt( 'medien_basis', '' );
	if ( ! is_string( $basis ) || '' === $basis ) {
		$basis = get_stylesheet_directory();
	}
	$echt   = realpath( $basis );
	$inhalt = realpath( WP_CONTENT_DIR );
	if ( false === $echt || false === $inhalt || ! is_dir( $echt ) || 0 !== strpos( trailingslashit( $echt ), trailingslashit( $inhalt ) ) ) {
		return '';
	}
	return trailingslashit( $echt );
}

/**
 * Konfigurierte Medien: Kennung → { datei, alt, titel }; datei relativ zum Basisordner
 * (bsi_medien_basis()).
 *
 * @return array<string, array{datei: string, alt: string, titel: string}>
 */
function bsi_medien_konfig() {
	$roh    = bsi_projekt( 'medien', array() );
	$medien = array();
	foreach ( is_array( $roh ) ? $roh : array() as $id => $m ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9-]+$/', $id ) || ! is_array( $m ) || empty( $m['datei'] ) ) {
			continue;
		}
		$medien[ $id ] = array(
			'datei' => (string) $m['datei'],
			'alt'   => isset( $m['alt'] ) ? (string) $m['alt'] : '',
			'titel' => isset( $m['titel'] ) ? (string) $m['titel'] : $id,
		);
	}
	return $medien;
}

/**
 * Absoluter Pfad der Quelldatei im Basisordner oder '' bei unzulässigem oder fehlendem Pfad.
 * Auch über Verknüpfungen darf die Datei den Basisordner nicht verlassen.
 *
 * @param string $datei Pfad relativ zum Basisordner.
 * @return string
 */
function bsi_medien_quelle( $datei ) {
	if ( ! preg_match( '~^[a-z0-9_-]+(/[a-z0-9_-]+)*/[a-z0-9_.-]+\.(webp|avif|jpg|jpeg|png)$~', $datei ) || false !== strpos( $datei, '..' ) ) {
		return '';
	}
	$basis = bsi_medien_basis();
	if ( '' === $basis ) {
		return '';
	}
	$pfad = realpath( $basis . $datei );
	return ( false !== $pfad && 0 === strpos( $pfad, $basis ) && is_readable( $pfad ) ) ? $pfad : '';
}

/**
 * Prüfsumme eines Mediums (Dateiinhalt und Alt-Text).
 *
 * @param array $m Medium aus bsi_medien_konfig().
 * @return string Leer, wenn die Datei fehlt.
 */
function bsi_medien_hash( $m ) {
	$quelle = bsi_medien_quelle( $m['datei'] );
	return '' === $quelle ? '' : hash( 'sha256', hash_file( 'sha256', $quelle ) . '|' . $m['alt'] );
}

/**
 * Pfad /wp-content/uploads/… der übernommenen Datei eines Mediums oder ''.
 * Setzt den Standard-Upload-Ordner voraus (wie die Bildprüfung des Generators).
 * Form „aufbau“ (ab 1.9.0, nativer BeBuilder-Aufbau): absolute Adresse mit „#<Anhang-ID>“,
 * wie der BeBuilder sie in Bildfeldern speichert.
 *
 * @param string $id   Kennung.
 * @param string $form pfad (Standard) oder aufbau.
 * @return string
 */
function bsi_medien_pfad( $id, $form = 'pfad' ) {
	$anhang = bsi_import_finde( 'attachment', bsi_meta( 'medien_id' ), $id );
	$datei  = $anhang ? (string) get_post_meta( $anhang, '_wp_attached_file', true ) : '';
	if ( '' === $datei ) {
		return '';
	}
	$pfad = '/wp-content/uploads/' . ltrim( $datei, '/' );
	return 'aufbau' === $form ? home_url( $pfad ) . '#' . (int) $anhang : $pfad;
}

/**
 * Zustand aller Medien für die Liste der geteilten Inhalte.
 *
 * @return array<int, array{typ: string, kennung: string, titel: string, post_id: int, zustand: string}>
 */
function bsi_medien_status() {
	$liste = array();
	foreach ( bsi_medien_konfig() as $id => $m ) {
		$anhang = bsi_import_finde( 'attachment', bsi_meta( 'medien_id' ), $id );
		$hash   = bsi_medien_hash( $m );
		if ( '' === $hash ) {
			$zustand = 'fehler';
		} elseif ( ! $anhang ) {
			$zustand = 'neu';
		} else {
			$zustand = get_post_meta( $anhang, bsi_meta( 'medien_hash' ), true ) === $hash ? 'aktuell' : 'daten_geaendert';
		}
		$liste[] = array(
			'typ'     => 'medium',
			'kennung' => $id,
			'titel'   => $m['titel'] . ' (' . basename( $m['datei'] ) . ')',
			'post_id' => $anhang,
			'zustand' => $zustand,
		);
	}
	return $liste;
}

/**
 * Übernimmt ein Medium in die Mediathek (neue Mediendatei mit Alt-Text und Kennung).
 * Eine vorher übernommene Datei bleibt erhalten, verliert aber die Kennung.
 *
 * @param string $id  Kennung.
 * @param array  $erg Ergebnis, per Referenz (meldungen, hinweise).
 * @return int Anhang-ID oder 0.
 */
function bsi_medien_uebernehmen( $id, &$erg ) {
	$medien = bsi_medien_konfig();
	if ( ! isset( $medien[ $id ] ) ) {
		$erg['meldungen'][] = "Medium {$id}: nicht in der Projektkonfiguration.";
		return 0;
	}
	$m      = $medien[ $id ];
	$quelle = bsi_medien_quelle( $m['datei'] );
	if ( '' === $quelle ) {
		$erg['meldungen'][] = '' === bsi_medien_basis() ? "Medium {$id}: Basisordner (medien_basis) fehlt oder liegt nicht unter wp-content." : "Medium {$id}: Datei {$m['datei']} fehlt oder Pfad unzulässig.";
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$tmp = wp_tempnam( basename( $quelle ) );
	if ( ! $tmp || ! copy( $quelle, $tmp ) ) {
		$erg['meldungen'][] = "Medium {$id}: temporäre Kopie fehlgeschlagen.";
		return 0;
	}
	$anhang = media_handle_sideload(
		array(
			'name'     => basename( $quelle ),
			'tmp_name' => $tmp,
		),
		0,
		$m['titel']
	);
	if ( is_wp_error( $anhang ) ) {
		wp_delete_file( $tmp );
		$erg['meldungen'][] = "Medium {$id}: " . $anhang->get_error_message();
		return 0;
	}
	$alt = bsi_import_finde( 'attachment', bsi_meta( 'medien_id' ), $id );
	if ( $alt ) {
		delete_post_meta( $alt, bsi_meta( 'medien_id' ) );
	}
	update_post_meta( $anhang, '_wp_attachment_image_alt', sanitize_text_field( $m['alt'] ) );
	update_post_meta( $anhang, bsi_meta( 'medien_id' ), $id );
	update_post_meta( $anhang, bsi_meta( 'medien_hash' ), bsi_medien_hash( $m ) );
	$erg['hinweise'][] = "Medium {$id} in die Mediathek übernommen (#{$anhang})" . ( $alt ? "; vorherige Datei #{$alt} bleibt erhalten." : '.' );
	return (int) $anhang;
}

/**
 * Zuordnung Kennung → Anhang-ID (für die Prüfsumme der Seiten).
 *
 * @return array<string, int>
 */
function bsi_medien_zuordnung() {
	$z = array();
	foreach ( array_keys( bsi_medien_konfig() ) as $id ) {
		$z[ $id ] = bsi_import_finde( 'attachment', bsi_meta( 'medien_id' ), $id );
	}
	return $z;
}
