# Sprint 15 · Bursaries

Phase 2 (Guide) · Weeks 31–32 · Teams A and B · **Status: complete (PR #54)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Bursary finder: search, filters (field, province, deadline), save · Deadline reminders in app and WhatsApp |
| B · Platform | Bursary data admin, import and last-verified dates · Reminder jobs and notification templates |

**Demo:** a learner saves three bursaries and receives a deadline reminder.

**Needed from Lumora:** the bursary data source and its named owner.

### Decisions

| # | Decision |
|---|---|
| S15-1 | **Same trust rule as university data (S13-1):** bursaries are never invented. HQ enters or imports them with a source link; they start as drafts and reach learners only once "verified by (name) on (date)". Changing a fact returns a bursary to draft. Bursaries not checked for 6 months (bursaries change yearly) are flagged "check the provider's page". Closed bursaries drop out of search the day after closing. |
| S15-2 | **Filters:** study field (12 fields), province (national or specific provinces), study level (university, TVET college, any), what it covers (tuition, accommodation, books, meals, stipend), and deadline (closing in 2 weeks, 1 month, 3 months, open all year). Free-text search on name, provider and description. Sorted by closing date. |
| S15-3 | **"For you" first:** bursaries whose fields match the learner's saved careers (each career maps to study fields) are shown at the top, marked "matches your careers". |
| S15-4 | **Reminders:** for each saved bursary, a reminder 14 days and 3 days before it closes, and one when applications open if the bursary wasn't open yet when saved. Sent through the existing notifications (in-app, push, WhatsApp; quiet hours and the daily cap apply). The WhatsApp template is registered in HQ → Notifications like the others. Each reminder is sent once only. |
| S15-5 | Bursaries are for learners aged 13–18 (Grades 8–12) and their parents; under 13s don't see the finder. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Fastweb / Scholarships.com (US) | Huge databases, match profiles | Adverts, out-of-date listings, data selling | Verified-by-name listings, no adverts, closed bursaries hidden |
| The Scholarship Hub (UK) | Clean filters, deadline alerts by e-mail | Paid, e-mail only | Free with the plan; reminders by WhatsApp and push |
| ZA Bursaries / SA Bursaries portals (SA) | Long SA lists | Ads, stale years, no reminders, hard on mobile data | Light pages, "for you" from saved careers, 14- and 3-day reminders |
| NSFAS (SA) | The main government funding route | One scheme; learners miss other bursaries | NSFAS listed alongside company and provincial bursaries |

---

## 3. Specification

- `bursaries` (from Sprint 1) gains: `slug`, `description`, `provinces` (null = national), `levels`, `covers`, `rolling`, `source_url`, `verified_at`, `verified_by_user_id`, `notes`. `fields` holds field keys.
- `bursary_saves` (learner, bursary) and `bursary_reminders` (learner, bursary, stage `opens`/`14d`/`3d`, sent_at; unique).
- `Domain\Bursaries\Bursaries`: save (back to draft on change), verify, unpublish, CSV import, search, save/unsave, `sendReminders()` (daily 08:00 SAST).
- Notification type `bursary_deadline` (learner; in-app, push, WhatsApp; defaults all three; opt-out allowed).
- API: `GET learners/{l}/bursaries`, `POST/DELETE learners/{l}/bursaries/{slug}/save`. HQ → Bursaries.
- Website `/learn/bursaries` and app `bursaries` screen, linked from Careers.

## 4. Acceptance

1. HQ imports bursaries from CSV, verifies three, and they appear in the finder; drafts and closed ones don't.
2. A learner filters by "Engineering" and "Gauteng", saves three bursaries, and receives a reminder 14 days before one closes (in-app and push; WhatsApp once the template is approved).

## 5. Needed from Lumora

| Item | Needed by |
|---|---|
| Bursary data source and named owner | Before the finder goes live |
| WhatsApp template approval for `bursary_deadline` | Before reminders go out on WhatsApp |

---

## 3a. What Sprint 15 delivered (PR #54)

| Spec item | Delivered |
|---|---|
| Bursary finder | Search, filters (12 study fields, province, university/TVET, what it covers, closing in 2 weeks / 1 month / 3 months / open all year), "my saved bursaries"; closed and unverified bursaries never shown; website and app the same |
| "For you" | Bursaries in the fields of the learner's saved careers come first, marked "matches your careers" (careers mapped to fields by their SA OFO code) |
| Save and reminders | Save up to 50; reminders when applications open and 14 and 3 days before closing, each once, through the notification system (in-app, push, WhatsApp, with quiet hours and the daily cap); daily at 08:00 SAST |
| HQ admin | HQ → Bursaries: add, edit, CSV import (drafts), "verified by (name) on (date)", changes return to draft, 6-month "needs checking", closed list, how many learners saved each; audit-logged |
| Templates | Notification type `bursary_deadline` in HQ → Notifications, where its WhatsApp template is registered |
| Age | Learners aged 13–18 and their parents |
