# Sprint 10 · Labs, skills, badges and portfolio

Phase 1 (Launch) · Weeks 21–22 · Teams A and B · **Status: complete 20 Dec 2026 (10A–10D merged). Earlier: plan approved 19 Dec 2026 (Sprints 7–14 review); spec written 20 Dec 2026; in build**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Virtual lab engine and Make & show (photo, video, voice evidence) · Launch skills wired: Engineering & Building, Science & Nature, Creative Making · Badges engine and celebration animations; avatar items earned by milestones |
| B · Platform | School Hub setup: schools, classes, educators, learner linking (no duplicates), licence · School-to-school data isolation · Portfolio v1 (projects, badges, milestones) |

**Demo:** a learner completes challenges in all three launch skills, earns a badge and an avatar item.

**Needed from Lumora:** the school pilot list (2–3 schools).

### Decisions

| # | Decision |
|---|---|
| S10-1 | **Three challenge engines, one framework.** A challenge is `build` (the Sprint 9 Workbench), `lab` (a virtual experiment) or `make` (Make & show). All three share skills, levels, steps, hints, attempts, unlocking, the Strength Map and the portfolio. |
| S10-2 | **Labs are honest models, not videos.** Each lab is a small model from a fixed catalogue (pendulum, plant growth, dissolving, shadows, floating and sinking). The learner changes one thing at a time, records results in a table, and answers a question. The server re-runs the model to check the answer, as in S9-1. |
| S10-3 | **Make & show is real-world making with evidence.** The learner makes something at home, then shares up to 3 photos, a video of up to 30 seconds (up to 20 MB) or a voice note of up to 60 seconds, plus a short reflection. Evidence is private to the learner, their parent and (from Sprint 11) their educator. |
| S10-4 | **Make & show is checked automatically, with no human review:** file type and size checks, location data removed from photos, moderation, and a vision model that confirms the evidence matches the brief and shows nothing unsafe. Evidence that fails is never shown to anyone; the learner gets a kind reason and can try again. A clear face of another child fails the check. |
| S10-5 | **Badges stay meaningful, never points.** Badges are data-driven rules (first challenge, a level complete, a skill complete, all three launch skills, first lab, first make, plus the Sprint 4 learning badges). Names are in English and isiZulu and editable in HQ. Each badge can also unlock an avatar item. A celebration plays once, is short, and respects reduced-motion and low-data settings. |
| S10-6 | **One learner, one profile.** Schools never create learner accounts. An educator shares a class code; the parent (or a teen with their own login) links the existing Lumora profile and gives consent. A learner can belong to one school at a time. Schools see only their own learners, classes and educators. |
| S10-7 | **Licences by seats.** HQ creates the school with a seat count and an end date. Linking stops at the seat count, and an expired licence hides the School Hub but never touches the learner's own data. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Labster (US) | Rich 3D virtual science labs for high school and university | Costly, heavy downloads, licensed through institutions | Light labs that run on any phone, for ages 8–18, free within the plan |
| PhET (US) | Free, well-designed science models | No structured tasks, records or progress | Experiments with a question, a results table and evidence on the Strength Map |
| Seesaw (US) | Learners show work through photo, video and voice; families see it | Teacher-led and class-bound; no automatic checks | Make & show at home, checked automatically, in a personal portfolio |
| ClassDojo (US) | Simple school–family link with class codes | Behaviour points by design | Class codes with consent and no points; badges for real skills |
| Oak National Academy (UK) | Free, high-quality lessons | No practical making or personal portfolio | Hands-on challenges across three skills |
| Siyavula (SA) | Curriculum-aligned practice with school dashboards | Maths and science practice only; no making or careers | Labs, building and making linked to careers and the Strength Map |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **10A** | A + B | Lab engine (shared models with fixtures, server re-check), challenge `engine` field, Science & Nature skill with launch labs, lab player on web and app, Skill Builder support for labs |
| **10B** | A + B | Make & show: evidence uploads (photo, video, voice), automatic checks, Creative Making skill with launch makes, player on web and app, Skill Builder support |
| **10C** | A + B | Badges engine (rules, English and isiZulu, HQ editor), avatar items earned by milestones, celebration animations; Portfolio v1 for learners and parents on web and app |
| **10D** | B | School Hub setup: schools and licences (HQ), school admins and educators, classes and class codes, learner linking with parent consent and no duplicates, isolation by school |

---

## 3a. What 10A delivered (20 Dec 2026)

- **Virtual lab engine, shared** (S10-2):
  - `@lumora/core` `labs.ts` holds five school-level models: **pendulum** (period from string length, and weight changes nothing, the classic surprise), **plant** growth from light and water (best in the middle), **dissolving** sugar from temperature and stirring, **shadow** length from sun angle, and **sink or float** from density.
  - It also covers trial validation (on the lab's ranges and steps), checks for enough different trials, a **fair test** (two trials differing in one thing), and the answer.
  - `App\Domain\Workbench\LabEngine` is the PHP port. Both are checked against `labs.fixtures.json` (18 model runs and 5 attempt checks).
  - **Outputs are always recomputed on the server**, so a client cannot claim a result.
- **One framework, more engines** (S10-1): `challenges.engine` is `build` or `lab` (`make` comes in 10B). `Workbench` sends each attempt to the right engine, validates the design for that engine, never sends a lab's correct answer, and rewards the first pass in the same way (Strength Map, portfolio, unlocking).
- **Science & Nature skill** (ages 8–18; nature and thinking), in English and isiZulu:
  - Level 1, Experiments: What makes a swing slower?; Help the bean plant grow; Sugar race.
  - Level 2, Measure it: Shadow detective; Sink or float.
  - Every reference solution must pass, or seeding stops.
- **Lab player on the website and in the app**:
  - A drawing for each lab that follows the settings: the pendulum swings at its real period (still with reduced motion).
  - The website uses sliders; the app uses − / + steppers (large targets, screen-reader friendly).
  - **Run** adds a trial to the results table, with a bar chart. Steps tick as trials are added, and hints are free.
  - The question, then **Check my experiment** on the server, with plain-word results and Next challenge.
  - Shared helpers `addTrial` and `labStepDone`; 30 new English and isiZulu strings.
- **HQ Skill Builder for labs**:
  - "New lab" on any level.
  - Choose the model and set the variable ranges (only that model's variables).
  - The question with 2–4 options and the correct one, the fewest trials and whether a fair test is needed, and steps that tick after N trials.
  - **Reference trials** run on the same model, with the answer. Publishing needs them to pass on the server.
- **Tests**: new `LabTest` (4) and `LabEngineTest` (23 fixture cases); `SkillBuilderTest` +1 (lab); core vitest lab fixtures and helpers. Checks: Pest passed 436 of 436, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed. Visual check: pendulum lab passed in Chrome.

## 3b. What 10B delivered (20 Dec 2026)

- **Make & show** (S10-3, S10-4), the third challenge engine (`make`):
  - **Photo**: up to 3, each up to 10 MB. **Video**: 1, up to 20 MB and **30 s by its real length** (ffprobe). **Voice note**: 1, up to 60 s.
  - Everything is kept on **private storage**. Photos are **re-encoded** to JPEG at up to 1600 px, which removes EXIF and location data.
  - **Automatic checks** run in a background job (`CheckMakeEvidence`), and the player polls until they finish:
    - **Photos and one video frame** (ffmpeg) go to a vision model, which checks that the picture matches the task, is safe, and shows **no faces and no personal details**.
    - **Voice notes** are transcribed (speech provider) and moderated.
  - Failed evidence gets a kind, fixed reason in English or isiZulu (never the model's own words) and is **never shown to the family**; only the learner sees their own upload.
  - With no AI or speech provider connected, evidence fails safely with "try again later" (photos) or "try a photo instead" (video or voice).
  - **Test**: enough *passed* evidence of the kinds the make allows, plus a reflection of at least N words that passes moderation. Evidence that failed can never be counted.
  - **Files**: `GET learners/{uuid}/evidence/{uuid}` streams with `private` caching and `nosniff`. The family sees only passed evidence; the learner can remove their own.
- **Creative Making skill** (creating and making) in English and isiZulu:
  - Make it: Paper bridge, Recycled robot, Clean-up poster.
  - Show it: Musical shaker (photo or voice), Stop-motion story (video or photo).
  - Each has materials (everyday, free or cheap), a safety note, steps and hints.
- **Players**:
  - **Website**: photo upload (camera on phones), a video with its length checked before upload, and voice recording with MediaRecorder (stops at 60 s).
  - **App**: camera or gallery (`expo-image-picker`, `videoMaxDuration: 30`, no EXIF) and voice recording (`expo-audio`, `forDuration: 60`). Evidence is shown with the learner's token (image, video). The app's permission texts now explain each use.
  - Both: status for each item (Checking…, Checked, Not shared with the reason), Remove, a reflection with a word count, steps that tick (`makeStepDone`), and Share my make.
- **HQ**: "New make" in the Skill Builder (the brief, materials, safety note, evidence kinds, minimum, reflection words, steps). There is no reference solution: each learner's evidence is checked.
- **Deployment**: the API image now installs `ffmpeg` for the video and voice checks.
- **Tests**: new `MakeAndShowTest` (4: re-encode and size, face check, family visibility, failed evidence never counted, reflection; kinds, limits, wrong files, removal; real video length and frame, voice without speech; no AI fails safely) and `SkillBuilderTest` +1. Checks: Pest passed 441 of 441, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3c. What 10C delivered (20 Dec 2026)

- **Badges engine** (S10-5). Badges are data, never points: each has a rule `{event, count}`, a name and a "what it is for" line in English and isiZulu, an icon, and optionally an **avatar item it unlocks**.
  - Events: `topic_mastered`, `challenge_passed`, `lab_passed`, `make_passed`, `level_complete`, `skill_complete`, `skills_tried`. The learning-engine badges (`first_session`, `term_complete`) keep a fixed rule.
  - 11 badges at launch: First steps, Topic master (star jersey), Five strong (graduation cap), Term champion, First build (sunglasses), Busy builder (3 challenges, trophy), Lab explorer, Maker (paintbrush), Level up, Skilled, All-rounder (a pass in all three skills).
  - Counts come from the learner's own passes in the database, so re-running a challenge or a race of requests can never award twice (`learner_badges` is unique). Each new badge sends the in-app `new_badge` notification.
  - Mastery badges now use the same engine. Avatar milestones are granted through the badge that names them, so each item has one clear reason.
- **Celebrations** on web and app: the badge, its line, and the avatar item with "Try it on". Confetti lasts 1.6 s and is skipped with reduced motion or low-data mode. A Workbench pass celebrates straight away (`celebrate` in the test reply); badges earned elsewhere (a topic mastered in a test) are picked up on the next screen (`GET learners/{uuid}/celebrations`). Only the learner's own session sees celebrations, so a parent opening the page never uses up the child's moment.
- **Portfolio v1** (S10-6 for learners and families), the same on web (`/learn/portfolio`) and app (`portfolio`, from Me):
  - Milestones: topics mastered, challenges, experiments, things made, skills finished, learning days.
  - Projects: builds with their picture (2D view of the saved design), labs with the results table and the learner's conclusion, makes with their **passed** photos, video or voice and the reflection. "Open again" returns to the challenge.
  - Badges earned, badges still to earn, and avatar items earned.
  - Parents see the same portfolio on the child's page (web and app), with a summary that opens to the full view.
- **HQ → Badges**: edit wording (English and isiZulu), icon, order, rule, avatar item and active; add badges on any rule event; see how many learners hold each. Badges HQ has edited are never overwritten by a re-seed.
- **Tests**: new `BadgesPortfolioTest` (5: seeded bilingual badges; first pass celebrated once with its avatar item and notification, guardian sees no celebrations, seen clears them; counts for labs, levels and skills tried; portfolio for learner and family with lab results, stranger forbidden; HQ edit, fixed rules kept, add, rule validated, re-seed keeps HQ wording). Checks: Pest passed 446 of 446, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3d. What 10D delivered (20 Dec 2026)

- **HQ → Schools** (S10-7): create a school (name, optional EMIS number, province, district), set the **number of places** and the **licence end date**, pause or renew it, and invite the first school admin. HQ sees places used, classes and school staff, never learner names. Places can't be set below the number already used.
- **School Hub sign-in**: school staff accept an emailed invitation (valid for 72 hours) and set a password. A parent who also teaches joins with their existing Lumora account by entering its password, so they keep one account. HQ email addresses are refused. School staff sign in on the normal sign-in page and land in `/school`, with the same idle sign-out as the parent portal. With no email provider connected, the invitation link is shown to whoever sent it.
- **School Hub** (website only):
  - School admins create and edit **classes** (name, grade, educator). Each class gets a **6-character code** that is easy to read aloud (no 0/O or 1/I/L). The admin can copy the code or make a new one; learners already linked stay in the class.
  - School admins invite educators and other admins, cancel invitations and remove staff. Removing an educator un-assigns their classes.
  - **Educators see only their own classes.**
  - Header shows places used of the total and the licence date. Warnings appear when places are full or the licence has ended.
- **Linking a learner** (S10-6), the same on the website and in the app:
  - The parent (on the child's page) or a teen on their own login (on Me) enters the code, sees **school, class and grade**, reads what the school will see, agrees, and joins.
  - This records the `school_sharing` consent in the consent ledger and notifies the parent (`school_linked`).
  - A child session can never link or leave.
  - **No duplicates**: one active school per learner, enforced by a database index. Joining another class in the same school is a move and uses no new place. A learner linked elsewhere is asked to leave that school first.
  - Places are checked inside a lock, so two families can't take the last place at once.
  - **Leaving** keeps all the learner's own learning. Withdrawing the school-sharing consent in the Privacy Centre **ends the link straight away**.
  - An ended or paused licence stops new links.
- **Isolation**: every School Hub action resolves the school from the signed-in user's own membership, never from the client. A second school's admin gets "not found" for another school's classes, codes, staff and switch, and can't read the learner's portfolio.
- **Shared code**: `normaliseClassCode` and `isClassCode` in `@lumora/core` (accepts lower case and spaces), used by both codebases.
- **Tests**: new `SchoolHubTest` (7: HQ create, invite, accept and sign in to `/school`, places floor; admin invites and classes, educator sees own class only and can't manage, new code, remove staff ends access; link by code with consent, notification, duplicates, places, move and leave; cross-school isolation and one school at a time; teen can link, child session can't; consent withdrawal ends the link, ended licence stops links; existing account joins by password, HQ emails refused) and `@lumora/core` class-code tests. Checks: Pest passed 453 of 453, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

**Sprint 10 is complete.** The demo works end to end: a learner passes a build, a lab and a make, earns badges and avatar items, sees them in the portfolio (as does the parent), and a parent links the child to a pilot school class with a code.

## 4. Specification

### 4.1 Lab engine (10A)

- `challenges.engine`: `build` (default), `lab` or `make`. Lab challenges keep their set-up in `scene` (`{model, fixed, variables: [{key, min, max, step, unit, start}], measure}`) and their question in `tests` (`{key: 'answer', question, options, correct}` or `{key: 'trials', min}`).
- **Models** (`@lumora/core` `labs.ts`, PHP port, shared fixtures), each a short, school-level formula:
  - `pendulum`: period = 2π√(length ÷ g); mass has no effect (a classic surprise).
  - `plant`: growth over 10 days from light hours and water, best in the middle range.
  - `dissolve`: time to dissolve sugar falls as water temperature rises and as stirring increases.
  - `shadow`: shadow length = object height ÷ tan(sun angle).
  - `float`: floats when density < 1 g/cm³ (mass ÷ volume).
- **Player**: sliders for the variables, "Run", a results table (each trial recorded), a simple chart, then the question. The server checks that the learner ran enough trials and answered correctly from the model.

### 4.2 Make & show (10B)

- `scene` holds the brief: what to make, a materials list (everyday, free or cheap items only), a safety note, and evidence needed (`photo`, `video`, `voice`; minimum count).
- Upload: `POST …/challenge-attempts/{uuid}/evidence` (multipart), stored on private storage. Photos are re-encoded to JPEG at up to 1600 px, which removes EXIF and location data. Video and voice are kept as uploaded after type and size checks.
- **Checks** (all automatic): type and size → moderation of the reflection text → vision model on the photo or video poster frame (matches the brief, safe, no other child's face) → pass or fail with a kind reason. Voice notes are transcribed (speech provider) and moderated.
- A passed make adds `creating` evidence to the Strength Map and a portfolio project with the evidence.

### 4.3 Badges, avatar items and portfolio (10C)

- `badges` gains `rule` (JSON: `{event, count?, skill?}`), `name {en, zu}`, `description {en, zu}`, `avatar_item_key`.
- Events: `challenge_passed`, `level_complete`, `skill_complete`, `skills_complete`, `lab_passed`, `make_passed`, plus the Sprint 4 learning badges.
- **Celebration**: a short (under 2 s) badge reveal with confetti on web (CSS) and app (Reanimated). It plays once and is skipped with reduced motion or low-data mode.
- **Portfolio v1** (`/learn/portfolio`, app `portfolio`, parent tab): projects (builds with a design snapshot, labs with their results table, makes with evidence), badges, and milestones (first challenge, levels, skills). Private to the learner and their family.

### 4.4 School Hub setup (10D)

| Table | Columns |
|---|---|
| `schools` | `uuid`, `name`, `emis_number` (unique, optional), `province`, `district`, `seats`, `licence_ends_on`, `status` |
| `school_users` | `school_id`, `user_id`, `role` (`school_admin`, `school_educator`) |
| `school_classes` | `uuid`, `school_id`, `name`, `grade_id`, `code` (unique, 6 characters), `educator_user_id` |
| `school_learners` | `school_id`, `school_class_id`, `learner_profile_id` (unique: one school), `consented_by_user_id`, `joined_at`, `left_at` |

- HQ → Schools: create, seats, licence end date, invite the first school admin by email.
- School admin (web only): invite educators, create classes, see seats used.
- Linking: the parent or teen enters a class code → sees the school and class → consents → linked. The same profile stays the learner's; leaving a school keeps all their data.
- **Isolation**: every School Hub query is scoped by school through a policy and a query scope, tested across two schools.

---

## 5. Acceptance and demo

1. A Rising Builder passes a bridge, a pendulum lab and a Make & show "paper bridge" and sees a new badge with a celebration and an avatar item.
2. Their portfolio shows all three projects and the badge; their parent sees the same.
3. HQ creates a pilot school with 30 seats; the school admin invites an educator who creates a class; a parent links their child with the class code; a second school cannot see that child.

## 6. Needed from Lumora

| Item | Needed by |
|---|---|
| School pilot list (2–3 schools) and the first school admin for each | Sprint 10D testing; pilot in Sprint 11 |
| Badge wording sign-off (editable in HQ) | Before launch |

## 7. Risks

| Risk | Mitigation |
|---|---|
| Unsafe or private content in Make & show uploads | Automatic checks before anyone sees it, EXIF removed, private storage, other children's faces refused |
| Labs feel like guessing | One change at a time, a results table and chart, and a question answerable from the learner's own trials |
| Duplicate learner records across school and home | Class codes link the existing profile with consent; schools never create learners |
| A school seeing another school's learners | School scope on every query plus cross-school tests |
