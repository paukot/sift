# ADR-0014: Copies of ads the user applied to outlive retention

- Status: Accepted
- Date: 2026-12-25

## Context

Boards take ads down soon after a job is filled, and ADR-0010 redacts stored descriptions past retention and on revocation. An interview may come weeks later, when the user needs to know what the ad said.

## Decision

1. **Marking a job as applied copies the ad** into `user_kept_ads`: title, company, pay as published, work mode, locations, skills, description and link. It belongs to that user, like a note.
2. **Retention and `sources:revoke` do not touch the copy.** They govern the shared collection. The copy is one person's record of an application they made.
3. **The copy is private.** Only its owner sees it, on the vacancy page. It is not used for matching, analytics, summaries or notifications, and is part of `workflow:export`.
4. **A copy with text is never replaced by one without.** `workflow:keep-ads` runs daily before the purge and adds copies that are missing while the text is still stored.
5. **CVs follow the same ownership rule.** The optional PDF is stored in PostgreSQL, so the encrypted backups contain it, and is only ever sent as a download to its owner. A CV that was sent can be retired but not deleted, so an application keeps its record.

## Consequences

- After a source is revoked, text from it remains in the records of users who applied there. An operator who must remove it all also has to delete those rows from `user_kept_ads`.
- Up to 5 MB per CV is added to the database and to every backup.
- An ad whose text was already gone gets no copy.

## Alternatives considered

- Exempting snapshots that someone applied to from retention: keeps shared content because of one person's action, and revocation would still have to delete it.
- Saving only the link: it is dead exactly when it is needed.
- CV files on disk: a second thing to back up, encrypt and restore.

## Revisit when

A source's terms forbid personal copies, or the installation serves people who do not know its operator.
