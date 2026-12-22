# Sprint 18 · Help Now, mocks and revision

Phase 2 (Guide) · Weeks 37–38 · Teams A and B · **Status: done (PRs #61, #62, #63)**

---

## 1. Requirement (locked Delivery Plan)

| Team | Scope |
|---|---|
| A · Learner experience | Help Now: on-duty teachers, instant matching · Ratings and reviews (verified sessions only) |
| B · Platform | Exams: term tests, timed tests, full matric mock exams · Revision planner from weak areas |

**Demo:** a learner gets help from an on-duty teacher in minutes; a Grade 12 learner writes a full mock exam.

**Needed from Lumora:** the Help Now rate and teacher shifts.

### Decisions

| # | Decision |
|---|---|
| S18-1 | **Help Now.** Approved teachers tap **"I'm on duty"** in Teach on Lumora (web or app). They stay on duty until they tap off, and are taken off after 4 hours. A learner aged 13 or older, or a younger child whose parent has switched Help Now on, asks for help with a subject, a question and, if they like, Lum's summary. The request goes to every on-duty teacher who teaches that subject and grade, and the first to accept gets it. If no one accepts within 3 minutes, the learner is told that no teacher is free and nothing is charged. A session is 15 minutes in the Sprint 17 room (video, whiteboard, recording). The price comes from HQ → Settings (default R60) and is held from the family wallet when a teacher accepts. Release, disputes and payouts work as for lessons. |
| S18-2 | **Ratings and reviews from verified sessions only.** Only a lesson or Help Now session where both people joined can be rated. The learner (13+) or the parent gives 1–5 stars and an optional comment of up to 500 characters. They can rate within 14 days, once per session. Comments go through Lumora's moderation, then wait for HQ approval before they show. The average and the count show on a teacher's profile once the teacher has 3 ratings. A teacher may reply once. Only the first name and age band are shown. |
| S18-3 | **Exams, in three kinds.** All three are timed, give no hints and turn Lum off while they're open; answers are marked on the server, and the learner sees the memo and their mistakes afterwards. **Term test:** one subject and term, covering that term's topics in proportion to their CAPS weight. **Timed test:** the learner picks topics and a length (20, 40 or 60 minutes). **Matric mock (Grade 12):** a full paper built to the NSC exam structure: the paper's sections, marks per topic area and time (for example, Mathematics P1: 3 hours, 150 marks). Paper outlines are kept in HQ → Exams, with Mathematics, Mathematical Literacy, Physical Sciences, Life Sciences, Accounting, Geography and Business Studies set up for launch. Questions come from the content bank, which is fully automatic. Results show marks, a percentage, the NSC achievement level (1–7) and a breakdown by topic; they also feed mastery and the revision planner. A mock can be saved and continued once (for example, after a power cut); the timer keeps counting from where it stopped. |
| S18-4 | **Revision planner from weak areas.** The learner (or Lumora, from the school calendar) sets the exam dates. The planner then lays out short revision sessions (20–30 minutes, at most 2 a day) up to each exam. Weak topics come first, ranked by test and mock mistakes, mastery level and CAPS weight, and each comes back after 2–3 days and again after a week. The plan shows on the learning calendar. It changes after every test, and the learner can move a session. |

---

## 2. Market-leader review (USA, UK, South Africa)

| Leader | Does well | Falls short | Lumora adds |
|---|---|---|---|
| Varsity Tutors "Instant Tutoring" / Chegg (US) | On-demand tutor in under a minute | Adult marketplace; little parent oversight; US curriculum | SACE-checked teachers by CAPS subject and grade, parent switch for under-13s, a fixed rand price held from the wallet, recorded sessions |
| Seneca / Save My Exams (UK) | Exam-board past-paper style questions, revision timetables | UK boards only; the timetable doesn't adapt to the learner's mistakes | NSC-structured mocks with achievement levels, and a planner that rebuilds after every test |
| Siyavula / Snapplify / Matric Live (SA) | CAPS practice, past papers as PDFs | Past papers aren't marked, and there's no plan from weak areas | Marked mocks with a memo, topic breakdown, revision plan and a teacher one tap away |
| Trustpilot-style tutor reviews (US/UK) | Social proof | Unverified, sometimes fake | Only sessions both people attended can be rated; comments are moderated and approved |

---

## 3. Sub-sprints

| Sub-sprint | Team | Theme |
|---|---|---|
| **18A** | A | Help Now (duty, request, matching, 15-minute session, price) and ratings and reviews |
| **18B** | B | Exams: term tests, timed tests, matric mocks with paper outlines in HQ |
| **18C** | B | Revision planner from weak areas and exam dates, on the learning calendar |

## 4. Acceptance

1. A Grade 10 learner asks Help Now about Physical Sciences at 19:00. Two on-duty teachers see it, one accepts within a minute, they meet in the room for 15 minutes, and R60 is held.
2. After a finished lesson, the parent gives 5 stars and a comment. HQ approves it, and once the teacher has 3 ratings the profile shows the average.
3. A Grade 12 learner writes Mathematics P1 (3 hours, 150 marks). It is marked, shows Level 5 (63%), and the revision planner puts the weakest topics first before the exam date.

---

## 3a. What 18A delivered (PR #61)

| Spec item | Status |
|---|---|
| Teacher duty | Done on web and app: "I'm on duty" switch, ends by itself after 4 hours; incoming requests every 8 seconds with the question, Lum's summary and what the teacher earns. |
| Asking | Done on web and app: the Help Now card shows how many teachers are on duty, offers only the subjects someone can help with now, checks the wallet, and counts down 3 minutes. The learner can stop asking. Lum's "Ask a teacher" summary can be attached. |
| Matching | Every on-duty teacher with that subject and grade is told (`help_request`, push). The first to accept gets it: the request row is locked, so two teachers can't both win. A teacher busy in a lesson can't accept. |
| Session | A 15-minute `help_now` lesson in the Sprint 17 room, recorded. The price comes from HQ → Settings (*Help Now: price per 15-minute session*, default R60) and is held when a teacher accepts. Release, no-show refunds, questions and payouts work as for lessons. |
| Nobody accepts | After 3 minutes the request lapses (checked every minute) and nothing is charged. |
| Under 13 | Off until the parent switches it on (web: *Lessons with teachers* tab; app: the child's page). The child's own session can't change the switch. |
| Ratings | Only sessions both people joined, within 14 days, once, from the learner (13+) or the parent. Phone numbers, emails and names are removed from comments, which are moderated and wait for HQ (HQ → Lessons & payouts). Stars count straight away. Profiles show the average from 3 ratings and the latest approved comments; teachers can reply once. |
| Parity fix | The app now has the parent's lessons card too (17C had added it to the website only). |

Tests: `HelpNowTest` (3). Full suite: 540 passing.

## 3b. What 18B delivered (PR #62)

| Spec item | Status |
|---|---|
| Term test | Done on web and app. One subject and term, 60 minutes; marks are spread over that term's CAPS topics by their weight. |
| Timed test | Done on web and app. Up to 8 topics and 20, 40 or 60 minutes (about 0.85 marks a minute, close to the NSC rate). |
| Matric mock | Done on web and app (Grade 12 only). 14 paper outlines for launch: Mathematics, Mathematical Literacy, Physical Sciences, Life Sciences, Accounting, Geography and Business Studies, each Paper 1 and Paper 2, with NSC times and marks. Each section pulls questions from the CAPS topics whose titles contain its topic words, and HQ → Exams can edit, add or hide papers. |
| Marks | A question is worth its difficulty + 1 (2–6 marks). Each section is filled to its marks, easy to hard, with no question repeated in a paper. If the question bank can't cover at least 40% of the paper, the learner is told it isn't ready yet. |
| Exam conditions | The timer is enforced on the server, answers after the deadline are refused, and a scheduled job hands in papers whose time ran out. There are no hints, Lum AI is off while an exam is open, and only one exam can be open at a time. |
| Pause once | The time left is kept (for a power cut, say), and Lum stays off only while the clock is running. |
| Results | Marks, percent, NSC level, a breakdown by section and by topic (weakest first, with "Practise this topic"), and the memo and tip for every question. Exam answers are stored with the normal assessment answers so that 18C can use them. |
| Access | Premium and Platinum (`tests.full`, "Full tests and mock exams"). |

Tests: `ExamTest` (4). Full suite: 544 passing.

## 3c. What 18C delivered (PR #63)

| Spec item | Status |
|---|---|
| Exam dates | Done on web and app. The learner adds exams (subject, optional paper, date in the next 9 months), or uses Lumora's suggestion from the school calendar: the last 10 school days of the term, which is when the June and November exams fall. |
| Plan | Sessions of 30 minutes (ages 14–18) or 20 minutes (8–13), at most 2 a day, until the day before each exam. The earliest exam is planned first. Each topic gets a first go, again after 3 days and a last check after 10 days, while there's time. Topics come only from terms up to the exam's term. Two papers in one subject never plan a topic twice. |
| Weakest first | The ranking uses test and mock answers from the last 60 days (with at least 3 answers), the mastery level and the CAPS weight. Each topic shows why it is on the plan, for example "You got 20% in recent tests", "Not practised yet" or "Keep it fresh". |
| Adapts | The plan is rebuilt after every topic test and every exam, and whenever the dates change. Sessions that are done, skipped or moved by the learner are kept. |
| Learner control | Move a session to any day before its exam (at most 2 sessions a day), tick it off as done (it counts as a learning day) or skip it. "Revise now" opens the coach on that topic. |
| Where | A *Revision plan* page (linked from Tests and mock exams), "Today's revision" on Home, and planned days ringed on the learning calendar. The calendar can now look up to 3 months ahead. |
| App | Adds `@react-native-community/datetimepicker`, installed with `expo install`, for picking dates. |

Tests: `RevisionPlannerTest` (3). Full suite: 547 passing.

**Sprint 18 status: done** (18A #61, 18B #62, 18C #63).
