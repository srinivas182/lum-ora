# Working on Lumora

Lumora is a South African learning platform for ages 1 to 18. The locked baseline (15 December 2026) is Design D v2.1 *Three Age Worlds*, Product Specification v1.1 and the 26-sprint Delivery Plan. Do not drift from it without approval.

## Product rules (v1.1)
- Education first. No points, XP, levels or island maps. Motivation comes from topic mastery (not started, practising, confident, mastered), badges, earned avatar items and a consistency calendar.
- Avatars are essential and evolve across the three worlds. Items are earned, never bought.
- Academics follow the learner's grade. Onboarding works at any age.
- Age worlds: Little Builders / Sunny Clay (1–7), Rising Builders / Sunrise Trail (8–13, a light coral theme, never dark), Future Builders / The Studio (14–18).
- School Hub is for monitoring only: progress, weaknesses, engagement.
- All third-party providers are configured in HQ → Integrations, never in `.env`.

## Codebases (decided 16 Dec 2026)
- Two codebases in this repo, every feature built in both in the same sprint, same design: **web** = `apps/api` (Laravel + Inertia React) for the whole website, every role including learners; **mobile** = `apps/learner` (Expo) for Android and iOS only (no Expo web build).
- Shared packages keep them aligned: `packages/tokens`, `packages/core` (+ `i18n`, `api-client`, `avatar` from Sprint 2).
- Same features on web and app for every role except HQ (web only). Release: website first, apps a few days later.

## Sprint process
1. Status check first: main, open PRs, last CI run. Finish existing work rather than duplicating it.
2. Write a detailed sprint spec in `docs/sprints/`. Benchmark market leaders from the **USA, UK and South Africa** (not India): what they do, where they fall short, and what Lumora adds. Get approval.
3. Build. Check locally before pushing (Pint, Larastan, Pest, typecheck, unit tests).
4. Open a draft PR (quick checks only), then mark it ready (full suite runs once). Merge as soon as CI is green.
5. Merge automatically when CI is green, then watch the staging deploy and move straight on to the next sprint's spec. When it is green, report: what merged, a check of each spec item and agreed addition, the leaders review, and the next sprint.

## UI standard
Sign-in, sign-up, OTP and onboarding screens must look like the market leaders: branded split screen, segmented OTP inputs with paste and auto-advance, a show/hide toggle on every password field, and stepped onboarding with a visual role choice. Never plain boxed forms.

## Commands
```bash
cd apps/api && vendor/bin/pint && vendor/bin/phpstan analyse --memory-limit=1G && vendor/bin/pest
pnpm -r run typecheck && pnpm -r run test
pnpm --filter @lumora/learner start
```
