# ADR-0015: One daily Discord reminder about the user's own search

- Status: Accepted
- Date: 2026-12-25

## Context

Follow-ups were visible only on the dashboard, so applications went quiet unnoticed. ADR-0007 left follow-up reminders for later and keeps private notes out of Discord.

## Decision

1. **One message a day, only when there is something to say:** follow-ups that are due, saved or shortlisted jobs about to expire, and jobs the user applied to that were taken down.
2. **Off until switched on** under Notifications → Daily reminder, with its own channel and hour, in the account's timezone.
3. **Titles, companies and dates only.** Notes, tags and the typed next action never leave Sift, so that part of ADR-0007 stands.
4. **It uses the existing outbox** with one idempotency key per rule, channel and day, sent by the hourly `notifications:digest`.
5. **Marking a job as applied sets a follow-up** seven days after the application date. The number of days, or "off", is an account setting, and a date the user chose is never replaced.

## Consequences

- The names of jobs and companies the user applied to reach Discord once the reminder is on.
- If the scheduler is down for the whole chosen hour, that day has no message. The next one still lists what is due, and what was taken down since the last message.

## Alternatives considered

- One message per follow-up: too many messages, and they would be muted.
- A date chosen by hand only: most applications had none.

## Revisit when

The user wants to answer a reminder from Discord.
