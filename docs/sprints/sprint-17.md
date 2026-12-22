# Sprint 17 · Ask a Teacher

Phase 2 (Guide) · Weeks 35–36 · Teams A and B · **Status: done (PRs #58, #59, #60)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Teacher search and booking (parent approval under 13) · Lum AI hand-off with a learner-approved summary |
| B · Platform | Live session room (video, whiteboard, recording) · Payment hold, dispute window and monthly payouts |

**Demo:** a learner books, attends and pays for a recorded lesson; the teacher's payout is calculated.

**Needed from Lumora:** the teacher agreement and commission rate.

### Decisions

| # | Decision |
|---|---|
| S17-1 | **Only approved teachers are listed** (Sprint 16B vetting). Search by subject, grade, language, price and "free this week"; each profile shows the bio, subjects, grades, languages, rate, lessons taught and (from Sprint 18) verified reviews. No teacher contact details are ever shown; all contact happens inside Lumora. |
| S17-2 | **Availability and booking:** teachers set weekly hours (South African time); learners book 30- or 60-minute lessons from free slots at least 12 hours ahead and at most 4 weeks ahead. Under 13: the booking goes to the parent as an approval request and the slot is held for 24 hours. 13 and older: booked straight away, and the parent is told. |
| S17-3 | **Payment by family lesson wallet.** The parent tops up the wallet through the payment gateways already set up in HQ → Integrations (one-off payments). Booking holds the lesson price from the wallet. After the lesson a 48-hour dispute window opens; with no dispute the money is released to the teacher's earnings less Lumora's commission (HQ → Settings, default 20%). Cancelling 24 hours or more before returns the money to the wallet; a teacher cancellation or no-show always returns it. HQ settles disputes (refund to wallet, or release). |
| S17-4 | **Monthly payouts:** on the 1st, released earnings of the previous month become a payout per teacher. Teachers add bank details (encrypted; only the last 4 digits shown). HQ exports the payouts for the bank (CSV), marks them paid with the bank reference, and the teacher is told. |
| S17-5 | **Live room:** video through LiveKit (configured in HQ → Integrations, never in `.env`), joined from the lesson card from 10 minutes before the start. A shared whiteboard (pen, colours, eraser, clear) runs over the room's data channel. Lessons are recorded (LiveKit Egress) when the provider has storage set up; everyone is told the lesson is recorded, and the parent can watch it. Only the booked learner and teacher can join; HQ safety staff can review recordings. |
| S17-6 | **Lum AI hand-off:** from a Lum AI chat, "Ask a teacher" drafts a short summary of what the learner is stuck on. The learner edits and approves it before it is attached to the booking; nothing else from the chat is shared. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Preply / Varsity Tutors (US/UK) | Big marketplaces, trial lessons, in-browser classroom | Adult-first safety; teachers vetted lightly; price in dollars | SACE-checked teachers, parent approval under 13, rand pricing inside HQ ranges |
| MyTutor (UK) | Parent-paid lessons, recordings, school-aligned | UK curriculum only, high prices | CAPS grades and subjects, family wallet, lessons from R75 for 30 minutes |
| Teach Me 2 / TutorFlex (SA) | Local tutors, in-person options | Bookings by phone or WhatsApp, no recordings, no hand-off | Booked, paid and held in one place, recorded, with Lum AI's summary so the teacher starts where the learner is stuck |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **17A** | A + B | Teacher availability and lessons list; search and profiles; booking with parent approval under 13; family wallet and holds |
| **17B** | B | Wallet top-ups through the gateways; release after the dispute window; disputes in HQ; teacher bank details; monthly payouts |
| **17C** | A + B | Live room (LiveKit video, whiteboard, recording); Lum AI hand-off summary |

## 4. Acceptance

1. A Grade 11 learner finds a Maths teacher, books Thursday 16:00 for 60 minutes, and R300 is held from the family wallet; a 10-year-old's booking waits for the parent's approval.
2. Both join the room from the lesson card; the lesson is recorded; 48 hours later the money is released and the teacher's payout for the month shows R240 (20% commission).

---

## 3a. What 17A delivered (PR #58)

| Spec item | Delivered |
|---|---|
| Teacher hours | Approved teachers set weekly hours in SAST (whole or half hours) on the website and the app, and see their lessons with the learner's question; they can cancel with a reason (the family is refunded) |
| Search | Approved teachers only, for the learner's grade by default, by subject, language, name and price; next free time; lessons taught |
| Booking | 30 or 60 minutes from free slots (12 hours to 4 weeks ahead, no double-booking); price = hourly rate × length; the commission rate is fixed on the lesson at booking |
| Under 13 | A booking made in the child's own session becomes a parent approval (in the parent dashboard on both); the slot is held 24 hours, then lapses (every 15 minutes) |
| Wallet | `wallet_entries` ledger per paying grown-up; the price is held at booking (or on approval) and refused if the wallet is short; free cancellation 24 hours or more ahead and any teacher cancellation refund it; a late learner cancellation counts as taught |
| Where | "Ask a teacher" on Home (8–18) on the website and the app; the wallet balance on the parent dashboard |
| Notifications | `lesson_update` to the parent, learner and teacher: booked, approved, cancelled |
| Fix | HQ → Notifications now also lists teacher and everyone types (they were hidden) |

## 3b. What 17B delivered (PR #59)

| Spec item | Status |
|---|---|
| Wallet top-ups through the payment gateways (R100 / R200 / R500 / R1 000, R50–R5 000) | Done: Yoco and Paystack (one-off checkout, webhook settles once, replay-safe). Peach, Ozow, PayU and PayFast don't offer one-off top-ups in Lumora yet; HQ → Lessons & payouts → *Payment received by EFT* covers them. |
| Release to the teacher 48 hours after the lesson, less commission (default 20%) | Done: hourly `lesson-money` job. |
| Teacher no-show (learner joined, teacher didn't) → refund | Done, automatic. |
| "Something wrong? Tell Lumora" within 48 hours | Done on web and app for learner and parent; HQ refunds or releases with a note sent to the family. |
| Monthly payouts | Done: built on the 1st at 06:00 SAST from released lessons; bank CSV (account numbers decrypted only for the export, export logged, spreadsheet-formula safe); mark paid with bank reference; teacher notified. |
| Teacher bank details | Done: encrypted at rest; only the last 4 digits are shown again. |
| Teacher earnings | Done on web and app: waiting (48 h), next payout, payout history. |
| Parent wallet | Done on web and app: balance, top-up, statement. |

Security: the wallet and top-ups are for grown-ups only (guardian tokens; not a child's token or the child session on the web). Top-up return URLs are limited to the Lumora site or the app.

Tests: `LessonMoneyTest` (6). Full suite 534 passing.

## 3c. What 17C delivered (PR #60)

| Spec item | Status |
|---|---|
| Live room (S17-5) | Done on web (`livekit-client`) and app (`@livekit/react-native` + Expo config plugins): video tiles, mute, camera, leave, time left. Light theme (never dark). |
| Who can join, and when | Only the booked learner (in their own session, not a parent token) and the booked teacher; from 10 minutes before the start until the end. Tokens last 2 hours and work for that one room only. |
| Whiteboard | Pen in 4 colours, eraser and clear, shared over the room's data channel (topic `wb`). Long strokes are split to stay under LiveKit's packet limit, and anyone who joins late receives the whole board. The web and app use the same protocol. |
| Recording | Starts once both people are in (LiveKit Egress, MP4) and is saved to Lumora's own storage bucket (HQ → Integrations → Storage). Everyone sees a notice that the lesson is recorded. A signed LiveKit webhook marks the recording ready and tells the parent. The learner, parent, teacher and HQ (for questioned lessons) watch it through a link that lasts 1 hour; each view by a learner or parent is logged. Without a storage bucket, lessons still run but are not recorded. |
| Lum AI hand-off (S17-6) | "Ask a teacher" in Lum AI (web and app, ages 8+) drafts 2–4 sentences from the chat. The learner edits them, and only that text is attached to the booking (`lum_summary`). The teacher sees it on the lesson card. |
| Parent view | New *Lessons with teachers* tab on the child's page: each lesson with Lum's summary, its status and the recording. |
| HQ → Integrations | LiveKit now has a live connection test (`ListRooms`) and set-up steps, including the webhook URL. |

**Note for the app:** LiveKit's native modules exist only in store or development builds, not in Expo Go. Expo Go shows a message pointing to the website instead.

**Needed from Lumora:** a LiveKit Cloud project (or a self-hosted server), and a storage bucket for recordings.

Tests: `LessonRoomTest` (3). Full suite: 537 passing.

**Sprint 17 status: done** (17A #58, 17B #59, 17C #60).
