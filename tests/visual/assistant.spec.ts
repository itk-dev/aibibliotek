import { test, expect } from '@playwright/test';
import { sessionFile, wholePixelBox } from './users';

// Assistant URLs contain a ULID that changes with every fixture load, so these
// pages can't be listed in users.ts; they're reached by clicking instead.
// The whole site except login, registration and the disclaimer needs a login.

const user = 'alice@example.test';

// Created/updated dates are the date the fixtures were loaded.
const dates = ['dt:has-text("Dato oprettet") + dd', 'dt:has-text("Dato opdateret") + dd'];

test.use({ storageState: sessionFile(user) });

// Verifies the assistant page, reached from the catalog, matches its screenshot.
test('assistant page', async ({ page }) => {
  await page.goto('/search?sort=name');
  await page.locator('main a.assistant-card', { hasText: 'Borgerservice-vejviser' }).click();
  await expect(page).toHaveURL(/\/assistant\/[0-9A-Z]{26}/);
  await expect(page).toHaveScreenshot(`${user}--assistant.png`, {
    fullPage: true,
    clip: await wholePixelBox(page, 'main'),
    mask: dates.map((s) => page.locator(s)),
  });
});

// Verifies the edit page of the user's own assistant matches its screenshot.
test('edit own assistant', async ({ page }) => {
  await page.goto('/mine/assistenter');
  await page.locator('main a[href$="/edit"]').first().click();
  await expect(page).toHaveURL(/\/assistant\/[0-9A-Z]{26}\/edit/);
  await expect(page).toHaveScreenshot(`${user}--assistant-edit.png`, {
    fullPage: true,
    clip: await wholePixelBox(page, 'main'),
  });
});
