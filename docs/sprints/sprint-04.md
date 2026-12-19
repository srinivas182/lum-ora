# Sprint 4 · Interactive lessons

Phase 1 (Launch) · Weeks 9–10 · Teams A and B · **Status: approved 18 Dec 2026; revised 18 Dec 2026 for the AI coaching model (S4-5, S4-6); delivered 19 Dec 2026 (PRs #14, #15, #16 and the 4D PR)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Lesson player: lesson, worked example, practice, feedback · Educational interaction types: drag and drop, match, build, number line, fraction bars, picture choice · Read-aloud and animations inside lessons |
| B · Platform | Question bank with tagging (grade, topic, skill, difficulty, language) · Assessment engine: topic tests, scoring, explanations, skill-level feedback · Topic mastery model: Not started, Practising, Confident, Mastered |

**Demo:** a learner completes a full interactive lesson and topic test; mastery updates correctly.

**Needed from Lumora (revised):** nothing for content; content is fully automatic (Sprint 3, S3-9).

### Decisions (approved 18 Dec 2026)

| # | Decision |
|---|---|
| S4-1 | Four mastery levels per topic: not started, practising, confident, mastered. No points, XP, levels or leaderboards. |
| S4-2 | Mastery can fall back gently after weeks without practice, shown as "Time for a quick review", never as a loss. |
| S4-3 | Plan limits switch on: Standard 5 coaching sessions a week and short topic checks; Premium and Platinum unlimited lessons and full topic tests (Sprint 2 entitlements). |
| S4-4 | Read-aloud uses the device voice first; Azure or Google voices are an HQ switch per language. Automatic for Little Builders. |
| S4-5 | **Coaching, not lessons.** Each topic is a coaching session: a short explanation card on demand, then an adaptive quiz that steps difficulty up after correct answers and down after mistakes, ending with strengths and "needs work". No videos. |
| S4-6 | The "lesson player" becomes the **coach player**: explanation card, worked example on demand, adaptive quiz, feedback. The six interaction types are question formats inside the quiz. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short for SA families | Lumora adds |
|---|---|---|---|
| DreamBox Math (US) | Virtual manipulatives; adapts within a lesson to how the child solves | Maths only; web and iPad first; no SA content or languages | Six interaction types across subjects, on low-end Android, in SA languages |
| Khan Academy (US) | Clear mastery levels that move up and down | Mastery points and course percentages feel like scores | Four calm levels; mastery unlocks badges and avatar items, not points |
| Seneca (UK) | Varied content and question types; auto-marking; adaptive review | XP, leaderboards; UK exam boards | No competition; CAPS-tagged bank; explanations for every answer |
| Siyavula (SA) | Unlimited CAPS practice | Practice-first, little teaching; two subjects | Teach → example → practice flow in every subject |
| Paper Video (SA) | CAPS video lessons | Passive video; heavy data | Interactive, small, works offline |

---

## 3. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **4A** | A | Coach player on web and app: explanation card, worked example on demand, adaptive quiz, per-topic strengths and "needs work"; three world layouts, progress save, offline cache |
| **4B** | A | Interaction types as shared components (definitions in `packages/core`, renderers per codebase) |
| **4C** | B | Question bank tagging, test blueprints, assessment engine, marking and feedback |
| **4D** | B + A | Mastery model, badges and avatar milestones, read-aloud, animations, plan limits |

---

## 3a. What 4A delivered (19 Dec 2026)

- **Coach engine** (`App\Domain\Coach\CoachEngine`): starts at the learner's level for the topic (last session, else placement: a gap starts at 1, "secure" at 3, else 2; Little Builders 1). Two right in a row → harder (max 5); one wrong → same level with feedback; two wrong → easier and an offer of the explanation or an example. Sessions are 6 / 10 / 12 questions (Little / Rising / Studio) or fewer when the learner stops. No question repeats within the learner's last three sessions on the topic; a thin difficulty band asks the content engine for more. The same ladder is in `@lumora/core` (`climb`) for the app's offline coach.
- **Feedback**: after a wrong answer, the tagged mistake as a kind sentence (the generator now writes misconceptions that way) and the worked solution; partial answers get "Nearly there". Never a buzzer or red screen.
- **Summary**: "You're strong at" (≥ 75% on a skill, at least 2 answers) and "Let's work on" (< 60%) in plain words, plus up to two tips from the mistakes.
- **Coach player, web and app, same flow**: explanation card (skipped once seen, always available again) → questions in all eight formats → feedback → summary. "Show me an example" opens a worked example from any question; read-aloud on every question (automatic for Little Builders). Progress shows as dots (Little), a trail (Rising) or a count (Studio); The Studio on the web has Enter for next and E for an example. Started from the topic page ("Start practising"); every answer saves, so a session resumes on any device.
- **Offline in the app**: the plan screen keeps the next two plan topics (explanation, worked examples, 30 questions) in a file per learner (`expo-file-system`), skipped in low-data mode. Offline, the app coaches from that pack with the shared marking and ladder, saves the queue after every answer, and sends it when the connection returns. The server re-marks every synced answer against the version the learner saw; a retried sync is not counted twice. The pack is the one place questions carry their answers, so feedback works offline.
- **Data**: `coach_sessions` and `assessment_responses` (every answer: version, response, correct, partial credit, misconception, skills, time). `CoachSessionFinished` is raised for mastery (4D).
- **API**: `POST /learners/{uuid}/topics/{topic}/coach`, `GET …/coach/{session}`, `POST …/answers`, `…/explanation-seen`, `…/finish`, `GET …/coach/offline-pack`, `POST …/coach/offline-sync`.

## 3b. What 4B delivered (19 Dec 2026)

- **Eight question formats, one definition** (`packages/core/src/interactions.ts`): multiple choice, numeric, picture choice (one or several answers), drag and drop (put in order, or sort into groups), match, build, number line and fraction bars. Each has a body shape, a learner response and `mark()` returning correct, partial credit and the tagged misconception.
- **Same marking everywhere**: the API mirrors it in `App\Domain\Content\Interactions` and both run the same 30 fixtures (`interactions.fixtures.json`; CI runs the PHP tests when the fixtures change). Highlights: equivalent fractions count (2/4 = 1/2), shading the wrong part is tagged, a reversed order is tagged, parts with the same text are interchangeable when building, number-line answers snap to the nearest mark.
- **Server presentation**: learners never receive answers, solutions or misconceptions; order, match and build items are shuffled the same way each time and never shown already solved; picture choice says when several answers are right.
- **Renderers, same props and design**: `resources/js/components/questions.tsx` (web) and `src/components/questions.tsx` (app). Tap-based on both (tap an item then its place), with drag on the web as an extra; arrow keys on the web number line; screen-reader labels; 48 px targets (64 px for Little Builders); short transitions that respect reduced motion. No new app libraries.
- **Content engine**: the generation prompt now asks for a mix of all formats; the schema check validates each format; maths verification also covers number lines and fraction bars.
- **Placement check** (3C) now presents and marks every format with the shared rules, on web and app.
- **HQ → Content**: every question can be tried in a preview that marks with the shared rules and shows the misconception.

## 3c. What 4C delivered (19 Dec 2026)

- **Question bank tags**: every question carries its format, skills, Bloom level (recall, apply, reason), estimated seconds and calculator flag, taken from its body with sensible defaults; the generator now asks for them.
- **Duplicate check**: a new question too close to one already in the topic (same or ≥ 92% similar normalised stem) fails a new `duplicate` check and is rewritten.
- **HQ → Content**: filter a topic's bank by format, level, skill and status; edit the default check and test blueprints (questions per easy / medium / hard band, minutes, calculator, pass mark) and override them per topic.
- **Assessment engine**: Standard gets a topic check (default 5 questions: 2 easy, 2 medium, 1 hard); Premium and Platinum a topic test (default 12: 3 / 5 / 4), from `tests.full`. Questions are drawn fresh, spread across skills, and not repeated within the last 3 attempts while the bank allows. No feedback or hints during an attempt; while one is open the learner has a test in progress (`AssessmentEngine::inProgress`, for Lum AI in Sprint 5). Marked on the server with partial credit.
- **Results**: right out of total, percent per skill, the solution and tip for every question, and "what to do next" buttons that open the coach for each skill below 70%.
- **Learner screens, web and app**: "Check what I know" on the topic page (Rising and Studio; Little Builders' progress comes from coaching), the test player and the results.
- **Parents**: the Learning tab (web) and card (app) show recent checks and tests and, on Standard, that full topic tests come with Premium. The child never sees that message.
- **Data**: `test_blueprints`, `assessment_attempts`; answers in `assessment_responses`. `AssessmentFinished` is raised for mastery (4D).
- **API**: `GET /learners/{uuid}/topics/{topic}/assessment`, `POST …/assessments`, `GET /learners/{uuid}/assessments`, `GET|POST …/assessments/{attempt}`, `…/responses`, `…/finish`; HQ `PUT /hq/content/blueprints`, `DELETE /hq/content/blueprints/{id}`.

## 3d. What 4D delivered (19 Dec 2026)

- **Mastery model**: each topic moves through not started → practising → confident → mastered. Confident means at least 80% across the latest answers on two or more practice days. Mastered means confident, then a topic check of at least 70% (Standard) or a test of at least 85% (Premium/Platinum), then a spaced review of at least 7 days. A mastered topic not touched for 8 weeks is flagged for review (job `mastery-reviews`, daily at 02:40), and doing well on that review keeps it mastered. Every move is stored in `mastery_events` with its reason. All thresholds are editable in HQ → Settings.
- **Plan ticks**: a plan item is ticked when its topic is mastered. A catch-up item also closes when its topic reaches confident.
- **Badges and avatar items**: earned for the first session, the first mastered topic, five mastered topics and a completed term. Mastering a topic also unlocks an avatar item through the existing milestone. The wording is a placeholder that HQ can edit until Lumora signs it off. There are no points, XP or levels.
- **Standard's weekly limit**: online coaching sessions are counted from Monday 00:00 SAST against `lessons.weekly_limit`. When the limit is reached, the learner sees a kind message ("Great work! More on Monday.") rather than an error.
- **Read-aloud**: the voice for each language is set in HQ (the device voice, Azure or Google). Server voices make an MP3 once for each piece of published text, cache it, and serve it through a 30-minute signed link. Only published text is ever spoken. If the service fails, the device voice takes over. On the web and in the app, explanations are read paragraph by paragraph with the current sentence highlighted, and Rising and Studio learners get a speed choice of 0.8×, 1× or 1.2×.
- **Learner screens, web and app**: the plan shows each topic's level as a word (★ Mastered) and "Time for a quick review". The Me page has the badges (with a "New!" celebration that Little Builders hear read aloud), a list of my topics, and this week's coaching count.
- **Parents**: the Learning tab and card show counts by level, the weekly use, and the latest level changes with their reasons.
- **HQ → Settings**: badge wording and the read-aloud voice for each language.
- **API**: `GET /learners/{uuid}/mastery`, `POST /learners/{uuid}/badges/seen`, `GET /learners/{uuid}/speech?item&part`, signed `GET /speech/{hash}.mp3`; HQ `PUT /hq/settings/badges` and `PUT /hq/settings/voices`.
- **Checks**: Pest passed 300 of 300 (including the new `MasteryTest` and `SpeechTest`), Larastan reported 0 errors, typecheck and all package and app tests passed, and the Vite build and Expo Android export both completed.

## 4. Team A specification

### 4.1 Coach player (4A, S4-5)

- **Session flow per topic:** explanation card (skippable once seen) → adaptive quiz → summary with "You're strong at…" and "Let's work on…" by skill. Worked examples open on demand from any question ("Show me an example").
- **Adaptive quiz (difficulty ladder):**
  - Start at the learner's level for the topic (placement or last session), default difficulty 2.
  - Two correct in a row → one step harder (max 5); one wrong → stay and show feedback; two wrong in a row → one step easier and offer the explanation card or a worked example.
  - A session ends after 8–12 questions (Little 5–6), or earlier when the learner chooses.
  - Questions are drawn from the published bank for the topic, never repeating within 3 sessions; when a difficulty band runs low the engine tops it up (Sprint 3 engine).
- **Strengths and needs work:** per skill in the topic, from the session and history, shown in plain words; feeds mastery (§5.3) and the Strength Map (Sprint 7).
- **Layouts:**
  - *Sunny Clay (1–7):* one question per screen, big pictures, Lumi reads everything, tap-only answers, 3–4 minute sessions.
  - *Sunrise Trail (8–13):* question cards with a progress trail, read-aloud button, 8–10 minute sessions.
  - *The Studio (14–18):* compact view, keyboard shortcuts on web, 10–15 minute sessions.
- **Progress:** every answer saves (`coach_sessions`: learner, topic, level_start, level_end, started_at, finished_at; answers in `assessment_responses`). Resume on any device.
- **Offline:** the app caches the next two plan topics (explanation, examples and about 30 questions); answers queue and sync when online.
- **Feedback:** immediate and specific to the misconception tagged on the answer; never a buzzer or red screen for Little Builders.

### 4.2 Interaction types (4B)

| Type | Use | Data captured |
|---|---|---|
| Drag and drop | Sort, order, label | Final positions and moves |
| Match | Pairs (word–picture, equation–answer) | Pairs made, order |
| Build | Make a number, word or shape from parts | Parts used |
| Number line | Place values, jumps | Position and tolerance |
| Fraction bars | Shade, compare, add fractions | Shaded parts |
| Picture choice | Single or multiple choice with images (also text) | Choice(s) |

- **Shared definition:** each type's schema, validation and marking (`mark(item, response) → { correct, partial, misconception? }`) live in `packages/core` with unit tests, so web and app mark identically. Server re-marks every submitted answer.
- **Renderers:** React DOM (web) and React Native (app) with the same props. Touch, mouse and keyboard; screen-reader labels; 48 px targets (64 px for Little Builders); each renderer under 50 KB.
- **Generation:** the content engine (Sprint 3) generates questions in every type, with the same automatic checks; HQ has a preview per type.

### 4.3 Read-aloud and animations (4D)

- Read-aloud text per step and item; highlight the sentence being read; speed control for Rising and Studio.
- Voice source per language in HQ: device, Azure or Google (live testers exist from 2B). Server voices are generated once per content version and cached as small audio files.
- Animations: short (< 600 ms), purposeful (show a jump on the number line, a fraction filling). Off in low-data mode and when the device asks for reduced motion.

---

## 5. Team B specification

### 5.1 Question bank (4C)

- `content_items` of type `practice_item` gain tags: `skills` (list), `difficulty` (1–5), `bloom` (recall, apply, reason), `misconceptions`, `estimated_seconds`, `calculator` (bool).
- HQ bank view: filter by grade, subject, topic, skill, difficulty, language, type, status; coverage report per topic (how many published items per difficulty).
- Duplicate check on generation (similar stems flagged).

### 5.2 Assessment engine (4C)

- **Test blueprints** (`test_blueprints`): per topic, number of items per skill and difficulty band, time guide, calculator rule.
- **Topic check** (Standard): 5 items. **Topic test** (Premium, Platinum): 10–15 items from the blueprint.
- **Delivery:** items drawn fresh per attempt, no repeats within 3 attempts; answers marked on the server; no hints and no Lum AI during a test (flag `test_in_progress` on the session, enforced again in Sprint 5).
- **Results:** score per skill, explanation for every item, "what to do next" linking to the exact lesson step for missed skills.
- **Tables:** `assessment_attempts` (learner, topic, blueprint, kind, started_at, finished_at, score), `assessment_responses` (attempt, content_version, response JSON, correct, partial, ms).
- **Entitlements:** `entitled:tests.full` on topic tests; Standard gets topic checks only, with an upgrade card shown to the parent, never to the child.

### 5.3 Mastery model (4D)

| Level | Rule (per topic) |
|---|---|
| Not started | No evidence |
| Practising | Any lesson or practice evidence |
| Confident | ≥ 80% on the last 10 practice items across at least 2 days, or ≥ 70% on a topic check |
| Mastered | ≥ 85% on a topic test, or Confident plus a later spaced check ≥ 80% at least 7 days apart |

- **Gentle decay:** a Mastered topic not practised for 8 weeks shows "Time for a quick review" and drops to Confident only if the review is below 70%.
- **Storage:** `topic_mastery` (learner, topic, level, evidence JSON, updated_at) and `mastery_events` (history, for parents and the Strength Map in Sprint 7).
- **Rewards:** badges for first topic mastered, five topics, a whole term; avatar milestones call `AvatarService::awardMilestone('topic_mastered')` (Sprint 2C).
- **Plan:** mastered topics are ticked in the plan; catch-up items close when their topic reaches Confident.
- **Weekly limit** (Standard: 5 lessons a week) counted from Monday 00:00 Africa/Johannesburg, shown kindly to the learner ("You've done 5 lessons this week — great work!").

---

## 6. API summary

| Method and path | Who |
|---|---|
| `GET /api/v1/learners/{uuid}/lessons/{content}` (published version, scoped by curriculum access) | child session, teen, parent |
| `POST …/lessons/{content}/attempts`, `PATCH …/attempts/{id}` (step state), `POST …/attempts/{id}/answers` | child session, teen |
| `POST /api/v1/learners/{uuid}/topics/{topic}/assessments` (`kind`: check or test), `POST …/assessments/{id}/responses`, `POST …/assessments/{id}/finish` | child session, teen |
| `GET /api/v1/learners/{uuid}/mastery` | parent, child session, teen |
| HQ: bank, blueprints, coverage | HQ content roles |

---

## 7. Acceptance and demo

1. A Grade 4 learner starts a Fractions coaching session on a low-end Android phone; questions get harder after correct answers and easier after mistakes, using fraction bars, a number line and drag and drop; the learner leaves halfway and finishes on the website, then sees strengths and "needs work".
2. The learner takes the topic test (Premium); marks and explanations are shown; mastery moves to Mastered; a badge and the "master your first topic" avatar item unlock.
3. A Standard learner gets topic checks only and the weekly lesson limit; the parent sees an upgrade card, the child does not.
4. A 6-year-old completes a coaching session entirely by listening and tapping.
5. Every interaction type marks the same answer the same way on web, app and server (shared tests).

## 8. Needed from Lumora

| Item | Needed by |
|---|---|
| Badge names and wording | Mid-sprint |
| Voice choice per language (device, Azure or Google) and Azure/Google accounts if used | Start of sprint |

## 9. Risks

| Risk | Mitigation |
|---|---|
| Interactions differ between web and app | Shared definitions and marking in `packages/core`; server re-marks |
| Low-end devices struggle | 50 KB budget per renderer, test on a R1,500 Android phone every sprint |
| Mastery rules feel unfair | Rules editable in HQ settings; parents see evidence; no visible numbers for children |
