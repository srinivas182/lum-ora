# Sprint 20 · Mentors

Phase 3 (Connect) · Weeks 41–42 · Teams A and B · **Status: done (20A PR #67, 20B PR #PRNUM). Spec written 22 Dec 2026 (go-ahead for Sprints 17–20 given 21 Dec 2026).**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Mentor discovery linked to the Strength Map · 1:1 mentoring booking with age rules |
| B · Platform | Mentor onboarding and vetting, volunteer option · Mentor profiles and session notes |

**Demo:** a 15-year-old books a mentor with parent approval.

**Needed from Lumora:** the first mentors recruited.

Product Specification v1.1: "1:1 mentoring (13+ with parent rules)"; mentors "pass ID, qualification and child-protection checks before they are visible"; "sessions happen in the app and are recorded for safety; no contact details are exchanged"; approvals for bookings under 18. Handover: "Mentors join the same way [as teachers] and are booked by area of interest."

### Decisions

| # | Decision |
|---|---|
| S20-1 | **Mentors join the same way as teachers.** One application flow, "Mentor on Lumora", next to "Teach on Lumora". A mentor profile has a name, job title, organisation (optional), a short story ("how I got here"), the strength areas and careers they can talk about, languages, province and either an hourly rate or **volunteer (free)**. Mentors don't teach subjects, so no SACE number or demo lesson. A person is either a teacher or a mentor on Lumora, not both (v1). |
| S20-2 | **Vetting before they are visible.** Documents: ID or passport, police clearance (SAPS, not older than 6 months), and proof of their work or study (CV, LinkedIn PDF or a letter). HQ holds a short intro call and scores it 1–5 on *safe and warm with young people*, *relevant experience* and *clear communication*; each needs 3 or more to approve. HQ can ask for changes, reject or suspend; the mentor is told each time. Nothing about a mentor reaches learners until approved. |
| S20-3 | **Discovery linked to the Strength Map.** The learner's Mentors page ranks approved mentors by how well their areas match the learner's top 3 Strength Map areas, then by the careers the learner has saved or explored. Each card says why ("Matches your Making and Thinking strengths"). Learners can filter by area, career, language and free (volunteer) mentors. |
| S20-4 | **Age rules.** Mentoring is for ages 13–18 only (Rising world 13 and The Studio); younger learners don't see it. Every booking a learner makes waits for the parent's approval, at any age under 18, through the existing approvals. A parent can also book for their child directly. Sessions are 30 or 60 minutes, at most 2 a week per learner, in the Sprint 17 room (video, whiteboard, recorded), and never outside Lumora: no contact details are shown or exchanged. |
| S20-5 | **Payment.** A paid session is held from the family wallet and released after 48 hours like a lesson (same commission, disputes and payouts). A volunteer session costs nothing and has no payout. |
| S20-6 | **Session notes.** After a session the mentor writes short notes: what they talked about, next steps for the learner, and links to Lumora careers or skills (no outside links). The learner and parent see them in the session history; HQ can read them. The mentor can edit within 48 hours. Ratings and reviews work as for lessons (verified sessions only, moderated). |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Big Brothers Big Sisters / iCouldBe (US) | Trained, vetted mentors; long-term relationships | Slow matching (weeks to months); not linked to a learner's own strengths or schoolwork | Mentors matched instantly to the learner's Strength Map and saved careers |
| Brightside / Speakers for Schools (UK) | Moderated online mentoring; real professionals | Usually only through a school or programme; little parent visibility | Families can book directly, with parent approval on every booking and notes the parent can read |
| IkamvaYouth / local mentoring programmes (SA) | Volunteer mentors from the community, township reach | Paper-based, in person only, hard to scale beyond centres | In-app recorded sessions on data-light video, volunteer or paid, vetted to the same standard as teachers |
| LinkedIn / informal networks (all) | Easy to reach professionals | Unsafe for minors; no vetting or records | No contact details exchanged; everything recorded and inside Lumora |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **20A** | B | Mentor onboarding (application, documents, volunteer option), HQ vetting with intro call, mentor profiles |
| **20B** | A | Mentor discovery from the Strength Map, booking with age rules and parent approval, the session room, session notes, ratings (web and app) |

## 4. Acceptance

1. A professional applies as a volunteer mentor, uploads ID, police clearance and a CV; HQ accepts the documents, scores the intro call and approves. The mentor now shows to learners aged 13–18.
2. A 15-year-old whose top strengths are Making and Thinking sees that mentor first ("Matches your Making strength"), books 30 minutes, and the parent approves. They meet in the recorded room.
3. After the session the mentor writes notes with next steps; the learner and parent read them, and the parent rates the session.

---

## 3a. What 20A delivered (PR #67)

| Spec item | Status |
|---|---|
| Sign-up (S20-1) | Done on web and app: "Mentor" on the Who's-joining step creates a mentor account (role `mentor`), which opens the same portal as teachers, titled **Mentor on Lumora**. The app recognises mentors like teachers. |
| Mentor profile | Four steps, the same on web and app: **About you** (name, what you do, where you work or study, your story, province); **What you can talk about** (up to 4 Strength Map areas, up to 6 careers from the Lumora career library, languages, **volunteer** or paid with a rate inside HQ's range); **Documents**; **Intro call** (what to expect and the safety rules, then send). After sending, only the story, languages, careers, rate and volunteering can change. |
| Vetting (S20-2) | Documents: ID or passport, police clearance (≤ 6 months), proof of work or study; encrypted, opened only by HQ, every view logged. HQ → **Teachers & mentors** has a Mentors tab with its own queue and counts, the mentor's details, and the intro call scored on *safe and warm with young people*, *relevant experience* and *clear communication* (each needs 3+). Approve, ask for changes, reject or suspend; the mentor is told each time. |
| Separation | Mentors never appear in Ask a Teacher or Help Now (teacher-only queries), and can't go on Help Now duty. A person is a teacher or a mentor, not both (v1). |

Tests: `MentorOnboardingTest` (sign-up, profile rules, documents, HQ vetting and approval). Full suite: 590 passing.

## 3b. What 20B delivered (PR #PRNUM)

| Spec item | Status |
|---|---|
| Discovery (S20-3) | Done on web (Explore → **Talk to a mentor**) and app (Careers → Talk to a mentor). Approved mentors are ranked by the learner's top 3 Strength Map areas (glow, confidence, then scores) and saved careers; each card says why ("Matches your Making & building strength · Knows Civil engineer"). Filters: strength area and free (volunteer) only. Mentors never appear in Ask a Teacher or Help Now, and teachers never appear here. |
| Age rules (S20-4) | Ages 13–18 only (younger learners get a 404 and no link). Every booking a learner makes waits for the parent in the usual approvals ("Mentoring with Thabo Nkosi (Civil engineer) about …, recorded in the Lumora room; no contact details are shared"); a parent can book directly. 30 or 60 minutes, from the mentor's free times, at most 2 a week. The learner says what they want to talk about (the session's focus). |
| Room and payment (S20-5) | Sessions are lessons of kind `mentoring` in the Sprint 17 room (video, whiteboard, recording). A volunteer's session is free: nothing is held and there is no payout. A paid mentor's session is held from the wallet and released like a lesson. Cancel, join, recordings, disputes and ratings use the lesson endpoints. |
| Session notes (S20-6) | After the session the mentor (or a teacher, for lessons) writes what they talked about and next steps, with up to 6 links to Lumora careers or skills (no outside links), in the portal on web and app. The learner and parent are told and see the notes in the session history (learner page, parent child page, app). Notes can be edited for 48 hours, then lock. |
| Ratings | As for lessons: verified sessions only, moderated; a mentor's average shows once there are enough ratings. |

Tests: `MentoringTest` (3: ranking, age limit and separation from teachers; parent approval, free sessions, weekly limit and wallet; notes timing, ownership, links and lock). Full suite: 593 passing.

**Needed from Lumora:** the first mentors recruited (they can apply now as volunteers or paid).
