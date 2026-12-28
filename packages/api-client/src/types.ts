import type { AvatarChoice, AvatarWorld, Slot } from '@lumora/avatar';
import type { LearnerQuestion, LearningWeek } from '@lumora/core';

/** Response shapes of /api/v1, mirroring the Laravel resources. */

export type WorldKey = 'little' | 'rising' | 'future';

export interface LearnerWorld {
  key: WorldKey;
  band: string;
  name: string;
  from?: number;
  to?: number;
}

/** Effective plan and limits for a learner (EntitlementService). */
export interface Entitlements {
  plan: PlanKey;
  plan_name: string;
  source: SubscriptionSource | 'free';
  /** Feature key → true/false or a number (null = unlimited). */
  features: Record<string, boolean | number | null>;
  renews_at: string | null;
  ends_at: string | null;
}

export interface Learner {
  uuid: string;
  /** Sprint 11B: minutes of learning before a gentle break (0 = off). */
  break_every?: number;
  first_name: string;
  display_name: string;
  date_of_birth: string;
  age: number;
  /** Sprint 18A: the parent's Help Now switch (matters under 13). */
  help_now_allowed?: boolean;
  world: LearnerWorld;
  grade: { code: string; name: string } | null;
  home_language: string;
  /** Sprint 24A: the voice language the learner chose (null = follow the screen language). */
  voice_language?: string | null;
  /** False until onboarding is finished (Sprint 3C). */
  onboarded: boolean;
  /** The avatar choice, already checked by the server (defaults filled in). */
  avatar: AvatarChoice;
  /** False until the learner (or parent) saves an avatar for the first time. */
  avatar_set: boolean;
  has_own_login: boolean;
  can_have_own_login: boolean;
  entitlements?: Entitlements;
}

export interface Account {
  name: string;
  email: string | null;
  phone_masked: string | null;
  locale: string;
  roles: string[];
  has_password: boolean;
  has_parent_pin: boolean;
  learners: Learner[];
}

export interface OtpChallenge {
  challenge_id: string;
  channel: 'whatsapp' | 'sms' | 'email';
  destination_masked: string;
  resend_after: number;
  sms_fallback_after: number | null;
  expires_at?: string;
  code_length: number;
}

export type OtpPurpose = 'sign_up' | 'sign_in' | 'reset_password';

export interface Grade {
  code: string;
  name: string;
  typical_age?: number;
}

export interface ConsentItem {
  purpose: string;
  required: boolean;
  title: string;
  body: string;
  is_draft: boolean;
  granted?: boolean;
  changed_at?: string | null;
}

export type PlanKey = 'standard' | 'premium' | 'platinum';
export type SubscriptionSource = 'web' | 'apple' | 'google' | 'hq_grant';

export interface PlanFeature {
  key: string;
  label: string;
  value: boolean | number | null;
  /** Ready-to-show text, e.g. "Unlimited", "5 a week", "Included". */
  display: string;
}

export interface Plan {
  key: PlanKey;
  name: string;
  description: string;
  /** Null in the mobile app: plans are bought on the website (Sprint 2, D1). */
  price_cents: number | null;
  price_display: string | null;
  interval: 'month';
  is_free: boolean;
  features: PlanFeature[];
}

export type PaymentGatewayKey = 'payfast' | 'paystack' | 'peach' | 'yoco' | 'ozow' | 'payu';
/** How a gateway bills (Sprint 6E): renewals at the gateway, charged by Lumora, or prepaid months. */
export type GatewayMode = 'gateway' | 'merchant' | 'prepaid';

export interface BillingPayment {
  id: number;
  receipt_number: string;
  paid_at: string | null;
  amount_display: string;
  refunded_display: string | null;
  status: 'paid' | 'refunded' | 'partially_refunded';
  /** The parent may refund it themselves (first payment, within the refund window). */
  refundable: boolean;
}

/** GET /learners/{uuid}/billing. Web gets prices, payments and gateways; the app does not. */
export interface Billing {
  plan: Plan;
  subscription: {
    source: SubscriptionSource;
    status: 'pending' | 'active' | 'past_due' | 'cancelled' | 'expired';
    renews: boolean;
    period_end: string | null;
    grace_until: string | null;
    downgrade_to: string | null;
    grant_reason: string | null;
    /** Sprint 23B: covered by the parent's family plan. */
    family?: { seats: number } | null;
    prepaid?: boolean;
    gateway?: string | null;
  } | null;
  /** True in the app when the plan was bought on the website (or granted): change it there. */
  manage_on_web: boolean;
  /** In the app only (Sprint 3D): plans sold through the App Store / Google Play. Prices come from the store. */
  store?: {
    managed_by: 'apple' | 'google' | null;
    products: { plan: string; name: string; description: string; apple_product_id: string | null; google_product_id: string | null; features: Plan['features'] }[];
  } | null;
  gateways?: PaymentGatewayKey[];
  gateway_modes?: Partial<Record<PaymentGatewayKey, GatewayMode>>;
  prepaid_months?: number[];
  pending_price?: { display: string; from: string | null } | null;
  payments?: BillingPayment[];
}

/** Where to send the parent to pay: a GET link or an auto-submitted POST form (PayFast). */
export interface CheckoutRedirect {
  url: string;
  method: 'GET' | 'POST';
  fields: Record<string, string>;
}

export interface AvatarItemState {
  key: string;
  slot: Slot;
  name: string;
  unlock: 'starter' | 'milestone' | 'hq_grant';
  owned: boolean;
  /** False for items meant for an older world (career items before The Studio). */
  wearable_now: boolean;
  /** "Earn this by…" for locked items, or which world it unlocks in. */
  hint: string | null;
}

/** GET /learners/{uuid}/avatar */
export interface AvatarState {
  choice: AvatarChoice;
  is_set: boolean;
  world: AvatarWorld;
  grew_up: { from: AvatarWorld; to: AvatarWorld } | null;
  items: AvatarItemState[];
}

/** A subject as the learner sees it (Sprint 3A). */
export interface SubjectSummary {
  code: string;
  name: string;
  language: string | null;
}

/** How a subject is chosen in a grade. */
export type SubjectSelection = 'fixed' | 'home_language' | 'additional_language' | 'maths' | 'elective';

/** GET /learners/{uuid}/subjects and PUT (body: { subjects: string[] }) */
export interface LearnerSubjects {
  grade: { code: string; name: string } | null;
  /** False until the learner (or parent) has chosen languages and, in Grades 10–12, maths and electives. */
  chosen: boolean;
  subjects: SubjectSummary[];
  options: Partial<Record<SubjectSelection, SubjectSummary[]>>;
  rules: { electives: number };
  /** Grades 10–12 after the first choice: only a parent can change subjects. */
  locked: boolean;
}

/** GET /learners/{uuid}/subjects/{code}/topics */
export interface SubjectTopics {
  subject: { code: string; name: string };
  terms: { term: number; topics: { uuid: string; title: string; summary: string | null; weeks: number | null }[] }[];
}

/** GET /learners/{uuid}/topics/{topicUuid} */
export interface TopicDetail {
  uuid: string;
  title: string;
  summary: string | null;
  term: number;
  subject: { code: string; name: string };
  grade: string;
  /** True for an earlier grade's topic added to the plan as catch-up. */
  catch_up: boolean;
  outcomes: string[];
}

/** Published content bodies (Sprint 3B, schema v1). */
export interface ExplanationBody {
  title: string;
  paragraphs: string[];
  key_terms?: { term: string; meaning: string }[];
  read_aloud: string;
  /** Shown only as an image (data URL), never inlined. */
  diagram_svg?: string;
}
export interface WorkedExampleBody {
  problem: string;
  steps: { text: string; read_aloud?: string }[];
  answer: string;
}
export interface ContentPiece<B> {
  uuid: string;
  type: 'explanation' | 'worked_example';
  body: B;
}

/** GET /learners/{uuid}/topics/{topicUuid}/lesson */
export interface TopicLesson {
  topic: { uuid: string; title: string };
  language: string;
  explanation: ContentPiece<ExplanationBody> | null;
  worked_examples: ContentPiece<WorkedExampleBody>[];
  /** No published content yet: show "Coming soon", never hide the topic. */
  coming_soon: boolean;
}

export type ContentReportReason = 'wrong_answer' | 'confusing' | 'typo' | 'inappropriate' | 'other';

/** Onboarding steps (Sprint 3C). Placement is skipped for ages 1–3; subjects appear in Grades 10–12. */
export type OnboardingStep = 'grade' | 'languages' | 'subjects' | 'avatar' | 'goals' | 'discover' | 'placement';

export interface SubjectChoice extends SubjectSummary {
  /** "What is this subject?" (Grades 10–12). */
  about: string | null;
}

export type PlacementStatus = 'not_started' | 'in_progress' | 'done' | 'abandoned' | 'unavailable';

/** GET /learners/{uuid}/onboarding (and the reply to every step). */
export interface OnboardingState {
  /** 'parent' for ages 1–3: a grown-up answers. */
  mode: 'parent' | 'child';
  by_parent: boolean;
  world: WorldKey;
  age: number;
  steps: OnboardingStep[];
  done: OnboardingStep[];
  onboarded: boolean;
  grade: { code: string; name: string } | null;
  typical_grade: { code: string; name: string } | null;
  grades: { code: string; name: string; typical_age: number }[];
  languages: {
    all: { code: string; name: string }[];
    home: string | null;
    additional: string | null;
    needs_additional: boolean;
    school_subjects: boolean;
  };
  subjects: { maths: SubjectChoice[]; electives: SubjectChoice[]; electives_count: number; chosen: string[] };
  goals: { set: 'early' | 'little' | 'rising' | 'future'; max: number; options: { key: string; label: string }[]; chosen: string[]; aim: string | null };
  placement: { code: string; name: string; status: PlacementStatus; session: string | null }[];
  /** Sprint 8A: the starter discovery activity for the onboarding step. */
  discover?: { activity: string; title: string } | null;
}

/** A placement question. Never carries the answer. */
export type PlacementQuestion = LearnerQuestion & {
  read_aloud: string;
  progress: { answered: number; max: number };
};

/** POST /learners/{uuid}/placements and GET …/placements/{uuid} */
export interface PlacementSessionView {
  uuid: string;
  subject: { code: string; name: string };
  done: boolean;
  question: PlacementQuestion | null;
}

/** POST …/placements/{uuid}/answers: always "Thanks!", never right or wrong. */
export interface PlacementAnswerReply {
  message: string;
  done: boolean;
  question: PlacementQuestion | null;
}

/** GET /learners/{uuid}/placements/results (parent only). */
export interface PlacementResult {
  subject: { code: string; name: string };
  finished_at: string | null;
  strengthen: { title: string; grade: string; earlier_grade: boolean }[];
  secure_up_to: { title: string; grade: string } | null;
}

/** One step in the personal plan (Sprint 3D). */
export interface PlanItem {
  topic: string;
  title: string;
  grade: string;
  term: number;
  /** "catch_up": an earlier topic placed before the one that needs it. */
  kind: 'grade' | 'catch_up';
  /** "Needed for Fractions" ("Why this?"). */
  reason: string | null;
  needs_work: boolean;
  status: 'todo' | 'done';
  /** False until the topic's lesson is published ("Coming soon"). */
  ready: boolean;
  /** Sprint 4D. */
  mastery?: MasteryLevel;
  review_due?: boolean;
}

/** GET /learners/{uuid}/plan */
export interface LearnerPlan {
  available: boolean;
  year?: number;
  term?: number;
  subjects: { code: string; name: string; items: PlanItem[]; done: number; total: number }[];
  /** Up to three next steps across subjects, catch-up first. */
  today: PlanItem[];
}

/** A question in a coaching session (Sprint 4A). */
export type CoachQuestion = LearnerQuestion & { read_aloud: string; progress: { answered: number; length: number } };

export interface CoachSummary {
  answered: number;
  /** Skills in plain words. */
  strong: string[];
  work_on: string[];
  /** Up to two kind tips from the mistakes made. */
  tips: string[];
}

/** POST /learners/{uuid}/topics/{topic}/coach and GET …/coach/{session} */
export interface CoachSessionView {
  uuid: string;
  topic: { uuid: string; title: string };
  explanation_seen: boolean;
  done: boolean;
  question: CoachQuestion | null;
  summary: CoachSummary | null;
}

/** POST …/coach/{session}/answers */
export interface CoachAnswerReply {
  correct: boolean;
  partial: number;
  /** Only after a wrong answer: the tagged mistake (if any) and the worked solution. */
  feedback: { message: string | null; solution: string[] } | null;
  /** After two wrong in a row: offer the explanation or a worked example. */
  offer_help: boolean;
  done: boolean;
  question: CoachQuestion | null;
  summary: CoachSummary | null;
  progress: { answered: number; length: number };
}

/** GET /learners/{uuid}/coach/offline-pack (app only). Questions carry answers for offline feedback; the server re-marks on sync. */
export interface OfflineCoachPack {
  generated_at: string;
  length: number;
  topics: {
    uuid: string;
    title: string;
    level: number;
    explanation: { uuid: string; body: ExplanationBody } | null;
    worked_examples: { uuid: string; body: WorkedExampleBody }[];
    questions: { uuid: string; version: number; difficulty: number; body: import('@lumora/core').QuestionBody }[];
  }[];
}

/** GET /learners/{uuid}/topics/{topic}/assessment (Sprint 4C). */
export interface AssessmentOptions {
  /** "check" (every plan, 5 questions) or "test" (Premium and Platinum). */
  kind: 'check' | 'test';
  questions: number;
  minutes: number;
  calculator: boolean;
  in_progress: string | null;
  last: { kind: 'check' | 'test'; score: number; finished_at: string | null } | null;
}

export type AssessmentQuestion = LearnerQuestion & { read_aloud: string; progress: { answered: number; total: number } };

export interface AssessmentResult {
  kind: 'check' | 'test';
  /** Percent, partial credit counted. */
  score: number;
  right: number;
  total: number;
  passed: boolean;
  skills: { skill: string; percent: number }[];
  review: { stem: string; answered: boolean; correct: boolean; partial: number; solution: string[]; tip: string | null }[];
  /** What to do next: practise each weak skill with the coach. */
  next: { skill: string; topic: string; action: 'coach'; label: string }[];
}

export interface AssessmentView {
  uuid: string;
  kind: 'check' | 'test';
  topic: { uuid: string; title: string };
  minutes: number | null;
  calculator: boolean;
  done: boolean;
  question: AssessmentQuestion | null;
  result: AssessmentResult | null;
}

/** Sprint 4D: four calm levels, never shown as numbers to children. */
export type MasteryLevel = 'not_started' | 'practising' | 'confident' | 'mastered';

/** GET /learners/{uuid}/mastery */
export interface MasteryView {
  topics: { uuid: string; title: string; subject: string | null; term: number; level: MasteryLevel; review_due: boolean }[];
  badges: { key: string; name: string; description: string; icon: string; earned_at: string | null; new: boolean; title?: { en: string; zu: string }; about?: { en: string; zu: string } }[];
  /** Coaching sessions this week; limit null = unlimited. */
  week: { used: number; limit: number | null };
  /** Parent only: what changed and why. */
  history?: { title: string; to: MasteryLevel; reason: string; created_at: string }[];
}

export const MASTERY_LABEL: Record<MasteryLevel, string> = {
  not_started: 'Not started',
  practising: 'Practising',
  confident: 'Confident',
  mastered: 'Mastered',
};

/** Sprint 5A: one topic on the Learn home. */
export interface HomeTopic {
  topic: string;
  title: string;
  subject: string | null;
  mastery: MasteryLevel;
  ready: boolean;
}

/** GET /learners/{uuid}/home: the whole Learn home in one call (< 15 KB). */
export interface LearnerHomeView {
  available: boolean;
  term: number | null;
  daily_target: number;
  today: (HomeTopic & { kind: 'grade' | 'catch_up'; ready_for: string | null })[];
  continue: { kind: 'coach' | 'check' | 'test'; uuid: string; topic: string; title: string; answered?: number; length?: number } | null;
  /** Each opens the coach focused on the skill. */
  weak: { topic: string; title: string; subject: string | null; skill: string }[];
  review: HomeTopic[];
  /** This term's path (Rising, Studio); empty for Little Builders. */
  trail: (HomeTopic & { done: boolean })[];
  week: { subject: string | null; done: number; total: number; next: string | null }[];
  /** Sprint 5B: learning days this week against the goal. */
  learning_week: LearningWeek;
  /** Sprint 6D: bedtime or the daily limit reached. */
  rest?: RestStatus;
  /** Sprint 7C: this week's discovery activity, if any is left to do. */
  discovery?: DiscoverySummary | null;
}

/** GET /learners/{uuid}/calendar?month=YYYY-MM (Sprint 5B). */
export interface CalendarView {
  month: string;
  days: { date: string; minutes: number; items: number }[];
  week: LearningWeek;
  can_set_goal: boolean;
  /** Sprint 18C: days with planned revision this month. */
  revision?: string[];
}

/** Sprint 5C: Lum AI. */
export interface LumStatus {
  available: boolean;
  reason: 'consent' | 'plan' | 'test' | 'limit' | 'offline' | null;
  message: string | null;
  /** null = unlimited. */
  remaining_today: number | null;
  /** Voice consent given by the parent. */
  voice: boolean;
  /** A speech service is set up for the app's recorded questions. */
  server_voice: boolean;
}

export interface LumMessage {
  uuid: string;
  role: 'learner' | 'lumi';
  text: string;
  input: 'text' | 'voice' | 'photo';
  /** Hint ladder 1–4 when helping with a question. */
  rung: number | null;
  sources: { topic: string; title: string }[];
  helplines: boolean;
  has_image: boolean;
  /** Sunny Clay: short answers the child can tap (Sprint 6A). */
  choices?: { emoji: string; text: string }[];
  /** Studio tool this reply answered. */
  tool?: LumTool | null;
  feedback?: 'up' | 'down' | null;
  /** Sprint 6B: reply language, and whether its wording was reported (hidden). */
  language?: 'en' | 'zu';
  withdrawn?: boolean;
  created_at: string;
}

export type LumTool = 'summarise' | 'quiz' | 'explain_differently' | 'flashcards';

export interface LumContext {
  type: 'free' | 'item' | 'topic';
  item?: string;
  topic?: string;
  attempts?: number;
  finished?: boolean;
  tool?: LumTool;
  language?: 'en' | 'zu';
}

export interface LumReply {
  conversation: string;
  question: LumMessage;
  reply: LumMessage;
  remaining_today: number | null;
}

/** Sprint 6C: notification settings for a parent or (by their parent) a child. */
export type NotificationChannel = 'in_app' | 'push' | 'whatsapp' | 'email' | 'sms';
export interface NotificationPreferences {
  types: { key: string; label: string; description: string; can_opt_out: boolean; channels: { channel: NotificationChannel; enabled: boolean }[] }[];
  quiet_start: string;
  quiet_end: string;
}
export interface InAppNotifications {
  unread: number;
  items: { uuid: string; type: string; title: string; body: string; url: string | null; read: boolean; created_at: string }[];
}
export interface AppConfig {
  expo_project_id: string | null;
  web_push_public_key: string | null;
}

/** Sprint 6D: parent dashboard. */
export interface ChildWeek { days: number; goal: number; minutes: number; sessions: number; mastered: number }
export interface Approval { uuid: string; kind: 'subjects' | 'plan' | 'lesson'; learner: string; first_name: string; summary: string; created_at: string }
export interface FamilyDashboard {
  children: (ChildWeek & { uuid: string; first_name: string; world: 'little' | 'rising' | 'future'; alerts: number })[];
  approvals: Approval[];
  /** Sprint 17A: the family lesson wallet (top-ups from Sprint 17B). */
  wallet_cents?: number;
}
export interface RestStatus { resting: boolean; reason: 'bedtime' | 'limit' | null; message: string | null; minutes_today: number; limit: number | null; bedtime: string | null; break_every?: number }
export interface ChildDashboard {
  learner: { uuid: string; first_name: string; world: 'little' | 'rising' | 'future' };
  week: ChildWeek;
  mastery_changes: { title: string; from: MasteryLevel; to: MasteryLevel; reason: string }[];
  by_subject: { subject: string; practising: number; confident: number; mastered: number }[];
  weak: { topic: string; title: string; subject: string | null; skill: string; tip: string | null }[];
  lum: { enabled: boolean; messages_this_week: number; topics: string[]; safety_alerts: number; private: boolean };
  controls: { daily_minutes: number | null; bedtime: string | null; lum_enabled: boolean; break_minutes?: number | null; break_default?: number; now: RestStatus };
  approvals: Approval[];
}

/** Sprint 7A: the Strength Map. Numbers (interest, ability) only for The Studio (14+); otherwise null. */
export type StrengthConfidence = 'low' | 'medium' | 'high';
export interface StrengthArea {
  key: string;
  name: string;
  description: string;
  explore: string;
  icon: string;
  colour: string;
  /** 0 = no evidence yet … 3 = shines. */
  glow: 0 | 1 | 2 | 3;
  confidence: StrengthConfidence;
  interest: number | null;
  ability: number | null;
  says: string;
  why: { note: string; source: 'activity' | 'mastery' | 'spark_card' | 'lum_ai_topic' | 'challenge'; kind: 'interest' | 'ability'; at: string }[];
}
export interface StrengthMapView {
  areas: StrengthArea[];
  numbers: boolean;
  evidence_count: number;
  updated_at: string | null;
  history: { month: string; areas: Record<string, { glow: number; confidence: StrengthConfidence }> }[];
  can_reset: boolean;
}

/** Sprint 7B: discovery activities. */
export type DiscoveryKind = 'picture_choice' | 'play' | 'scenario' | 'ability' | 'day_in';
export interface DiscoverySummary { uuid: string; kind: DiscoveryKind; title: string; intro: string; minutes: number; focus: string | null; done?: boolean }
export interface DiscoveryList { suggested: DiscoverySummary | null; activities: DiscoverySummary[] }
export interface DiscoveryOptionView { id: number; label: string; icon: string | null; image: string | null }
export interface DiscoveryItemView { id: number; kind: 'choice' | 'ability' | 'sort' | 'order'; prompt: string; image: string | null; options: DiscoveryOptionView[]; /** Sprint 8A: sort/order play tasks use the learning drag-and-drop renderer. */ question?: LearnerQuestion }
export interface DiscoveryPlay extends DiscoverySummary { attempt: string; answered: number[]; items: DiscoveryItemView[] }
export interface DiscoveryFinish { areas: { key: string; name: string; icon: string; colour: string; glow: number; says: string }[] }

/** Sprint 7D: Spark Cards for parents of children aged 1–7. */
export type SparkAnswer = 'yes' | 'no' | 'not_sure';
export interface SparkCardView { uuid: string; icon: string; question: string; answer: SparkAnswer | null }
export interface SparkNoticed { icon: string; text: string; area: string; times: number }
export interface SparkCardsView { eligible: boolean; cards: SparkCardView[]; noticed: SparkNoticed[] }

/** Sprint 8C: careers in Explore. `match` is null in the starter set and for ages 1–7; `percent` only for The Studio (14+). */
export type CareerRoute = 'university' | 'uot' | 'tvet' | 'learnership' | 'apprenticeship' | 'short_course';
export interface CareerMatch {
  level: 'strong' | 'good' | 'possible';
  percent: number | null;
  why: { areas: { key: string; name: string; icon: string }[]; brightest: string | null; notes: string[] };
}
export interface CareerCard {
  slug: string; name: string; about: string; icon: string; area: string | null;
  demand: 'high' | null; nqf: { min: number; max: number } | null; saved: boolean; match: CareerMatch | null;
}
export interface CareerHelper { slug: string; name: string; icon: string; little: string }
export interface CareersOverview {
  world: 'little' | 'rising' | 'future'; starter: boolean; sharpen: boolean;
  matches: CareerCard[]; saved: CareerCard[]; helpers: CareerHelper[]; can_save: boolean;
}
export interface CareerPage extends CareerCard {
  day: string; skills: string[]; little: string;
  subjects: { name: string; need: 'required' | 'helpful' }[];
  paths: { route: CareerRoute; nqf: number; description: string; duration: string | null }[];
  areas: { key: string; name: string; icon: string; weight: number }[];
  ofo_code: string | null; sources: { label: string; url: string }[]; checked_at: string | null;
  /** Sprint 8D: the AI presenter video when ready, otherwise its checked script for read-aloud; null for 1–7 or before a script has passed. */
  video: { status: 'ready' | 'script'; url: string | null; poster: string | null; script: string; made_with_ai: true; duration: number | null } | null;
  can_save: boolean;
  /** Sprint 13A: published programmes verified by HQ against the university's prospectus. */
  where_to_study: StudyProgramme[];
  /** Sprint 13B: "Try a day in this job", when a simulation is published for the learner's world. */
  simulation: SimulationCard | null;
}

/** Sprint 14A: "My APS". */
export interface ApsMark { subject: string; name: string; current: number | null; target: number | null; level: number | null; target_level: number | null }
export interface ApsUniversity { slug: string; name: string; short_name: string | null; province: string | null; scale: 'levels' | 'levels_with_90' | 'percent'; subjects: number; life_orientation: 'exclude' | 'include' | 'half'; notes: string | null; rules_checked: string | null; aps: number | null; aps_target: number | null; complete: boolean }
export interface ApsCheck { status: 'meets' | 'close' | 'not_yet'; aps_needed: number | null; aps_short: number; aps: number; missing: { subjects: string[]; need: number; have: number | null }[] }
export interface ApsProgramme extends StudyProgramme { now: ApsCheck; target: ApsCheck | null }
export interface ApsReport { marks: ApsMark[]; has_target: boolean; universities: ApsUniversity[]; programmes: ApsProgramme[]; subjects: { code: string; name: string }[] }

/** Sprint 17A: Ask a Teacher. */
export interface TeacherCard {
  id: number; name: string; bio: string | null; subjects: { code: string; name: string }[]; grades: string[]; languages: string[]; province: string | null;
  hourly_rate: number; price_30: number; price_60: number; initials: string; lessons_taught?: number; next_free?: string | null;
  rating: TeacherRating; on_duty: boolean;
}
export interface TeacherDetail extends TeacherCard { slots: { '30': string[]; '60': string[] } }
export type LessonStatus = 'awaiting_parent' | 'confirmed' | 'completed' | 'released' | 'disputed' | 'refunded' | 'cancelled';
export interface LessonView {
  uuid: string; kind: 'lesson' | 'help_now' | 'mentoring'; can_review: boolean; focus?: string | null; notes?: SessionNotes | null; status: LessonStatus; starts_at: string; ends_at: string; minutes: number; subject: string; teacher: { id: number; name: string }; learner: { uuid: string; first_name: string };
  price_cents: number; note: string | null; lum_summary: string | null; paid: boolean; can_cancel: boolean; free_cancel: boolean; joinable_from: string; can_join: boolean; has_recording: boolean;
  dispute_until: string | null; disputed: boolean; cancel_reason: string | null;
}
/** Sprint 18A: verified ratings (the average shows from 3) and Help Now. */
export interface TeacherRating { average: number | null; count: number; reviews: { rating: number; comment: string; reply: string | null; by: string; when: string }[] }
export interface HelpRequestView { uuid: string; status: 'open' | 'matched' | 'expired' | 'cancelled'; subject: string; question: string; expires_at: string; lesson: LessonView | null }
export interface HelpNowHome { allowed: boolean; needs_parent_switch: boolean; price_cents: number; minutes: number; teachers_on_duty: number; subjects: { code: string; name: string }[]; wallet_cents: number; request: HelpRequestView | null }
export interface HelpOffer { uuid: string; subject: string; grade: string; first_name: string; question: string; lum_summary: string | null; expires_at: string; net_cents: number }
export interface TeacherDuty { on_duty: boolean; until: string | null; requests: HelpOffer[] }
export interface TeacherReview { id: number; rating: number; comment: string | null; reply: string | null; when: string }

/** Sprint 18B: exams (term tests, timed tests, matric mocks). */
export interface ExamSummary { uuid: string; kind: 'term' | 'timed' | 'mock'; title: string; status: 'in_progress' | 'paused' | 'done'; minutes: number; questions: number; marks_total: number; started_at: string; seconds_left: number; can_pause: boolean; percent: number | null; level: number | null; finished_at: string | null }
export interface ExamOptions { allowed: boolean; subjects: { code: string; name: string }[]; timed_minutes: number[]; term_minutes: number; papers: { id: number; title: string; minutes: number; marks: number; subject: string }[]; open: ExamSummary | null; history: ExamSummary[] }
export interface ExamResult {
  marks: number; total: number; percent: number; level: number; answered: number; questions: number; out_of_time: boolean;
  sections: { section: string; got: number; marks: number; percent: number }[];
  topics: { topic: string | null; title: string; got: number; marks: number; percent: number }[];
  review: { section: string; stem: string; marks: number; got: number; answered: boolean; memo: string[]; tip: string | null }[];
}
export type ExamQuestion = AssessmentQuestion & { section: string; marks: number };
export interface ExamView extends ExamSummary { question: ExamQuestion | null; result: ExamResult | null }

/** Sprint 18C: the revision planner. */
export interface ExamDate { id: number; subject: string; subject_code: string; label: string | null; date: string; days: number; source: 'learner' | 'school' }
export interface RevisionSession { uuid: string; date: string; minutes: number; round: 'first' | 'again' | 'last'; reason: string | null; status: 'planned' | 'done' | 'skipped'; topic: { uuid: string; title: string }; subject: string }
export interface RevisionView { exams: ExamDate[]; suggested: { subject: string; subject_code: string; date: string }[]; sessions: RevisionSession[]; today: RevisionSession[]; per_day: number }

/** Sprint 17C: what the live room needs to connect. */
export interface LessonRoomJoin { url: string; token: string; room: string; identity: string; recorded: boolean; ends_at: string }
export interface LessonLists { upcoming: LessonView[]; past: LessonView[] }
export interface AskTeacherHome { teachers: TeacherCard[]; lessons: LessonLists; wallet_cents: number; needs_parent: boolean }

/** Sprint 16A: the digital CV. */
export interface CvActivity { title: string; where: string | null; year: string | null; detail: string | null }
export type CvSection = 'school' | 'subjects' | 'marks' | 'strengths' | 'projects' | 'badges' | 'careers' | 'activities';
export interface CvEditable { display_name: string | null; headline: string | null; about: string | null; activities: CvActivity[]; contact_email: string | null; sections: Record<CvSection, boolean> }
export interface CvDocument {
  name: string; headline: string | null; about: string | null; contact_email: string | null; grade: string | null; school: string | null; language: string;
  subjects: { name: string; mark: number | null }[]; strengths: string[]; projects: { title: string; summary: string | null; skill: string; done: string | null }[];
  badges: string[]; careers: string[]; activities: CvActivity[]; milestones: { topics_mastered: number; challenges: number; learning_days: number }; updated: string;
}
export interface CvLink { id: number; hint: string; expires_at: string; active: boolean; views: number; last_viewed_at: string | null }
export interface CvView { cv: CvEditable; document: CvDocument; links: CvLink[]; can_edit: boolean; contact_allowed: boolean; sections: CvSection[]; link_days: number[] }

/** Sprint 15: bursaries. */
export interface BursaryItem {
  slug: string; name: string; provider: string; description: string | null; requirements: string | null;
  fields: string[]; provinces: string[] | null; levels: string[]; covers: string[];
  opens_on: string | null; closes_on: string | null; rolling: boolean; open: boolean; days_left: number | null;
  url: string | null; verified_at: string | null; stale: boolean; saved: boolean; for_you: boolean;
}
export interface BursarySearch {
  bursaries: BursaryItem[]; career_fields: string[];
  options: { fields: string[]; covers: string[]; provinces: Record<string, string>; deadlines: string[] };
}

/** Sprint 14B: the Grade 9 subject-choice guide. */
export interface SubjectGuideOptions { maths: { code: string; name: string }[]; electives: { code: string; name: string }[]; careers: { slug: string; name: string; icon: string; why: 'saved' | 'match' }[] }
export interface SubjectCombo { maths: string; electives: string[] }
export interface SubjectComboResult extends SubjectCombo {
  open: number; warnings: ('maths_lit' | 'tech_maths' | 'no_science')[];
  careers: { slug: string; name: string; status: 'open' | 'partly' | 'closed'; missing: string[]; partly: string[]; helpful: string[] }[];
}

/** Sprint 13B: career simulations. Personas, goals and scripted lines stay on the server. */
export interface SimulationCard { key: string; title: string; summary: string; minutes: number; career: string | null; finished: boolean; outfit: Record<string, string> }
export type SimulationScene =
  | { kind: 'narrate'; place: string; text: string }
  | { kind: 'decide'; place: string; text: string; options: string[] }
  | { kind: 'roleplay'; place: string; text: string; character: { name: string; role: string; icon: string }; opening: string; turns: number }
  | { kind: 'reflect'; place: string; text: string };
export interface SimulationView extends SimulationCard {
  scenes: SimulationScene[];
  /** The learner's avatar wearing the career outfit. */
  avatar: Record<string, unknown>;
  outfit_items: { key: string; name: string }[];
  can_play: boolean;
  /** Voice role-play needs the grown-up's voice permission (same as Lum AI). */
  voice: boolean;
}
export interface SimulationTurn { who: 'learner' | 'character'; text: string; at: string; goal?: boolean; helplines?: boolean }
export interface SimulationRunView { uuid: string; scene: number; choices: Record<string, number>; turns: Record<string, SimulationTurn[]>; finished: boolean }
export interface SimulationChoiceReply { feedback: string; best: boolean }
export interface SimulationSayReply { reply: string; goal_met: boolean; turns_left: number; done: boolean; blocked: boolean; helplines: boolean }
export interface SimulationFinishReply { earned: { key: string; name: string }[] }

/** Sprint 13A: a verified university programme and its admission requirements ("one of" groups). */
export interface StudyProgramme {
  id: number; name: string; faculty: string | null; qualification: 'degree' | 'extended_degree' | 'diploma' | 'higher_certificate';
  nqf_level: number | null; min_aps: number | null; aps_maths_lit: number | null; duration_years: number | null;
  source_url: string | null; requirements_year: number | null;
  institution: { slug: string; name: string; short_name: string | null; province: string | null };
  requirements: { code: string; name: string; min_level: number }[][];
  verified_at: string | null; stale: boolean;
}

/** Sprint 9: Skills Workbench. Scenes, parts and results use the shapes in `@lumora/core` workbench. */
export type ChallengeState = 'open' | 'locked' | 'passed';
export interface WorkbenchSkill {
  key: string; name: string; description: string; icon: string; colour: string; passed: number; total: number;
  levels: { number: number; name: string; challenges: { uuid: string; title: string; minutes: number; state: ChallengeState }[] }[];
}
export interface WorkbenchStepView { text: string; hint: string; check: Record<string, unknown> | null }
export interface WorkbenchPart { kind: 'pier' | 'beam' | 'block' | 'brace'; material: 'wood' | 'steel' | 'concrete' | 'stone'; length: number; depth: number; x: number; y: number; z?: number }
export interface WorkbenchCheck { key: string; passed: boolean; message: string; params: Record<string, string | number> }
export interface WorkbenchResult { passed: boolean; checks: WorkbenchCheck[]; stats: { parts: number; cost: number; height: number; spans: { from: number; to: number; carries: number }[]; trials?: number; results?: Record<string, number>[] } }
export interface ChallengeView {
  uuid: string; engine: 'build' | 'lab' | 'make' | 'code' | 'design' | 'venture'; title: string; brief: string; minutes: number;
  skill: { key: string; name: string; icon: string; colour: string }; level: { number: number; name: string };
  /** build: the grid scene; lab: {model, variables}. */
  scene: { width: number; height: number; depth?: number; ground: number[]; road?: number } & Record<string, unknown>;
  parts: { kind: WorkbenchPart['kind']; materials: WorkbenchPart['material'][]; lengths?: number[]; depths?: number[] }[];
  tests: Record<string, unknown>[]; steps: WorkbenchStepView[]; start: WorkbenchPart[] | LabDesignView | MakeDesignView;
  attempt: { uuid: string; design: WorkbenchPart[] | LabDesignView | MakeDesignView; result: WorkbenchResult | null; passed: boolean } | null;
  passed: boolean; next: string | null; can_build: boolean;
  /** Sprint 10B: the learner's Make & show evidence and its check status. */
  evidence: MakeEvidence[];
  /** Sprint 23A: why Lum can't give venture feedback now (null = it can; absent for other engines). */
  coach?: { reason: string; message: string } | null;
}
/** Sprint 23A: Lum's feedback on one venture step. */
export interface VentureFeedbackReply { available: boolean; reason: string | null; message: string | null; feedback: string | null; remaining: number | null }
export interface MakeEvidence { uuid: string; kind: 'photo' | 'video' | 'voice'; status: 'checking' | 'passed' | 'failed'; reason: string | null; url: string; poster: string | null; duration: number | null; transcript: string | null }
export interface MakeDesignView { evidence: string[]; reflection: string }
/** Sprint 10A: a lab attempt (outputs are always recomputed by the server). */
export interface LabDesignView { trials: { inputs: Record<string, number> }[]; answer: number | null }
export interface ChallengeTestReply { result: WorkbenchResult; passed: boolean; first_pass: boolean; celebrate?: Celebration[]; next: string | null }

/** A badge earned just now (Sprint 10C), shown once as a celebration. */
export interface Celebration { key: string; icon: string; title: { en: string; zu: string }; about: { en: string; zu: string }; item: { key: string; name: string } | null }

/** Portfolio v1 (Sprint 10C): what a learner has made and earned. */
export interface PortfolioProject {
  uuid: string;
  challenge: string;
  engine: 'build' | 'lab' | 'make' | 'code' | 'design' | 'venture';
  title: { en: string; zu?: string };
  summary: { en: string; zu?: string };
  skill: { key: string; icon: string };
  done_at: string | null;
  build?: { scene: unknown; design: unknown; stats: Record<string, unknown> | null };
  /** Sprint 23A: a venture plan. */
  venture?: { sections: string[]; plan: unknown };
  lab?: { model: string | null; variables: { key: string; label?: Record<string, string>; unit?: string }[]; results: Record<string, number>[]; question: Record<string, string> | null; answer: Record<string, string> | null };
  make?: { evidence: Omit<MakeEvidence, 'status' | 'reason'>[]; reflection: string | null };
  /** Sprint 19: the program, or the design. */
  code?: { kind: 'robot' | 'output'; program: string };
  design?: { artboard: { w: number; h: number; label: string } | null; doc: unknown };
}
export interface PortfolioBadge { key: string; icon: string; title: { en: string; zu: string }; about: { en: string; zu: string }; earned_at?: string }
export interface PortfolioView {
  projects: PortfolioProject[];
  badges: PortfolioBadge[];
  still_to_earn: PortfolioBadge[];
  avatar_items: { key: string; name: string }[];
  milestones: { topics_mastered: number; challenges: number; labs: number; makes: number; skills_complete: number; learning_days: number };
}

/** School Hub link for a learner (Sprint 10D). */
export interface SchoolLinkView {
  school: { school: string; class: string; grade: string | null; joined_at: string } | null;
  can_change: boolean;
  consent: { description: string; explanation: string };
}
export interface SchoolLookup { school: string; class: string; grade: string | null; learner_grade: string | null }

/** Early learning games (Sprint 11A). */
export interface GamesView {
  games: Record<'sounds' | 'counting' | 'shapes' | 'songs', { level: number; max: number; plays: number }>;
  world: WorldKey;
}
export interface GamePlayReply { level: number; previous: number; celebrate: Celebration[] }

/** Sprint 19C: a competition as a learner or parent sees it. */
export interface CompetitionView {
  uuid: string; title: string; brief: string; engine: 'design' | 'code'; prize: string; rules: string;
  opens_at: string; closes_at: string; age_from: number; age_to: number; grades: string[] | null;
  state: 'soon' | 'open' | 'judging' | 'results'; rubric: { key: string; label: string; weight: number }[];
  challenge: string | null; eligible: boolean;
  entry: { uuid: string; status: 'draft' | 'awaiting_parent' | 'submitted' | 'withdrawn'; submitted_at: string | null; award: CompetitionAward | null } | null;
  results: { award: CompetitionAward; first_name: string; grade: string }[] | null;
  sponsor?: { name: string; logo: string | null; website: string | null } | null;
}
export type CompetitionAward = 'winner' | 'runner_up' | 'third' | 'mention';

/** Sprint 20B: notes after a lesson or mentoring session. */
export interface SessionNotes { summary: string; next_steps: string | null; links: { type: 'career' | 'skill'; ref: string }[]; written_at: string }
export interface MentorCard {
  id: number; name: string; job_title: string | null; organisation: string | null; story: string | null; areas: { key: string; name: string }[]; careers: { slug: string; title: string }[];
  languages: string[]; province: string | null; volunteer: boolean; price_30: number; price_60: number; initials: string; rating: TeacherRating | null; next_free: string | null;
  match?: number; why_areas?: string[]; why_careers?: string[]; slots?: { '30': string[]; '60': string[] };
}
export interface MentorsHome { mentors: MentorCard[]; top_areas: { key: string; name: string }[]; sessions: { upcoming: LessonView[]; past: LessonView[] }; wallet_cents: number; per_week: number }

/** Sprint 21B: job shadowing and internships. */
export interface OpportunityListing {
  uuid: string; type: 'job_shadowing' | 'internship'; title: string; organisation: string; description: string | null; careers: { slug: string; title: string }[];
  min_age: number; max_age: number; grades: string[]; province: string | null; town: string | null; virtual: boolean; flexible: boolean; starts_on: string | null; ends_on: string | null;
  days: number | null; day_start: string | null; day_end: string | null; places: number | null; closes_on: string | null; bring: string | null; status: string;
  match?: number; why_careers?: string[]; application?: { uuid: string; status: ApplicationStatus } | null;
}
export type ApplicationStatus = 'awaiting_parent' | 'sent' | 'shortlisted' | 'offered' | 'accepted' | 'declined' | 'not_selected' | 'withdrawn';
export interface OpportunityApplicationView {
  uuid: string; status: ApplicationStatus; motivation: string; shared_cv: boolean; sent_at: string | null; host_note: string | null; listing: OpportunityListing;
  details: { address: string | null; supervisor: string | null; supervisor_title: string | null; work_phone: string | null; offer_note: string | null } | null;
}
export interface OpportunitiesHome { listings: OpportunityListing[]; applications: OpportunityApplicationView[] }

/** Sprint 22A: a Career Talk. */
export interface TalkView {
  uuid: string; title: string; about: string; speaker: { name: string; title: string | null; org: string | null }; careers: { slug: string; title: string }[];
  age_from: number; age_to: number; starts_at: string; minutes: number; state: 'live' | 'upcoming' | 'past' | 'cancelled'; full: boolean;
  registration: 'awaiting_parent' | 'registered' | 'cancelled' | null; recording: boolean; sponsor: { name: string; logo: string | null; website: string | null } | null;
}
export interface TalkQuestionView { id: number; text: string; first_name: string; status: 'pending' | 'approved' | 'answered' | 'rejected'; mine: boolean }

/** Sprint 23B: a parent's family plan (prices only on the website). */
export interface FamilyPlanView {
  plan: { id: number; plan: string; plan_name: string; seats: number; status: string; renews: boolean; period_end: string | null; gateway: string | null; price_display: string | null } | null;
  children: { uuid: string; first_name: string; on_plan: boolean; blocked: string | null; own_plan: string | null }[];
  offers: { plan: string; name: string; description: string; prices: Record<string, number> | null }[];
  gateways?: string[];
  gateway_modes?: Record<string, string>;
  prepaid_months?: number[];
  manage_on_web: boolean;
}

/** Sprint 24B: a parent's referral code and counts (never who joined). */
export interface ReferralView { code: string; link: string; changed: boolean; joined: number; rewarded: number; reward: string }
