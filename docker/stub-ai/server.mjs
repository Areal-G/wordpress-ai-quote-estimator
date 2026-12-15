/**
 * Starts the stand-in server for the Claude Messages API and the n8n lead intake.
 *
 * Settings (environment):
 * - PORT: where to listen (8641).
 * - FIXTURES_DIR: recorded Messages API answers (the plugin's tests/fixtures/claude).
 * - WEBHOOK_SECRET: the shared secret: compared with X-Webhook-Secret, or the HMAC key of X-Signature.
 * - RESPONSE_DELAY_MS: wait before each answer, so the working state is visible (1500).
 * - SLOW_DELAY_MS: wait in "slow" mode, longer than the plugin's 60 second timeout (65000).
 */
import { fileURLToPath } from 'node:url';
import { createStubServer } from './lib/app.mjs';

/**
 * @param {string} name
 * @param {number} fallback
 * @return {number} The variable as a whole number, or the fallback when unset.
 */
function numberFromEnv(name, fallback) {
	const raw = process.env[name];
	if (raw === undefined || raw === '') {
		return fallback;
	}
	const value = Number(raw);
	if (!Number.isInteger(value) || value < 0) {
		throw new Error(`${name} must be a whole number, got "${raw}"`);
	}
	return value;
}

const webhookSecret = process.env.WEBHOOK_SECRET;
if (!webhookSecret) {
	throw new Error('WEBHOOK_SECRET is required');
}

const port = numberFromEnv('PORT', 8641);
const server = createStubServer({
	fixturesDir:
		process.env.FIXTURES_DIR ??
		fileURLToPath(
			new URL(
				'../../wp-content/plugins/af-estimates/tests/fixtures/claude/',
				import.meta.url
			)
		),
	webhookSecret,
	delayMs: numberFromEnv('RESPONSE_DELAY_MS', 1500),
	slowMs: numberFromEnv('SLOW_DELAY_MS', 65000),
});

server.listen(port, () => {
	process.stdout.write(`Stand-in server listening on port ${port}\n`);
});

for (const signal of ['SIGINT', 'SIGTERM']) {
	process.on(signal, () => {
		server.close();
		server.closeAllConnections();
	});
}
