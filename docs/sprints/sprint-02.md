# Sprint 2 · Avatars and subscriptions

Phase 1 (Launch) · Weeks 5–6 · Teams A and B · **Status: delivered 19 Dec 2026 (2A PR #3, 2B PR #4, 2C PR #5, 2D); D3 VAT pending (HQ setting)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Avatar builder v1 (skin tones, South African hairstyles, clothing, accessories) · Avatar evolution across the three worlds, keeping the learner's choices · Avatar on home, profile and portfolio |
| B · Platform | Individual subscriptions (Standard, Premium, Platinum) with entitlements enforced on server and app · Payment gateway integration (website checkout, recurring billing, receipts, refunds) · Plans and prices editable in HQ |

**Demo:** A learner builds an avatar; a parent subscribes on the website and the app unlocks the right features.

**Needed from Lumora:** avatar item list sign-off; plan feature matrix sign-off; payment gateway account(s) opened.

### Decisions taken since Sprint 1 that shape this sprint (16 Dec 2026)

- **Two codebases, every feature built in both.** The whole website, for every role including learners, is the web codebase (Laravel + Inertia React). Expo builds only the Android and iOS apps. Every screen ships in both in the same sprint, with the same design.
- **Release order.** The website goes live first and the apps a few days later.
- **Same features on web and app** for every role except HQ, which stays web only.

### Carried over from Sprint 1

| Item | Why |
|---|---|
| **Learner web** in the web codebase | Sprint 1 served the learner website from Expo's web build. Under the two-codebase rule it moves to Inertia: welcome, "Who's learning?", parent PIN gate, home per world, doors, Me, Lumi with read-aloud, low-data mode. |
| **Parent features in the app** | Sprint 1 linked the app to the web portal for these. They now get native app screens: Consent & Privacy Centre, own login 13+, data download, devices, profile edit, close/restore, forgot PIN. |
| **Retire Expo web** | Remove the `learner-web` image and staging service, the CI Expo export job and the learner-app CORS setting. The app uses bearer tokens directly, so CORS is not needed. |
| **R7 remainder** | A readable PDF of the data export, alongside the JSON. |
| **Live testers due in Sprint 2** | Payments (all five), speech (Azure, Google), storage (S3, S3-compatible). |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Duolingo (US) | Simple Free / Super tiers; clear "what you get" page; family plan | Streak and gem pressure; avatar is a small extra | Plans sold on learning value; no points or gems; avatar central and earned |
| Prodigy (US) | Avatars children love; parent pays for membership | Avatar items sold through membership; heavy game focus | Avatar items earned through real milestones, never bought (v1.1 rule) |
| ABCmouse (US) | Avatar and rewards for young children | Rewards tied to tickets and repetition | Items tied to mastery and projects |
| IXL / Khan Academy (US) | IXL: per-subject pricing; Khan: free core | IXL gets costly per subject; neither prices for South Africa | Per-learner ZAR pricing with a useful free Standard plan |
| Seneca / CENTURY (UK) | Free core + Premium; clean upgrade flow | Secondary-focused; avatars absent | One plan covers every grade and world, with an evolving avatar |
| Siyavula / Paper Video (SA) | Local pricing, CAPS content | Card-only or grade-bound bundles; plain checkout; few local payment methods | PayFast/Paystack checkout with card, Instant EFT and more; self-service receipts, refunds and plan changes |

**Takeaways built in:**
- A free plan that is genuinely useful.
- One clear comparison table.
- Local payment methods.
- Cancel at any time with access to the end of the period.
- Avatars that are inclusive and earned.

---

## 3. Decisions needed before building

### D1 · Subscriptions inside the iOS and Android apps

Facts from the store rules, as of December 2026:
- **Apple:** to unlock subscriptions or premium content inside an iOS app, the app must use in-app purchase. Content bought on the website may be used in the app only if it is also sold as an in-app purchase there (Guidelines 3.1.1 and 3.1.3(b)). The 2025 permission for external purchase links applies only to the US storefront.
- **Google:** in South Africa, non-game apps may offer an alternative billing system alongside or instead of Google Play billing, with a reduced Google fee.

| Option | What it means | Trade-off |
|---|---|---|
| **A (recommended)** | Website checkout (PayFast/Paystack) is the main route. The iOS app sells the same plans with Apple in-app purchase. The Android app offers user-choice billing: PayFast or Google Play. One server-side entitlement service accepts all three sources. | Store fees apply only on in-app purchases; most families pay on the web. More work: store receipt validation and server notifications. |
| B | Website only. The apps show no prices, no upgrade buttons and no mention of paid plans. | Least work, but high risk of iOS rejection: Apple rejects apps that unlock premium content bought elsewhere unless it is also sold in-app. |
| C | Store billing only in the apps, website checkout for web users. | Simple app code; a parent who pays in the app pays the store's fee on every renewal. |

**Recommendation: A.**
- **Sprint 2:** website checkout plus the store-ready entitlement model (sources: `web`, `apple`, `google`).
- **Sprint 3:** Apple in-app purchase and Google user-choice billing screens, with server notifications. That gives Sprint 3 more work, but the website launches first anyway.

### D2 · Which gateways in Sprint 2

**Recommendation:** build recurring billing on **PayFast** (primary) and **Paystack** (second). Both support tokenised recurring card billing and plans.

Yoco, Ozow and Peach get live connection tests now and once-off checkout later. Ozow (Instant EFT) cannot do recurring billing, so an EFT payer gets a monthly "pay now" link instead.

### D3 · VAT

Is Lumora VAT-registered? This decides whether receipts are tax invoices: VAT number, VAT shown at 15%, prices VAT-inclusive.

**Recommendation:** prices shown VAT-inclusive, with receipt layout switched by an HQ setting.

### D4 · Plan feature matrix (proposed, editable in HQ, needs Lumora sign-off)

| Entitlement key | Standard (free) | Premium (R47.99/month) | Platinum (R96.99/month) |
|---|---|---|---|
| `lessons.weekly_limit` | 5 lessons a week | Unlimited | Unlimited |
| `tests.full` | Topic checks only | All tests | All tests |
| `lum_ai.daily_messages` | 0 (Sprint 5) | 30 | 100 |
| `skills.count` | 1 Workbench skill | All launch skills | All skills |
| `portfolio` | View | Full | Full |
| `career_tools.full` (Phase 2) | — | Basic | Full |
| `teacher_credit.monthly` (Phase 2) | — | — | 1 credit |

Onboarding, avatar, Strength Map and consent are always free.

### D5 · Plan changes

**Recommendation:**
- **Upgrade:** immediate, with the remaining days credited (pro-rated).
- **Downgrade:** at the next renewal.
- **Cancel:** at the end of the period; access continues until then.
- **Refunds:**
  - Within 7 days of the first payment, a full refund by self-service.
  - Otherwise by HQ (support), recorded and audited.
- **Failed renewal:** 7 days of grace with WhatsApp/email reminders, then the learner falls back to Standard. Progress and avatar are never lost.

---

## 4. Sub-sprints and PRs

| Sub-sprint | Team | Theme |
|---|---|---|
| **2A** | B | Structure: shared `packages/i18n` and `packages/api-client`; retire Expo web; plans, entitlements and subscriptions model; HQ → Plans |
| **2B** | B | Billing: PayFast and Paystack checkout, recurring billing, webhooks, receipts (PDF), refunds, dunning; live testers for payments, speech and storage |
| **2C** | A | Avatars: shared `packages/avatar` (parts, colours, world variants); builder and rendering on web and app; items earned, never bought |
| **2D** | A | Parity: learner web screens in Inertia; parent features in the app; data export PDF; forgot-PIN screens |

---

## 5. Team B specification

### 5.1 Plans and entitlements (2A)

| Table | Columns |
|---|---|
| `plans` | `key` (standard/premium/platinum), `name`, `description`, `price_cents` (ZAR, VAT-inclusive), `interval` (month), `is_free`, `active`, `sort`, store product IDs (`apple_product_id`, `google_product_id`) for D1 |
| `plan_entitlements` | `plan_id`, `key`, `value` (JSON: bool or number). Matrix in D4. |
| `subscriptions` | `learner_profile_id`, `payer_user_id`, `plan_id`, `source` (web/apple/google/hq_grant), `gateway`, `gateway_reference`, `status` (trialing, active, past_due, cancelled, expired), `current_period_start/end`, `cancel_at_period_end`, `grace_until` |
| `payments` | `subscription_id`, `amount_cents`, `vat_cents`, `status`, `gateway`, `gateway_payment_id`, `paid_at`, `receipt_number` (sequential, per HQ format), `refunded_cents` |
| `billing_events` | Raw, verified webhook payloads with signatures checked and an idempotency key. Kept 2 years. |

- **`EntitlementService::for(LearnerProfile)`** returns the effective plan and its limits. It is cached and invalidated on every billing change.
- **Middleware `entitled:{key}`** enforces it on the server. `/auth/me` and the learner endpoints return entitlements, so the web and app hide or lock features the same way.
- **HQ → Plans** (admin only):
  - Edit names, descriptions, prices and the entitlement matrix.
  - Price changes apply to new subscriptions immediately and to existing ones at their next renewal, after an email/WhatsApp notice at least 30 days ahead (configurable).
  - Every change is audited.
- **HQ grant:** support can give a learner Premium for a set period (for pilots and goodwill). It is audited, with a reason required.

### 5.2 Checkout and billing (2B)

- **Flow (website):**
  1. Parent → child → "Choose a plan", showing the comparison table with the current plan marked.
  2. Hosted checkout: PayFast or Paystack.
  3. Return page shows "Processing…" until the webhook confirms.
  4. Receipt by email and WhatsApp.
- **App (Sprint 2):** shows the plan, what is included and "Manage on the website". In-app purchase arrives in Sprint 3 if D1 is A.
- **PayFast:**
  - Recurring billing with tokenisation.
  - ITN webhook validated by signature (passphrase), source IP range, amount match and server-side confirmation.
  - Cancel, pause and update-card through the subscription API.
- **Paystack:**
  - A plan per Lumora plan; subscriptions on card authorisation.
  - Webhook validated by HMAC-SHA512 signature.
  - Card replacement link.
- **Receipts:** PDF generated server-side (DomPDF, added with a dependency note), numbered, with the VAT layout per D3. A "Billing" page lists every receipt for download.
- **Refunds:** through the gateway refund API, partial or full, reason recorded. The entitlement adjusts and the parent is notified.
- **Dunning:** reminders on days 1, 3 and 6 of grace, then fall back to Standard (scheduled job).
- **Safety:**
  - Payments only by a parent.
  - No purchase screens in child sessions.
  - Prices never shown inside a child's world (also an Apple Kids Category requirement: purchases only behind a parental gate).

### 5.2a What 2B delivered (19 Dec 2026)

| Spec item | Delivered |
|---|---|
| Choose a plan on the website | Parent portal → child → **Plan** tab: comparison table, current plan marked, PayFast first, Paystack second. |
| Hosted checkout and "Processing…" | PayFast signed form (subscription_type 1, monthly) or Paystack `transaction/initialize` with a Paystack plan. The return page polls for up to about 40 seconds, then explains the wait. |
| PayFast ITN checks | Signature with passphrase, source host (PayFast's four ITN hosts, by DNS), amount, and server confirmation at `/eng/query/validate`. Applied once per event. |
| Paystack webhooks | HMAC-SHA512 over the raw body with the secret key. `charge.success`, `subscription.create`, `invoice.payment_failed`, `subscription.disable`. |
| Cancel, change, update card | Cancel stops renewals at the gateway, with access to the end of the paid month. A smaller plan applies from the next renewal (PayFast amount update; new Paystack subscription on the saved card). Upgrades start at once and refund the unused days of the old plan. "Update card" opens PayFast's or Paystack's own card page. |
| Receipts | Numbered `LUM-YYYY-NNNNNN` PDF receipts, downloadable by the parent and HQ. With a VAT number in HQ → Settings they become tax invoices showing the 15% VAT included (D3 stays switchable). Business name, address and support email come from HQ → Settings. |
| Refunds | Parent: the first payment, within the refund window (default 7 days), in full; the plan ends at once. HQ admins: any amount with a reason. Both audited and through the gateway refund API. |
| Dunning | Daily job: missed renewals become past due, reminders on days 1, 3 and 6 of grace, then back to Standard. Unfinished checkouts expire after a day. Price changes are announced once and moved to the gateway after the notice period. |
| App (D1) | Grown-ups shows each child's plan and what it includes. No prices, no purchase buttons and no link out, as the store rules require. Buying, changing and refunding are refused for app tokens. |
| Safety | Only the parent (guardian ability or web session) can see or change billing. Child tokens are refused. The billing event log drops names, emails and card details. |
| Live testers | PayFast (ping), Paystack (balance), Yoco (webhooks list), Ozow (transaction lookup), Peach (transaction query), Azure Speech (voices, zu-ZA count), Google Speech (service-account token, voices), S3 and S3-compatible (write, read back, delete). |

Changes from the spec, and why:

- **PDF:** DomPDF could not be installed from this build environment, so receipts use a small built-in PDF writer (`App\Support\SimplePdf`, Helvetica, no dependencies). It will also produce the data-export PDF in 2D.
- **Receipt by WhatsApp:** not sent. WhatsApp business messages need an approved template, so receipts go by email, or SMS when there is no email. Added to the Sprint 3 list.
- **PayFast "pause":** not offered. Parents cancel instead; pausing can be added if Lumora wants it.

### 5.3 Live testers (2B)

| Provider(s) | Test |
|---|---|
| PayFast, Paystack, Yoco, Ozow, Peach | Authenticated read-only call (for example account or plan list) |
| Azure Speech, Google Speech | List voices, and report whether zu-ZA is available |
| S3, S3-compatible | Write, read and delete a 1-byte test object in the bucket |

---

## 6. Team A specification

### 6.1 Avatars (2C)

**Shared `packages/avatar`.** One definition used by both codebases, so an avatar looks identical on web and app:
- Parts as SVG path data per world variant (child, pre-teen, teen proportions).
- Palettes: 10 skin tones from light to deep, hair colours, clothing colours.
- Slots: skin, face shape, hair style, hair colour, eyes, top, bottom, shoes, glasses, headwear, accessory, held item.
- The web renders the paths with SVG; the app renders them with react-native-svg.

**Starter catalogue (for Lumora sign-off):**
- At least 16 hairstyles: braids, cornrows, Bantu knots, locs, afro, puffs, fade, twists, headwrap/doek, beanie, hijab, plaits, short crop, ponytail, buzz, curly top.
- Everyday clothing that reflects local life, including school-uniform styles with neutral colours (no real school names).
- Accessories: glasses, cap, backpack, headphones.

**Earned items:**
- `avatar_items` records each item's slot, the world it unlocks from, its unlock rule and its art reference. Unlock rules: starter, a milestone (for example topic mastered from Sprint 4, challenge completed from Sprint 10) or HQ grant.
- `learner_avatar_items` records what each learner has earned.
- **No item is ever purchasable.** Tests make sure no billing path touches avatar items.

**Evolution:**
- Choices are stored once, as slot → item and colour.
- Each world draws its own variant of the same choice. Braids stay braids, and the same skin tone and colours carry over.
- On the 8th and 14th birthday, Lumi's welcome shows "Your avatar grew up too" with a before and after.

**Builder:**

| World | How it works |
|---|---|
| Little Builders | Big picture choices: skin, hair, favourite colour, hat or backpack. Read aloud. Done in under 2 minutes. |
| Rising Builders | Tabs per slot, poses. |
| Future Builders | Full style options, plus career items shown locked with "earn this by…". |

Both builders have random, undo and save. Low-data mode skips the animations.

**Where the avatar appears:** home, Me/profile, "Who's learning?" (replacing the initial), parent portal child cards, and a portfolio placeholder.

**Safety:** no free-text names on avatars. Other learners see avatars only in school-approved class views (Sprint 10).

### 6.1a What 2C delivered (19 Dec 2026)

| Spec item | Delivered |
|---|---|
| Shared `packages/avatar` | Catalogue and palettes in one JSON file, choice rules (`problems`, `normalise`, `randomChoice`) and drawing (`draw` → SVG path shapes in a 200 × 260 box). The website draws them with `<svg>`, the app with react-native-svg. |
| Parts per world | Every part is computed from the world's proportions: big head and short body for Little Builders, teen proportions for The Studio. |
| Palettes | 10 skin tones (light to deep), 9 hair colours, 10 clothing colours. |
| Starter catalogue (for Lumora sign-off) | 59 items: 16 hairstyles (braids, cornrows, Bantu knots, locs, afro, puffs, fade, twists, doek, beanie, hijab, plaits, short crop, ponytail, buzz cut, curly top); 3 face shapes and 4 eye styles; tops including a school shirt and tie, school jersey and pinafore in neutral colours with no school names; glasses, cap, bucket hat, backpack, headphones, scarf; book, ball, tablet. |
| Earned items | `avatar_items` (slot, minimum world, unlock rule, milestone, hint) and `learner_avatar_items`. Milestone items (first topic mastered, challenges, careers) and an HQ award (Learning crown). `AvatarService::awardMilestone()` is ready for Sprints 4, 10 and 14. HQ → Families can award items, with a reason. |
| Never bought | No price column. Tests check that no billing code touches avatar items and that no plan feature mentions avatars. |
| Evolution | One stored choice; each world draws its own version of it. After the 8th or 14th birthday the app home shows "Your avatar grew up too" with before and after, once. |
| Builders | Little Builders: four big picture steps (skin, hair, favourite colour, hat or backpack), read aloud. Rising Builders: tabs for skin and face, hair, clothes, extras. Future Builders: the same, with career items. Locked items show how to earn them. Surprise me, undo and save everywhere. |
| Where it appears | App: home (tap to change), Me, Who's learning. Website: parent portal child cards and child page. The builder is on the child page under the Avatar tab (parent and child together) until the learner website arrives in 2D. |
| Safety | No free-text names on avatars. Only the parent, the child's own session or a teen's own login can change it; HQ cannot. |

Not yet done:

- **Poses (Rising Builders):** moved to 2D.
- **Portfolio placeholder:** arrives with the learner website in 2D.

### 6.2 Parity work (2D)

- **Learner web (Inertia):**
  - Welcome, "Who's learning?" with the parent gate, home per world, doors, Me, Lumi with read-aloud (Web Speech API), and low-data mode (Network Information API / Save-Data).
  - Desktop layouts from Design D: Rising side rail with path and panels; Studio top navigation, command bar and widget grid.
  - A child session on the web uses a short-lived signed cookie limited to that one learner. Leaving needs the PIN.
- **Parent features in the app:** Consent & Privacy Centre with history, own login 13+, data download (opens the PDF/JSON), devices, profile edit, close and restore, forgot PIN via a sign-in code, and Billing (view plan and receipts).
- **Data export PDF:** a readable summary of the profile, consent history and activity, alongside the JSON.

---

### 6.2a What 2D delivered (19 Dec 2026)

| Spec item | Delivered |
|---|---|
| Learner web screens in Inertia | `/learn`: "Who's learning?", then the child's world (home, Explore, Learn, Build, Me, avatar, portfolio) with the world's colours, type scale and navigation (picture buttons, bottom bar, floating dock). Lumi read-aloud with the Web Speech API (automatic for Little Builders). Low-data mode (automatic, on, off). "Your avatar grew up too" on the web home. |
| Child mode and the parent gate | Opening a child on a parent's browser locks the parent portal and family settings (`User::canUseAbility` treats the session like the child's token) until the parent PIN is entered. Teens with their own login now sign in on the website straight to their own world. |
| Parent features in the app | Grown-ups lists each child: Consent & privacy with history, data download (PDF through a 10-minute signed link), profile, own login (13+) with code confirmation, close profile (type the name to confirm) and restore within 30 days; Account & security with PIN set/change and signed-in devices. |
| Forgot PIN | Web portal, the child's world on the web, and the app's PIN gate: a sign-in code to the parent's own phone or email, then a new PIN (`POST /api/v1/me/pin/forgot`). |
| Data export PDF | A readable PDF next to the JSON (profile, consents, history, avatar items, plans and payments, activity). |
| Poses (moved from 2C) | Standing, waving, cheering in the shared avatar package, chosen in the Rising and Studio builders on web and app, validated on the server. |
| Portfolio placeholder (moved from 2C) | `/learn/portfolio` on the website. |
| "Open Lumora" | The portal now opens the learner website (`/learn`); the old Expo-web URL setting is removed. |

## 7. Acceptance and demo

1. A 6-year-old builds an avatar on the tablet app. The same avatar shows on the parent's website and in the web learner home. On a test birthday it grows into the Rising variant, keeping its choices.
2. A parent subscribes Thabo to Premium on the website with the PayFast sandbox:
   - The receipt PDF is emailed.
   - The app unlocks Premium features within seconds of the webhook.
   - The parent cancels; Thabo keeps Premium until the period ends.
   - A refund within 7 days works and is audited.
3. HQ changes the Premium price. The change applies to new subscriptions, and existing subscribers are scheduled for notice.
4. Every screen in this sprint exists in both the web and the app codebase, and the sprint check lists them side by side.

## 8. Needed from Lumora

| Item | Needed by |
|---|---|
| D1–D5 decisions (store billing, gateways, VAT status, feature matrix, change/refund rules) | Before building |
| Avatar item list sign-off (starter catalogue above) | Mid-sprint |
| PayFast and Paystack merchant accounts (sandbox now, live before launch) | Start of sprint |
| Apple Developer and Google Play accounts (for D1 in Sprint 3) | Sprint 3 |

## 9. Risks

| Risk | Mitigation |
|---|---|
| Two codebases drift | Shared tokens, rules, i18n strings, API client and avatar definitions; the sprint check compares screens side by side |
| iOS review rejects web-paid unlocks | D1 option A; no prices in the app until in-app purchase ships |
| Webhook spoofing or replay | Signature, source and amount checks; idempotent event store; server-side confirmation |
| Sprint size (parity work + avatars + billing) | Four PRs; the parity work in 2D can run in parallel with billing |
