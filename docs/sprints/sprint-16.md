# Sprint 16 · Digital CV and teacher onboarding

Phase 2 (Guide) · Weeks 33–34 · Teams A and B · **Status: complete (16A PR #55, 16B PR #57)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Digital CV builder from portfolio, Strength Map, subjects and badges · PDF download and share link |
| B · Platform | Teacher onboarding and vetting: ID, qualifications, SACE, checks, demo review · Teacher profiles and pricing within admin ranges |

**Demo:** a learner downloads a CV; a teacher applies and is approved in HQ.

**Needed from Lumora:** the vetting process and the first teachers recruited.

### Decisions

| # | Decision |
|---|---|
| S16-1 | **The CV builds itself** from the grade, subjects, Strength Map (top 3 areas), portfolio projects, badges and saved careers; the learner adds a name line, a headline, "about me" and up to 10 activities, and chooses which sections show (marks off by default). Their own words pass the same moderation as the rest of Lumora. |
| S16-2 | **Privacy by design:** no age, birthday, phone number or address ever; the first name unless the learner types more; a contact e-mail only from age 16. The CV is for ages 13–18; parents can read and download it but only the learner edits or shares it. |
| S16-3 | **Share links** last 7, 30 or 90 days, can be turned off any time, show their view count, are never indexed by search engines (`noindex`, no referrer), store only a hash of the token, and the parent is told when one is made (notification `cv_shared`). At most 5 live links. |
| S16-4 | **PDF** is made on the server with Dompdf (pure PHP, no browser or external service needed on the server, works the same on the MCS VPS and AWS); the app downloads it with the learner's token and opens the share sheet (expo-file-system and expo-sharing). |
| S16-5 | **Teachers (16B):** apply on the website, upload ID, qualifications and SACE registration, record a short demo lesson; HQ checks each item, reviews the demo and approves; profiles show subjects, grades, languages and a price inside the ranges HQ sets. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| LinkedIn / Handshake (US) | Rich profiles, sharing | Not for under-16s; public by default | Private by default, expiring links, built from real learning evidence |
| Unifrog Locker / CV builder (UK) | School-led CV and evidence locker | Teacher-driven, UK framing | Learner-driven, SA subjects and strengths, on the phone |
| SAYouth.mobi (SA) | Youth jobs profiles, zero-rated | Starts after school; thin evidence | Starts at 13 with projects, badges and strengths already filled in |
| Outschool / Preply (US/UK) tutor vetting | ID checks, demo lessons, reviews | Light checks for children's safety in SA terms | SACE registration, ID and qualifications checked by HQ before any learner sees a teacher |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **16A** | A + B | Digital CV: builder, preview, PDF, share links (website and app) |
| **16B** | B (+A UI) | Teacher onboarding and vetting, HQ review, teacher profiles and pricing ranges |

---

## 3a. What 16A delivered (PR #55)

| Spec item | Delivered |
|---|---|
| CV builder | `learner_cvs`; sections from grade, subjects (marks optional), top strengths, projects, badges, saved careers; learner's name line, headline, about, activities (moderated); section switches; live preview on the website and app |
| PDF | Server-made A4 PDF (`DigitalCv::pdf`, one Blade template shared with the share page); website download in the learner's own session, app download with the learner token and the share sheet |
| Share link | `cv_share_links` (hashed token, 7/30/90 days, revoke, views), public `/cv/{token}` and `/cv/{token}/pdf` with `noindex`, parent notified (`cv_shared`) |
| Privacy | No age, birthday, phone or address; contact e-mail from 16; parents read-only; under 13s don't have a CV |

## 3b. What 16B delivered (PR #57)

| Spec item | Delivered |
|---|---|
| Teacher sign-up | "Teacher" on the sign-up role choice (website and app) creates a teacher account (own role; app token ability `teacher`); teachers sign in to the teacher portal (`/teach` on the website, the Teach screen in the app) |
| Onboarding | Four steps on both: about you and SACE number; subjects, grades, languages and hourly rate inside HQ's range (HQ → Settings, default R150–R600); documents (ID, qualification, SACE certificate, SAPS police clearance; PDF/JPG/PNG up to 10 MB, encrypted at rest); demo lesson (unlisted video link); send. Locked once sent, except bio, languages and rate |
| Vetting | HQ → Teachers (admin and support only): applications by status, each document opened decrypted with `no-store` and every view logged, accept or reject with a reason, demo scored 1–5 on knowledge, clarity, warmth and safety, and language; approve only when all documents are accepted and every demo score is 3+; ask for changes or reject with a note; suspend |
| Notifications | `teacher_application` (in-app, e-mail; WhatsApp once the template is approved): received, changes needed, approved, not approved, paused |
| Fix | Selected tabs in HQ → Universities, Bursaries and Teachers were invisible (an unknown colour class); fixed |

The demo lesson is a link rather than an upload, so no large videos are stored; HQ watches it on the teacher's chosen platform. Teachers' public profiles and bookings come with Sprint 17.
