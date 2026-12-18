# Lumora

Lumora is a South African learning and discovery platform for ages 1 to 18. It has one brand and three age worlds:

| World | Ages | Look |
|---|---|---|
| Little Builders · **Sunny Clay** | 1–7 | Soft 3D clay, bright garden, everything spoken |
| Rising Builders · **Sunrise Trail** | 8–13 | Warm light coral and orange, a sunrise learning path |
| Future Builders · **The Studio** | 14–18 | Calm light glass, widgets and daily rings |

Baseline documents (locked 15 December 2026): Design D v2.1 *Three Age Worlds*, Product Specification v1.1, Delivery Plan (26 sprints, two teams).

## Repository

```
apps/
  api/        Laravel 13 API + Inertia React portals (Parent, School Hub, Teacher/Mentor, HQ)
  learner/    Expo (React Native) mobile app: Android and iOS (the website is apps/api)
packages/
  tokens/     Design tokens for the three age worlds (shared by web and app)
  core/       Shared domain rules (age worlds), mirrored in apps/api/app/Domain
deploy/       Dockerfiles, staging compose file and deploy script
docs/         Architecture, sprint specs and decisions
```

## Run locally

Requirements: PHP 8.3, Composer 2, Node 22, pnpm 10, Docker (for PostgreSQL, Redis, Meilisearch, Mailpit).

```bash
docker compose up -d
pnpm install

cd apps/api
cp .env.example .env && php artisan key:generate
composer install
php artisan migrate --seed
php artisan serve            # http://localhost:8000
pnpm dev                     # Vite, in a second terminal

pnpm --filter @lumora/learner start # mobile app in Expo Go / a simulator
```

## Checks (run before pushing)

```bash
cd apps/api && vendor/bin/pint --test && vendor/bin/phpstan analyse && vendor/bin/pest
pnpm -r run typecheck && pnpm -r run test
```

CI runs the same checks. Draft pull requests run only the quick checks; the full suite runs once when a PR is ready for review. Merges to `main` deploy to staging automatically.

See [docs/architecture.md](docs/architecture.md) for the full architecture.
