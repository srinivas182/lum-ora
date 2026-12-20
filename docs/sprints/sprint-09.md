# Sprint 9 · Skills Workbench engine

Phase 1 (Launch) · Weeks 19–20 · Teams A and B · **Status: delivered 20 Dec 2026 (9A–9D, PRs #37–#40)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | 3D workbench engine (React Three Fiber): assemble, test, explore · Practical challenge framework: steps, checks, hints, completion · Low-end phone fallbacks |
| B · Platform | Skill Builder (no-code): skill, age band, levels, challenges · 3D model upload with licence records · Challenge results feed the Strength Map and portfolio |

**Demo:** a learner builds a beam bridge in 3D and passes the load test challenge.

**Needed from Lumora:** 3D model licences or purchase approvals. *(Not blocking: launch parts are built from simple shapes in code; uploaded models need a licence record before they can be used.)*

### Decisions

| # | Decision |
|---|---|
| S9-1 | **One simulation, three renderers.** The build model and the tests (load, stability, reach) live in `@lumora/core` with shared fixtures. The website draws it with React Three Fiber, the app with React Three Fiber on `expo-gl`, and low-end phones with a flat 2D view of the same model. The server re-runs every test before a challenge counts. |
| S9-2 | **Simple, honest physics.** Tests use school-level rules, explained in plain words: a beam's strength grows with its depth squared and its material, and falls with the span between supports. A tower stays up while its centre of mass stays over its base. Same answer on every device, no physics engine to download. |
| S9-3 | **Build on a grid** of snap points: tap a part, tap a spot; rotate in 90° steps; undo and redo. This works by touch, mouse and keyboard, and with a screen reader. |
| S9-4 | **Low-end fallback is automatic.** 2D is used when the device lacks WebGL2, has less than 3 GB of memory, the learner chooses "simple view", or low-data mode is on. Learners can switch at any time. |
| S9-5 | **Launch parts are drawn in code** (boxes, beams, cylinders, ropes), so they cost nothing, need no licence and weigh almost nothing. Uploaded 3D models (glTF/GLB, up to 2 MB) need a licence record (source, licence, attribution, proof) before a challenge can use them. |
| S9-6 | **No points.** A passed challenge adds ability evidence to the Strength Map (usually Making & building and Thinking & solving), a portfolio entry, and moves the skill's level on. Badges and celebrations come in Sprint 10. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Tinkercad (US, Autodesk) | Friendly 3D building from simple shapes, free, used in schools | Desktop browser first, no structured challenges or feedback on whether a design works | Guided challenges with real tests (load, stability), on phones too |
| PhET simulations (US, University of Colorado) | Free, research-based science sims that run in a browser | Explore-only; no building, no progress or evidence of skill | A build-and-test loop that records what the learner can do |
| Minecraft Education (US) | Huge engagement, building worlds | Needs a licence and capable devices; not linked to CAPS or careers | Runs on low-end Android with a 2D fallback; links to the Strength Map and careers |
| Raspberry Pi Foundation projects (UK) | Step-by-step maker projects with clear instructions | Needs hardware; text-heavy | Virtual building, no hardware cost, read-aloud steps |
| SA maker and robotics programmes (e.g. school STEM clubs) | Hands-on and local | Reach only learners at schools with kits | Any learner with a phone, data-light |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **9A** | A + B | Workbench core: build model, parts, grid, the three tests, shared fixtures; server tables for skills, levels, challenges and attempts; server re-runs tests; results feed the Strength Map and portfolio |
| **9B** | A | Website workbench: React Three Fiber 3D view, 2D fallback, challenge player (steps, checks, hints, completion), keyboard and screen-reader building |
| **9C** | A | App workbench: React Three Fiber on `expo-gl` with the same 2D fallback; device check for the low-end switch |
| **9D** | B | HQ Skill Builder (no-code): skills, age bands, levels, challenges with steps, parts, tests and hints, live preview; 3D model upload with licence records; launch content: the beam-bridge challenge set and a tower set |

---

## 3a. What 9A delivered (19 Dec 2026)

- **One Workbench engine, shared** (S9-1, S9-2):
  - `@lumora/core` `workbench.ts` holds the build model (grid, terrain, parts: pier, beam, block, brace; materials: wood, steel, concrete, stone), validation, support and the tests (`reach`, `load`, `stability`, `limit`).
  - `App\Domain\Workbench\WorkbenchEngine` is a line-by-line PHP port.
  - Both are checked against the same **14 fixtures** (`workbench.fixtures.json`): empty, joint, sag, steel, deep wood, braces, floating, in the earth, overlap, over budget, three towers, and a part that is not allowed.
- **Rules, in plain words**:
  - A part needs the ground or a held part under it (a brace can also hang beside a pier or the bank).
  - A span carries strength × depth² ÷ span, and must be covered by one beam resting on both supports (a joint with nothing under it carries nothing).
  - A brace next to a support shortens the span by one.
  - A stack stands while its centre of mass is over its base.
  - Results are message keys with numbers ("held 4 of 10"), so each client says them in the learner's language.
- **Server**:
  - New tables: `skills`, `skill_levels`, `challenges` (scene, allowed parts, tests, steps with checks and hints, start, reference solution, version), `challenge_attempts`, `portfolio_items`, `model_assets`.
  - `Workbench`: skills for the learner's age; challenges open one after another; attempts resume.
  - **Every test runs on the server** on the saved design.
  - The first pass adds ability evidence (new source `challenge`, with its weight in Settings) and a portfolio item, and opens the next challenge.
- **API**: `GET learners/{uuid}/skills`, `GET …/challenges/{uuid}`, `POST …/challenges/{uuid}/attempts`, `PUT …/challenge-attempts/{uuid}`, `POST …/challenge-attempts/{uuid}/test`, `POST …/challenge-attempts/{uuid}/hint`.
  - The parent can look; only the learner builds (shared `LearnerSession` rule, also used by careers).
  - Designs are validated (a list, at most 200 parts, typed fields).
- **Launch content** (`WorkbenchSeeder`): Engineering & Building for ages 8–18.
  - Bridges: Cross the stream; Beam bridge across the river (the demo); Bridge on a budget.
  - Towers: Tall tower; Fewest parts.
  - Each challenge is in English and isiZulu, and its reference solution must pass or seeding stops.
- **Tests**: 14 shared fixtures in TypeScript and PHP, plus engine helper tests and a new `WorkbenchTest` (5). Checks: Pest passed 402 of 402, Larastan reported 0 errors, typecheck and all JS tests passed.

## 3b. What 9B delivered (20 Dec 2026)

- **Build door on the website** (`/learn/build`): the learner's skills with levels and challenges. A challenge is ✅ done, 🛠️ open, or 🔒 locked until the one before is passed.
- **Challenge player** (`/learn/build/{challenge}`):
  - **3D view** with React Three Fiber: code-drawn terrain, river and parts. Drag to orbit, scroll or pinch to zoom; it only redraws when something changes. Tapping picks a cell on the same grid as the tests.
  - **Simple (2D) view**: a side view where every cell is a grid button.
  - Automatic choice (S9-4): 3D only with WebGL2, at least 3 GB of memory and low-data mode off. The learner can switch, and the choice is remembered.
  - **Parts palette**: part families (Pier · wood, Beam · steel…) with a size picker (1–4 long or high, "2 deep"), plus Remove. Undo, redo and start again. An accessible "Your parts" list can remove any part.
  - **Keyboard and screen reader**: arrow keys move a cursor, Enter places, Delete removes; every change is announced.
  - **Steps** with live ✅ checks (shared `stepDone`) and hints. A hint is recorded but never costs anything.
  - **Test it**: the server runs the tests while a truck crosses (about 1.5 s). The result shows each check in the learner's language, highlights the weak spans in red ("The red span sagged: it held 4 of 10…"), and on a pass shows "It works!" with **Next challenge**.
  - The design saves automatically. One attempt is started per visit, even when a save and a test start together.
  - A parent sees "Only {name} can build here. You can look."
- **Shared code**: `@lumora/core` `workbench-edit.ts` (`toolsFor`, `placeAt`, `removeAt`, `partAt`, `stepDone`, `weakSpans`, with tests), so the app (9C) builds the same way. There are 66 new English and isiZulu strings for parts, checks and controls.
- **Deviation**:
  - Parts have a fixed orientation (piers stand, beams lie), so there is no rotate button; the tests don't need one.
  - The 3D chunk is about 250 KB gzipped, not under 200 KB. It loads only when the 3D view is used on a Workbench page; the 2D view needs none of it.
- The old "coming soon" door page is removed: all three doors are now real.
- **Tests**: `WorkbenchTest` +1 (web routes). Checks: Pest passed 403 of 403, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build completed. Visual check in Chrome: 2D fail and pass, and 3D.

## 3c. What 9C delivered (20 Dec 2026)

- **Build door in the app** (`/build`): the same skills, levels and challenge states as the website.
- **Challenge player in the app** (`/build/{challenge}`), matching the website:
  - **3D view**: React Three Fiber on `expo-gl`, with the same code-drawn scene. Drag sideways to turn around the build; tap a spot to place a part.
  - **Simple (2D) view**: the same side view, drawn with `react-native-svg`.
  - **3D is used only** on phones with at least 3 GB of memory (`expo-device`) and low-data mode off. If GL cannot start, an error boundary switches quietly to the simple view. The learner's choice is remembered.
  - Part families with a size picker and "2 deep", Remove, Undo and Redo; an accessible "Your parts" list; screen-reader announcements for every change.
  - Steps with live checks and free hints; **Test it** on the server, with each result in the learner's language, weak spans in red, and Next challenge.
  - Read-aloud of the brief; the design saves automatically (one attempt per visit); a parent can only look.
- The app uses the same `@lumora/core` engine and editing helpers as the website and the server, so a design passes or fails the same way everywhere (S9-1).
- The old "coming soon" door screen is removed from the app too.
- **New packages**: `expo-gl`, `expo-asset`, `expo-device` (installed with `expo install` for SDK 58), `three` and `@react-three/fiber`.
- **Checks**: typecheck and all JS tests passed, and the Expo Android export completed. A device check of 3D on a mid-range and a low-end Android phone is part of Sprint 12 device testing.

## 3d. What 9D delivered (20 Dec 2026)

- **HQ → Skills: the no-code Skill Builder.**
  - **Skills**: key, names and descriptions in English and isiZulu, icon, colour, strength areas with weights (what a pass adds to the map), age band, status.
  - **Levels**: add and rename.
  - **Challenge editor** for every field of a challenge:
    - **Basics**: title and brief (read aloud) in both languages, minutes, status.
    - **Scene**: width, height, 3D depth, road height, ground height per column.
    - **Parts learners can use**: kind, materials, sizes, 2 deep.
    - **Tests**: road reaches across, load, stands at a height, limit on parts and budget.
    - **Steps** in both languages, with a hint and a live check (part placed, reach, load, stands, limit).
    - **Live preview**: build the reference solution or the starting parts on the same simple view learners use. The tests run instantly in the browser, using the same engine and the same English result messages.
  - Learner stats for each challenge: learners who tried, learners who passed, and tests per try.
- **Rules** (`App\Domain\Workbench\SkillBuilder`):
  - Everything is validated against the engine's rules: the ground matches the width and is lower than the height, bridge tests need a river, each test has its values, and starting parts must fit and be allowed.
  - **Publish needs a passing reference solution, checked on the server.**
  - Changing a published challenge's scene, parts or tests **bumps its version**, so learners start afresh; text-only edits keep their designs.
  - New `source` on skills and challenges (`seed` or `hq`): re-seeding never overwrites HQ's work.
- **3D models with licence records** (S9-5):
  - Upload a binary glTF (`.glb`, up to 2 MB). The file is checked for the `glTF` header, not just its name.
  - Licence choices: CC0, CC BY (credit line required), purchased (proof of purchase required, kept on private storage) or made by Lumora. Source link optional.
  - A model starts as pending. Approve or withdraw is recorded with who approved it, and only approved models can be attached to a challenge.
- Everything is audited (`workbench` log). Content reviewers can look; admins and content editors can change.
- **Deviation**: attached models are stored with the challenge, but the players do not draw them yet (no licensed models exist). Drawing approved models as scenery comes with the first real model.
- **Tests**: new `SkillBuilderTest` (5). They caught that the first validation dropped the part fields and step-check values, which is now fixed and asserted. Checks: Pest passed 408 of 408, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build completed.
- **Sprint 9 is complete.**

## 4. Specification

### 4.1 Build model and tests (9A)

- **Scene**: a grid (default 12 × 6 × 4 cells), terrain (ground, a gap or river with banks), and placed parts `{part, x, y, z, rot}`.
- **Parts catalogue** (code-drawn): pier, beam (wood, steel, concrete; length 1–4; depth 1–2), deck plank, block (tower), triangle brace, rope. Each part has a material (strength, weight, cost in "budget units", which are optional per challenge and never shown as points).
- **Tests** (pure functions, the same in TypeScript and PHP, checked against shared fixtures):
  - `reach`: there is a continuous deck from one bank to the other.
  - `load`: a test load crosses the deck. Each beam span between supports carries `strength × depth² ÷ span`; it passes if every span carries the load. The result says which span failed and by how much.
  - `stability`: blocks only rest on supports; the stack's centre of mass stays over its base; it reaches the target height.
  - Optional limits: parts used, budget, materials allowed.
- **Result**: `{passed, checks: [{key, passed, message, detail}], stats}` in plain words ("The middle span sagged: it held 6 of the 10 load units. Try a deeper beam or another pier.").

### 4.2 Skills and challenges (9A, 9D)

| Table | Columns |
|---|---|
| `skills` | `key`, `name {en, zu}`, `description`, `icon`, `areas` (strength areas with weights), `age_from`, `age_to`, `status` |
| `skill_levels` | `skill_id`, `number`, `name {en, zu}` |
| `challenges` | `uuid`, `skill_level_id`, `position`, `title`, `brief` (read-aloud), `scene` (JSON), `parts` (allowed), `tests` (JSON), `steps` (JSON: text, check, hint), `minutes`, `status`, `version`, `model_ids` |
| `challenge_attempts` | `uuid`, `learner_profile_id`, `challenge_id`, `version`, `design` (JSON), `result` (JSON), `passed_at`, `hints_used` |
| `portfolio_items` | `learner_profile_id`, `kind` (`challenge`), `ref`, `title`, `summary`, `snapshot` (design), `created_at` (portfolio v1 screens come in Sprint 10) |
| `model_assets` | `uuid`, `name`, `path` (GLB), `bytes`, `licence` (`cc0`, `cc-by`, `purchased`, `own`), `source_url`, `attribution`, `proof_path`, `approved_by`, `status` |

- **API**: `GET learners/{uuid}/skills`, `GET …/challenges/{uuid}`, `POST …/challenges/{uuid}/attempts` (start), `PUT …/attempts/{uuid}` (save the design), `POST …/attempts/{uuid}/test` (the server runs the tests and records the result).
- **Feeds**: the first pass of a challenge adds ability evidence to the skill's areas (`source: challenge`), a portfolio item, and opens the next challenge or level.

### 4.3 Players (9B, 9C)

- **Steps panel**: each step has read-aloud text, an optional live check ("Place two piers on the banks ✓"), and a hint after a wrong test or on request (hints never cost anything).
- **Test**: "Test my bridge" animates the load crossing (3D) or a simple side view (2D), then shows each check in plain words. Passing shows a short celebration and "Next challenge".
- **Controls**: tap or click a part, tap a highlighted cell, rotate, remove, undo and redo; orbit, zoom and reset the camera (3D). Keyboard: arrow keys move a cursor, Enter places, R rotates, Delete removes. Screen reader: every placed part and cell has a label; the 2D view is always available.
- **Performance**: under 200 KB of extra JavaScript on the website (three.js loaded only on workbench pages), 30 fps on a mid-range Android phone, no textures at launch.

### 4.4 Skill Builder (9D)

- HQ → Skills: list, a no-code editor for each skill (names, age band, areas, levels), and a challenge editor with a scene grid painter, allowed parts, tests and limits, steps with checks and hints, and **live preview with "Run the tests"** (a challenge can only be published if HQ's own reference solution passes).
- HQ → 3D models: upload GLB (≤ 2 MB, checked to be glTF), licence fields and proof; only approved models can be added to challenges. Every change is audited.

---

## 5. Acceptance and demo

1. A Rising Builder opens Engineering & Building, builds a beam bridge across the river, tests it, sees the middle span fail with a reason, adds a pier and passes.
2. The same challenge passes or fails the same way on the website, in the app and in 2D view.
3. The pass appears in the Strength Map's "Why this?" and as a portfolio item.
4. HQ creates a new tower challenge without code, sets its tests and reference solution, previews it and publishes it.

## 6. Needed from Lumora

| Item | Needed by |
|---|---|
| Licences or purchase approval for any 3D models beyond the code-drawn launch parts | Before such models are used |
| Approval of launch skills and challenges | Sprint 10 (they can be edited in HQ) |

## 7. Risks

| Risk | Mitigation |
|---|---|
| 3D too heavy for low-end phones | Automatic 2D fallback; code-drawn parts; three.js only on workbench pages |
| Physics feels unfair | One shared, explained rule per test; plain-word results with what to try; fixtures shared by web, app and server |
| Cheating by sending a fake "passed" | The server always re-runs the tests on the saved design |
