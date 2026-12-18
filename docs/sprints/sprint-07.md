# Sprint 7 · Strength Map

Phase 1 (Launch) · Weeks 15–16 · Teams A and B · **Status: approved 18 Dec 2026** (six strength area wording pending from Lumora)

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Strength Map engine: interests, abilities, evidence across six areas · Strength Map views for each world (sparks for 1–7, map for 8–13, compass for 14–18) · "Why this suggestion" explanations |
| B · Platform | Discovery activity engine: admin-authored activities per world, scoring rules · Discovery image library (pre-generated, reviewed, tagged) · Spark Cards for parents (ages 1–7) |

**Demo:** a learner completes discovery activities and sees the Strength Map update with explanations.

**Needed from Lumora:** sign-off of six strength areas wording.

### Decisions (approved 18 Dec 2026)

| # | Decision |
|---|---|
| S7-1 | Six areas, wording supplied or approved by Lumora. Working names until then: Thinking & solving, Making & building, Creating & expressing, People & caring, Nature & science, Leading & organising. |
| S7-2 | Evidence comes from discovery activities, lesson mastery and parents' Spark Cards; the map never shows a confident result from a single activity. |
| S7-3 | Suggestions always encourage and never rule anything out; no percentages are shown to learners under 14. |
| S7-4 | Careers link to the map in Sprint 8; Sprint 7 shows areas and "what you could explore", not job titles. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| YouScience (US) | Aptitude "brain games" plus interests; links to pathways | One-off test for secondary; concern that aptitude tests narrow options | Evidence over years from activities and real learning; encouraging language |
| Unifrog (UK) | Interests (Holland), personality, skills, work-environment quizzes; reminds students they can excel in any job | Text-heavy Likert quizzes; secondary only | Picture and play activities from age 1; parent input for young children |
| Xello (US/Canada) | Matchmaker with "Find out why"; parents can try it | Interest-only matching; fixed vendor content | Interests and abilities; HQ-authored SA content |
| SA career tools | Career guides and bursary lists | Little self-discovery before Grade 9 | Strength Map from early childhood that grows with the learner |

---

## 3. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **7A** | A + B | Strength Map engine: areas, signals, evidence, confidence, history |
| **7B** | B | Discovery activity engine and editor in HQ; image library |
| **7C** | A | Strength Map views per world and "Why this?" on web and app |
| **7D** | B + A | Spark Cards for parents of ages 1–7; WhatsApp question |

---

## 4. Specification

### 4.1 Strength Map engine (7A)

- **Areas** (`strength_areas`: key, name per language, description, icon, colour, sort) — six rows, wording from Lumora.
- **Evidence** (`strength_evidence`): learner, area, kind (`interest` or `ability`), value (−1 to +1), weight, source (`activity`, `mastery`, `spark_card`, `lum_ai_topic`), source_ref, observed_at.
- **Weights (defaults, editable in HQ):** activity 1.0, mastery event 0.6, Spark Card 0.4. **Half-life** 12 months, so the map follows the learner as they grow.
- **Score per area** = weighted, time-decayed mean for interest and for ability; **confidence** grows with the number of independent sources and days (low < 3 pieces, medium 3–7, high ≥ 8 across ≥ 2 sources).
- **Mastery mapping:** each subject maps to areas (e.g. Mathematics → Thinking & solving; Technology → Making & building) in HQ; mastered topics add ability evidence.
- **Snapshots** (`strength_snapshots`) monthly, for "how my map changed" and the Sprint 8 starter map.
- Included in the POPIA data export; the parent can reset the map.

### 4.2 Discovery activities (7B)

- **Types per world:**
  - Sunny Clay: picture choice ("Which would you rather do?"), play tasks (sort, build, colour), 1–3 minutes, read aloud.
  - Sunrise Trail: scenarios ("Your class is planning a fair…"), ability activities (patterns, spatial puzzles, story order), 3–6 minutes.
  - The Studio: scenario questions, short ability tasks, "a day in…" choices, 5–8 minutes.
- **Editor in HQ:** activity → items → options; each option maps to area signals (interest or ability, value); ability items have answer keys and difficulty. Live preview as a learner; version history; publish per world.
- **Image library** (`discovery_images`): pre-generated images reviewed before use; tags for area, world, setting (township, rural, city, coastal), people (skin tone, gender, disability) for balance; licence and source stored; low-data variants.
- **Delivery:** one discovery activity suggested per week on the home screen (not forced); also available from Explore.
- **Tables:** `discovery_activities`, `discovery_items`, `discovery_options`, `discovery_attempts`, `discovery_responses`.

### 4.3 Views and "Why this?" (7C)

| World | View |
|---|---|
| Sunny Clay | Six sparks that glow brighter with evidence; Lumi says "You love building things!"; no labels or numbers |
| Sunrise Trail | A map with six regions that light up; tap a region for the evidence list and "things to try" |
| The Studio | A compass: interest and ability per area, confidence shown as solid or dotted; a "how it changed" slider |

- **Why this?** on every area and suggestion: plain-language list of the actual evidence ("You chose the building tasks 4 times", "You mastered Shapes and Space"), with links.
- **Language:** encouraging, never limiting ("You might enjoy…", never "You are not good at…"); low-confidence areas say "Let's find out more".
- Parents see the same map for their child, with the evidence list.

### 4.4 Spark Cards (7D)

- For children aged 1–7: short cards in the parent portal and app ("This week, did Zinhle build with blocks? sing? sort things by colour?"), one tap per card, three cards a week.
- Answers become `spark_card` evidence (weight 0.4); shown back to the parent as "Sparks we've noticed".
- Optional question in the Sunday WhatsApp summary (Sprint 6), answered with a quick reply button.
- Cards authored in HQ with area mapping and age range.

---

## 5. API summary

| Method and path | Who |
|---|---|
| `GET /api/v1/learners/{uuid}/strength-map` (areas, scores, confidence, evidence) | child session, teen, parent |
| `GET /api/v1/learners/{uuid}/discovery` (suggested and available), `POST …/discovery/{activity}/attempts`, `POST …/attempts/{id}/responses`, `POST …/attempts/{id}/finish` | child session, teen |
| `GET /api/v1/learners/{uuid}/spark-cards`, `POST …/spark-cards/{card}` | parent |
| `DELETE /api/v1/learners/{uuid}/strength-map` (reset) | parent |
| HQ: areas, weights, subject mapping, activities, images, Spark Cards | HQ content roles |

---

## 6. Acceptance and demo

1. A 10-year-old completes two discovery activities; the map lights up Making & building with medium confidence, and "Why this?" lists the choices and the mastered Technology topic.
2. A 5-year-old's parent answers three Spark Cards; the sparks glow and the parent sees "Sparks we've noticed".
3. A 15-year-old sees the compass with interest and ability per area; one area is dotted (low confidence) with "Let's find out more".
4. HQ creates a new scenario activity with images from the library, previews it as a Rising learner and publishes it; it appears on the home screen as this week's suggestion.
5. The map and evidence appear in the POPIA export; the parent can reset it.

## 7. Needed from Lumora

| Item | Needed by |
|---|---|
| Six strength areas wording (names, one-line descriptions) | Start of sprint |
| Review of the first discovery activities and images | Mid-sprint |
| Subject-to-area mapping sign-off | Mid-sprint |

## 8. Risks

| Risk | Mitigation |
|---|---|
| Labelling children too early | Low-confidence language, no numbers under 14, evidence-based, decays over time, parent reset |
| Biased images or scenarios | Tagged library with balance checks; human review before publishing |
| Thin evidence early on | Mastery and Spark Cards add evidence without extra tests |
