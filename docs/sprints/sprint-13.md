# Sprint 13 · Career simulations and university data

Phase 2 (Guide) · Weeks 27–28 · Teams A and B · **Status: complete (13A PR #50, 13B merged 21 Dec 2026)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Career simulation engine: day-in-the-life scenarios with AI voice role-play · The avatar "wears" the career during simulations |
| B · Platform | University requirements database: programmes, minimum APS, subjects and levels, last-verified date · HQ admin for university data |

**Demo:** a Future Builder plays the civil engineer simulation; HQ maintains university programmes.

**Needed from Lumora:** the university data source and its named owner.

### Decisions

| # | Decision |
|---|---|
| S13-1 | **University data is never invented.** Lumora ships the list of the 26 public universities (names, provinces, websites). Programmes are entered or imported by HQ from each university's prospectus, with the source link, the admission year and a **"verified by (name) on (date)"** stamp. Learners only see verified programmes; anything not checked for 12 months is marked "check with the university". |
| S13-2 | **Requirements model real prospectuses:** minimum APS; subjects with a minimum NSC level; "one of" groups (Mathematics 5 *or* Technical Mathematics 5); an optional second APS for Mathematical Literacy. Each university's APS counting rules are stored in HQ now and used by the Sprint 14 calculator. |
| S13-3 | **Simulations are scripted scenes with an AI character, not free chat.** A simulation is a day of scenes: Lumi narrates, the learner makes decisions (with feedback), and in role-play scenes talks (voice or text) to an AI character with a fixed persona and goal. Replies go through the same safety checks as Lum AI, stay on the scene, and end after a few turns. |
| S13-4 | **The avatar wears the career** during a simulation (the career's outfit item shown on the avatar, even if not owned). Finishing a simulation earns that outfit through the existing `career_explored` milestone. |
| S13-5 | Simulations are for Rising (light, ages 11–13) and Future Builders; Sprint 13 ships the engine and the civil engineer; Sprint 14 adds the nurse and software developer. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Forage virtual work experience (US/UK) | Real company tasks | Text-heavy, for university students | Voice role-play and scenes for teens, in SA workplaces |
| Unifrog (UK) | Strong university search for schools | Teacher-led, UK data | Learner-facing, SA universities with verified dates |
| Go for Gold / PACE Career Centre (SA) | SA career information | Static pages, data often out of date | Verified-by stamps and 12-month staleness flags |
| UCAS (UK) | One source of entry requirements | Doesn't simulate the job | A day in the job, then the programmes that lead to it |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **13A** | B | University requirements database and HQ → Universities (institutions, APS rules, programmes, subject requirements, verification, CSV import); "Where to study" on career pages |
| **13B** | A + B | Career simulation engine on web and app; AI role-play; avatar wears the career; civil engineer simulation; HQ simulations list |

---

## 4. Specification

### 4.1 University data (13A)

- `institutions`: + `short_name`, `aps_rules` (JSON: subjects counted, Life Orientation handling, points scale), `active`.
- `programmes`: + `faculty`, `aps_maths_lit`, `status` (draft/published), `verified_at`, `verified_by_user_id`, `notes`.
- `programme_subject_requirements`: + `alt_group` (rows sharing a group mean "one of").
- HQ → Universities: institutions with their APS rules; programmes per institution with requirements and careers; "Mark verified"; CSV import; a "needs checking" list (older than 12 months or never verified).
- API: `GET careers/{slug}` gains `where_to_study` (published, verified programmes linked to the career).

### 4.2 Career simulations (13B)

- `career_simulations` (career, worlds, title, summary, outfit item, scenes JSON, status) and `simulation_runs` (learner, simulation, scene, choices, turns, finished_at).
- Scene kinds: `narrate`, `decide` (2–4 options with feedback, no "wrong" penalty), `roleplay` (character name, role, persona, goal, opening line, up to 4 learner turns), `reflect` (a short answer, moderated).
- Role-play replies come from `AiGateway` purpose `career_sim` with the persona and goal in the system prompt, moderation on both sides, the Lum AI safety rules, and a 600-character cap; without an AI provider the character uses its scripted lines.
- Voice: device or browser speech for the learner, read-aloud for the character.

## 5. Acceptance and demo

1. HQ adds Wits Civil Engineering with its requirements, marks it verified, and it shows under "Where to study" on the civil engineer page.
2. A 15-year-old plays the civil engineer simulation: the avatar wears a hard hat, they talk to the site foreman by voice, make decisions and finish with the outfit earned.

## 6. Needed from Lumora

| Item | Needed by |
|---|---|
| Named owner for university data and the 2027 prospectuses | During 13A |
| Approval of the civil engineer script | Before launch |

---

## 3a. What 13A delivered (PR #50)

| Spec item | Delivered |
|---|---|
| University requirements database | 26 public universities seeded (names, provinces, websites); programmes with faculty, qualification, NQF level, minimum APS, APS with Maths Literacy, duration, source link and admission year; subject requirements with minimum NSC level and "one of" groups |
| Last-verified date | "Verified by (name) on (date)"; any change returns the programme to draft; not checked for 12 months shows "check with the university" |
| HQ admin | HQ → Universities: APS counting rules per university, programmes, verify/unpublish, CSV import (drafts), "needs checking" count; all changes audit-logged |
| Learners | "Where to study" on career pages (8–18), website and app |

No programme data is invented: the list fills as Lumora's data owner enters or imports the 2027 prospectuses.

## 3b. What 13B delivered

| Spec item | Delivered |
|---|---|
| Simulation engine | Scenes: narrate, decide (feedback, never a score, change your mind), AI role-play, reflect; resume where you left off; website and app the same |
| AI voice role-play | Characters answer through the AI (Lum AI route and budget) with a fixed persona and goal; voice in (browser speech on the web, the Lum AI transcriber in the app, both behind the parent's voice permission) and read-aloud out; scripted lines when no AI provider is set up |
| Safety | At-risk messages get the caring reply, helplines and the parent alert; unkind text is blocked and never stored; replies checked before showing; flagged runs go to HQ → Safety |
| Avatar wears the career | The learner's own avatar wears the outfit throughout; finishing earns the items (hard hat and hi-vis vest for civil engineering) |
| Civil engineer demo | "A day as a civil engineer": a footbridge over a flooding stream, a concrete-pour decision, Bra Sipho the foreman, a load calculation, Mrs Mokoena the principal, a site diary and a reflection |
| HQ | HQ → Simulations: read the script and goals, usage and flags, publish switch |

Scripts are in English for now; characters reply in isiZulu when the learner's language is isiZulu. Script wording is a working draft for Lumora to approve.
