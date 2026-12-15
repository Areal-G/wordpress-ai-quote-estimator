# Alder & Finch Renovation: AI quote estimator for WordPress

A WordPress block theme and plugin for a kitchen and bathroom remodeller in Tacoma, WA (a fictional company, built as a
demo site). A visitor describes the job in their own words. Claude reads the description and the owner's price book,
and picks the line items and quantities. PHP does every sum, so each price comes from the price book. The visitor sees a
price range, the line items and a few follow-up questions. The owner gets the lead in WordPress, by email and through a
signed webhook that can feed an [n8n lead qualifier](https://github.com/Areal-G/n8n-ai-lead-qualifier) or any CRM.

![The estimate result: a guide price of $30,300 to $42,700 for a galley kitchen, the next step and the start of the line items](docs/img/estimate-hero.webp)

**Live demo:** [alder-finch.arealjagema.com](https://alder-finch.arealjagema.com), or
[open it straight in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Areal-G/wordpress-ai-quote-estimator/main/playground/blueprint.json).
It runs in your browser with no install and no API key: the plugin's request to Claude is answered from recorded
responses. Describe a kitchen or a bathroom on **Get an estimate**, or open **Estimates** in the admin (you are signed
in). [alder-finch.arealjagema.com/leads](https://alder-finch.arealjagema.com/leads) opens straight on the leads.

## Contents

- [Features](#features)
- [How the estimate works](#how-the-estimate-works)
- [Screenshots](#screenshots)
- [Quickstart](#quickstart)
- [Using a real API key](#using-a-real-api-key)
- [Webhook and n8n](#webhook-and-n8n)
- [Project layout](#project-layout)
- [Tests and quality](#tests-and-quality)
- [CI](#ci)
- [Accessibility, performance and security](#accessibility-performance-and-security)
- [Windows notes](#windows-notes)
- [Design decisions](#design-decisions)
- [Credits](#credits)

## Features

**For visitors**

- An estimate form on its own page, and a short version in the hero of the home and service pages that carries the
  project type and text over.
- A price range in about a minute, with every line item, its quantity and its low and high price, plus project
  management and the rounded total.
- Follow-up questions with one-tap answers. "Update my range" prices the estimate again with the answers.
- What was assumed and what is not included (with prices for excluded items that are in the price book).
- A copy by email, a reference number and a link to book a site visit.
- Fallbacks: too little detail asks for more, spam is recognised, and an outage, the site's hourly limit or a ZIP
  outside the service area saves the lead for the owner to price by hand.

**For the owner (WordPress admin)**

- **Leads:** stats for the month, status views, search, filters by project type and webhook result, and CSV export.
- **Lead page:** the request, the priced estimate with price-book keys, the model, time, tokens and cost of the call,
  status and notes, every webhook attempt with its payload, and Resend.
- **Price book:** add and edit items (unit, low and high price, which project types use them, most per estimate),
  project management percentage, rounding, and CSV import and export.
- **Settings:** API key, model, a short description of the business for the model, service area by ZIP prefix,
  webhook URL, secret and mode, emails, limits and how long leads are kept.
- A `manage_af_estimates` capability, so staff can work the leads without full admin rights.

**Theme**

- A block theme with `theme.json`, templates and patterns, self-hosted Bricolage Grotesque and Inter, and WebP photos.
- Custom blocks: price tiers (linked to the price book), process steps, project gallery, FAQ, trust strip and a
  server-rendered header with a Services mega menu and an accessible phone menu.
- `HomeAndConstructionBusiness`, `Service`, `BreadcrumbList` and `FAQPage` structured data, meta descriptions and share
  tags, which step aside when Yoast SEO, Rank Math or SEOPress is active.

## How the estimate works

The rule that shapes the plugin: **the model proposes, the code prices.**

```mermaid
flowchart LR
  V["Visitor's description"] --> R["REST endpoint<br/>validation, limits, nonce/origin"]
  R --> C["Claude<br/>JSON schema, price-book keys as an enum"]
  C -->|"items, quantities,<br/>questions"| K["Validator<br/>unknown keys, bad quantities,<br/>money in free text dropped"]
  K --> P["Calculator<br/>unit prices × quantity,<br/>+ management, rounded"]
  P --> E["Range and line items<br/>for the visitor"]
  P --> L[("Lead")]
  L --> W["Signed webhook<br/>retries over 2 h"]
```

1. The REST endpoint checks the fields, the honeypot, the per-visitor and site-wide hourly limits and where the request
   comes from.
2. One request goes to the Messages API (`claude-opus-5-5` by default, a setting). Its output format is a JSON schema
   built from the price book, so the item keys are an `enum` of the real keys. The visitor's text is passed as data,
   and the system prompt tells the model to ignore instructions inside it.
3. The plugin refuses any key that is not in the price book and any quantity that is not positive or is above the
   item's limit, and it drops any free-text line from the model that contains an amount of money.
4. The calculator multiplies each item's low and high unit price by the quantity, adds project management (12% by
   default) and rounds the totals (to $100 by default).

So a prompt injection in the description can at most change which priced items are picked, within the price book's
limits. It cannot invent a price, a discount or a line the owner has not priced. If the model refuses, the output is cut
off or it does not match the schema, the lead is saved as **price by hand** and the visitor is told so.

[docs/architecture.md](docs/architecture.md) has the full API contract, the data model and the theme's structure.

## Screenshots

| Home, desktop                                                                                              | Home, phone                                                                           |
| ---------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| ![Home page at 1440 px: headline, the short estimate card and a kitchen photo](docs/img/home-desktop.webp) | <img src="docs/img/home-phone.webp" width="300" alt="Home page on a phone at 390 px"> |

**A service page** with price tiers read from the price book:

![Kitchen remodels page: hero and three price tiers](docs/img/service-kitchen.webp)

**The estimate flow:** the form filled in, then the result with every line item and the total.

![The estimate form filled in for a galley kitchen](docs/img/estimate-form.webp)

![The estimate result: guide price, eleven line items, project management at 12% and the rounded total](docs/img/estimate-result.webp)

| Follow-up questions                                                                                          | The result on a phone                                                                            |
| ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| ![Three follow-up questions, two answered, and the Update my range button](docs/img/estimate-questions.webp) | <img src="docs/img/estimate-result-phone.webp" width="300" alt="The estimate result on a phone"> |

**Admin:** the leads list, a lead, the price book and the settings.

![Leads list with stats, status views, filters and eight leads](docs/img/admin-leads.webp)

![A lead: the request, the priced estimate with price-book keys, the call details and the webhook log](docs/img/admin-lead.webp)

![Price book: keys, items, units, low and high prices, project types and limits](docs/img/admin-price-book.webp)

![Estimate settings: API key, model, business description, service area and webhook](docs/img/admin-settings.webp)

**The block editor**, with the estimate block selected and its settings in the sidebar:

![Block editor showing the Estimate request block and its settings](docs/img/block-editor.webp)

## Quickstart

**Prerequisites**

- Docker with Compose v2 (Docker Desktop on Windows and macOS).
- Node.js 22 or newer and npm (CI uses Node 24).
- A POSIX shell for `bin/composer` (Git Bash on Windows). PHP and Composer themselves run in a container.

**Run it**

```sh
npm ci
npm run build                  # theme and plugin blocks into build/ (already committed, so optional)
docker compose up -d --wait    # WordPress, MariaDB, the stand-in server, Mailpit and a cron runner
docker compose run --rm cli    # install WordPress, then the pages, settings, price book and 8 sample leads
```

The seed command is safe to run again.

| What                                             | Where                                                         |
| ------------------------------------------------ | ------------------------------------------------------------- |
| The site                                         | http://localhost:8640                                         |
| Admin (user `sam`, password `alder-finch-local`) | http://localhost:8640/wp-admin/                               |
| Stand-in for the Claude API and the n8n intake   | http://localhost:8641 (`GET /__calls` lists what it received) |
| Mailpit, the site's outgoing email               | http://localhost:8642                                         |

All ports are bound to `127.0.0.1` only.

**Useful commands**

```sh
npm run reset                                         # throw the site away and build it again from the seed
docker compose run --rm -T cli wp option get siteurl  # any WP-CLI command
docker compose down -v                                # stop and remove everything, data included
```

**Ports and a second stack.** `WP_PORT`, `STUB_PORT` and `MAIL_PORT` move the three ports; `COMPOSE_PROJECT_NAME`
gives a second copy its own containers and volumes. The Playwright tests read the same variables.

```sh
COMPOSE_PROJECT_NAME=alder-finch-2 WP_PORT=8650 STUB_PORT=8651 MAIL_PORT=8652 docker compose up -d --wait
COMPOSE_PROJECT_NAME=alder-finch-2 WP_PORT=8650 STUB_PORT=8651 MAIL_PORT=8652 docker compose run --rm cli
```

**Playground locally.** `npm run playground` serves the Playground demo from this checkout on http://localhost:8643.

## Using a real API key

The local stack never calls a paid service. `docker-compose.yml` points the plugin at the stand-in server
(`AF_ESTIMATES_API_BASE`), which answers the Messages API from recorded responses in
`wp-content/plugins/af-estimates/tests/fixtures/claude/` and takes the webhook posts.

On a real site, give the plugin an Anthropic API key in one of two ways:

- **A constant in `wp-config.php`** (wins over the settings field):

    ```php
    define( 'AF_ESTIMATES_API_KEY', 'sk-ant-...' );
    ```

- **The settings field** in **Estimates › Settings**. The key is stored encrypted with libsodium, using a key derived
  from the site's salts, and the page only ever shows its last four characters.

Leave `AF_ESTIMATES_API_BASE` undefined and the plugin calls `https://api.anthropic.com`. The settings page shows the
cost per estimate for the chosen model (about $0.04 with `claude-opus-5-5`); the model, time, tokens and request id of
each call are saved with the lead.

## Webhook and n8n

Every saved lead except spam is posted as JSON to the webhook URL, in the
[n8n AI lead qualifier](https://github.com/Areal-G/n8n-ai-lead-qualifier)'s intake format:

```json
{
	"name": "Jordan Reyes",
	"email": "jordan@example.com",
	"company": "",
	"phone": "",
	"budget": "30300",
	"message": "Kitchen: Galley kitchen, about 12 x 10 ft…",
	"source": "alder-finch-estimate",
	"estimate_id": "AF-2026-0418",
	"estimate": {
		"low": 30300,
		"high": 42700,
		"currency": "USD",
		"pricing": "ai"
	}
}
```

`budget` is the low end as plain digits, because the qualifier reads every digit in the field as one number.
`estimate.pricing` is `ai` when the site priced the job and `by_hand` when a person will (with an empty `budget`).

**Two ways to prove a lead comes from the site** (Estimates › Settings › How the webhook checks leads). The secret is
stored encrypted.

| Mode                                       | Headers                                                                                                  | Use it for                                                                                                   |
| ------------------------------------------ | -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| **Signed (HMAC)**, the default             | `X-Webhook-Timestamp: <unix seconds>`<br>`X-Signature: sha256=<hex HMAC-SHA256 of "<timestamp>.<body>">` | Any receiver that can run a few lines of code. The secret never travels, and old requests can't be replayed. |
| **Shared secret header** (n8n Header Auth) | `X-Webhook-Secret: <secret>`                                                                             | An n8n Webhook node with a Header Auth credential. Allowed over https only.                                  |

**Checking the signature** (Node.js). Use the raw body exactly as received, before any JSON parsing:

```js
import { createHmac, timingSafeEqual } from 'node:crypto';

export function isFromTheSite(rawBody, headers, secret) {
	const timestamp = headers['x-webhook-timestamp'] ?? '';
	const signature = headers['x-signature'] ?? '';
	if (!/^\d+$/.test(timestamp)) {
		return false;
	}
	// Refuse anything more than five minutes old, so a captured request can't be replayed.
	if (Math.abs(Date.now() / 1000 - Number(timestamp)) > 300) {
		return false;
	}
	const expected = `sha256=${createHmac('sha256', secret)
		.update(`${timestamp}.${rawBody}`)
		.digest('hex')}`;
	const a = Buffer.from(signature);
	const b = Buffer.from(expected);
	return a.length === b.length && timingSafeEqual(a, b);
}
```

The same check in PHP:

```php
$expected = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $raw_body, $secret );
$is_from_the_site = abs( time() - (int) $timestamp ) <= 300 && hash_equals( $expected, $signature );
```

**Delivery.** The first send is scheduled through WP-Cron the moment the lead is saved, so the visitor never waits for
the receiver. A failed send is retried 5 times over about 2 hours (after 1, 5, 15, 30 and 70 minutes), and every
attempt is logged on the lead with its HTTP status and time. **Send a test lead** on the settings page checks the URL and secret, and **Resend now** on a lead sends it again.

## Project layout

```text
wp-content/
  themes/alder-finch/          Block theme: theme.json, templates, parts, patterns, inc/ (PHP), src/blocks/ (React)
  plugins/af-estimates/
    af-estimates.php           Plugin bootstrap
    includes/                  PHP, namespace AlderFinch\Estimates
      Ai/                      Claude client, prompt, JSON schema, output validator
      Pricing/                 Price book, calculator, CSV import and export
      Http/                    REST controller, webhook dispatcher, webhook URL guard
      Data/                    Lead and event tables
      Admin/                   Leads list, lead page, price book and settings screens
    src/estimate-request/      The estimate block: render.php, editor, the two view bundles
    data/price-book.json       The price book installed on activation
    tests/phpunit/             PHPUnit tests; tests/fixtures/claude/ holds the recorded API answers
docker/
  seed/                        WP-CLI seed: pages, settings, sample leads
  stub-ai/                     The stand-in for the Messages API and the n8n intake (Node, no dependencies)
  wordpress/                   mu-plugins, cron runner, static cache headers
  php/                         The PHP tools container behind bin/composer
demo/                          The live demo page on Netlify, which opens the Playground site
playground/                    Blueprints for the live demo and a local boot check
tests/
  e2e/                         Playwright specs and page objects
  lighthouse/                  Lighthouse scores and budgets
docs/architecture.md           API contract, data model, theme structure
```

## Tests and quality

Counts from the last full run on `main`. Everything PHP runs in a container through `bin/composer` (PHP 8.3; add
`PHP_VERSION=8.1` for the oldest supported PHP).

| Check                       | Command                        | Result                                                                                                                  |
| --------------------------- | ------------------------------ | ----------------------------------------------------------------------------------------------------------------------- |
| JavaScript lint             | `npm run lint:js`              | 0 errors, 0 warnings                                                                                                    |
| CSS lint                    | `npm run lint:css`             | 0 errors, 0 warnings                                                                                                    |
| Formatting (Prettier)       | `npm run format:check`         | clean                                                                                                                   |
| JS unit tests (Vitest)      | `npm run test:unit`            | 269 tests in 24 files                                                                                                   |
| Coverage gate               | `npm run test:coverage`        | 94.96% statements, 88.97% branches, 91.78% functions, 94.88% lines (fails under 94 / 88 / 91 / 94)                      |
| Stand-in server             | `npm run test:stub`            | 93 tests                                                                                                                |
| Playground blueprints       | `npm run test:playground`      | 5 tests                                                                                                                 |
| Playground boots            | `npm run test:playground:boot` | header, footer and estimate card render                                                                                 |
| PHPCS (WordPress standards) | `bin/composer lint`            | 0 errors                                                                                                                |
| PHPStan                     | `bin/composer analyse`         | level 8 (the tests at level 6), no errors                                                                               |
| PHPUnit                     | `bin/composer test`            | 435 tests, 1,822 assertions, 1 skipped                                                                                  |
| Browser tests (Playwright)  | `npm run test:e2e`             | 167 passed, 9 skipped by design, desktop (1440 px) and phone (390 px)                                                   |
| Lighthouse                  | `npm run test:lighthouse`      | 4 pages: 100 / 100 / 100 / 100 on desktop; on mobile, performance 99 on `/` and 100 elsewhere, every other category 100 |

The browser tests run against the Docker stack (`npx playwright install chromium` once). They cover every seeded page,
the header menus, the estimate form and each kind of answer, the follow-up questions, the limits, the webhook payload
and signature, the admin screens and the privacy export. The teardown removes what the tests created, so the admin keeps
only the eight sample leads. The 9 skips are tests that only apply to one screen size.

`bin/composer test` starts its own database (`bin/composer down` stops it). The PHPUnit suites cover the plugin and the
theme, including rendering the blocks and running `uninstall.php` the way WordPress does.

## CI

[`.github/workflows/ci.yml`](.github/workflows/ci.yml) runs on every push to `main` and every pull request:

- **JavaScript, CSS and the built blocks:** lint, Prettier, unit tests with the coverage gate, the stand-in and
  blueprint tests, then a build that must match the committed `build/` exactly.
- **PHPCS and PHPStan.**
- **PHPUnit** on PHP 8.1 and 8.3, each with WordPress 6.7 and the latest release.
- **Browser tests** on the Docker stack, then a check that only the 8 sample leads are left.
- **Lighthouse budgets** and **Playground demo boots**.

Third-party actions are pinned to a commit, and Dependabot keeps them current. Docker images are pinned to a version and
digest.

## Accessibility, performance and security

**Accessibility.** The target is WCAG 2.2 AA. The browser tests run axe with the WCAG 2.2 AA rules on every page, on
each state of the estimate form (errors, working, result) and on the admin screens. The form is labelled and usable
before any script loads, errors are tied to their fields and focused, results are announced, and the phone menu traps
focus and returns it on Escape.

**Performance.** Lighthouse runs on `/`, `/kitchen-remodels/`, `/get-an-estimate/` and `/our-work/` at desktop and
mobile settings (scores above). It also fails a page over these budgets: LCP 2.5 s, CLS 0.1, TBT 200 ms, 600 KiB page
weight. The short estimate card loads a script under 1 KB, and only the full form loads the form bundle. Fonts are
self-hosted and subset, and photos are sized WebP, lazy below the fold. The Docker stack sends one-year cache headers
for static files, as a production server would.

**Security**

- **Rate limits:** 5 estimates per visitor and 60 for the whole site per hour by default. Over the visitor limit the API
  answers `429` with `retry_after`; over the site limit the lead is saved and priced by hand, so a flood can't run up
  the API bill. The form also has a honeypot field.
- **Nonce and origin:** signed-in users send the REST nonce; visitors send none, so a cached page never holds an
  expired one. A request whose `Origin` (or `Referer`) is another site is refused with `403`.
- **No HTML from answers:** the result is built with `textContent` only, and the model's text never reaches a price.
- **SSRF guard on the webhook:** https to a public host only. Private and loopback hosts are refused unless
  `AF_ESTIMATES_ALLOW_LOCAL_WEBHOOK` is set (as in the Docker stack), cloud metadata addresses are always refused, and
  the host is checked again after DNS before every send.
- **Encrypted secrets:** the API key and the webhook secret are stored encrypted with libsodium. The lead's history
  keeps a SHA-256 of each webhook body, not a copy.
- **Privacy:** leads are part of **Tools › Export Personal Data** and **Erase Personal Data**, are deleted after the
  retention period (12 months by default) by a daily job, and the form asks for consent before the description goes to
  the estimating service. Uninstalling removes the tables, options and capability.

## Windows notes

- **Lighthouse:** Windows may refuse to start Playwright's own full Chromium build. Run it with an installed Chrome:

    ```sh
    LIGHTHOUSE_CHANNEL=chrome npm run test:lighthouse
    ```

    (`msedge` works too.) The browser tests use the headless shell and are not affected.

- **Slow local pages:** under Docker Desktop, pages can take 250 to 800 ms to start arriving. That comes from the bind
  mounts of the theme and plugin folders, not from the code. Keep the checkout inside the WSL2 file system for full
  speed. `localhost` also tries `::1` first, which can add about 200 ms per request.
- **`bin/composer`** is a shell script: run it from Git Bash or WSL.

## Design decisions

- **`wp_remote_post` instead of the PHP SDK.** The plugin makes one Messages API request. The WordPress HTTP API
  respects the site's proxy settings, adds no Composer dependency that could clash with another plugin's copy, and lets
  tests and the Playground demo answer the request through the `pre_http_request` filter.
- **`build/` is committed.** The Playground demo installs the theme and plugin straight from GitHub, and WordPress
  registers the blocks from `build/`, so a fresh clone works without Node. CI rebuilds and fails if the result differs
  from what is committed.
- **Plain DOM, not the Interactivity API.** The form has one short-lived flow (send, wait, show one of seven answers),
  no state shared between blocks and no client-side navigation. A store and directives would add their runtime to
  every page with the block without removing code.
- **A server-rendered header, not `core/navigation`.** The Services menu holds photos, live prices and the estimate
  card, and the phone menu needs its own focus handling. The page links still come from a Navigation menu titled "Main
  menu" when the site has one.

## Credits

The photos (Unsplash) and the two fonts are credited in [CREDITS.md](CREDITS.md).

---

Built by Areal. All rights reserved.
