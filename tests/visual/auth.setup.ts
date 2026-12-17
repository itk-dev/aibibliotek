import { test as setup, expect } from '@playwright/test';
import { sessionFile, users } from './users';

const login = {
  path: '/login',
  username: '#inputEmail',
  password: '#inputPassword',
  submit: 'main button[type=\"submit\"]',
  /** Only on the page after a successful login. */
  loggedIn: '[data-controller=\"user-menu\"]',
};

for (const { user, password } of users) {
  if (!password) {
    continue;
  }

  setup(`login ${user}`, async ({ page }) => {
    await page.goto(login.path);
    await page.locator(login.username).fill(user);
    await page.locator(login.password).fill(password);
    await page.locator(login.submit).click();
    // Without this, a failed login would be screenshotted as a visual change.
    await expect(page.locator(login.loggedIn).first(), `login failed for ${user}`).toBeAttached();
    await page.context().storageState({ path: sessionFile(user) });
  });
}
