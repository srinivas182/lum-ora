# Sprint 14 · Subject choice and APS

Phase 2 (Guide) · Weeks 29–30 · Teams A and B · **Status: complete (14A PR #52, 14B PR #53)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Three launch simulations (civil engineer, nurse, software developer) · Grade 9 subject-choice guide |
| B · Platform | APS calculator with per-university counting rules (configured in admin) · Projected marks and "programmes within reach" |

**Demo:** a learner enters marks and sees their APS per university and the programmes they qualify for.

**Needed from Lumora:** verification of the APS rules for each university.

### Decisions

| # | Decision |
|---|---|
| S14-1 | **One APS engine, on the server.** It uses the rules HQ keeps per university (Sprint 13A): best *N* subjects, excluding Life Orientation; Life Orientation not counted, counted, or counted at half value; points from NSC levels, from levels with 8 points for 90%+, or from percentages. The website and the app show the same results. NSC levels come from percentages with the national bands (80–100 = 7 … 0–29 = 1). |
| S14-2 | **Current and projected marks.** Learners in Grades 10–12 enter their latest marks per subject and, if they like, the marks they are aiming for. Lumora shows both APS figures side by side. Marks are the learner's own and private: parents can see them, but schools cannot. |
| S14-3 | **"Programmes within reach"** puts every verified programme in one of three groups. *Meets*: APS and every subject requirement are met. *Close*: at most 3 APS points short, or one subject one level short. *Not yet*. Each programme says exactly what is missing. Maths Literacy learners are checked against the programme's Maths Literacy APS, if it has one. Unverified rules are labelled "rule not yet checked". |
| S14-4 | **The Grade 9 subject-choice guide** is for Grades 8–9 (and anyone re-choosing in Grade 10). It covers the FET choice of Mathematics, Mathematical Literacy or Technical Mathematics, plus three electives. It shows which careers and programme types each combination keeps open, using the learner's saved careers and Strength Map, and it warns plainly that Maths Literacy closes most engineering, health-science and computing degrees. It is guidance, not a decision: the learner talks to their family and school. |
| S14-5 | **Nurse and software developer simulations** use the Sprint 13 engine. The nurse is at a community clinic and earns the lab coat. The software developer builds a clinic booking app and earns an item that is held in the hand. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| UCAS Tariff calculator (UK) | Simple points from grades | Tariff only, no per-university rules | Per-university rules from HQ, with the verification date shown |
| Naviance / SCOIR (US) | "Reach, match, safety" lists | Built around US GPA and SAT, sold to schools | The same idea, using SA APS and subject levels, for the learner |
| Kaplan or similar SA APS calculators online | Quick APS for one rule | One generic rule, adverts, no "what's missing" | Every university's rule, plus the exact gap: "Physical Sciences needs 5, you have 4" |
| Career Planet / SA DBE subject-choice booklets | Explain the FET subject rules | PDFs, the same for everyone | Linked to the learner's own saved careers and strengths |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **14A** | B (+A UI) | Marks (current and projected), the APS engine, "My APS" with per-university APS and programmes within reach (website and app) |
| **14B** | A | Grade 9 subject-choice guide; nurse and software developer simulations |

## 4. Acceptance

1. A Grade 11 learner enters marks, sees their APS for each of the 26 universities (current and projected), and sees verified programmes grouped into meets, close and not yet, each with its gaps.
2. A Grade 9 learner compares "Mathematics + Physical Sciences + Life Sciences" with "Maths Literacy + Tourism + Business" and sees which of their saved careers each choice keeps open.
3. All three launch simulations are playable on the website and the app.

---

## 3a. What 14A delivered (PR #52)

| Spec item | Delivered |
|---|---|
| APS calculator with per-university rules | One engine on the server (`Aps`): best *N* subjects, Life Orientation excluded, counted or counted at half, and levels, levels with 8 for 90%+, or percentages; each university's rule comes from HQ → Universities, and unchecked rules are labelled |
| Projected marks | Latest and aimed-for marks per subject, with the NSC level shown as you type; switch between **Now** and **Aiming for** |
| Programmes within reach | Verified programmes grouped into meets, close (3 APS points, 30 on percentage scales, or one subject one level short) and not yet, with the exact gaps; Maths Literacy APS applied |
| Website and app | "My APS" from Careers on both; marks private to the learner and parents (schools never see them) |

## 3b. What 14B delivered (PR #53)

| Spec item | Delivered |
|---|---|
| Grade 9 subject-choice guide | Up to three FET combinations (Maths choice plus three subjects) compared against the learner's saved careers and best matches: open, some routes (Technical Maths) or closed, with what's missing and helpful subjects; plain warnings for Maths Literacy, Technical Maths and no Physical Sciences; "a guide, not a decision" |
| Three launch simulations | Civil engineer (13B), plus **nurse** (community clinic: triage, a worried mother, a dose calculation, a blood-pressure patient; earns the lab coat) and **software developer** (clinic booking app: building for cheap phones, the client call, an off-by-one slot count, a double-booking bug with a tester; earns the new **laptop** avatar item) |

Simulation scripts and the subject-guide wording are working drafts for Lumora to approve.
