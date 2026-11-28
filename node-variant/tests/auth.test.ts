import request from 'supertest';
import type { Express } from 'express';
import type pg from 'pg';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { loadFixtures, makeApp, makePool, token } from './fixtures.js';

let db: pg.Pool;
let app: Express;

beforeAll(async () => {
  db = makePool();
  await loadFixtures(db);
  app = makeApp(db);
});
afterAll(async () => {
  await db.end();
});

const b64 = (o: object): string => Buffer.from(JSON.stringify(o)).toString('base64url');
const expectEnvelope = (res: request.Response, status: number, code: string): void => {
  expect(res.status).toBe(status);
  expect(res.body).toMatchObject({ error: { code, message: expect.any(String) as unknown, request_id: res.headers['x-request-id'] } });
};

describe('authentication', () => {
  it('rejects a request without a token', async () => {
    const res = await request(app).get('/api/tasks');
    expectEnvelope(res, 401, 'token_missing');
    expect(res.headers['www-authenticate']).toContain('Bearer');
  });

  it('rejects a header that is not a Bearer token', async () => {
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', 'Basic abc'), 401, 'token_missing');
  });

  it('rejects garbage', async () => {
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', 'Bearer not.a.jwt'), 401, 'token_invalid');
  });

  it('reports an expired token as token_expired', async () => {
    const expired = await token(2, 'user', { exp: Math.floor(Date.now() / 1000) - 3600 });
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${expired}`), 401, 'token_expired');
  });

  it('rejects a token signed with another secret', async () => {
    const forged = await token(1, 'admin', { secret: 'another-secret-another-secret-another-1' });
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${forged}`), 401, 'token_invalid');
  });

  it('rejects a token signed with another HMAC algorithm (alg is pinned to HS256)', async () => {
    const hs512 = await token(2, 'user', { alg: 'HS512' });
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${hs512}`), 401, 'token_invalid');
  });

  it('rejects alg none', async () => {
    const exp = Math.floor(Date.now() / 1000) + 900;
    const none = `${b64({ alg: 'none', typ: 'JWT' })}.${b64({ sub: '1', role: 'admin', iss: 'task-manager-api', aud: 'task-manager-web', exp })}.`;
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${none}`), 401, 'token_invalid');
  });

  it('rejects the wrong audience and the wrong issuer', async () => {
    for (const bad of [{ aud: 'someone-else' }, { iss: 'someone-else' }]) {
      const t = await token(2, 'user', bad);
      expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${t}`), 401, 'token_invalid');
    }
  });

  it('rejects a token whose claims have the wrong shape', async () => {
    const t = await token(0, 'user');
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${t}`), 401, 'token_invalid');
    const role = await token(2, 'root' as 'user');
    expectEnvelope(await request(app).get('/api/tasks').set('Authorization', `Bearer ${role}`), 401, 'token_invalid');
  });

  it('protects the single-task route too', async () => {
    expectEnvelope(await request(app).get('/api/tasks/1'), 401, 'token_missing');
  });
});

describe('health and routing', () => {
  it('answers GET /api/health without authentication', async () => {
    const res = await request(app).get('/api/health');
    expect(res.status).toBe(200);
    expect(res.body).toMatchObject({ data: { status: 'ok', checks: { database: 'ok' } } });
    expect(res.headers['cache-control']).toBe('no-store');
  });

  it('answers 503 when the database is down', async () => {
    const dead = makeApp(new (await import('pg')).default.Pool({ connectionString: 'postgres://x:y@127.0.0.1:1/none', connectionTimeoutMillis: 500 }));
    expectEnvelope(await request(dead).get('/api/health'), 503, 'service_unavailable');
    const t = await token(2, 'user');
    expectEnvelope(await request(dead).get('/api/tasks').set('Authorization', `Bearer ${t}`), 503, 'service_unavailable');
  });

  it('answers unknown paths with the 404 envelope and wrong verbs with 405', async () => {
    expectEnvelope(await request(app).get('/api/nothing'), 404, 'not_found');
    const res = await request(app).post('/api/health');
    expectEnvelope(res, 405, 'method_not_allowed');
    expect(res.headers['allow']).toBe('GET, HEAD');
  });

  it('echoes a valid client request id and replaces an invalid one', async () => {
    expect((await request(app).get('/api/health').set('X-Request-Id', 'abc-12345678')).headers['x-request-id']).toBe('abc-12345678');
    expect((await request(app).get('/api/health').set('X-Request-Id', 'bad id!')).headers['x-request-id']).toMatch(/^[0-9a-f]{16}$/);
  });
});
