# The layout spec, version 1

A layout spec is a JSON document that says what the zones of one layout hold: which blocks, in which order, with
which parameters, collections and links to shared layouts. You write it by hand, generate it with a script, or let
an assistant write it; Exponential checks every spec the same way and writes it to the layout's **draft** only.
Publishing stays your decision in the layout editor.

- Format name: `exponential-layouts-spec`, version `1`.
- JSON Schema: [`share/spec/layout-spec-1.schema.json`](../share/spec/layout-spec-1.schema.json)
  (`./console exp:layouts:schema` prints it).
- Which block types, view types, parameters and query types exist depends on your installation:
  `./console exp:layouts:blocks` lists them, `--json` with the JSON Schema of each block.
- Examples: [`share/spec/examples/`](../share/spec/examples/).
- The service and the console commands that read and apply specs: [SPEC_SERVICE.md](SPEC_SERVICE.md).

## A first spec

```json
{
    "format": "exponential-layouts-spec",
    "version": 1,
    "layout": { "identifier": "spring_landing", "name": "Spring landing page", "type": "layout_1" },
    "zones": {
        "main": {
            "blocks": [
                { "type": "title", "parameters": { "title": "Spring at the garden" } },
                { "type": "rich_text", "parameters": { "content": "<p>Three workshops and a <strong>plant swap</strong>.</p>" } }
            ]
        }
    }
}
```

```bash
./console exp:layouts:validate spring.json                  # check it, change nothing
./console exp:layouts:apply --create spring.json            # create the layout as a draft
./console exp:layouts:get spring_landing                    # read it back
```

Then open the layout in the layout editor, look at the draft and publish it.

## The document

| Key | Required | Meaning |
|---|---|---|
| `format` | yes | always `"exponential-layouts-spec"` |
| `version` | yes | always `1` (a number). A later version is refused, never guessed at. |
| `layout` | no | `identifier`, `name`, `type`, `shared` (see below) |
| `zones` | no | zone identifier => zone |

### layout

| Key | Meaning |
|---|---|
| `identifier` | 1-255 letters, digits, `_`, `.` or `-`. Required to create a layout; when you apply a spec to an existing layout it may be left out, and if given it must be that layout's identifier. |
| `name` | plain text, at most 255 characters |
| `type` | a layout type (`exp:layouts:types`). Required to create a layout. On an existing layout the type may change to another type of the same group; a zone the new type does not have must be empty first. |
| `shared` | `true` to create a shared layout. Whether an existing layout is shared is changed in the editor only. |

### zones

Each key is a zone of the layout type. **A zone you list gets exactly what the spec says; a zone you do not list
keeps what it holds.** To empty a zone, list it with `"blocks": []`.

| Key | Meaning |
|---|---|
| `blocks` | the blocks of the zone, in order |
| `link` | `{ "layout": "<shared layout>", "zone": "<zone>" }`: the zone shows the blocks of a zone of a **published shared layout** instead of its own (it then has no blocks). `null` removes the link. Only shared layouts of the same group (site, mail) can be linked; a layout cannot link to itself. |

### blocks

| Key | Meaning |
|---|---|
| `type` | the block type (`exp:layouts:blocks`), required |
| `name` | the label the editor shows (plain text) |
| `view_type` | one of the block type's view types; the first one when left out |
| `item_view_type` | one of the block type's item view types, or `""` |
| `display` | visibility, page cache and languages, only when not the default: `config` (`visibility`, `http_cache`, see `doc/USAGE.md` of explayouts), `always_available` (`false`: hidden in languages without a translation), `translatable` (`false`: the main text everywhere). Without `display` a block has the defaults: a spec that leaves out the `display` of a hidden block shows it, and the diff says so |
| `parameters` | parameter => value (see below) |
| `collection` | the block's collection (see below); `collections` (a list) for the rare block with more than one |
| `placeholders` | for a container block (two columns, ...): placeholder => list of blocks |
| `legacy_parameters` | stored parameters the block type no longer declares; `exp:layouts:get` shows them so a spec read from a layout can be written back unchanged. Plain text only. |

### parameters

Every parameter is stored as text. Write values the natural way or as the stored text, both are accepted:

| Parameter type | Accepted | Stored |
|---|---|---|
| text (string, text, textarea) | text, numbers | the text |
| checkbox, compound checkbox | `true`/`false`, `1`/`0`, `"1"`/`"0"` | `"1"` / `"0"` |
| integer | `12` or `"12"`, within the block's minimum and maximum | `"12"` |
| select | one of the options (the keys) | the key |
| multiselect | a list of options | JSON list |
| browse (a node) | a node id that exists and you may read, or `""` | the id |

Compound parameters are stored flat: the "Use link" switch is `use_link`, its children `link`, `link:link_type`,
`link:link_suffix`, `link:new_window`. `exp:layouts:blocks --json` shows each parameter's schema, its group
(`x-group`: content or design), its format (`x-format`) and its parent (`x-parent`).

What a value may contain depends on its format:

- **plain** (most text): no markup at all (`<` followed by a letter, `!`, `/` or `?`), no control characters.
  `Tom & Jerry < 3` is fine.
- **url** (`link`, `url`, `image_url`, every `..._url`): `https://`, `http://`, `mailto:`, `tel:`, a path (`/about`,
  `about/team`) or an anchor (`#top`). `javascript:`, `data:`, other schemes and `//host` are refused. A link whose
  `link:link_type` is `email` or `phone` holds the address or number itself.
- **rich-html** (`rich_text` content): HTML, cleaned through an allowlist (paragraphs, headings h2-h6, lists, links,
  emphasis, tables, quotes, code). Scripts, styles, frames, forms, event handlers, `style` and `class` attributes and
  unsafe links are removed, and the answer warns you (`rich_text_cleaned`).
- **raw-html** (`html` content): refused unless the administrator sets `[SpecSettings] AllowRawHtml=enabled`. Use a
  rich text block.

A value the layout holds already passes as it is, and so does a block that is exactly one of the layout's blocks:
reading a layout and applying the spec back changes nothing, even when it holds content written in the editor that
a spec could not set.

### collections

```json
{ "type": "manual", "limit": 3, "items": [ { "node": 42 }, { "object": 7 } ] }
{ "type": "dynamic", "offset": 0, "limit": 6, "query": { "type": "children", "parameters": { "parent_location_id": 2 } } }
```

| Key | Meaning |
|---|---|
| `type` | `manual` (the items you list) or `dynamic` (a query) |
| `offset`, `limit` | whole numbers; `limit` at most `[SpecSettings] MaxCollectionItems` (100) |
| `items` | manual: `{ "node": <node id> }` or `{ "object": <content object id> }`; each must exist and be readable by you. An item may have a `view_type` and a `config` (`visibility`) of its own |
| `query` | dynamic: `type` is a query type (`exp:layouts:blocks --queries`), `parameters` its parameters; the ones you leave out get their defaults |

## Paths

The block commands address one block by its path: `main/0` is the first block of the zone `main`,
`main/2/left/0` the first block in the placeholder `left` of the third block of `main`. When adding, an index past
the end appends.

## Limits

| Setting (`[SpecSettings]`) | Default |
|---|---|
| `MaxSpecBytes` | 1048576 |
| `MaxBlocksPerApply` | 200 blocks in the zones one change lists |
| `MaxDepth` | 4 levels of nested blocks |
| `MaxParameterBytes` | 65536 per value |
| `MaxCollectionItems` | 100 |

## Errors

A spec with an error changes nothing. Every error has a `code`, a `path` (a JSON pointer into your spec, such as
`/zones/main/blocks/1/parameters/level`) and a `message`:

`invalid_json`, `invalid_spec`, `spec_too_large`, `format_unknown`, `version_unsupported`, `unknown_property`,
`invalid_type`, `invalid_identifier`, `identifier_mismatch`, `invalid_name`, `unknown_layout_type`,
`group_not_allowed`, `group_mismatch`, `shared_change_not_allowed`, `unknown_zone`, `zone_linked_has_blocks`,
`link_self`, `link_target_unknown`, `link_group_mismatch`, `link_zone_unknown`, `unknown_block_type`,
`block_not_in_group`, `unknown_view_type`, `unknown_item_view_type`, `not_a_container`, `unknown_placeholder`,
`too_deep`, `too_many_blocks`, `unknown_parameter`, `not_legacy`, `invalid_parameter_value`, `parameter_too_long`,
`markup_not_allowed`, `raw_html_not_allowed`, `unsafe_url`, `node_not_found`, `object_not_found`,
`unknown_collection_type`, `invalid_collection_value`, `too_many_items`, `query_on_manual`, `query_missing`,
`unknown_query_type`, `unknown_query_parameter`, `type_change_drops_blocks`.

Warnings (the spec is written): `rich_text_cleaned`, `collection_unused` (a collection on a block type that shows
none).

## Versioning

The format is versioned on its own. A change that a version 1 reader could misread gets version 2; this code then
reads both. Fields are never given a second meaning within a version.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
