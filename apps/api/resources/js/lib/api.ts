/**
 * Calls the Lumora API from the web portals with the session cookie
 * (Sanctum SPA mode). Laravel's XSRF cookie is sent back as a header.
 */

export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
        public errors: Record<string, string[]> = {},
        public data: Record<string, unknown> = {},
    ) {
        super(message);
    }

    get reason(): string | undefined {
        return typeof this.data.reason === 'string' ? this.data.reason : undefined;
    }

    /** The first error for a field, or the general message. */
    field(name: string): string | undefined {
        return this.errors[name]?.[0];
    }
}

function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

export async function api<T = Record<string, unknown>>(method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE', url: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Lumora-Client': 'web' };
    const token = xsrfToken();
    if (token) headers['X-XSRF-TOKEN'] = token;
    if (body !== undefined) headers['Content-Type'] = 'application/json';

    const response = await fetch(url, { method, headers, credentials: 'same-origin', body: body === undefined ? undefined : JSON.stringify(body) });
    const text = await response.text();
    const data = text ? (JSON.parse(text) as Record<string, unknown>) : {};

    if (!response.ok) {
        if (response.status === 401 && data.reason === 'idle_timeout') window.location.assign('/sign-in');
        const errors = (data.errors as Record<string, string[]>) ?? {};
        const message = typeof data.message === 'string' ? data.message : 'Something went wrong. Please try again.';
        throw new ApiError(message, response.status, errors, data);
    }

    return data as T;
}

/** A friendly message for any thrown error. */
export function messageOf(error: unknown, field?: string): string {
    if (error instanceof ApiError) return (field && error.field(field)) || Object.values(error.errors)[0]?.[0] || error.message;
    return 'We could not reach Lumora. Check your connection and try again.';
}

export interface OtpChallenge {
    challenge_id: string;
    channel: 'whatsapp' | 'sms' | 'email';
    destination_masked: string;
    resend_after: number;
    sms_fallback_after: number | null;
    expires_at: string;
    code_length: number;
}

export type OtpPurpose = 'sign_up' | 'sign_in' | 'reset_password';

export const otp = {
    request: (destination: string, purpose: OtpPurpose, channel?: 'sms' | 'whatsapp') =>
        api<OtpChallenge>('POST', '/api/v1/auth/otp/request', { destination, purpose, channel }),
    resend: (challengeId: string, channel?: 'sms' | 'whatsapp') => api<OtpChallenge>('POST', '/api/v1/auth/otp/resend', { challenge_id: challengeId, channel }),
    verify: (challengeId: string, code: string) =>
        api<{ verification_token: string }>('POST', '/api/v1/auth/otp/verify', { challenge_id: challengeId, code }),
};

export interface Learner {
    uuid: string;
    first_name: string;
    display_name: string;
    date_of_birth: string;
    age: number;
    world: { key: 'little' | 'rising' | 'future'; band: string; name: string; from: number; to: number };
    grade: { code: string; name: string } | null;
    home_language: string;
    avatar: Record<string, unknown> | null;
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

export interface Grade {
    code: string;
    name: string;
    typical_age: number;
}
