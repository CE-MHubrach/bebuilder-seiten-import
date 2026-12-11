# BeBuilder Seiten-Import

WordPress-Plugin für BeTheme (BeBuilder): erzeugt Seiten aus Komponenten-Spezifikationen und Seiten-JSON eines Projekts und importiert sie (Werkzeuge → Seiten-Import). Es ist die WordPress-Hälfte des Website-Produktionssystems; die Claude-Hälfte ist der Skill „website-produktionssystem“ (ab 1.10.0).

- **Schnittstelle, Installation, Datenformat:** [`bebuilder-seiten-import/README.md`](bebuilder-seiten-import/README.md)
- **Änderungen:** [`CHANGELOG.md`](CHANGELOG.md)
- **Download:** [Releases](https://github.com/CE-MHubrach/bebuilder-seiten-import/releases) mit `bebuilder-seiten-import_<version>.zip` und `SHA256SUMS.txt`

## Einbindung in ein Projekt

1. Version und SHA-256 des ZIPs im Projekt-Repository pinnen (Vorlage im Skill: `plugin.lock`, `tools/hole_plugin.sh`).
2. Die Prüfwerkzeuge und die CI des Projekts laden das ZIP zur gepinnten Version, prüfen die Prüfsumme und testen gegen genau diesen Stand.
3. In WordPress dasselbe ZIP hochladen (Plugins → Installieren → Plugin hochladen).
4. Ein Update ist ein PR im Projekt, der `plugin.lock` ändert.

Projektwerte gehören nicht in dieses Repository: Das Child-Theme oder ein Projekt-Plugin (ab 1.8.0, Theme bleibt unverändert) meldet sie über den Filter `bsi_projekt` an.

Ab 1.9.0 auch für laufende Websites: Inhalte-Export aus WordPress → Daten im Projekt-Repository (nativer Aufbau, Beiträge) → Import als Änderungsentwurf → „Änderung veröffentlichen“. Ablauf und Schnittstelle in [`bebuilder-seiten-import/README.md`](bebuilder-seiten-import/README.md).

## Aufbau

| Pfad | Inhalt |
| --- | --- |
| `bebuilder-seiten-import/` | das Plugin (Inhalt des Release-ZIPs) |
| `.github/workflows/pruefen.yml` | CI: PHP-Syntax (8.1 und 8.3), PHPCS mit WordPress Coding Standards, Versionsabgleich, CHANGELOG, Gitleaks |
| `.github/workflows/release.yml` | Release nach grüner CI auf `main`, wenn `BSI_VERSION` neu ist: Tag `v<version>`, ZIP, `SHA256SUMS.txt` |

## Lizenz

GPL-2.0-or-later, siehe [`LICENSE`](LICENSE).
