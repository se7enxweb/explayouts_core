# Der Layout-Spec-Dienst

`expLayoutsCoreSpecService` liest, was die Layouts einer Installation enthalten können, prüft Layout-Specs
([SPEC.ger-DE.md](SPEC.ger-DE.md)) und ändert über sie die **Entwürfe** von Layouts. Es ist der eine Dienst hinter
jedem Zugang:

| Zugang | Wo | Braucht |
|---|---|---|
| Konsole | `./console exp:layouts:*` | nichts weiter |
| Eigener PHP-Code | `new expLayoutsCoreSpecService()` | nichts weiter |
| tron (MCP-Agenten) | die `layouts_*`-Werkzeuge des tron-Programms von explayouts_core | die Erweiterung tron (optional) |
| expai (der Assistent im Editor) | das Prompt-Feld im Layout-Editor | die Erweiterung expai und einen Anbieter (optional) |

Konsole und eigener Code brauchen keinen KI-Anbieter und keine weitere Erweiterung. tron und expai sind dünne,
optionale Schichten über demselben Dienst; abgeschaltet ändert sich sonst nichts.

## Zusagen

- **Nur Entwürfe.** Jede Änderung wird in den Entwurf eines Layouts geschrieben (aus dem veröffentlichten Layout
  erstellt, wenn es keinen gibt). Eine veröffentlichte Zeile wird nie geschrieben; ein veröffentlichtes geteiltes
  Layout und jede Seite, die ein Layout zeigt, bleiben, wie sie sind. Veröffentlichen ist ein eigener, ausdrücklicher
  Schritt: eine Person im Layout-Editor oder `publish()` (`exp:layouts:publish`, tron: `layouts_publish`) mit
  derselben Richtlinie, die der Editor verlangt, und nur über die Kanäle aus `[SpecSettings] PublishChannels[]`.
- **Erst sehen, dann schreiben.** Jeder Probelauf antwortet mit einem `diff` (`expLayoutsCoreSpecDiff`): Layoutfelder,
  Zonen und Block für Block, was hinzukäme, entfiele oder sich änderte; eine geschriebene Änderung antwortet ebenso.
  Ein Probelauf von `publish()` zeigt, was live ginge, die Auswirkungen und den Fingerabdruck des Entwurfs, an den
  `base_fingerprint` die Veröffentlichung bindet: live geht nur der geprüfte Entwurf.
- **Richtlinien.** Lesen braucht `explayouts_ui_api/read`, Ändern `explayouts_ui_api/edit` - dieselben Funktionen,
  die die JSON-API des Layout-Editors prüft -, für den Benutzer, als der der Dienst läuft (standardmäßig der aktuelle).
  Ablehnungen werden protokolliert (`data.explayouts_core.spec.denied`).
- **Alles oder nichts.** Eine Änderung läuft in einer Transaktion; ein Fehler an beliebiger Stelle macht alles
  rückgängig (`write_failed`).
- **Verlauf, Rückgängig, Wiederholen.** Jede Änderung speichert den vorherigen Entwurf in `explayouts_spec_history`.
  `undo()` und `redo()` gehen den Verlauf entlang; `revert()` macht einen Eintrag rückgängig. Ein Rückgängigmachen wird
  abgelehnt (`conflict`), solange der Entwurf etwas enthält, das die Änderung nicht hinterlassen hat (eine
  Bearbeitung im Editor seither), außer mit `force`.
- **Immer nur ein Schreiber.** Eine Änderung belegt die nächste Revision des Layouts unter einem eindeutigen
  Schlüssel, bevor sie irgendetwas schreibt. Von zwei gleichzeitigen Änderungen eines Layouts wird eine geschrieben;
  die andere endet mit `conflict` und ändert nichts. In der Transaktion wird der Entwurf erneut gelesen; eine
  Bearbeitung im Editor zwischen Lesen und Schreiben ist ebenfalls ein `conflict`. Mit `base_fingerprint` (aus
  `getLayout()`) wird eine Änderung abgelehnt, wenn sich das Layout seit dem Lesen geändert hat.
- **Idempotent.** Eine Änderung, die den Entwurf unverändert ließe, schreibt nichts (`unchanged`). Dieselbe Änderung
  mit demselben `idempotency_key` erneut gesendet liefert die erste Antwort (`replayed`); derselbe Schlüssel mit einer
  anderen Änderung wird abgelehnt (`idempotency_key_reused`).
- **Geprüfte Eingaben.** Jede Spec durchläuft `expLayoutsCoreSpecValidator` (Blocktypen, Ansichtstypen, Parameter und
  ihre Werte, reiner Text ohne Markup, Links, kein rohes HTML, bereinigter Rich Text, nur lesbare Inhalte als
  Verweise, Grenzen). Eine Spec mit einem Fehler ändert nichts.
- **Regeln wirken sofort.** Regeln haben keinen Entwurf: eine Regel ändert die Website sofort. Über den Dienst
  angelegte Regeln sind deaktiviert; eine Regel zu aktivieren oder eine aktive Regel zu ändern oder zurückzusetzen
  braucht die Option `allow_live`, die nur die Konsole anbietet (`--live`). tron und expai setzen sie nie.
- **Admin-Layouts bleiben unberührt.** Nur Layouts der Gruppen in `[SpecSettings] AllowedGroups[]` (standardmäßig site
  und mail) werden über Specs gelesen oder geändert.
- **Protokolliert.** Jede Änderung, auch eine fehlgeschlagene oder ein Konflikt, ist ein Audit-Ereignis
  `data.explayouts_core.spec.change` mit Vorgang, Kanal (cli, tron, expai, api), Revision und Fingerabdruck; die
  Verlaufszeile nennt Benutzer und Kanal ebenfalls.

## Installation

Die Verlaufstabelle legt der Upgrade-Schritt `expLayoutsCoreUpgradeStepSpecHistoryTable` an:

```bash
./console exp:upgrade --apply
```

auf MySQL/MariaDB, PostgreSQL, SQLite, Oracle und MongoDB (die Definition steht in `share/db_schema.dba`). Bis sie
existiert, funktioniert Lesen, und Änderungen antworten mit `not_installed`.

## Konsole

Mit `--login` angemeldet gelten die Richtlinien des Benutzers; ohne Anmeldung wird dem Shell-Konto vertraut, wie bei
jedem Konsolenbefehl. Jeder Befehl kennt `--json`. Rückgabewerte: 0 erledigt, 1 abgelehnt oder fehlgeschlagen,
3 Konflikt (neu lesen und erneut versuchen).

| Befehl | Was er tut |
|---|---|
| `exp:layouts:types` | Layouttypen, ihre Zonen, veröffentlichte geteilte Layouts |
| `exp:layouts:blocks [<Typ> ...] [--group=site] [--queries]` | Blocktypen mit JSON Schema (`--json`); Abfragetypen |
| `exp:layouts:schema` | das JSON Schema des Spec-Dokuments |
| `exp:layouts:get [<Layout>] [--version=current\|draft\|published] [--spec]` | ein Layout als Spec mit Fingerabdruck, Revision und Regeln; ohne Layout die Liste |
| `exp:layouts:validate <spec.json\|-> [--layout=<Layout>]` | prüft eine Spec, ändert nichts |
| `exp:layouts:apply <Layout> <spec.json\|-> [--dry-run] [--base=<Fingerabdruck>] [--key=<Schlüssel>]` | wendet eine Spec auf den Entwurf an |
| `exp:layouts:apply --create <spec.json\|->` | legt ein Layout als Entwurf an |
| `exp:layouts:draft <Layout>` | erstellt den Entwurf eines veröffentlichten Layouts |
| `exp:layouts:publish <Layout> [--dry-run] [--base=<Fingerabdruck>] [--key=<Schlüssel>]` | veröffentlicht den Entwurf (ein Probelauf zeigt vorher, was live geht) |
| `exp:layouts:block add\|update\|collection <Layout> <Pfad> <json\|->` | ein Block (Pfade siehe SPEC.ger-DE.md) |
| `exp:layouts:block move <Layout> <von> <nach>`, `exp:layouts:block remove <Layout> <Pfad>` | |
| `exp:layouts:rule list <Layout>`, `exp:layouts:rule set <Layout> <rule.json\|-> [--live]` | Regeln |
| `exp:layouts:history <Layout>` | der Verlauf, neueste zuerst |
| `exp:layouts:revert <Layout> undo\|redo\|<Verlaufs-ID> [--force] [--live]` | Rückgängig, Wiederholen, Zurücksetzen |

Ein Durchlauf von Hand:

```bash
./console exp:layouts:get spring --spec > spring.json     # das Layout als Spec
$EDITOR spring.json                                        # ändern
./console exp:layouts:apply spring spring.json --dry-run   # prüfen
./console exp:layouts:apply spring spring.json             # den Entwurf schreiben
./console exp:layouts:revert spring undo                   # doch nicht
```

## PHP

```php
$service = new expLayoutsCoreSpecService( array( 'channel' => 'myext' ) );   // als aktueller Benutzer
$layout = $service->getLayout( 'spring' );
$result = $service->applySpec( 'spring', $spec, array( 'base_fingerprint' => $layout['fingerprint'] ) );
if ( !$result['ok'] )
    echo $result['error']['code'], ': ', $result['error']['message'];
```

`putSpec( $spec )` wendet eine Spec auf das Layout an, das sie nennt (`layout.identifier`), oder legt es an.
Eine Veröffentlichung ist eine Grenze im Verlauf: nichts davor wird rückgängig gemacht (`nothing_to_undo`).

Die vollständige Liste der Methoden, Optionen, Rückgabewerte und Fehlercodes steht in
[SPEC_SERVICE.md](SPEC_SERVICE.md#php); die Namen sind in beiden Sprachen dieselben.

## Einstellungen

`explayouts.ini`, `[SpecSettings]`: `AllowedGroups[]` (site, mail), `RawHtmlParameters[]` (html/content),
`AllowRawHtml` (disabled), `RichTextParameters[]` (rich_text/content), `UrlParameterNames[]`, `MaxSpecBytes`
(1048576), `MaxBlocksPerApply` (200), `MaxDepth` (4), `MaxParameterBytes` (65536), `MaxCollectionItems` (100),
`HistoryLimit` (200), `PublishChannels[]` (cli, tron, api; leer: nur der Editor veröffentlicht). Bedeutung siehe [SPEC_SERVICE.md](SPEC_SERVICE.md#settings).

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Lizenziert unter der GNU General Public
License v2.0 (oder einer späteren Version).
