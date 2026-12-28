# Sprint 22 · Career Talks and sponsors

Phase 3 (Connect) · Weeks 45–46 · Teams A and B · **Status: spec written 28 Dec 2026 (go-ahead for Sprints 22–24 given 28 Dec 2026); in build.**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Live Career Talks: registration, reminders, moderated Q&A, recordings |
| B · Platform | Sponsor management: sponsored events and competitions, billing, reports |

**Demo:** a sponsored Career Talk runs with moderated questions.

**Needed from Lumora:** first speakers and sponsors.

### Decisions

| # | Decision |
|---|---|
| S22-1 | **Career Talks are webinars, not calls.** A speaker (with an HQ moderator) talks live in the Sprint 17 LiveKit room; learners **watch and listen only**: no camera, microphone or chat, so there is no way for a stranger to contact a child. Talks are recorded. HQ creates each talk: title, about, the speaker's name, job and organisation, linked Lumora careers, ages (default 10–18), date, length (30–90 minutes) and a cap on places. |
| S22-2 | **Speakers join with a private link.** HQ shares a one-time speaker link (a long random token, stored hashed) that opens a web-only speaker page with camera, microphone and screen share, and the approved questions. Speakers need no Lumora account. The moderator (HQ staff) joins from HQ with the same powers plus the question queue. |
| S22-3 | **Registration and reminders.** Learners register on web or app; under 13 the parent approves (existing approvals). Reminders go 24 hours and 15 minutes before (push, email, in-app). Parents are told when a child registers. The room opens 10 minutes before. |
| S22-4 | **Moderated Q&A.** Learners send questions (up to 3 per talk, 200 characters). Questions with phone numbers, email addresses, links or blocked words are refused straight away. Every other question waits for the moderator, who approves or rejects it; the speaker sees only approved questions and marks them answered. Learners see the approved questions, with first names only. |
| S22-5 | **Recordings.** Egress records the room to the storage bucket from the moment the speaker joins. After the talk, registered learners and any learner in the age range can watch the recording (1-hour signed link), unless HQ hides it. |
| S22-6 | **Sponsors.** HQ adds sponsors (name, logo, website, contact, billing details) and attaches a sponsorship to a Career Talk or a competition (Sprint 19): the amount, and the line "Brought to you by …" with the logo, shown to learners. Sponsors **never** get learner data. |
| S22-7 | **Billing.** For each sponsorship, HQ issues an invoice (numbered INV-…, VAT at 15% when Lumora's VAT number is set in HQ → Settings), downloads it as a PDF, and marks it paid when the EFT arrives. Statuses: draft → invoiced → paid, or cancelled. |
| S22-8 | **Reports.** Per sponsorship: registrations, attendance, peak live viewers, questions asked, recording views (talks), or entries and finalists (competitions); age bands and provinces as counts only, with any count below 5 shown as "fewer than 5". HQ can download the report as a PDF or CSV to send to the sponsor. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Nepris / Pathful (US) | Industry experts in classrooms, big catalogue | Through teachers only; families can't join; little sponsor reporting | Families register directly; sponsors get aggregate, privacy-safe reports |
| Speakers for Schools / Inspiring the Future (UK) | High-profile speakers, free for state schools | Mainly school assemblies; no recordings for learners who missed it | Recordings for every eligible learner, linked to the career library |
| Youth Day / career expos (SA) | Big events, local role models | Urban, one-off, costly to attend | Live online, data-light (watch only), in English and isiZulu notices, all year |
| YouTube / Instagram live (all) | Easy and familiar | Open chat, strangers can contact children | No chat, moderated questions, no contact details, watch-only for learners |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **22A** | A | Career Talks: HQ set-up, registration with parent approval, reminders, the watch-only room, speaker link, moderated Q&A, recordings (web and app) |
| **22B** | B | Sponsors: sponsor records, sponsorships on talks and competitions, invoices (PDF), paid status, reports (PDF and CSV), "Brought to you by" for learners |

## 4. Acceptance

1. HQ schedules a talk with a civil engineer; a 15-year-old registers, gets reminders, and joins on the app; she can watch and listen but has no camera or chat.
2. She asks a question; one with a phone number is refused; the moderator approves hers, the speaker answers it live.
3. The talk is sponsored by a company: learners see "Brought to you by …"; HQ issues the invoice, marks it paid, and downloads the report with attendance and question counts.

---

## 3a. What 22A delivered (PR #71)

| Spec item | Status |
|---|---|
| Talks (S22-1) | Done. HQ → **Career Talks**: title, about, speaker, job and organisation, up to 4 careers, ages, start, 30–90 minutes, places; draft or open for registration; cancel (registered learners are told). Learners' LiveKit tokens have `canPublish: false`, `canPublishData: false` and `hidden: true`: watch and listen only, invisible to others, no chat. |
| Speaker link (S22-2) | A 48-character token, stored as a SHA-256 hash, shown to HQ once; **New speaker link** replaces it. The speaker page (`/talks/speak/{token}`, website only, no account) has the safety notes, camera, microphone, screen share and the approved questions with **Mark answered**. The moderator joins from HQ's live page with the same stage plus the question queue. |
| Registration and reminders (S22-3) | Web (Explore → Career Talks) and app (Careers → Career Talks), from age 10. Under 13 a learner's registration waits for the parent (approval text explains watch-only and moderated questions). Parents are told of every registration. Reminders the day before and 15 minutes before (every 5 minutes, once each); talks over 3 hours ago are ended. Places are capped. |
| Moderated Q&A (S22-4) | Registered learners, until the talk ends, up to 3 questions of 5–200 characters. `TextScreen` refuses emails, phone numbers, links and blocked words at once; everything else is pending until the moderator approves or rejects it. The speaker sees approved questions only; learners see approved ones with first names, plus the status of their own. |
| Recordings (S22-5) | Recording starts when the speaker joins (shared `LessonRoom::startEgress()`), and the LiveKit webhook marks it ready. Learners in the age range can watch afterwards (1-hour signed link; views counted); HQ can hide it. Peak viewers and joins are recorded for reports. |

Also fixed: a Discovery test that depended on the week number.

Tests: `CareerTalksTest` (4: registration with parent approval and reminders; watch-only versus publishing tokens, recording; screening and moderation; HQ set-up, speaker link, cancel). `NotificationsTest` now counts 20 types (new: `career_talk`). Full suite: 602 passing.

## 3b. What 22B delivered (PR #72)

- **Sponsors (HQ → Sponsors, web only).** HQ admins add sponsors with a name, logo (PNG/JPG/WebP up to 1 MB, served from `/sponsors/{uuid}/logo`), website, contact, VAT number and billing address. Support staff can view but not edit. Inactive sponsors disappear from learner screens.
- **Sponsorships** link a sponsor to one Career Talk or one competition. There is one active sponsor per talk or competition, and learners see “Brought to you by …” with the logo on web and app (talk cards and competition cards).
- **Invoices.** A sponsorship moves draft → invoiced → paid, or is cancelled. Invoice numbers are sequential per year (`INV-2026-0001`) under a table lock so two admins can never get the same number. When Lumora's VAT number is set in HQ → Settings, the amount is VAT-inclusive at 15%, the PDF is titled “TAX INVOICE” and shows the VAT. Otherwise it is a plain invoice. Payment is due in 30 days by EFT, with the invoice number as the reference.
- **Sponsor reports** (PDF and CSV) give counts only: registrations, attendance, questions asked, entries and finalists, split by age band (8–12, 13–15, 16–18) and province. Any count below 5 shows as “fewer than 5”. There are no names, schools or contact details, and the CSV is protected against formula injection.
- **Tests:** `SponsorsTest` (3 tests). The full suite gives 605 passing; Larastan, Pint, typecheck, unit tests, the Vite build and the Expo Android export are all clean.
