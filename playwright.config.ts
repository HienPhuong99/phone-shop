import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests',
  // `php artisan serve` handles one request at a time on Windows, so parallel workers queue up and time out.
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: 'list',
  use: {
    baseURL: '', // TODO: điền URL project khi cần, ví dụ http://127.0.0.1:8000
    headless: true,
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
    {
      // Safari does not focus a link on mouse click; the search dropdown broke there once.
      name: 'webkit',
      testMatch: /search\.spec\.ts/,
      use: { ...devices['Desktop Safari'] },
    },
  ],
});
