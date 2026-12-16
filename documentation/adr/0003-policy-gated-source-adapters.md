# ADR-0003: Policy-gated source adapters

- Status: Accepted; its restrictive parts superseded by [ADR-0011](0011-admin-controlled-collection.md)
- Date: 2026-12-11

> Since ADR-0011 (2026-12-16) every board is approved with a host-wide allowlist and all permissions; the admin sets the rate and the collection window in Settings. The gate, immutable policy versions and the stop on challenges described here still apply.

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

## Known limits of the Phase 1 HTTP guard

- **DNS rebinding is an accepted risk.** `UrlGuard` resolves the host and rejects non-public answers (including IPv4 addresses wrapped in IPv4-mapped, IPv4-compatible, NAT64 and 6to4 IPv6 forms, and Teredo and local-use NAT64 ranges), but the request is then sent by host name, so the HTTP client resolves again and the connection is not bound to the validated address. `SafeUrl::resolvedAddresses` holds the data to pin a connection with `CURLOPT_RESOLVE`. The host allowlist of the effective policy bounds the exposure today, because only approved hosts are ever requested. Pin the connection before a source is approved for a host the admin does not control.
- **Response size is enforced after download when `Content-Length` is missing.** The `on_headers` hook rejects an oversized declared length and a wrong content type before the body is read. A chunked response is bounded only by the request timeout until `assertBodyAcceptable` runs. A streaming size cap (and a decompression ratio check) belongs with the first real adapter.
- **Blocked sources are held, not retried.** The scheduler skips a source whose latest finished run was blocked or whose health is an incident until a manual run succeeds, and skips a source until the `Retry-After` time stored on its latest run (`retry_not_before`) has passed. The full circuit breaker is Phase 2.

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
