# BeBuilder Seiten-Import (WordPress-Plugin)

Erzeugt BeBuilder-Seiten für BeTheme aus Komponenten-Spezifikationen und Seiten-JSON eines Projekts und importiert sie als Entwurf; ab 2.0.0 führt ein Durchgang (Start, Import, Vorschau und Veröffentlichen, Abschluss) durch den normalen Ablauf. Werkzeuge → Seiten-Import: Übersicht, Trockenlauf, „Alles importieren“, „Nur Geänderte“, Auswahl, geteilte Inhalte (Global Sections, Formulare, Header/Footer), Zurücksetzen, Protokoll, Startseite und 404-Seite festlegen, Bestandsanalyse und Inhalte-Export (nur lesend). Ab 1.9.0 auch für laufende Websites: Seiten im nativen BeBuilder-Aufbau, Beiträge und Portfolio-Einträge mit HTML-Inhalt, Änderungen an veröffentlichten Inhalten nur über einen Änderungsentwurf (Vorschau, „Änderung veröffentlichen“, „Vorherigen Stand wiederherstellen“).

## Zusammenspiel mit dem Skill „website-produktionssystem“

Das Plugin ist die WordPress-Hälfte des Website-Produktionssystems. Die Claude-Hälfte ist der Skill „website-produktionssystem“ (ab 1.10.0 verweist er auf dieses Repository; 1.7.0 bis 1.9.0 enthielten eine Kopie):

| Skill (Claude) | Plugin (WordPress) |
| --- | --- |
| Komponenten-Spezifikationen `specs/components/*.json` nach Schema `specs/schema/komponente.schema.json` | liest Specs aus den Importdaten, erzeugt daraus Sektionen, Wraps und Elemente |
| Seiten-JSON `pages/*.json`, Global Sections `pages/global/`, Formulare `formulare/*.json` | legt Seiten als Entwurf an, Global Sections als Template, Formulare in Contact Form 7 |
| `tools/baue_importdaten.py` bündelt alles in `<child-theme>/import/<projekt>-daten.php` (Datenformat 1) | prüft das Datenformat und lehnt fremde Formate ab |
| Child-Theme oder Projekt-Plugin meldet das Projekt über den Filter `bsi_projekt` an (Vorlage `inc/projekt.php`) | liest Konfiguration, Präfixe und Layout aus dem Filter |
| Referenz 04 beschreibt Generator, Import und Pilot und nennt die Mindestversion des Plugins | Quelle und Releases: dieses Repository (`CE-MHubrach/bebuilder-seiten-import`) |

**Regel:** Die Schnittstelle unten ändern Skill und Plugin nur gemeinsam. Eine inkompatible Änderung erhöht `BSI_DATENFORMAT` im Plugin und `format` in `baue_importdaten.py` im selben Schritt; das Skill-CHANGELOG nennt die passende Plugin-Version, das Plugin-CHANGELOG (`CHANGELOG.md` dieses Repositorys) die passende Skill-Version. Projekte pinnen eine Plugin-Version samt SHA-256 und beziehen das Release-ZIP; sie kopieren den Code nicht.

## Installation

1. ZIP `bebuilder-seiten-import_<version>.zip` aus den [Releases dieses Repositorys](https://github.com/CE-MHubrach/bebuilder-seiten-import/releases), SHA-256 gegen `SHA256SUMS.txt` prüfen.
2. Plugins → Installieren → Plugin hochladen, aktivieren (oder vorhandene Version ersetzen). Voraussetzungen: WordPress ab 6.5 (Laufzeittest mit 7.1.5), PHP ab 8.1, BeTheme (getestet 29.0.8), Child-Theme oder Projekt-Plugin mit Filter `bsi_projekt` (ab 1.8.0 ohne Child-Theme möglich, siehe unten), für Formulare Contact Form 7 (Laufzeittest mit 6.2.6); enthält ein Formular den Platzhalter `{{honeypot}}`, zusätzlich ein Plugin mit dem CF7-Tag `honeypot` (z. B. CF7 Apps).
3. Werkzeuge → Seiten-Import (Link auch in der Plugin-Liste). Vor dem ersten Import Backup.

**Updates:** nur über das Release-ZIP. `Update URI: false` verhindert, dass WordPress ein gleichnamiges Plugin aus wordpress.org als Update anbietet.

**Rollback:** ZIP der Vorversion aus den Releases hochladen und „Vorhandene Version ersetzen“. Inhalte bleiben unberührt; Formulare, die mit 1.2.0 importiert wurden, prüft 1.1.0 wieder nur am Formular-Markup.

**Deinstallation:** löscht nur Protokoll, Sperre, Berichte und die Sicherung der Einstellungen des Plugins (übernommene Einstellungen bleiben gesetzt). Importierte Seiten, Templates, Formulare und ihre Meta-Schlüssel bleiben (gehören zur Website; bei Neuinstallation wieder erkannt).

**Datenschutz:** Das Plugin erzeugt keine Ausgabe im Frontend, lädt dort keinen Code außer dem Filter, der Änderungsentwürfe als Entwurf hält (ab 1.9.0, `wp_insert_post_data`, ohne Ausgabe), und stellt keine externen Anfragen. Das Protokoll (Option `bsi_protokoll`, 20 Einträge, nur für Administratoren sichtbar) speichert den Benutzernamen des auslösenden Administrators zur Nachvollziehbarkeit. Die Bestandsanalyse (ab 1.6.0) liest nur; sie zeigt Seitentitel, Plugin- und Theme-Daten, keine Benutzer, Einsendungen oder Formularempfänger, und speichert nichts. Der Aufbau-Export (ab 1.8.0) liest nur den gespeicherten BeBuilder-Aufbau mit Texten und Seitenoptionen; er speichert nichts.

## Schnittstelle (Datenformat 1)

### Projektkonfiguration (Filter `bsi_projekt`, Array)

| Schlüssel | Pflicht | Bedeutung |
| --- | --- | --- |
| `name` | ja | Anzeigename des Projekts |
| `version` | ja | Version der Projektdaten (Child-Theme- oder Projekt-Plugin-Version); Teil der Prüfsummen |
| `daten` | ja | Importdaten (siehe unten) |
| `praefix` | empfohlen | CSS-Präfix der Projektklassen, z. B. `abc` → `abc-tpl-hero`, `abc-section--gerade` (Standard `bsi`) |
| `meta_praefix` | empfohlen | Präfix der Post-Meta-Schlüssel, z. B. `_abc` (Standard `_bsi`); nach dem ersten Import nicht mehr ändern |
| `layout` | nein | `klassen` (CSS-Basisklasse), `header`/`footer` je `shortcode` und `titel`; fehlt es, legt der Import keine Header-/Footer-Templates an |
| `platzhalter_bild` | nein | Markup für Bildfelder mit Platzhalter (dekorativ, z. B. Inline-SVG) |
| `honeypot_name` | nein | Feldname für `[honeypot …]` (Standard `website-url`) |
| `startseite` | nein | page_id der Startseite (Knopf „Als Startseite festlegen“) |
| `seite_404` | nein | page_id der 404-Seite (Knopf „Als 404-Seite in BeTheme setzen“) |
| `einstellungen` | nein | Grundeinstellungen: `wordpress` (Option → Wert; erlaubt nur `blogname`, `blogdescription`, `timezone_string`, `date_format`, `time_format`, `start_of_week`, `permalink_structure`, `default_comment_status`, `default_ping_status`, `default_pingback_flag`, `comment_registration`, `comment_moderation`, `comments_notify`, `moderation_notify`, `close_comments_for_old_posts`, `close_comments_days_old`, `show_comments_cookies_opt_in`, `show_avatars`, `avatar_default`, `users_can_register`, `blog_public`, `rss_use_excerpt`, `uploads_use_yearmonth_folders`; Werte Text oder Zahl) und `betheme` (Schlüssel der Option `betheme` → Text, Zahl oder Liste von Texten, z. B. `google-font-mode`). Übernehmen erst nach Trockenlauf und Rückfrage; Zurücksetzen auf den Stand davor. Die BeTheme-Option wird direkt geschrieben, ohne Validierungs-Hooks der Theme Options. |
| `medien` | nein | Medien: Kennung (`a-z0-9-`) → `datei` (Pfad relativ zu `medien_basis`, `webp`, `avif`, `jpg`, `jpeg`, `png`), `alt`, `titel`. Bildfelder verweisen mit `medien:<kennung>`; die Übernahme in die Mediathek ist ein geteilter Inhalt. Setzt den Standard-Upload-Ordner `/wp-content/uploads/` voraus. |
| `medien_basis` | nein | Ab 1.8.0: absoluter Ordner der Mediendateien, z. B. `__DIR__ . '/medien'` in einem Projekt-Plugin. Standard: Ordner des aktiven (Child-)Themes. Der Ordner muss existieren und unter `wp-content` liegen; Dateien dürfen ihn auch über Verknüpfungen nicht verlassen, sonst Fehler beim Medium. |
| `seo_plugin` | nein | Ab 1.8.0: `rank_math` (Standard, wie bisher) oder `yoast`. Bestimmt, in welche Felder der Import `seo` schreibt. Unbekannter Wert ist ein Fehler der Vorprüfung; gewähltes Plugin nicht aktiv oder Rank Math gewählt bei aktivem Yoast SEO ist ein Hinweis. |
| `seitenstatus` | nein | `publish` oder `draft` (Standard). Mit `publish` legt der Import Seiten veröffentlicht an und aktualisiert vom Import angelegte veröffentlichte Seiten, solange sie im BeBuilder unverändert sind; das Projekt setzt den Wert nur, solange die Website für Besucher gesperrt ist (Wartungsmodus). Startseite und 404-Seite legt der Import ab 1.3.0 automatisch fest. |

### Importdaten

```
{
  "format": 1,
  "quellen_sha256": "<SHA-256 über alle Quelldateien>",
  "specs":     { "<id>": <Komponenten-Spezifikation> },
  "seiten":    { "<page_id>": <Seiten-JSON> },
  "globale":   { "<template-id>": <Global Section>, "site": <Stammdaten für das Theme> },
  "formulare": { "<id>": { "titel", "form", "mail", "messages", "zusatz" } },
  "beitraege": { "<kennung>": <Beitrag> }                       (ab 1.9.0, optional)
}
```

Ab 1.9.0 darf `specs` leer sein (Seiten mit `aufbau`), `seiten` leer, wenn `beitraege` Einträge hat.

- **Spezifikation:** `id`, `spec_version`, `template_name`, `global_section`, `section` (u. a. `classes`, `container`), `wraps` (Breiten je Gerät, `classes`, `items`), optional `repeat`, `fields` (Typ, Pflicht, Längen, `shortcode_sicher`, `eintrag_felder` mit Typen `text`, `list`, `link`, `link_intern`). Schema: `specs/schema/komponente.schema.json`.
- **Elementtypen (`items[].type`):** `heading` (mit `kicker`), `text` (Richtext-Absätze), `list` (Format `titel_text`), `link`, `linkliste`, `faq` (details/summary), `formular` (CF7-Shortcode), `button` (Breite „Inline“), `shortcode`, `image` (Platzhalter oder lokales Bild aus `/wp-content/uploads/`; mit `optional: true` und leerem Wert kein Element).
- **Seiten-JSON:** `page_id`, `slug` (`""` = Startseite, Unterseiten mit `/`), `title`, `seo` (`title`, `description`, `keyword`, `index`), `sections[]` mit `template`, `spec_version` und `fields` oder `global: true`.
- **Nativer Aufbau (ab 1.9.0, optional statt `sections`):** `aufbau` = BeBuilder-Array genau wie BeTheme es speichert (Sektionen → Wraps → Elemente, auch verschachtelte Wraps; Mega-Menü-Templates als einzelne Sektion), Form wie im Inhalte-Export. Der Generator prüft Struktur (Liste, uids `a-z0-9` je Seite eindeutig, Elementtyp `a-z0-9_`, UTF-8) und ersetzt Werte, die genau `medien:<kennung>` lauten, durch die Adresse der übernommenen Datei mit `#<Anhang-ID>`; alle anderen Werte bleiben unverändert, ein unveränderter Aufbau wird byte-gleich gespeichert. Den SEO-Text (`mfn-page-items-seo`) erzeugt BeTheme selbst (`Mfn_Builder_Admin::rankMath`). `aufbau` und `sections` zusammen sind ein Fehler.
- **Bestand (ab 1.9.0, optional):** `wp_id` (Post-ID einer vorhandenen Seite oder eines Templates) und `stand` (Prüfsumme aus dem Inhalte-Export, Pflicht mit `wp_id`). Solche Einträge ändern das Original nie direkt, siehe „Änderungen an veröffentlichten Inhalten“. SEO-Schlüssel ab 1.9.0 zusätzlich `og_title`, `og_description`; `index` `null` = Vorgabe des SEO-Plugins; fehlende Schlüssel bleiben bei Bestandseinträgen unverändert.
- **Beitrag (ab 1.9.0, `beitraege`):** `typ` (`post`, `portfolio`), `titel`, `slug` (Pflicht ohne `wp_id`), `inhalt` (HTML; ohne Blockkommentar als Block „Individuelles HTML“ gespeichert), optional `auszug`, `begriffe` (Taxonomie → Slugs vorhandener Begriffe; unbekannte sind ein Fehler, es werden keine angelegt), `bild` (`medien:<kennung>` oder `/wp-content/uploads/…`, leer = kein Beitragsbild), `seo` (wie oben), `wp_id` und `stand`. Neue Einträge entstehen als Entwurf (Meta `_beitrag_id`); HTML-Inhalte setzen `unfiltered_html` voraus.
- **Sprache (ab 1.7.0, optional):** `sprache` (Kürzel wie in Polylang, z. B. `de`, `en`, `pt_BR`) und `uebersetzung_von` (page_id der Originalseite in einer anderen Sprache; keine Ketten). Mit aktivem Polylang setzt der Import die Sprache (`pll_set_post_language`) und verknüpft alle bereits importierten Seiten der Gruppe (`pll_save_post_translations`), egal in welcher Reihenfolge importiert wird. Ohne Polylang: Seite ohne Sprache, Hinweis. Die Vorprüfung meldet ungültige Kürzel, unbekannte oder gleichsprachige Bezüge und in Polylang nicht angelegte Sprachen als Fehler. Elternseiten werden nur in derselben Sprache gesucht. Der Pfad enthält kein Sprachpräfix (`/en/` setzt Polylang); gleicher Pfad in zwei Sprachen ergibt einen Hinweis, weil Polylang ohne gemeinsame Slugs `-2` anhängt. Global Sections, Header/Footer und Formulare bleiben sprachunabhängig (je Sprache eigene Kennung verwenden).
- **Links (ab 1.7.0):** Felder vom Typ `link` erlauben bei internen Pfaden einfache Abfrageparameter (`/kontakt/?thema=a&termin=b`, Namen und Werte nur `a-z0-9_-`), z. B. zur Vorbelegung eines Formulars; `link_intern` bleibt ohne Parameter.
- **Bildwerte:** lokale Datei `/wp-content/uploads/…`, `medien:<kennung>` (ab 1.5.0) oder `[Platzhalter]`.
- **Formular:** `zusatz` optional (ab 1.6.0): Zusatzeinstellungen von Contact Form 7, erlaubt `acceptance_as_validation` und `do_not_store` mit `on`/`off`.
- **Formular:** CF7-Markup; Platzhalter `{{honeypot}}` wird durch `[honeypot <honeypot_name>]` ersetzt. Ab 1.5.2 ist ein fehlender Tag `honeypot` ein Fehler in Vorprüfung und Import (vorher: Formular ohne Honeypot, nur Hinweis).
- **Platzhalter in Texten:** `[…]` werden als Text ausgegeben; `{ } [ ]` werden als Entitäten geschrieben (BeTheme `be_dynamic_data`, `do_shortcode`). Felder mit `shortcode_sicher` dürfen keine `[ ] " { }` enthalten.

### Durchgang (ab 2.0.0)

Oben auf Werkzeuge → Seiten-Import; alles Weitere zugeklappt unter „Erweitert“.

1. **Durchgang starten:** Ist-Analyse über alle Einträge der Daten. Hindernisse sind „live von Hand geändert“, „Entwurf von Hand geändert“ (Änderungsentwurf oder vom Import angelegter Entwurf), „Ziel fehlt“ und von Hand geänderte geteilte Inhalte; dann startet kein Durchgang, die Seite nennt die Einträge und bietet den Inhalte-Export an. Backup: erkannt über die Option `updraft_last_backup` (erfolgreich, höchstens 24 Stunden alt), sonst Pflicht-Häkchen. Eine abweichende BeTheme-Version gilt mit dem Start als bestätigt. Ein offener Durchgang wird nie ersetzt (zweiter Start: abgelehnt).
2. **Änderungen importieren:** neue oder geänderte Medien sowie neue Formulare und Global Sections (wirken erst über die Seiten, die sie einbinden), dann wie „Nur Geänderte“ ohne „Überschreiben“: bestehende und veröffentlichte Inhalte als Änderungsentwurf, neue als Entwurf. Ändern sich Slug oder Elternseite einer neuen, noch unveröffentlichten Seite in den Daten (oder wurde der Entwurf von Hand umbenannt), passt Schritt 2 die Adresse des Entwurfs an, außer die neue Adresse gehört einem veröffentlichten Eintrag eines anderen Typs oder die neue Elternseite fehlt (dann gesperrt mit Grund); veröffentlichte Seiten werden nie umbenannt. Geänderte bestehende Global Sections, Formulare und Header/Footer sowie neue Header/Footer wirken sofort auf alle Seiten und gehören nicht in den Durchgang; Schritt 2 nennt sie und wartet, bis sie unter „Erweitert“ übernommen sind. Von Hand geänderte geteilte Inhalte verhindern schon den Start (Ist-Analyse) und werden nie im Durchgang überschrieben; nach dem Abgleich (oder wenn die Handänderung bleiben soll) „Handänderung als Stand übernehmen“ – auch ohne Durchgang, setzt nur die Prüfsummen des Plugins.
3. **Vorschau prüfen und veröffentlichen:** fertige Änderungsentwürfe („Entwurf bereit“) und vom Import angelegte, unveränderte Entwürfe neuer Seiten (Elternseiten zuerst) und Beiträge, je mit Vorschau. „Ausgewählte veröffentlichen“ (ohne Rückfrage) überträgt Änderungsentwürfe wie „Änderung veröffentlichen“ und veröffentlicht neue Einträge (Beiträge mit aktuellem Datum; Start- und 404-Seite des Projekts werden erst jetzt eingestellt). Nicht veröffentlicht wird ein neuer Eintrag, dessen Adresse schon belegt ist – durch einen Eintrag desselben Typs (WordPress würde „-2“ anhängen) oder eines anderen Typs unter derselben Adresse (z. B. Beitrag neben gleichnamiger Seite); vorab mit dem belegenden Eintrag angezeigt, nicht wählbar. Ebenso nicht veröffentlicht wird eine Unterseite, deren Elternseite nicht veröffentlicht ist und nicht mit ausgewählt wurde. Gehört die Adresse einem veröffentlichten Eintrag eines anderen Typs, legt schon Schritt 2 den Entwurf nicht an, weil er den Eintrag bei /%postname%/ verdecken würde (Prüfung für Seiten und Beiträge mit /%postname%/, auch unter /index.php/; Sprachpräfixe von Mehrsprachigkeits-Plugins werden nicht berücksichtigt). Gewählte Einträge, die nicht mehr bereit sind, werden gemeldet.
4. **Abschließen:** Inhalte-Export herunterladen, Durchgang abschließen. „Durchgang rückgängig“ setzt alle im Durchgang veröffentlichten Einträge zurück, auch die unter „Erweitert“ veröffentlichten: Änderungen auf den Stand vor ihrer jeweiligen Veröffentlichung (die Sicherung wird im Durchgang mitgeführt, daher auch nach mehrfacher Veröffentlichung derselben Seite korrekt), neue Einträge wieder als Entwurf; neueste zuerst. Übersprungen wird ein Eintrag, der seit der Veröffentlichung anders geändert wurde, und eine Elternseite mit veröffentlichten Unterseiten. Hat der Durchgang eine neue Seite als Start- oder 404-Seite eingestellt, stellt Rückgängig die vorherige Einstellung wieder her; war sie es schon vorher, bleibt sie veröffentlicht. Was schon auf dem Stand davor ist (z. B. nach „Vorherigen Stand wiederherstellen“), wird als erledigt gemeldet.

Gültigkeit: Option `bsi_durchgang` (Start, letzte Aktion, Benutzer-Anzeigename, Datenstand `quellen_sha256`, BeTheme-Version, Bestätigungen, Liste der Veröffentlichungen mit Stand und Sicherung; nicht automatisch geladen, bei Deinstallation gelöscht). Ein Durchgang gilt, bis er abgeschlossen ist, solange Datenstand und BeTheme-Version gleich bleiben und höchstens zwölf Stunden seit der letzten Aktion vergangen sind. Ein ungültiger Durchgang lässt sich weiter rückgängig machen und abschließen; ein neuer Start übernimmt seine nicht zurückgenommenen Veröffentlichungen.

Schreibende Aktionen der Werkzeugseite (auch unter „Erweitert“) laufen nur in einem offenen Durchgang und übernehmen dessen Bestätigungen; Trockenläufe, Bestandsanalyse und Downloads auch ohne.

**Wenn der Start „Erst abgleichen“ meldet:** In WordPress wurde ein Eintrag der Daten von Hand geändert. Bei Seiten und Beiträgen ist der Weg der Abgleich: Inhalte-Export herunterladen, die Daten im Projekt-Repository abgleichen und eine neue Projektversion einspielen. Bei geteilten Inhalten (Formulare, Global Sections, Header/Footer) zusätzlich „Handänderung als Stand übernehmen“ (nur ohne offenen Durchgang; ändert keinen Inhalt). Bekannte Einschränkung: Danach ist die Handänderung nicht mehr geschützt – eine spätere Datenänderung an diesem Inhalt überschreibt sie unter „Erweitert“; Mail-Einstellungen von Formularen (Empfänger, Betreff) enthält der Inhalte-Export nicht, sie müssen von Hand in die Projektdaten übernommen werden. Bis zum Abgleich schreibt das Plugin nichts (auch nicht für unbeteiligte Einträge); Handänderungen in WordPress bleiben jederzeit möglich.

### Änderungen an veröffentlichten Inhalten (ab 1.9.0)

Zuständig sind Einträge mit `wp_id` sowie vom Import angelegte Seiten mit `aufbau` und Beiträge, sobald sie veröffentlicht sind (Status `publish`, `private`, `future`). Ablauf:

1. **Zustand:** Der „Stand“ eines Originals ist `md5( serialize( … ) )` über Typ, Titel, Slug, Eltern, BeBuilder-Wert (`mfn-page-items` wie gespeichert), Inhalt, Auszug, Begriffe (öffentliche Taxonomien, Slugs sortiert), Beitragsbild und die SEO-Felder (`bsi_aend_stand()`, auch im Inhalte-Export). Gleichen die gepflegten Felder den Daten, ist der Eintrag „aktuell“.
2. **Schutz:** Geschrieben wird nur, wenn der Live-Stand dem `stand` der Daten oder dem nach der letzten Veröffentlichung gemerkten Stand (Meta `_stand`) entspricht. Sonst „live von Hand geändert (gesperrt)“, auch mit „Überschreiben“: Inhalte-Export herunterladen und die Daten abgleichen.
3. **Änderungsentwurf:** Der Stapelimport legt einen Entwurf vom selben Typ an (ohne Slug, gleiche Elternseite, Seitenoptionen und SEO-Felder des Originals; ohne Template-Bedingungen) und schreibt die Daten hinein (Meta `_entwurf_von`, `_entwurf_kennung`, `_entwurf_hash`, dazu `_bsi_aenderungsentwurf`). Ein Filter auf `wp_insert_post_data` hält ihn in jedem Kontext als Entwurf. In der Vorschau trägt er ab 1.9.2 zusätzlich die Body-Klasse des Originals (`page-id-<ID>` bzw. `postid-<ID>`) und `bsi-aenderungsentwurf`, damit Zusatz-CSS mit Seiten-ID auch in der Vorschau greift. Von Hand geänderte Entwürfe ersetzt nur „Überschreiben“. Originale im Status Entwurf oder ausstehend werden direkt aktualisiert (Stand davor gesichert).
4. **Änderung veröffentlichen** (im Durchgang Schritt 3; unter „Erweitert“ Knopf je Eintrag oder Auswahl mit Rückfrage; Sperre, Protokoll): nur bei „Entwurf bereit“; sichert den Zustand des Originals in `_bestand_vorher`, schreibt Titel, Inhalt, Auszug, Begriffe, Bild, BeBuilder-Aufbau (Speicherweg wie beim Import, lokale Styles neu) und SEO-Felder, liest zurück, merkt den neuen Stand und löscht den Entwurf. Status, Slug, Datum und Template-Bedingungen des Originals bleiben.
5. **Vorherigen Stand wiederherstellen:** schreibt `_bestand_vorher` zurück und sichert den aktuellen Stand (erneut ausgeführt stellt es den neueren her).

### Inhalte-Export (ab 1.9.0, Erweiterung des Aufbau-Exports)

Je Eintrag zusätzlich `stand`, `slug`, `eltern`, `datum`, `inhalt`, `auszug`, `begriffe`, `bild` (Pfad), `seo` (Datenform), `titel_roh`, ab 1.9.1 `kennung` (Kennung des Imports, sonst leer) und `entwurf_von` (Original-ID bei Änderungsentwürfen, sonst 0); exportiert werden Seiten, Beiträge, Portfolio-Einträge und Templates, auch ohne BeBuilder (`aufbau` dann `null`). Der Gesamtexport (`alle=1`) enthält dazu `medien` (Mediathek: ID, Pfad, Alt-Text, Typ, Titel, Maße), `menues` (Einträge mit Titel, Adresse, Eltern, Reihenfolge), `formulare` (Contact Form 7, nur Formular-Markup), `begriffe` (alle Begriffe der Beitrags- und Portfolio-Taxonomien) und `zusatz_css`. Schreibt nichts.

### Was das Plugin schreibt

- Seiten: Post-Typ `page`, Status Entwurf; `mfn-page-items`, `mfn-builder-preview`, `mfn-page-items-seo`, `Mfn_Helper::preparePostUpdate`; BeTheme-Seitenoptionen (Header/Footer-Template, Titel aus, Padding aus); SEO je `seo_plugin`: Rank Math (`rank_math_title`, `_description`, `_focus_keyword`, `_robots`) oder ab 1.8.0 Yoast SEO (`_yoast_wpseo_title`, `_metadesc`, `_focuskw`, `_meta-robots-noindex` mit `1` = noindex, `2` = index).
- Global Sections und Header/Footer: Post-Typ `template` (veröffentlicht), `mfn_template_type` `section`/`header`/`footer`.
- Formulare: Contact Form 7 über `wpcf7_save_contact_form()`.
- Medien (ab 1.5.0): Mediathek über `media_handle_sideload()`, Alt-Text `_wp_attachment_image_alt`, Meta `_medien_id`, `_medien_hash` (mit Präfix).
- Meta (Präfix aus `meta_praefix`): `_page_id`, `_global_id`, `_layout_id`, `_formular_id`, `_import`, `_import_hash`, `_import_items_hash`, `_import_form_hash`, `_import_formular_hash` (ab 1.2.0: Formular, Mail, Mail 2, Meldungen, Zusatzeinstellungen), `_import_vorher`; ab 1.9.0 `_beitrag_id`, `_stand`, `_bestand_vorher`, `_entwurf_von`, `_entwurf_kennung`, `_entwurf_hash` und ohne Präfix `_bsi_aenderungsentwurf`.
- Beiträge und Portfolio-Einträge (ab 1.9.0): Titel, Slug (nur neue), Inhalt, Auszug, Begriffe (`wp_set_object_terms` mit IDs vorhandener Begriffe), Beitragsbild, SEO-Felder.
- Optionen: `bsi_protokoll` (letzte 20 Läufe, nicht automatisch geladen), ab 2.0.0 `bsi_durchgang` (offener Durchgang, nicht automatisch geladen), `bsi_import.lock` (Sperre während eines Laufs, WordPress-eigene `WP_Upgrader`-Sperre, verfällt nach 10 Minuten); auf Knopfdruck `show_on_front`/`page_on_front` und in `betheme` die Schlüssel `error404-page`, `error404-header`, `error404-footer`; ab 1.4.0 auf Knopfdruck die unter `einstellungen` konfigurierten Optionen und `bsi_einstellungen_vorher` (Sicherung für Zurücksetzen, nicht automatisch geladen).

### Regeln

- Nur Administratoren (`manage_options`), Nonce; Backup-Bestätigung vor dem ersten Import, ab 2.0.0 beim Start jedes Durchgangs (oder erkannte UpdraftPlus-Sicherung der letzten 24 Stunden).
- Nur Entwürfe werden geändert; veröffentlichte Seiten mit `sections` sind gesperrt, auch mit „Überschreiben“. Ausnahme: Mit `seitenstatus` `publish` aktualisiert der Import vom Import angelegte veröffentlichte Seiten, solange sie im BeBuilder unverändert sind (siehe Tabelle oben). Ab 1.9.0 erhalten bestehende (`wp_id`) und veröffentlichte Inhalte mit `aufbau` bzw. Beiträge einen Änderungsentwurf; live geht eine Änderung nur mit „Änderung veröffentlichen“.
- Erst prüfen, dann schreiben (Trockenlauf je Seite, Generatorfehler, Elternseite, BeBuilder-Änderung, Contact Form 7 aktiv, Formular- und Global-Section-Daten vorhanden).
- Geteilte Inhalte (wirken auf alle Seiten) nur mit ausdrücklicher Option oder eigenem Knopf (mit Rückfrage). Von Hand geänderte geteilte Inhalte (BeBuilder bzw. Contact Form 7) ersetzt der Stapelimport nur mit „Überschreiben“; der Sammelknopf ersetzt sie nie, nur der Einzelknopf „Überschreiben“. Für Formulare gibt es kein Zurücksetzen.
- Schreibende Aktionen laufen nie parallel (Sperre; ein Doppelklick wartet auf den ersten Lauf).
- Lädt nur in der Verwaltung (`is_admin()`, nicht bei `admin-ajax.php`).
- BeTheme-Version: getestet 29.0.8 (`BSI_BETHEME_GETESTET`); andere Versionen nur mit Bestätigung (ab 2.0.0 einmal je Durchgang), danach Regressionslauf.

## Projekt ohne Child-Theme (ab 1.8.0)

Soll das aktive Theme unverändert bleiben, meldet ein kleines Projekt-Plugin das Projekt an: Es registriert den Filter `bsi_projekt` (Plugins laden vor dem Theme, der Filter steht also rechtzeitig bereit), liefert die Importdaten und setzt `medien_basis` auf seinen eigenen Medienordner. Für Websites im Betrieb ohne Wartungsmodus:

- `seitenstatus` weglassen (Standard `draft`): Der Import legt nur Entwürfe an und ändert keine veröffentlichten Seiten.
- Geteilte Inhalte, die auf alle Seiten wirken, nur bewusst konfigurieren: ohne `layout` legt der Import keine Header-/Footer-Templates an, ohne `einstellungen`, `startseite` und `seite_404` ändert er keine Optionen.
- Gestaltung der neuen Seiten über Klassen, die das Theme oder das Zusatz-CSS der Website bereits kennen, oder über ein Stylesheet des Projekt-Plugins mit eigenem Präfix.

## Aufbau-Export (ab 1.8.0, nur lesend)

Unter Werkzeuge → Seiten-Import, Abschnitt Bestandsanalyse: je Seite mit BeBuilder ein Link „JSON“ und ein Knopf für alle Seiten, Beiträge und Templates mit BeBuilder (`admin-post.php?action=bsi_aufbau&id=<ID>` bzw. `&alle=1`, Nonce `bsi_aufbau`, `manage_options`). Inhalt je Eintrag: `id`, `typ` (`page`, `post`, `template`), `template_typ`, `titel`, `pfad`, `status`, `geaendert`, `seitenoptionen` (Meta-Schlüssel `mfn…` mit einfachen Werten bis 500 Zeichen, ohne Aufbaudaten), `uebersicht` (je Sektion `uid`, `classes`, `global_section`, Wraps mit Größe und Elementtypen) und `aufbau` (vollständiges BeBuilder-Array, serialisiert oder „encode“ dekodiert wie beim Import). Dazu `betheme` und `speicherart`. Grundlage, um Komponenten-Spezifikationen aus einer bestehenden Website abzuleiten. Schreibt nichts, keine externen Anfragen; Papierkorb und andere Post-Typen ausgeschlossen.

## Versionen

| Plugin | Datenformat | Skill | Änderung |
| --- | --- | --- | --- |
| 1.0.0 | 1 | 1.6.x | aus einem Projekt-Child-Theme herausgelöst, Stapelimport, Trockenlauf, Übersicht |
| 1.1.0 | 1 | ab 1.7.0 | Datenformat-Prüfung, Schnittstelle dokumentiert, Quelle im Skill |
| 1.2.0 | 1 | ab 1.8.0 | Audit: Sperre gegen Doppelklick, Schutz von Hand geänderter Formulare und geteilter Inhalte, vollständige Vorprüfung, Elternregel vereinheitlicht, `Update URI`, Deinstallation, Barrierefreiheit und Mobilansicht der Oberfläche |
| 1.2.1 | 1 | ab 1.8.0 | SEO-Text ohne weiche Trennzeichen (Keyword-Erkennung) |
| 1.3.0 | 1 | ab 1.9.0 | Schlüssel `seitenstatus` (veröffentlicht importieren im Wartungsmodus); Startseite und 404-Seite automatisch festlegen, auch bei unveränderten Seiten |
| 1.3.1 | 1 | ab 1.9.0 | Oberfläche: Hauptknopf „Alles importieren und übernehmen …“ oben (alle Seiten, geteilte Inhalte, Überschreiben; Trockenlauf zuerst) |
| 1.3.2 | 1 | ab 1.10.0 | eigenes Repository mit CI und Releases (Quelle für alle Projekte), Plugin URI; Code funktional unverändert gegenüber 1.3.1 |
| 1.3.3 | 1 | ab 1.10.0 | Kommentare und Meldungen ohne Verweise auf interne Projektdokumente; funktional unverändert |
| 1.3.4 | 1 | ab 1.10.0 | optionales Bild ohne Wert erzeugt kein Element statt Platzhalter „[Bild folgt]“ |
| 1.4.0 | 1 | ab 1.10.0 | Projektschlüssel `einstellungen`: WordPress- und BeTheme-Grundeinstellungen mit Trockenlauf, Übernehmen und Zurücksetzen |
| 1.5.0 | 1 | ab 1.10.0 | Projektschlüssel `medien`: Bilder aus dem Child-Theme in die Mediathek, Bildwerte `medien:<kennung>` |
| 1.5.1 | 1 | ab 1.10.0 | getestete BeTheme-Version 29.0.8 (Belege im Theme-Code zeilengleich, Laufzeit- und Darstellungstest); funktional unverändert |
| 1.5.2 | 1 | ab 1.10.0 | fehlender Honeypot-Tag bei Platzhalter `{{honeypot}}` ist ein Fehler (Vorprüfung und Import); README zum Seitenstatus korrigiert |
| 1.5.3 | 1 | ab 1.13.0 | interne Links folgen der Permalink-Einstellung (Schrägstrich am Ende), keine Weiterleitung je Link |
| 1.6.0 | 1 | ab 1.13.0 | Bestandsanalyse (nur lesend, JSON-Download); Formular-Schlüssel `zusatz` für Zusatzeinstellungen von Contact Form 7 |
| 1.7.0 | 1 | ab 1.13.0 | Seiten-Schlüssel `sprache` und `uebersetzung_von` (Polylang: Sprache setzen, Übersetzungen verknüpfen, Elternseite je Sprache); Links mit einfachen Abfrageparametern |
| 1.8.0 | 1 | ab 1.13.0 | Anmeldung auch aus einem Projekt-Plugin (Theme bleibt unverändert); Schlüssel `medien_basis` und `seo_plugin` (Yoast SEO); Aufbau-Export (nur lesend) |
| 1.9.0 | 1 | ab 1.15.0 | Laufende Websites: nativer Aufbau (`aufbau`), Bestand (`wp_id`, `stand`), Beiträge und Portfolio (`beitraege`), Änderungsentwurf mit „Änderung veröffentlichen“ und „Vorherigen Stand wiederherstellen“, Inhalte-Export mit Stand, Mediathek, Menüs, Formularen, Begriffen, Zusatz-CSS |
| 1.9.1 | 1 | ab 1.15.0 | Inhalte-Export mit `kennung` und `entwurf_von` (Abgleich ordnet Importe zu, überspringt Änderungsentwürfe); BeTheme-Bestätigung neben „Änderung veröffentlichen“; Generalprobe mit echtem WordPress und BeTheme |
| 1.9.2 | 1 | ab 1.15.0 | Vorschau eines Änderungsentwurfs mit Body-Klasse des Originals (`page-id-<ID>`), damit ID-bezogenes Zusatz-CSS greift |
| 2.0.0 | 1 | ab 1.15.0 | Durchgang: normaler Ablauf oben in vier Schritten (Start mit Ist-Analyse, Import inkl. Medien, Veröffentlichen inkl. neuer Einträge mit Prüfung von Adresse und Elternseite, Abschluss mit Export und Rückgängig); schreibende Aktionen nur im Durchgang; BeTheme-Bestätigung einmal je Durchgang |
