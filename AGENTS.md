# Arbeitsanweisungen für KI-Agents

Projektunabhängiges WordPress-Plugin „BeBuilder Seiten-Import“ (Präfix `bsi_`, Textdomain `bebuilder-seiten-import`). Öffentliches Repository: keine Projektnamen, Kundendaten, Zugangsdaten oder internen Dokumentnamen in Code, Kommentaren, Commits oder PRs.

- Nur Feature-Branches und Pull Requests mit Prüfprotokoll; nie auf `main` committen, kein Force-Push. Merge erst nach Freigabe des konkreten PRs durch die Projektleitung und bei grüner CI; Freigabe als PR-Kommentar festhalten.
- Jede Änderung am Plugin erhöht `BSI_VERSION` und `Version:` im Kopf gleichzeitig, ergänzt `CHANGELOG.md` (`## <version> – <Datum>`) und die Versionstabelle in `bebuilder-seiten-import/README.md`. Das Release entsteht beim Merge automatisch; keine Tags von Hand.
- Die Schnittstelle in `bebuilder-seiten-import/README.md` (Projektkonfiguration `bsi_projekt`, Datenformat, Elementtypen) ändert sich nur gemeinsam mit dem Skill „website-produktionssystem“. Inkompatibel → `BSI_DATENFORMAT` erhöhen und im Skill `format` in `tools/baue_importdaten.py` mitziehen.
- WordPress Coding Standards, Ausgaben escapen, Eingaben sanitizen, Capability und Nonce; keine Ausgabe und keine externen Anfragen im Frontend.
- Integrationstests laufen im Projekt (Muster `tools/test_import.php` der Child-Theme-Vorlage im Skill) gegen das gepinnte Release; eine Plugin-Änderung vor dem Merge im Projekt gegen den Branch testen.
- Statusbegriffe: implementiert, getestet, verifiziert, fehlgeschlagen, nicht überprüfbar; Agents vergeben höchstens „getestet“.
