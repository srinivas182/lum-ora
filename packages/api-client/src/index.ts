/**
 * Typed client for the Lumora API, shared by the website (apps/api, Inertia)
 * and the mobile app (apps/learner, Expo). Both codebases call the same
 * endpoints with the same types, so an API change is a type error in both.
 *
 * The website calls with its session cookie (Sanctum SPA mode, XSRF header);
 * the mobile app calls with a bearer token.
 */

export * from './types';

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors: Record<string, string[]> = {},
    public data: Record<string, unknown> = {},
  ) {
    super(message);
  }

  /** Stable machine reason from the API, e.g. "invalid_code", "account_exists", "consent_required". */
  get reason(): string | undefined {
    return typeof this.data.reason === 'string' ? this.data.reason : undefined;
  }

  /** The first validation error for a field. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

export const NETWORK_ERROR = 'We could not reach Lumora. Check your connection and try again.';

/** A friendly message for anything a request can throw. */
export function messageOf(error: unknown, field?: string): string {
  if (error instanceof ApiError) {
    return (field && error.field(field)) || Object.values(error.errors)[0]?.[0] || error.message;
  }
  return 'Something went wrong. Please try again.';
}

export type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface ClientOptions {
  /** Prefix for every path: '' on the website (paths are absolute), 'https://…/api/v1' in the app. */
  baseUrl: string;
  /** "web" or "app": sent as X-Lumora-Client so consent records note where a choice was made. */
  client: 'web' | 'app';
  /** Extra headers per request (the website adds X-XSRF-TOKEN). */
  headers?: () => Record<string, string>;
  credentials?: 'same-origin' | 'include' | 'omit';
  /** Called before throwing on 401 (e.g. send the person to sign-in after an idle timeout). */
  onUnauthorized?: (data: Record<string, unknown>) => void;
  fetch?: typeof fetch;
}

export type Request = <T = Record<string, unknown>>(method: Method, path: string, body?: unknown, token?: string | null) => Promise<T>;

export function createClient(options: ClientOptions): Request {
  const doFetch = options.fetch ?? ((...args: Parameters<typeof fetch>) => fetch(...args));

  return async function request<T>(method: Method, path: string, body?: unknown, token?: string | null): Promise<T> {
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-Lumora-Client': options.client,
      ...(options.headers?.() ?? {}),
    };
    // FormData (photo and voice uploads) sets its own multipart boundary.
    const multipart = typeof FormData !== 'undefined' && body instanceof FormData;
    if (body !== undefined && !multipart) headers['Content-Type'] = 'application/json';
    if (token) headers.Authorization = `Bearer ${token}`;

    let response: Response;
    try {
      response = await doFetch(`${options.baseUrl}${path}`, {
        method,
        headers,
        credentials: options.credentials,
        body: body === undefined ? undefined : multipart ? (body as FormData) : JSON.stringify(body),
      });
    } catch {
      throw new ApiError(NETWORK_ERROR, 0);
    }

    const text = await response.text();
    let data: Record<string, unknown> = {};
    try {
      data = text ? (JSON.parse(text) as Record<string, unknown>) : {};
    } catch {
      data = {};
    }

    if (!response.ok) {
      if (response.status === 401) options.onUnauthorized?.(data);
      const message = typeof data.message === 'string' ? data.message : 'Something went wrong. Please try again.';
      throw new ApiError(message, response.status, (data.errors as Record<string, string[]>) ?? {}, data);
    }

    return data as T;
  };
}
