# Die Layout-Spezifikation (Layout-Spec), Version 1

Eine Layout-Spec ist ein JSON-Dokument, das beschreibt, was die Zonen eines Layouts enthalten: welche Blöcke, in
welcher Reihenfolge, mit welchen Parametern, Sammlungen und Verknüpfungen zu geteilten Layouts. Sie schreiben sie von
Hand, erzeugen sie mit einem Skript oder lassen sie von einem Assistenten schreiben; Exponential prüft jede Spec auf
dieselbe Weise und schreibt sie ausschließlich in den **Entwurf** des Layouts. Veröffentlichen bleibt Ihre
Entscheidung im Layout-Editor.

- Formatname: `exponential-layouts-spec`, Version `1`.
- JSON Schema: [`share/spec/layout-spec-1.schema.json`](../share/spec/layout-spec-1.schema.json)
  (`./console exp:layouts:schema` gibt es aus).
- Welche Blocktypen, Ansichtstypen, Parameter und Abfragetypen es gibt, hängt von Ihrer Installation ab:
  `./console exp:layouts:blocks` listet sie auf, mit `--json` samt JSON Schema jedes Blocks.
- Beispiele: [`share/spec/examples/`](../share/spec/examples/).
- Der Dienst und die Konsolenbefehle, die Specs lesen und anwenden: [SPEC_SERVICE.ger-DE.md](SPEC_SERVICE.ger-DE.md).

## Eine erste Spec

```json
{
    "format": "exponential-layouts-spec",
    "version": 1,
    "layout": { "identifier": "spring_landing", "name": "Frühlingsseite", "type": "layout_1" },
    "zones": {
        "main": {
            "blocks": [
                { "type": "title", "parameters": { "title": "Frühling im Garten" } },
                { "type": "rich_text", "parameters": { "content": "<p>Drei Workshops und eine <strong>Pflanzentauschbörse</strong>.</p>" } }
            ]
        }
    }
}
```

```bash
./console exp:layouts:validate spring.json                  # prüfen, nichts ändern
./console exp:layouts:apply --create spring.json            # das Layout als Entwurf anlegen
./console exp:layouts:get spring_landing                    # wieder auslesen
```

Danach öffnen Sie das Layout im Layout-Editor, sehen sich den Entwurf an und veröffentlichen ihn.

## Das Dokument

| Schlüssel | Pflicht | Bedeutung |
|---|---|---|
| `format` | ja | immer `"exponential-layouts-spec"` |
| `version` | ja | immer `1` (eine Zahl). Eine spätere Version wird abgelehnt, nie erraten. |
| `layout` | nein | `identifier`, `name`, `type`, `shared` (siehe unten) |
| `zones` | nein | Zonenbezeichner => Zone |

### layout

| Schlüssel | Bedeutung |
|---|---|
| `identifier` | 1-255 Buchstaben, Ziffern, `_`, `.` oder `-`. Pflicht beim Anlegen; beim Anwenden auf ein bestehendes Layout darf er fehlen, und wenn er angegeben ist, muss es der Bezeichner dieses Layouts sein. |
| `name` | reiner Text, höchstens 255 Zeichen |
| `type` | ein Layouttyp (`exp:layouts:types`). Pflicht beim Anlegen. Ein bestehendes Layout kann zu einem anderen Typ derselben Gruppe wechseln; eine Zone, die der neue Typ nicht hat, muss vorher leer sein. |
| `shared` | `true`, um ein geteiltes Layout anzulegen. Ob ein bestehendes Layout geteilt ist, wird nur im Editor geändert. |

### zones

Jeder Schlüssel ist eine Zone des Layouttyps. **Eine aufgeführte Zone erhält genau das, was die Spec sagt; eine nicht
aufgeführte Zone behält ihren Inhalt.** Um eine Zone zu leeren, führen Sie sie mit `"blocks": []` auf.

| Schlüssel | Bedeutung |
|---|---|
| `blocks` | die Blöcke der Zone, in ihrer Reihenfolge |
| `link` | `{ "layout": "<geteiltes Layout>", "zone": "<Zone>" }`: die Zone zeigt die Blöcke einer Zone eines **veröffentlichten geteilten Layouts** statt eigener (sie hat dann keine Blöcke). `null` entfernt die Verknüpfung. Nur geteilte Layouts derselben Gruppe (site, mail) sind möglich; ein Layout kann nicht auf sich selbst verweisen. |

### blocks

| Schlüssel | Bedeutung |
|---|---|
| `type` | der Blocktyp (`exp:layouts:blocks`), Pflicht |
| `name` | die Beschriftung im Editor (reiner Text) |
| `view_type` | einer der Ansichtstypen des Blocktyps; ohne Angabe der erste |
| `item_view_type` | einer der Eintrags-Ansichtstypen des Blocktyps, oder `""` |
| `display` | Sichtbarkeit, Seiten-Cache und Sprachen, nur wenn nicht Standard: `config` (`visibility`, `http_cache`, siehe `doc/USAGE.md` von explayouts), `always_available` (`false`: in Sprachen ohne Übersetzung ausgeblendet), `translatable` (`false`: überall der Haupttext). Ohne `display` gilt der Standard: eine Spec, die das `display` eines ausgeblendeten Blocks weglässt, zeigt ihn, und der Vergleich nennt es |
| `parameters` | Parameter => Wert (siehe unten) |
| `collection` | die Sammlung des Blocks (siehe unten); `collections` (eine Liste) für den seltenen Block mit mehreren |
| `placeholders` | für einen Container-Block (zwei Spalten, ...): Platzhalter => Liste von Blöcken |
| `legacy_parameters` | gespeicherte Parameter, die der Blocktyp nicht mehr kennt; `exp:layouts:get` zeigt sie, damit eine ausgelesene Spec unverändert zurückgeschrieben werden kann. Nur reiner Text. |

### Parameter

Jeder Parameter wird als Text gespeichert. Werte können natürlich oder als gespeicherter Text geschrieben werden:

| Parametertyp | Angenommen | Gespeichert |
|---|---|---|
| Text (string, text, textarea) | Text, Zahlen | der Text |
| Kontrollkästchen, zusammengesetztes Kontrollkästchen | `true`/`false`, `1`/`0`, `"1"`/`"0"` | `"1"` / `"0"` |
| Ganzzahl | `12` oder `"12"`, innerhalb von Minimum und Maximum des Blocks | `"12"` |
| Auswahl (select) | eine der Optionen (die Schlüssel) | der Schlüssel |
| Mehrfachauswahl | eine Liste von Optionen | JSON-Liste |
| Durchsuchen (ein Knoten) | eine vorhandene Knoten-ID, die Sie lesen dürfen, oder `""` | die ID |

Zusammengesetzte Parameter werden flach gespeichert: der Schalter "Link verwenden" heißt `use_link`, seine Kinder
`link`, `link:link_type`, `link:link_suffix`, `link:new_window`. `exp:layouts:blocks --json` zeigt zu jedem Parameter
sein Schema, seine Gruppe (`x-group`: content oder design), sein Format (`x-format`) und seinen Elternparameter
(`x-parent`).

Was ein Wert enthalten darf, hängt von seinem Format ab:

- **plain** (die meisten Texte): kein Markup (`<` gefolgt von einem Buchstaben, `!`, `/` oder `?`), keine
  Steuerzeichen. `Tom & Jerry < 3` ist in Ordnung.
- **url** (`link`, `url`, `image_url`, jedes `..._url`): `https://`, `http://`, `mailto:`, `tel:`, ein Pfad (`/about`,
  `about/team`) oder ein Anker (`#top`). `javascript:`, `data:`, andere Schemata und `//host` werden abgelehnt. Ein
  Link mit `link:link_type` `email` oder `phone` enthält die Adresse oder Nummer selbst.
- **rich-html** (Inhalt von `rich_text`): HTML, bereinigt über eine Positivliste (Absätze, Überschriften h2-h6,
  Listen, Links, Hervorhebungen, Tabellen, Zitate, Code). Skripte, Stile, Frames, Formulare, Ereignis-Handler,
  `style`- und `class`-Attribute und unsichere Links werden entfernt, und die Antwort warnt Sie
  (`rich_text_cleaned`).
- **raw-html** (Inhalt von `html`): abgelehnt, außer der Administrator setzt `[SpecSettings] AllowRawHtml=enabled`.
  Verwenden Sie einen Rich-Text-Block.

Ein Wert, den das Layout bereits enthält, wird unverändert angenommen, ebenso ein Block, der genau einem Block des
Layouts entspricht: Ein Layout auszulesen und die Spec zurückzuschreiben ändert nichts, auch wenn es Inhalte aus dem
Editor enthält, die eine Spec nicht setzen könnte.

### Sammlungen

```json
{ "type": "manual", "limit": 3, "items": [ { "node": 42 }, { "object": 7 } ] }
{ "type": "dynamic", "offset": 0, "limit": 6, "query": { "type": "children", "parameters": { "parent_location_id": 2 } } }
```

| Schlüssel | Bedeutung |
|---|---|
| `type` | `manual` (die aufgeführten Einträge) oder `dynamic` (eine Abfrage) |
| `offset`, `limit` | Ganzzahlen; `limit` höchstens `[SpecSettings] MaxCollectionItems` (100) |
| `items` | manuell: `{ "node": <Knoten-ID> }` oder `{ "object": <Objekt-ID> }`; jeder Eintrag muss existieren und für Sie lesbar sein. Ein Eintrag kann `view_type` und `config` (`visibility`) für sich haben |
| `query` | dynamisch: `type` ist ein Abfragetyp (`exp:layouts:blocks --queries`), `parameters` seine Parameter; nicht angegebene erhalten ihre Standardwerte |

## Pfade

Die Blockbefehle adressieren einen Block über seinen Pfad: `main/0` ist der erste Block der Zone `main`,
`main/2/left/0` der erste Block im Platzhalter `left` des dritten Blocks von `main`. Beim Hinzufügen hängt ein Index
hinter dem Ende an.

## Grenzen

| Einstellung (`[SpecSettings]`) | Standard |
|---|---|
| `MaxSpecBytes` | 1048576 |
| `MaxBlocksPerApply` | 200 Blöcke in den Zonen einer Änderung |
| `MaxDepth` | 4 Ebenen verschachtelter Blöcke |
| `MaxParameterBytes` | 65536 je Wert |
| `MaxCollectionItems` | 100 |

## Fehler

Eine Spec mit einem Fehler ändert nichts. Jeder Fehler hat einen `code`, einen `path` (einen JSON-Pointer in Ihre
Spec, etwa `/zones/main/blocks/1/parameters/level`) und eine `message`. Die Codes sind in [SPEC.md](SPEC.md#errors)
aufgeführt; Warnungen (die Spec wird geschrieben): `rich_text_cleaned`, `collection_unused`.

## Versionierung

Das Format hat eine eigene Version. Eine Änderung, die ein Leser von Version 1 missverstehen könnte, erhält Version 2;
dieser Code liest dann beide. Felder erhalten innerhalb einer Version nie eine zweite Bedeutung.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Lizenziert unter der GNU General Public
License v2.0 (oder einer späteren Version).
