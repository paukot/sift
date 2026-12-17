# Pracuj.pl fixtures

Minimal synthetic Next.js SSR fixtures. List pages keep the `__NEXT_DATA__`
`dehydratedState` `jobOffers` query keys (`groupedOffers`, `pagination`,
`groupedOffersTotalCount`) with synthetic offers.

Offer pages (shape of the 2026-12-17 offer-page capture, synthetic values):

- `offer-full.html`: the `jobOffer` query of offer `9001001`, with two position
  levels, two contract types, two work modes by code, two workplaces whose
  location name is the city (the district is a separate field) and `textSections`.
- `offer-description-only.html`: a valid offer page that adds only `textSections`,
  so tests that read list entries keep the entry's values (see
  `Tests\Support\SourceDetailPages`).
