# Changelog BeBuilder Seiten-Import

Format je Version: `## <version> – <Datum>`; die CI verlangt einen Eintrag zur Version in `BSI_VERSION`. Die Spalte „Skill“ der Versionstabelle in `bebuilder-seiten-import/README.md` nennt die passende Skill-Version.

## 1.9.1 – 11.12.2026
- Inhalte-Export: je Eintrag `kennung` (Kennung des Imports, leer bei Inhalten, die nicht vom Import stammen) und `entwurf_von` (ID des Originals bei Änderungsentwürfen, sonst 0). Damit ordnet ein Abgleich vom Import angelegte Entwürfe ihrer Datei zu und überspringt Änderungsentwürfe, statt sie als neue Einträge anzulegen.
- Oberfläche „Änderungen an veröffentlichten Inhalten“: Bei abweichender BeTheme-Version steht die Bestätigung „Abweichende BeTheme-Version bewusst verwenden“ jetzt über der Tabelle, vor den Knöpfen „Änderung veröffentlichen“ (vorher nur weiter unten bei den Importoptionen; ohne sie scheiterte das Veröffentlichen). Ergebnis eines gescheiterten Veröffentlichens heißt „nicht veröffentlicht“ statt „nicht importiert“.
- Nicht veröffentlichte Originale zeigen „Vorschau“ statt „Live ansehen“ und keinen Pfad. Überflüssige Änderungsentwürfe: Hinweis nennt den Weg zum Löschen („Auswahl importieren …“), der Trockenlauf beschreibt das Löschen.
- Generalprobe mit echtem WordPress 7.2, BeTheme 29.0.6.1, Yoast SEO 28.9 und den Plugins einer laufenden Website (Datenbanksicherung, lokale Wegwerf-Instanz): Abgleich ohne Unterschied für alle 24 BeBuilder-Einträge und 9 Beiträge; Änderungsentwurf, Vorschau, Veröffentlichen, Wiederherstellen und Sperre nach Handänderung live; Frontend aller 29 öffentlichen Adressen nach Wiederherstellen gleich dem Ausgangsstand (bis auf Änderungsdatum). Grundlage der Korrekturen in dieser Version.

## 1.9.0 – 11.12.2026
- Neu: Seiten im nativen BeBuilder-Aufbau (Seiten-JSON-Schlüssel `aufbau` statt `sections`): Struktur wird geprüft (uids, Elementtypen, verschachtelte Wraps, Mega-Menü als einzelne Sektion), `medien:<kennung>` als Wert wird zur Adresse mit `#<Anhang-ID>`, alles andere bleibt byte-gleich; SEO-Text mit `Mfn_Builder_Admin::rankMath`; flache Liste für `preparePostUpdate` mit verschachtelten Wraps. `specs` darf leer sein.
- Neu: Bestand laufender Websites (`wp_id`, `stand`) und Änderungen an veröffentlichten Inhalten (neue Datei `inc/aenderung.php`): Zustand und Stand-Prüfsumme, Änderungsentwurf statt direktem Schreiben, „Änderung veröffentlichen“ (einzeln oder Auswahl, Rückfrage, Backup-Bestätigung, Sperre, Protokoll, Rücklesen) und „Vorherigen Stand wiederherstellen“; Schutz vor Handänderungen live und im Entwurf; Originale im Entwurf werden direkt aktualisiert. Vom Import angelegte Seiten mit `aufbau` und Beiträge wechseln nach dem Veröffentlichen von Hand in diesen Ablauf. Filter `wp_insert_post_data` hält Änderungsentwürfe in jedem Kontext als Entwurf; Hinweis im Editor.
- Neu: Beiträge und Portfolio-Einträge mit HTML-Inhalt (Importdaten-Schlüssel `beitraege`, neue Datei `inc/beitraege.php`): Titel, Slug, Inhalt (Block „Individuelles HTML“), Auszug, vorhandene Begriffe, Beitragsbild, SEO; neue als Entwurf. Voraussetzung `unfiltered_html`.
- SEO-Felder für Bestandseinträge zusätzlich `og_title`, `og_description`; `index` `null` = Vorgabe des SEO-Plugins.
- Inhalte-Export (Erweiterung des Aufbau-Exports): alle Seiten, Beiträge, Portfolio-Einträge und Templates mit Stand, Slug, Inhalt, Auszug, Begriffen, Bild und SEO; Gesamtexport zusätzlich Mediathek, Menüs, Formular-Markup, Begriffe und Zusatz-CSS. Grundlage, um eine Website als Daten zu führen und Handänderungen abzugleichen.
- Oberfläche: Tabellen „Änderungen an veröffentlichten Inhalten“ und „Beiträge und Portfolio“; Stapel und Auswahl umfassen Beiträge.
- Getestet im Projekt (Integrationstest mit WordPress-Ersatz, 139 Prüfungen gegen den vollständigen Inhalt einer laufenden Website mit 19 Seiten, 5 Templates, 1 Beitrag, 8 Portfolio-Einträgen): Abgleich ohne Unterschied, Änderungsentwurf, Veröffentlichen, Wiederherstellen byte-gleich, Handänderungen live und im Entwurf, Templates ohne Bedingungen, neue Beiträge und Seiten, Medienverweise, Strukturfehler, Rechte, Nonce, Backup-Pflicht. Lokale Styles: `Mfn_Helper::preparePostUpdate` aus BeTheme 29.0.6.1 erzeugt aus der flachen Liste für alle 24 Seiten und Templates dieselben Werte wie gespeichert. Code-Belege für 29.0.6.1 zeilengleich zu 29.0.8 (Speicherweg, Vorschau, Global Sections, 404-Optionen). Mit echtem WordPress und BeTheme nicht überprüfbar (Generalprobe ausstehend). Datenformat 1, kompatibel (optionale Schlüssel).

## 1.8.0 – 09.12.2026
- Neu: Projekt ohne Child-Theme. Ein Projekt-Plugin kann den Filter `bsi_projekt` registrieren; das aktive Theme bleibt unverändert (README, Abschnitt „Projekt ohne Child-Theme“). Dazu Projektschlüssel `medien_basis` (absoluter Medienordner unter `wp-content`, Standard weiterhin das aktive Theme). Basisordner außerhalb von `wp-content`, Nachbarordner mit gleichem Namensanfang und Dateien, die den Ordner über Verknüpfungen verlassen, werden abgelehnt; die Meldung nennt `medien_basis`.
- Neu: Projektschlüssel `seo_plugin` mit `rank_math` (Standard, unverändert) oder `yoast`. Für Yoast SEO schreibt der Import `_yoast_wpseo_title`, `_yoast_wpseo_metadesc`, `_yoast_wpseo_focuskw` und `_yoast_wpseo_meta-robots-noindex` (`1` noindex, `2` index). Vorprüfung: unbekannter Wert ist ein Fehler (Abbruch vor dem Schreiben); gewähltes Plugin nicht aktiv bzw. Rank Math gewählt bei aktivem Yoast SEO ist ein Hinweis. Neue Funktionen `bsi_import_seo_plugin()`, `bsi_import_seo_pruefe()`, `bsi_import_seo_schreiben()`.
- Neu: Aufbau-Export (nur lesend, neue Datei `inc/aufbau.php`): gespeicherter BeBuilder-Aufbau einzelner oder aller Seiten, Beiträge und Templates als JSON mit Übersicht, Seitenoptionen und vollständigem Aufbau (serialisiert und „encode“). Links in der Bestandsanalyse; `admin-post.php?action=bsi_aufbau`, Nonce, `manage_options`.
- Getestet in einer Testinstanz (WordPress 6.9 mit SQLite, BeTheme-Ersatz 29.0.8, ohne Child-Theme, Projekt über ein Test-Plugin angemeldet): 40 Prüfungen zu Medienordner und Gegenproben (Pfad mit `..`, Verknüpfung nach außen, Basis außerhalb, Nachbarordner, fehlender Ordner), Import mit Rank Math und Yoast, Abbruch ohne Schreiben bei unbekanntem `seo_plugin`, Aufbau-Export (beide Speicherformate, Templates, Papierkorb, unzulässige Typen, schreibt nichts); Download mit gültiger und ungültiger Nonce, als Abonnent (403) und ohne BeBuilder-Aufbau (404). Mit echtem BeTheme und aktivem Yoast SEO nicht überprüfbar (Pilot). Datenformat 1, kompatibel (optionale Schlüssel).

## 1.7.0 – 08.12.2026
- Neu: Seiten-JSON mit optionalen Schlüsseln `sprache` und `uebersetzung_von` (neue Datei `inc/sprache.php`). Ist Polylang aktiv, setzt der Import die Sprache der Seite und verknüpft Original und Übersetzungen über die öffentlichen Polylang-Funktionen; die Reihenfolge des Imports ist egal, auch ein unveränderter Neuimport stellt die Verknüpfung her. Ohne Polylang wird die Seite ohne Sprache angelegt (Hinweis). Vorprüfung: ungültiges Kürzel, unbekannter, gleichsprachiger oder verketteter Bezug, Übersetzung ohne eigene Sprache und in Polylang fehlende Sprache sind Fehler; gleicher Pfad in mehreren Sprachen ist ein Hinweis (Polylang ohne gemeinsame Slugs).
- Elternseiten werden nur unter Seiten derselben Sprache gesucht (bisher nur über den Pfad). Seiten ohne `sprache` verhalten sich wie bisher.
- Generator: Felder vom Typ `link` erlauben bei internen Pfaden einfache Abfrageparameter (`?name=wert&…`, nur `a-z0-9_-`); die Permalink-Schreibweise bleibt erhalten. `link_intern` unverändert.
- Getestet in einer Testinstanz (WordPress 7.1.5, Polylang 3.9.3, Contact Form 7 6.2.6, BeTheme-Ersatz): 24 Prüfungen zu Sprache, Verknüpfung in beiden Reihenfolgen, Elternseite je Sprache, Fehlerfällen und Links. Datenformat 1, kompatibel (optionale Schlüssel).

## 1.6.0 – 07.12.2026
- Neu: Bestandsanalyse (nur lesend) unter Werkzeuge → Seiten-Import, auch ohne registriertes Projekt: WordPress, PHP, Themes und Plugins mit Versionen, Grundeinstellungen, Seiten mit Pfad, Status, BeBuilder-Nutzung und Import-Kennung, Pfade mit mehreren Seiten (Entwurf neben veröffentlichter Seite), Menüs und Positionen, theme_mods, ausgewählte BeTheme-Optionen (`google-font-mode`, `background-body`, `color-text`, `error404-*`), Kennzahlen der Code-Optionen (`custom-css`, `custom-js`, `footer-copy`: Länge, Skript, JSON-LD, externe Hosts), externe Adressen in allen BeTheme-Optionen, Contact-Form-7-Formulare mit Feldtypen, BeTheme-Templates nach Typ, Bilder ohne Alt-Text. Download als JSON (`admin-post.php?action=bsi_bestand`, Nonce, `manage_options`). Schreibt nichts, keine externen Anfragen, keine Einsendungen oder Benutzerdaten.
- Neu: Formulare dürfen den Schlüssel `zusatz` (Objekt) enthalten; erlaubt sind `acceptance_as_validation` und `do_not_store` mit `on`/`off`. Der Import schreibt sie als Zusatzeinstellungen von Contact Form 7 (bisher immer leer); nicht erlaubte Schlüssel entfallen mit Hinweis. Mit `acceptance_as_validation: on` bleibt der Senden-Knopf aktiv, eine fehlende Zustimmung meldet das Formular als Fehler.
- Hinweis: Formulare mit `zusatz` zeigen einmal „Daten geändert“. Datenformat 1, kompatibel (optionaler Schlüssel).

## 1.5.3 – 07.12.2026
- Generator: Interne Links (`/seite`, `/bereich/seite`, mit oder ohne `#anker`) aus Link-Elementen und Linklisten folgen der Permalink-Einstellung (`user_trailingslashit`). Bei Permalinks mit abschließendem Schrägstrich zeigt `/betrieb` jetzt direkt auf `/betrieb/` statt über eine Weiterleitung von WordPress. Anker, Startseite `/`, externe Adressen, `mailto:` und `tel:` bleiben unverändert; Seitendaten müssen nicht angepasst werden.
- Hinweis: Nach dem Update zeigen betroffene Seiten einmal „Daten geändert“; ein erneuter Import übernimmt die neuen Links. Datenformat 1, kompatibel.

## 1.5.2 – 06.12.2026
- Honeypot: Enthält ein Formular den Platzhalter `{{honeypot}}` und registriert kein Plugin den Contact-Form-7-Tag `honeypot`, meldet die Vorprüfung einen Fehler und der Import legt das Formular nicht an (bisher: Formular ohne Honeypot, nur Hinweis). Neue Funktion `bsi_import_honeypot_fehler()`; Formulare ohne Platzhalter unverändert.
- README: Abschnitt Sicherheit nennt die Ausnahme für `seitenstatus` `publish` (bisher Widerspruch zur Schlüsseltabelle); Voraussetzungen und Schnittstelle zum Honeypot präzisiert. Datenformat 1, kompatibel.

## 1.5.1 – 06.12.2026
- Getestete BeTheme-Version 29.0.8 (`BSI_BETHEME_GETESTET`): Die belegten Stellen (Speicherweg `builder-storage`/`mfn-page-items`/`mfn-page-items-seo`/`mfn-page-object`/`Mfn_Helper::preparePostUpdate`, Seitenoptionen, Option `betheme` mit `error404-*`, Datenmodell) stehen in 29.0.8 unverändert an denselben Zeilen. Import, Medien und Darstellung in einer Testinstanz mit 29.0.8 geprüft. Mit 29.0.8 entfällt die Bestätigung „Abweichende BeTheme-Version“; ältere Versionen brauchen sie. Funktional unverändert.

## 1.5.0 – 06.12.2026
- Neu: Projektschlüssel `medien` (optional): Kennung → `datei` (relativ zum Child-Theme, webp/avif/jpg/jpeg/png), `alt`, `titel`. Bildfelder dürfen `medien:<kennung>` enthalten. Medien erscheinen unter „Geteilte Inhalte“ (Typ „Medium“) und werden mit „Anlegen“ bzw. „Alles importieren“ in die Mediathek übernommen (`media_handle_sideload`, Alt-Text, Meta `<praefix>_medien_id` und `_medien_hash`). Geänderte Datei oder geänderter Alt-Text: neue Mediendatei, die alte bleibt erhalten.
- Generator: `medien:<kennung>` wird beim Import in den Pfad `/wp-content/uploads/…` der übernommenen Datei aufgelöst (`bsi_gen_medien_rueckruf`); ohne übernommene Datei Platzhalter mit Hinweis. Unbekannte Kennung ist ein Fehler. Bildwerte aus Wiederholgruppen werden jetzt ebenfalls auf lokale Mediendateien geprüft.
- Seitenstatus berücksichtigt die Zuordnung der Medien (nach der Übernahme „Daten geändert“, Neuimport ersetzt Platzhalter). Datenformat 1, kompatibel.

## 1.4.0 – 06.12.2026
- Neu: Projektschlüssel `einstellungen` (optional) mit `wordpress` (Option → Wert, nur aus einer festen Liste: Allgemein, Diskussion, Lesen, Medien, Permalinks) und `betheme` (Schlüssel der Option `betheme` → Text, Zahl oder Liste von Texten). Abschnitt „Einstellungen“ unter Werkzeuge → Seiten-Import: Trockenlauf mit Ist/Soll und Zustand, Knopf „Einstellungen übernehmen“ (Rückfrage, Backup-Bestätigung wie beim ersten Import, Sperre, Protokoll), „Einstellungen zurücksetzen“ (Stand davor, Option `bsi_einstellungen_vorher`, wechselseitig). Permalink-Änderung leert die Rewrite-Regeln. Unbekannte BeTheme-Schlüssel werden als „neuer Schlüssel“ angezeigt, unzulässige Optionen und Werte abgelehnt. Deinstallation entfernt `bsi_einstellungen_vorher`. Datenformat 1, kompatibel.

## 1.3.4 – 06.12.2026
- Generator: Ein Bildelement mit `optional: true` und leerem Feldwert erzeugt kein Element mehr (bisher Platzhalter „[Bild folgt]“). Pflichtbilder ohne Wert und Bildfelder mit `[Platzhalter]` unverändert. Datenformat 1.

## 1.3.3 – 06.12.2026
- Kommentare und zwei Hinweistexte der Oberfläche ohne Verweise auf interne Projektdokumente (Entscheidungs-, Aufgaben- und Befundnummern). Funktional unverändert, Datenformat 1.

## 1.3.2 – 05.12.2026
- Eigenes Repository `CE-MHubrach/bebuilder-seiten-import` als einzige Quelle; Projekte beziehen das Release-ZIP zu einer gepinnten Version, der Skill „website-produktionssystem“ verweist ab 1.10.0 hierher statt eine Kopie zu enthalten.
- CI (PHP-Syntax 8.1/8.3, PHPCS, Versionsabgleich Kopf/`BSI_VERSION`, CHANGELOG, Gitleaks) und automatisches Release mit ZIP und `SHA256SUMS.txt`.
- Plugin-Kopf mit `Plugin URI`; Beispiele und Kommentare ohne Projektbezug. Code funktional unverändert gegenüber 1.3.1, Datenformat 1.

## Frühere Versionen (entstanden im ersten Projekt)
- 1.3.1: Hauptknopf „Alles importieren und übernehmen …“ oben.
- 1.3.0: Projektschlüssel `seitenstatus` (veröffentlicht importieren im Wartungsmodus); Startseite und 404-Seite automatisch.
- 1.2.1: SEO-Text ohne weiche Trennzeichen.
- 1.2.0: Audit: Sperre gegen Doppelklick, Schutz von Hand geänderter Inhalte, vollständige Vorprüfung, `Update URI`, Deinstallation, Barrierefreiheit der Oberfläche.
- 1.1.0: Prüfung des Datenformats, Schnittstelle dokumentiert.
- 1.0.0: aus einem Child-Theme herausgelöst; Stapelimport, Trockenlauf, Übersicht.
