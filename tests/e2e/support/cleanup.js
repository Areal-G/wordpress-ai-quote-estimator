/**
 * Keeps the browser tests out of the demo: the cron runner is paused while
 * they run, and everything they add (leads, their events and scheduled sends,
 * privacy requests, emails) is removed when they finish, so the admin shows
 * only the seeded leads again.
 */
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

import { clearEstimateLimits, wp } from './wp-cli';

const execFileAsync = promisify(execFile);

export const MAILPIT_URL =
	process.env.AF_MAILPIT_URL ||
	`http://localhost:${process.env.MAIL_PORT || 8642}`;

/** Created in the cron container; docker/wordpress/cron.sh skips its runs while it exists. */
const CRON_PAUSE_FILE = '/tmp/alder-finch-cron-paused';

/**
 * Runs a shell command in the stack's cron container.
 *
 * @param {...string} command The command and its arguments.
 */
async function inCronContainer(...command) {
	await execFileAsync('docker', [
		'compose',
		'exec',
		'-T',
		'cron',
		...command,
	]);
}

/**
 * Stops the stack's cron runner from sending webhooks on its own, so a send
 * from an earlier test never lands in a later one. Tests run the due events
 * themselves.
 */
export async function pauseCron() {
	await inCronContainer('touch', CRON_PAUSE_FILE);
}

export async function resumeCron() {
	await inCronContainer('rm', '-f', CRON_PAUSE_FILE);
}

/**
 * @typedef {Object} SiteMark
 * @property {number} leadId Highest lead id before the run.
 * @property {number} postId Highest post id before the run.
 * @property {string} at     When the run started (ISO 8601).
 */

/** @return {Promise<SiteMark>} Where the site's data stands before the run. */
export async function markSite() {
	const php = [
		'global $wpdb;',
		'echo wp_json_encode( array(',
		"'leadId' => (int) $wpdb->get_var( 'SELECT COALESCE( MAX( id ), 0 ) FROM ' . $wpdb->prefix . 'af_leads' ),",
		'\'postId\' => (int) $wpdb->get_var( "SELECT COALESCE( MAX( ID ), 0 ) FROM {$wpdb->posts}" ),',
		') );',
	].join(' ');
	return {
		...JSON.parse(await wp('eval', php)),
		at: new Date().toISOString(),
	};
}

/**
 * Deletes the leads made since the mark, with their events and any scheduled
 * plugin event (webhook sends, emails) that names one of them, and the
 * privacy requests made since the mark.
 *
 * @param {SiteMark} mark From markSite().
 */
async function removeTestRecords(mark) {
	const php = `
		global $wpdb;
		$leads  = $wpdb->prefix . 'af_leads';
		$events = $wpdb->prefix . 'af_lead_events';
		$ids    = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$leads} WHERE id > %d", ${mark.leadId} ) ) );
		if ( $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( "DELETE FROM {$events} WHERE lead_id IN ({$in})" );
			$wpdb->query( "DELETE FROM {$leads} WHERE id IN ({$in})" );
			foreach ( (array) _get_cron_array() as $time => $hooks ) {
				foreach ( (array) $hooks as $hook => $scheduled ) {
					if ( ! str_starts_with( (string) $hook, 'af_estimates_' ) ) {
						continue;
					}
					foreach ( (array) $scheduled as $event ) {
						$first = $event['args'][0] ?? null;
						if ( is_numeric( $first ) && in_array( (int) $first, $ids, true ) ) {
							wp_unschedule_event( (int) $time, (string) $hook, $event['args'] );
						}
					}
				}
			}
		}
		$requests = get_posts( array( 'post_type' => 'user_request', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
		foreach ( $requests as $request_id ) {
			if ( $request_id > ${mark.postId} ) {
				wp_delete_post( $request_id, true );
			}
		}
		echo count( $ids );
	`;
	return Number(await wp('eval', php));
}

/**
 * Deletes the emails Mailpit received since the mark.
 *
 * @param {SiteMark} mark From markSite().
 * @return {Promise<number>} How many were deleted.
 */
async function removeTestEmails(mark) {
	const response = await fetch(`${MAILPIT_URL}/api/v1/messages?limit=5000`);
	if (!response.ok) {
		throw new Error(
			`Mailpit answered ${response.status} at ${MAILPIT_URL}`
		);
	}
	const { messages = [] } = await response.json();
	const since = Date.parse(mark.at);
	const ids = messages
		.filter((message) => Date.parse(message.Created) >= since)
		.map((message) => message.ID);
	if (ids.length) {
		await fetch(`${MAILPIT_URL}/api/v1/messages`, {
			method: 'DELETE',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ IDs: ids }),
		});
	}
	return ids.length;
}

/**
 * Puts the site back as it was at the mark and lets the cron runner go on.
 *
 * @param {SiteMark} mark From markSite().
 */
export async function restoreSite(mark) {
	try {
		const leads = await removeTestRecords(mark);
		await clearEstimateLimits();
		// Cached counts (such as the new-leads badge) are rebuilt from the table.
		await wp('transient', 'delete', '--all');
		await wp('cache', 'flush');
		const emails = await removeTestEmails(mark);
		process.stdout.write(
			`Removed ${leads} test leads and ${emails} test emails.\n`
		);
	} finally {
		await resumeCron();
	}
}
