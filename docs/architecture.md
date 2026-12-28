# Lumora architecture

Status: Sprint 1 (accounts and app shell). Updated every sprint.

## 1. Shape of the system

One monorepo, two applications, shared packages.

| Part | Technology | Serves |
|---|---|---|
| `apps/api` | Laravel 13, PHP 8.3, PostgreSQL 16 (+ pgvector), Redis, Meilisearch | REST API (`/api/v1`), web portals via Inertia React |
| `apps/learner` | Expo SDK 58, React Native 0.88, Expo Router | Mobile app (Android and iOS) for every role except HQ. The website for every role is `apps/api`. |
| `packages/tokens` | TypeScript | Colours, radii, touch targets, type scale and mastery colours for each age world |
| `packages/core` | TypeScript | Shared rules: age world from date of birth, ages 1–18, phone normalising, code input, parent PIN gate, low-data mode (mirrors the PHP rules) |

**Why one repo:** a change that touches the API and both front ends lands in one pull request with one CI run, and the design tokens cannot drift between web and app.

## 2. Age worlds

`AgeWorld` (PHP, `app/Domain/Learners`) and `worldForAge` (TypeScript, `packages/core`) apply the same rule: under 8 is Little Builders, 8 to 13 is Rising Builders, 14 and over is Future Builders. The switch happens on the birthday itself. Both are covered by tests.

Each world is a **theme of the same components**, not a separate app. Adding or restyling a world is a token change.

Accessibility is built into the tokens. Tests fail if any text/background pair is below WCAG AA (4.5:1), and touch targets shrink with age: 64px, then 52px, then 44px.

## 3. Data model (Sprints 0–1)

| Area | Tables | Notes |
|---|---|---|
| Accounts | `users` | Email **or** phone (WhatsApp OTP from Sprint 1); password optional |
| Roles | Spatie Permission tables | Roles: hq_admin, content_editor, content_reviewer, support, parent, learner, teacher, mentor, school_admin, school_educator |
| Learners | `learner_profiles` | Owned by a guardian; public `uuid` route key; avatar JSON; optional own login |
| Consent (POPIA) | `consents` | **Append-only** ledger per learner and purpose; latest entry wins; model refuses updates and deletes |
| Curriculum | `phases`, `grades`, `subjects`, `grade_subject`, `topics` | Early Years 1–4 (NCF) and Grades R–12 (CAPS); 12 official languages at HL and FAL; topics are authored in the Content Studio |
| Careers | `careers`, `institutions`, `programmes`, `programme_subject_requirements`, `career_programme`, `bursaries`, `opportunities` | South African career data from public sources (Phase 2) |
| Integrations | `integration_settings` | Encrypted provider credentials managed from HQ |
| Platform | `features` (Pennant), `activity_log`, `personal_access_tokens`, jobs, cache, sessions | |
| Identity (S1) | `otp_challenges`, `users` 2FA/PIN columns, `staff_invitations` | Codes and tokens stored only as keyed hashes; destination encrypted; challenges pruned after 30 days |
| Messaging (S1) | `message_logs` | Delivery status per message, masked destination, no body; pruned after 180 days |
| Privacy (S1) | `consent_texts`, `consents` (+ who/channel/source), `data_export_requests`, `parent_invitations` | Wording per policy version in the database; ledger still append-only |
| Settings (S1) | `platform_settings`, `waitlist_entries` | HQ-editable limits (learners per parent, re-consent grace, idle timeouts) |

Reference data (roles, curriculum structure) is seeded idempotently on every deploy.

## 4. Integrations

All third-party providers are configured in **HQ → Integrations**, never in server `.env` files.

- `ProviderCatalog` lists every supported provider with its fields, setup steps and documentation link: payments (PayFast, Paystack, Yoco, Ozow, Peach Payments), SMS (Clickatell, BulkSMS, SMSPortal, Twilio), email (Brevo, Amazon SES, Mailgun, SMTP), WhatsApp Cloud API, AI (OpenAI, Anthropic, Gemini), speech (Azure, Google), video (Bunny Stream), live (LiveKit) and storage (S3, S3-compatible).
- `IntegrationManager` saves settings and encrypts credentials with the app key. Leaving a secret field blank keeps the stored secret. It tests connections and returns the primary enabled provider for each category.
- Until a provider's live test ships, **Test connection** checks that all required settings are filled in. Each provider's live test is registered in the sprint that first uses it (`liveTestSprint`).

## 4a. Identity and sign-in (Sprint 1)

| Who | How they sign in | Where |
|---|---|---|
| Parents | WhatsApp code (SMS fallback after 30 s, SA numbers), email code, or email/phone + password | App (`/api/v1/auth/*`, Sanctum token) and parent portal (`/session`, web session) |
| Learners 13+ | Own login linked to the parent (code or password) | App only |
| Learners under 13 | No login; a parent opens a child session (`learner:{uuid}` token) on their device behind the parent PIN | App |
| HQ staff | Email + password, then mandatory authenticator code (RFC 6238); invitation only | `/hq` (web session) |

- `OtpService`: 6-digit codes, 10 minutes, 5 attempts, resend 30/60/120 s, 5 per number and 10 per IP an hour, silent challenges for unknown sign-ins (no enumeration).
- `MessageRouter` sends through the primary provider per channel (WhatsApp Cloud, Clickatell, BulkSMS, SMSPortal, Twilio, Brevo, SES (SigV4, no SDK), Mailgun, SMTP) using encrypted queue jobs; each sender also checks credentials for HQ "Test connection".
- Token abilities: `guardian`, `learner:{uuid}`, `learner-self`. Portal sessions have the full scope of the account's roles (`User::canUseAbility`). Tokens unused for 30 days are pruned.
- Passwords: 10+ characters, checked against breached-password lists (k-anonymity). Five failures lock an identifier for 15 minutes.
- Parent PIN: 4 digits (obvious PINs refused), 5 tries then 15 minutes locked, server-verified.

## 4b. Consent and privacy (Sprint 1)

- Every purpose is recorded separately per child at sign-up; the required `account` purpose can only be withdrawn by closing the profile (restorable for 30 days, then purged by a scheduled job).
- Consent wording lives in `consent_texts` per policy version (draft until legal sign-off). After a new version is published, optional consents under the old one stay valid for the HQ grace period (default 90 days) and the parent sees a re-consent banner.
- `consent:{purpose}` middleware blocks learner routes until the purpose is allowed (used from Sprint 5).
- Parents can download a child's data (JSON, kept 7 days).

## 4c. Portals and the learner app (Sprint 1)

- Inertia pages call the same `/api/v1` endpoints as the app with the session cookie (Sanctum SPA mode). Each page is its own JavaScript chunk.
- HQ console: dashboard, families (support lookup, audited), staff, integrations, audit log, settings. Navigation and routes are gated by role (`hq.*` gates).
- Learner app: welcome, sign-in, stepped sign-up, "Who's learning?", Grown-ups (behind the PIN), home and doors per world, Me. The world comes from the learner's date of birth, re-checked on foreground and at midnight. Navigation: pictures (Little), bottom bar (Rising), floating dock (Future). Lumi has moods and device read-aloud (automatic for Little Builders). Low-data mode follows the connection or a manual setting. Strings go through i18n (English complete, isiZulu scaffolded).
- Tokens on Android/iOS are kept in the OS keystore; the web build keeps them in sessionStorage only.

## 4d. Plans and billing (Sprint 2)

- Plans and entitlements: `EntitlementCatalog` (feature keys), `EntitlementService` (cached per learner, best current subscription wins), middleware `entitled:{feature}`. HQ edits plans; a price change reaches existing subscribers after the notice period.
- Gateways implement `Domain\Billing\Contracts\PaymentGateway` (checkout, verified webhook events, cancel, refund, change plan, update-card link). PayFast and Paystack run subscriptions; credentials and test/live mode come from HQ → Integrations.
- `BillingService` applies gateway events once each (`billing_events` unique on gateway + event key) inside a transaction; gateway calls and messages run after commit.
- Subscriptions: `pending → active → (past_due → expired) | cancelled → expired`. Sources: web, apple, google, hq_grant. Web is the only source that can be bought in Sprint 2.
- Receipts are PDFs from `ReceiptPdf` on `SimplePdf`. The daily `billing-sweep` job handles missed renewals, reminders, grace expiry, abandoned checkouts and price-change notices.
- The app receives plans without prices (`ClientKind::isApp`) and cannot start, change or refund a purchase.

## 4e. Avatars (Sprint 2)

- `packages/avatar` is the single definition: catalogue JSON (copied to `apps/api/database/data/avatar-catalogue.json`, kept identical by a package test), palettes, choice rules and drawing as SVG path data per world.
- The server stores one choice per learner (`learner_profiles.avatar`), validates it with the same rules (`AvatarService::problems`), and records earned items in `learner_avatar_items`. `avatar_world` remembers which world the avatar was last shown in, for the "grew up" moment.
- `AvatarItemSeeder` runs on every deploy. Items are never sold.

## 4f. Learner website and child mode (Sprint 2D)

- `/learn` serves the learner experience on the website for every age world, from the same API as the app.
- A parent opening a child sets `learn.child` in the session. While it is set, `User::canUseAbility()` answers like the child's own token (`learner:{uuid}` only), so family settings and the parent portal are locked; leaving needs the parent PIN (or a fresh code plus a new PIN).
- Sanctum's cookie requests carry a `TransientToken`; only real personal access tokens use token abilities.

## 4g. AI gateway and Curriculum Map (Sprint 3A)

- All AI calls go through `App\Domain\Ai\AiGateway` → the primary enabled provider in HQ → Integrations → AI, then the others in turn. Providers implement `AiProvider` and are also HQ connection testers. Costs per model are in `config('lumora.ai_prices')` and each call is written to `ai_usage`.
- The Curriculum Map is versioned per grade and subject. Only one version is `active`; `Topic::active()` scopes to it. Learner records point at topic ids, so retiring a version keeps history intact.
- `LearnerSubjects` applies the grade's choice rules; `CurriculumAccess` decides whether a learner may open a topic (own grade and subjects, or a catch-up plan item).

## 4h. Content engine (Sprint 3B)

- `App\Domain\Content\ContentEngine` generates, checks (`ContentSchema`, `MathsVerifier`, `Moderation`, second-model review) and publishes. `ContentReports` handles reports and rechecks; `ContentCoverage` reports coverage and queues work (`GenerateTopicContent`, one per topic and language).
- Learners read `content_items.published_version_id` only. Editing always creates a new version; nothing is overwritten.

## 4i. Onboarding and placement (Sprint 3C)

- `OnboardingService` decides the steps per learner and saves each one; `PlacementEngine` runs the adaptive check and stores its state in `placement_sessions.state`. Neither ever returns an answer key to a learner.
- Both clients redirect a learner with `onboarded: false` to onboarding.

## 4j. Plans and in-app purchase (Sprint 3D)

- `PlanGenerator` writes `learner_plans` / `plan_items`; `SchoolCalendar` reads `school_terms`.
- `App\Domain\Billing\Stores`: `AppStoreClient`, `GooglePlayClient`, `StoreBilling` and a dependency-free `Jwt` helper (ES256/RS256). Store notifications are triggers only; the state always comes from the store's API.

## 4k. Mastery and read-aloud (Sprint 4D)

- `App\Domain\Mastery\MasteryService` listens for `CoachSessionFinished` and `AssessmentFinished`. It moves `topic_mastery` levels, logs `mastery_events`, ticks plan items, and awards `learner_badges` and avatar milestones. Thresholds come from `PlatformSettings`.
- `App\Domain\Speech\SpeechService` resolves `speech_voices` per language, builds Azure SSML or Google TTS requests with credentials from HQ → Integrations, caches `speech/{sha1}.mp3` on the local disk, and signs `api.v1.speech.clip` links. Both clients fall back to the device voice.

## 4l. Learn home (Sprint 5A)

- `App\Domain\Home\LearnerHome::build()` assembles the home from `plan_items`, `topic_mastery`, `coach_sessions`, `assessment_attempts` and recent `assessment_responses`. Both clients render it with the same blocks per world. `learner_profiles.daily_target` (null means the world default) is set only by the parent.

## 4m. Lum AI (Sprint 5C)

- `App\Domain\Lum`: `ChunkIndexer` (runs from the `ContentItem::saved` hook), `Retriever` (Postgres full-text search over `content_chunks`, limited to the learner's topics), `LumPrompts`, `LumTutor` (the order of checks above), `MathsCheck`, `Safety` (removing personal details, at-risk phrases, helplines) and `SafeguardingAlert`. Every model call goes through `AiGateway` with purpose `tutor` or `tutor_photo`, and `ai_messages` records tokens and cost.
- `App\Domain\Speech\SpeechToText` handles the app's voice clips (Google, or Azure for WAV); clips are never stored.

## 4n. AI routing and budget (Sprint 5D)

- `App\Domain\Ai\AiRoutes` maps request purposes to groups (`tutor`, `photo`, `content`, `review`, `curriculum`) and returns the provider and model order for each call. It is cached for 60 seconds and reset when HQ saves. `BudgetAlerts` runs after every recorded call. HQ → AI is `HqAiController`, behind gates `hq.ai` (admin) and `hq.safety` (admin and support).

## 4o. Home language (Sprint 6B)

- `App\Domain\Lum\Glossary` (two-model build, report counts, replacement) and `LumTutor::checkTranslation` (back-translation by a second provider, then the English checks run again). Prompts get the language instruction and agreed terms from `LumPrompts::system()`.

## 4p. Notifications (Sprint 6C)

- `Notifier::send(User|LearnerProfile, type, message)` picks the channels from the type and the person's preferences, applies quiet hours and the learner cap, stores in-app messages and queues `DeliverNotification`. `PushSender` handles Expo and Web Push (`WebPush`: RFC 8291 and 8292 with OpenSSL). Every push provider is set in HQ → Integrations; the apps and website read only the public values from `GET /api/v1/app-config`.

## 4q. Family controls and parent dashboard (Sprint 6D)

- `App\Domain\Family`: `LearningTime` (daily limit and bedtime in SAST, enforced by the `learning.time` middleware with HTTP 423), `Approvals` (subjects or plan requests from a learner, decided by the guardian), `HomeTips` (one moderated tip per weak topic, cached in `home_tips`) and `ParentDashboard` (family and per-child views). `ParentController` serves both portals; only a parent in their own session (not child mode) may read or change them. `notifications:weekly-summary` sends the Sunday summary with a signed stop link (`notifications.stop`).

## 4r. Strength Map (Sprint 7A)

- `App\Domain\Strengths\StrengthMap` records evidence (`record`, `fromMastery`, called by `MasteryService` whenever a level changes) and builds the map per learner (`forLearner`: a time-faded weighted mean, confidence from independent evidence, no numbers under 14). `StrengthDefaults` holds the default subject → area map, applied by the migration and by `StrengthMapSeeder`; it never overwrites HQ edits. HQ → Strengths (`HqStrengthsController`) edits areas and the subject map; weights and the half-life are platform settings.

## 4s. Discovery activities (Sprint 7B)

- `App\Domain\Discovery`: `DiscoveryBody` (one validated format for an activity, saved with a version each time), `DiscoveryPlayer` (list, weekly suggestion, play; answers go to `StrengthMap::record`), `DiscoveryGenerator` (write → shape → moderation → second-model review → publish; `topUp` keeps each world stocked), `DiscoveryImages` and `ImageGenerator` (picture providers from the `images` integration category; balance by tags; vision check). Pictures are stored on the `public` disk under `discovery/`. HQ → Discovery is `HqDiscoveryController`.

## 4t. Spark Cards (Sprint 7D)

- `App\Domain\Strengths\SparkCards` (weekly cards per child, answers to `StrengthMap::record` with source `spark_card`, "noticed", the Sunday question, and WhatsApp quick replies via `fromWhatsApp`, which only accepts the guardian's own number) and `SparkCardGenerator` (write → moderation → second review). Quick-reply payloads travel in the notification's `data.buttons` to `DeliverNotification` and `WhatsAppCloudSender`.

## 4u. Career library (Sprint 8B)

- `App\Domain\Careers\CareerLibrary` imports `database/data/oihd_2024.txt` (DHET high-demand list 2024, OFO 2021) plus `EXTRAS`, and fills `career_areas`, `career_subjects` and `career_paths` from `CareerRules` (longest OFO-prefix match) only where they are empty. `balance()` feeds HQ.
- `CareerWriter` writes, moderates and fact-checks with a second model (`content_careers` and `content_review` purposes). It publishes on pass; otherwise it keeps the record as it was and records `checks.problems` and `attempts`. `source_type` is one of `seed`, `ai` or `hq`; `hq` records are skipped by `recheck()`.
- `saved_careers` (learner, career) is created now for 8C.

## 4v. Careers in Explore (Sprint 8C)

- `App\Domain\Careers\CareerMatcher`: `overview` (matches, saved, helpers), `browse`, `page`, `helpers`, `save`; `rank()` keeps `MIN_DIVERSE` (3) main areas and at most `MAX_PER_AREA` (3) per area. Scores come from `StrengthMap::scores()` (raw interest and ability, never sent to under-14s).
- `CareersController` (API): `view` to look; saving needs `personalise` and the learner's own session (a teen, or a child token or website child mode), never the guardian scope.
- UI: `components/Careers.tsx` (web) and `components/careers.tsx` (app); pages `learn/Careers`, `learn/Career` and screens `careers/index`, `careers/[slug]`.

## 4w. Career Video Studio (Sprint 8D)

- `App\Domain\Careers\Video\CareerVideoStudio` (`writeScript`, `render`, `poll`, `run`, `forPage`) and `HeyGenPresenter` (HeyGen v3: `POST /v3/videos`, `GET /v3/videos/{id}`, `x-api-key`). The provider is `heygen` in the new `IntegrationCategory::Presenter`.
- `career_videos` (one per career and world: `rising`, `future`). Files go to the `public` disk under `career-videos/`. Each render inserts an `ai_usage` row (purpose `career_video`) costing `career_video_cost_cents`.

## 4x. Skills Workbench (Sprint 9)

- Engine: `@lumora/core` `workbench.ts`, and `App\Domain\Workbench\WorkbenchEngine` (PHP port). Any change to one must change the other and `workbench.fixtures.json`, which both test suites run.
- `App\Domain\Workbench\Workbench`: skills for the learner's age, linear unlocking, attempts, and server-side tests. On the first pass it adds Strength Map evidence (`challenge`) and a `portfolio_items` entry.
- `App\Domain\Learners\LearnerSession::isLearner()`: true only for the learner's own session (teen, child token or website child mode), never for the guardian scope.

## 4y. Badges, celebrations and portfolio (Sprint 10C)

- `App\Domain\Badges\Badges`: `award()` (idempotent, grants the badge's avatar item, sends `new_badge`), `check(learner, counts)` (every active badge whose `{event, count}` rule is met), `afterWorkbench()` and `workbenchCounts()` (passes by engine, levels and skills fully passed, skills tried), `unseen()` for celebrations, and `words()` (English and isiZulu with fallback). `MasteryService::badge()` delegates here.
- `App\Domain\Portfolio\Portfolio::show()`: projects from `portfolio_items` with per-engine detail (build snapshot, lab results and conclusion, make passed evidence and reflection), badges earned and still to earn, milestone avatar items and counts.
- API: `GET learners/{uuid}/portfolio` (view: learner and family), `GET learners/{uuid}/celebrations` (empty unless `LearnerSession::isLearner`). `POST …/challenge-attempts/{uuid}/test` returns `celebrate`.
- HQ: `/hq/badges` (`HqBadgesController`, `hq.content` to view, `hq.content.edit` to save; `source = hq` protects edits from re-seeding).

## 4z. School Hub setup (Sprint 10D)

- Tables: `schools` (seats, `licence_ends_on`, status), `school_users` (role per school, `removed_at`), `school_invitations` (hashed token, 72 hours), `school_classes` (6-character `code`, educator), `school_learners` (one active row per learner via the partial unique index `school_learners_one_active`; history keeps `left_at` and `left_reason`).
- `App\Domain\Schools\SchoolHub`: schools, invitations and accepting them (new or existing account), `membership()` (the isolation check), classes and codes, `lookup()`, `canLink()` (guardian scope or the teen's own login), `link()` (lock, places, one school, consent, notification), `leave()`, `current()`, and `classes()` (educators see only their own).
- `ConsentLedger::record()` ends the link when `school_sharing` is withdrawn.
- Web: `/hq/schools` (`hq.schools`: HQ admin and support), `/school` (`role:school_admin|school_educator`), `/school/invite/{token}`. API: `GET/POST/DELETE learners/{uuid}/school`, `POST …/school/lookup` (both POSTs are throttled to 10 a minute).

## 4aa. Payment gateways and providers (Sprint 6E)

- `PaymentGateway::billing()`: `gateway` (PayFast, Paystack run renewals), `merchant` (Peach: Lumora charges the stored registration via `BillingService::chargeRenewals()`), `prepaid` (Yoco, Ozow, PayU through `Gateways\PrepaidGateway`; `gateway_meta.months`, `cancel_at_period_end = true`, extension via `gateway_meta.extends`).
- Webhooks: `POST /api/v1/webhooks/{payfast|paystack|yoco|ozow|payu}`; Peach has no webhook and is read with `GET /v1/checkouts/{id}/payment` (`/pay/peach/{checkout}/done` and the sweep).
- Messaging: `MessageRouter::SENDERS` adds `sendgrid`, `postmark`, `mailjet`, `everlytic`, `panacea`, `africastalking` and `vonage`.

## 4ab. University requirements database (Sprint 13A)

- `institutions` (26 public universities, `InstitutionSeeder` from the migration) carry `aps_rules` `{subjects, life_orientation: exclude|include|half, scale: levels|levels_with_90|percent, notes}` and `aps_rules_verified_at`; the Sprint 14 calculator reads them.
- `programmes`: `status` draft/published, `verified_at`, `verified_by_user_id`, `aps_maths_lit`, `faculty`, `notes`; `programme_subject_requirements.alt_group` makes "one of" groups.
- `Domain\Universities\UniversityData`: `saveProgramme` (a change to any fact returns it to draft), `verify`, `unpublish`, `importCsv` (requirements `MATH:5|TECH_MATH:5;PHYS_SCI:5`), `whereToStudy(Career)` (published and verified only; `stale` after 12 months). Audit log `universities`.
- HQ → Universities (`hq.content`, edits `hq.content.edit`); the career page API adds `where_to_study` for ages 8–18.

## 4ac. Career simulations (Sprint 13B)

- `career_simulations` (key, career, worlds, outfit `{slot: item}`, scenes JSON: `narrate`, `decide` with options and feedback, `roleplay` with character, persona, goal, opening, scripted lines and a turn limit, `reflect`) seeded by `CareerSimulationSeeder`; `simulation_runs` (choices, turns, reflection, `flagged`, `finished_at`).
- `Domain\Simulations\CareerSimulations`: personas, goals, scripted lines and "best" flags never leave the server; `say()` runs `Safety::atRisk` (caring reply plus `SafeguardingAlert`), `Moderation` on input and output, then `AiGateway` purpose `tutor_career_sim` (Lum AI route and budget) with the reply capped at 600 characters; the model ends a reply with `[GOAL]` when the learner meets the goal; scripted lines are the fallback. `finish()` grants the outfit items through `AvatarService::grant` and marks the learning day.
- API: `learners/{l}/simulations`, `/simulations/{key}`, `/simulations/{key}/runs`, `/simulation-runs/{run}/scene|choices|say|finish`; play only in the learner's own session; voice uses the Lum AI voice permission (browser speech on the web, `lum/transcribe` in the app).
- Flagged runs feed HQ → Safety as source `sim_flag`. HQ → Simulations shows scripts, goals and usage, with a publish switch.

## 4ad. APS and programmes within reach (Sprint 14A)

- `Domain\Universities\Aps` (pure): `level(percent)` on the national bands, `points(percent, scale)`, `score(marks, rules)` (best *N* excluding LO, then LO exclude/include/half), `check(marks, aps, minAps, mathsLitAps, requirements)` → meets/close/not_yet with `aps_short` and per-group `missing`.
- `learner_marks` (current, target per subject). `Domain\Universities\MyAps::report()` returns marks (falling back to the learner's subjects), APS for every active institution now and aimed-for, and verified programmes with `now` and `target` checks. API `GET learners/{l}/aps`, `PUT learners/{l}/aps/marks`; not for 1–7; schools have no route to marks.

## 4ae. Subject-choice guide and launch simulations (Sprint 14B)

- `Domain\Careers\SubjectGuide`: options (Maths choices, FET electives, saved careers then Strength Map matches) and `compare(combos, careers)` using `career_subjects` (required/helpful; Technical Maths gives "partly" for a Mathematics requirement; languages always met); warnings `maths_lit`, `tech_maths`, `no_science`. API `GET learners/{l}/subject-guide`, `POST …/compare`.
- `CareerSimulationSeeder` now seeds the nurse and software developer simulations; the `laptop` avatar item (held, future, `career_explored`) was added to the shared catalogue and drawn in `@lumora/avatar`.

## 4af. Bursaries (Sprint 15)

- `bursaries` (Sprint 1) gains `slug`, `description`, `provinces` (null = national), `levels`, `covers`, `rolling`, `source_url`, `verified_at`, `verified_by_user_id`, `notes`; `bursary_saves` and `bursary_reminders` (unique learner, bursary, stage `opens`/`14d`/`3d`).
- `Domain\Bursaries\Bursaries`: `save` (fingerprint; a change returns to draft), `verify`, `unpublish`, `importCsv`, `search` (published, verified, not closed; JSON filters; "for you" via `fieldForOfo` on saved careers' OFO codes), `setSaved`, `sendReminders` (scheduled 08:00 SAST, `Notifier` type `bursary_deadline`, params `[name, date]`).
- API `GET learners/{l}/bursaries`, `POST|DELETE learners/{l}/bursaries/{slug}/save` (age 13+). HQ → Bursaries under `hq.content`.

## 4ag. Digital CV (Sprint 16A)

- `learner_cvs` (one per learner: display name, headline, about, activities, contact e-mail from 16, section switches) and `cv_share_links` (sha-256 of a 32-character token, hint, expiry 7/30/90 days, revoked_at, views).
- `Domain\Cv\DigitalCv`: `editable`, `save` (moderated), `document` (assembled from subjects, `learner_marks`, `StrengthMap::forLearner`, `Portfolio::show`, saved careers), `pdf` (Dompdf, remote resources off, Blade `cv.document`), `createLink` (max 5 live; notifies the parent, type `cv_shared`), `revoke`, `resolve` (counts views).
- API `GET|PUT learners/{l}/cv`, `GET …/cv/pdf`, `POST …/cv/links`, `DELETE …/cv/links/{id}`; web `/learn/cv`, `/learn/cv/pdf`; public `/cv/{token}` and `/cv/{token}/pdf` (throttled, `X-Robots-Tag: noindex`). New dependency: `dompdf/dompdf` ^3.1; app: `expo-sharing`.

## 4ah. Teacher onboarding and vetting (Sprint 16B)

- `teacher_profiles` (status draft → submitted → changes_requested | approved | rejected | suspended; profile, subjects, grades, languages, province, `hourly_rate`, `sace_number`, demo link, demo scores, decision) and `teacher_documents` (kind `id_document`/`qualification`/`sace`/`police_clearance`; file on the private `local` disk encrypted with `Crypt::encryptString`; review status and note).
- `Domain\Teachers\TeacherOnboarding`: `profile`, `rateRange` (settings `teacher_rate_min`/`teacher_rate_max`), `saveProfile` (locked fields after sending), `upload` (replace deletes the old file), `missing`, `submit`, `reviewDocument`, `scoreDemo`, `decide` (approve gates), `contents` (decrypt for HQ), `view`.
- `AccountService::registerTeacher`; web and API register take `role: teacher`; `TokenIssuer` gives teacher-only accounts the `teacher` ability; web sign-in sends teachers to `/teach`; the app session has a `teacher` status routed to `/teach`.
- API `GET|PUT teacher/profile`, `POST teacher/documents/{kind}`, `POST teacher/submit`. HQ `/hq/teachers` (gate `hq.teachers`: admin, support), `/hq/teachers/documents/{id}` (GET opens, PUT reviews), `/hq/teachers/{id}/demo`, `/hq/teachers/{id}/decision`. App: `expo-document-picker`.

## 4ai. Ask a Teacher booking and the lesson wallet (Sprint 17A)

- `teacher_availability` (weekday 1–7, start/end minute, SAST), `lessons` (uuid, teacher, learner, booker, payer, subject, `starts_at` UTC, minutes, `price_cents`, `commission_percent`, status `awaiting_parent → confirmed → completed → released | disputed | refunded | cancelled`, note, `lum_summary`, approval link, hold expiry, join times, room, recording, dispute fields), `wallet_entries` (append-only: topup, hold, refund, adjust).
- `Domain\Lessons\LessonBooking`: `setAvailability`, `slots` (30-minute grid inside windows, 12 h lead, 28 days, busy lessons excluded), `search`, `card`, `price`, `book` (lock on the teacher row; under 13 in the child's session → `Approvals` kind `lesson`), `parentDecided`, `cancel` (24 h rule), `sweep`, `view`, `forLearner`, `forTeacher`.
- `Domain\Wallet\FamilyWallet`: `balance`, `hold` (locks the payer row, refuses if short), `refund` (once), `add`, `statement`. Setting `teacher_commission_percent` (default 20).
- API `GET learners/{l}/teachers`, `GET learners/{l}/teachers/{id}` (slots), `POST learners/{l}/lessons`, `POST learners/{l}/lessons/{uuid}/cancel`, `GET|PUT teacher/availability`, `GET teacher/lessons`, `POST teacher/lessons/{uuid}/cancel`, `GET me/wallet`. Parent dashboard returns `wallet_cents`.


## 4aj. Lesson money: top-ups, release, disputes and payouts (Sprint 17B)

- Tables: `wallet_topups` (pending → paid, gateway, reference, amount), `teacher_bank_accounts` (`account_number_encrypted` via `Crypt`, `last4`), `teacher_payouts` (unique teacher + month, gross / commission / net, pending → paid, bank reference). `lessons` gains `payout_id`, `resolution`, `resolution_note`.
- `Billing\Contracts\OneOffGateway` (`oneOff(OneOffCheckout)`) is implemented by Yoco (`/checkouts`, `metadata.topup_id`) and Paystack (`transaction/initialize`). Their webhook `events()` return a top-up event carrying `topup_id`; `BillingService::handle` hands it to `Wallet\TopUps::settle`, which credits once (row lock + status check), so a replayed webhook is harmless.
- `Lessons\LessonMoney`: `sweep()` (completed → `dispute_until` = end + 48 h; teacher no-show refunds; after the window → released), `dispute`, `resolve` (refund | release with a note), `buildPayouts(month)`, `markPaid`, `csv`, `saveBank`, `earnings`. Schedules: `lesson-money` hourly, `teacher-payouts` on the 1st at 06:00 SAST.
- HQ → Lessons & payouts (`hq.payments`: admin and support): questioned lessons, payouts by month, bank CSV, mark paid, EFT wallet credit. Every money action is in the activity log.

## 4ak. Live lesson room and the Lum AI hand-off (Sprint 17C)

- **Joining.** `Domain\Lessons\LessonRoom::join` checks two things: the LiveKit integration is enabled, and the room is open (lesson `confirmed`, from 10 minutes before the start until the end). It then records the join time and returns `{url, token, room, identity, recorded, ends_at}`.
  - The token is an HS256 JWT signed with the LiveKit API secret. Its `video` grant covers only `lesson-{uuid}`: join, publish, subscribe and publish-data. It lasts 2 hours, and its metadata carries `{role}`.
  - API routes: `POST learners/{l}/lessons/{uuid}/join` (learner session only) and `POST teacher/lessons/{uuid}/join`.
- **Recording.** Once both people have joined, `startRecording` calls Twirp `livekit.Egress/StartRoomCompositeEgress` with a `roomRecord` token.
  - The MP4 goes to `lesson-recordings/{uuid}.mp4` in the primary Storage integration. `lessons` gets three new columns: `egress_id`, `recording_key` and `recording_status`.
  - `POST /api/v1/webhooks/livekit` checks the `Authorization` JWT (same secret and `iss`) and that its `sha256` claim is the base64 SHA-256 of the body. On `egress_ended` it sets the recording to ready or failed and tells the payer.
  - Playback uses `AwsSigV4::presign` (query-string SigV4, 1 hour). The bucket stays private.
- **Whiteboard.** Each stroke is `{id, c, w, p[]}`, with points normalised to 0–1 on a 16:9 board. Messages are `add`, `clear` and `hello`, sent reliably on data topic `wb`.
  - A stroke is split every 299 points.
  - `hello` from a late joiner is answered with the whole board, sent only to that person.
- **Hand-off.** `Domain\Lessons\LumHandoff::draft` uses AI purpose `tutor_handoff` (routed with the tutor group) over the last 12 messages.
  - The learner edits the text before booking. Only that text is stored, as `lessons.lum_summary`.
  - The draft is held in `sessionStorage` on the web and in memory in the app, never on disk.
- **App.** The packages are `@livekit/react-native`, `@livekit/react-native-webrtc`, `@livekit/react-native-expo-plugin` and `@config-plugins/react-native-webrtc` (camera and microphone texts), and the screen is `lesson-room/[uuid]`.
  - The module is loaded lazily, so Expo Go shows a fallback message instead of crashing.

## 4al. Help Now and ratings (Sprint 18A)

- **Tables and columns.** `teacher_profiles.on_duty_until` (set to now + 4 h, or null) and `learner_profiles.help_now_allowed` (the parent's switch for under-13s). `help_requests` (open → matched | expired | cancelled, `expires_at` = now + 3 min). `lessons.kind` (`lesson` | `help_now`). `lesson_reviews` has one row per lesson; its comment is pending, approved or rejected, and the stars always count.
- **`Domain\Lessons\HelpNow`:**
  - `ask` checks the parent switch and the wallet, allows one open request per learner, and notifies each matching on-duty teacher with the `help_request` notification type.
  - `accept` locks the request row, creates a 15-minute `help_now` lesson starting now, and holds the price (`help_now_price`) with `FamilyWallet::hold`.
  - `sweep` runs every minute and expires requests.
  - The money flow afterwards is the Sprint 17 one.
- **`Domain\Lessons\LessonReviews`:**
  - A session can be reviewed only if both people joined, within 14 days, and has no review yet.
  - Comments go through `Lum\Safety::scrub` and then `Content\Moderation::check`.
  - `summary` (average from 3 ratings) appears on `LessonBooking::card`, and HQ decides comments on the Lessons & payouts page.

## 4am. Exams (Sprint 18B)

- **Tables.** `exam_papers` holds the outlines: subject, grade, code, minutes, total marks, and sections as `[{title, marks, keywords}]`. It is seeded by `ExamPaperSeeder` from the migration and from `DatabaseSeeder`. `exam_attempts` stores items as `[{id, marks, section, topic_id}]`, the `deadline_at` fixed at the start, a single pause (`seconds_left_when_paused`) and a `result` JSON. `assessment_responses.exam_attempt_id` links answers to the sitting, so mastery and the revision planner see exam answers.
- **`Domain\Assessment\ExamEngine`:**
  - `startTerm` (weights by `topics.weight`), `startTimed` and `startMock` (keyword match on topic titles, falling back to all of the subject's topics) all call `fill`.
  - `fill` works round-robin over difficulties and then trims any overshoot.
  - `answer` refuses answers after the deadline and hands the paper in.
  - `finish` gives marks, `Aps::level`, sections, topics and the memo.
  - `sweep` runs every 5 minutes.
- **Lum.** `AssessmentEngine::inProgress` also counts an exam that is running, so Lum AI stays off.

## 4an. Revision planner (Sprint 18C)

- **Tables.** `exam_dates` (learner, subject, label, date, source `learner` | `school`) and `revision_sessions` (exam, subject, topic, date, minutes, round `first` | `again` | `last`, reason, status `planned` | `done` | `skipped`, `moved`).
- **`Domain\Plan\RevisionPlanner`:**
  - `ranked` scores each topic: 0.6 × miss rate + 0.4 × mastery weakness, falling back to mastery alone with fewer than 3 answers in 60 days. The score is then multiplied by (1 + weight/10). Only topics with term ≤ the exam's term count.
  - `build` drops future planned sessions the learner hasn't moved. Exam by exam, earliest first, it places each topic at the first free day, then at +3 and +10 days. A day takes at most 2 sessions, nothing goes on or after the exam date, and a topic is never planned twice.
  - `suggest` takes 10 weekdays before the end of the current term, from `school_terms`, or the end of the quarter when there's no row.
  - `afterResults` runs after `AssessmentFinished` and `ExamEngine::finish`, if the learner has exam dates.
- **Calendar.** `CalendarController` adds `revision` (planned dates in the month), which both calendars show as a ring.

## 4ao. Code lab: Lumora Code (Sprint 19A)

- **The language.** It is defined once, with two matching implementations: `packages/core/src/code.ts` (`tokenize`, `parse`, `runCode`, `checkCode`) and `app/Domain/Workbench/Code/LumoraCode.php` together with `CodeEngine`.
  - The AST nodes are plain records with the same keys on both sides.
  - Values are numbers, text, booleans, `null`, and lists (`CodeList` in PHP, so lists are shared by reference).
  - Equality compares the shown text and the type. A step is counted for every statement and every expression node, in the same order in both.
- **Parity.** `code.fixtures.json` (runs and checks) is asserted by Vitest and by Pest (`tests/Unit/LumoraCodeTest.php`).
- **Challenge data.** `engine = 'code'` uses `scene` `{kind: robot|output, worlds?: [{width, height, walls, start{x,y,dir}, goal}]}`, `tests` `[goal | painted{cells} | output{lines} | uses{what} | max_lines{lines}]`, and `start`/`solution` `{code}`.
  - `Workbench::evaluate` calls `CodeEngine::check`, and the attempt's design is `{code}`.
  - `CodingSkillSeeder` (run from a migration and from `DatabaseSeeder`) refuses to seed a challenge whose reference program fails.

## 4ap. Design canvas (Sprint 19B)

- **The document.** `{background, elements: [{id, type: rect|ellipse|text|icon, x, y, w, h, fill, text?, size?, bold?, align?, icon?, role?: headline|body|cta|logo}]}` on a `scene.artboard {w, h, label}`. It is validated in `WorkbenchController::design`.
- **The checks.** `checkDesign()` in `design.ts` is mirrored by `DesignEngine::check`, and `design.fixtures.json` keeps them identical.
  - Contrast follows WCAG 2.1: relative luminance, then (L1 + 0.05) / (L2 + 0.05) rounded to 2 decimals.
  - "Behind" is the topmost rectangle or ellipse under the text's centre, or else the background.
  - Large text means at least 24 units, or at least 19 units in bold.
  - `wrapText` lays out text in the same way on web and app.
- **Skill.** `DesignSkillSeeder` runs from a migration and from `DatabaseSeeder`, and verifies every reference design.
- **Portfolio.** `Portfolio::projects` returns `code {kind, program}` and `design {artboard, doc}`; both portfolio components draw them.

## 4aq. Competitions (Sprint 19C)

- `Domain\Competitions\Competitions` owns the whole flow. Tables: `competitions` (jsonb title, brief, prize, rules and rubric; dates; status draft, live or published), `competition_entries` (anonymous code, a copy of the work, status draft, awaiting_parent, submitted or withdrawn, score, rank, award), `competition_judges` and `judge_scores` (scores jsonb, comment, conflict).
- **One canvas, no new engine.** Each competition creates a Challenge under a hidden skill `competitions` (status `hidden`, so it is never listed). `Workbench::available()` delegates to `Competitions::canWork()` for that skill, so the existing design and code players, autosave and checks are reused. Submitting copies the learner's latest attempt into the entry and re-runs `Workbench::evaluate()`.
- **Approvals.** Kind `competition` (several can wait at once); `Approvals::decide()` calls `Competitions::parentDecided()`.
- **Assignment** is computed, not stored: entries ordered by id, judges by user id, entry *i* goes to the next 2 judges from position *i*, skipping judges who declared a conflict. Adding a judge rebalances. Scoring checks the assignment, so a judge can't score other entries.
- **Roles.** `Role::Judge` (`judge`), signed in with an email code, redirected to `/judge`; the route group needs `role:judge`. HQ pages use `hq.content` and `hq.content.edit`.
- **Privacy.** The judge payload holds only the code and the work. Public results hold the award, first name and grade.

## 4ar. Mentors (Sprint 20)

- **One provider profile.** `teacher_profiles.kind` is `teacher` or `mentor`; mentors add `job_title`, `organisation`, `areas` (Strength Map keys), `careers` (slugs) and `volunteer`. `TeacherOnboarding::documents()` and `criteria()` switch by kind (mentors: ID, police clearance, proof of work or study; intro call scored on safe, experience, communication). The `mentor` role shares the teacher portal and its token ability (`teacher`); Help Now duty is refused for mentors, and teacher search and Help Now matching filter `kind = teacher`.
- **Sessions are lessons.** `lessons.kind = mentoring`, `subject_id` null and a `focus`. `LessonBooking::place()` is the shared creator (hold or parent approval); `FamilyWallet::hold()` skips a zero price, so volunteer sessions create no wallet row and no payout. `Lesson::topicLabel()` names a session in views and notifications.
- **Mentoring rules** live in `Domain\Lessons\Mentoring`: ages 13–18, parent approval for every learner booking, at most 2 a week, ranking from `StrengthMap::scores()` and `saved_careers`.
- **Notes.** `lesson_notes` (one per lesson): summary, next steps, links validated against published careers and skills, `editable_until` = first save + 48 h. Shown in `LessonBooking::view()` as `notes`.

## 4as. Partners, job shadowing and internships (Sprint 21)

- **Partners** (`partners`, `partner_users`, `partner_supervisors`, `partner_documents`) are vetted in `Domain\Partners\Partners`: organisation documents and every supervisor's ID and police clearance are encrypted on the local disk (like teacher documents) and reviewed in HQ → Partners (`hq.partners` gate). Role `host`; the portal is web-only (`/host`, `role:host`).
- **Listings** extend the existing `opportunities` table (`partner_id`, `partner_supervisor_id`, description, careers, ages, grades, address, dates, hours, places, `published_at`). Safety rules are enforced in `Partners::saveListing()`; minimum ages are platform settings `shadowing_min_age` and `internship_min_age`. Statuses: draft → in_review → published (or changes_requested) → closed; editing a published listing returns it to in_review; suspending a partner closes its listings.
- **Applications** (`opportunity_applications`) live in `Domain\Partners\Placements`: learner applications use Approvals kind `opportunity`; statuses awaiting_parent → sent → shortlisted → offered → accepted/declined, or not_selected / withdrawn. The CV is a snapshot from `DigitalCv::document()` without `contact_email`. Practical details (address, supervisor, work phone, offer note) are returned only to a parent session (`LearnerSession::isLearner()` false) once a place is offered.
- Notification type `partner` covers vetting, listings and applications for hosts, learners and parents.
## 4at. Career Talks and sponsors (Sprint 22)

- `Domain/Talks/CareerTalks` runs watch-only webinars on the existing LiveKit setup. Learner tokens cannot publish audio, video or data. The speaker joins via a private link whose token is stored hashed. Joining starts egress, and the recording is served via a presigned URL. Learners under 13 need a parent's approval (Approvals kind `talk`). Reminders go out 24 hours and 15 minutes before (`career-talks-tick`, every five minutes). Each learner can ask 3 questions; these are screened by `Domain/Safety/TextScreen` and then moderated by HQ.
- `Domain/Sponsors/Sponsors` owns `sponsors` and `sponsorships` (kind `talk|competition`, `ref_id`). `badge(kind, id)` is the only thing learner screens see. Invoice numbering uses `LOCK TABLE sponsorships IN SHARE ROW EXCLUSIVE MODE` inside the transaction (Postgres will not allow `FOR UPDATE` with aggregates). VAT follows `PlatformSettings::vatRegistered()`. Reports aggregate through `school_learners`/`schools` for provinces and suppress counts below 5.
- Gates: `hq.talks` (content), `hq.sponsors` (admin and support), `hq.sponsors.edit` (admin).

## 4au. Venture builder and family plans (Sprint 23)

- **Venture engine.** `packages/core/src/venture.ts` ⇄ `Domain/Workbench/VentureEngine` (shared `venture.fixtures.json`). Money is worked out in whole cents. `Workbench::evaluate()` dispatches `venture`. The controller cleans plans to their limits and screens every text with `TextScreen`. `VentureCoach` reuses `LumTutor::unavailable()` and daily limits, and stores feedback as an `ai_conversations` row with `context_type = venture` (AI route `tutor_venture`, the tutor group). The Entrepreneurship skill is seeded by migration through `EntrepreneurshipSkillSeeder`, which stops if a reference plan fails. Skill Builder validates `venture` challenges.
- **Family plans.** `plans.family_prices` holds `{"2": cents, "3": cents}`. `subscriptions.family_seats` marks a family subscription (anchored to its first child, `source = web`). `family_plan_members` lists the children, with removed rows kept. `EntitlementService::current()` uses the learner's own non-family subscriptions plus family subscriptions they are an active member of. `forgetSubscription()` clears every member. `FamilyPlans` handles checkout, `activate()` (inside the payment transaction), `setMembers()` and `view()`. `BillingService::paid()` ends `gateway_meta.replaces_many` with `endWithCredit()` after commit. Family renewals use `price_cents`. The API lives at `/api/v1/family-plan` (show and members on web and app; checkout and cancel on the website only).

## 4av. Voice languages, referrals and Insights v2 (Sprint 24)

- **Voice languages.** `voice_languages` (stage off/testing/live, `checks` JSON with reviewer and date), `voice_language_testers`, `language_flags`, and `learner_profiles.voice_language`. `Domain/Speech/VoiceLanguages` handles options per learner (live, plus testing for testers), `resolve()` (chosen → home → en), `tick()`, `setStage()` (live only with all checks) and `overview()`. Lum accepts any allowed language. `LumPrompts` and the back-translation check are generic by language name. The retriever uses English passages for languages without content. Transcription takes `language` and `webm` (Google `WEBM_OPUS`). `GET learners/{l}/lum/messages/{m}/speech` turns a saved Lum reply into a cached server clip (SpeechService) or tells the client to use the device voice. Localisation QA lives in `@lumora/i18n` (`qaIssues`, `toCsv`, `fromCsv`, `catalogue` script).
- **Referrals and campaigns.** `referral_codes` (one per parent, changeable once), `campaigns` (uuid, code, source, reward, dates, cap, status) and `referrals` (one per referred family: referrer or campaign, status joined/rewarded/void, payment, grant ids). `Domain/Growth/Referrals` handles `attach()` at sign-up (web and app; cookie from `/r/{code}`), `firstPayment()` (called after commit in `BillingService::paid()` on a first payment), `refunded()` (from `BillingService::refund()`), rewards as `hq_grant` subscriptions, and `funnel()`.
- **Insights v2.** `Domain/Growth/InsightsV2` builds `range()`, `report()` (funnel, cohorts, breakdowns, `paidChildren()` including family members, `familyPlans()`, referrals) and `csv()` with suppression of counts below 5. Routes: `/hq/insights?range=`, `/hq/insights/{table}.csv` and `/hq/growth` (view `hq.insights`; campaigns `hq.growth.edit`).

## 5. API

Versioned under `/api/v1`, JSON, rate-limited to 120 requests per minute per user or IP.

| Endpoint | Purpose |
|---|---|
| `GET /api/v1/meta` | App name, version, the three worlds |
| `GET /api/v1/curriculum/phases` | Phases and grades (cached for 1 hour) |
| `GET /api/v1/curriculum/grades/{code}/subjects` | Subjects for a grade |
| `GET /up` | Health check |
| `POST /api/v1/auth/otp/request` · `resend` · `verify` | One-time codes (stricter `auth` throttle: 10/min per IP) |
| `POST /api/v1/auth/register` · `login` · `password/reset` · `logout`, `GET auth/me` | Accounts (app tokens) |
| `GET/POST/PATCH/DELETE /api/v1/learners`, `…/restore`, `…/session` | Children, child sessions |
| `…/learners/{uuid}/login` (+ `/confirm`) | Own login for 13+ |
| `…/learners/{uuid}/consents` (+ `/history`), `…/data-exports` | Consent & Privacy Centre |
| `POST /api/v1/me/pin` · `me/pin/verify`, `GET/DELETE me/devices` | Parent PIN, devices |
| `GET /api/v1/consent-texts`, `POST waitlist`, `POST/GET parent-invitations` | Public |
| `GET/POST /api/v1/webhooks/whatsapp` | Delivery status (signature checked) |
| `POST /api/v1/webhooks/payfast`, `/paystack` | Payment notices (signature, source and server confirmation checked) |
| `GET/PUT /api/v1/learners/{uuid}/avatar`, `POST …/avatar/seen` | Avatar choice, items with how to earn them, "grew up" news (parent, child session or teen) |
| `GET /api/v1/plans` | Plans and what each includes (no prices for the app) |
| `GET /api/v1/learners/{uuid}/billing` | Plan, renewal, payments and receipts (parent only) |
| `POST /api/v1/learners/{uuid}/billing/checkout`, `/change`, `/cancel`, `/card`, `/payments/{id}/refund` | Website only |
| `GET /api/v1/learners/{uuid}/billing/payments/{id}/receipt` | PDF receipt |

## 6. Security baseline

- Security headers on every response: `nosniff`, `SAMEORIGIN`, a strict referrer policy and a permissions policy. HSTS is added on HTTPS.
- Credentials are encrypted at rest and hidden from serialisation.
- The consent ledger is append-only.
- Fonts are self-hosted, so there is no third-party font CDN and no tracking.
- Learners are addressed by UUID, never by sequential ID.
- Codes, PINs, passwords and provider secrets never appear in logs, audit entries, message logs or browser props (tested).
- No cross-origin browser access: the website is served by the API itself and the mobile apps use bearer tokens (CORS allows only origins listed in `LUMORA_CORS_ORIGINS`, empty by default).
- Portal idle timeouts: 2 hours for parents, 30 minutes for HQ (HQ → Settings). New-device sign-ins to HQ send an email alert.

## 7. Environments and deployment

| Environment | Where | How |
|---|---|---|
| Local | Developer machine | `docker compose up -d` for services; apps run on the host |
| Staging | Docker VPS | Merge to `main`, then `deploy-staging.yml`, then `deploy/staging/deploy.sh` |
| Production | AWS Cape Town (af-south-1) | Planned before launch (Sprint 12) |

`deploy.sh` builds the images, starts the services, runs migrations, seeds reference data and health-checks `/up`. If the health check fails, it rolls the API image back. Migrations must therefore stay backward compatible for one release.

Mobile builds run manually through `mobile-build.yml` (EAS), to save CI minutes and build credits.

## 8. CI

| Trigger | Runs |
|---|---|
| Draft PR | Pint, Larastan, PHP unit tests, TypeScript typecheck, token and core tests |
| PR ready for review | Above, plus PHP feature tests on PostgreSQL, Vite build, Expo web export, and Docker builds (only if deploy files changed) |
| Merge to main | Staging deploy only (no repeat test run) |

Each job only runs when its part of the repo changed. Superseded runs are cancelled.
