# ADR-0013: One company across its legal forms

- Status: Accepted
- Date: 2026-12-25

## Context

Boards publish the same company as "Rublon" and as "RUBLON sp. z o.o.". The employer's identity is its normalized name, so Sift kept two employers. The feed showed the same job twice, "Applied" appeared on one copy only, and a block missed the other spelling. The user decided that names differing only in legal form are the same company.

## Decision

1. **A second key, not a new identity.** `employers.match_name` and `employer_blocks.match_name` hold the normalized name without its legal form (`EmployerLegalForm`). It is indexed and not unique. Employers keep their own rows and names, and `EmployerNameNormalizer` does not change.
2. **Only the end of a name is removed, and never all of it.** Words that say which company it is ("Polska", "Group") stay, so "Sii" and "Sii Polska" remain apart.
3. **The key is used where companies are compared:** duplicate scoring and blocking keys, blocked companies, a company's other jobs, and repeated postings. Unblocking removes every block with the same key.
4. **Merging still needs more than the company:** the same title, and no conflict in city, pay or seniority. A merge can still be split by hand.
5. **Repeated postings are grouped, not merged.** Feed rows of one company under one title share a `family_key`, and the feed shows the best row that passes the filters.

## Consequences

- Two unrelated companies that differ only in legal form are treated as one. Blocking one blocks both.
- After deploying, `dedup:scan` and then `feed:rebuild` must run once: stored pairs were scored under the old rule.
- A new form in the list needs a migration that recalculates `match_name`.

## Alternatives considered

- Stripping the form in `EmployerNameNormalizer`: its output is part of the listing content hash, so every stored ad would count as changed.
- Merging the employer rows: cannot be undone, and loses the name each board published.
- Merging all postings under one title: hides that they are separate jobs in separate cities.

## Revisit when

Two real companies collide, or boards publish a registry number that identifies a company.
