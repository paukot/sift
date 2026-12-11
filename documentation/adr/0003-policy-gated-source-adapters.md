# ADR-0003: Policy-gated source adapters

- Status: Accepted
- Date: 2026-12-11

## Context

The five target job boards differ in public routes, robots directives, content signals, retention rights, and technical behavior. These can change independently. A technically reachable endpoint is not necessarily authorized for automated collection, retention, republication, or AI processing.

## Decision

Every source uses an independent adapter and immutable, effective-dated policy. The application checks policy before acquisition, storage, display/export, and third-party AI use.

Acquisition preference is:

1. documented API/partner feed;
2. official feed or sitemap;
3. user-authorized export/email/link;
4. permitted low-rate public HTTP;
5. permitted Playwright fallback;
6. disabled/manual source.

The system stops on access denial, login requirement, CAPTCHA, expired policy, or prohibited path. It does not use anti-bot evasion.

A failed/blocked source run cannot mark listings missing or removed.

## Consequences

### Positive

- Legal and operational decisions are auditable.
- One source can be disabled or deleted independently.
- Adapters can change without contaminating domain logic.
- Runtime enforcement limits mistakes by contributors or agents.
- Source outages cannot create false market collapse or mass expiration.

### Negative

- Source onboarding takes longer than writing a parser alone.
- Some desired sources may remain unavailable.
- Policies and terms need periodic human review.
- Minimal metadata may limit summaries or analytics for restricted sources.

## Alternatives considered

- One generic scraper: rejected because source behavior and rights differ.
- Browser automation for every source: rejected as fragile, costly, and risky.
- Trust adapters to follow written notes: rejected; enforcement must exist in code.
- Treat personal use as automatic permission: rejected.

## Revisit when

A source provides a stable official API/contract. Update the source policy and adapter; the general policy-gate decision remains.

References:

- [No Fluff Jobs robots.txt](https://nofluffjobs.com/robots.txt)
- [Just Join IT robots.txt](https://justjoin.it/robots.txt)
- [the:protocol robots.txt](https://theprotocol.it/robots.txt)
- [Bulldogjob robots.txt](https://bulldogjob.pl/robots.txt)
- [Pracuj.pl robots.txt](https://www.pracuj.pl/robots.txt)

External content was rephrased for licensing compliance.
