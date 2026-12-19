# Sprint 8 · Discovery activities and careers

Phase 1 (Launch) · Weeks 17–18 · Teams A and B · **Status: delivered 19 Dec 2026 (8A–8D, PRs #32–#36)**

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

## 3b. What 8B delivered (19 Dec 2026)

- **215 careers in the library**, all from official or named sources:
  - 197 from the **DHET National List of Occupations in High Demand 2024** (Government Gazette 50510), with their OFO 2021 codes and "high demand" flag. The list is kept in the repo (`database/data/oihd_2024.txt`) with its source line.
  - 18 well-known careers that are not on that list (for example musician, actor, social worker, firefighter, lawyer), so creative and people careers are not under-represented. These have no OFO code until one is checked.
- **Starting links for every career**, from rules keyed on the OFO code: strength areas with weights, school subjects (required or helpful), and typical study routes with NQF levels (university, university of technology, TVET, learnership, apprenticeship, short course).
- **"People who help us"**: 14 careers are marked for ages 1–7 (nurse, doctor, teacher, electrician, plumber, chef, vet, farmer, baker, builder, community health worker, carpenter, firefighter, police officer).
- **Automatic writing and checking**:
  - The content model writes name, about, a day in the job, skills, a one-line version for ages 1–7, and study routes, in English and isiZulu.
  - Moderation runs on all text. A second model then fact-checks the record against the OFO code, subjects and routes, and also checks for gender-neutral wording, no salary promises, and that the isiZulu means the same.
  - A record is published only if every check passes. Routes and NQF levels outside the allowed values are dropped.
  - `careers:top-up` runs nightly (04:10, 25 at a time, up to three tries each). `careers:recheck` runs weekly and rewrites anything last checked more than **Careers: re-check every (months)** ago (Settings, default 12).
  - Careers edited in HQ are left alone by the automatic rewrite.
- **HQ → Careers** (web only):
  - balance panel (published careers per area, starting NQF band and route);
  - search, status, area and "people who help us" filters;
  - editor for every field in English and isiZulu, with weights, subjects, routes and sources (https links only);
  - withdraw or publish, and "Write and check now". Every change goes to the audit log.
- Learners see nothing yet: careers appear in Explore in 8C, and only published ones.
- **Moved to 8C**: editing sort and order groups in the HQ discovery editor.
- **Tests**: new `CareerLibraryTest` (5 tests: import with no duplicates and balanced areas; write and fact-check; failed check stays draft and stops after three tries; yearly re-check skips HQ edits; HQ editing and permissions). Checks: Pest passed 371 of 371, Larastan reported 0 errors, typecheck passed, and the Vite build completed. No app changes (HQ is web only).

## 3c. What 8C delivered (19 Dec 2026, PR #34)

- **Careers in Explore on the website and in the app** (same design), below the Strength Map and discovery activities:
  - **Ages 8–13**: "Careers that use your strengths"; **14–18**: "Your career matches", with a percent match (numbers only for The Studio, like the map).
  - **Matching**: Σ(area weight × the learner's interest and ability) ÷ Σ weights, using only published careers. The first three suggestions always come from different main areas, and **no more than three share a main area**, so the list never narrows to one kind of job. Up to 8 suggestions.
  - **Starter set**: before any evidence, one career per area, with a note to play discovery activities. A map that is still low-confidence everywhere shows "Try more discovery to sharpen these".
  - **Why this?**: "Uses Making & building, your brightest area. Also uses Thinking & solving." plus up to two things the learner actually did ("You solved “fold a square”").
  - **Save** (★) on cards and pages; **See all careers** to browse and search every career, filtered by area (S8-3: nothing is ruled out).
- **Career page**: about, a day in the job, skills, strength areas, school subjects (needed or helpful), study routes with NQF level and duration, "In high demand", source with OFO code and date checked, Listen (read-aloud), and a "video coming soon" note for 8D.
- **Ages 1–7: People who help us**: picture tiles that read a short line aloud when tapped, never matching. The writer now also gives each helper the simple word a young child uses ("Doctor" / "Udokotela") instead of the job title.
- **Parent view** (website and app): the child's saved careers and top four matches with the reason; for 1–7, the helpers the child is meeting.
- **Saving is the child's choice**: a teen or a child session can save; the parent's own login can look but not save.
- **HQ discovery editor**: items can now be sort (with 2–3 groups) or order play tasks, with the strength they show; moved here from 8B.
- **Shared code**: `@lumora/core` `careers.ts` (`whyLines`, `nqfLabel`, `careerSpeech`, with tests); 50 new English and isiZulu strings; `CareerCard`, `CareerPage`, `CareersOverview` types.
- **API**: `GET learners/{uuid}/careers` (`?all=1&area=&q=` to browse), `GET …/careers/{slug}`, `POST/DELETE …/careers/{slug}/save`, `GET …/helpers`.
- **Fix**: the Strength Map now orders evidence from the same second by when it was recorded, so "Why this?" is stable (a CI test had been flaky).
- **Tests**: new `CareersExploreTest` (5), `DiscoveryTest` +1 (HQ sort task), `CareerLibraryTest` updated. Checks: Pest passed 377 of 377, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3d. What 8D delivered (19 Dec 2026)

- **AI Career Video Studio v1** (S8-4):
  - **Scripts for each age group**: about 60 seconds (≈150 words) for 8–13 in simple words, and about 90 seconds (≈220 words) for 14–18 with study routes and NQF levels. Each script is written from the career record, in English (spoken) and isiZulu (shown under the video).
  - **Checks**: length for the age group, moderation, then a second model checks the script against the career record. It also checks the age fit, that there are no salary promises and no real people, gender-neutral wording, and that the isiZulu means the same. Rejected scripts get three tries, and a passing script is never replaced by a failed rewrite.
  - **HeyGen** is in **HQ → Integrations → AI presenter videos** (new category). It needs the API key, presenter avatar IDs (a mix of genders and skin tones, rotated across careers) and an optional voice.
    - It uses the **v3 API** (`POST /v3/videos`, `GET /v3/videos/{id}`), because v1 and v2 reached end of support on 31 Oct 2026.
    - It requests 720p, 16:9, with SRT captions. The connection test calls `GET /v3/avatars`.
  - **Rendering**: `career-videos:run` runs every 10 minutes. It polls renders, downloads finished videos and posters into Lumora's storage, writes missing scripts (10 per run) and starts new videos. A render is marked failed if HeyGen reports a failure or after 6 hours.
  - **Budget**: two new settings, *Career videos: most made per month* (default 20, 0 stops new videos) and *cost per video* (default $2), which is counted in the AI budget. Nothing is made when the AI budget is used up.
- **Career page** (website and app): "Meet the job in a short video" with a **Made with AI** label and the script under it in the learner's language. Until the video is ready, it offers "Listen to the script" (read-aloud). There are no videos for ages 1–7. The app plays videos with `expo-video` (SDK 58).
- **HQ → Careers → Career Video Studio**: status for each age group, the script and its checks, "Write the script now/again", "Make the video now" (within the cap), and a preview player. All actions are audited.
- **Tests**: new `CareerVideoStudioTest` (5: script → render → poll → stored, with cost counted; page shows video or script and nothing for 1–7; rejected and too-short scripts and the three-try limit; cap, budget and no-presenter guards, and failed renders; HQ actions). Checks: Pest passed 382 of 382, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.
- **Sprint 8 is complete.**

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
