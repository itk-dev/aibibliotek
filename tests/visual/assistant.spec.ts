import { expect } from '@playwright/test';
import { test } from 'visual-regression/test';
import { snap } from 'visual-regression/snap';

// Assistant URLs contain a ULID that changes with every fixture load, so these
// pages can't be listed in pages.json; they're reached by clicking instead.
// The whole site except login, registration and the disclaimer needs a login.

// Created/updated dates are the date the fixtures were loaded.
const dates = ['dt:has-text("Dato oprettet") + dd', 'dt:has-text("Dato opdateret") + dd'];

test.use({ vrUser: 'user' });

test('assistant page', async ({ page }) => {
  await page.goto('/search?sort=name');
  await page.locator('main a.assistant-card', { hasText: 'Borgerservice-vejviser' }).click();
  await expect(page).toHaveURL(/\/assistant\/[0-9A-Z]{26}/);
  await snap(page, 'assistant', { mask: dates });
});

test('edit own assistant', async ({ page }) => {
  await page.goto('/mine/assistenter');
  await page.locator('main a[href$="/edit"]').first().click();
  await expect(page).toHaveURL(/\/assistant\/[0-9A-Z]{26}\/edit/);
  await snap(page, 'assistant-edit');
});
