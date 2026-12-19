# Sprint 8 · Discovery activities and careers

Phase 1 (Launch) · Weeks 17–18 · Teams A and B · **Status: plan approved 19 Dec 2026 (Sprints 7–14 review); spec written 19 Dec 2026; in build**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Discovery activities: picture choices and play tasks (1–7), scenarios and ability activities (8–13), scenario questions (14–18) · Starter Strength Map in onboarding |
| B · Platform | Career library: about 150 SA careers linked to subjects, skills, study paths · AI Career Video Studio v1: script, review, AI presenter video, per age format · Career views in Explore, linked to the Strength Map |

**Demo:** a Rising Builder's choices point to engineering; the career page shows subjects and a video.

**Needed from Lumora:** career library review and approval. *(Revised: content is fully automatic, so the library is checked automatically; see S8-1.)*

### Decisions (19 Dec 2026, from the approved Sprints 7–14 review)

| # | Decision |
|---|---|
| S8-1 | **Career facts are automatic, with sources.** Each career is written from official South African sources: the Organising Framework for Occupations (OFO) code, and the DHET list of occupations in high demand. Every record shows its source and date and is re-checked yearly. A second model fact-checks it. HQ can edit, withdraw or add. No salary figures in v1, because there is no verified source yet. |
| S8-2 | **Ages 1–7 see "People who help us"**, short picture stories about community helpers (nurse, builder, farmer…), read aloud. Never job matching. |
| S8-3 | **Matching follows the Strength Map**: interest and ability per area, weighted by how central each area is to the career. Always at least 3 suggestions across different areas, in encouraging words ("You might enjoy…"), with "Why this?". Nothing is ever ruled out. Every career is open to browse. |
| S8-4 | **AI presenter videos are labelled "Made with AI"** and never imitate a real person. The provider (HeyGen first) is set up in HQ → Integrations, with its own line in the AI budget. Until it is connected, each career shows its script with read-aloud. |
| S8-5 | **Study paths include every route**: university, university of technology, TVET college, learnership and apprenticeship, with the NQF level. University programmes and APS come in Sprints 13–14. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Xello (US, also UK) | Career matches with "Find out why"; profiles written at a 6th-grade reading level with real photos | US/UK content; matches on interests only | SA careers from the OFO, matched on interests **and** abilities from real learning |
| Unifrog (UK) | Careers library linked to subjects and courses | Secondary only; text-heavy | Careers from age 8, per-world views, read-aloud, isiZulu |
| icould (UK) | Over 1,000 real-life career videos, filtered by job type or subject | UK-only; costly filming; not personalised | A short video for every SA career, per age, made automatically |
| Khetha, DHET Career Development Services (SA) | Free official helpline and radio programmes | Not linked to the learner's own strengths; little for under-15s | Careers linked to the learner's Strength Map and subjects |
| SA career guides (e.g. PACE, Careers Portal) | SA study routes, APS and bursary lists | Text lists, same for everyone | Personal suggestions, every route including TVET and learnerships |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **8A** | A | Play tasks (sort, order, pick-the-odd-one) in discovery on web and app; starter Strength Map step in onboarding |
| **8B** | B | Career library: model, about 150 careers written and checked automatically from the OFO and the DHET high-demand list, HQ editor |
| **8C** | A + B | Careers in Explore on web and app: matches with "Why this?", career pages (subjects, skills, study paths, demand), save careers, People who help (1–7), parent view |
| **8D** | B | AI Career Video Studio v1: scripts per age, automatic checks, HeyGen in HQ → Integrations, video jobs and player; read-aloud fallback |

---

## 3a. What 8A delivered (19 Dec 2026)

- **Play tasks in discovery** on the website and in the app: **sort** (put each thing in its group) and **order** (steps or a story in order). Odd-one-out uses the puzzle kind from 7B.
  - They reuse the drag-and-drop renderer and the server's marking rules from Sprint 4 (tap-to-place works for small children). Answers never leave the server, and the order is shuffled the same way each time.
  - A right task adds ability evidence (+0.8); otherwise a small −0.2. "Why this?" shows only the good ones ("You did “Put the growing steps in order.”").
- **Three new built-in activities with play tasks**, one per world: Tidy-up time (1–7), Garden puzzles (8–13), Running a fundraiser (14–18). Each world now has three.
- **Starter Strength Map in onboarding**: a new, skippable "discover" step after goals, on the website and in the app. It plays the world's starter activity inline, so the map lights up on day one.
- The play screen is now one component on each side (`DiscoveryPlay`), used by Explore and onboarding. The onboarding titles became a function, and the new step's text is in English and isiZulu.
- The activity format (`DiscoveryBody`) accepts sort and order items with groups and item-level signals. HQ's editor keeps them on save. Editing groups in HQ comes with 8B's editor update.
- **Tests**: `DiscoveryTest` now has 10 tests (sort and order marking without leaking answers; the onboarding step starts the map). Checks: Pest passed 366 of 366, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 4. Specification

### 4.1 Play tasks and the starter map (8A)

- New discovery item kinds that reuse the question interactions from Sprint 4:
  - **sort** (put things into two or three groups);
  - **order** (story or steps in order);
  - **odd-one-out** (choose the one that doesn't belong).
- Each item carries the strength area and kind it shows. A correct sort or order adds ability evidence; a choice adds interest.
- **Starter Strength Map**: onboarding gets one short, skippable discovery step (3–4 items) for the learner's world. Its evidence starts the map, so Explore isn't empty on day one.

### 4.2 Career library (8B)

- `careers` (extended): title and summary in English and isiZulu, "a day in this job", OFO code, NQF level range, demand (`high` from the DHET high-demand list, otherwise none), status, source and checked-at date.
- `career_areas` (career, area, weight 0–1); `career_subjects` (career, subject, `required` or `helpful`); `career_paths` (career, route, NQF level, description, duration).
- **Automatic writing** (S8-1):
  - From a seed list of about 150 careers across all six areas, with OFO codes.
  - The writer fills each record; a second model fact-checks it against the source list (OFO code, subjects, routes).
  - Moderation runs, and a balance check keeps the six areas, the NQF levels and the routes balanced.
  - `careers:top-up` writes missing ones; `careers:recheck` re-checks every record yearly.
- **HQ → Careers**: list, filters, editor (English and isiZulu), sources and dates, checks, withdraw, "write now".

### 4.3 Careers in Explore (8C)

| World | View |
|---|---|
| Sunny Clay | "People who help us": picture stories read aloud (no matching) |
| Sunrise Trail | "Careers that use your strengths": cards with Why this?, a career page in simple words |
| The Studio | Matches with strength of match, the full career page (subjects, skills, study paths with NQF levels, demand, source), saved careers |

- **Match** = Σ(area weight × learner's interest and ability). At least 3 suggestions from different areas. A low-confidence map says "Try more discovery to sharpen these".
- **Why this?**: "Uses Making & building (your brightest area) and Thinking & solving (you mastered Fractions)".
- **Parents** see the child's saved careers and top matches on the child's page.

### 4.4 AI Career Video Studio v1 (8D)

- **Script per age**:
  - about 60 seconds for 8–13, in simple words;
  - about 90 seconds for 14–18, with study routes.
  - English first; the isiZulu script is shown as captions.
- **Checks**: moderation, a second model compares the script with the career record, and the age fit is checked. Passing scripts go to the video job.
- **Video**: the HeyGen API (avatar and voice chosen in HQ), checked by polling. The file is kept by Lumora, on Bunny Stream when connected. Videos are labelled "Made with AI".
- **Budget**: each video's cost is counted in the AI budget. A monthly video cap is set in Settings.
- **Fallback**: until a provider is connected, the career page shows the script with read-aloud.

---

## 5. API summary

| Method and path | Who |
|---|---|
| `GET /api/v1/learners/{uuid}/careers` (matches, saved; `?all` to browse) | child session, teen, parent |
| `GET /api/v1/learners/{uuid}/careers/{career}` (page, why this, video) | child session, teen, parent |
| `POST/DELETE /api/v1/learners/{uuid}/careers/{career}/save` | child session, teen |
| `GET /api/v1/learners/{uuid}/helpers` (People who help us, ages 1–7) | child session, parent |
| HQ: careers, sources, checks, video studio | HQ content roles |

## 6. Acceptance and demo

1. A 10-year-old who chose building and puzzle answers sees civil engineer and electrician among their matches. "Why this?" names Making & building and their mastered topic.
2. The civil engineer page shows Mathematics and Physical Sciences, the university and TVET routes with NQF levels, the OFO source and date, and a video labelled "Made with AI" (or its script with read-aloud).
3. A 5-year-old sees "People who help us" picture stories read aloud, and no matching.
4. A new learner's onboarding discovery step lights up the starter map.
5. HQ writes a new career automatically, sees the fact-check, edits the isiZulu and withdraws another.

## 7. Needed from Lumora

| Item | Needed by |
|---|---|
| HeyGen account (or another AI presenter provider), connected in HQ → Integrations | Any time; scripts with read-aloud until then |
| Monthly video budget | Before videos are switched on |

## 8. Risks

| Risk | Mitigation |
|---|---|
| Wrong career facts | Official sources with dates, second-model fact-check, yearly re-check, report-and-replace |
| Narrowing children's options | Always 3+ suggestions across areas, everything browsable, encouraging words, no matching under 8 |
| Video cost | Monthly cap; one video per career and age format, reused by every learner |
| Stereotypes in careers or presenters | Balance check on areas and routes; presenters rotate across genders and skin tones |
