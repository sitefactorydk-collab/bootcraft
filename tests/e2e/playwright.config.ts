/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { defineConfig, devices } from '@playwright/test';

/**
 * Tests in real browsers on a real Joomla site. tests/joomla/install-cycle.sh starts them. By hand, on a test site only,
 * because they add pages and menu items:
 *
 * SFPB_SITE=http://127.0.0.1:8090 SFPB_PASSWORD=... npm run test:e2e -- --project=chromium
 *
 * The user is "admin". Joomla's welcome tour must be off, because it leaves the page that was opened.
 *
 * SFPB_CHROMIUM is the path of another Chromium than the one that "npx playwright install" downloads.
 */
const executablePath = process.env.SFPB_CHROMIUM;

export default defineConfig({
  testDir: '.',
  outputDir: '../../dist/e2e',
  // The tests share one site, and PHP's own web server is slow.
  workers: 1,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  forbidOnly: process.env.CI !== undefined,
  reporter: 'list',
  use: {
    baseURL: process.env.SFPB_SITE ?? 'http://127.0.0.1:8090',
    locale: 'en-GB',
    trace: 'retain-on-failure',
    actionTimeout: 15_000,
  },
  projects: [
    {
      name: 'chromium',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1600, height: 900 },
        launchOptions: executablePath === undefined ? {} : { executablePath },
      },
    },
    { name: 'firefox', use: { ...devices['Desktop Firefox'], viewport: { width: 1600, height: 900 } } },
  ],
});
