# Sprint 3 · Onboarding and curriculum

Phase 1 (Launch) · Weeks 7–8 · Teams A and B · **Status: approved 18 Dec 2026** (roadmap and decisions in the [Sprints 3–7 review](https://claude.ai/artifact/UsTNpo7zoyPYVwhfm1RiQq))

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Onboarding flow: grade, language, avatar, goals, parent mode for ages 1–3 · Placement check engine: short, adaptive, no score shown, by subject · Personal plan generator: grade path plus catch-up topics |
| B · Platform | Curriculum Map (CAPS): grade, subject, term, topic, outcomes, managed in HQ · Content model: lessons, examples, practice items, media, languages · AI Content Studio v1: generate, review, approve, publish with version history |

**Demo:** a new 11-year-old completes onboarding in about 15 minutes and sees a personal Grade 6 plan.

**Needed from Lumora:** CAPS topic lists for the launch subjects; first reviewers for AI-generated content.

### Decisions (approved 18 Dec 2026)

| # | Decision |
|---|---|
| S3-1 | **Every CAPS subject from Grade R to 12 is in scope.** Each learner sees only the subjects of their own grade. Earlier grades reach them only as catch-up lessons in their plan. |
| S3-2 | **Grades 10–12:** the learner chooses their seven subjects at onboarding: Home Language, First Additional Language, Mathematics or Mathematical Literacy (or Technical Mathematics), Life Orientation and three electives. A change needs the parent's approval. |
| S3-3 | **Ages 1–4 (before Grade R):** no CAPS subjects. Early-learning activities arrive later in Phase 1; Sprint 3 gives them the onboarding, avatar and a "Play and explore" home only. |
| S3-4 | **Placement:** 8–12 adaptive questions per subject, about 5–7 minutes, no score or grade level shown to the child. |
| S3-5 | **In-app purchase** (Apple) and Google Play Billing for Premium and Platinum ship in this sprint (from Sprint 2, D1). |
| S3-6 | **Content rollout:** the map and subject access cover every subject from day one. Lessons fill in by priority (Mathematics, languages, Natural Sciences first). A subject without approved lessons shows "Coming soon", never disappears. |
| S3-7 | **Moving up a grade:** in January, after the parent confirms. Mastery and history carry over. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short for SA families | Lumora adds |
|---|---|---|---|
| IXL (US) | Diagnostic pinpoints level and builds an action plan of next skills | About 45 minutes per subject; shows grade levels; US curriculum | 5–7 minute placement, no score shown, CAPS-mapped |
| Atom Learning (UK) | Weekly plan that adapts and picks up after a missed week | Built for UK exams and calendar; subscription for one exam track | Plan built on the CAPS term calendar for every subject in the grade |
| Khan Academy / Khanmigo (US) | AI tools to draft lessons and questions; teachers review AI questions | One teacher at a time; no shared reviewed library; English-first | Studio with named reviewers, approval, version history, SA languages |
| Siyavula (SA) | CAPS-aligned adaptive practice, trusted by schools | Mathematics Gr 8–12 and Physical Sciences Gr 10–12 only | All CAPS subjects R–12 in one map |
| Paper Video (SA) | CAPS video lessons by grade | Video-only; no placement; no plan | Placement → plan → lesson loop |

---

## 3. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **3A** | B | Curriculum Map in HQ: phases, grades, subjects, grade–subject rules (FET choices), terms, topics, outcomes, prerequisites; CSV import; versioning |
| **3B** | B | Content model and AI Content Studio v1: lessons, examples, practice items, media, languages; generate → review → approve → publish; history |
| **3C** | A | Onboarding (all ages, web + app) and the placement engine |
| **3D** | A + B | Personal plan generator; Apple and Google in-app purchase |

Every learner-facing screen ships in both codebases (Inertia web, Expo app) in the same sub-sprint, same design. HQ is web only.

---

## 4. Team B specification

### 4.1 Curriculum Map (3A)

Builds on the Sprint 0 tables (`phases`, `grades`, `subjects`, `grade_subject`, `topics`).

| Table | Change or new columns |
|---|---|
| `subjects` | add `group` (fet_group_a, fet_elective, phase_core), `caps_code`, `sort`, `colour`, `icon` |
| `grade_subject` | add `selection` (`fixed`, `choose_language_hl`, `choose_language_fal`, `choose_maths`, `elective`), `min_choices`, `max_choices` |
| `curriculum_versions` *(new)* | `id`, `label` (e.g. "CAPS 2026"), `status` (draft, active, retired), `activated_at`, `notes` |
| `topics` | add `curriculum_version_id`, `weeks` (CAPS term weeks), `weight` |
| `outcomes` *(new)* | `topic_id`, `code`, `statement`, `sort` |
| `topic_prerequisites` *(new)* | `topic_id`, `requires_topic_id` (may be a lower grade), `strength` (essential, helpful) |
| `learner_subjects` *(new)* | `learner_profile_id`, `subject_id`, `grade_id`, `chosen_at`, `approved_by_user_id` (FET changes) |

- **HQ → Curriculum** (roles: admin, curriculum editor; new role `curriculum`):
  - Tree view grade → subject → term → topic → outcomes, drag to reorder, edit in place.
  - Prerequisite picker across grades, with a cycle check.
  - CSV import per subject and grade (columns: term, sequence, title, caps_reference, weeks, outcomes, prerequisites). Dry run shows the changes before applying.
  - A new curriculum version is edited as a draft and activated in one step. Learner history keeps the topic it was recorded against.
- **Seeder:** phases, grades (EY1–EY4, R, 1–12), and the CAPS subject list per phase with selection rules. Topic lists come from Lumora by CSV.
- **API:** `GET /api/v1/learners/{uuid}/subjects` (the learner's subjects only), `GET /api/v1/subjects/{code}/topics?grade=` (scoped to the learner's grade unless the topic is a catch-up item in their plan).
- **Access rule** in `CurriculumAccess`: a learner may read a topic if it is in their grade and one of their subjects, or if it is in their active plan as catch-up. Enforced by a policy on every content endpoint.

### 4.2 Content model (3B)

| Table | Columns |
|---|---|
| `content_items` | `uuid`, `topic_id`, `type` (lesson, worked_example, practice_item, media), `language`, `status` (draft, in_review, changes_requested, approved, published, archived), `current_version_id`, `created_by`, `source` (ai, human, import) |
| `content_versions` | `content_item_id`, `number`, `body` (JSON, schema per type), `prompt` (for AI drafts), `model`, `provider`, `cost_cents`, `created_by`, `created_at` |
| `content_reviews` | `content_version_id`, `reviewer_id`, `decision` (approve, request_changes, reject), `comments`, `checklist` (JSON: accuracy, CAPS alignment, age-appropriate, language, bias) |
| `media_assets` | `uuid`, `kind` (image, audio, video), `disk`, `path`, `alt_text`, `licence`, `width`, `height`, `bytes`, `low_data_variant_path` |

- **Body schemas** (versioned JSON, validated on save):
  - *Lesson:* steps (hook, teach, example, guided practice, independent practice, summary), each with text, media and read-aloud text.
  - *Practice item:* stem, interaction type (from Sprint 4; Sprint 3 supports multiple choice and numeric), answer key, worked solution, misconception tags, difficulty 1–5, skills.
- **Languages:** one content item per language. A translation links to its source item and is reviewed separately.

### 4.3 AI Content Studio v1 (3B)

- **Generate:** pick topic, type, language, count; the Studio builds a prompt from the topic, outcomes, grade, world tone guide and an example. Provider and model come from HQ → Integrations (OpenAI, Anthropic or Gemini; fallback provider). Drafts are created as `draft` with prompt, model and cost stored.
- **Review:** a queue per reviewer and subject; side-by-side view of the draft and the topic outcomes; checklist; comments; approve, request changes or reject. A reviewer cannot approve their own generation.
- **Publish:** approved items go live per topic; learners only ever receive `published` versions. Roll-back publishes an earlier version.
- **History:** every version, review and publish is kept and audited.
- **Cost:** spend per subject and month in HQ, with a monthly budget alert (setting).
- **Roles:** `content_editor` (generate, edit), `content_reviewer` (review per assigned subjects and languages), admin (publish settings).
- **Safety:** generation runs on a queue; outputs pass a moderation check before reaching a reviewer; no learner data is sent to the provider.

### 4.4 In-app purchase (3D)

- **Apple:** StoreKit 2 subscriptions for Premium and Platinum (product IDs from `plans.apple_product_id`). Server verifies with the App Store Server API and receives App Store Server Notifications v2 (signed JWS, verified against Apple's certificate chain).
- **Google:** Play Billing subscriptions (`plans.google_product_id`). Server verifies with the Google Play Developer API and receives Real-time Developer Notifications through a Pub/Sub push endpoint.
- **App library:** `react-native-iap` (or the current Expo-recommended module at build time), installed with `npx expo install`; requires an EAS development build.
- **Mapping:** a store purchase creates a `subscriptions` row with `source` apple or google, linked to the learner chosen in the app behind the parent PIN. Entitlements are identical to web subscriptions.
- **Rules:**
  - Purchases only behind the parent gate; never from a child session.
  - The app shows prices from the store, not from Lumora.
  - A learner already on a web plan sees "This plan is managed on the website"; a store plan is changed in the store (already enforced in 2B).
- **Credentials** in HQ → Integrations (App Store Connect key, Play service account), never in `.env`.
- **Restore purchases** and **manage subscription** links as the stores require.

---

## 5. Team A specification

### 5.1 Onboarding (3C)

Stepped, one question per screen, progress bar, back at any step, resumable. Same steps on web and app.

| Step | Ages 1–3 (parent mode) | Ages 4–7 | Ages 8–13 | Ages 14–18 |
|---|---|---|---|---|
| 1 · Grade | Parent confirms "not at school yet" | Grade R–2 picture choice, read aloud | Grade picker | Grade picker |
| 2 · Languages | Parent picks home language | Home language (and FAL from Grade 1) | Home Language and FAL | Home Language and FAL |
| 3 · Subjects | — | Fixed set shown | Fixed set shown | Grades 10–12: choose Mathematics stream and three electives (with "What is this subject?") |
| 4 · Avatar | Parent and child together | Little builder (2C) | Rising builder | Studio builder |
| 5 · Goals | Parent picks 1–2 ("talk more", "count") | "What do you love?" pictures | Pick up to 3 goals (e.g. "do better in Maths") | Goals plus "what I'm aiming for after school" (optional) |
| 6 · Placement | Skipped | Short play-based check (Maths, language) | 5–7 min per subject, all subjects or "later" | Same |
| 7 · My plan | "Play and explore" home | Plan | Plan | Plan |

- The parent can complete steps 1–3 and hand over the device; the child does 4–6.
- **Grade sanity check:** if the chosen grade differs by more than one year from the age-typical grade, ask the parent to confirm (no blocking).
- **Data:** `learner_profiles.grade_id`, `learner_subjects`, `learner_goals` (new: `learner_profile_id`, `goal_key`, `text`), `onboarded_at`.
- **Time target:** about 15 minutes for an 11-year-old including placement in 2 subjects; placement for the rest can be deferred.

### 5.2 Placement engine (3C)

- **Item pool:** published practice items tagged with topic, prerequisite level (current grade, one below, two below) and difficulty.
- **Algorithm:** start at the current grade's term-1 topics; adaptive step up or down the prerequisite graph; stop when the estimate is stable (two consecutive consistent answers at a level) or at 12 items. Output per subject: `start_topic_id`, a list of gap topics with confidence, and a "secure up to" topic.
- **Child-facing:** no score, no "wrong" sound; each answer gets a neutral "Thanks!" and progress dots. End screen: "Great, we know where to start."
- **Parent-facing:** "We found 3 topics to strengthen in Mathematics" with the list.
- **Low data:** items are text and small SVG; no video; can pause and resume.
- **Little Builders:** picture tasks read aloud (counting, matching, letter sounds); results feed the plan only, never shown.
- **Tables:** `placement_sessions` (learner, subject, status, started_at, finished_at), `placement_answers` (session, content_version, answer JSON, correct, ms), `placement_results` (session, start_topic_id, gaps JSON, secure_topic_id).

### 5.3 Personal plan (3D)

- **Inputs:** grade, subjects, current CAPS term and week (school calendar per year in HQ settings), placement results, goals.
- **Output** (`learner_plans`, `plan_items`): per subject, the current term's topics in order (the grade path) plus catch-up items for gap topics, inserted just before the first current topic that needs them. Each catch-up item has `reason` ("needed for Fractions").
- **Regenerated** when placement, grade, subjects or term changes; finished items stay finished.
- **Learner view:** "My plan" per world (Little: three picture cards for today; Rising: a trail; Studio: a weekly list). Lessons themselves arrive in Sprint 4; until then items open the topic summary.
- **Parent view:** plan per child with "Why this?" on catch-up items.

---

## 6. API summary

| Method and path | Who |
|---|---|
| `GET /api/v1/curriculum/grades/{code}/subjects` (exists) | public |
| `GET /api/v1/learners/{uuid}/subjects`, `PUT …/subjects` (FET choice; parent approval when changing) | parent, child session, teen |
| `POST /api/v1/learners/{uuid}/onboarding` (steps), `GET …/onboarding` | parent, child session |
| `POST /api/v1/learners/{uuid}/placements`, `POST …/placements/{id}/answers`, `POST …/placements/{id}/finish` | child session, teen |
| `GET /api/v1/learners/{uuid}/plan` | parent, child session, teen |
| `POST /api/v1/store/apple/verify`, `POST /api/v1/store/google/verify` | parent (app, behind PIN) |
| `POST /api/v1/webhooks/apple`, `POST /api/v1/webhooks/google` | store servers (verified) |
| HQ: `/hq/curriculum…`, `/hq/content…` | HQ roles |

---

## 7. Acceptance and demo

1. An 11-year-old in Grade 6 onboards on the app: grade, languages, avatar, goals, placement in Mathematics and English in about 15 minutes, and sees a plan with this term's topics plus two catch-up topics with reasons. The same plan shows on the website and in the parent portal.
2. A Grade 10 learner chooses Mathematical Literacy and three electives; sees only those seven subjects; changing an elective asks the parent.
3. A 2-year-old is onboarded by a parent in parent mode and gets the "Play and explore" home.
4. HQ imports a CAPS topic CSV for Grade 6 Mathematics, generates five practice items with the Studio, a reviewer approves three and requests changes on two; only the three published items appear in placement.
5. A parent buys Premium in the iOS sandbox and in the Play test track; entitlements update on web and app; a cancelled store subscription keeps access to the period end.
6. A Grade 6 learner cannot open a Grade 5 topic directly, but can open the Grade 5 catch-up lesson in their plan.

## 8. Needed from Lumora

| Item | Needed by |
|---|---|
| CAPS topic lists per grade and subject (CSV template provided), Mathematics, languages and Natural Sciences first | Start of sprint |
| First content reviewers (names, subjects, languages) | Mid-sprint |
| School calendar for 2027 (term dates) | Start of sprint |
| App Store Connect and Google Play Console access; products created for Premium and Platinum | Start of sprint |
| AI provider account(s) for the Studio | Start of sprint |

## 9. Risks

| Risk | Mitigation |
|---|---|
| Content volume for every subject R–12 | Map first, priority subjects first, "Coming soon" for the rest; weekly review quota agreed with Lumora |
| AI drafts with errors | Mandatory human review; checklist; no self-approval; moderation pass |
| Store review delays | Submit a TestFlight and Play internal build early in the sprint |
| Placement too short to be accurate | Results are "confidence" not grades; the plan keeps adapting from Sprint 4 mastery evidence |
