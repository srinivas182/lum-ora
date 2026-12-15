# Lumora architecture

Status: Sprint 0 (foundations). Updated every sprint.

## 1. Shape of the system

One monorepo, two applications, shared packages.

| Part | Technology | Serves |
|---|---|---|
| `apps/api` | Laravel 13, PHP 8.3, PostgreSQL 16 (+ pgvector), Redis, Meilisearch | REST API (`/api/v1`), web portals via Inertia React |
| `apps/learner` | Expo SDK 58, React Native 0.88, Expo Router | Learner app on Android, iOS and the web |
| `packages/tokens` | TypeScript | Colours, radii, touch targets, type scale and mastery colours for each age world |
| `packages/core` | TypeScript | Shared rules (age world from date of birth) |

**Why one repo:** a change that touches the API and both front ends lands in one pull request with one CI run, and the design tokens cannot drift between web and app.

## 2. Age worlds

`AgeWorld` (PHP, `app/Domain/Learners`) and `worldForAge` (TypeScript, `packages/core`) apply the same rule: under 8 is Little Builders, 8 to 13 is Rising Builders, 14 and over is Future Builders. The switch happens on the birthday itself. Both are covered by tests.

Each world is a **theme of the same components**, not a separate app. Adding or restyling a world is a token change.

Accessibility is built into the tokens. Tests fail if any text/background pair is below WCAG AA (4.5:1), and touch targets shrink with age: 64px, then 52px, then 44px.

## 3. Data model (Sprint 0)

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

Reference data (roles, curriculum structure) is seeded idempotently on every deploy.

## 4. Integrations

All third-party providers are configured in **HQ → Integrations**, never in server `.env` files.

- `ProviderCatalog` lists every supported provider with its fields, setup steps and documentation link: payments (PayFast, Paystack, Yoco, Ozow, Peach Payments), SMS (Clickatell, BulkSMS, SMSPortal, Twilio), email (Brevo, Amazon SES, Mailgun, SMTP), WhatsApp Cloud API, AI (OpenAI, Anthropic, Gemini), speech (Azure, Google), video (Bunny Stream), live (LiveKit) and storage (S3, S3-compatible).
- `IntegrationManager` saves settings and encrypts credentials with the app key. Leaving a secret field blank keeps the stored secret. It tests connections and returns the primary enabled provider for each category.
- Until a provider's live test ships, **Test connection** checks that all required settings are filled in. Each provider's live test is registered in the sprint that first uses it (`liveTestSprint`).

## 5. API

Versioned under `/api/v1`, JSON, rate-limited to 120 requests per minute per user or IP.

| Endpoint | Purpose |
|---|---|
| `GET /api/v1/meta` | App name, version, the three worlds |
| `GET /api/v1/curriculum/phases` | Phases and grades (cached for 1 hour) |
| `GET /api/v1/curriculum/grades/{code}/subjects` | Subjects for a grade |
| `GET /up` | Health check |

## 6. Security baseline

- Security headers on every response: `nosniff`, `SAMEORIGIN`, a strict referrer policy and a permissions policy. HSTS is added on HTTPS.
- Credentials are encrypted at rest and hidden from serialisation.
- The consent ledger is append-only.
- Fonts are self-hosted, so there is no third-party font CDN and no tracking.
- Learners are addressed by UUID, never by sequential ID.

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
