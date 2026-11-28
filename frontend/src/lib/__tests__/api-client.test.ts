import { http, HttpResponse } from 'msw';
import {
  api,
  ApiError,
  getAccessToken,
  refreshSession,
  setAccessToken,
  setSessionLostHandler,
} from '@/lib/api-client';
import { server } from '@/test/mocks/server';

const session = (token: string) => ({
  data: { access_token: token, token_type: 'Bearer', expires_in: 900, user: { id: 1 } },
});
const expired = () =>
  HttpResponse.json(
    { error: { code: 'token_expired', message: 'Expired', request_id: 'r1' } },
    { status: 401 },
  );

describe('api client', () => {
  it('returns the {data, meta} envelope and sends the standard headers', async () => {
    let seen: Headers | undefined;
    setAccessToken('abc');
    server.use(
      http.get('/api/tasks', ({ request }) => {
        seen = request.headers;
        return HttpResponse.json({ data: [{ id: 1 }], meta: { total: 1 } });
      }),
    );

    const result = await api.get<{ id: number }[], { total: number }>('/tasks', {
      params: { page: 2, q: '', skip: undefined },
    });

    expect(result).toEqual({ data: [{ id: 1 }], meta: { total: 1 } });
    expect(seen?.get('Authorization')).toBe('Bearer abc');
    expect(seen?.get('X-Requested-With')).toBe('XMLHttpRequest');
    expect(seen?.get('X-Timezone')).toBe(Intl.DateTimeFormat().resolvedOptions().timeZone);
  });

  it('drops empty and undefined query params', async () => {
    let url = '';
    server.use(
      http.get('/api/tasks', ({ request }) => {
        url = request.url;
        return HttpResponse.json({ data: [] });
      }),
    );
    await api.get('/tasks', { params: { page: 2, q: '', skip: undefined, none: null } });
    expect(new URL(url).search).toBe('?page=2');
  });

  it('sends JSON bodies with a content type', async () => {
    let body: unknown;
    let type: string | null = null;
    server.use(
      http.post('/api/tasks', async ({ request }) => {
        type = request.headers.get('Content-Type');
        body = await request.json();
        return HttpResponse.json({ data: { id: 5 } }, { status: 201 });
      }),
    );
    await api.post('/tasks', { title: 'Milk' });
    expect(body).toEqual({ title: 'Milk' });
    expect(type).toBe('application/json');
  });

  it('resolves 204 responses to undefined data', async () => {
    server.use(http.delete('/api/tasks/1', () => new HttpResponse(null, { status: 204 })));
    await expect(api.delete('/tasks/1')).resolves.toBeUndefined();
    server.use(http.post('/api/auth/logout', () => new HttpResponse(null, { status: 204 })));
    await expect(api.post('/auth/logout')).resolves.toEqual({ data: undefined, meta: undefined });
  });

  it('normalises error envelopes into ApiError (fields, request id)', async () => {
    server.use(
      http.post('/api/tasks', () =>
        HttpResponse.json(
          {
            error: {
              code: 'validation_failed',
              message: 'Invalid',
              fields: { title: ['Required'] },
              request_id: 'req-9',
            },
          },
          { status: 422 },
        ),
      ),
    );
    const error = await api.post('/tasks', {}).catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({
      status: 422,
      code: 'validation_failed',
      fields: { title: ['Required'] },
      requestId: 'req-9',
    });
  });

  it('exposes Retry-After (seconds) on 429', async () => {
    server.use(
      http.post('/api/auth/login', () =>
        HttpResponse.json(
          { error: { code: 'too_many_requests', message: 'Slow down', request_id: 'r' } },
          { status: 429, headers: { 'Retry-After': '240' } },
        ),
      ),
    );
    await expect(api.post('/auth/login', {})).rejects.toMatchObject({ status: 429, retryAfter: 240 });
  });

  it('maps a non-JSON failure (proxy error page) to a generic ApiError', async () => {
    server.use(http.get('/api/tasks', () => new HttpResponse('<html>Bad gateway</html>', { status: 502 })));
    await expect(api.get('/tasks')).rejects.toMatchObject({ status: 502, code: 'unknown' });
  });

  it('turns a network failure into ApiError status 0', async () => {
    server.use(http.get('/api/tasks', () => HttpResponse.error()));
    await expect(api.get('/tasks')).rejects.toMatchObject({ status: 0, code: 'network_error' });
  });

  describe('token refresh', () => {
    it('refreshes once on 401 token_expired and retries the original request exactly once', async () => {
      let attempts = 0;
      let refreshes = 0;
      setAccessToken('old');
      server.use(
        http.get('/api/tasks', ({ request }) => {
          attempts += 1;
          return request.headers.get('Authorization') === 'Bearer fresh'
            ? HttpResponse.json({ data: ['ok'] })
            : expired();
        }),
        http.post('/api/auth/refresh', () => {
          refreshes += 1;
          return HttpResponse.json(session('fresh'));
        }),
      );

      await expect(api.get('/tasks')).resolves.toMatchObject({ data: ['ok'] });
      expect(attempts).toBe(2);
      expect(refreshes).toBe(1);
      expect(getAccessToken()).toBe('fresh');
    });

    it('shares one refresh between concurrent 401s (single flight)', async () => {
      let refreshes = 0;
      setAccessToken('old');
      server.use(
        http.get('/api/tasks', ({ request }) =>
          request.headers.get('Authorization') === 'Bearer fresh'
            ? HttpResponse.json({ data: [] })
            : expired(),
        ),
        http.get('/api/tasks/stats', ({ request }) =>
          request.headers.get('Authorization') === 'Bearer fresh'
            ? HttpResponse.json({ data: {} })
            : expired(),
        ),
        http.post('/api/auth/refresh', async () => {
          refreshes += 1;
          await new Promise((resolve) => setTimeout(resolve, 30));
          return HttpResponse.json(session('fresh'));
        }),
      );

      await Promise.all([api.get('/tasks'), api.get('/tasks/stats'), refreshSession()]);
      expect(refreshes).toBe(1);
    });

    it('does not retry a second time when the retried request is rejected again', async () => {
      let attempts = 0;
      setAccessToken('old');
      server.use(
        http.get('/api/tasks', () => {
          attempts += 1;
          return expired();
        }),
        http.post('/api/auth/refresh', () => HttpResponse.json(session('still-bad'))),
      );
      await expect(api.get('/tasks')).rejects.toMatchObject({ status: 401, code: 'token_expired' });
      expect(attempts).toBe(2);
    });

    it('clears the token and signals session loss when the refresh fails', async () => {
      const lost = vi.fn();
      setSessionLostHandler(lost);
      setAccessToken('old');
      server.use(
        http.get('/api/tasks', () => expired()),
        http.post('/api/auth/refresh', () =>
          HttpResponse.json(
            { error: { code: 'token_invalid', message: 'Revoked', request_id: 'r' } },
            { status: 401 },
          ),
        ),
      );

      await expect(api.get('/tasks')).rejects.toMatchObject({ status: 401, code: 'token_expired' });
      expect(lost).toHaveBeenCalledOnce();
      expect(getAccessToken()).toBeNull();
      setSessionLostHandler(() => undefined);
    });

    it('does not try to refresh for login failures or token_missing', async () => {
      let refreshes = 0;
      server.use(
        http.post('/api/auth/refresh', () => {
          refreshes += 1;
          return HttpResponse.json(session('x'));
        }),
        http.post('/api/auth/login', () =>
          HttpResponse.json(
            { error: { code: 'invalid_credentials', message: 'No', request_id: 'r' } },
            { status: 401 },
          ),
        ),
        http.get('/api/tasks', () =>
          HttpResponse.json(
            { error: { code: 'token_missing', message: 'No token', request_id: 'r' } },
            { status: 401 },
          ),
        ),
      );
      await expect(api.post('/auth/login', {})).rejects.toMatchObject({ code: 'invalid_credentials' });
      await expect(api.get('/tasks')).rejects.toMatchObject({ code: 'token_missing' });
      expect(refreshes).toBe(0);
    });
  });
});
