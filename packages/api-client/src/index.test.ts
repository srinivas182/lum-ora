import { describe, expect, it, vi } from 'vitest';
import { ApiError, createClient, messageOf, NETWORK_ERROR } from './index';

const respond = (status: number, body: unknown) => vi.fn(async () => new Response(JSON.stringify(body), { status }));

describe('createClient', () => {
  it('sends JSON, the client name and a bearer token', async () => {
    const fetch = respond(200, { ok: true });
    const request = createClient({ baseUrl: 'https://api.test/api/v1', client: 'app', fetch });

    await expect(request('POST', '/auth/login', { a: 1 }, 'tok')).resolves.toEqual({ ok: true });
    const [url, init] = fetch.mock.calls[0] as unknown as [string, RequestInit];
    const headers = init.headers as Record<string, string>;
    expect(url).toBe('https://api.test/api/v1/auth/login');
    expect(headers.Authorization).toBe('Bearer tok');
    expect(headers['X-Lumora-Client']).toBe('app');
    expect(init.body).toBe('{"a":1}');
  });

  it('adds per-request headers such as the XSRF token on the website', async () => {
    const fetch = respond(200, {});
    await createClient({ baseUrl: '', client: 'web', headers: () => ({ 'X-XSRF-TOKEN': 'x' }), fetch })('GET', '/api/v1/learners');
    expect((fetch.mock.calls[0] as unknown as [string, RequestInit])[1].headers).toMatchObject({ 'X-XSRF-TOKEN': 'x', 'X-Lumora-Client': 'web' });
  });

  it('turns validation errors into an ApiError with fields and reason', async () => {
    const request = createClient({ baseUrl: '', client: 'web', fetch: respond(422, { message: 'Bad', reason: 'invalid_code', errors: { code: ['That code is not right.'] } }) });
    const error = await request('POST', '/x').catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).reason).toBe('invalid_code');
    expect(messageOf(error, 'code')).toBe('That code is not right.');
  });

  it('reports network failures and 401s', async () => {
    const offline = createClient({ baseUrl: '', client: 'app', fetch: vi.fn(async () => { throw new TypeError('offline'); }) });
    await expect(offline('GET', '/x')).rejects.toMatchObject({ status: 0, message: NETWORK_ERROR });

    const onUnauthorized = vi.fn();
    const expired = createClient({ baseUrl: '', client: 'web', onUnauthorized, fetch: respond(401, { reason: 'idle_timeout' }) });
    await expect(expired('GET', '/x')).rejects.toBeInstanceOf(ApiError);
    expect(onUnauthorized).toHaveBeenCalledWith({ reason: 'idle_timeout' });
  });
});

describe('uploads', () => {
  it('sends FormData as multipart without a JSON content type', async () => {
    const fetch = respond(201, { data: { ok: true } });
    const request = createClient({ baseUrl: 'https://api.test', client: 'app', fetch });
    const form = new FormData();
    form.append('text', 'hi');
    await request('POST', '/x', form, 'tok');
    const init = (fetch.mock.calls[0] as unknown as [string, RequestInit])[1];
    expect(init.body).toBe(form);
    expect((init.headers as Record<string, string>)['Content-Type']).toBeUndefined();
  });
});
