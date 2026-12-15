# Sprint 0 · Foundations

Phase 1 (Launch) · Teams A and B

## Requirement (Delivery Plan)

- **Team A:** monorepo (Laravel API, Inertia portals, Expo app for Android, iOS and web); design system from Design D v2.1 with tokens for the three age worlds, core components and Lumi; avatar base character.
- **Team B:** environments (development, staging, production; Docker); CI/CD with merge only when CI is green, plus EAS builds; architecture and data model for users, consent, curriculum, content and progress.
- **Demo:** the app shell runs on web, Android and iOS; design system and avatar concepts reviewed.

Decisions taken before the sprint (15 December 2026):
- Staging on the Docker VPS.
- Lumora builds its own curriculum for **all subjects in every grade**, aligned to CAPS, with South African career data from public sources.
- **All popular South African providers** (payments, SMS, email, WhatsApp, AI and others) are supported, each configured and tested by HQ.

## Market leaders (USA, UK, South Africa)

| Leader | What they do well | Where they fall short | What Lumora does |
|---|---|---|---|
| Duolingo (US) | Strong character, consistent design system | One look for all ages | Three age worlds from one token set |
| Khan Academy Kids (US) | Warm design for young children | Stops at about age 8 | One journey from age 1 to 18 |
| Prodigy (US) | Popular avatars | Heavy on gaming; avatar items sold | Avatars that grow with the learner; items earned, never bought |
| BBC Bitesize (UK) | Clear, accessible pages | Not CAPS; no personal journey | CAPS-aligned grades and subjects in the data model |
| Seneca (UK) | Clean, modern UI for teens | Secondary school only | The Studio world for 14–18, plus younger worlds |
| Siyavula (SA) | Trusted, CAPS-aligned practice | Maths and Science, mostly Grades 8–12; plain look | All subjects, all grades, Early Years to Grade 12 |
| Paper Video (SA) | Local video lessons | Video only; no discovery or careers | Explore, Learn and Build in one app |

## Delivered

| Item | Status | Where |
|---|---|---|
| Monorepo (pnpm and Turborepo) | Done | `package.json`, `pnpm-workspace.yaml`, `turbo.json` |
| Laravel 13 API with Inertia React portals | Done | `apps/api` |
| Expo learner app (Android, iOS, web) with three-door shell | Done | `apps/learner` |
| Design tokens for three worlds, WCAG AA tested | Done | `packages/tokens` (10 tests) |
| Shared age-world rule, PHP and TypeScript, birthday-exact | Done | `packages/core`, `app/Domain/Learners/AgeWorld.php` |
| Lumi and avatar base character | Done | `apps/learner/src/components` |
| Design-system page from shared tokens | Done | `GET /` |
| Data model: users, roles, learners, POPIA consent ledger, curriculum, careers, integrations | Done | `apps/api/database/migrations` |
| Curriculum structure: 5 phases, 17 grades, 70 subjects, all 12 official languages | Done | `CurriculumSeeder` |
| Integration framework: 22 providers in 9 categories, encrypted credentials, test contract | Done | `app/Domain/Integrations` |
| Public API v1: meta, phases, subjects per grade | Done | `routes/api.php` |
| Security headers, rate limiting, UUID route keys | Done | `SecurityHeaders`, `AppServiceProvider` |
| Docker: local services, staging compose, API and learner-web images | Done | `docker-compose.yml`, `deploy/` |
| CI with efficient-minutes rules | Done | `.github/workflows/ci.yml` |
| Staging auto-deploy with health check and rollback | Done, waiting for VPS secrets | `deploy-staging.yml`, `deploy/staging/deploy.sh` |
| EAS mobile builds (manual) | Done, waiting for `EXPO_TOKEN` | `mobile-build.yml`, `apps/learner/eas.json` |
| Architecture document | Done | `docs/architecture.md` |

## Additions beyond the plan

- Accessibility checks in the token tests: contrast at least 4.5:1, and touch targets of 64, 52 and 44px by age.
- Append-only consent ledger with a policy version, ready for POPIA audits.
- Self-hosted fonts, with no third-party font CDN.
- Learner app web build served as static pages, which load fast on low data.

## Needed from Lumora

- VPS access as GitHub secrets: `STAGING_HOST`, `STAGING_USER`, `STAGING_SSH_KEY`, `STAGING_PATH`, `STAGING_API_URL`.
- Staging domains for the API/portals and the learner web app.
- An Expo account and `EXPO_TOKEN` for Android and iOS builds; Google Play and Apple Developer accounts before launch.
