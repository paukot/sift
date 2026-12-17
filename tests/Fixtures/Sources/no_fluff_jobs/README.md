# No Fluff Jobs fixtures

Minimal synthetic HTML fixtures derived from the 2026-12-11 public SSR list
captures in `storage/app/research/` (`nfj-list-php.html`, `nfj-list-php-p2.html`).
All structural elements (`nfj-search-results`, `nfj-postings-list`,
`a[nfj-postings-item]`, `data-cy` attributes, `Preceding-sibling::span` company
element, `"Mogą Cię też zainteresować"` recommendations boundary, NBSP
`\u00A0` separators, and en-dash `–` salary ranges) preserve real markup while
replacing company names, titles, and logos with short synthetic entries.

Offer pages (shape of the 2026-12-17 offer-page capture, synthetic values):

- `offer-full.html`: the `serverApp-state` `/posting/` entry of
  `senior-php-developer-northwind-remote`, with two seniority levels, a salary per
  contract type, a Remote place, two cities, a province-only place, remote days,
  requirements, daily tasks and the company text.
- `offer-description-only.html`: a valid offer page that adds only a description,
  so tests that read list cards keep the card's values (see
  `Tests\Support\SourceDetailPages`).
