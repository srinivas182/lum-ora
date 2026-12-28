# Sprint 24 · Languages and growth

Phase 3 (Connect) · Weeks 49–50 · Teams A and B · **Status: delivered 28 Dec 2026 (24A PR #75, 24B PR #PRNUM).**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Voice in more languages (isiXhosa, Afrikaans, Sesotho) as each passes testing; localisation QA |
| B · Platform | Insights v2, referral codes and campaigns |

**Demo:** a learner uses Lumora with voice in Sesotho; HQ tracks referrals.

**Needed from Lumora:** translators and language reviewers.

### What exists today

- Voices per language in HQ → Console: the device voice, or Azure / Google for 11 SA languages.
- Read-aloud of published content in the content's language.
- App voice questions to Lum, transcribed in the learner's home language.
- Lum replies in English or isiZulu.
- Website and app screens in English and isiZulu.
- Insights v1: weekly sign-ups, 7- and 30-day active learners, paid learners by plan, AI spend, open safety cases.

### Decisions

| # | Decision |
|---|---|
| S24-1 | **A language goes live for voice only after it passes testing.** HQ → Languages lists isiXhosa, Afrikaans and Sesotho (and any other SA language later), each at a stage: **Off → Testing → Live**. Testing has a QA checklist that a named reviewer (HQ content or admin) ticks: (1) read-aloud samples sound right (HQ plays them in the page), (2) voice questions are understood (HQ records a sample in the browser and sees the transcript), (3) Lum's replies in the language read naturally (HQ asks a sample question and sees the reply), (4) the glossary of school terms is checked. **Go live** is allowed only when all four are ticked. Each change is audited with the reviewer's name and notes. English and isiZulu are always live. |
| S24-2 | **Testers first.** In Testing, a language is offered only to learners HQ adds as language testers (for example the pilot families' children), so real learners can try it before everyone. Live languages are offered to everyone. |
| S24-3 | **The learner's voice language.** The learner (Me → Voice) or a parent (child settings) picks a voice language from the live ones (and testing ones for testers). It defaults to the home language when that is live, otherwise English. It decides: (a) the language Lum hears for voice questions on web and app, (b) the language Lum replies in, using the AI provider's support for that language with the glossary, and (c) the voice that reads Lum's replies aloud. That voice comes from HQ's Azure/Google voice for the language. Only Lum's own saved reply is spoken, never text the device sends. Read-aloud of lessons keeps the lesson's language. |
| S24-4 | **Localisation QA.** (a) An automatic check (in CI) fails if any translated string is missing a placeholder such as `{name}`, adds one, or is empty, or if a key exists in a translation but not in English. (b) HQ → Languages shows each language's sample phrases and the Lum glossary for reviewers. (c) Reviewers can flag a wrong word or phrase from the page. Flags go to a list HQ works through. Screen text stays in English and isiZulu this sprint; a new screen language needs Lumora's translators (the catalogue exports as CSV for them). |
| S24-5 | **Referral codes.** Every parent gets a personal code (for example `NOMSA-7K2`) and a link `lumora.co.za/r/NOMSA-7K2`, shown on the web Account page and in the app (Grown-ups, with the phone's share sheet). A new family signing up with a code is linked to the referrer. When the new family makes its first payment, each side gets the reward set by HQ. The default is one free month of Premium for one child, given as an HQ grant, so it never touches billing. Fair use: no reward for referring your own account, the same phone or email, or a family that has signed up before. Each parent can earn up to 12 rewards a year, and a family with a refunded first payment loses the reward. |
| S24-6 | **Campaigns.** HQ creates campaigns with a code (for example `BACKTOSCHOOL`), a reward (free days of Premium or Platinum for the new family, or none for tracking only), start and end dates, a cap on uses, and a source label (radio, school, WhatsApp, sponsor). A campaign link works like a referral link. HQ sees each campaign's funnel: sign-ups → child added → onboarded → active in week 1 → first payment. |
| S24-7 | **Insights v2 (HQ → Insights).** It adds: a date range (last 7, 30 or 90 days, or custom); the **funnel** from sign-up to first payment; **weekly cohorts** (the share of learners still active in weeks 1–8 after joining); breakdowns by **age world, province, grade band and voice language**; **paid learners counted per child**, including family-plan children; **family plans**; **referrals and campaigns** (sign-ups, conversions, rewards given, top referrers by count only, with no contact details); and **CSV export** of every table. All numbers are counts; groups smaller than 5 show as "fewer than 5" in exports. |
| S24-8 | **Privacy.** Referral and campaign reports never show the referred family's details to the referrer: the referrer sees only "2 families joined, 1 reward earned". Codes hold no personal data beyond the first name the parent chose. A parent can change their code once. |

---

## 2. Market-leader review (USA, UK, South Africa)

### Voice in more languages

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Duolingo (US) | Many languages, good voices | Teaches languages; doesn't tutor school subjects in SA home languages | Lum hears and answers in isiXhosa, Afrikaans and Sesotho, about CAPS work |
| Khanmigo (US) | Strong AI tutor | English-first; no SA languages | SA-language voice with a reviewed glossary of school terms |
| Seneca / BBC Bitesize (UK) | Clear read-aloud | English (and Welsh) only | Voices per language, switched on only after human review |
| Vodacom e-School / Siyavula (SA) | Local curriculum, zero-rated | Text-first; little voice in home languages | Voice questions and spoken answers in the learner's home language |

### Growth: referrals, campaigns and insights

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Duolingo / Headspace (US/UK) | Simple invite links, a free-time reward | Little fraud control; no school or radio campaign view | Fair-use rules, plus campaign funnels by source (radio, school, WhatsApp) |
| Outschool (US) | Referral credits for families | Credits are tied to payments and are complex | The reward is a plan grant: simple, and never touches billing |
| Takealot / FNB eBucks (SA) | Familiar referral culture in SA | Generic retail | Family-safe: no child data, and referrers see counts only |
| Amplitude / Mixpanel-style dashboards (US) | Cohorts and funnels | External tools mean sharing learner data | Cohorts and funnels built in, counts only, nothing leaves Lumora |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **24A** | A | HQ → Languages (stages, QA checklist with tests in the page, testers, audit), voice language for learners (web and app), Lum hears, replies and speaks in it, localisation QA check in CI, reviewer flags |
| **24B** | B | Referral codes (web and app, share), campaigns, rewards on first payment with fair use, HQ → Growth, Insights v2 (range, funnel, cohorts, breakdowns, family plans, referrals, CSV) |

## 4. Acceptance

1. HQ moves Sesotho to Testing, adds a pilot learner as a tester, plays a read-aloud sample, tries a voice question and a Lum reply, ticks the checklist and goes live.
2. A learner chooses Sesotho as her voice language. She asks Lum a question by voice (transcribed in Sesotho), Lum replies in Sesotho, and the reply is read aloud in the Sesotho voice. This works the same on web and app.
3. A Sesotho string with a missing `{name}` fails CI.
4. Nomsa shares her code; Thandi signs up with it and pays; both get a free Premium month for one child; HQ sees the referral in Growth and Insights. Referring her own second email earns nothing.
5. HQ creates a `BACKTOSCHOOL` radio campaign and sees its funnel and cohort.

---

## 3a. What 24A delivered (PR #75)

| Spec item | Status |
|---|---|
| Stages and checks (S24-1) | **HQ → Languages** (content team and admins): isiXhosa, Afrikaans and Sesotho start Off. **Start testing**, then four checks, each ticked by a named reviewer (read-aloud samples, voice questions, Lum's replies, glossary). **Go live** is refused until all four are ticked. Clearing a check on a live language takes it back to Testing. Every change is audited. In-page tests: play fixed sample phrases in the language's voice (HQ → Console), record up to 8 seconds and see the transcript, and ask a question to see Lum's reply. Reviewer flags (phrase, glossary, Lum, screen) go to an open list. |
| Testers first (S24-2) | In Testing, only learners HQ adds as testers can choose the language. When a language is switched off or moved back, learners who chose it fall back to their screen language (testers keep it while testing). |
| Voice language (S24-3) | Me → **Voice language** on web and app (shown once a third language is available): "Same as my screen language" or any available language. The server checks every choice (`VoiceLanguages::allowed`). Lum's chat has a language switch for English, isiZulu and the learner's voice language. Voice questions are transcribed in it: the app sends AMR-WB/WAV, and the website uses the browser recogniser for en/zu/af and otherwise records Opus (webm) for Google to transcribe. Lum replies in it, with a back-translation safety check and the glossary. Replies are read aloud by HQ's server voice for that language (`GET …/lum/messages/{uuid}/speech`: Lum's saved reply only), with the device voice as fallback. |
| Localisation QA (S24-4) | `@lumora/i18n` gains `qaIssues()` (empty strings, missing or extra placeholders, lost markup, unknown keys), run in CI on the bundled catalogues. `toCsv` and `fromCsv`, plus `pnpm --filter @lumora/i18n catalogue export <code>` and `catalogue check <file>`, are for Lumora's translators. The glossary builder now accepts isiXhosa, Afrikaans and Sesotho. |

**Needed from Lumora:** reviewers for each language, to tick the checks and correct the sample phrases (they were written by the team and must be checked by first-language speakers); HQ voices for each language (Azure has Afrikaans; isiXhosa and Sesotho need a provider that offers them); and translators for screen text.

Tests: `VoiceLanguagesTest` (3: HQ stages, checks, testers, samples, fallback, flags; the learner's choice limited to available languages, with home language as the default; the Sesotho demo: voice question transcribed in st-ZA, Lum's reply in Sesotho with back-translation, read aloud in the Sesotho server voice, and an unavailable language falling back to English). The i18n QA tests take the package to 6 tests. Full suite: 626 passing; Larastan, Pint, typecheck, unit tests, Vite build and Expo Android export are clean.

## 3b. What 24B delivered (PR #PRNUM)

| Spec item | Status |
|---|---|
| Referral codes (S24-5) | Every parent gets a code made from their first name (`NOMSA-7K2`) and a link `/r/CODE`. The link remembers the code for 30 days in a cookie and opens sign-up with the code filled in. Web sign-up and the app's sign-up have an optional "invite or campaign code" field. The parent sees the code on web (Account) and in the app (Grown-ups, with the phone's share sheet), with counts only. On the new family's first verified payment, both sides get 30 days of Premium for one child (the child on the smallest plan) as a plan grant that never touches billing. Fair use: the same phone or mailbox (ignoring +tags and Gmail dots) is never rewarded, a parent earns at most 12 rewards a year, and a refund of the first payment takes the grants back. The referrer is told by a new `referral` notification. |
| Campaigns (S24-6) | **HQ → Growth**: admins create campaigns with a code, name, source (radio, school, WhatsApp, sponsor, social, other), an optional reward (free days of Premium or Platinum for the new family), dates, a cap and a status. Campaign and referral codes can never clash. Each campaign shows its link and funnel: sign-ups → child added → onboarded → active in week 1 → first payment. Closed campaigns (dates or cap) link no new families. |
| Insights v2 (S24-7) | **HQ → Insights** keeps v1 and adds: a 7/30/90-day or custom range; the funnel for families who signed up in the range; 8 weekly cohorts with the share active in weeks 1–8; active learners by age world, province, grade band and voice language; paid children counted per child (own plans plus family-plan members); family plans (count, 2 or 3 children, children covered); referrals (joined, rewarded, fair-use refusals), campaign funnels and top referrers (first name and initial only). Every table exports as CSV, with counts of 1–4 shown as "fewer than 5" and formula injection prevented. Exports are audited. |
| Privacy (S24-8) | Referrers see only "n families joined · n rewards earned". A parent can change their code once. |

Tests: `ReferralsTest` (4: the demo with link, cookie, sign-up, first payment, rewards on both sides, counts only and refund clawback; a second email to the same mailbox earning nothing; a radio campaign with its reward, cap, funnel, plus a parent changing their code once; Insights v2 with range, funnel, cohorts, breakdowns, paid children, referrers and CSV small-number suppression). `NotificationsTest` now counts 21 types. Full suite: 630 passing; Larastan, Pint, typecheck, unit tests, Vite build and Expo Android export are clean.
