# Sprint 6 · Lum AI experience and parents

Phase 1 (Launch) · Weeks 13–14 · Teams A and B · **Status: approved 18 Dec 2026; revised 18 Dec 2026 for fully automatic content (S6-5); delivered 19 Dec 2026 (6A–6D, PRs #22–#25)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Lum AI chat in all three worlds (text and voice read-aloud) · "Explain this question" and home-language explanations (English, isiZulu at launch) · Age rules: private chats from 14 |
| B · Platform | Notifications: push, WhatsApp, email, quiet hours · Parent dashboard: progress, mastery, weak topics, screen-time limits, approvals · Weekly WhatsApp summary |

**Demo:** a parent sees this week's progress and weak topics; a learner asks Lum AI in isiZulu.

**Needed from Lumora:** WhatsApp Business account and templates approval. *(Revised: isiZulu reviewers no longer needed, S6-5.)*

**Milestone:** end of Sprint 6 completes the full learning loop (Delivery Plan): grade path, interactive lessons, mastery, Lum AI, parent dashboard.

### Decisions (approved 18 Dec 2026)

| # | Decision |
|---|---|
| S6-1 | Under 14 the parent can read Lum AI chats and the child is told so in plain words. From 14 chats are private; safety flags still alert the parent without showing the chat. |
| S6-2 | Quiet hours 20:00–07:00 by default, changeable by the parent; at most 2 learner notifications a day. |
| S6-3 | Weekly WhatsApp summary on Sunday evening per child, opt-out in one tap, SMS or email fallback. |
| S6-4 | WhatsApp receipts held back in 2B ship here once their template is approved. |
| S6-5 | **isiZulu without human review.** The glossary is generated and cross-checked by two models; explanations are back-translated and compared; reported wording is withdrawn and regenerated automatically. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khanmigo (US) | Tells children parents can see chats | One chat style for all ages | Three chat experiences by world |
| Maski, FoondaMate (SA) | WhatsApp reach and habit | Parents can't see; no path or mastery | Lum AI tied to lessons; parent dashboard |
| MTN LearnHub Plus with OUP (SA) | Adding an AI companion to curriculum content | Planned; high-school only | All ages, live in the launch |
| Matific (SA pilot) | isiXhosa maths for foundation learning | One subject, fixed text | Home-language explanations of the learner's own answer |
| IXL (US) | Weekly parent email and detailed reports | Email and teacher-style reports | WhatsApp summary in the parent's language, phone-first dashboard |
| Google Family Link (US) | Device-wide limits and bedtime | Not learning-aware; no iPhone supervision | Lumora learning-time limit and bedtime on web and both apps |

---

## 3. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **6A** | A | Lum AI chat per world on web and app; voice in and out |
| **6B** | A + B | "Explain this" and English/isiZulu explanations; glossary; wording reports |
| **6C** | B + A | Notifications service (push, WhatsApp, email, SMS), preferences, quiet hours; age rules |
| **6D** | B + A | Parent dashboard and controls; weekly WhatsApp summary; WhatsApp receipts |
| **6E** | B | Added 19 Dec 2026 at Lumora's request: more email, SMS and payment providers in HQ → Integrations, and recurring card billing on a third gateway |

---

## 3a. What 6A delivered (19 Dec 2026)

- **Three chat experiences, the same on web and app:**
  - **Sunny Clay** ("Talk to Lumi"): Lumi's replies are always read aloud. Each reply offers 2–3 picture answers to tap. Each one is checked by moderation and the maths check; unsafe ones are dropped. There is a big mic button and a photo button; typing is hidden behind "A grown-up can type". No typing is needed.
  - **Sunrise Trail**: suggested questions as chips ("Give me a hint", "Why is my answer wrong?" after a wrong answer, "Explain it another way", "Show me an example"). The lesson card sits beside the chat on wide screens and folds on phones. Read-aloud on demand, plus typing, voice and photo.
  - **The Studio**: study tools on any topic or question: Summarise this lesson, Quiz me (one question at a time, never the answer first), Explain differently, Make flashcards. Tools are server-checked to run only for 14 and over. Replies are formatted.
- **Shared formatting** (`@lumora/core` `richText`, `speakable`): paragraphs, lists, **bold**, *italics*, code, and fractions and powers drawn as maths in The Studio. It never produces HTML from a reply, so no markup can get in. Read-aloud says "3 over 8".
- **"Streaming" and Stop** (change from §4.1): every reply is checked in full (maths, answer leak, moderation) before any of it is shown, so it is revealed word by word on screen rather than streamed from the model. The child never sees an unchecked half-reply. Stop ends the reveal or drops a reply still on its way, and stops read-aloud.
- **Thumbs up/down** on every Lumi reply (outside Sunny Clay), with a reason for 👎 (wrong, confusing, too long, not helpful, not kind). HQ → AI shows this month's counts and the latest 👎 replies with the question and model, for quality review.
- **Age banner**: under 14, "Your grown-up can see these chats."; from 14, "Your chats with Lumi are private." The full age rules come in 6C.
- **API**: `POST /learners/{uuid}/lum/messages/{message}/feedback`; `context.tool` on messages; replies now carry `choices`, `tool` and `feedback`.
- **Tests**: `LumAiTest` now has 11 tests (choices and feedback; Studio tools and the age check), and `HqAiTest` covers ratings. Checks: Pest passed 322 of 322, core tests passed 67 of 67, Larastan reported 0 errors, typecheck passed, and the Vite build and Expo Android export both completed.

## 3b. What 6B delivered (19 Dec 2026)

- **"Explain this"** on every coaching question, and **"✦ Explain my answer"** on every wrong answer (web and app).
  - Before answering, Lumi explains what the question asks and the idea it needs, never the answer.
  - After answering, Lumi looks at the learner's own answer: what they did right, where it went wrong, then the worked solution step by step.
  - `POST /learners/{uuid}/lum/explain` (item, response, language). It runs through the same checks as any Lum AI message (plan, test lock, maths, leak, moderation).
- **English ⇄ isiZulu toggle** in every chat. It starts in isiZulu for learners whose home language it is, and switching it re-explains the last explanation in the other language. Subject terms stay in English with the isiZulu beside them, configurable per subject in HQ (`subjects.keep_english_terms`). Read-aloud uses each reply's language.
- **Glossary without human review** (S6-5): `glossary_terms`.
  - One model proposes terms from a subject's published lessons. A second model, a different provider when one is set up, confirms each one, and only confirmed terms are used.
  - Builds only ever add new terms: a weekly rebuild (`glossary:build`, Sundays 03:10) never undoes an HQ withdrawal or resets report counts.
  - HQ → Content has a glossary card: build or add terms, keep terms in English or not, and withdraw a term.
- **Checks on every isiZulu reply**:
  - Agreed terms go into the prompt. Any subject term used in English without its isiZulu gets an "Amagama: term — translation" line added.
  - A second model translates the reply back into English, and the maths, answer-leak and moderation checks run again on that translation. A reply that fails is replaced with a safe isiZulu coaching line, and the back-translation is kept with the message.
- **Report wording**: learners (and parents viewing chats) can report a Lumi reply. It is withdrawn ("Lumi will say it another way") and the learner gets a new wording. The subject terms it used count towards their entry: after 3 reports a term is rewritten and checked again by the second model.
- **Fixed in 5C's answer-leak check**: an answer at the end of a sentence ("…yi-5/8.") was missed, because the full stop was read as a decimal point. The tests caught it.
- **isiZulu UI strings**: every key in `packages/i18n` now has isiZulu (AI-generated, under the same report-and-replace rule), and a test checks full coverage and matching placeholders. Two English lines that still said Lum AI was "coming" are updated.
  - **Not yet:** much of the text on the screens built in Sprints 3–6 is written in the screens themselves rather than in `packages/i18n`, so it shows in English for isiZulu users. Moving it into the dictionary is listed for the Sprint 7 spec.
- **Tests**: `LumAiTest` (16 tests): explain before and after, isiZulu with glossary, back-translation fallback, glossary build, rebuild and replace, report. Also `HqGlossaryTest`. Checks: Pest passed 328 of 328, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3c. What 6C delivered (19 Dec 2026)

- **One notifications service** (`App\Domain\Notifications\Notifier`) for in-app messages, push (apps and website), WhatsApp, e-mail and SMS. The tables are `notification_types`, `notification_preferences`, `notifications` and `push_tokens`. Delivery is one queued job per channel (`DeliverNotification`).
  - **Quiet hours** per family (default 20:00–07:00 SAST, set by the parent): messages are held and released every 5 minutes once quiet hours end.
  - **Learners** get at most 2 outside messages a day.
  - **Safety alerts** are urgent: they ignore quiet hours and the cap, always go on every channel, and can't be switched off.
- **Types at launch**:
  - Parents: safety alert, weekly summary (sent in 6D), approvals, receipts, payment reminders, teen privacy.
  - Learners: a gentle learning reminder (16:00 SAST, only on days without learning and only for learners active in the last 2 weeks, never a streak), new badge (in Lumora), chats now private.
  - Lum AI safety alerts now go through this service on every channel.
- **App push**: Expo push service with an optional access token. **The EAS project ID is set in HQ → Integrations → Expo push and the apps fetch it at start-up** (`GET /api/v1/app-config`), so push can be connected after the apps are published. Devices that Expo reports as gone are removed. Tapping a notification opens the matching app screen.
- **Website push**: Web Push encryption (RFC 8291) and VAPID signing (RFC 8292) written with PHP's own OpenSSL, because the library could not be installed here. The encryption is tested against the RFC's own test vector and matches byte for byte. There is a service worker (`public/sw.js`), and parents can turn on push in their browser. HQ generates the VAPID keys. Subscriptions that have expired are removed.
- **WhatsApp**: messages use the type's approved template (`OutboundMessage::template`). Without an approved template, or without WhatsApp, they fall back to SMS and then e-mail. HQ → Notifications holds template names per language (English, isiZulu) and reads each template's approval status from Meta.
- **Preferences**: parents choose the channel for each type and set quiet hours on the website (Account) and in the app (Account). For each child, the parent sets reminders on the child's page; a child's own session can't change them. A 🔔 in the parent area of the website shows in-Lumora messages.
- **Age rules** (§4.3):
  - From 14, the chat list for a parent returns only this week's Lumi questions and safety alerts from the last 30 days; opening a chat is refused.
  - On the 14th birthday (06:30 SAST) the learner and the parent are told (`notifications:daily birthdays`).
  - Safety alerts never contain the child's words, at any age.
- **HQ → Notifications**: types (on/off and default channels; the safety alert is locked on), WhatsApp templates and their status, app and website push status with device counts, web push key generation, delivery in the last 7 days, and "Send me a test".
- **API**: `GET/PUT /me/notification-preferences` (with `?learner=` for a child), `POST/DELETE /me/push-tokens`, `GET /me/notifications`, `POST /me/notifications/read`, `GET /app-config`.
- **Tests**: `NotificationsTest` (9 tests), `WebPushTest` (the RFC vector and a round trip), plus Lum privacy. Checks: Pest passed 339 of 339, Larastan reported 0 errors, typecheck and all JS tests passed (app 8 of 8), and the Vite build and Expo Android export both completed.

## 3d. What 6D delivered (19 Dec 2026)

- **Parent dashboard**, the same on the website and in the app:
  - *Family view* (top of My family): each child's week (learning days against the goal, minutes, sessions, newly mastered topics) and any safety alert.
  - *Child view* (the child's Learning tab): week figures, mastery changes, mastery by subject (counts the parent sees; the child sees only the words), weak topics each with a **home tip**, and Lum AI use.
  - Home tips are written automatically (`GenerateHomeTip`, moderated, with a plain fallback such as "Ask Zinhle to teach you one thing about …").
- **Learning time controls** per child: daily limit (15–120 min or none), bedtime (until 05:00 SAST) and Lum AI on/off.
  - Enforced on the server (`learning.time` middleware, HTTP 423) for Lum AI, coaching and tests, so they apply on every device. A parent's own session is never blocked.
  - The learner's home shows a calm "Time to rest. See you tomorrow!" screen with a resting Lumi in place of the day's topics.
- **Approvals**:
  - A teen (Grades 10–12) can ask to change electives under My subjects. The choice is checked against the grade's subject rules before it is sent.
  - A Studio learner can ask for Premium from Lum AI's closed panel.
  - The parent approves or declines on the website or in the app (and gets a notification). Approving subjects re-applies them and rebuilds the plan. Approving a plan opens the child's Subscription tab. The learner is told the outcome (`approval_decided`).
- **Weekly summary** (`notifications:weekly-summary`): Sundays at 18:00 SAST by default (HQ → Settings `weekly_summary_hour`), WhatsApp template with child, days, goal, a win, a topic to help with and a link, otherwise SMS or e-mail.
  - Every summary has a signed one-tap stop link. Replying STOP, *yeka* or *ima* on WhatsApp also stops parent WhatsApp messages.
- **Payment receipts** now go through the notifications service (`payment_receipt`).
- **API**: `GET /parent/dashboard`, `GET /learners/{uuid}/dashboard`, `PUT /learners/{uuid}/controls`, `POST /learners/{uuid}/approvals`, `POST /approvals/{uuid}`.
- **Tests**: `ParentDashboardTest` (5 tests). Checks: Pest passed 344 of 344, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo Android export both completed.

## 3e. 6E specification: more providers in HQ → Integrations (20 Dec 2026)

Lumora asked for the major South African providers to be ready to connect, all from HQ → Integrations and never from `.env`.

### Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khan Academy Kids (US) | Free, no payments needed | Not an option for a paid SA product | Card, instant EFT and SA wallets |
| BBC Bitesize (UK) | Free | No family billing | Monthly plans and prepaid months for families without cards |
| Snapplify / Siyavula (SA) | Local payments | Mostly card or school invoices | Instant EFT (Ozow) and prepaid months, which suit families who don't use cards |
| Duolingo (US) | Store and card subscriptions | No local EFT in SA | PayFast, Paystack, Peach, Yoco, Ozow and PayU, chosen in HQ |

### Scope

| Area | Providers added | How they work |
|---|---|---|
| Email | SendGrid, Postmark, Mailjet, Everlytic (SA) | Same `MessageRouter` and live "Test connection" as Brevo, SES, Mailgun and SMTP |
| SMS | Panacea Mobile (SA), Africa's Talking, Vonage | Same as Clickatell, BulkSMS, SMSPortal and Twilio |
| Monthly card billing | **Peach Payments** (new); PayFast and Paystack already live | Peach stores the card on the first payment (card-on-file, 3-D Secure). Lumora then charges each renewal itself, merchant-initiated, through a daily job. |
| Pay once for 1, 3 or 12 months | **Yoco** (card), **Ozow** (instant EFT), **PayU** (card and EFT) | No card is stored and there is no automatic renewal. Lumora reminds the parent 7 and 1 days before the end, and paying again extends the plan from its end date. |

### Rules

- Every gateway's notice is verified before anything changes:
  - **Yoco**: Standard Webhooks signature, checked within 3 minutes.
  - **Ozow**: SHA-512 hash, then a confirmation lookup.
  - **PayU**: `getTransaction` lookup.
  - **Peach**: payment status queried on the server.
- Amounts are always checked against the expected price, as for PayFast and Paystack.
- Test and live mode come from each provider's mode in HQ → Integrations. A test notice is ignored in live mode.
- Yoco's webhook is registered automatically by "Test connection", which saves its secret.
- Refunds:
  - Peach, PayU and Yoco refund through their APIs (Yoco refunds full payments only).
  - Ozow refunds are made in the Ozow merchant portal; Lumora says so instead of pretending.
- A daily job charges Peach renewals and retries during the grace period. It never charges twice for the same period.

## 3f. What 6E delivered (20 Dec 2026)

- **Email**: SendGrid, Postmark, Mailjet and Everlytic, alongside Brevo, SES, Mailgun and SMTP.
  - Each has a live "Test connection". SendGrid also checks that its key has the Mail Send permission.
  - Everlytic has no read-only check, so it sends one short email to an HQ test address.
- **SMS**: Panacea Mobile, Africa's Talking (the `sandbox` username uses the sandbox) and Vonage, alongside Clickatell, BulkSMS, SMSPortal and Twilio. Each test reads the account balance.
- **Monthly card billing on Peach Payments**:
  - The first month is paid on Peach's 3-D Secure card form (COPYandPAY widget on `/pay/peach/{checkout}`, which only the paying parent can open). The card is stored with Peach (`createRegistration`, standing instruction INITIAL/RECURRING/CIT).
  - The result is always read from Peach on the server, on return and in the daily sweep.
  - A new daily job (`billing-charge-renewals`, 06:45) charges each due renewal merchant-initiated (REPEATED/RECURRING/MIT). It charges once per period and retries once a day during grace.
  - "Update card" pays the next month now with a new card.
  - Refunds use paymentType RF.
- **Prepaid months on Yoco (card), Ozow (instant EFT) and PayU (card or EFT)**:
  - The parent chooses 1, 3 or 12 months and pays once. Nothing renews by itself.
  - Lumora reminds the parent 7 days and 1 day before the end, and the plan returns to Standard on the end date.
  - Paying again extends the plan from its end date instead of overlapping. The new payment is recorded on the running plan.
  - Verification:
    - **Yoco**: Standard Webhooks signature, accepted within 3 minutes. "Test connection" registers the webhook and saves its secret.
    - **Ozow**: SHA-512 hash in Ozow's field order, then a `GetTransactionByReference` confirmation. Test notices are refused in live mode.
    - **PayU**: the IPN is only a prompt; `getTransaction` decides the state and amount.
  - Refunds:
    - Yoco refunds full payments only.
    - PayU uses `doTransaction CREDIT`.
    - Ozow refunds are made in the Ozow portal, and Lumora says so.
- **Billing changes**:
  - `PaymentGateway::billing()` reports how each gateway renews: `gateway`, `merchant` or `prepaid`.
  - The billing API returns `gateway_modes` and `prepaid_months`, and the subscription shows `prepaid` and `gateway`.
  - The upgrade credit now covers the real paid period, so prepaid plans get the right refund.
- **Website plan page**: all six gateways are offered in order, with a months picker and the total for pay-once methods. A prepaid plan shows "Paid until …" and **Add more months**; there is no Update card or Cancel for prepaid plans.
- **HQ → Integrations**: new entries with setup steps. Payments now default to test mode (sandbox or staging) until HQ switches to live.
- **Tests**: new `Sprint6eIntegrationsTest` (6) covers:
  - SendGrid and Everlytic;
  - Yoco signature, age and auto-registered secret;
  - prepaid extension and the reminder then expiry;
  - Ozow hash, confirmation and live-mode refusal;
  - PayU `getTransaction`;
  - the Peach page, owner-only access, server-side result, merchant-initiated renewal once per period, and decline into grace.

  `MessagingProvidersTest` gains five providers. Checks: Pest passed 469 of 469, Larastan reported 0 errors, typecheck and all JS tests passed, and the Vite build and Expo export both completed.
- **Before live**: run one sandbox payment per gateway with Lumora's merchant accounts. Peach must enable card-on-file, and may give a separate recurring entity ID.

## 4. Team A specification

### 4.1 Lum AI chat (6A)

| World | Experience |
|---|---|
| Sunny Clay | Lumi talks (read aloud always); child answers by tapping picture options or speaking (speech-to-text); no typing needed; 3–4 turns per topic |
| Sunrise Trail | Guided chat: suggested questions as chips, the lesson card beside the chat, read-aloud on demand, typing and voice |
| The Studio | Full panel: chat plus tools (summarise this lesson, quiz me, explain differently, make flashcards); markdown and maths rendering |

- Opens from any lesson step, practice item, wrong answer, or the home "Ask Lum" button; carries the screen context (Sprint 5).
- **Voice:** speech-to-text via the device (app) and the browser where supported (web), with Azure or Google as an HQ option per language; text-to-speech as in Sprint 4.
- Streaming replies; "Stop" button; thumbs up/down with a reason (feeds quality review in HQ).
- Plan limits and test lock from Sprint 5 apply.

### 4.2 "Explain this" and home language (6B)

- An **Explain this** button on every question and on every wrong answer: explains the learner's own answer step by step (retrieval from the worked solution plus the learner's response).
- **Language toggle** English ⇄ isiZulu per explanation and per chat. Subject terms stay in English with the isiZulu explanation beside them (e.g. "numerator — inombolo engenhla"), configurable per subject.
- **Glossary** (`glossary_terms`: term, language, translation, subject, source, checks): generated per subject and cross-checked by a second model (S6-5); prompts include glossary terms; outputs are checked so those terms are used.
- **Report wording:** learners and parents can flag an explanation; it is withdrawn and regenerated, and repeated reports on a term update the glossary automatically.
- UI strings in isiZulu move to full coverage, generated and back-translation-checked (`packages/i18n`).

### 4.3 Age rules (6C)

- Age from date of birth, re-checked daily (as the age worlds are).
- **Under 14:** chat history visible to the parent; banner in chat: "Your grown-up can see these chats."
- **14 and over:** chats private; the parent sees only usage counts and safety alerts. On the 14th birthday the learner is told chats are now private.
- Safety flags (Sprint 5) always notify the parent, at any age, with the category but not the text for 14+.

---

## 5. Team B specification

### 5.1 Notifications service (6C)

- **Channels:** push (Expo Push Service for the apps; Web Push for the website with VAPID keys from HQ), WhatsApp (Cloud API templates via the Sprint 1 router), email, SMS fallback.
- **Model:** `notification_types` (key, audience, channels, default on/off, template per channel and language), `notification_preferences` (user or learner, type, channel, enabled), `notifications` (recipient, type, payload, channel, status, sent_at, read_at), `push_tokens` (user or learner device, platform, token, last_seen).
- **Quiet hours** per family (default 20:00–07:00 Africa/Johannesburg): non-urgent notifications are held until the end of quiet hours; safety alerts bypass.
- **Caps:** at most 2 learner notifications a day; parent digest batching.
- **Types at launch:** lesson reminder (gentle, learner), weekly summary (parent), safety alert (parent), plan change approval (parent), payment receipt and reminders (parent, from 2B), new badge (learner, in-app only).
- **Templates** for WhatsApp submitted for approval from HQ; HQ shows template status.

### 5.2 Parent dashboard and controls (6D)

- **Per child** (web and app, phone-first):
  - This week: learning days vs goal, minutes, lessons finished.
  - Mastery changes this week; mastery by subject (counts per level, no percentages shown to the child).
  - Weak topics, each with "How to help at home" (a short tip generated from the lesson and approved in the Studio).
  - Lum AI: messages this week, topics asked about, chats (under 14), safety alerts.
- **Controls:**
  - Daily learning-time limit and bedtime per child, enforced in the app and website (server time; the learner sees "Time to rest — see you tomorrow").
  - Lum AI on or off per child.
  - Approvals: FET subject changes (Sprint 3), plan changes requested by an own-login teen.
- **Family overview:** all children on one screen.

### 5.3 Weekly WhatsApp summary (6D)

- Sunday 18:00 per child (configurable): learning days, one win ("Mastered Fractions"), one topic to help with, a link to the dashboard.
- Approved template per language (English, isiZulu); opt-out link and "STOP" handling; SMS or email fallback when WhatsApp is unavailable or opted out.
- Spark Card question for ages 1–7 added in Sprint 7.
- **Receipts:** WhatsApp receipt template for 2B payments, with the PDF link.

---

## 6. API summary

| Method and path | Who |
|---|---|
| `POST /api/v1/learners/{uuid}/lum/messages` (streamed), `POST …/lum/explain` (item + response) | child session, teen |
| `GET /api/v1/learners/{uuid}/lum/conversations` (respects age rules) | parent, teen |
| `GET /api/v1/parent/dashboard`, `GET /api/v1/learners/{uuid}/dashboard` | parent |
| `PUT /api/v1/learners/{uuid}/controls` (time limit, bedtime, Lum AI on/off) | parent |
| `GET/PUT /api/v1/me/notification-preferences`, `POST /api/v1/me/push-tokens` | parent, learner |
| `POST /api/v1/approvals/{id}` (approve or decline) | parent |
| HQ: notification types and templates, glossary, flagged explanations | HQ |

---

## 7. Acceptance and demo

1. A Grade 5 learner asks Lum AI in isiZulu why their fraction answer was wrong; the explanation uses approved isiZulu terms and the read-aloud works.
2. A 6-year-old talks to Lumi by voice and taps picture answers; no typing is needed.
3. A parent of a 12-year-old reads their chats; a 15-year-old's chats are private, but a safety alert still reaches the parent.
4. The parent dashboard shows this week's learning days, mastery changes and weak topics with home tips, on the website and the app.
5. A bedtime of 20:00 stops learning on both web and app; a lesson reminder is held during quiet hours.
6. On Sunday the parent gets the WhatsApp summary in isiZulu; replying STOP turns it off; a parent without WhatsApp gets SMS.

## 8. Needed from Lumora

| Item | Needed by |
|---|---|
| WhatsApp Business account, display name approval, message templates (summary, receipts, alerts) | Start of sprint |
| Speech-to-text and voice provider choice (device, Azure or Google) | Start of sprint |

## 9. Risks

| Risk | Mitigation |
|---|---|
| WhatsApp template approval delays | Submit in week 1; SMS and email fallback ready |
| isiZulu quality without human review | Two-model glossary checks, back-translation, report-and-replace |
| Notification fatigue | Caps, quiet hours, preferences, digest batching |
| Privacy of teen chats | Age rules enforced on the server; audited access |
