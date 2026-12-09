# The layout spec service

`expLayoutsCoreSpecService` reads what the layouts of an installation can hold, checks layout specs
([SPEC.md](SPEC.md)) and changes layout **drafts** through them. It is the one service behind every way in:

| Way in | Where | Needs |
|---|---|---|
| Console | `./console exp:layouts:*` | nothing else |
| Your PHP code | `new expLayoutsCoreSpecService()` | nothing else |
| tron (MCP agents) | the `layouts_*` tools of the explayouts_core tron program | the tron extension (optional) |
| expai (the editor's assistant) | the prompt panel of the layout editor | the expai extension and a provider (optional) |

The console and your own code need no AI provider and no other extension. tron and expai are thin, optional layers
over the same service; switched off, nothing else changes.

## Guarantees

- **Drafts only.** Every change is written to the draft of a layout (made from the published layout when there is
  none). A published row is never written, so a published shared layout and every page that shows a layout stay as
  they are. Publishing is a separate, explicit step: a person in the layout editor, or `publish()`
  (`exp:layouts:publish`, tron's `layouts_publish`) with the same policy the editor asks for and only through the
  channels of `[SpecSettings] PublishChannels[]`.
- **See before you write.** Every dry run answers with a `diff` (`expLayoutsCoreSpecDiff`): the layout fields, the
  zones and, block by block, what would be added, removed or changed; a change that was written answers with it too.
  A publish dry run answers with what would go live, its effects and the draft's fingerprint, which `base_fingerprint`
  then binds the publish to: only the draft that was reviewed goes live.
- **Policies.** Reads need `explayouts_ui_api/read`, changes `explayouts_ui_api/edit`, the functions the layout
  editor's JSON API checks, for the user the service runs as (the current user by default). Refusals are audited
  (`data.explayouts_core.spec.denied`).
- **All or nothing.** A change runs in one transaction; a failure anywhere rolls all of it back (`write_failed`).
- **History, undo, redo.** Every change stores the draft as it was in `explayouts_spec_history`. `undo()` and
  `redo()` walk the history; `revert()` undoes one entry. An undo is refused (`conflict`) while the draft holds
  something the undone change did not leave (an edit in the editor since), unless `force` is given.
- **One writer at a time.** A change takes the layout's next revision under a unique key before it writes anything.
  Of two changes of one layout at the same time, one is written; the other ends as `conflict` and changes nothing.
  Inside the transaction the draft is read again; an edit in the editor between the read and the write is a
  `conflict` too. Give `base_fingerprint` (from `getLayout()`) to refuse a change when the layout changed since you
  read it.
- **Idempotent.** A change that would leave the draft as it is writes nothing (`unchanged`). The same change sent
  again with the same `idempotency_key` returns the first answer (`replayed`); the key with another change is
  refused (`idempotency_key_reused`).
- **Checked input.** Every spec goes through `expLayoutsCoreSpecValidator` (block types, view types, parameters and
  their values, plain text without markup, links, raw HTML refused, rich text cleaned, references to content the user
  may read, limits). A spec with an error changes nothing.
- **Rules are live.** Rules are not drafted: a rule changes the site at once. Rules made through the service are
  disabled; enabling one, or changing or undoing an enabled one, needs the option `allow_live`, which only the
  console offers (`--live`). tron and expai never set it.
- **Admin layouts are left alone.** Only layouts of the groups in `[SpecSettings] AllowedGroups[]` (site and mail by
  default) are read for or changed through specs.
- **Audited.** Every change, and every change that failed or was a conflict, is an audit event
  `data.explayouts_core.spec.change` with the operation, the channel (cli, tron, expai, api), the revision and the
  fingerprint; the history row has the user and the channel too.

## Install

The history table is created by the upgrade step `expLayoutsCoreUpgradeStepSpecHistoryTable`:

```bash
./console exp:upgrade --apply
```

on MySQL/MariaDB, PostgreSQL, SQLite, Oracle and MongoDB (the definition is in `share/db_schema.dba`). Until it
exists, reads work and changes answer `not_installed`.

## Console

Signed in with `--login`, the user's policies apply; without it the shell account is trusted, as for every console
command. Every command takes `--json`. Exit codes: 0 done, 1 refused or failed, 3 conflict (read again and retry).

| Command | What it does |
|---|---|
| `exp:layouts:types` | layout types, their zones, published shared layouts |
| `exp:layouts:blocks [<type> ...] [--group=site] [--queries]` | block types with their JSON Schema (`--json`); query types |
| `exp:layouts:schema` | the JSON Schema of the spec document |
| `exp:layouts:get [<layout>] [--version=current\|draft\|published] [--spec]` | a layout as a spec with fingerprint, revision and rules; without a layout the list |
| `exp:layouts:validate <spec.json\|-> [--layout=<layout>]` | checks a spec, changes nothing |
| `exp:layouts:apply <layout> <spec.json\|-> [--dry-run] [--base=<fingerprint>] [--key=<key>]` | applies a spec to the draft |
| `exp:layouts:apply --create <spec.json\|->` | creates a layout as a draft |
| `exp:layouts:draft <layout>` | makes the draft of a published layout |
| `exp:layouts:publish <layout> [--dry-run] [--base=<fingerprint>] [--key=<key>]` | publishes the draft (a dry run first shows what goes live) |
| `exp:layouts:block add\|update\|collection <layout> <path> <json\|->` | one block (see paths in SPEC.md) |
| `exp:layouts:block move <layout> <from> <to>`, `exp:layouts:block remove <layout> <path>` | |
| `exp:layouts:rule list <layout>`, `exp:layouts:rule set <layout> <rule.json\|-> [--live]` | rules |
| `exp:layouts:history <layout>` | the history, newest first |
| `exp:layouts:revert <layout> undo\|redo\|<history id> [--force] [--live]` | undo, redo, revert |

A round trip by hand:

```bash
./console exp:layouts:get spring --spec > spring.json     # the layout as a spec
$EDITOR spring.json                                        # change it
./console exp:layouts:apply spring spring.json --dry-run   # check
./console exp:layouts:apply spring spring.json             # write the draft
./console exp:layouts:revert spring undo                   # changed your mind
```

## PHP

```php
$service = new expLayoutsCoreSpecService( array( 'channel' => 'myext' ) );   // as the current user

$types  = $service->layoutTypes();                     // layout_types, allowed_groups, shared_layouts
$blocks = $service->blockDefinitions( array( 'title' ) ); // blocks (each with 'schema'), unknown, limits
$layout = $service->getLayout( 'spring' );             // layout, spec, fingerprint, revision, rules

$result = $service->applySpec( 'spring', $spec, array( 'base_fingerprint' => $layout['fingerprint'] ) );
if ( !$result['ok'] )
    echo $result['error']['code'], ': ', $result['error']['message'];   // errors[] for a spec
```

Constructor options: `user` (an `eZUser`, default the current user), `channel` (recorded with every change, 1-32 of
`a-z 0-9 _ . -`), `trusted` (no policy check; for the console's shell account only).

| Method | Returns (besides `ok`) |
|---|---|
| `layoutTypes()` | `layout_types` (identifier, name, group, zones, spec_allowed), `allowed_groups`, `shared_layouts` |
| `blockDefinitions( $only = null, $group = null )` | `blocks` (identifier, name, category, groups, view_types, mail_view_types, item_view_types, placeholders, is_container, has_collection, content_parameters, parameters (name => JSON Schema), schema), `unknown`, `limits` |
| `queryTypes()` | `queries` (identifier, name, parameters) |
| `specSchema()` | `schema` |
| `listLayouts( $withOtherGroups = false )` | `layouts` |
| `getLayout( $ref, $which = 'current' )` | `layout`, `spec`, `fingerprint`, `revision`, `rules` |
| `listRules( $ref )` | `rules` |
| `history( $ref, $limit = 50 )` | `history`, `can_undo`, `can_redo` |
| `validate( $spec, $ref = null )` | `spec` (normalised), `warnings`, `counts` |
| `createLayout( $spec, $options )`, `createDraft( $ref, $options )`, `applySpec( $ref, $spec, $options )` | `layout`, `draft_id`, `draft_created`, `revision`, `history_id`, `fingerprint`, `before_fingerprint`, `warnings`, `counts`, `diff`; or `unchanged`, `replayed`, `dry_run` (with `create`, `spec`, `diff`) |
| `putSpec( $spec, $options )` | applies the spec to the layout it names (`layout.identifier`), or creates that layout; as applySpec |
| `publish( $ref, $options )` | `layout`, `published_id`, `revision`, `history_id`, `fingerprint`, `first_publish`, `diff`, `effects`; or `unchanged`, `replayed`, `dry_run` (with `fingerprint`, `published_fingerprint`, `diff`, `effects`, `rules`) |
| `addBlock( $ref, $path, $block, $options )`, `updateBlock( $ref, $path, $changes, $options )`, `setCollection( $ref, $path, $collection, $options )`, `moveBlock( $ref, $from, $to, $options )`, `removeBlock( $ref, $path, $options )` | as applySpec |
| `setRule( $ref, $rule, $options )` | `rule`, `revision`, `history_id` |
| `undo( $ref, $options )`, `redo( $ref, $options )`, `revert( $ref, $historyId, $options )` | `operation`, `revision`, `history_id`, `reverted`, `fingerprint`, `draft_discarded` |

`$ref` is a layout id (of its draft or published row) or its identifier. Change options: `dry_run`,
`base_fingerprint`, `idempotency_key` (1-64 of `A-Z a-z 0-9 _ . : -`); undo/revert: `force`, `allow_live`; rules:
`allow_live`, `dry_run`.

A publish is a barrier in the history: nothing before it is undone (`nothing_to_undo`), and a publish itself is not
undone; change the draft and publish again.

Error codes (`error.code`): `access_denied`, `publish_not_allowed`, `not_installed`, `not_found`, `no_draft`, `invalid_spec` (with
`errors`), `invalid_request`, `group_not_allowed`, `layout_exists`, `conflict`, `idempotency_key_reused`,
`live_change_not_allowed`, `nothing_to_undo`, `write_failed`.

Do not call a change inside a database transaction of your own: the service holds its own.

### Classes

| Class | Role |
|---|---|
| `expLayoutsCoreSpecService` | the service |
| `expLayoutsCoreSpecFormat` | the format: conversion from and to the transfer layout document, fingerprint, block paths (no database) |
| `expLayoutsCoreSpecSchema` | JSON Schemas of the document, blocks and parameters (no database) |
| `expLayoutsCoreSpecValidator` | checks a spec against a catalog (no database) |
| `expLayoutsCoreSpecSanitizer` | rich text allowlist, plain text and link checks (no database) |
| `expLayoutsCoreSpecCatalog` | what the installation offers, from explayouts.ini and the block handlers |
| `expLayoutsCoreSpecWriter` | writes draft zones through the writers of the layouts transfer import |
| `expLayoutsCoreSpecHistory` | a row of `explayouts_spec_history` |
| `expLayoutsCoreSpecTables`, `expLayoutsCoreUpgradeStepSpecHistoryTable` | the table on every engine, the upgrade step |

## Settings

`explayouts.ini`, `[SpecSettings]` (explayouts_core's own `settings/explayouts.ini.append.php`; override in
`settings/override/explayouts.ini.append.php`):

| Setting | Default | Meaning |
|---|---|---|
| `AllowedGroups[]` | site, mail | the layout groups specs may read for and change |
| `RawHtmlParameters[]` | html/content | `<block>/<parameter>` holding raw HTML |
| `AllowRawHtml` | disabled | `enabled` lets specs set raw HTML |
| `RichTextParameters[]` | rich_text/content | `<block>/<parameter>` cleaned through the allowlist |
| `UrlParameterNames[]` | link, url, href, image_url, link_url, video_url, embed_url, src | links (and every `*_url`, `*:url`) |
| `MaxSpecBytes` | 1048576 | |
| `MaxBlocksPerApply` | 200 | |
| `MaxDepth` | 4 | |
| `MaxParameterBytes` | 65536 | |
| `MaxCollectionItems` | 100 | |
| `HistoryLimit` | 200 | history rows kept per layout |
| `PublishChannels[]` | cli, tron, api | the channels that may publish a draft through the service; empty: only the editor publishes |

## Tests

- No database (PHPUnit): `php vendor/bin/phpunit -c extension/explayouts_core/phpunit.xml.dist`
  (SpecValidatorTest, SpecFormatTest).
- Databases (throwaway SQLite file and MySQL/MariaDB database):
  `EXPLAYOUTS_SPEC_TEST_ENGINES=sqlite,mysql EXPLAYOUTS_SPEC_TEST_MYCNF=/root/.my.cnf php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscorespecservicetest.php`.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
