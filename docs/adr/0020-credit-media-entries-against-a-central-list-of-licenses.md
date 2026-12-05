# 0020. Credit media entries against a central list of licenses

* Status: Proposed
* Date: 2026-11-27

## Context

A site that shows someone else's image has to name who made it and the terms it is used
under. German copyright law gives the author the right to be named (§ 13 UrhG).

* Stock agencies require a credit line in their own wording.
* Creative Commons licenses require the title, the author, the source and the license,
  with a link to the license.

Sites usually collect these lines in an image credits list, often as part of the legal
notice (Impressum).

ADRs [0016](0016-store-media-files-under-their-content-hash.md) to
[0018](0018-keep-media-texts-per-locale.md) record what a file is and what it shows, but
not where it comes from. `media_files` is named by its content and never changes. `media`
is the editable entry that points at a file.

A library uses few licenses, and each of them for many entries. They come from a short,
widely known list, the Creative Commons set, plus the agreements with the agencies a site
buys from.

## Decision

### Credits on the entry

Credits are columns of `media`, the entry, and never of `media_files`. Every one of them is
optional, and each is either absent (`NULL`) or not blank:

| Column | Holds | Example |
|---|---|---|
| `creator` | The author, named the way they are to be credited | `Jane Doe` |
| `copyright_notice` | The credit line, in the exact wording a licensor requires | `© Jane Doe / Example Stock` |
| `source_name` | Where the file was obtained | an agency and its image number, or the site's own photograph |
| `source_url` | The page of the original | |
| `license_id` | The license the entry is used under | |

### Licenses in one table

Licenses are kept once, in `media_licenses`, and entries reference them by foreign key.
A row has:

* a code as its natural key ([0006](0006-reference-seed-rows-by-natural-key.md)), such as
  `cc-by-4.0`,
* the name shown in a credit, such as `CC BY 4.0`,
* the URL of the license text,
* whether the license requires attribution,
* whether it is active.

Names are proper names and are not translated.

A migration seeds CC0 1.0 and the six Creative Commons 4.0 licenses. The operator adds the
licenses of the site's own agencies, through the console first and through the
administration later. A media type limits which bytes are stored, so adding one goes
through a migration. A license only describes terms, so it is data like any other and needs
no migration.

### Rules in the database

The database holds these rules, as [0008](0008-keep-domain-rules-in-the-database.md) asks:

* An entry under a license that requires attribution must name a creator or carry a
  copyright notice.
* An inactive license cannot be newly assigned. Entries that already cite it keep it, just
  as stored files keep a deactivated type.
* While an entry cites a license, its attribution flag cannot change and the license cannot
  be deleted.
* `source_url` and a license URL use the `http` or `https` scheme (SEC-64).

### The credits list

The image credits list holds every entry that is not deleted and carries at least one
credit field. The library reads it in phase 2. The page that shows it comes with templating
in phase 6.

## Alternatives considered

* **The license as free text per entry.**
  * The same name and URL would be repeated for every image.
  * A typo would create a license of its own.
  * No query could tell which entries need attribution.
* **Licenses in PHP or the configuration.** A row cannot reference a constant. An operator
  also could not add the agreement with a new agency.
* **Credits per locale in `media_texts`.** Names, credit lines and URLs are not translated.
  The label before them, such as `Foto:`, is an interface string and belongs to the
  template.
* **Credits on `media_files`.**
  * A stored file never changes, so correcting a name would need a new file.
  * The same bytes may also be used under two licenses, a free copy and a bought one for
    instance.
* **A separate `media_credits` table.** It would hold at most one row per entry, so it adds
  a join to every read and gains nothing.
* **An expiry date per entry.** Some agency licenses end. Before delivery exists, though,
  nothing could act on the date. It can be added as a nullable column once something can.

## Consequences

* An image under an attribution license cannot be imported without its creator or a
  copyright notice. The credits list therefore never lacks a line that a license requires.
* The credits list covers every entry, used or not. Once content can reference media, it
  narrows to the entries in use.
* A license URL can be corrected later, and every entry follows. The attribution flag
  cannot be changed while entries cite the license, because they were checked against it.
* Phase 6 renders the URLs as links. The scheme check keeps `javascript:` and `data:` out
  of them, and template escaping (SEC-23) still applies.
