// Visual QA: builds the SPA in mock mode (in-browser API, no backend) into a temp folder, serves it with
// `vite preview`, drives one headless Chrome through the main screens (dark first, a few light and phone shots, two hover
// states and one mid-way capture of the theme wipe) and writes PNGs to .screenshots/.
// Usage: npm run shots   (build first, browser second, so the two memory peaks never overlap)
import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright';

const PORT = 4179;
const BASE = `http://localhost:${PORT}`;
const OUT = new URL('../.screenshots/', import.meta.url).pathname;
const outDir = mkdtempSync(join(tmpdir(), 'taskflow-shots-'));
const env = { ...process.env, VITE_USE_MOCKS: 'true', NODE_OPTIONS: '--max-old-space-size=768' };

/** [file name, path, viewport, theme, who is signed in (null: signed out), optional selector to hover first, or {x, y} to park the mouse on] */
const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 390, height: 844 };
const SHOTS = [
  // Dark is the default look, so it gets every screen.
  ['login', '/login', DESKTOP, 'dark', null],
  ['register', '/register', DESKTOP, 'dark', null],
  ['dashboard', '/dashboard', DESKTOP, 'dark', 'user'],
  ['tasks', '/tasks', DESKTOP, 'dark', 'user'],
  ['tasks-board', '/tasks?view=board', DESKTOP, 'dark', 'user'],
  ['tasks-new', '/tasks/new', DESKTOP, 'dark', 'user'],
  ['admin-users', '/admin/users', DESKTOP, 'dark', 'admin'],
  ['admin-audit', '/admin/audit-log', DESKTOP, 'dark', 'admin'],
  ['profile', '/profile', DESKTOP, 'dark', 'user'],
  ['light-login', '/login', DESKTOP, 'light', null],
  ['light-dashboard', '/dashboard', DESKTOP, 'light', 'user'],
  ['light-tasks', '/tasks', DESKTOP, 'light', 'user'],
  ['mobile-login', '/login', PHONE, 'dark', null],
  ['mobile-dashboard', '/dashboard', PHONE, 'dark', 'user'],
  ['mobile-tasks', '/tasks', PHONE, 'dark', 'user'],
  // Hover states.
  ['hover-new-task', '/tasks', DESKTOP, 'dark', 'user', 'button[aria-label="New task"]'],
  // Decorative cursor ring: mouse parked over content, over the card on the auth screen, over the New task button.
  ['cursor-dark-dashboard', '/dashboard', DESKTOP, 'dark', 'user', { x: 700, y: 420 }],
  ['cursor-light-dashboard', '/dashboard', DESKTOP, 'light', 'user', { x: 700, y: 420 }],
  ['cursor-light-new-task', '/tasks', DESKTOP, 'light', 'user', 'button[aria-label="New task"]'],
  ['cursor-dark-login', '/login', DESKTOP, 'dark', null, { x: 720, y: 450 }],
  ['cursor-light-login', '/login', DESKTOP, 'light', null, { x: 720, y: 450 }],
  ['hover-row', '/tasks', DESKTOP, 'dark', 'user', 'tbody tr:nth-child(2)'],
];

function build() {
  const result = spawnSync('node_modules/.bin/vite', ['build', '--outDir', outDir, '--emptyOutDir'], {
    env,
    stdio: 'inherit',
  });
  if (result.status !== 0) throw new Error('vite build failed');
}

/** One capture in the middle of the dark-to-light curtain wipe: motion is NOT reduced here, or the wipe is skipped. */
async function captureThemeWipe(browser) {
  const context = await browser.newContext({
    viewport: DESKTOP,
    reducedMotion: 'no-preference',
    serviceWorkers: 'allow',
  });
  const page = await context.newPage();
  await page.addInitScript(() => localStorage.setItem('tf-theme', 'dark'));
  await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.evaluate(() => window.__mockLogin('user')),
  ]);
  await page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle' });
  await page.waitForTimeout(800);
  await page.getByRole('button', { name: /^Theme:/ }).click();
  await page.mouse.move(720, 450, { steps: 3 }); // the ring has to stay live and visible above the wipe
  await page.waitForTimeout(350);
  await page.screenshot({ path: `${OUT}toggle-midway.png` });
  console.log('captured toggle-midway');
  await context.close();
}

async function capture() {
  // Run the vite binary directly: killing an `npx` wrapper would leave the server running.
  const preview = spawn(
    'node_modules/.bin/vite',
    ['preview', '--outDir', outDir, '--port', String(PORT), '--strictPort'],
    {
      env,
      stdio: 'ignore',
    },
  );
  try {
    for (let i = 0; i < 60; i++) {
      try {
        if ((await fetch(BASE)).ok) break;
      } catch {
        // not listening yet
      }
      await new Promise((resolve) => setTimeout(resolve, 250));
    }
    mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    try {
      for (const [name, path, viewport, theme, who, hover] of SHOTS) {
        const context = await browser.newContext({
          viewport,
          reducedMotion: 'reduce',
          serviceWorkers: 'allow',
        });
        const page = await context.newPage();
        await page.addInitScript((value) => localStorage.setItem('tf-theme', value), theme);
        await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
        if (who) {
          await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle' }),
            page.evaluate((account) => window.__mockLogin(account), who),
          ]);
        }
        await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
        await page.waitForTimeout(600); // charts and skeleton fades settle
        if (typeof hover === 'string') await page.hover(hover);
        else if (hover) await page.mouse.move(hover.x, hover.y, { steps: 4 });
        await page.waitForTimeout(hover ? 350 : 0); // let the hover transition finish
        await page.screenshot({ path: `${OUT}${name}.png` });
        console.log('captured', name);
        await context.close();
      }
      await captureThemeWipe(browser);
    } finally {
      await browser.close();
    }
  } finally {
    preview.kill();
  }
}

try {
  build();
  await capture();
} finally {
  rmSync(outDir, { recursive: true, force: true });
}
