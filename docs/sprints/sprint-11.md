# Sprint 11 · Little Builders learning and School Hub

Phase 1 (Launch) · Weeks 23–24 · Teams A and B · **Status: complete 21 Dec 2026 (11A–11D merged)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Early learning games for ages 1–7 (letter sounds, counting, shapes, songs) · Session limits and gentle breaks · Accessibility and animation polish across the worlds |
| B · Platform | School Hub dashboards (progress by class and learner, weak topics, engagement, flags, export) · Trust & Safety centre (reports, moderation, audit) · HQ insights v1 (sign-ups, activity, conversion, AI costs) |

**Demo:** an educator sees the class's weak topics and engagement, and a 5-year-old plays a counting game from start to finish.

**Needed from Lumora:** educator feedback from the pilot schools.

### Decisions

| # | Decision |
|---|---|
| S11-1 | **Games are made by Lumora's own code, not imported.** Rounds are generated from small, tested rules in `@lumora/core` (the same on web and app), so they work offline, cost nothing per play and never show unchecked content. Songs are Lumora's own short rhymes. |
| S11-2 | **No points, scores or timers for little ones.** A round ends with Lumi's praise and a picture; difficulty adapts quietly (up after two strong rounds, down after a hard one). Plays add Strength Map evidence and count towards learning days. |
| S11-3 | **Everything is spoken.** Every instruction and every choice can be heard (device or browser voice, isiZulu where available) with big targets (at least 64 px) and no reading needed. |
| S11-4 | **Gentle breaks, not lock-outs.** After a stretch of learning (by world: 15, 25 or 40 minutes, set in HQ, changeable by parents), Lumi suggests a short movement or breathing break. Little Builders need a grown-up tap to skip it; older learners can carry on. The daily limit and bedtime (Sprint 6D) stay the hard stops. |
| S11-5 | **School Hub shows monitoring only** (product rule): progress, weak topics, engagement and simple flags. Never chats, safety alert details, payments or family contact details. Export is a CSV of what the screen shows. |
| S11-6 | **One Trust & Safety queue** in HQ for everything a person or a check flagged: content and wording reports, failed Make & show evidence, Lum AI moderation flags and safety alert *metadata* (never a 14+ learner's words). Each item has an owner, a status and an audit trail. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khan Academy Kids (US) | Warm, spoken early-learning games | US phonics only; no home language; no parent link to school | SA phonics order, isiZulu syllables, spoken in the home language |
| Teach Your Monster to Read (UK) | Strong phonics progression | One skill; long sessions | Four short games with gentle breaks |
| Ixl / Seesaw class dashboards (US) | Clear class views for teachers | Teacher must assign work; data heavy | Weak topics and engagement without setup, from learning families already do |
| Siyavula (SA) | Class dashboards linked to CAPS | Maths and science only; Grade 4+ | All grades and subjects in the class, plus engagement flags |
| Roblox / YouTube Kids T&S (US) | Report queues at scale | Opaque to families | A queue with reasons, owners and audit, and families told the outcome |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **11A** | A | Early learning games (sounds, counting, shapes, songs) on web and app, adaptive levels, plays recorded |
| **11B** | A + B | Gentle breaks and session limits; accessibility and animation polish (reduced motion everywhere, focus, text size, contrast checks) |
| **11C** | B | School Hub dashboards: class and learner progress, weak topics, engagement, flags, CSV export |
| **11D** | B | Trust & Safety centre and HQ insights v1 |

---

## 3a. What 11A delivered (20 Dec 2026)

- **Four early learning games** for Little Builders (ages 1–7), the same on the website (`/learn/play`, `/learn/play/{game}`) and in the app (`play`, `play/[game]`). They also appear as big tiles on the Little Builders home.
  - **Sounds**: hear a letter sound with a picture word ("s, like sun ☀️") and tap the letter. It follows the SA Grade R–1 phonics order, from 2 choices up to 4, and level 5 asks by the word alone. Learners whose home language is isiZulu get isiZulu syllables (ba, be, bi …).
  - **Counting**: count 1–3, 1–5, 1–10, then "which has more?", then 1–20.
  - **Shapes**: circle, square and triangle, up to star and heart, then colour and shape together ("the red circle").
  - **Songs**: three of Lumora's own songs (stars, sounds, shapes) in English and isiZulu, read aloud line by line with the words lit up, plus a drum to tap the beat. Songs open by level. The text is for Lumora to approve.
- **Rules in `@lumora/core` `games.ts`**: rounds are made from a seeded generator (the same on every device, works offline). `levelAfter` has shared fixtures, and the server uses the same rule (`App\Domain\Games\EarlyGames`).
- **No scores** (S11-2): Lumi speaks every question and says "Yes!" or "Try another one!". A wrong tap only dims that choice. A round ends with praise and "Play again". The level appears only as a small note for grown-ups.
- **Spoken and easy to tap** (S11-3): the device or browser voice reads in the home language, there is a 🔊 to hear it again, choices are at least 130 px tall, and every choice has a spoken label for screen readers.
- **Server**:
  - The `game_plays` table, `GET learners/{l}/games` (levels) and `POST learners/{l}/games/{game}/plays`. Only the child's own session can play, the level is checked against the server's, and the `learning.time` rest rules apply.
  - A play counts towards learning days and minutes (`LearningDays::played`) and adds Strength Map evidence through the new source `game` (HQ setting `strength_weight_game`, default 30%).
  - New badge **Little player** (5 games).
- **Tests**: `EarlyGamesTest` (3), `EarlyGamesLevelTest` (the shared fixtures) and core `games.test.ts` (every game, level, language and 40 seeds). Checks: Pest passed 481 of 481, Larastan reported 0 errors, typecheck and all JS tests passed (core 139), and the Vite build and Expo export both completed.

## 3b. What 11B delivered (20 Dec 2026)

- **Gentle breaks** (S11-4), the same on the website and in the app:
  - HQ settings set the break time for each world: `break_minutes_little` 15, `break_minutes_rising` 25 and `break_minutes_future` 40.
  - Parents can change it per child, or switch it off, on the child's page (web and app). The new `learner_profiles.break_minutes` field stores this; null means the world's usual time.
  - The learner API sends `break_every`, and the rest status includes it.
- **Shared rule** (`@lumora/core` `breaks.ts`, tested):
  - Only visible, active time counts. Two minutes without a tap or key doesn't count, a single tick adds at most a minute, and five minutes away counts as a break.
  - The website keeps the count across pages (sessionStorage); the app counts every touch from its root view and checks the app state.
- **Break card**: Lumi offers Stretch like a tree, Breathe with Lumi (an expanding bubble, still when reduced motion is on) or Drink some water. Each takes one minute, spoken step by step in the home language, then "Welcome back!".
  - Little Builders need a **grown-up to hold the button for 2 seconds** to skip a break.
  - Older learners can tap "Carry on learning".
  - The daily limit and bedtime are still the only hard stops.
- **Accessibility polish**:
  - Visible focus rings on every control.
  - `prefers-reduced-motion` stops every animation and transition on the website (the app already checks reduce motion).
  - A "Skip to content" link.
  - **Text size** (A, A+, A++) on Me on the website. The app follows the phone's own text size.
- **Tests**: `GentleBreaksTest` covers the world defaults, HQ changes, the parent override and off, validation, and that a child session can't change it. Core `breaks.test.ts` (4). Checks: Pest passed 482 of 482, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo export both completed.

## 3c. What 11C delivered (21 Dec 2026)

- **Class dashboard** (`/school/classes/{class}/view`), opened with "Open progress" from School Hub:
  - Summary: learners, how many learned this week, minutes this week, topics mastered, and how many need attention.
  - **Weak topics in this class**: topics where learners got less than 60% right over the last 30 days (at least 3 answers, not yet mastered), with how many learners and what share of the class.
  - **Learners table**:
    - learning days and minutes for the last 7 and 30 days;
    - last active;
    - practising, confident and mastered counts;
    - weak topics;
    - flags: *No learning in 7 days* and *3+ weak topics*.
  - The table can be sorted and filtered to learners who need attention.
- **Learner view** for the educator: the week, progress by subject, weak skills and this week's changes. It is the family's learning view **without** Lum AI chats or topics, controls, approvals or home tips.
- **CSV export** of the class view. Names are protected against spreadsheet formulas (CSV injection), and the file is never cached.
- **Privacy and access** (S11-5):
  - Educators see only their own classes; admins see all classes in their school; everyone else gets "not found".
  - A learner whose family turned school sharing off disappears from the class at once (on top of the link ending).
  - Every class view, learner view and export is written to the audit log.
- **Tests**: `SchoolDashboardTest` (3) covers engagement, weak topics and flags; the learner view without private sections; the CSV and formula escaping; educator and school isolation; and consent withdrawal. Checks: Pest passed 485 of 485, Larastan reported 0 errors, typecheck passed, and the Vite build completed.

## 3d. What 11D delivered (21 Dec 2026)

- **HQ → Safety** (S11-6): a single queue (`safety_cases`) that HQ admins and support can open. It pulls in:
  - unresolved **content reports** (urgent if "inappropriate");
  - **Lum AI safety flags** not yet reviewed (urgent);
  - **Lumi wording reports**;
  - **Make & show uploads blocked** for faces, personal details or safety ("unsafe" is urgent).

  New flags arrive every 10 minutes (`safety-sync`) and whenever HQ opens the page, each one only once.
  - **Cases never copy a learner's words**: the summary says only what happened, and 14+ chats stay private.
  - Staff can **take** a case, **add notes**, **resolve**, **dismiss** or **reopen** it, with filters by status.
  - Closing a case closes its source: content reports are marked reviewed or kept, and flagged conversations are marked reviewed.
  - Every change is written to the audit log (`safety_case_updated`).
- **HQ → Insights v1** (admins and support):
  - sign-ups by week for 12 weeks (families and learners);
  - learners active over 7 and 30 days;
  - paid conversion by plan (HQ gifts not counted);
  - AI spend this month by purpose and provider, against the budget, with a month-end projection;
  - open and urgent safety cases.

  Counts only, with no personal details.
- **Tests**: `TrustSafetyTest` (3) covers syncing once without words; take, note, resolve and dismiss closing the source, with the audit trail; and insights for admins but not content editors. Checks: Pest passed 488 of 488, Larastan reported 0 errors, typecheck passed, and the Vite build completed.

**Sprint 11 is complete.**

## 4. Specification

### 4.1 Early learning games (11A)

- `@lumora/core` `games.ts` with fixtures, the same on web and app:
  - **Sounds**: hear a letter sound (or an isiZulu syllable: ba, be, bi, bo, bu …) and tap the matching letter. The phonics order follows the usual SA Grade R–1 order (s, a, t, p, i, n, m, d, …).
  - **Counting**: count objects (1–5, then 1–10, then 1–20) and tap the number; later "which has more?".
  - **Shapes**: find the circle, square, triangle, rectangle, star, heart; later by colour and size.
  - **Songs**: three of Lumora's own short songs (counting, sounds, shapes) read aloud line by line with the words lit up; tap the beat.
- A round is 5 questions. Levels go up after two rounds with at most one mistake, and down after a round with three or more.
- `game_plays` table: learner, game, level, correct, total, seconds, played_at. API: `GET learners/{l}/games` (levels), `POST learners/{l}/games/{game}/plays`.
- A play counts as learning (learning days and minutes) and adds Strength Map evidence (sounds → words, counting → numbers, shapes → making, songs → creating).

### 4.2 Gentle breaks and polish (11B)

- Settings: `break_minutes_little` 15, `break_minutes_rising` 25, `break_minutes_future` 40; per-child override by the parent (`learner_profiles.break_minutes`, 0 = off).
- The client counts active minutes since the last break (shared rule in core); the break card offers "Stretch like a tree", "Breathe with Lumi" (4 slow breaths) or "Drink some water" for 1 minute. Little Builders: "Grown-up: carry on" needs a hold of 2 seconds.
- Polish: `prefers-reduced-motion` and the app's reduce-motion setting respected by every animation; visible focus rings; text size + on web (Me) and the app; contrast tests for each world's tokens (exist) extended to new colours.

### 4.3 School Hub dashboards (11C)

- Class view: each learner's mastery counts (not started, practising, confident, mastered), learning days and minutes in the last 7 and 30 days, and last active.
- Weak topics: topics where most of the class is practising or below, with how many learners.
- Flags: no learning for 7 days; three or more weak topics in one subject.
- Learner view (educator): the same as the parent's learning view, without chats, payments or contact details.
- CSV export of the class view.

### 4.4 Trust & Safety centre and HQ insights (11D)

- HQ → Safety queue: items from `content_reports`, Lum wording reports, failed or flagged evidence, moderation flags and safety alerts (metadata only); owner, status (open, in review, resolved, dismissed), notes, and an audit entry for every change.
- HQ insights v1: sign-ups by week, active learners (7 and 30 days), paid conversion by plan, AI cost by purpose and provider this month against the budget.

---

## 5. Acceptance and demo

1. A 5-year-old plays Counting from start to finish by tapping and listening, with no reading; the level goes up after two good rounds.
2. After 15 minutes a Little Builder sees a break; a grown-up hold skips it.
3. An educator opens their class and sees weak topics, engagement and flags, and exports the CSV.
4. HQ resolves a reported explanation from the Safety queue, with the audit trail.

## 6. Needed from Lumora

| Item | Needed by |
|---|---|
| Educator feedback from the pilot schools | During 11C |
| Approval of the three song texts (editable later) | Before launch |
