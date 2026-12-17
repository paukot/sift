# Just Join IT fixtures

Minimal synthetic HTML and XML fixtures derived from the 2026-12-11 public captures
in `storage/app/research/` (`jji-sitemap-part0.xml`, `jji-detail.html`, `jji-detail2.html`).
All structural elements (`JobPosting` JSON-LD, header DOM around `<h1>`, four positional
chips, salary span pairs, and `data-testid` skill/language lists) match the real site
structure while replacing third-party prose and logos with short synthetic values.

`offer-expired.html` and `offer-no-jsonld-active.html` mirror what the site serves for an
expired offer (no JSON-LD, `isOfferActive: false` in the React flight payload) and for an
active offer whose JSON-LD is missing. Both carry a synthetic `"offer":{...}` object in a
`self.__next_f.push` chunk, with the description in a separate `b4:T<hex length>,<html>` row.
