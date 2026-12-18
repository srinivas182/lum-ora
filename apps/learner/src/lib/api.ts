/**
 * Lumora API client for the learner app. Sends the app token and
 * "X-Lumora-Client: app" (consent records note where a choice was made).
 */

export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8090').replace(/\/$/, '');

export class ApiError extends Error {
  constructor(message: string, public status: number, public errors: Record<string, string[]> = {}, public data: Record<string, unknown> = {}) {
    super(message);
  }

  get reason(): string | undefined {
    return typeof this.data.reason === 'string' ? this.data.reason : undefined;
  }

  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

export async function request<T = Record<string, unknown>>(method: 'GET' | 'POST' | 'PATCH' | 'DELETE', path: string, body?: unknown, token?: string | null): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Lumora-Client': 'app' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(`${API_URL}/api/v1${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch {
    throw new ApiError('We could not reach Lumora. Check your connection and try again.', 0);
  }

  const text = await response.text();
  const data = text ? (JSON.parse(text) as Record<string, unknown>) : {};
  if (!response.ok) {
    const message = typeof data.message === 'string' ? data.message : 'Something went wrong. Please try again.';
    throw new ApiError(message, response.status, (data.errors as Record<string, string[]>) ?? {}, data);
  }
  return data as T;
}

export function messageOf(error: unknown, field?: string): string {
  if (error instanceof ApiError) return (field && error.field(field)) || Object.values(error.errors)[0]?.[0] || error.message;
  return 'Something went wrong. Please try again.';
}

export type WorldKey = 'little' | 'rising' | 'future';

export interface Learner {
  uuid: string;
  first_name: string;
  display_name: string;
  date_of_birth: string;
  age: number;
  world: { key: WorldKey; band: string; name: string };
  grade: { code: string; name: string } | null;
  home_language: string;
  has_own_login: boolean;
  can_have_own_login: boolean;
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
  code_length: number;
}

export interface Grade {
  code: string;
  name: string;
  typical_age?: number;
}
