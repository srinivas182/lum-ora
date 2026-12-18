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
  first_name: string;
  display_name: string;
  date_of_birth: string;
  age: number;
  world: LearnerWorld;
  grade: { code: string; name: string } | null;
  home_language: string;
  avatar: Record<string, unknown> | null;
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
}

export interface Plan {
  key: PlanKey;
  name: string;
  description: string;
  price_cents: number;
  price_display: string;
  interval: 'month';
  is_free: boolean;
  features: PlanFeature[];
}
