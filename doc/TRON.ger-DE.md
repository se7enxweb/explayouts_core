# Layout-Specs für MCP-Agenten: das tron-Programm "layouts"

Ist die Erweiterung [tron](https://github.com/se7enxweb/tron) aktiv, bietet explayouts_core den Layout-Spec-Dienst
([SPEC_SERVICE.ger-DE.md](SPEC_SERVICE.ger-DE.md)) MCP-Agenten als Werkzeuge an. tron findet das Programm über
`extension/explayouts_core/tron/program.json`; registriert werden muss nichts. Ohne tron wird nichts davon geladen,
und alles, was die Werkzeuge tun, bleibt auf der Konsole (`exp:layouts:*`) und im Layout-Editor möglich: der Agent
ist eine Erleichterung, nie eine Voraussetzung.

## Wer darf was

Ein Agent meldet sich bei tron mit dem Token eines echten Benutzers an und arbeitet als dieser Benutzer:

| Werkzeuge | Richtlinie dieses Benutzers |
|---|---|
| `layouts_list`, `layouts_get`, `layouts_types`, `layouts_blocks`, `layouts_schema`, `layouts_validate`, `layouts_history` | `explayouts_ui_api/read` |
| `layouts_plan`, `layouts_apply`, `layouts_publish`, `layouts_rule_set`, `layouts_undo` | `explayouts_ui_api/edit` |
| `layouts_content_classes`, `layouts_content_get` | `content/read` (Einschränkungen erlaubt; die Objektprüfung entscheidet) |
| `layouts_content_put`, `layouts_content_publish` | `content/edit` (Einschränkungen erlaubt); der Inhaltsdienst prüft content/create im Elternknoten und content/edit des Objekts |

Dieselben Funktionen, die der Layout-Editor verlangt, zweimal geprüft: von tron vor dem Aufruf (`tools/list` zeigt
nur, was der Benutzer aufrufen darf) und vom Dienst. Inhalte, auf die eine Spec verweist, muss der Benutzer lesen
dürfen. Veröffentlichen über tron braucht außerdem den Kanal `tron` in `[SpecSettings] PublishChannels[]`
(standardmäßig enthalten; entfernen, damit nur im Editor veröffentlicht wird).

## Die Werkzeuge

| Werkzeug | Tut | Schreibt |
|---|---|---|
| `layouts_list` | die Layouts der Gruppen site und mail | |
| `layouts_get` | ein Layout als Spec mit Fingerabdruck, Revision und Regeln; `version`: current, draft, published | |
| `layouts_types` | Layouttypen mit Zonen; die geteilten Layouts, die eine Zone verknüpfen kann | |
| `layouts_blocks` | Blocktypen mit dem JSON-Schema ihrer Parameter; `queries`: auch die Abfragetypen | |
| `layouts_schema` | das JSON-Schema einer Spec | |
| `layouts_validate` | prüft eine Spec; jeder Fehler mit Code, JSON-Pointer und Meldung | |
| `layouts_history` | der Verlauf eines Layouts, neueste zuerst | |
| `layouts_plan` | was das Anwenden einer Spec täte: angelegt oder geändert, und der Diff | nein |
| `layouts_apply` | schreibt eine Spec in den Entwurf oder legt das Layout als Entwurf an | den Entwurf |
| `layouts_publish` | veröffentlicht den geprüften Entwurf | das veröffentlichte Layout |
| `layouts_rule_set` | legt eine Regel an oder ändert eine abgeschaltete; immer abgeschaltet | eine abgeschaltete Regel |
| `layouts_undo` | macht die letzte Entwurfsänderung rückgängig oder wiederholt (`action`) | den Entwurf |
| `layouts_content_classes` | die Felder von Inhaltsklassen in der Form, die `layouts_content_put` nimmt | |
| `layouts_content_get` | ein Objekt über Remote-ID, Objekt-ID oder Knoten-ID | |
| `layouts_content_put` | legt Inhalte als Entwurf an oder ändert sie als Entwurf, über die Remote-ID ([CONTENT_SERVICE.ger-DE.md](CONTENT_SERVICE.ger-DE.md)) | einen Inhaltsentwurf |
| `layouts_content_publish` | veröffentlicht den eigenen Entwurf über die Publish-Operation (ein Freigabe-Workflow hält ihn an) | den veröffentlichten Inhalt |

## Sicher von vornherein

- **Probelauf, solange nicht anders verlangt.** Jedes schreibende Werkzeug antwortet, was es täte, außer der Aufruf
  sagt `"dry_run": false`.
- **Erst der Entwurf, dann die Veröffentlichung.** `layouts_apply` schreibt nur den Entwurf. `layouts_publish` ist
  ein eigener Aufruf: sein Probelauf zeigt, was live ginge, und den Fingerabdruck des Entwurfs; die Veröffentlichung
  selbst braucht diesen Fingerabdruck als `base_fingerprint`, live geht also nur der geprüfte Entwurf.
- **Regeln bleiben aus.** Eine über tron gesetzte Regel ist abgeschaltet; eingeschaltet wird sie von einer Person im
  Layout-Editor.
- **Idempotent.** Dieselbe Spec zweimal angewandt ändert beim zweiten Mal nichts; `idempotency_key` lässt einen
  wiederholten Aufruf das erste Ergebnis liefern.
- **Protokolliert.** tron protokolliert jeden schreibenden Aufruf, bevor er läuft; der Dienst protokolliert jede
  Änderung (`data.explayouts_core.spec.change`, Kanal `tron`) und führt sie im Verlauf des Layouts.
- **tron_plan / tron_apply.** Jedes schreibende Werkzeug hat einen berechneten Plan (das Probelauf-Protokoll von
  tron); `tron_apply` lehnt ab, wenn sich das Layout dazwischen geändert hat.
- **Der Request Shield.** Die Werkzeuge werden über den tron-Endpunkt `/tron/mcp` erreicht, den der Shield mit den
  Regeln von tron (`tron.rules`) durchlässt; sonst wird nichts geöffnet.

Ablauf, Konsolen-Entsprechung und Tests: siehe [TRON.md](TRON.md).

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
