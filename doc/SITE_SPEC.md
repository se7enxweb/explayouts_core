# The site spec: a whole site from one file

A site spec is one JSON document that describes a site: a **content tree** of existing content classes, the
**layouts** of the site (each one a [layout spec](SPEC.md)), the **rules** that show them on pages, and a few **site
settings**. `./console exp:layouts:spec` checks it, shows what it would change, applies it and turns an existing site
back into one.

You can write a site spec by hand, generate it with a script, export it from another site, or let an assistant write
it. Exponential checks and applies every spec the same way, whoever wrote it. No part of it needs an AI provider.

- Format name: `exponential-site-spec`, version `1`.
- JSON Schema: [`share/spec/site-spec-1.schema.json`](../share/spec/site-spec-1.schema.json).
- Example: [`share/spec/site-examples/community-garden.json`](../share/spec/site-examples/community-garden.json).
- Service: `expLayoutsCoreSiteSpecService` (see [For developers](#for-developers)).

## In five commands

```bash
./console exp:layouts:spec validate garden.json            # check it, change nothing
./console exp:layouts:spec plan garden.json --publish      # what a run with --publish would do, change nothing
./console exp:layouts:spec apply garden.json               # drafts first
./console exp:layouts:spec apply garden.json --publish     # publish content and layouts, enable rules
./console exp:layouts:spec export site --site=garden > garden.json
```

Every command takes `--json` for an answer a script can read. Exit codes: `0` done (also when some steps wait for
`--publish`), `1` refused or failed, `2` usage error.

## A first site

```json
{
    "format": "exponential-site-spec",
    "version": 1,
    "site": { "identifier": "garden", "name": "Community garden" },
    "content": {
        "parent": 2,
        "items": [
            { "id": "garden", "class": "folder", "fields": { "name": "Community garden" }, "children": [
                { "id": "news", "class": "folder", "fields": { "name": "News" } }
            ] }
        ]
    },
    "layouts": [
        {
            "layout": { "identifier": "garden_home", "name": "Garden home", "type": "layout_1" },
            "zones": { "main": { "blocks": [
                { "type": "title", "parameters": { "title": "Welcome" } },
                { "type": "list", "collection": { "type": "dynamic", "limit": 6,
                  "query": { "type": "exponential_content_search", "parameters": { "parent_location_id": "@news" } } } }
            ] } }
        }
    ],
    "rules": [
        { "layout": "garden_home", "targets": [ { "type": "node", "value": "@garden" } ], "priority": 10 }
    ]
}
```

`"@news"` is the node of the item `news`: content items name each other with `@<item id>` wherever a node or an
object is taken.

## The document

| Key | Required | Meaning |
|---|---|---|
| `format` | yes | always `"exponential-site-spec"` |
| `version` | yes | always `1` (a number). A later version is refused, never guessed at. |
| `site` | yes | `identifier` (1-40 lower-case letters, digits, `_`, `-`) and `name` |
| `content` | no | `parent` and `items` |
| `layouts` | no | a list of layout specs |
| `rules` | no | a list of rules |
| `settings` | no | site settings |

### content

| Key | Meaning |
|---|---|
| `parent` | where the top items go: a node id (default `2`, the top of the content tree) or `{ "remote_id": "..." }` of published content |
| `items` | the top items |

An item:

| Key | Meaning |
|---|---|
| `id` | required; 1-50 letters, digits, `_` or `-`; unique in the spec; others name it as `@<id>` |
| `class` | required; an existing content class. `user` and `user_group` are refused (`[SiteSpecSettings] DeniedClasses[]`): accounts are made through the user administration. |
| `remote_id` | the remote id of the content. Default: `site-spec-<site identifier>-<id>`. This is how the next run finds the content again. |
| `fields` | field identifier => value (see below). Every required field of the class must be given. |
| `children` | items below this one; only for container classes |

Field values, by datatype:

| Datatype | Write | Example |
|---|---|---|
| ezstring | one line of plain text | `"Community garden"` |
| eztext | plain text, line breaks allowed | `"Line one\nLine two"` |
| ezxmltext | HTML, cleaned through an allowlist (see below) | `"<p>Forty <strong>beds</strong>.</p>"` |
| ezinteger, ezfloat | a number | `4`, `2.5` |
| ezboolean | `true` / `false` | `true` |
| ezemail | an address | `"beds@example.org"` |
| ezurl | an address, `{ "url", "text" }` or `"<address>\|<text>"` | `{ "url": "https://example.org", "text": "Example" }` |
| ezkeyword | a list, or text with commas | `[ "spring", "workshops" ]` |
| ezdate | `YYYY-MM-DD` or Unix time | `"2026-04-01"` |
| ezdatetime | `YYYY-MM-DDTHH:MM[:SS][+HH:MM]` or Unix time | `"2026-04-01T10:00:00+02:00"` |
| ezselection | an option name, or a list of names for a multiple selection | `"Red"` |

Fields of other datatypes (images, relations, files, ...) are not set by a site spec; a value for one is an error,
and `export` leaves them out with a warning. Add images and relations in the administration interface after the
site is built.

Rich text (ezxmltext) keeps: paragraphs and line breaks, headings `h2`-`h6` (stored as nested sections), `strong`,
`em`, `u`, links (`https:`, `http:`, `mailto:`, `tel:`, paths and anchors), lists, tables, quotes and `pre`. Scripts,
styles, frames, forms, event handlers and unsafe links are removed, with the warning `rich_text_cleaned`; other
elements keep their text (`rich_text_simplified`).

### layouts

Each entry is a [layout spec](SPEC.md). `format` and `version` may be left out; `layout.identifier` is required, and
`layout.type` for a layout that does not exist yet. A block parameter that takes a node, a collection item and a
query parameter such as `parent_location_id` may name a content item: `"@news"`.

A shared layout of the spec (`"shared": true`) may be linked by the other layouts of the spec; it is applied first.

### rules

| Key | Meaning |
|---|---|
| `layout` | a layout of the spec or of the site |
| `targets` | which pages: `{ "type": "node", "value": "@garden" }`, `subtree`, `path_prefix`, ... (`exp:layouts:types` lists the types). For `node` and `subtree` the value is a node id or `@<item id>`. |
| `conditions` | optional, e.g. `{ "type": "siteaccess", "value": "site" }` |
| `priority` | optional whole number; higher wins |
| `enabled` | default `true` (see "Draft first") |

A rule is the same rule on the next run when it has the same layout and the same targets.

### settings

Written to `settings/siteaccess/<siteaccess>/site.ini.append.php` of the siteaccess given with `--siteaccess`, only
by a run with `--publish`. A spec sets only these, as one line of plain text each:

| Key | site.ini |
|---|---|
| `site_name` | `[SiteSettings] SiteName` |
| `meta_description`, `meta_keywords`, `meta_author`, `meta_copyright` | `[SiteSettings] MetaDataArray[...]` |

## How a spec is applied

1. **Checked first.** The whole spec is validated against the installation: classes and fields, every value,
   references, the layouts (through the layout spec validator), rules and settings. A spec with an error changes
   nothing, and every error is listed with a JSON pointer into the spec (`/content/items/0/fields/name`).
2. **Content**, top down. Each item is found by its remote id: missing ones are created, changed ones get a new
   version, equal ones are left alone.
3. **Layouts**, shared layouts first: each one is written to its draft through the layout spec service (created when
   it does not exist), with the references replaced by the real node and object ids.
4. **Rules**: a rule with the same layout and targets is updated when its conditions, priority or state differ;
   otherwise a rule is created.
5. **Settings** of `--siteaccess`.

### Draft first

| | without `--publish` | with `--publish` |
|---|---|---|
| Content | a draft (a new version for existing content) | published |
| A child of a new item | waits: its parent has no node yet | created and published |
| Layouts | the layout's draft | the draft, then published |
| A layout that names new content | waits | written and published |
| New rules | created disabled | created as `enabled` says (default on) |
| Existing rules | left on or off as they are | switched as `enabled` says |
| Settings | wait | written |

"Waits" is not an error: the run says what waits and why, and the run with `--publish` does it. A typical review:

```bash
./console exp:layouts:spec apply site.json                # drafts: look at them in the administration interface
./console exp:layouts:spec plan site.json --publish       # what will go live
./console exp:layouts:spec apply site.json --publish
```

### Idempotent and additive

- Applying the same spec twice changes nothing the second time; `plan` then shows every step as `unchanged`.
- Content, layouts and rules the spec does not name are never changed or removed. Removing an item from the spec does
  not remove the content: remove it in the administration interface.
- A step that fails while writing stops the run. What was written before it stays (each step is complete on its
  own); fix the cause and apply the spec again: it continues where it stopped.
- A run with `--publish` publishes a layout's draft after writing the spec's zones into it. A draft someone started
  in the layout editor is published together with it; look at `plan` first.

## Who writes: the security model

- **A named user.** `apply` runs as the user of `--as=<login>` (default `admin`), and that user's policies are
  checked as in the administration interface: content create and edit on the parent, `explayouts_ui_api/edit` for
  layouts and rules. A disabled user is refused. Every new version has that user as its creator.
- **Allowlists, not trust.** Every text value is checked: plain text takes no markup and no control characters, rich
  text goes through an allowlist, links take `http`, `https`, `mailto`, `tel`, paths and anchors only, raw HTML blocks
  are refused unless the administrator allows them (`[SpecSettings] AllowRawHtml`). Settings are limited to the five
  keys above. User accounts are never made from a spec.
- **Limits** (`[SiteSpecSettings]` of `explayouts.ini`): `MaxSpecBytes` (4 MiB), `MaxItems` (1000), `MaxDepth` (10),
  `MaxFieldBytes` (256 KiB), `MaxLayouts` (50), `MaxRules` (200), plus the layout spec's own limits.
- **Logged.** Every change is a line in `var/log/site-spec.log` (channel, user, site, step) and the audit event
  `data.explayouts_core.site_spec.apply`; the content and layout services record their own events and history for
  each single change.
- **Drafts first.** Without `--publish` nothing goes live.

## Export: from a site to a spec

```bash
./console exp:layouts:spec export site --site=garden > garden.json      # everything below node 2
./console exp:layouts:spec export 61 --site=garden > garden.json        # node 61 and its subtree
```

The export holds the content (supported fields only; the rest are named in warnings on standard error), the layouts
(all of them for `site`; for a subtree the layouts with a rule on one of its nodes, and the shared layouts they link)
and their rules, with node and object ids of the exported content written as `@<item id>`. With `--siteaccess` it
holds that siteaccess's settings too. Content keeps its remote id, so applying the export to the same site changes
nothing, and applying it to another site builds the same tree there.

## In an installation

The 7x and CJW site package installers apply a site spec right after the installation when one is given (the
installers' documentation says how). Without one, they install as before.

## For developers

```php
$service = new expLayoutsCoreSiteSpecService( array( 'user' => eZUser::fetchByName( 'admin' ), 'channel' => 'cli', 'siteaccess' => 'site' ) );
$check  = $service->validate( $json );                           // ok, errors, warnings, counts, site (normalised)
$plan   = $service->plan( $json, array( 'publish' => true ) );   // ok, actions, counts; writes nothing
$result = $service->apply( $json, array( 'publish' => true ) );  // the same, written
$export = $service->export( 'site', array( 'site' => 'garden' ) ); // ok, spec, warnings, counts
```

Every action is `{ kind: content|layout|rule|settings, id, action: create|update|publish|unchanged|waits|failed,
detail, ... }`. Content actions carry the field `diff` of the content service, layout actions the `diff` of the layout
spec service.

The classes without a database are usable on their own: `expLayoutsCoreSiteSpecValidator` (a catalog and callables
in, the normalised spec out), `expLayoutsCoreSiteSpecFormat` (references) and `expLayoutsCoreSiteSpecXmlText`
(HTML to the ezxmltext XML and back).

### Errors

`invalid_json`, `invalid_spec`, `spec_too_large`, `format_unknown`, `version_unsupported`, `unknown_property`,
`invalid_type`, `invalid_identifier`, `duplicate_item`, `unknown_class`, `class_not_allowed`, `not_a_container`,
`too_deep`, `too_many_items`, `unknown_field`, `unsupported_datatype`, `required_field_missing`,
`invalid_field_value`, `value_too_long`, `markup_not_allowed`, `unsafe_url`, `node_not_found`, `unknown_reference`,
`duplicate_layout`, `too_many_layouts`, `unknown_layout`, `unknown_rule_type`, `rule_without_target`,
`duplicate_rule`, `too_many_rules`, `unknown_setting`, and every error of the layout spec ([SPEC.md](SPEC.md)) with
the path into the site spec.

### Tests

- Without a database (CI): `php vendor/bin/phpunit -c extension/explayouts_core/phpunit.xml.dist` runs the site spec
  validator, schema and rich text tests with the others.
- With the kernel, on a throwaway SQLite database (the site's database is never opened):
  `php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscoresitespectest.php`.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
