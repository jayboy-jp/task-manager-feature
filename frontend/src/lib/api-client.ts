import { API_BASE } from '@/lib/constants';
import { appEvents } from '@/lib/events';
import type { AuthSession, Envelope, ErrorCode } from '@/lib/types';

/** Any non-2xx answer, or a network failure (`status` 0, `code` "network_error"). Mirrors the API's error envelope. */
export class ApiError extends Error {
  readonly status: number;
  readonly code: ErrorCode | 'network_error' | 'unknown';
  readonly fields?: Record<string, string[]>;
  readonly requestId?: string;
  /** Seconds, from the `Retry-After` header of a 429. */
  readonly retryAfter?: number;

  constructor(init: {
    status: number;
    code: ApiError['code'];
    message: string;
    fields?: Record<string, string[]>;
    requestId?: string;
    retryAfter?: number;
  }) {
    super(init.message);
    this.name = 'ApiError';
    this.status = init.status;
    this.code = init.code;
    this.fields = init.fields;
    this.requestId = init.requestId;
    this.retryAfter = init.retryAfter;
  }
}

type Params = Record<string, string | number | boolean | null | undefined>;

export interface RequestOptions {
  params?: Params;
  signal?: AbortSignal;
}

// --- session state ---------------------------------------------------------------------------------------------
// The access token lives in memory only (never localStorage): an XSS cannot read it after a reload, and the
// httpOnly refresh cookie restores the session.
let accessToken: string | null = null;
let onSessionLost: () => void = () => undefined;

export function getAccessToken(): string | null {
  return accessToken;
}

export function setAccessToken(token: string | null): void {
  accessToken = token;
}

/** The auth context registers what happens when the session can no longer be refreshed. */
export function setSessionLostHandler(handler: () => void): void {
  onSessionLost = handler;
}

// --- low level -------------------------------------------------------------------------------------------------
const AUTH_PATHS_WITHOUT_REFRESH = new Set([
  '/auth/login',
  '/auth/register',
  '/auth/refresh',
  '/auth/logout',
  '/auth/forgot-password',
  '/auth/reset-password',
]);

function buildUrl(path: string, params?: Params): string {
  const url = new URL(`${API_BASE}${path}`, window.location.origin);
  for (const [key, value] of Object.entries(params ?? {})) {
    if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value));
  }
  return url.toString();
}

async function toApiError(response: Response): Promise<ApiError> {
  const retryHeader = Number(response.headers.get('Retry-After'));
  const retryAfter = Number.isFinite(retryHeader) && retryHeader > 0 ? retryHeader : undefined;
  let body: {
    error?: { code?: ErrorCode; message?: string; fields?: Record<string, string[]>; request_id?: string };
  } | null = null;
  try {
    body = await response.json();
  } catch {
    // A proxy error page or an empty body: fall through to the generic error below.
  }
  return new ApiError({
    status: response.status,
    code: body?.error?.code ?? 'unknown',
    message: body?.error?.message ?? `Request failed with status ${response.status}`,
    fields: body?.error?.fields,
    requestId: body?.error?.request_id ?? response.headers.get('X-Request-Id') ?? undefined,
    retryAfter,
  });
}

async function send(method: string, path: string, body: unknown, options: RequestOptions): Promise<Response> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-Timezone': Intl.DateTimeFormat().resolvedOptions().timeZone,
  };
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  try {
    const response = await fetch(buildUrl(path, options.params), {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'same-origin',
      signal: options.signal,
    });
    appEvents.emit('api:reachable', true);
    return response;
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error;
    appEvents.emit('api:reachable', false);
    throw new ApiError({ status: 0, code: 'network_error', message: "Can't reach the server." });
  }
}

// --- refresh (single flight) -----------------------------------------------------------------------------------
let refreshInFlight: Promise<AuthSession> | null = null;

/**
 * Exchanges the refresh cookie for a new access token. At most one call is in flight: concurrent callers (a burst
 * of 401s, React StrictMode's double effect) share the same promise, so the rotating cookie is not spent twice.
 */
export function refreshSession(): Promise<AuthSession> {
  refreshInFlight ??= (async () => {
    try {
      const response = await send('POST', '/auth/refresh', undefined, {});
      if (!response.ok) throw await toApiError(response);
      const session = ((await response.json()) as Envelope<AuthSession>).data;
      accessToken = session.access_token;
      return session;
    } finally {
      refreshInFlight = null;
    }
  })();
  return refreshInFlight;
}

async function request<T, M>(method: string, path: string, body: unknown, options: RequestOptions) {
  let response = await send(method, path, body, options);

  if (response.status === 401 && !AUTH_PATHS_WITHOUT_REFRESH.has(path)) {
    const failure = await toApiError(response.clone());
    if (failure.code === 'token_expired' || failure.code === 'token_invalid') {
      try {
        await refreshSession();
      } catch {
        accessToken = null;
        onSessionLost();
        throw failure;
      }
      response = await send(method, path, body, options); // retried exactly once
    }
  }

  if (!response.ok) throw await toApiError(response);
  if (response.status === 204) return { data: undefined as T, meta: undefined as M };
  const json = (await response.json()) as Partial<Envelope<T, M>>;
  return { data: json.data as T, meta: json.meta as M };
}

export const api = {
  get: <T, M = unknown>(path: string, options: RequestOptions = {}) =>
    request<T, M>('GET', path, undefined, options),
  post: <T, M = unknown>(path: string, body?: unknown, options: RequestOptions = {}) =>
    request<T, M>('POST', path, body, options),
  put: <T, M = unknown>(path: string, body?: unknown, options: RequestOptions = {}) =>
    request<T, M>('PUT', path, body, options),
  patch: <T, M = unknown>(path: string, body?: unknown, options: RequestOptions = {}) =>
    request<T, M>('PATCH', path, body, options),
  delete: async (path: string, options: RequestOptions = {}): Promise<void> => {
    await request<void, undefined>('DELETE', path, undefined, options);
  },
};
