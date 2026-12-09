# The content service: content for layouts, draft first

`expLayoutsCoreContentService` creates and changes the content objects that layouts show (a landing page, its
articles, the folders of a new site) as **drafts**, publishes them in a separate step, and reads them back in the
same form. The console's site builder, the tron program "layouts" and your own code use it; none of them needs an
AI provider.

```php
$content = new expLayoutsCoreContentService( array( 'channel' => 'myext' ) );   // as the current user

$r = $content->put( array(
    'remote_id' => 'spring:about',               // the idempotency key: one object per remote id
    'class' => 'folder',
    'parent_node_id' => 2,                        // or parent_remote_id of a published object
    'fields' => array( 'name' => 'About us', 'short_name' => 'About' ),
), array( 'dry_run' => true ) );                  // the diff, nothing written

$r = $content->put( $item );                      // a draft: version 1, no node yet
$r = $content->publish( array( 'remote_id' => 'spring:about' ) );   // the content/publish operation
$r = $content->read( array( 'remote_id' => 'spring:about' ) );      // class, parent, fields as put() takes them
```

## Guarantees

- **Draft first.** `put()` writes a draft version; nothing is published unless `publish()` is called (or `put()` is
  given `publish`). `publish()` runs the kernel's content/publish operation as the user, so an approval workflow holds
  the version (`status: pending`) like any publish in the editor.
- **Policies of the user** the service runs as (the current user by default): creating needs content/create in the
  parent for the class and language, changing and publishing content/edit, reading content/read; another user's draft
  is not published. Content a user may not read answers like missing content. The console without `--login` trusts
  the shell account, as every console command does.
- **Idempotent by remote id.** Values the object holds already (the user's open draft, else the published version)
  write nothing (`action: unchanged`); an open draft of the same user is changed in place, not stacked.
- **Checked input** (`expLayoutsCoreContentFields`, no database): unknown and required fields, lengths, selection
  options, plain text without markup, safe links, numbers, dates. Rich text (ezxmltext) is HTML, cleaned through an
  allowlist and converted with `expLayoutsCoreSiteSpecXmlText`.
- **Dry runs** run every check and answer the diff; nothing is written, no link is registered.
- **All or nothing**: a draft is written in one transaction. **Audited**: `data.explayouts_core.content.change`.

## Fields

| Datatype | Value |
|---|---|
| ezstring | one line of plain text, within the field's length |
| eztext, ezkeyword | plain text; keywords comma separated |
| ezxmltext | HTML (paragraphs, headings, lists, links, emphasis, tables, quotes, code) |
| ezinteger, ezfloat | a number |
| ezboolean | true, false, 1, 0 |
| ezurl | `https://...` or `https://...\|link text` |
| ezemail | an address |
| ezselection | an option name, or a list for a multiple selection |
| ezdate, ezdatetime | `2026-12-09`, `2026-12-09T10:00:00Z` or a Unix time |

Other datatypes (images, files, relations, ...) are refused; `read()` lists them in `skipped`. `classCatalog()`
describes the fields of classes for whoever writes the values.

## Answers

`put()`: `ok`, `action` (created, updated, unchanged), `dry_run`, `remote_id`, `object_id` (null in a dry run of a
create), `node_id` (null until published), `version`, `published`, `status` (draft, published, pending), `diff` (list
of `field`, `from`, `to`), `warnings`. `publish()`: `ok`, `object_id`, `version`, `node_id`, `status`, or
`unchanged`. Error codes: `access_denied`, `invalid_item`, `parent_not_found`, `parent_not_published`,
`class_not_found`, `invalid_field`, `unknown_field`, `required_field`, `markup_not_allowed`, `unsafe_url`,
`not_found`, `write_failed`, `publish_failed`; input errors come with `errors` (`code`, `path`, `message`).

## Tests

- No database: `tests/ContentFieldsTest.php` (PHPUnit).
- Kernel: `php bin/php/ezexec.php extension/explayouts_core/tests/explayoutscorecontentservicetest.php` builds a
  throwaway SQLite database from the kernel's schema and clean data and proves drafts first, publish, idempotency,
  policies (administrator against anonymous), refused input and dry runs that write nothing.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
