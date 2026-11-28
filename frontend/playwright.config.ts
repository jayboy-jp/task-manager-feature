import { defineConfig } from '@playwright/test';

/**
 * Smoke suite against a running stack (`docker compose up`), not against MSW.
 *   E2E_BASE_URL     the web origin (default http://localhost:8080)
 *   E2E_MAILPIT_URL  Mailpit's web UI (default http://localhost:8025), used by the password-reset test
 * Uses the system Chrome (no browser download) and one worker: the tests share one database.
 */
export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  timeout: 45_000,
  expect: { timeout: 10_000 },
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8080',
    channel: 'chrome',
    trace: 'off',
    screenshot: 'off',
    video: 'off',
  },
});
