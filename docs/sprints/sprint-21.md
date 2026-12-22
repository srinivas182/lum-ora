# Sprint 21 · Internships and job shadowing

Phase 3 (Connect) · Weeks 43–44 · Teams A and B · **Status: done (21A PR #69, 21B PR #PRNUM). Spec written 22 Dec 2026 (go-ahead to continue given 22 Dec 2026).**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Opportunity listings and applications (parent approval under 18) · Application tracking |
| B · Platform | Partner and host portal · Host vetting and safety rules |

**Demo:** a learner applies for job shadowing; the host reviews the application.

**Needed from Lumora:** partner organisations signed.

Product Specification v1.1: "Internships & job shadowing: opportunities from vetted partner organisations. Applications for under-18s need parent approval; every host is checked." "Teachers, mentors and internship hosts pass ID, qualification and child-protection checks."

### Decisions

| # | Decision |
|---|---|
| S21-1 | **Partner organisations.** A company, NGO, government body or school signs up as a partner (role `host`) in a new **Host on Lumora** portal: organisation name, type, registration number (CIPC, NPO or other), province, website and the person applying. Partners can add colleagues. The portal is **website only**, like the School portal and judging portal (organisations work on computers); learners and parents use it on web and app. |
| S21-2 | **Vetting before anything is visible.** Organisation documents: registration certificate, proof of the workplace address, and a signed Lumora safety agreement (template provided). Every **supervisor** who will meet learners is named and uploads ID and police clearance (≤ 6 months). HQ accepts or rejects each document and approves the partner; HQ can suspend at any time. Only approved partners can publish. |
| S21-3 | **Safety rules (enforced, not just stated).** Each listing names a vetted supervisor and a workplace address. Placements are daytime (07:00–17:00), on weekdays or school holidays, never overnight, at most 10 days. Minimum ages by type, set by HQ: job shadowing 14, internship 15 (defaults). The learner is never alone with an unvetted adult: the host agrees to this in the safety agreement and the listing repeats it. No contact details reach the learner; practical details (address, times, what to bring, supervisor's name and work phone) go to the **parent** when a place is offered. |
| S21-4 | **Listings.** Type (job shadowing, internship), title, what you'll do, career links (Lumora careers), ages and grades, province and town (or virtual), dates or "flexible in the holidays", places, closing date, and what to bring. HQ reviews every new listing before it goes live. Listings reuse the existing `opportunities` table, extended. |
| S21-5 | **Applications.** Learners aged 14–18 (or the listing's age) browse listings matched to their saved careers and Strength Map, and apply with a short motivation (why this, what they hope to learn) and, if they like, their Lumora CV (Sprint 14). Every application from a learner waits for the parent; the parent's approval says exactly what the host will see. A parent can also apply for their child. |
| S21-6 | **Tracking and host review.** Statuses: *waiting for parent → sent → shortlisted → offered → accepted / declined / not this time / withdrawn*. The host sees first name, grade, province, motivation and the CV (never the learner's contact details) and moves applications on with an optional note. An offer goes to the parent with the practical details; the parent accepts or declines. Learners and parents are told at each step, on web and app. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Virtual Job Shadow / Handshake (US) | Large catalogue, career videos, applications in one place | Handshake is for students 18+; video-only shadowing has no real host | Real, vetted host organisations for 14–18-year-olds, with parent approval built in |
| Springpod / Speakers for Schools work experience (UK) | Free virtual and in-person work experience, school-friendly | Little parent involvement; safety rules live in policy documents rather than the product | Safety rules enforced in every listing (vetted named supervisor, daytime only, ≤ 10 days) and details sent to the parent |
| YES / Harambee (SA) | Strong employer networks, real jobs | Aimed at 18–35s; nothing for school learners exploring careers | Job shadowing during school holidays, linked to the learner's Strength Map and saved careers |
| Informal ("my uncle's office") | Easy and personal | Only for families with connections; no checks | Open to every learner on Lumora, with checked hosts |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **21A** | B | Partner sign-up and Host portal, documents and supervisors, HQ vetting, listings with safety rules and HQ review |
| **21B** | A | Learner listings and applications with parent approval, tracking (web and app), host review, offers to the parent |

## 4. Acceptance

1. A company signs up as a partner, uploads its documents and one supervisor's ID and police clearance; HQ approves it. It publishes a job-shadowing listing that HQ approves.
2. A 15-year-old who saved "Civil engineer" sees the listing first, applies with a motivation and her CV; her parent approves.
3. The host shortlists and then offers a place; the parent gets the address, dates and supervisor details and accepts. The learner sees "Accepted" in her applications.

---

## 3a. What 21A delivered (PR #69)

| Spec item | Status |
|---|---|
| Partner sign-up (S21-1) | Done. "Organisation" on the website's Who's-joining step creates a host account (role `host`) and opens **Host on Lumora** (`/host`, website only): organisation name, type, registration number, province, town, website and about; colleagues are added by work email (up to 10; an email that already has another Lumora account is refused). |
| Vetting (S21-2) | Organisation documents (registration, proof of the workplace address, signed safety agreement; a template is in the portal) and, for every supervisor, ID and police clearance. Files are encrypted, opened only by HQ, every view logged. **HQ → Partners** has a queue by status, each document accepted or rejected with a reason, supervisors approved only when both their documents are accepted, and the partner approved only when every organisation document is accepted and at least one supervisor is approved. Changes, rejection and suspension need a note; suspending closes every live listing. Partners are told at each step. New supervisors can be added after approval and are checked the same way. |
| Safety rules (S21-3) | Enforced when a listing is saved: an approved supervisor of that partner; a workplace address (or virtual); 07:00–17:00 only; 1–10 days; dates within 3 weeks (or flexible in the holidays); applications close before the start; minimum age at least HQ's setting (job shadowing 14, internship 15, in HQ → Settings); ages up to 18. The portal shows the rules above the form. |
| Listings (S21-4) | Type, title, what learners will do, up to 4 Lumora careers, ages and grades, supervisor, province, town and address (address shared only with parents), dates, days and hours, places, closing date, what to bring. **Send to Lumora to check** → HQ publishes or sends back with a note. Editing a live listing sends it back for checking. Partners can close a listing at any time. Built on the existing `opportunities` table. |

Tests: `PartnersTest` (2: sign-up, documents, supervisors, HQ vetting, listing safety rules, review, suspension; colleagues and access). `NotificationsTest` now counts 19 types (new: `partner`). Full suite: 595 passing.

**Needed from Lumora:** legal review of the safety agreement template (`/docs/lumora-host-safety-agreement.pdf`), and partner organisations signed.

## 3b. What 21B delivered (PR #PRNUM)

| Spec item | Status |
|---|---|
| Listings for learners (S21-5) | Done on web (Explore → **Job shadowing & internships**) and app (Careers → the same), from age 14 (the lower of HQ's two minimum ages). Only live listings of approved partners that are still open, within the learner's age and grades. Best match first: saved careers, then the careers' Strength Map areas against the learner's top areas, then the same province. Each card says why ("Matches your saved career: Civil engineer"). Filter by type. The workplace address is never shown to learners. |
| Applying | A short motivation (at least 30 characters) and, if the learner chooses, their Lumora CV, frozen as sent and without the contact email. Every application a learner makes waits for the parent in the usual approvals, which say exactly what the host will see ("first name, grade, province and the motivation and the Lumora CV, never contact details"). A parent can apply directly. |
| Host review (S21-6) | Host portal → **Applications** (only after a parent said yes): first name, grade, age, province, motivation, the CV. **Shortlist**, **Offer a place** (needs practical details for the parent; no more offers than places) or **Not this time** (an optional kind note). Hosts are told of each new application and of the parent's answer. |
| Offers and tracking | The learner and parent are told at each step. The learner sees the status only ("Your grown-up has the details"). The parent (web child page → Lessons tab, and the app's child screen) sees the address, supervisor, work phone, the host's arrival details and what to bring, and **accepts or declines**. Families can withdraw until the place is accepted. |

Tests: `PlacementsTest` (3: matching and age limit; learner → parent → host → offer → parent accepts, with what each side can see; parent applying, places limit, not selected, withdrawal, other partners blocked). Full suite: 598 passing.
