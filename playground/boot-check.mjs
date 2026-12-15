/**
 * Boots the Playground demo from this checkout (`npm run playground`, on its own port) and checks that the home
 * page has what only the built blocks print: the site header and the estimate card. The blueprint tests compare
 * JSON; this one proves the demo actually comes up with its blocks.
 *
 * Usage: npm run test:playground:boot
 * PLAYGROUND_PORT picks the port (default 8643); PLAYGROUND_BOOT_TIMEOUT_S how long to wait for WordPress (600).
 * The first page after "Ready!" can take minutes on a cold start, while PHP compiles and the seed has just run.
 */
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const PORT = Number(process.env.PLAYGROUND_PORT || 8643);
const TIMEOUT_MS = Number(process.env.PLAYGROUND_BOOT_TIMEOUT_S || 600) * 1000;
const BASE_URL = `http://127.0.0.1:${PORT}`;

/** Markup that only appears when WordPress registered the blocks from build/. */
const EXPECTED = {
	'site header block': 'wp-block-alder-finch-site-header',
	'site footer block': 'wp-block-alder-finch-site-footer',
	'estimate card': 'af-estimate--compact',
};

const { scripts } = JSON.parse(
	readFileSync(new URL('../package.json', import.meta.url), 'utf8')
);
// The same command as `npm run playground`, so the check covers what people run, on the port asked for.
const args = scripts.playground
	.replace(/^npx\s+/, '')
	.replace(/--port=\d+/, `--port=${PORT}`)
	.split(/\s+/);

const isWindows = process.platform === 'win32';
const options = {
	// Git Bash and MSYS would rewrite the /wordpress/... mount paths into Windows paths.
	env: { ...process.env, MSYS_NO_PATHCONV: '1' },
	// Its own process group, so stopping it also stops the server npx started.
	detached: !isWindows,
	stdio: ['ignore', 'pipe', 'pipe'],
};
// On Windows npx is a .cmd script, which only cmd.exe can start.
const server = isWindows
	? spawn('cmd.exe', ['/d', '/c', 'npx', ...args], options)
	: spawn('npx', args, options);

let output = '';
server.stdout.on('data', (chunk) => (output += chunk));
server.stderr.on('data', (chunk) => (output += chunk));

/**
 * @param {number} deadline Time (ms since the epoch) to give up at.
 * @return {Promise<string|null>} The home page HTML, or null when it did not answer in time.
 */
async function homePage(deadline) {
	try {
		const response = await fetch(`${BASE_URL}/`, {
			// The blueprint logs visitors in by redirecting to the same page with a cookie, which fetch
			// would not keep; this cookie says that has happened, so the page comes back as a visitor sees it.
			headers: { Cookie: 'playground_auto_login_already_happened=1' },
			signal: AbortSignal.timeout(Math.max(deadline - Date.now(), 1)),
		});
		return response.ok ? await response.text() : null;
	} catch {
		return null;
	}
}

let exitCode = 1;
try {
	const deadline = Date.now() + TIMEOUT_MS;
	// Playground answers only once the blueprint has run, so wait for its ready line before asking for a page.
	while (!output.includes('Ready!') && Date.now() < deadline) {
		if (server.exitCode !== null) {
			throw new Error(`Playground stopped (exit ${server.exitCode}).`);
		}
		await sleep(1000);
	}
	let html = null;
	while (html === null && Date.now() < deadline) {
		html = await homePage(deadline);
		if (html === null) {
			await sleep(2000);
		}
	}
	if (html === null) {
		throw new Error(
			`No answer from ${BASE_URL}/ within ${TIMEOUT_MS / 1000} s.`
		);
	}

	const missing = Object.entries(EXPECTED).filter(
		([, marker]) => !html.includes(marker)
	);
	if (missing.length) {
		throw new Error(
			`The home page has no ${missing.map(([name]) => name).join(', ')}. ` +
				'Is build/ there? Run npm run build.'
		);
	}
	process.stdout.write(
		`Playground booted at ${BASE_URL}: ${Object.keys(EXPECTED).join(', ')} rendered.\n`
	);
	exitCode = 0;
} catch (error) {
	process.stderr.write(`${error.message}\n\nPlayground output:\n${output}\n`);
} finally {
	if (isWindows) {
		spawn('taskkill', ['/pid', String(server.pid), '/t', '/f']);
	} else {
		process.kill(-server.pid, 'SIGTERM');
	}
}
process.exitCode = exitCode;
