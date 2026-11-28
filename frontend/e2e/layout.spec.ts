import { expect, test } from '@playwright/test';
import { ACCOUNTS, signIn } from './support';

test.use({ viewport: { width: 390, height: 844 } });

test('on a 390px phone the dashboard KPI numbers stay inside their tiles and the page does not scroll sideways', async ({
  page,
}) => {
  await signIn(page, ACCOUNTS.user);
  const tile = page.getByRole('link', { name: /Completion/ });
  const percent = tile.getByText(/^\d+%$/);
  await expect(percent).toBeVisible();

  const tileBox = await tile.boundingBox();
  const percentBox = await percent.boundingBox();
  expect(tileBox && percentBox).toBeTruthy();
  const gap = tileBox!.x + tileBox!.width - (percentBox!.x + percentBox!.width);
  expect(gap).toBeGreaterThanOrEqual(12);

  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(0);
});
