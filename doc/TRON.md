# Layout specs for MCP agents: the tron program "layouts"

With the extension [tron](https://github.com/se7enxweb/tron) active, explayouts_core offers the layout spec service
([SPEC_SERVICE.md](SPEC_SERVICE.md)) to MCP agents as tools. tron finds the program by
`extension/explayouts_core/tron/program.json`; nothing has to be registered. Without tron nothing of it loads, and
everything the tools do stays possible on the console (`exp:layouts:*`) and in the layout editor: the agent is a
convenience, never a requirement.

## Who may do what

An agent signs in to tron with a token of a real user and works as that user:

| Tools | Policy of that user |
|---|---|
| `layouts_list`, `layouts_get`, `layouts_types`, `layouts_blocks`, `layouts_schema`, `layouts_validate`, `layouts_history` | `explayouts_ui_api/read` |
| `layouts_plan`, `layouts_apply`, `layouts_publish`, `layouts_rule_set`, `layouts_undo` | `explayouts_ui_api/edit` |
| `layouts_content_classes`, `layouts_content_get` | `content/read` (limitations allowed; the object check decides) |
| `layouts_content_put`, `layouts_content_publish` | `content/edit` (limitations allowed); the content service checks content/create in the parent and content/edit of the object for the user |

The same functions the layout editor asks for, checked twice: by tron before the call (`tools/list` shows only what
the user may call) and by the service. Content a spec refers to (a node in a collection, a browse parameter) must be
readable by that user. Publishing through tron also needs the channel `tron` in `[SpecSettings] PublishChannels[]`
(it is there by default; remove it to keep publishing in the editor).

## The tools

| Tool | Does | Writes |
|---|---|---|
| `layouts_list` | the layouts of the site and mail groups | |
| `layouts_get` | one layout as a spec, with fingerprint, revision and rules; `version`: current, draft, published | |
| `layouts_types` | layout types with zones; the shared layouts a zone can link | |
| `layouts_blocks` | block types with the JSON Schema of their parameters; `queries`: query types too | |
| `layouts_schema` | the JSON Schema of a spec | |
| `layouts_validate` | checks a spec; every error with code, JSON pointer, message | |
| `layouts_history` | the history of a layout, newest first | |
| `layouts_plan` | what applying a spec would do: created or changed, and the diff | no |
| `layouts_apply` | writes a spec to the draft, or creates the layout as a draft | the draft |
| `layouts_publish` | publishes the reviewed draft | the published layout |
| `layouts_rule_set` | creates a rule or changes a disabled one; always disabled | a disabled rule |
| `layouts_undo` | undoes the latest draft change, or redoes the latest undo (`action`) | the draft |
| `layouts_content_classes` | the fields of content classes as `layouts_content_put` takes them | |
| `layouts_content_get` | one object by remote id, object id or node id, in `layouts_content_put`'s form | |
| `layouts_content_put` | creates content as a draft under a parent, or changes it as a draft, by remote id ([CONTENT_SERVICE.md](CONTENT_SERVICE.md)) | a content draft |
| `layouts_content_publish` | publishes the user's draft through the publish operation (an approval workflow holds it) | the published content |

## Safe by default

- **Dry run unless asked.** Every write tool answers what it would do unless the call says `"dry_run": false`.
- **Drafts first, publish second.** `layouts_apply` writes the draft only. `layouts_publish` is a separate call: its
  dry run answers what would go live and the draft's fingerprint; the publish itself needs that fingerprint as
  `base_fingerprint`, so only the draft the agent (or the person behind it) reviewed goes live.
- **Rules stay off.** A rule set through tron is disabled; a person enables it in the layout editor (an enabled rule
  changes the site at once).
- **Idempotent.** The same spec applied twice changes nothing the second time; `idempotency_key` makes a retried call
  answer the first result.
- **Logged.** tron audits every write before it runs (outcome `started`, then `ok` or `error`); the service audits
  every change (`data.explayouts_core.spec.change`, channel `tron`) and keeps it in the layout's history.
- **tron_plan / tron_apply.** Each write tool has a computed plan (tron's dry-run protocol): `tron_plan` answers the
  changes block by block and binds a plan id to the layout's fingerprint; `tron_apply` refuses when the layout changed
  in between.
- **The request shield.** The tools are reached through tron's endpoint `/tron/mcp`, which the shield passes with
  tron's own rules (`tron.rules`); nothing else is opened.

## A session

```
layouts_types                          -> layout_1 with zones header, main, footer; shared header_footer
layouts_blocks {"types": ["title", "rich_text", "list"], "queries": true}
layouts_plan   {"spec": { ...spring_landing... }}
               -> create: true, diff: main: + title "Spring at the garden" at 0, ...
layouts_apply  {"spec": { ... }, "dry_run": false}
               -> the draft is made, revision 1
layouts_publish {"layout": "spring_landing"}
               -> dry run: fingerprint 3f9c..., what goes live
layouts_publish {"layout": "spring_landing", "dry_run": false, "base_fingerprint": "3f9c..."}
               -> published
```

On the console, the same without an agent:

```bash
./console exp:layouts:apply --create spring.json --dry-run
./console exp:layouts:apply --create spring.json
./console exp:layouts:publish spring_landing --dry-run
./console exp:layouts:publish spring_landing --base=3f9c...
```

## Tests

`tests/TronProgramTest.php` runs the program through tron's whole stack (tools/list per policy, dry runs, publish
with the reviewed fingerprint only, rules kept disabled, refusals, audit, tron_plan and tron_apply) with a stand-in
service; it needs a tron checkout (`TRON_DIR`, or `../tron` next to this repository) and is skipped without one. CI
clones tron for it. The service itself is proven by `tests/explayoutscorespecservicetest.php` on real databases.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
