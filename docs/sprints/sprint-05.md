# Sprint 5 · Learning path and Lum AI core

Phase 1 (Launch) · Weeks 11–12 · Teams A and B · **Status: approved 18 Dec 2026; revised 18 Dec 2026 to add photo questions (S5-5); delivered 19 Dec 2026 (PRs #18, #19, #20 and the 5D PR)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Learn home: grade path, today's lessons, continue learning, catch-up topics · Consistency calendar (no penalties) · Weak topics linked to the exact lesson |
| B · Platform | Lum AI service: answers grounded in approved content (retrieval), hint-first policy · No help during active tests; safety filters; usage limits by plan · AI provider settings and cost tracking in HQ |

**Demo:** a learner follows the grade path; Lum AI gives a hint grounded in the lesson, not the answer.

**Needed from Lumora:** approval of Lum AI's tone and safety rules (draft in §5.4).

### Decisions (approved 18 Dec 2026)

| # | Decision |
|---|---|
| S5-1 | Lum AI daily messages: Standard 0, Premium 30, Platinum 100 (Sprint 2 entitlements, editable in HQ → Plans). |
| S5-2 | No streaks, counters or penalties. The calendar shows learning days against a weekly goal set by the learner or parent. |
| S5-3 | Lum AI answers only from approved Lumora content and the item on screen; it never gives a final answer before the learner has tried. |
| S5-4 | No Lum AI during an active topic test. |
| S5-5 | **Ask by text, voice or photo.** The learner can photograph or upload a question (homework, textbook page, own working). A vision model reads it; Lum AI coaches on it with the same hint-first rules. Images are moderated and not kept, unless the learner saves the conversation. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khanmigo (US) | Socratic hints; parents see chats; flagged chats emailed to an adult | Large study found little benefit beyond practice because students rarely used it; maths accuracy rated limited | Help built into the exact lesson step; calculation check for maths answers |
| Oak's Aila (UK) | Retrieval from its own lessons; separate moderation model | Teachers only | Same grounding and moderation, for learners, in SA languages |
| Duolingo (US) | Daily habit | Streak anxiety; engagement over learning | Calm calendar, weekly goal, nothing lost |
| Atom Learning (UK) | Weekly plan resumes after a missed week | Tasks rather than a path through the term | Grade path by CAPS term with catch-up stops |
| Maski, FoondaMate (SA) | WhatsApp tutors with wide reach | Not tied to a curriculum path or mastery; parents can't see | In-app, curriculum-grounded, parent-visible under 14 |

---

## 3. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **5A** | A | Learn home per world on web and app; continue learning; catch-up; weak topics → exact lesson step |
| **5B** | A | Consistency calendar and weekly goal |
| **5C** | B | Lum AI service: retrieval index, hint ladder, maths checking, moderation, test lock |
| **5D** | B | Providers, fallback, limits, cost tracking and budgets in HQ |

---

## 3a. What 5A delivered (19 Dec 2026)

- **One call for the home**: `GET /learners/{uuid}/home` (`App\Domain\Home\LearnerHome`) returns today's topics, where to continue, topics due a review, skills to strengthen, this term's trail and term-by-subject progress. In tests the response stays well under 15 KB.
- **Today**: the next unfinished plan items taken one subject at a time, catch-up first, up to a daily target. The default is 2 topics for Little, 3 for Rising and 4 for Studio. A parent can change it from 1 to 6 (`PUT /learners/{uuid}/home`; the child's session cannot). Catch-up stops say "Getting ready for …".
- **Continue**: the unfinished coaching session from the last 14 days, showing how far it got, or the topic check or test still in progress.
- **Weak topics → exact skill**: skills answered below 60% in the last 30 days (at least 3 answers, the latest 10 counted) in topics not yet mastered. Each opens the coach focused on that skill, which asks about it in the first half of the session (`focus` on `POST …/coach`). Under the coaching model (S4-5) this replaces the old "lesson step" link.
- **Per world, web and app, same design**:
  - Sunny Clay: big picture cards for today, and Lumi reads out what is next.
  - Sunrise Trail: Continue, Today, the term trail (done ✓, mastered ★, today highlighted), review and strengthen.
  - The Studio: search my topics, Continue, Today beside the term by subject, review and strengthen.
- **Lumi's line** now speaks to what comes next ("Welcome back! Let's finish …" or "Next up: …"). The Sprint 1 placeholders (trail, rings, "Lum AI arrives…") are gone. The Ask Lumi bar comes back working in 5C.
- **Parents**: "Topics a day" in the Learning tab (web) and card (app).
- **Tests**: `LearnerHomeTest` (4 tests). Checks: Pest passed 304 of 304, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3b. What 5B delivered (19 Dec 2026)

- **Learning days**: `learning_days` keeps one row per learner per South African day. Every coaching or test answer adds to it (time per answer is capped at 5 minutes), and a finished session, check or test marks it complete. A day counts when something was finished or at least 3 questions were answered. Offline answers count on the day they were given. Nothing stores or works out consecutive days.
- **Weekly goal** (`learner_profiles.weekly_goal`, 1–7, default 3): the parent can always set it. Learners in Sunrise Trail and The Studio can set their own; for Little Builders it is the parent's choice.
- **Shared wording** (`@lumora/core` `weekSummary`, plus `weekDates`, `monthGrid`, `shiftMonth`, `todayInSouthAfrica`, all tested): "3 learning days this week. Goal reached! You mastered Fractions." It is kind at zero and never mentions missed days.
- **Screens, web and app**: a week strip of seven calm dots on the home page, a month calendar with the goal picker on Me, and learning days plus the goal for parents.
- **API**: `GET /learners/{uuid}/calendar?month=YYYY-MM` (with `can_set_goal`), `PUT /learners/{uuid}/weekly-goal`. The home response now includes `learning_week`.
- **POPIA export**: now has a `learning` section: goals, subjects, targets, mastery and its history, badges, coaching sessions, checks and tests, answers and learning days.
- **Checks**: Pest passed 307 of 307, Larastan reported 0 errors, core tests passed 63 of 63, typecheck passed, and the Vite build and Expo Android export both completed.

## 3c. What 5C delivered (19 Dec 2026)

- **Grounded in Lumora's lessons**: published content is split into passages (`content_chunks`: explanation paragraphs, key words, worked examples and each question's worked solution). Passages are re-indexed on every publish and removed when content is withdrawn; `lum:reindex` rebuilds them all. Search covers only the learner's own grade subjects and plan topics, and the current topic always comes first. Each reply links its source ("From your lesson: Common fractions").
  - *Change from §5.1:* retrieval uses Postgres full-text search, not pgvector embeddings. Passages are short and already limited to the learner's own topics, so exact-term search works well and costs nothing per passage. It also works on any Postgres; the local database has no pgvector. Embeddings can be added later behind `Retriever` without changing anything else.
- **Hint ladder** (§5.2), one rung per request: nudge → key idea → one step → full explanation. The full explanation comes only after the learner has tried, or once the question is finished. A deterministic check stops the answer slipping out early: a reply that states the question's answer below rung 4 is rewritten, and if it happens again a safe coaching line is sent instead.
- **Maths check**: every "expression = number" claim in a reply is evaluated (+ − × ÷, brackets, fractions, SA-style thousands). A wrong claim triggers one rewrite, then the safe fallback.
- **Order of checks for every message**:
  1. Consent (`ai_tutor`).
  2. Plan: Standard has no Lum AI; Premium gets 30 messages a day and Platinum 100, counted from 00:00 SAST.
  3. **Test lock**: no help while a check or test is open (server-enforced).
  4. Photo safety.
  5. At-risk signs: never sent to a model. The child gets a caring reply with Childline 116 and SADAG, and the parent is told once a day by e-mail or SMS, without quoting the child.
  6. Moderation (blocklist plus OpenAI moderation when it is set up).
  7. Model call.
  8. Maths check, then answer-leak check.
  9. Output moderation.
- **Privacy**: names, phone numbers, e-mail addresses, ID numbers and street addresses are removed before text is sent, and no learner identifiers go to the provider. Conversations are kept 12 months (`lum:prune`, hourly) and are in the POPIA export. Parents can read chats until the child turns 14; after that they are private to the teen.
- **Photo questions** (S5-5): the camera or an upload, shrunk on the device to 1280 px and about 300 KB. A vision model first checks the photo is safe, then transcribes it. Photos of faces or personal documents are politely refused. Photos are deleted within the hour unless the learner saves the chat, which keeps it for 12 months.
- **Voice**:
  - The website uses the browser's own speech recognition.
  - The app records a short clip (AMR-WB on Android, 16 kHz WAV on iPhone), which `POST …/lum/transcribe` turns into text with Google, or with Azure for WAV.
  - Either way the learner checks the words before sending.
  - Voice needs the `voice_input` consent and a speech service set up in HQ.
- **Screens, web and app, same design**:
  - "Ask Lumi" bar on the home page.
  - "✦ Ask Lumi" on every coaching question (passing the question, attempts and finished flag) and on topic pages.
  - The chat sheet has type, mic and photo controls, plus "Save this chat".
  - Little Builders hear Lumi's replies.
  - Parents get a "Lum AI chats" card.
- **Shared client**: `@lumora/api-client` now sends FormData as multipart, for photo and voice uploads.
- *Change from §6:* replies arrive whole, not streamed; streaming comes with the full chat in Sprint 6.
- **Tests**: `LumAiTest` (9 tests): indexing, ladder and answer leaks, maths fallback, test lock, plan and consent limits and the midnight reset, at-risk path and parent alert, photo reading, face refusal and pruning, parent visibility under and over 14, the maths evaluator, and removing personal details. Checks: Pest passed 316 of 316, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.
- **Still needs Lumora**: approval of the tone and safety rules (§5.4, in `LumPrompts::RULES`), the final helpline list (`Safety::HELPLINES`), and AI and speech provider accounts.

## 3d. What 5D delivered (19 Dec 2026)

- **Who does which work** (`ai_routes`, HQ → AI): a primary and a fallback provider and model for Lum AI tutor, Lum AI photo reading, content generation, content review and curriculum reading. Changes apply from the next call, with no deploy. Without a route, the primary integration is used. The gateway tries, in order: a provider the caller prefers (the review's second opinion), then the route's primary and fallback, then any other enabled provider.
- **Budget** (HQ → Settings, one monthly figure): HQ admins are e-mailed once a month at 80% and again at 100%, and both are audited. At 100%, bulk content generation pauses (as before) and Lum AI moves to its fallback model, cheaper first. It is **never switched off**.
- **Cost reports**: this month by day, by kind of work, by plan (learner calls grouped by the learner's current plan) and by provider and model, with tokens. Today's Lum AI questions, learners and cost are shown too. Lum AI requests now carry the learner's id inside Lumora only, so cost can be reported by plan; it is never sent to the provider.
- **Care queue**: flagged Lum AI conversations, with the flags on each message. HQ admins and Support can read them and mark them reviewed (audited). Support sees only the queue, not routes or spend.
- **Limits**: Lum AI allows 10 messages a minute per learner and 60 a minute per network address (shared school Wi-Fi), in addition to the daily plan limits from 5C.
- **Standard parents** see Lum AI in the upgrade card (web and app); the child never does.
- **Tests**: `HqAiTest` (4 tests): routing and fallback, budget switch and alerts, HQ access by role and review, and the rate limit. Checks: Pest passed 320 of 320, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 4. Team A specification

### 4.1 Learn home (5A)

| World | Layout |
|---|---|
| Sunny Clay | Three big picture cards for today; Lumi says what's next; one tap to start |
| Sunrise Trail | The term trail with today's stops, "Continue", and catch-up stops marked "Getting ready for …" |
| The Studio | Today's list, this week's plan by subject, weak topics panel, quick search of my topics |

- **Today's lessons:** next plan items per subject, capped by a daily target the parent can set (default 2 for Little, 3 for Rising, 4 for Studio).
- **Continue learning:** the last unfinished lesson or test check (from Sprint 4 attempts).
- **Weak topics:** topics at Practising with recent misses, or below 70% on a check; each links to the exact lesson step for the missed skill (`/lessons/{content}?step={n}`), not the topic page.
- **Offline:** the app caches today's lessons (Sprint 4 cache).
- **Endpoint:** `GET /api/v1/learners/{uuid}/home` returns all blocks in one call, small enough for low data (< 15 KB).

### 4.2 Consistency calendar (5B)

- Month view of learning days (a day counts when at least one lesson step, practice set or check is completed).
- **Weekly goal:** 1–7 days, set by the learner (Rising, Studio) or parent (Little). Default 3.
- Weekly summary card: "3 learning days this week — you mastered Fractions."
- Nothing is lost for a missed day; no counter of consecutive days; no reminder after 19:00 (Sprint 6 quiet hours).
- Table `learning_days` (learner, date, minutes, items) filled from attempts.

---

## 5. Team B specification

### 5.1 Retrieval index (5C)

- `content_chunks` (pgvector): published content versions split into chunks (step, worked solution, explanation) with `topic_id`, `grade_id`, `subject_id`, `language`, `embedding vector(1536 or provider size)`.
- Re-indexed on publish and roll-back; old versions removed.
- Query scope: the learner's grade and subjects plus catch-up topics, same as `CurriculumAccess`.

### 5.2 Hint ladder and context (5C)

- Every Lum AI request carries context: current screen (lesson step, practice item or free question), learner's last answer, attempt count, world.
- **Ladder** for an item: 1 nudge (question back) → 2 hint (the key idea) → 3 worked step (one step shown) → 4 full explanation, only after at least one attempt and the three earlier rungs, or after the item is finished.
- Free questions ("What is photosynthesis?") answer from retrieved chunks with the source topic linked ("From your lesson: Plants and food"). Outside the curriculum: a kind refusal and a suggestion.
- **Maths check:** when the answer involves a calculation, Lum AI's numeric claims are checked by a deterministic evaluator (expression parser) before sending; a mismatch triggers a regenerate or a safe fallback ("Let's work it out together").
- **Tone by world:** Sunny Clay (short, warm, read aloud), Sunrise Trail (friendly coach), The Studio (concise tutor). English in Sprint 5; isiZulu in Sprint 6.

### 5.2a Photo and voice questions (5C, S5-5)

- **Photo:** camera or upload (web and app); compressed on the device to under 300 KB; read by a vision-capable model chosen in HQ.
- The extracted question is matched to the learner's topics (retrieval), so help stays in the curriculum; outside it, a kind refusal.
- Maths in a photo is transcribed, then checked by the deterministic evaluator before any numeric claim.
- **Image safety:** an image moderation check runs before anything else; images showing faces or personal documents are refused politely; images are deleted after processing unless the learner saves the conversation (then kept 12 months, included in the POPIA export).
- **Voice:** speech-to-text on the device (app) or in the browser, with Azure or Google as an HQ option; the transcript is shown before sending.
- Photo questions count as one message each against the daily limit.

### 5.3 Safety (5C)

- **Test lock:** while `assessment_attempts.status = in_progress`, Lum AI returns "I'll help as soon as your test is done" (server-enforced).
- **Input and output moderation** by a separate model call (provider moderation endpoint or a small classifier prompt): self-harm, abuse, sexual content, personal data, bullying. Blocked messages get a caring response; self-harm signals show local helplines (SA) and alert the parent (Sprint 6 notifications; email until then).
- **Personal data:** names, numbers and addresses stripped from prompts; no learner identifiers sent to the provider; zero-retention options enabled where the provider offers them.
- **Logging:** `ai_conversations` and `ai_messages` (learner, role, text, context ref, flags, tokens, cost, provider, model). Kept 12 months, included in the POPIA export.

### 5.4 Draft tone and safety rules (for Lumora approval)

1. Lum AI helps you learn; it does not do your work.
2. It always asks what you tried before showing a step.
3. It only uses Lumora lessons and your current question.
4. It never pretends to be a person, and never asks for personal details.
5. It never helps during a test.
6. It never discusses topics unsafe for children; it points to a trusted adult and helplines when someone may be at risk.
7. It is kind about mistakes and never compares learners.

### 5.5 Providers, limits and cost (5D)

- **HQ → Integrations → AI:** primary and fallback provider and model per purpose (tutor, moderation, embeddings, studio). Live tester: a short completion and an embedding.
- **Limits:** `entitled:lum_ai` middleware counts messages per learner per day (Africa/Johannesburg). Standard shows Lum AI as a preview card to the parent; the learner sees "Lum AI is part of Premium — ask a grown-up".
- **Cost:** tokens × price per model stored per message; HQ report by day, plan, provider and model; monthly budget with alerts at 80% and 100%; at 100% the tutor switches to the cheaper fallback model, never off.
- **Rate limits:** per learner (10 messages a minute) and per IP.

---

## 6. API summary

| Method and path | Who |
|---|---|
| `GET /api/v1/learners/{uuid}/home` | child session, teen |
| `GET /api/v1/learners/{uuid}/calendar?month=` , `PUT …/weekly-goal` | child session, teen, parent |
| `POST /api/v1/learners/{uuid}/lum/messages` (context + text, optional image upload) → streamed reply | child session, teen |
| `GET /api/v1/learners/{uuid}/lum/conversations` | parent (under 14), teen |
| HQ: AI settings, cost report, flagged messages queue | HQ admin, support |

---

## 7. Acceptance and demo

1. A Rising Builder opens Learn home, continues yesterday's lesson, finishes a catch-up stop, and the trail moves on.
2. On a fractions item the learner asks Lum AI for help: it asks what they tried, then gives a hint from the lesson; the full answer only after an attempt.
3. During a topic test Lum AI is unavailable.
7. A learner photographs a textbook fractions question; Lum AI reads it, links it to the Fractions topic and coaches with a hint; the image is not kept.
4. A harmful message is blocked, the learner gets a caring reply with helplines, and the parent is alerted.
5. A Standard learner sees no Lum AI; a Premium learner's 31st message of the day is politely declined.
6. HQ shows today's AI cost by plan and model; switching provider in HQ takes effect without a deploy.

## 8. Needed from Lumora

| Item | Needed by |
|---|---|
| Approval of Lum AI tone and safety rules (§5.4) | Start of sprint |
| AI provider accounts (primary and fallback) and monthly budget | Start of sprint |
| Safeguarding contact and helpline list to show | Mid-sprint |

## 9. Risks

| Risk | Mitigation |
|---|---|
| Learners don't use Lum AI (Khanmigo finding) | Help lives on the lesson step itself, one tap, read aloud for young learners |
| Wrong maths from the model | Deterministic calculation check; retrieval from approved worked solutions |
| Cost overrun | Per-plan limits, budgets, cheaper fallback model |
| Unsafe content | Two-way moderation, parent alerts, logs, no personal data sent |
