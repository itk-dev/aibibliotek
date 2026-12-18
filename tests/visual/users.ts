import path from 'node:path';
import type { Page } from '@playwright/test';

/** One page to screenshot. */
export type VisualPage = {
  /** Part of the file name: letters, digits, _ and single dashes. Unique per user. */
  name: string;
  /** URL path, starting with "/". */
  path: string;
  /** Screenshot only this element (the first match); leave out for the whole page. */
  selector?: string;
  /** Selectors to paint over: things that change on every run, like dates. */
  mask?: string[];
  /** The expected HTTP status, for pages that aren't 2xx on purpose (e.g. 404). */
  status?: number;
  /** Runs after the page has loaded, before the screenshot, e.g. to open a menu. */
  prepare?: (page: Page) => Promise<void>;
};

/** A user and the pages screenshotted as that user. */
export type VisualUser = {
  /** Login name, and the prefix of the user's file names. "anonymous" isn't logged in. */
  user: string;
  /** The fixture password; leave out for anonymous. */
  password?: string;
  pages: VisualPage[];
};

/**
 * The pages to screenshot, per user, each at every viewport.
 *
 * @example
 * [
 *   {
 *     user: 'anonymous',
 *     pages: [
 *       { name: 'frontpage', path: '/' },
 *       // Only the main content, so a header change doesn't show on every page.
 *       { name: 'news', path: '/news', selector: 'main' },
 *       { name: 'header', path: '/', selector: 'header' },
 *       { name: 'events', path: '/events', selector: 'main', mask: ['time', '.date'] },
 *       { name: 'not-found', path: '/does-not-exist', status: 404 },
 *       {
 *         name: 'language-menu',
 *         path: '/',
 *         selector: 'header',
 *         prepare: async (page) => {
 *           await page.getByRole('button', { name: 'Sprog' }).click();
 *           await page.getByRole('menu').waitFor();
 *         },
 *       },
 *     ],
 *   },
 *   {
 *     // Logged in; its file names start with "editor--".
 *     user: 'editor',
 *     password: 'editor-fixture-password',
 *     pages: [{ name: 'admin-content', path: '/admin/content', mask: ['.last-saved'] }],
 *   },
 * ]
 */
export const users: VisualUser[] = [
  {
    user: 'anonymous',
    pages: [
      { name: 'login', path: '/login', selector: 'main' },
      { name: 'register', path: '/register', selector: 'main' },
      { name: 'forgot-password', path: '/reset-password', selector: 'main' },

      { name: 'header', path: '/login', selector: 'header' },
      { name: 'footer', path: '/login', selector: 'footer' },
    ],
  },
  {
    user: 'alice@example.test',
    password: 'password',
    pages: [
      { name: 'frontpage', path: '/', selector: 'main' },
      { name: 'catalog', path: '/search?sort=name', selector: 'main' },
      { name: 'catalog-page-2', path: '/search?sort=name&page=2', selector: 'main' },
      { name: 'catalog-tag', path: '/search?tag%5B%5D=dokumentation&sort=name', selector: 'main' },
      { name: 'my-assistants', path: '/mine/assistenter', selector: 'main', mask: ['main li p.text-xs'] },
      { name: 'profile', path: '/profile/edit', selector: 'main' },
      { name: 'share-assistant', path: '/assistant/new', selector: 'main' },

      { name: 'header', path: '/', selector: 'header' },
      { name: 'catalog-filters', path: '/search?sort=name', selector: 'main aside' },
      { name: 'assistant-card', path: '/search?sort=name', selector: 'main a.assistant-card' },
    ],
  },
  {
    user: 'manager@aarhus.dk',
    password: 'password',
    pages: [
      { name: 'assistant-ownership', path: '/admin/assistants', selector: 'main' },
      { name: 'users', path: '/admin/users', selector: 'main' },
      { name: 'users-pending', path: '/admin/users/pending', selector: 'main' },

      { name: 'catalog-search', path: '/search?q=borgerservice&sort=name', selector: 'main' },
    ],
  },
  {
    user: 'admin@aarhus.dk',
    password: 'password',
    pages: [
      { name: 'users', path: '/admin/users', selector: 'main' },
      { name: 'user-new', path: '/admin/users/new', selector: 'main' },
      { name: 'organizations', path: '/admin/organization', selector: 'main' },
      { name: 'organization-new', path: '/admin/organization/new', selector: 'main' },
      { name: 'settings-site', path: '/admin/settings/site', selector: 'main' },
      { name: 'settings-email', path: '/admin/settings/email', selector: 'main' },
    ],
  },
];

/**
 * Where a user's login session is saved by auth.setup.ts.
 *
 * @param user - the user's name from users
 * @returns the session file's path
 */
export const sessionFile = (user: string): string => path.join(__dirname, '.auth', `${user}.json`);

/**
 * The first match's box on the page, rounded out to whole pixels, to clip a
 * full-page screenshot to. An element screenshot of something taller than
 * the viewport lands on fractional bounds that round differently between
 * attempts (e.g. 887 then 888 px high), so it never becomes stable.
 *
 * @param page - the loaded page
 * @param selector - the element to clip to
 * @returns the clip rectangle in page coordinates
 * @throws Error if the element isn't found or isn't visible
 */
export const wholePixelBox = async (
  page: Page,
  selector: string,
): Promise<{ x: number; y: number; width: number; height: number }> => {
  const locator = page.locator(selector).first();
  await locator.waitFor();
  const box = await locator.boundingBox();
  if (!box) {
    throw new Error(`${selector} isn't visible`);
  }
  // boundingBox() is relative to the viewport; the clip is in page coordinates.
  const scrollY = await page.evaluate(() => window.scrollY);
  const scrollX = await page.evaluate(() => window.scrollX);
  const x = Math.floor(box.x + scrollX);
  const y = Math.floor(box.y + scrollY);
  return {
    x,
    y,
    width: Math.ceil(box.x + scrollX + box.width) - x,
    height: Math.ceil(box.y + scrollY + box.height) - y,
  };
};
