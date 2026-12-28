Layouts transfer file
=====================

`expLayoutsCoreTransferService` exports layouts, shared layouts and their mappings (rules) into a ZIP file and imports
such a file. The admin pages `explayouts_ui/transfer_export` and `explayouts_ui/transfer_import` and the console command
`./console exp:layouts` (extension explayouts_ui) use it.

Format version 1
----------------

A ZIP archive with four JSON files (UTF-8, pretty-printed, slashes and Unicode unescaped). Other entries are ignored
with a warning.

### manifest.json

| Key | Meaning |
|-----|---------|
| `format` | Always `exponential-layouts-transfer` |
| `format_version` | `1`, `2` or `3` (see Format version 2 and 3). A reader refuses a version above the one it knows (`expLayoutsCoreTransferFormat::VERSION`) before it reads anything else |
| `created` | ISO 8601 time of the export (UTC) |
| `generator` | `name` (`explayouts_core`) and `version` of the extension that wrote it |
| `source` | `site_name`, `site_url`, `exponential_version`, `database` of the exporting installation |
| `selection` | What was chosen: `layouts`, `shared` (`all`, `none` or a list of identifiers), `rules` (`none`, `selected`, `all`), `drafts` |
| `locale` | `main` and `translations` of the layout content. Layouts are single-language in this version (`eng`); block parameter values are carried as stored |
| `counts` | `layouts`, `shared_layouts`, `drafts`, `zones`, `linked_zones`, `blocks`, `parameters`, `collections`, `items`, `queries`, `rules`, `targets`, `conditions`, `node_references`, `object_references`. A reader checks `layouts`, `blocks` and `rules` |
| `files` | For each of the three documents: `sha256` (hex) and `bytes`. A reader checks every checksum |

### layouts.json

`{ "layouts": [ layout, ... ] }`, shared layouts first, then by identifier, the published row of an identifier before its
draft.

layout:

| Key | Meaning |
|-----|---------|
| `id` | The row id on the exporting installation (information only; imports never use it) |
| `identifier` | `[A-Za-z0-9_][A-Za-z0-9_.-]*`, unique per status in the file |
| `name`, `layout_type` | Strings |
| `shared` | `true` for a shared layout |
| `status` | `published` or `draft` (drafts only when the export asked for them) |
| `dependency` | `true` when the layout is in the file only because a chosen layout links a zone to it |
| `created`, `modified` | Unix times (information only) |
| `zones` | List of zones, one per identifier |

zone: `identifier`, `position`, `link` (`null`, or `{ "layout": <identifier of a published layout in the file>, "zone":
<zone identifier> }`), `blocks` (top-level blocks in order).

block: `definition_identifier` (may be empty), `name`, `view_type`, `item_view_type`, `position`, `placeholder`,
`parameters` (name to text value), `parameter_refs` (parameter name to reference, for parameters that hold a node id:
`parent_node_id`, `parent_location_id`, `location_id`, `node_id`), `collections`, `children` (nested blocks).

collection: `collection_type`, `offset`, `limit`, `query` (`null` or `{ "query_type", "parameters": <the stored JSON
text>, "refs": { "parent_location_id": "node:89", "topic_content_id": "object:5" } }`), `items`.

item: `position`, `value_type`, `item_type`, `value_id`, `ref` (`node:<id>` for `ez_location`, `object:<id>` for
`ez_content`, otherwise `null`).

### rules.json

`{ "rules": [ rule, ... ] }`. rule: `id` (information only), `layout` (identifier of a published layout in the file),
`priority`, `enabled`, `targets` (`type`, `value`, `ref`: `node:<id>` for numeric `node` and `subtree` targets),
`conditions` (`type`, `value`).

### references.json

`{ "node": { "<id>": { "remote_id", "path" } }, "object": { "<id>": { "remote_id" } } }`: every node and object a
reference names, with its remote id on the exporting installation (`null` when it did not exist there).

Export
------

- A selection names layouts and shared layouts by id or identifier, or `all`. Only published layouts unless drafts are
  asked for.
- Every zone link (`expLayoutsZone::isLinked()`: `linked_layout_id` and `linked_zone_identifier`) is written by the
  linked layout's identifier and checked with `expLayoutsZone::resolveLinkedSource()`; the linked layout is exported
  too, followed through chains. A link that leads nowhere is left out with a warning.
- Several zone rows with one identifier (damage from older copies) are exported as one zone, merged the way
  `expLayoutsCoreLayoutService::copy()` merges them, with a warning.
- Rules: none, those of the chosen layouts, or all (their layouts come along). Rules of layouts that are not
  published, or that point at no layout, are left out with a warning.

Import
------

1. **Validate**: the manifest (format, version), every checksum, the schema (`expLayoutsCoreTransferFormat::validateDocuments()`),
   the counts. Nothing is compared before the file is valid.
2. **Plan** (`expLayoutsCoreTransferDiff::plan()`): the file is compared with the same documents exported from this
   installation, by identifier and status for layouts and by layout and targets for rules. Node and object ids are
   compared by remote id. Each item is `new`, `identical`, `changed` or `conflicting`:
   - a layout conflicts when its layout type or shared flag differs, or a draft of it is open here;
   - a rule conflicts when the same targets map to another layout here.
   `only` limits the import to some layouts; the layouts they link to come along.
3. **Strategy** (`expLayoutsCoreTransferDiff::action()`), global or per item (plan key):
   - `new` items are created (unless their item says `skip`), in the status they have in the file;
   - `skip` keeps what is here;
   - `overwrite` writes the file's content into a draft of the layout (the existing draft, or a new one); it is
     published only when the import is asked to publish. A published layout keeps its row id, so links and rules to it
     stay. A rule is updated (priority, enabled, conditions; a conflicting rule is pointed at the file's layout);
   - `copy` makes a copy with `expLayoutsCoreLayoutService::copy()` and replaces its content with the file's, as a draft
     unless the import publishes. A copied rule is created disabled, and only when its own item asks for it: the global
     `copy` does not copy rules;
   - layouts in the file only as a dependency keep the version here unless their own item names a strategy.
4. **References**: ids are mapped by remote id. References without a match are reported; `unmapped=drop` (default)
   leaves out the items, sets query parameters to `null`, empties node parameters and leaves out rules with such a
   target; `keep` keeps the file's ids; `fail` writes nothing.
5. **Write**: one database transaction. Layouts that are linked to are written first; every zone link is made by the
   linked layout's identifier and checked to reach a zone. Any error rolls everything back and is reported.
6. **After the commit**: audit events (`data.explayouts_core.import`, one `data.explayouts_core.import.item` per written
   item; exports `data.explayouts_core.export`), and only the resolver cache entries that name an affected layout or
   rule are removed (plus the "no rule matched" entries when rules were written). When a layout was published or a
   rule written, every page of the page cache is purged (tag `ez-all`, as a write in the layout editor does; report
   `page_cache_purged`), on the command line too: the pages showed the old layout until the cache was cleared by hand.

Tests
-----

- `php vendor/bin/phpunit -c extension/explayouts_core/phpunit.xml.dist`: format, checksums, version, schema, diff,
  strategies, id mapping, the selective cache clear and the page cache purge, without a database.
- `php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscoretransferroundtriptest.php`: copies the site's
  layout tables into a throwaway SQLite database, exports everything, imports it into a fresh one with other node and
  object ids, compares both row by row by natural key, then checks a dry run (all identical), a copy, an overwrite, a
  rollback and unmapped references. The site's database is only read. It ends with exit code 0 when every check
  passes and 1 when one fails (ezexec gives 1 for any return value of a script other than 1, so the script returns 1
  for a pass), so a shell or CI step can rely on it.

The PHPUnit tests carry their metadata both as docblock annotations and as attributes: they run under PHPUnit 9, the
last PHPUnit for PHP 8.0, as under PHPUnit 10 and later. The configuration names no cache directory, so PHPUnit 9 reads
it without a warning.

Format version 2
----------------

The code reads every version from 1 up to 3 and writes version 2, or 3 when the file has something only version 3 has a place for. A file of a newer version is refused.

Version 2 adds two things to `layouts.json`:

- `main_language` on a layout: the language code of the stored block parameter values.
- `translations` on a block: `{ "<language>": { "<parameter>": { "value", "source_hash", "outdated" } } }`. A text field of a list parameter is named `<parameter>.<field>`, for example `items.title`. `counts` of the manifest gains `translations`.

A language code matches `[A-Za-z0-9@_-]{1,20}`; anything else makes the file invalid.

Format version 3
----------------

Version 3 adds the settings of explayouts 1.6 to `layouts.json`, each only when it is not the default:

- on a block: `config` (visibility and page cache, see `doc/USAGE.md` of `explayouts`), `always_available` and `translatable` (`false`).
- on a collection item: `view_type` and `config` (visibility).

A file is version 3 only when a block or an item has one of them, so an installation without these settings refuses the
file instead of showing a block that is hidden. `description` on a layout does not raise the version: an older
installation leaves it out. A file without `description` keeps the description of the layout it overwrites.

## Importing

- A version 1 file has neither; the layout then keeps (or, when new, gets) the main language of the site and has no translations. It is not shown as different for that reason in the dry-run.
- **Overwrite** and **copy** replace the blocks of the target layout with those of the file, and with the blocks their translations. Overwriting or copying from a version 1 file therefore drops the translations the existing layout had, because the file has none to put back.
- A language in the file that the site has no content language for is imported all the same and is reported as `unknown_languages` in the import report (a warning in the transfer service result). Such translations are kept; they are not shown until the language exists.
- Translations are written through `expLayoutsTranslationTransfer` of `explayouts`, in the same transaction as the rest of the import.

The older `expLayoutsExporter` / `expLayoutsImporter` JSON of `explayouts` follows the same rule: version 2 carries `main_language` and `translations`, versions 1 and 2 are read, the settings of version 3 are carried without a new version number (an older importer ignores them; what it imports is a draft), and the layout editor's export (`"version": 2`) is read as well.
