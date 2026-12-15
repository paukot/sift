# No Fluff Jobs fixtures

Minimal synthetic HTML fixtures derived from the 2026-12-11 public SSR list
captures in `storage/app/research/` (`nfj-list-php.html`, `nfj-list-php-p2.html`).
All structural elements (`nfj-search-results`, `nfj-postings-list`,
`a[nfj-postings-item]`, `data-cy` attributes, `Preceding-sibling::span` company
element, `"Mogą Cię też zainteresować"` recommendations boundary, NBSP
`\u00A0` separators, and en-dash `–` salary ranges) preserve real markup while
replacing company names, titles, and logos with short synthetic entries.
