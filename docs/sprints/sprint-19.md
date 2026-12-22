# Sprint 19 · More skills, competitions and release

Phase 2 (Guide) · Weeks 39–40 · Teams A and B · **Status: done (19A PR #64, 19B PR #65, 19C PR #66). Spec written 22 Dec 2026 (go-ahead for Sprints 17–20 given 21 Dec 2026). The Release 2.0 rollout moves to hardening and launch, as agreed.**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Code lab and design canvas engines · Skills: Coding & Tech, Creative Design |
| B · Platform | Competitions: eligibility, draft and submit, judging portal, results · Release 2.0 testing and rollout (deferred to launch) |

**Demo:** Phase 2 live: career guidance tools, Experts, mocks, new skills, competitions.

**Needed from Lumora:** the first competition and a confirmed prize.

### Decisions

| # | Decision |
|---|---|
| S19-1 | **Code lab: Lumora Code.** A small typed teaching language, close to JavaScript (`let`, `if`/`else`, `while`, `repeat`, functions with `function`, numbers, text, lists). Ages 8–13 also get a command palette that adds lines with a tap. A program runs straight away in the browser or app, and is run again on the server to mark it, with the same rules in both. It is limited to 10 000 steps, with no network, files or outside code. Challenges come in two kinds. **Robot:** move a robot on a grid with `move()`, `turn_left()`, `turn_right()`, `paint()` and the sensors `wall_ahead()` and `at_goal()`. **Output:** `say()`. A challenge can check that the robot reaches the goal, that the right cells are painted, that the output matches, that a loop or condition was used, and that the program stays within a line limit. |
| S19-2 | **Design canvas.** An artboard (poster, phone screen or logo) with shapes, text and icon placeholders, colours and alignment guides. Checks are design principles that can be marked fairly: text contrast of at least 4.5:1 (WCAG AA), everything inside the artboard, a clear hierarchy (the headline at least twice the body size), the required parts present (for example a headline and a call to action), at most 4 colours, and aligned edges. A passed design is saved to the portfolio as an image. |
| S19-3 | **Two new skills,** each with 3 levels of 3 challenges, Strength Map weights and badges. Every challenge has a reference solution that must pass before it is published, like the existing skills. **Coding & Tech** (ages 8–18): robot paths, loops, conditions and variables, then small programs. **Creative Design** (ages 8–18): a poster, an app screen, and a logo with its brand colours. The existing *Creative Making* (Make & show) stays. |
| S19-4 | **Competitions.** HQ creates a competition with a title, brief, engine (code, design, build or make), age and grade limits, opening and closing dates, judging rubric (criteria and weights), prize and rules. |
| S19-4a | **Entering.** Eligible learners save a draft and submit before the closing date; the competition shows only to those eligible. Under 13, submitting needs the parent's approval, using the existing approvals. |
| S19-4b | **Judging.** Judges are invited by HQ and work in a web-only judging portal. They see anonymised entries, never a name or school, and score each criterion from 1 to 5 with a comment. Each entry gets at least 2 judges, and judges can't score entries from anyone they declared a conflict with. |
| S19-4c | **Results.** HQ checks the scores and publishes the results: winners and honourable mentions, by first name and grade only. Entrants and parents are told, and winners are told about the prize. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Code.org / Scratch (US) | Block coding, huge reach | Blocks only up to a point, US curriculum, little link to careers | Typed code with a tap palette for younger learners, marked on the server, tied to the Strength Map and career paths |
| BBC Bitesize / micro:bit (UK) | Short lessons, hardware projects | Needs devices and a teacher; little on data-light phones | Runs in the browser and app with no downloads |
| Canva for Education (US) | Beautiful templates | Templates do the design; no feedback on design principles | Checks contrast, hierarchy and alignment, and explains why |
| CodeJIKA / FNB App of the Year (SA) | Local coding clubs and competitions | Paper entries, few rural schools, judging is not transparent | Free entry inside the platform, anonymised judging with a rubric, parent approval under 13 |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **19A** | A | Code lab engine (TypeScript and PHP interpreters, the same rules) and the Coding & Tech skill |
| **19B** | A | Design canvas engine and the Creative Design skill |
| **19C** | B | Competitions: HQ set-up, eligibility, drafts and entries, parent approval, judging portal, results |

## 4. Acceptance

1. A 10-year-old guides the robot to the goal with a `repeat` loop in 4 lines, and passes on both web and app; the same program is marked the same on the server.
2. A Grade 9 learner designs a clean-up poster. The check catches pale yellow text on white (contrast 1.25:1), the learner fixes it, it passes, and it goes to the portfolio.
3. HQ opens a poster competition for Grades 7–9. A learner submits, two judges score the entry anonymously, HQ publishes the results, and the winner and their parent are told.

---

## 3a. What 19A delivered (PR #64)

| Spec item | Status |
|---|---|
| Lumora Code | Done. One interpreter in TypeScript (`@lumora/core` `code.ts`) and one in PHP (`Domain\Workbench\Code\LumoraCode`), with the same rules. Both pass the same 25 fixtures (`code.fixtures.json`), so a program is marked on the server exactly as it ran on the device. Errors are friendly and give the line ("Line 2: The robot bumped into a wall."). It is limited to 10 000 steps, 200 nested calls and 1 000 output lines, with no file, network or PHP access. |
| Code lab (web and app) | An editor with line numbers and a tap palette (robot commands, loops, conditions, `let`, `say`, `function`). **Run** works instantly on the device and walks the robot along its path; challenges with several worlds can be switched between, and output challenges have an output console. **Check my code** marks it on the server, shows the steps and hints, and goes on to the next challenge. Passing gives the same rewards as the other skills: a portfolio entry with the code, Strength Map evidence and badges. |
| Coding & Tech skill | 9 challenges in 3 levels: **Robot paths** (First steps, Round the corner, Loop it), **Loops and conditions** (Paint the path, Find the wall: one program for two worlds, Square dance: nested loops in 7 lines or fewer), **Variables and programs** (Times table, Even or odd, Savings plan with a function). Each has a reference program that the engine checks before seeding. The text is in English and isiZulu. |
| HQ | The skill builder accepts code challenges (worlds or output, checks, reference program). Publishing needs a reference program that passes. |

Note: code keywords and error messages are in English (programming languages use English keywords); challenge text, steps and hints are in English and isiZulu.

Tests: `LumoraCodeTest` (25, shared fixtures), `CodeLabTest` (3), and the core Vitest fixtures (25). Full suite: 575 passing.

## 3b. What 19B delivered (PR #65)

| Spec item | Status |
|---|---|
| Design checks | Done. They are written once in `@lumora/core` `design.ts` and mirrored in PHP (`Domain\Workbench\DesignEngine`); both pass the same fixtures (`design.fixtures.json`). The checks are: **inside** (nothing off the artboard); **contrast** (WCAG AA: 4.5:1, or 3:1 for large text, against the shape behind the text); **hierarchy** (headline at least 2× the rest); **roles** (headline, body, call to action, logo); **colours** (at most N, background included); **aligned** (at least N parts share a left edge or centre). Parts that fail are outlined in red. |
| Design canvas (web and app) | An artboard (poster 600×800, phone 360×720, logo 500×500) with Text, Rectangle, Circle and Icon. Parts can be dragged with 4-unit snapping and alignment guides that snap to other parts' left edges and centres; arrow keys nudge them on the web. A properties panel sets text, size, bold, centring, swatches or a custom colour, position, size, role, layer, copy and delete. **Design checks** update live as the learner works, and **Check my design** marks it on the server. |
| Creative Design skill | 9 challenges in 3 levels: **Posters** (Fix the poster, which starts with pale text; Big headline; Line it up), **App screens** (Sign-up screen, Readable list, Calm colours), **Brand** (Logo mark, Brand poster, Event flyer). Each has a reference design that the checks pass before seeding. The text is in English and isiZulu. |
| Safety | Designs are validated on the server: hex colours only, at most 40 parts, sizes and positions within limits, and HTML removed from text. |
| Portfolio | A design shows as the artwork; a code challenge from 19A now shows its program instead of an empty grid (fix), on web and app. |

Tests: `DesignEngineTest` (8, shared fixtures), `DesignCanvasTest` (2), and the core Vitest fixtures (8). Full suite: 585 passing.

## 3c. What 19C delivered (PR #66)

| Spec item | Status |
|---|---|
| HQ set-up (S19-4) | Done. HQ → Competitions sets the title, brief, prize and rules (English, with optional isiZulu), the kind (design with a poster, phone or logo canvas, or coding), ages 8–18, optional grades, opening, closing and judging dates, and a scoring rubric of 2–6 criteria with weights. Competitions can be saved as a draft or go live. Each one gets its own hidden canvas, so it never appears among the skills. |
| Eligibility | Live and inside the dates, within the age range and grades, and never the Little world (1–7). Only eligible learners can open the canvas. |
| Entries | Learners make the entry on the same design canvas or code lab as the skills, then **Submit my entry**. The competition's own checks must pass (for design: everything on the artboard and readable contrast). Each entry gets an anonymous code (E-1234). Learners can resend their latest version or withdraw until the closing date. |
| Parent approval (S19-4a) | Under 13, an entry from the child's own session waits for the parent in the usual approvals list ("Enter the competition …"). If the parent says no, or answers after closing, the entry is not sent. From 13, or when a parent enters for the child, it goes straight in and the parent is told. |
| Judging (S19-4b) | Judges are added by email in HQ. An existing account gets the judge role; otherwise a judge account is created and they sign in with an email code. Lumora staff can't judge. Judges use the **judging portal** (`/judge`, website only). Each entry goes to 2 judges in rotation. Judges see only the code and the work, never a name, age, school or photo, and score each criterion from 1 to 5 with an optional comment. **I know who made this** passes the entry to the next judge. Judging opens after the closing date and ends on the judging date. |
| Scores and results (S19-4c) | Each judge's score is the weighted mean scaled to 100, and the entry score is the average across judges. Entries where judges are more than 25 points apart are flagged **check**. HQ chooses winner, runner-up, third and special mentions, then publishes. Entrants and parents are told; results show first name and grade only. |
| Learner pages (web and app) | Competitions page: open, judging and results states, the prize, closing date, how judges score and the rules, entry status, and the winners. Home shows "Competitions are open" when there is one to enter. The canvas's back link returns to Competitions. English and isiZulu. |

Not in this sprint: competitions built on the 3D builder, science lab or Make & show (design and coding only for now).

Tests: `CompetitionsTest` (4: eligibility and Little world, entries with parent approval and failed checks, judging with conflicts and scoring then publishing, HQ set-up and judges). `NotificationsTest` now counts 18 types (new: `competition`). Full suite: 589 passing.
