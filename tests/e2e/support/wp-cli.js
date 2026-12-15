/**
 * WP-CLI against the Docker stack, for the state a browser can't reach
 * quickly: settings, the visitor limit counters, due cron events and leads
 * made through the plugin's own PHP API.
 */
import { execFile } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);

/*
 * The command that runs `wp` inside the stack: the running cron container,
 * which has WP-CLI and the site's files, so no container starts per call.
 * Override it with AF_WP_CLI, for example "docker compose run --rm -T cli wp".
 */
const WP_CLI = (process.env.AF_WP_CLI || 'docker compose exec -T cron wp')
	.trim()
	.split(/\s+/);

export const SETTINGS_OPTION = 'af_estimates_settings';
export const PRICE_BOOK_OPTION = 'af_estimates_price_book';
export const WEBHOOK_RETRY_HOOK = 'af_estimates_webhook_retry';

/**
 * Runs one WP-CLI command and returns what it printed.
 *
 * @param {...string} args Arguments after `wp`.
 * @return {Promise<string>} Standard output, trimmed.
 */
export async function wp(...args) {
	const [command, ...prefix] = WP_CLI;
	const { stdout } = await execFileAsync(command, [...prefix, ...args], {
		maxBuffer: 16 * 1024 * 1024,
	});
	return stdout.trim();
}

/**
 * @param {string} name Option name.
 * @return {Promise<unknown>} The option's value, decoded.
 */
export async function getOption(name) {
	return JSON.parse(await wp('option', 'get', name, '--format=json'));
}

/**
 * @param {string}  name  Option name.
 * @param {unknown} value New value, stored as WordPress would store the array.
 */
export async function setOption(name, value) {
	await wp('option', 'update', name, JSON.stringify(value), '--format=json');
}

/**
 * Keeps a copy of an option so a test can change it and put it back after.
 */
export class OptionBackup {
	/** @param {string} name Option name. */
	constructor(name) {
		this.name = name;
		this.saved = undefined;
	}

	async save() {
		this.saved = await getOption(this.name);
	}

	async restore() {
		await setOption(this.name, this.saved);
	}
}

/**
 * @param {Record<string, unknown>} changes Settings keys and their new values.
 */
export async function updateSettings(changes) {
	const settings = await getOption(SETTINGS_OPTION);
	await setOption(SETTINGS_OPTION, { ...settings, ...changes });
}

/**
 * @param {string} key Settings key.
 * @return {Promise<unknown>} Its current value.
 */
export async function getSetting(key) {
	const settings = await getOption(SETTINGS_OPTION);
	return settings[key];
}

/**
 * The webhook secret, decrypted. It is stored encrypted in its own option, so
 * it cannot be read from the settings.
 *
 * @return {Promise<string>} The shared secret.
 */
export async function getWebhookSecret() {
	return wp(
		'eval',
		'echo \\AlderFinch\\Estimates\\Plugin::instance()->settings()->webhook_secret();'
	);
}

/**
 * Every test comes from the same address, so the per-visitor and per-site
 * hourly counters (the rate-limit table) are emptied before tests that ask
 * for estimates.
 */
export async function clearEstimateLimits() {
	await wp('eval', '\\AlderFinch\\Estimates\\Rate_Limiter::reset();');
}

/**
 * Sends the webhooks that are due now. A new lead's first send is scheduled
 * for the moment it is saved; the cron container would send it within 30 s.
 */
export async function sendDueWebhooks() {
	await wp('cron', 'event', 'run', WEBHOOK_RETRY_HOOK, '--due-now');
}

/**
 * Sends the emails waiting for new leads. They are sent from WP-Cron right
 * after the lead is saved; the cron container would send them within 30 s.
 */
export async function sendDueEmails() {
	await wp('cron', 'event', 'run', 'af_estimates_send_emails', '--due-now');
}

/** Runs every scheduled webhook send, including retries due in minutes. */
export async function runWebhookRetries() {
	await wp('cron', 'event', 'run', WEBHOOK_RETRY_HOOK);
}

/**
 * Moves a lead and everything logged on it, its emails included, back in
 * time, so a limit that counts from the request or the last email has passed.
 *
 * @param {string} reference Lead reference, such as AF-2026-0042.
 * @param {number} minutes   How far back.
 */
export async function backdateLeadEvents(reference, minutes) {
	if (!/^AF-\d{4}-\d{4,6}$/.test(reference)) {
		throw new Error(`Not a lead reference: ${reference}`);
	}
	const php = [
		'global $wpdb;',
		`$lead = ( new \\AlderFinch\\Estimates\\Data\\Lead_Repository() )->find_by_reference( '${reference}' );`,
		`$wpdb->query( $wpdb->prepare( 'UPDATE ' . \\AlderFinch\\Estimates\\Data\\Schema::events_table() . ' SET created_at = %s WHERE lead_id = %d', gmdate( 'Y-m-d H:i:s', time() - ${minutes} * MINUTE_IN_SECONDS ), $lead['id'] ) );`,
		`$wpdb->query( $wpdb->prepare( 'UPDATE ' . \\AlderFinch\\Estimates\\Data\\Schema::leads_table() . ' SET created_at = %s WHERE id = %d', gmdate( 'Y-m-d H:i:s', time() - ${minutes} * MINUTE_IN_SECONDS ), $lead['id'] ) );`,
	].join(' ');
	await wp('eval', php);
}

/**
 * Asks for an estimate through the plugin's PHP API: the same rules and
 * answers as the REST route, minus the nonce. The visitor key is new each
 * time so the per-visitor limit never applies.
 *
 * @param {Record<string, unknown>} params Estimate request fields.
 * @return {Promise<Record<string, unknown>>} The answer, as the REST route sends it.
 */
export async function submitEstimate(params) {
	const encoded = Buffer.from(JSON.stringify(params)).toString('base64');
	const php = [
		`$params = json_decode( base64_decode( '${encoded}' ), true );`,
		'$plugin = \\AlderFinch\\Estimates\\Plugin::instance();',
		`echo wp_json_encode( $plugin->estimate_service()->submit( $params, 'e2e-${randomUUID()}' ) );`,
	].join(' ');
	return JSON.parse(await wp('eval', php));
}
