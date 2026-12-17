# Bulldogjob fixtures

Minimal synthetic Next.js SSR fixtures derived from the 2026-12-11 public
capture `storage/app/research/bdj-list-php.html`. Preserves exact `__NEXT_DATA__`
`props.pageProps` keys (`jobs`, `totalCount`, `slugState`, `__APOLLO_STATE__`)
with synthetic job IDs, titles, companies, and cities.

Offer pages (shape of the 2026-12-17 offer-page capture, synthetic values):

- `offer-full.html`: the `__APOLLO_STATE__` `Job:100001` entry, with the level
  `medium`, three work modes, a Polish and a foreign city, contract flags, a salary
  per contract type and the `details`/`requirements`/`offer` HTML.
- `offer-description-only.html`: a valid offer page that adds only a description,
  so tests that read list entries keep the entry's values (see
  `Tests\Support\SourceDetailPages`).
