# Sprint 1 · Accounts and app shell

Phase 1 (Launch) · Weeks 3–4 · Teams A and B · **Status: merged 18 Dec 2026 (PR #2, CI green). Staging deploy skipped until the VPS secrets are set.**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Three-door app shell (Explore, Learn, Build) and navigation per world · Age-world theme engine (Sunny Clay, Sunrise Trail, The Studio) · Lumi component: speech bubble, read-aloud, states |
| B · Platform | Sign-up and login: WhatsApp OTP, email and password · Parent and learner accounts, roles and permissions · Consent & Privacy Centre (POPIA consent per learner, history log) · HQ console shell with role-based access and audit log |

**Demo:** A parent signs up, gives consent and adds a learner. The app opens in the correct age world. HQ configures and tests WhatsApp, SMS and email.

**Needed from Lumora:** draft consent wording for legal review.

**Carried in from the handover:**
- HQ → Integrations page, with live testers for WhatsApp, SMS and email.
- Fix `ProviderCatalog::liveTestSprint` values to match the plan.

### Baseline check (v1.1 rules)

| Rule | How Sprint 1 follows it |
|---|---|
| Parents approve key actions under 13 | Only a guardian can create learner profiles. Learners under 13 never get their own login. |
| POPIA: separate consent per learner and purpose, append-only | Builds on the Sprint 0 `consents` ledger. The UI shows every purpose separately, with full history. |
| Providers configured in HQ, never `.env` | WhatsApp, SMS and email are read from `integration_settings` at send time. |
| Data stays in South Africa (production) | No new third-party processors outside the Integrations catalog. |
| No points, XP, levels, streak pressure | Sprint 1 home screens show none. Design D v2.1 mock-up elements that conflict (Studio "streak" and "+120", Little "Garden level") are **not built** (see §9, decision D1). |
| UI standard | Split-screen sign-in, segmented OTP with paste and auto-advance, show/hide password, stepped sign-up with a visual role choice. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khan Academy Kids (US) | Parent account first; child profiles need no email; a parent gate protects settings | Email-based sign-up only; one age band | WhatsApp OTP sign-up for SA families; one account across three age worlds |
| Duolingo (US) | Try first, sign up later; very fast, playful onboarding; strong character | Thin age assurance; no guardian consent dashboard | Guided parent onboarding with POPIA consent built in; Lumi guides but never rushes consent |
| Prodigy (US) | Parent and child accounts linked; teacher links later | Upsell-heavy parent area | Parent area is about control and privacy first; no pricing in Sprint 1 flows |
| BBC Bitesize (UK) | Clear, child-friendly privacy notices | No per-child consent dashboard or history | Consent & Privacy Centre: each purpose per child, changeable, full history, downloadable |
| Seneca / CENTURY (UK) | Clean teen sign-in, school-code linking | Teen-only or school-only; weak family model | Siblings in one flow; teens 13+ get their own login linked to the parent |
| Siyavula / Snapplify (SA) | SA school logins; local trust | Plain form sign-up; email-centric; dated look | Premium split-screen sign-in, segmented OTP, WhatsApp first, low-data mode |
| Paper Video / Vodacom e-School (SA) | Mobile-number sign-up familiar to SA users; zero-rated access | SMS only; basic UI; no family or consent model | WhatsApp OTP with automatic SMS fallback; family model; consent centre |

**Takeaways built into this spec:**
- Phone-first sign-up (WhatsApp, then SMS).
- Parent gate on child devices.
- Child profiles without credentials.
- Teen login linked to the parent.
- Visible, changeable consent with history.

---

## 3. Sub-sprints and PRs

Four PRs, each sized for CI jobs of about 10–12 minutes. 1A and 1D can start in parallel. 1B depends on 1A. 1C is independent.

| Sub-sprint | Team | Theme | Depends on |
|---|---|---|---|
| **1A** | B | Identity core: OTP engine, messaging senders, email/password, tokens, rate limits, ProviderCatalog fix | — |
| **1B** | B (+ portal dev) | Families: parent sign-up web flow, learner profiles, siblings, teen login, parent PIN, Consent & Privacy Centre, permissions | 1A |
| **1C** | B (+ portal dev) | HQ console: staff invites, mandatory 2FA, role-based nav, audit log viewer, Integrations page and live testers | — (uses 1A senders for test messages; merged after 1A) |
| **1D** | A | Learner app: auth screens, profile picker and parent gate, world from date of birth, three-door navigation per world, Lumi v1, low-data mode | 1A API contract (mocked until merged) |

---

## 4. Team B specification

### 4.1 Sub-sprint 1A · Identity core

#### Sign-in methods

| Method | Who | Rules |
|---|---|---|
| Phone + OTP (WhatsApp first, SMS fallback) | Parents, learners 13+ | E.164. SA numbers (+27) are the default; other countries are allowed for WhatsApp only. 6-digit code, valid 10 minutes, 5 attempts per code. |
| Email + password | Parents, learners 13+ | Email verified by a 6-digit email code. Password min 10 characters, checked against breached-password lists (`Password::uncompromised()`, k-anonymity). No composition rules. |
| Email + password + TOTP 2FA | HQ staff (all HQ roles) | Mandatory. No phone OTP for staff (SIM-swap risk). |

#### OTP engine (`App\Domain\Identity\Otp`)
- `OtpService::issue(destination, purpose, channel?)` creates a challenge. The code is stored as a hash and never logged. It is sent through `MessageRouter`.
- **Purposes:** `sign_up`, `sign_in`, `verify_phone`, `verify_email`, `reset_password`, `link_teen`.
- **Channel order for phones:** the primary WhatsApp provider first. If there is no `delivered` status webhook within **30 s**, or the send fails, the router falls back to the primary SMS provider (non-SA numbers have no SMS fallback). The UI offers a "Send by SMS instead" link after 30 s.
- **Resend cooldown:** 30 s, then 60 s, then 120 s. Max 5 codes per destination per hour and 10 per IP per hour.
- **Wrong code:** a generic error and the attempts left. After 5 failures the challenge is locked and a new code is needed.
- **No account enumeration:** sign-in for an unknown number still says "code sent", but no message is sent. Sign-up for an existing number says "this number already has an account → sign in".

#### Messaging (`App\Domain\Messaging`)
- `MessageRouter` resolves the primary enabled provider per category through the Sprint 0 `IntegrationManager`.
- Senders and live testers:
  - **WhatsApp Cloud API:** authentication template + webhook for delivery status, with `X-Hub-Signature-256` verified using the app secret.
  - **SMS:** Clickatell, BulkSMS, SMSPortal, Twilio.
  - **Email:** Brevo, SES, Mailgun, SMTP.
- Each send is queued (Horizon `messages` queue), retried twice with backoff, and logged in `message_logs` without message content.

#### Tokens and sessions
- **Portals (web, Inertia):** session cookie, `SameSite=Lax`, secure, HTTP-only. Idle timeout 2 h for parents and 30 min for HQ.
- **Learner app:** Sanctum personal access tokens, stored in `expo-secure-store` on device (a web build uses an HTTP-only cookie through the same Sanctum SPA flow).
- **Token abilities:**
  - `guardian`: full parent scope.
  - `learner:{uuid}`: one learner, issued when a child profile is opened on a parent's device.
  - `learner-self`: a teen's own login.
- **Expiry:** tokens expire after 30 days unused. The device list appears in the parent portal (1B).

#### Data changes (1A)

| Table | Change |
|---|---|
| `otp_challenges` (new) | `id` uuid, `destination_hash` (sha256 + app key), `destination_masked` (e.g. +27 82 ••• 4567), `purpose`, `channel`, `code_hash`, `attempts`, `max_attempts`, `expires_at`, `consumed_at`, `locked_at`, `ip_address`, `created_at`. Index on (`destination_hash`, `purpose`, `created_at`). Pruned after 30 days. |
| `message_logs` (new) | `id`, `category`, `provider_key`, `purpose`, `destination_masked`, `status` (queued/sent/delivered/failed), `provider_message_id`, `error`, `fallback_of_id`, timestamps. No message body. Pruned after 180 days. |
| `users` | Add `two_factor_secret` (encrypted), `two_factor_recovery_codes` (encrypted), `two_factor_confirmed_at`, `parent_pin` (hashed, nullable), `invited_by_user_id` (nullable). |

#### API (1A) — all under `/api/v1/auth`, with a stricter throttle (`auth`: 10/min per IP)

| Endpoint | Purpose |
|---|---|
| `POST otp/request` | `{destination, purpose}` → `{challenge_id, channel, resend_after, expires_at}` |
| `POST otp/resend` | `{challenge_id, channel?}`; channel `sms` forces the fallback |
| `POST otp/verify` | `{challenge_id, code}` → a short-lived verification token (10 min) used by register/login |
| `POST register` | Parent: `{name, verification_token | email+password, locale, accepted_terms_version}` |
| `POST login` | `{verification_token}` or `{email, password}` → token + profile summary |
| `POST password/forgot`, `POST password/reset` | Email code flow (reuses OTP engine, purpose `reset_password`) |
| `POST logout` | Revoke current token |
| `GET me` | User, roles, learners (uuid, first name, world, avatar), entitlements placeholder |
| `POST webhooks/whatsapp` (outside `/auth`) | Delivery status; signature verified |

#### ProviderCatalog fix
- Payments: 9 → **2**
- AI: 4 → **5**
- Bunny Stream: 3 → **8**
- LiveKit: 20 → **17**

A test asserts these values against the Delivery Plan.

#### 1A acceptance
- A parent can register and sign in by WhatsApp OTP, SMS OTP or email + password.
- The fallback to SMS happens automatically after 30 s.
- Rate limits, lockout and no-enumeration rules are covered by Pest tests.
- No OTP code appears in logs, `message_logs` or exceptions (tested).

---

### 4.2 Sub-sprint 1B · Families, learners and consent

#### Parent sign-up flow (web portal; the app has the same steps natively, see 1D)

The UI standard applies: a branded split screen with a Lumi illustration and a world preview on the left, and the form on the right. Each step is one card with a progress indicator.

| Step | Screen | Fields and rules |
|---|---|---|
| 0 | **Who are you?** (visual role choice) | Cards: **Parent or guardian** (active) · **I'm 13 or older** (teen-start, see R5) · **School** and **Teacher** (show "Coming soon", capture email to a waitlist, see R6) |
| 1 | Your number or email | Phone (country picker, +27 default) **or** email tab |
| 2 | Verify | 6 segmented OTP boxes; paste fills all; auto-advance and auto-submit; resend timer; "Send by SMS instead" after 30 s |
| 3 | About you | Full name; preferred language (English, isiZulu at launch; others listed as "coming"); optional email or phone (the method not used in step 1); password optional for phone users ("add later") |
| 4 | Parent PIN | 4-digit PIN entered twice; used for the parent gate on shared devices. Plain-language explanation. |
| 5 | Add your children | Repeatable child card (siblings in one flow): first name, date of birth (day/month/year pickers), grade (optional, defaulted from age, from the curriculum API), home language. Each card shows a live preview chip of the child's world (e.g. "Thabo → Rising Builders · Sunrise Trail"). |
| 6 | Consent | Per child, per purpose (see below). Required purpose first, then optional ones. Each with a plain-language "what this means" expander. |
| 7 | Done | "Open Lumora on this device" (app deep link / learner web) and "Get the app" links; summary of children and their worlds |

#### Learner profile rules
- **Age:** 1 to 18 inclusive at creation. A date of birth in the future, under 1 year or 19+ is rejected with a friendly message.
- **World:** always computed from the date of birth (`AgeWorld`). It is never stored, so the birthday switch is automatic.
- **Duplicates:** the same first name and date of birth under the same guardian triggers a warning, but is allowed (twins with the same name are unlikely, but it's a confirm, not a block).
- **Limits:** max 8 learner profiles per guardian (configurable in HQ settings).
- **Deletion:** soft delete. A 30-day restore window, then a hard purge job (logged).

#### Teen own login (addition R2)
- Available only when the learner is **13+**.
- The parent opens the child → "Give Thabo his own login" → enters the teen's phone or email.
- The teen receives an OTP with purpose `link_teen`, verifies, and optionally sets a password. A `users` row is created with role `learner` and linked through `learner_profiles.user_id`.
- The parent can revoke the teen's login at any time (all its tokens are revoked; the profile stays).
- POPIA still treats 13–17 as children, so consent stays with the guardian. A teen cannot change consents.

#### Consent & Privacy Centre (parent portal and app)

| Element | Behaviour |
|---|---|
| Per-child panel | Lists all purposes from `ConsentPurpose`, each with current state, the date and the policy version |
| Change consent | A toggle with a confirmation dialog that explains the effect. Each change appends a ledger row (never updates). |
| Required purpose (`account`) | Can't be toggled off directly. Withdrawing it is a "Close this child's profile" action with consequences explained (→ soft delete + 30-day purge). |
| History | Timeline of every entry: purpose, granted/withdrawn, date and time, policy version, device, who changed it |
| Policy version change | When `POLICY_VERSION` changes, the parent sees a re-consent banner. Optional purposes granted under an old version stay valid until re-confirmed or 90 days pass (configurable). |
| Download | "Download my child's data" (JSON + readable PDF, queued and emailed or available in the portal for 7 days), see R7 |
| Effects | Consent checks are enforced on the server through a `consent:{purpose}` middleware and policy helper, ready for features in later sprints (AI, voice, live, school) |

Consent wording in Sprint 1 uses the existing descriptions as **placeholders**, clearly marked "Draft – pending legal review", until Lumora supplies the final text. The text is stored per policy version in a `consent_texts` table so legal changes need no deploy.

#### Permissions (Spatie; enforced with policies and tested)

| Ability | parent | learner (13+) | hq_admin | support | content_* |
|---|---|---|---|---|---|
| Create, edit, delete own learners | ✓ | — | — | — | — |
| View own learner profile | ✓ | own only | ✓ | read-only | — |
| Change consents | ✓ (own children) | — | — | — | — |
| Give or revoke teen login | ✓ | — | — | — | — |
| View audit log | — | — | ✓ | own actions only | — |
| Manage integrations | — | — | ✓ | — | — |
| Invite staff, assign roles | — | — | ✓ | — | — |
| Look up a family (support) | — | — | ✓ | ✓ (every lookup audited) | — |

The other roles exist from Sprint 0 but get no abilities in Sprint 1.

#### Data changes (1B)

| Table | Change |
|---|---|
| `consent_texts` (new) | `policy_version`, `purpose`, `locale`, `title`, `body`, `is_draft`, `published_at` |
| `consents` | Add `changed_by_user_id`, `channel` (web/app/support), `source` (sign_up/centre/re_consent). Still append-only. |
| `data_export_requests` (new) | `learner_profile_id`, `requested_by`, `status`, `file_path`, `expires_at` |
| `waitlist_entries` (new, R6) | `role` (school/teacher), `email`, `organisation`, `created_at` |
| `learner_profiles` | No column changes. `user_id` already supports teen login. |

#### API (1B)
- `GET/POST/PATCH/DELETE /api/v1/learners`, `POST /api/v1/learners/{uuid}/restore`
- `POST /api/v1/learners/{uuid}/session`: issues a `learner:{uuid}` token; requires a guardian token
- `POST/DELETE /api/v1/learners/{uuid}/login`: teen login link and revoke
- `GET /api/v1/learners/{uuid}/consents`, `POST /api/v1/learners/{uuid}/consents`, `GET /api/v1/learners/{uuid}/consents/history`
- `POST /api/v1/learners/{uuid}/data-export`
- `POST /api/v1/me/pin`, `POST /api/v1/me/pin/verify`: rate-limited, 5 tries then a 15-min lock
- `GET /api/v1/me/devices`, `DELETE /api/v1/me/devices/{id}`
- `POST /api/v1/waitlist`

#### Audited events (Activitylog, shown in HQ)
- Sign-up, sign-in (success and failure), password reset
- Learner created, edited, deleted or restored
- Consent changed
- Teen login linked or revoked
- PIN changed
- Device revoked
- Data export requested

Each entry records who, what, when, IP and channel. No OTPs, PINs or passwords.

#### 1B acceptance
- A parent completes sign-up with two children in one flow. Each child's world is correct.
- Consents are recorded per child and per purpose; changes appear in history.
- A 13-year-old gets an own login; a 12-year-old cannot (tested).
- Every policy is covered by Pest feature tests.

---

### 4.3 Sub-sprint 1C · HQ console shell and Integrations

#### Access
- `/hq` is on the same domain under the Inertia portal, with staff-only routes.
- **No public sign-up.** An `hq_admin` invites staff by email; the invite link expires in 72 h.
- On first login, staff must set a password and **enrol TOTP 2FA** (QR + manual key + 10 recovery codes). 2FA is required on every login. "Remember this device" lasts 30 days, then asks again.
- **First admin:** created by `php artisan lumora:hq-admin {email}` on the server only; logged.
- Staff sessions time out after 30 min idle. A new device login sends an email alert.

#### Shell
- Charcoal sidebar with the yellow logo, using The Studio tokens for the portal.
- Navigation is filtered by permission: **Dashboard** (placeholder cards: sign-ups today, learners by world, message delivery rate), **Families** (support lookup), **Staff**, **Integrations**, **Audit log**, **Settings** (limits such as max learners per guardian and re-consent grace days).
- `⌘K` command palette for navigation.

#### Integrations page

| Element | Behaviour |
|---|---|
| Category tabs | Payments, SMS, Email, WhatsApp, AI, Speech, Video, Live, Storage |
| Provider card | Logo or name; status (Not set up / Configured / Enabled / Primary); last test result and time; "live test available from Sprint N" note where relevant |
| Configure drawer | Fields from `ProviderCatalog`. Secrets are masked; leaving one blank keeps the stored value. Setup steps and a docs link are shown alongside. |
| Enable / Set primary | One primary per category; you can't set primary without a passing test |
| Test connection | **Live** for WhatsApp, SMS and email in Sprint 1: sends a test message to a number or address the admin enters, then shows the delivery status (WhatsApp/SMS via `message_logs` updates) |
| Audit | Every save, enable, primary change and test is audited. Secret values are never logged. |
| Health | A delivery-rate badge per provider (last 24 h) from `message_logs` |

#### 1C acceptance
- An HQ admin invites a support user. The support user enrols 2FA and sees only the permitted menu.
- The admin configures WhatsApp, an SMS provider and an email provider, runs a live test of each, and sets primaries.
- The audit log shows all of it, filterable by user, event and date.

---

## 5. Team A specification · Sub-sprint 1D · Learner app

### 5.1 Auth screens (Expo; web, Android, iOS)
- **Same flow as 1B, native:** welcome (world preview carousel), role choice, phone/email, segmented OTP, about you, PIN, add children, consent, done.
- **Segmented OTP:** one hidden input drives 6 boxes. It supports paste, SMS autofill (`textContentType="oneTimeCode"` on iOS; the Android SMS Retriever is noted as a later enhancement) and auto-submit.
- **Passwords:** show/hide eye on every field.
- **Layout:** on tablet and web, a split screen; on phone, the brand panel collapses into a header.

### 5.2 Profile picker and parent gate
- After a parent signs in on a device, the app shows a **"Who's learning?"** picker: avatar circles and names, each tinted by its world, plus a "Grown-ups" button.
- Tapping a child issues a `learner:{uuid}` token and opens that child's world.
- **Parent gate:** leaving a child's world, opening Grown-ups, or switching child requires the parent PIN (number pad, 5 tries, then a 15-min lock and an option to sign in again).
- In Little Builders the gate is the lock icon at top right, as in the Design D mock-ups.
- **Teen login:** goes straight to their own world; no picker, no gate.

### 5.3 Theme engine
- Remove the Sprint 0 preview switcher from the learner app. `WorldProvider` takes the world from `worldForBirthDate(learner.date_of_birth, today)`.
- It re-evaluates on app foreground and at midnight, so the birthday switch shows a short Lumi welcome animation ("Welcome to Sunrise Trail!").
- **Each world sets:** tokens (colours, radii, touch target 64/52/44, type scale ×1.25/×1.1/×1), the read-aloud default (Little: always; others: on request) and the navigation pattern.
- **The design-system page (`GET /`) keeps the preview switcher** for families and reviewers ("Families can preview" in Design D).

### 5.4 Three-door navigation per world (from Design D v2.1)

| World | Pattern | Sprint 1 home content |
|---|---|---|
| Little Builders · Sunny Clay | No menus. Garden scene, big Lumi with a speech bubble, large round picture buttons for **Explore, Learn, Build**; lock icon for grown-ups | Greeting by name, spoken. Doors open placeholder screens with Lumi saying what's coming. |
| Rising Builders · Sunrise Trail | Bottom bar: Home, Explore, Learn, Build, Me | Greeting card, the three door cards, a "your learning path starts soon" path illustration. **No points, levels or streak counter.** |
| Future Builders · The Studio | Floating dock (Home, Explore, Learn, Build, Me); on desktop a top nav plus the Lumi command bar ("Ask Lumi anything…", disabled until Sprint 6 with a "coming soon" hint) | Greeting, three door widgets, empty rings placeholder labelled "Your daily plan starts after onboarding". **No streak or point chips.** |

**Me** shows the profile, the world name, and the signed-in device's switch-learner / sign-out (behind the parent gate for child sessions).

### 5.5 Lumi component v1 (`<Lumi />`)

| Prop or feature | Spec |
|---|---|
| `mood` | `idle`, `talking`, `happy`, `thinking`, `celebrating`, `resting` (for breaks). Reanimated animations; respects reduced motion. |
| `size` | Per world: Little large on every screen; Rising medium study buddy; Studio small in the command bar |
| Speech bubble | Text plus a speaker button. Little: auto-speaks and highlights the words as spoken. Rising/Studio: speaks on tap. |
| Read-aloud | Sprint 1 uses device text-to-speech (`expo-speech`; Web Speech API on web), with locale `en-ZA`, or `zu-ZA` where the device has the voice and English otherwise. A `ReadAloud` interface means the Azure/Google speech providers (live test in Sprint 2) plug in later without UI changes. |
| Accessibility | Screen-reader label mirrors the bubble text; touch target per world; contrast through tokens |

### 5.6 Low-data mode (addition R3)
- **Turns on automatically** when NetInfo reports a slow cellular connection (2G/3G or an expensive connection flag), and can be toggled manually in Me.
- **Effects:** no autoplay animations (Lumi shows a static mood), smaller images (`expo-image` with low-res sources), no prefetching.
- **Indicator:** a small "Low-data mode" chip.

### 5.7 Languages
- All UI strings go through i18n from day one (`i18next` in the app, Laravel lang files in the portals).
- English is complete. isiZulu keys are scaffolded and marked for translation (full isiZulu at launch per plan).

### 1D acceptance
- On web, Android and iOS: a parent signs up, adds a 6-year-old and a 15-year-old, and picks each from "Who's learning?".
- The 6-year-old sees Sunny Clay with spoken Lumi; the 15-year-old sees The Studio.
- Leaving a child's world needs the PIN.
- A test learner whose birthday is "today" moves world.
- Vitest covers the world selection, the OTP input and the parent gate logic.

---

## 6. Recommended additions (for approval)

| # | Addition | Why | Size |
|---|---|---|---|
| R1 | Siblings in one flow, each child previewing their world | Most SA families have more than one school-age child; leaders make you repeat the flow | S |
| R2 | Own login for learners 13+, linked to the parent; under-13s use the parent's device behind the parent gate | Teens want their own device; younger children are protected | M |
| R3 | Automatic low-data mode | Data cost is a top barrier in SA | S |
| R4 | WhatsApp OTP with automatic SMS fallback after 30 s, plus a manual "send by SMS" | WhatsApp templates and delivery can fail; no family should get stuck | Included in 1A |
| R5 | **Teen-start:** a 13+ learner can start sign-up and enter a parent's number; the parent gets a WhatsApp invite to finish, consent and approve | Teens often discover apps first (Duolingo-style), but POPIA consent stays with the parent | M |
| R6 | Role cards for School and Teacher with a "coming soon" waitlist | Meets the visual-role-choice standard now and captures early demand for Sprints 10 and 16 | S |
| R7 | "Download my child's data" in the Consent Centre | POPIA access right; a trust signal no SA leader shows clearly | S |
| R8 | Mandatory TOTP 2FA and invite-only access for all HQ staff | HQ can see children's data; phone OTP is exposed to SIM-swap | Included in 1C |

---

## 7. Out of scope (later sprints)
- Subscriptions, payments and the avatar builder (Sprint 2). Sprint 1 shows the Sprint 0 base avatar.
- Grade placement, goals and the personal plan (Sprint 3).
- School accounts and linking (Sprint 10); teacher accounts (Sprint 16); mentors (Sprint 20).
- Social sign-in (Google/Apple): not planned. If it is added later, iOS requires "Sign in with Apple" alongside it.
- A second guardian on the same child: recommended for Sprint 6 (parent dashboard).

---

## 8. Test plan
- **Pest feature tests (PostgreSQL):**
  - OTP issue, verify, lockout, cooldown and fallback; no enumeration
  - Registration and login by each method
  - Learner CRUD and age bounds; teen login 13+ only
  - Consent append-only behaviour and history; re-consent
  - Every policy in the permissions table
  - HQ invite and 2FA enforcement
  - Integration save, test, primary and audit
  - Webhook signature verification
  - Secrets and OTPs never serialised or logged
- **Unit tests:** `MessageRouter` provider selection and fallback, each SMS/email/WhatsApp sender with an HTTP fake, and the ProviderCatalog sprint values.
- **Vitest:** world from date of birth including the birthday edge, OTP input paste and auto-advance, parent gate lock timing, low-data mode detection logic.
- **Manual on real devices:** a low-end Android (2 GB RAM), an iPhone, Chrome desktop, and a throttled 3G profile.
- **Coverage:** the existing rules stay — Larastan level 6, Pint, TypeScript strict.

---

## 9. Decisions needed from Srini

| # | Decision | Recommendation |
|---|---|---|
| D1 | Design D v2.1 mock-ups show a streak counter ("12 days, streak safe"), "+120" and "Garden level 4", which conflict with v1.1 rules | Replace them with the consistency calendar ("5 of 7 days") and real badges whenever those screens are built. Don't build the conflicting elements. |
| D2 | Approve additions R1–R8 | Approve all; R5 and R7 can move to Sprint 2 if you want a lighter sprint |
| D3 | Non-SA phone numbers | Allow them for WhatsApp OTP (diaspora parents); SMS fallback for +27 only |
| D4 | OTP validity and limits | 10 min validity, 5 attempts, 30/60/120 s resend, 5 per hour per number |
| D5 | Max learners per guardian | 8, editable in HQ settings |

## 10. Needed from Lumora (and MCS)

| Owner | Item | Needed by |
|---|---|---|
| Lumora | Draft consent wording per purpose (POPIA, minors) for legal review | Mid-sprint (placeholders until then) |
| Lumora | WhatsApp Business account, verified number and an approved **authentication** OTP template | Sprint 1 demo (SMS covers the gap) |
| Lumora | At least one SMS provider account (Clickatell, BulkSMS or SMSPortal) and one email provider with a verified sending domain | Sprint 1 demo |
| MCS / Srini | Staging VPS secrets in GitHub and two staging domains | Now (deploys are skipped until then) |
| MCS / Srini | Repository write access for this build session | Before building |

## 11. Risks

| Risk | Mitigation |
|---|---|
| WhatsApp template approval takes longer than the sprint | SMS fallback makes OTP work regardless; the demo can use SMS |
| Sprint size (four PRs across both teams) | 1A and 1D run in parallel; R5/R7 can move to Sprint 2 (D2) |
| Device TTS has no isiZulu voice on many phones | Fall back to English with a note; server-side speech provider (Azure has zu-ZA) arrives with the Sprint 2 speech tester |
| SMS cost abuse (OTP pumping) | Per-number and per-IP limits, SA-only SMS, delivery-rate alerts on the HQ dashboard |

---

## 12. Delivered (16 Dec 2026)

Branch `sprint-01-accounts-shell`, three commits (1A; 1B + 1C; 1D + docs). Local checks: Pint and Larastan level 6 clean; Pest 141 tests / 835 assertions on PostgreSQL; Vitest 43 tests (tokens 10, core 26, learner 7); TypeScript strict clean; Vite build and Expo web export pass. Portal, HQ and app screens were checked in a headless browser at desktop and phone sizes.

### Spec items

| Item | Status | Where |
|---|---|---|
| WhatsApp OTP, SMS fallback (30 s and on refusal), email codes | Done | `Domain/Identity/OtpService`, `Jobs/OtpSmsFallback` |
| Email/phone + password, breached-password check, lockout | Done | `Domain/Identity/PasswordAuthenticator` |
| Messaging senders + live testers (WhatsApp, 4 SMS, 4 email) | Done | `Domain/Messaging/*` |
| WhatsApp delivery webhook with signature check | Done | `WhatsAppWebhookController` |
| ProviderCatalog sprint values (payments 2, AI 5, video 8, live 17) | Done, tested | `ProviderCatalog`, `MessagingProvidersTest` |
| Parent stepped sign-up (web and app) with visual role choice | Done | `pages/auth/SignUp.tsx`, `apps/learner/src/app/sign-up.tsx` |
| Learner profiles, siblings in one flow, age 1–18, duplicate warning, limit | Done | `Domain/Learners/LearnerService` |
| Consent & Privacy Centre: per purpose, history, re-consent, close/restore | Done | `ConsentController`, `pages/parent/Child.tsx` |
| Roles and permissions (policies, token abilities, HQ gates) | Done, tested | `LearnerProfilePolicy`, `AppServiceProvider` |
| HQ console shell with role-based navigation and audit log | Done | `Web/Hq/*`, `pages/hq/*` |
| HQ → Integrations page (configure, enable, primary, test, send test message) | Done | `HqIntegrationsController`, `pages/hq/Integrations.tsx` |
| Three-door app shell and navigation per world | Done | `apps/learner/src/components/world-nav.tsx` |
| Theme engine from real date of birth (birthday switch, welcome) | Done | `apps/learner/src/theme/world.tsx` |
| Lumi: speech bubble, read-aloud, moods | Done | `apps/learner/src/components/lumi.tsx` |

### Agreed additions

| # | Status | Notes |
|---|---|---|
| R1 Siblings in one flow | Done | Web and app |
| R2 Own login 13+ | Done | Removed automatically if the date of birth is corrected to under 13 |
| R3 Low-data mode | Done | Automatic + manual; turns off Lumi animation |
| R4 SMS fallback | Done | After 30 s, on WhatsApp refusal, or by choice |
| R5 Teen-start invitation | Done | Link by SMS or email; pre-fills the child at sign-up |
| R6 School/Teacher waitlist | Done | |
| R7 Download my child's data | Partly | JSON export done; the readable PDF version moves to Sprint 2 |
| R8 HQ 2FA + invitation only | Done | RFC 6238 TOTP, recovery codes, trusted browser 30 days, new-device email alert |

### Not done, or needs real accounts

- **Live provider checks with real accounts.** Senders follow each provider's published API and are tested against fakes. Clickatell, SMSPortal and the WhatsApp authentication template (body + copy-code button) must be confirmed against real sandbox accounts once Lumora opens them.
- **Readable PDF data export** (R7): moved to Sprint 2.
- **Forgot-PIN in the app UI**: the API supports resetting the PIN with a fresh sign-in code; the app screen for it comes in Sprint 2. Today a parent signs in again on the portal.
- **Native builds**: the app was verified as a web export and by type checks; Android/iOS builds need `EXPO_TOKEN` (mobile-build workflow).
- **Android SMS Retriever**: later enhancement, as planned.
- **Second guardian per child**: Sprint 6, as planned.

### New configuration

- `LUMORA_LEARNER_APP_URL` (portal's "Open Lumora" link), `LUMORA_CORS_ORIGINS` (learner web app origins), `LUMORA_CHECK_BREACHED_PASSWORDS` (off only in tests).
- First HQ admin on a server: `php artisan lumora:hq-admin you@lumora.co.za`.
- Scheduler (`schedule:work`) prunes codes, message logs and stale tokens and purges closed profiles after 30 days.
