/**
 * Browser tests against the Docker stack (`docker compose up -d --wait`, then `docker compose run --rm cli`, or
 * `npm run reset`). WP_PORT, STUB_PORT and MAIL_PORT follow the stack's ports; COMPOSE_PROJECT_NAME picks the
 * stack when several run side by side. The global setup pauses the stack's cron runner and the teardown removes
 * what the tests created, so the demo admin keeps only the seeded leads.
 *
 * One worker: the stand-in server's mode, the plugin settings and the price book are shared by the whole site,
 * so tests running side by side would see each other's changes.
 */
import { defineConfig, devices } from '@playwright/test';

const baseURL =
	process.env.WP_BASE_URL ||
	`http://localhost:${process.env.WP_PORT || 8640}`;

// The seed's admin password, for the local stack only (docker-compose.yml sets it).
process.env.AF_ADMIN_PASSWORD ??= 'alder-finch-local';

export default defineConfig({
	testDir: 'tests/e2e',
	globalSetup: './tests/e2e/global-setup.js',
	fullyParallel: false,
	workers: 1,
	forbidOnly: !!process.env.CI,
	retries: process.env.CI ? 1 : 0,
	// A retry that passes still fails the run: a flaky test is reported, not hidden.
	failOnFlakyTests: !!process.env.CI,
	reporter: process.env.CI
		? [['github'], ['html', { open: 'never' }]]
		: [['list'], ['html', { open: 'never' }]],
	use: {
		baseURL,
		locale: 'en-US',
		timezoneId: 'America/Los_Angeles',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			name: 'desktop',
			use: {
				...devices['Desktop Chrome'],
				viewport: { width: 1440, height: 900 },
			},
		},
		{
			name: 'phone',
			use: {
				...devices['Pixel 7'],
				viewport: { width: 390, height: 844 },
			},
		},
	],
});
