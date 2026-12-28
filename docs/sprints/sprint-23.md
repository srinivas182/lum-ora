# Sprint 23 · Venture builder and family plans

Phase 3 (Connect) · Weeks 47–48 · Teams A and B · **Status: delivered 28 Dec 2026 (23A PR #73, 23B PR #PRNUM).**

---

## 1. Requirement (locked Delivery Plan and Specification v1.1)

| Team | Scope |
|---|---|
| A · Learner experience | Venture builder engine and the Entrepreneurship skill (Spec v1.1: *Venture builder: idea → customer → price → pitch, with AI feedback*, Phase 3) |
| B · Platform | Family plans: multi-learner billing, migration from individual plans (Spec v1.1: *family plans for up to 3 children*) |

**Demo:** a family moves two learners onto one plan without losing progress.

**Needed from Lumora:** family plan prices.

### Decisions

| # | Decision |
|---|---|
| S23-1 | **Venture builder is a sixth Workbench engine (`venture`).** Like the other engines, the check is deterministic and runs the same in the browser, the app and on the server: one TypeScript module in `packages/core` and a PHP port, checked against shared fixtures. A challenge only counts when the server agrees. |
| S23-2 | **Four steps:** **Idea** (a name, the problem, the solution) → **Customer** (who they are, where to find them, and short notes from people the learner spoke to) → **Price** (cost to make one, selling price, monthly fixed costs, how many they expect to sell a month) → **Pitch** (a short written pitch). A challenge can turn on only the steps it needs, so 8-year-olds start with Idea and Customer. |
| S23-3 | **Checks a challenge can use:** `idea` (all parts written), `customer` (who, plus *n* conversations), `price` (selling price above cost, optional minimum margin %, break-even within expected sales), `pitch` (word range). The **numbers panel** updates live: profit per item, margin %, break-even (items a month), and monthly profit or loss, all in rand. |
| S23-4 | **AI feedback, from Lum.** On each step the learner can ask Lum for feedback. Lum gives 2–3 kind, specific suggestions: a question to think about and one thing to try. **Lum never decides the pass** and never writes the plan for the learner. This uses the AI provider set in HQ → Integrations (`venture_feedback` route, within the AI budget). It counts towards the learner's Lum messages for the day under their plan (Standard has none, so they see an upgrade note but can still build and pass). If no AI provider is set up, the button is hidden. |
| S23-5 | **Safety.** Every text field goes through `TextScreen` on save. Phone numbers, email addresses, links and blocked words are refused, so a pitch can't carry contact details. Notes from customer conversations say what the person said, with no names (first names or "my aunt" are fine). The plan can't take orders or money: it is practice only. |
| S23-6 | **The Entrepreneurship skill** (ages 8–18) has 3 levels of 3 challenges, in English and isiZulu: *Spot a problem*, *Who is it for?*, *Talk to customers*; *Cost it out*, *Set a price*, *Break even*; *Tuck-shop plan*, *Pitch in 60 seconds*, *My venture*. It is seeded by a migration (as Coding was). HQ can edit it in Skill Builder, which gains the `venture` engine. A passed challenge earns the badge and portfolio item and updates the Strength Map (areas: leading, thinking, people), like every skill. |
| S23-7 | **Family plans: one plan, up to 3 children.** For each paid tier (Premium, Platinum), HQ sets a family price for 2 children and for 3 children in HQ → Plans. A blank price means no family plan for that tier. Until Lumora gives prices, none are offered. One parent pays one monthly (or prepaid) amount, and each child on the plan gets that tier's features. Children must be the paying parent's own. |
| S23-8 | **Moving from individual plans without losing progress.** Progress, mastery, badges, portfolio and wallet belong to the child, not the plan, so nothing moves. The child keeps their current plan until the family payment succeeds, so there is no gap. Then each child's individual website plan ends and the unused days are refunded to the card it was paid with (the existing upgrade credit). A child on an App Store or Google Play plan must cancel it there first. Lumora says so and does not take two payments. HQ grants stay, and the best plan wins as now. |
| S23-9 | **Managing the plan.** On the website, a family plan can be bought, cancelled (it ends at the end of the period, and the children go back to Standard with all progress kept), or swapped: the parent can take a child off and put another of their children on, within the seats paid for. A child taken off returns to Standard straight away. The **app** (Grown-ups, behind the PIN) shows the family plan, who is on it, the renewal date and the same swap. Buying, cancelling or changing the number of children is done on the website, because store family subscriptions need the App Store and Google Play accounts (Sprint 12). |
| S23-10 | **Prices and renewals.** A family plan renews at the price it was bought at. An HQ change to family prices applies to new family plans. Receipts say "Lumora Premium family plan (2 children)" and list the children. Webhooks use the same amount check: a payment below the price never activates a plan. |

---

## 2. Market-leader review (USA, UK, South Africa)

### Venture builder

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Junior Achievement / JA Company Program (US, SA) | Real student companies, mentors | In schools only, term-bound, needs a teacher and volunteers | Any learner, any time, from age 8, with the steps built in |
| Young Enterprise (UK) | Trusted Company Programme, competitions | Team and teacher led; little for younger children | Stepped levels from 8 to 18, inside the learner's Strength Map and portfolio |
| Lemonade Day (US) | Fun, concrete first business for children | One-day event; no maths checking | A live numbers panel (margin, break-even) checked the same way on web, app and server |
| Allan Gray Entrepreneurship Challenge (SA) | Big SA reach, prizes | High-school only, seasonal | All year, ages 8–18; ready to feed a Lumora competition (Sprint 19) |

### Family plans

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Khan Academy Kids / IXL Family (US) | One account for siblings | IXL family pricing is hard to find; adding a child is confusing | Clear 2- or 3-child prices set by HQ, with a swap any time |
| Duolingo Family (US/UK) | Up to 6 members, one bill | Moving from individual to family means cancelling first, and it can overlap | Automatic move: individual plans end and unused days are refunded only once family payment succeeds |
| Snapplify / Siyavula Practice (SA) | Local pricing, school links | Per-learner subscriptions only | Family billing in rand, with card or EFT gateways from HQ → Integrations |
| Apple / Google Family Sharing | Easy in-store | Tied to the store; no per-child control | Per-child seats managed by the parent on web and app |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **23A** | A | Venture engine (core TS + PHP, fixtures), the venture player on web and app, Lum feedback, TextScreen, Skill Builder support, Entrepreneurship skill seed |
| **23B** | B | Family plans: HQ family prices, family checkout on the website, activation and migration with credits, seats and swaps (web and app), renewals, cancel, receipts |

## 4. Acceptance

1. A 12-year-old opens *Set a price*: she enters a cost of R4 and a price of R3. The numbers panel shows a loss and the check fails. At R7 it shows R3 profit per item and a break-even of 17 items a month, and it passes on web and in the app. Lum gives her two suggestions without writing her plan.
2. A pitch containing a phone number is refused.
3. A parent with two children, each on Premium (web), buys Premium family (2 children). The old plans end only after the family payment succeeds, unused days are refunded, both children stay on Premium features, and their mastery, badges and portfolio are unchanged.
4. The parent swaps one child for a third child in the app. The swapped child goes back to Standard and keeps all progress.

---

## 3a. What 23A delivered (PR #73)

| Spec item | Status |
|---|---|
| Venture engine (S23-1) | Done. `packages/core/src/venture.ts` and `App\Domain\Workbench\VentureEngine` both pass `venture.fixtures.json`. Money is entered in rand and worked out in whole cents, so web, app and server always agree. |
| Four steps and checks (S23-2, S23-3) | Idea, Customer (with up to 6 conversation notes), Price and Pitch, each switched on per challenge. Checks: `idea`, `customer{notes}`, `price{margin, breakeven}`, `pitch{min, max}`. The live numbers panel shows profit per item, margin, break-even per month, and monthly profit or loss. |
| Lum feedback (S23-4) | "Ask Lum about this step" gives up to 80 words: one good thing and two suggestions, in English or isiZulu. It follows Lum's rules (consent, switched on, the plan's daily messages, AI budget) and is saved with the learner's Lum conversations (`context_type = venture`) so parents and safeguarding see it. It never writes the plan and never passes a check. The button is hidden when Lum is off or not set up. |
| Safety (S23-5) | Every text field is cleaned to its limits and screened by `TextScreen` on save, test and feedback. Phone numbers, emails, links and blocked words are refused. |
| Entrepreneurship skill (S23-6) | 3 levels × 3 challenges in English and isiZulu, seeded by migration with reference plans that must pass. HQ Skill Builder has a **New venture** editor: steps, checks, a reference plan with a live pass/fail, and steps with hints. Passed plans appear in the portfolio with their numbers and pitch. |
| Web and app | `VenturePlayer` on the website (`learn/build/{uuid}`) and in the app (`build/[uuid]`): the same tabs, numbers panel, checks, Lum box and "Check my plan". |

Tests: `VentureEngineTest` (unit, shared fixtures and cleaning) and `VentureBuilderTest` (5: seed, server check and reward, contact-detail refusal, Lum feedback within plan limits, Skill Builder). Skill counts in older tests now include Entrepreneurship. Full suite passing; Larastan, Pint, typecheck, unit tests, Vite build and Expo Android export are clean.

## 3b. What 23B delivered (PR #PRNUM)

| Spec item | Status |
|---|---|
| Family prices (S23-7) | HQ → Plans has a 2-child and a 3-child monthly price for each paid tier. Blank means no family plan. The 3-child price can't be lower than the 2-child price. Changes are audited. No prices are set until Lumora gives them. |
| One plan, up to 3 children | `subscriptions.family_seats` (2 or 3) plus `family_plan_members` (with history). `EntitlementService::current()` covers a child through their own plans or an active membership. The plan's first child is covered only while still a member. The entitlement cache is cleared for every member on each billing change. |
| Moving without losing progress (S23-8) | `FamilyPlans::startCheckout` checks ownership, app-store plans and existing family plans, and records which of the children's website plans to replace. Those plans keep running until the family payment succeeds. On the first verified payment (same amount check), the children are added and each old plan ends with its unused days refunded (`BillingService::endWithCredit`, shared with upgrades). Progress, badges, portfolio and wallet are untouched. |
| Managing (S23-9) | Web: a **Family plan** card on the parent home lets the parent buy (plan, children, gateway, prepaid months), swap children within the places paid for, or cancel (it ends at the end of the period). App (Grown-ups, behind the PIN): the same plan view and swap, with buying and cancelling on the website. A child taken off goes back to Standard straight away. A child's own plan tab shows "on your family plan" and refuses separate cancel, checkout or a store purchase, so the family never pays twice. |
| Prices and renewals (S23-10) | Family plans renew at the price they were bought at, and HQ price changes apply to new family plans. Gateway pages and receipts say "Lumora Premium family plan (2 children)", and the receipt lists the children. |

Tests: `FamilyPlansTest` (4: the demo move with no gap, underpayment refused, refunds, progress kept; app swap within seats, other parents refused, cancel to the end of the period; app-store, single-child and no-price refusals; HQ prices and renewal at the bought price). Full suite: 623 passing; Larastan, Pint, typecheck, unit tests, Vite build and Expo Android export are clean.
