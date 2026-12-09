# Die Site-Spec: eine ganze Website aus einer Datei

Eine Site-Spec ist ein JSON-Dokument, das eine Website beschreibt: einen **Inhaltsbaum** aus vorhandenen
Inhaltsklassen, die **Layouts** der Website (jedes eine [Layout-Spec](SPEC.ger-DE.md)), die **Regeln**, die sie auf
Seiten zeigen, und einige **Website-Einstellungen**. `./console exp:layouts:spec` prüft sie, zeigt, was sie ändern
würde, wendet sie an und macht aus einer bestehenden Website wieder eine.

Sie können eine Site-Spec von Hand schreiben, mit einem Skript erzeugen, aus einer anderen Website exportieren oder
von einem Assistenten schreiben lassen. Exponential prüft und wendet jede Spec gleich an, wer auch immer sie
geschrieben hat. Kein Teil davon braucht einen KI-Anbieter.

- Formatname: `exponential-site-spec`, Version `1`.
- JSON Schema: [`share/spec/site-spec-1.schema.json`](../share/spec/site-spec-1.schema.json).
- Beispiel: [`share/spec/site-examples/community-garden.json`](../share/spec/site-examples/community-garden.json).
- Dienst: `expLayoutsCoreSiteSpecService` (siehe [Für Entwickler](#für-entwickler)).

## In fünf Befehlen

```bash
./console exp:layouts:spec validate garten.json            # prüfen, nichts ändern
./console exp:layouts:spec plan garten.json --publish      # was ein Lauf mit --publish täte, nichts ändern
./console exp:layouts:spec apply garten.json               # zuerst Entwürfe
./console exp:layouts:spec apply garten.json --publish     # Inhalte und Layouts veröffentlichen, Regeln einschalten
./console exp:layouts:spec export site --site=garten > garten.json
```

Jeder Befehl nimmt `--json` für eine Antwort, die ein Skript lesen kann. Exit-Codes: `0` erledigt (auch wenn
Schritte auf `--publish` warten), `1` abgelehnt oder fehlgeschlagen, `2` falscher Aufruf.

## Eine erste Website

```json
{
    "format": "exponential-site-spec",
    "version": 1,
    "site": { "identifier": "garten", "name": "Gemeinschaftsgarten" },
    "content": {
        "parent": 2,
        "items": [
            { "id": "garten", "class": "folder", "fields": { "name": "Gemeinschaftsgarten" }, "children": [
                { "id": "neues", "class": "folder", "fields": { "name": "Neues" } }
            ] }
        ]
    },
    "layouts": [
        {
            "layout": { "identifier": "garten_start", "name": "Garten: Start", "type": "layout_1" },
            "zones": { "main": { "blocks": [
                { "type": "title", "parameters": { "title": "Willkommen" } },
                { "type": "list", "collection": { "type": "dynamic", "limit": 6,
                  "query": { "type": "exponential_content_search", "parameters": { "parent_location_id": "@neues" } } } }
            ] } }
        }
    ],
    "rules": [
        { "layout": "garten_start", "targets": [ { "type": "node", "value": "@garten" } ], "priority": 10 }
    ]
}
```

`"@neues"` ist der Knoten des Eintrags `neues`: Inhaltseinträge nennen einander mit `@<Eintrags-ID>`, wo immer ein
Knoten oder ein Objekt erwartet wird.

## Das Dokument

| Schlüssel | Pflicht | Bedeutung |
|---|---|---|
| `format` | ja | immer `"exponential-site-spec"` |
| `version` | ja | immer `1` (eine Zahl). Eine spätere Version wird abgelehnt, nie erraten. |
| `site` | ja | `identifier` (1-40 Kleinbuchstaben, Ziffern, `_`, `-`) und `name` |
| `content` | nein | `parent` und `items` |
| `layouts` | nein | eine Liste von Layout-Specs |
| `rules` | nein | eine Liste von Regeln |
| `settings` | nein | Website-Einstellungen |

### content

| Schlüssel | Bedeutung |
|---|---|
| `parent` | wohin die obersten Einträge kommen: eine Knoten-ID (Standard `2`, die Spitze des Inhaltsbaums) oder `{ "remote_id": "..." }` veröffentlichter Inhalte |
| `items` | die obersten Einträge |

Ein Eintrag:

| Schlüssel | Bedeutung |
|---|---|
| `id` | Pflicht; 1-50 Buchstaben, Ziffern, `_` oder `-`; eindeutig in der Spec; andere nennen ihn `@<id>` |
| `class` | Pflicht; eine vorhandene Inhaltsklasse. `user` und `user_group` werden abgelehnt (`[SiteSpecSettings] DeniedClasses[]`): Konten entstehen über die Benutzerverwaltung. |
| `remote_id` | die Remote-ID des Inhalts. Standard: `site-spec-<Website-Kennung>-<id>`. Daran findet der nächste Lauf den Inhalt wieder. |
| `fields` | Feldkennung => Wert (siehe unten). Jedes Pflichtfeld der Klasse muss angegeben sein. |
| `children` | Einträge darunter; nur bei Containerklassen |

Feldwerte nach Datentyp:

| Datentyp | Schreibweise | Beispiel |
|---|---|---|
| ezstring | eine Zeile reiner Text | `"Gemeinschaftsgarten"` |
| eztext | reiner Text, Zeilenumbrüche erlaubt | `"Zeile eins\nZeile zwei"` |
| ezxmltext | HTML, über eine Positivliste bereinigt (siehe unten) | `"<p>Vierzig <strong>Beete</strong>.</p>"` |
| ezinteger, ezfloat | eine Zahl | `4`, `2.5` |
| ezboolean | `true` / `false` | `true` |
| ezemail | eine Adresse | `"beete@example.org"` |
| ezurl | eine Adresse, `{ "url", "text" }` oder `"<Adresse>\|<Text>"` | `{ "url": "https://example.org", "text": "Beispiel" }` |
| ezkeyword | eine Liste oder Text mit Kommas | `[ "Frühling", "Workshops" ]` |
| ezdate | `JJJJ-MM-TT` oder Unix-Zeit | `"2026-04-01"` |
| ezdatetime | `JJJJ-MM-TTTHH:MM[:SS][+HH:MM]` oder Unix-Zeit | `"2026-04-01T10:00:00+02:00"` |
| ezselection | ein Optionsname oder eine Liste davon bei Mehrfachauswahl | `"Rot"` |

Felder anderer Datentypen (Bilder, Beziehungen, Dateien, ...) setzt eine Site-Spec nicht; ein Wert dafür ist ein
Fehler, und `export` lässt sie mit einer Warnung weg. Bilder und Beziehungen fügen Sie nach dem Aufbau in der
Administrationsoberfläche hinzu.

Rich Text (ezxmltext) behält: Absätze und Zeilenumbrüche, Überschriften `h2`-`h6` (als verschachtelte Abschnitte
gespeichert), `strong`, `em`, `u`, Links (`https:`, `http:`, `mailto:`, `tel:`, Pfade und Anker), Listen, Tabellen,
Zitate und `pre`. Skripte, Styles, Frames, Formulare, Event-Handler und unsichere Links werden mit der Warnung
`rich_text_cleaned` entfernt; andere Elemente behalten ihren Text (`rich_text_simplified`).

### layouts

Jeder Eintrag ist eine [Layout-Spec](SPEC.ger-DE.md). `format` und `version` dürfen fehlen; `layout.identifier` ist
Pflicht, `layout.type` für ein Layout, das es noch nicht gibt. Ein Blockparameter, der einen Knoten nimmt, ein
Element einer Sammlung und ein Abfrageparameter wie `parent_location_id` dürfen einen Inhaltseintrag nennen:
`"@neues"`.

Ein gemeinsam genutztes Layout der Spec (`"shared": true`) dürfen die anderen Layouts der Spec verknüpfen; es wird
zuerst angewendet.

### rules

| Schlüssel | Bedeutung |
|---|---|
| `layout` | ein Layout der Spec oder der Website |
| `targets` | welche Seiten: `{ "type": "node", "value": "@garten" }`, `subtree`, `path_prefix`, ... (`exp:layouts:types` nennt die Typen). Bei `node` und `subtree` ist der Wert eine Knoten-ID oder `@<Eintrags-ID>`. |
| `conditions` | optional, z. B. `{ "type": "siteaccess", "value": "site" }` |
| `priority` | optional, eine ganze Zahl; die höhere gewinnt |
| `enabled` | Standard `true` (siehe „Zuerst Entwürfe“) |

Eine Regel ist beim nächsten Lauf dieselbe Regel, wenn sie dasselbe Layout und dieselben Ziele hat.

### settings

Werden in `settings/siteaccess/<Siteaccess>/site.ini.append.php` des mit `--siteaccess` genannten Siteaccess
geschrieben, nur von einem Lauf mit `--publish`. Eine Spec setzt nur diese, jeweils als eine Zeile reiner Text:

| Schlüssel | site.ini |
|---|---|
| `site_name` | `[SiteSettings] SiteName` |
| `meta_description`, `meta_keywords`, `meta_author`, `meta_copyright` | `[SiteSettings] MetaDataArray[...]` |

## Wie eine Spec angewendet wird

1. **Zuerst geprüft.** Die ganze Spec wird gegen die Installation geprüft: Klassen und Felder, jeder Wert,
   Verweise, die Layouts (über den Prüfer der Layout-Spec), Regeln und Einstellungen. Eine Spec mit einem Fehler
   ändert nichts, und jeder Fehler wird mit einem JSON Pointer in die Spec genannt (`/content/items/0/fields/name`).
2. **Inhalte**, von oben nach unten. Jeder Eintrag wird über seine Remote-ID gefunden: fehlende werden angelegt,
   geänderte bekommen eine neue Version, gleiche bleiben, wie sie sind.
3. **Layouts**, gemeinsam genutzte zuerst: jedes wird über den Layout-Spec-Dienst in seinen Entwurf geschrieben
   (angelegt, wenn es fehlt), mit den echten Knoten- und Objekt-IDs an Stelle der Verweise.
4. **Regeln**: eine Regel mit demselben Layout und denselben Zielen wird geändert, wenn Bedingungen, Priorität oder
   Zustand abweichen; sonst wird eine Regel angelegt.
5. **Einstellungen** von `--siteaccess`.

### Zuerst Entwürfe

| | ohne `--publish` | mit `--publish` |
|---|---|---|
| Inhalte | ein Entwurf (eine neue Version bei bestehenden Inhalten) | veröffentlicht |
| Ein Kind eines neuen Eintrags | wartet: sein Elternteil hat noch keinen Knoten | angelegt und veröffentlicht |
| Layouts | der Entwurf des Layouts | der Entwurf, dann veröffentlicht |
| Ein Layout, das neue Inhalte nennt | wartet | geschrieben und veröffentlicht |
| Neue Regeln | ausgeschaltet angelegt | angelegt, wie `enabled` sagt (Standard: an) |
| Bestehende Regeln | bleiben an oder aus | geschaltet, wie `enabled` sagt |
| Einstellungen | warten | geschrieben |

„Wartet“ ist kein Fehler: Der Lauf sagt, was wartet und warum, und der Lauf mit `--publish` erledigt es. Eine
übliche Durchsicht:

```bash
./console exp:layouts:spec apply site.json                # Entwürfe: in der Administrationsoberfläche ansehen
./console exp:layouts:spec plan site.json --publish       # was live geht
./console exp:layouts:spec apply site.json --publish
```

### Idempotent und additiv

- Dieselbe Spec zweimal angewendet ändert beim zweiten Mal nichts; `plan` zeigt dann jeden Schritt als `unchanged`.
- Inhalte, Layouts und Regeln, die die Spec nicht nennt, werden nie geändert oder entfernt. Ein Eintrag, der aus der
  Spec verschwindet, entfernt den Inhalt nicht: Entfernen Sie ihn in der Administrationsoberfläche.
- Ein Schritt, der beim Schreiben scheitert, beendet den Lauf. Was davor geschrieben wurde, bleibt (jeder Schritt ist
  für sich vollständig); beheben Sie die Ursache und wenden Sie die Spec erneut an: Sie setzt dort fort.
- Ein Lauf mit `--publish` veröffentlicht den Entwurf eines Layouts, nachdem er die Zonen der Spec hineingeschrieben
  hat. Ein Entwurf, den jemand im Layout-Editor begonnen hat, wird mit veröffentlicht; sehen Sie zuerst `plan` an.

## Wer schreibt: das Sicherheitsmodell

- **Ein benannter Benutzer.** `apply` läuft als Benutzer von `--as=<Login>` (Standard `admin`), und dessen
  Richtlinien werden wie in der Administrationsoberfläche geprüft: Anlegen und Bearbeiten von Inhalten unter dem
  Elternknoten, `explayouts_ui_api/edit` für Layouts und Regeln. Ein deaktivierter Benutzer wird abgelehnt. Jede neue
  Version hat diesen Benutzer als Autor.
- **Positivlisten statt Vertrauen.** Jeder Textwert wird geprüft: reiner Text nimmt kein Markup und keine
  Steuerzeichen, Rich Text geht durch eine Positivliste, Links nehmen nur `http`, `https`, `mailto`, `tel`, Pfade und
  Anker, Raw-HTML-Blöcke werden abgelehnt, solange der Administrator sie nicht erlaubt (`[SpecSettings]
  AllowRawHtml`). Einstellungen sind auf die fünf Schlüssel oben beschränkt. Benutzerkonten entstehen nie aus einer
  Spec.
- **Grenzen** (`[SiteSpecSettings]` in `explayouts.ini`): `MaxSpecBytes` (4 MiB), `MaxItems` (1000), `MaxDepth` (10),
  `MaxFieldBytes` (256 KiB), `MaxLayouts` (50), `MaxRules` (200), dazu die Grenzen der Layout-Spec.
- **Protokolliert.** Jede Änderung ist eine Zeile in `var/log/site-spec.log` (Kanal, Benutzer, Website, Schritt) und
  das Audit-Ereignis `data.explayouts_core.site_spec.apply`; die Inhalts- und Layout-Dienste halten für jede einzelne
  Änderung ihre eigenen Ereignisse und ihre Historie fest.
- **Zuerst Entwürfe.** Ohne `--publish` geht nichts live.

## Export: von einer Website zur Spec

```bash
./console exp:layouts:spec export site --site=garten > garten.json      # alles unter Knoten 2
./console exp:layouts:spec export 61 --site=garten > garten.json        # Knoten 61 und sein Teilbaum
```

Der Export enthält die Inhalte (nur unterstützte Felder; die anderen nennen Warnungen auf der Standardfehlerausgabe),
die Layouts (bei `site` alle; bei einem Teilbaum die Layouts mit einer Regel auf einem seiner Knoten und die
gemeinsam genutzten Layouts, die sie verknüpfen) und ihre Regeln, mit den Knoten- und Objekt-IDs der exportierten
Inhalte als `@<Eintrags-ID>`. Mit `--siteaccess` enthält er auch dessen Einstellungen. Inhalte behalten ihre
Remote-ID: Der Export, auf dieselbe Website angewendet, ändert nichts, und auf eine andere Website angewendet baut er
dort denselben Baum.

## Bei der Installation

Die Installer der 7x- und CJW-Site-Pakete wenden direkt nach der Installation eine Site-Spec an, wenn eine angegeben
ist (die Dokumentation der Installer sagt, wie). Ohne Spec installieren sie wie bisher.

## Für Entwickler

```php
$service = new expLayoutsCoreSiteSpecService( array( 'user' => eZUser::fetchByName( 'admin' ), 'channel' => 'cli', 'siteaccess' => 'site' ) );
$check  = $service->validate( $json );                           // ok, errors, warnings, counts, site (normalisiert)
$plan   = $service->plan( $json, array( 'publish' => true ) );   // ok, actions, counts; schreibt nichts
$result = $service->apply( $json, array( 'publish' => true ) );  // dasselbe, geschrieben
$export = $service->export( 'site', array( 'site' => 'garten' ) ); // ok, spec, warnings, counts
```

Jede Aktion ist `{ kind: content|layout|rule|settings, id, action: create|update|publish|unchanged|waits|failed,
detail, ... }`. Inhaltsaktionen tragen den Feld-`diff` des Inhaltsdienstes, Layoutaktionen den `diff` des
Layout-Spec-Dienstes.

Die Klassen ohne Datenbank sind einzeln nutzbar: `expLayoutsCoreSiteSpecValidator` (ein Katalog und Callables
hinein, die normalisierte Spec heraus), `expLayoutsCoreSiteSpecFormat` (Verweise) und `expLayoutsCoreSiteSpecXmlText`
(HTML zum ezxmltext-XML und zurück).

### Fehler

`invalid_json`, `invalid_spec`, `spec_too_large`, `format_unknown`, `version_unsupported`, `unknown_property`,
`invalid_type`, `invalid_identifier`, `duplicate_item`, `unknown_class`, `class_not_allowed`, `not_a_container`,
`too_deep`, `too_many_items`, `unknown_field`, `unsupported_datatype`, `required_field_missing`,
`invalid_field_value`, `value_too_long`, `markup_not_allowed`, `unsafe_url`, `node_not_found`, `unknown_reference`,
`duplicate_layout`, `too_many_layouts`, `unknown_layout`, `unknown_rule_type`, `rule_without_target`,
`duplicate_rule`, `too_many_rules`, `unknown_setting` und jeder Fehler der Layout-Spec ([SPEC.ger-DE.md](SPEC.ger-DE.md))
mit dem Pfad in die Site-Spec.

### Tests

- Ohne Datenbank (CI): `php vendor/bin/phpunit -c extension/explayouts_core/phpunit.xml.dist` führt die Tests von
  Prüfer, Schema und Rich Text der Site-Spec mit den anderen aus.
- Mit dem Kernel, auf einer Wegwerf-SQLite-Datenbank (die Datenbank der Website wird nie geöffnet):
  `php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscoresitespectest.php`.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Lizenziert unter der GNU General Public
License v2.0 (oder einer späteren Version).
