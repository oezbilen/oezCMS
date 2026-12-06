# 0021. Address media by public id and a descriptive name

* Status: Proposed
* Date: 2026-11-27

## Context

Search engines take an image's file name as a hint to what it shows. Google's guidance for
images:

* It prefers a short, descriptive name such as `black-kitten.jpg` to `IMG00023.JPG`.
* It asks for translated file names where images are localised.
* It expects the extension to match the file type.
* It asks that an image is always referenced by the same URL, so that it can be cached and
  reused.

On disk a file has no name of its own. It is stored under its hash, without an extension
([0016](0016-store-media-files-under-their-content-hash.md)). The name a client sent is
kept as display text and never used in a path. An entry has a `public_id` that does not
change ([0004](0004-size-surrogate-keys-to-the-table.md)) and texts per locale
([0018](0018-keep-media-texts-per-locale.md)).

Delivery belongs to phase 6. The URL decides which columns phase 2 has to provide, though,
and the schema is easier to change now than once it holds data.

## Decision

A media entry is delivered under

```
/media/<public_id>/<slug>.<extension>
```

* `public_id` identifies the entry. It is the only part the application looks up.
* `slug` describes the content for readers and search engines. It consists of lower-case
  ASCII letters and digits in groups joined by single hyphens, at most 100 characters. A
  slug therefore never holds a separator, a dot or anything that needs encoding.
* `extension` belongs to the detected type and is a column of `media_types`: `jpg`, `png`,
  `webp`, `avif`, `gif` and `pdf`. The client's file name plays no part.

Slugs are kept per locale in `media_texts`, next to title and alt text, and are read along
the same fallback chain. `media` holds a slug of its own as the last step of that chain, so
every entry has one, even before it has any texts.

The library proposes a slug from the title, or from the original name when there is no
title, transliterated to ASCII. An editor may change it.

A slug is not unique; the public id is. A request is served when its slug is the entry's
own or the current slug of one of its locales and its extension is the entry's. Any other
request is answered with a permanent redirect to the entry's own slug. A renamed image
therefore keeps its links, and no table of former slugs is needed. Each page links the slug
of its own locale, so within one language an image has one URL.

## Alternatives considered

* **The slug alone, `/media/<slug>.<extension>`.** Shorter, but slugs would have to be
  unique across the library, and every rename would need a stored redirect from the former
  slug.
* **The hash in the URL.** The URL would change whenever an entry gets a new file, and a
  hash says nothing about the content.
* **One slug per entry.** Simpler, and one URL in every language, but Google asks for
  translated file names, and the texts are kept per locale already.
* **Slugs in their own script.** Cyrillic locales would get names in Cyrillic, but
  percent-encoded such a URL becomes long and unreadable when copied, and letters that look
  alike in two scripts would let one link pass for another. Transliteration gives readable
  names in every locale.
* **The original file name.** The client chose it. It is often `IMG_0023.JPG`, and it may
  name a person or a place that nobody meant to publish.

## Consequences

* `media_types` gains an extension, `media` a required slug and `media_texts` an optional
  slug.
* Proposing a slug needs transliteration. `ext-intl` joins `require` in the change that
  first calls it.
* An entry that gets a new file keeps its URL. Delivery therefore sends the hash as a strong
  `ETag` and lets caches revalidate, rather than marking the URL as immutable.
* An image sitemap, `ImageObject` markup and `og:image` in phase 6 build on this URL and on
  the width and height stored with each file.
