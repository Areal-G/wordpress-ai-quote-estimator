# Architecture

Alder & Finch Renovation is a made-up kitchen and bathroom remodeller in Tacoma, WA. The site is a WordPress block
theme (`alder-finch`) plus a plugin (`af-estimates`) that turns a visitor's description of a job into a priced
estimate and hands the lead to a CRM or webhook.

```mermaid
flowchart LR
  visitor([Visitor]) -->|describes the job| block[Estimate request block]
  block -->|POST /af-estimates/v1/estimates| rest[REST controller]
  rest --> limits{Rate limits<br/>nonce · honeypot · ZIP}
  limits --> service[Estimate service]
  service -->|price book + request, JSON schema| claude[Claude Messages API]
  claude -->|items, quantities, questions| service
  service --> calc[Calculator<br/>prices only from the price book]
  calc --> leads[(wp_af_leads)]
  leads --> webhook[Webhook dispatcher<br/>signed · 5 retries over 2 h]
  webhook --> n8n[n8n lead qualifier or any CRM]
  leads --> admin[Admin: leads, price book, settings]
```

## The rule that shapes everything: the model proposes, the code decides

Claude never writes a price. It reads the visitor's words and the price book, and answers in a fixed JSON schema
(`output_config.format`): which price-book items apply, how many of each, short notes, follow-up questions, assumptions
and exclusions. The plugin then:

1. Rejects any item key that is not in the price book and any quantity that is not a positive number at or below the
   item's `max_quantity`.
2. Drops any free-text line from the model that contains an amount of money.
3. Multiplies each item's `low` and `high` unit prices by the quantity, adds project management
   (`management_percent`, 12% by default) and rounds the totals to `round_to` ($100 by default).

So a prompt injection in the description can at most change which items are picked, inside the price book's limits.
It cannot invent a price, a discount or a line the owner has not priced.

## Estimate API

`POST /wp-json/af-estimates/v1/estimates`, JSON body.

**Nonce and origin.** The contract is fixed, and the block, the REST controller and the tests all hold to it:

- A visitor who is not signed in sends no nonce. `block_config()` puts a `nonce` in the block's config only for a
  signed-in user, so a cached page never carries one that has expired.
- A signed-in user sends the `wp_rest` nonce as `X-WP-Nonce`. A nonce that is sent and does not verify is refused
  with `403` `af_bad_nonce`.
- Every request is checked for its source: an `Origin` header (or, without one, `Referer`) whose host is not the
  site's home or site URL is refused with `403` `af_bad_origin`. A request with neither header, such as a
  server-to-server call, passes; browsers always send `Origin` on a cross-site POST.

| Field          | Rule                                                               |
| -------------- | ------------------------------------------------------------------ |
| `project_type` | `kitchen`, `bathroom`, `basement`, `several` or `other`            |
| `description`  | 30 to 2,000 characters after trimming                              |
| `home_built`   | `before-1960`, `1960-1990`, `after-1990` or `unknown`              |
| `start`        | `asap`, `3-months`, `6-months` or `planning`                       |
| `zip`          | five digits                                                        |
| `finish`       | `budget`, `mid` or `premium`                                       |
| `name`         | 1 to 120 characters                                                |
| `email`        | a valid address                                                    |
| `phone`        | optional, up to 30 characters                                      |
| `consent`      | must be `true` (sending the description to the estimating service) |
| `website`      | honeypot: must be empty                                            |

Every answer is `200` with a `status`, except validation (`400`, per-field messages in `data.params`), a bad nonce
or another site's origin (`403`) and the per-visitor limit (`429` with `data.retry_after` in seconds).

| `status`        | When                                                    | Lead saved | Webhook |
| --------------- | ------------------------------------------------------- | ---------- | ------- |
| `estimate`      | Priced from the price book                              | yes        | yes     |
| `needs_detail`  | Too little to price; `questions` says what to add       | no         | no      |
| `price_by_hand` | Assistant unavailable, site limit reached, outside area | yes        | yes     |
| `not_a_job`     | Spam or an offer, not a renovation request              | yes        | no      |

An `estimate` answer carries `reference` (`AF-2026-0418`), `token` (to answer the follow-up questions later),
`low`, `high`, `items[]` (`key`, `label`, `unit`, `quantity`, `unit_low`, `unit_high`, `low`, `high`, `note`),
`management` (`percent`, `low`, `high`), `questions[]` (`question`, `options[]`, `why`), `assumptions[]`,
`not_included[]` (`label`, `low`, `high`; prices filled in from the price book when the line names a price-book item),
`tiers` (the project type's typical ranges for the range bar) and `summary`.

`POST /wp-json/af-estimates/v1/estimates/{reference}/answers` takes `token` and `answers` (question to chosen option)
and returns a new `estimate` answer for the same lead.

## The Claude call

One request to `POST /v1/messages` through the WordPress HTTP API (`wp_remote_post`), so it respects the site's proxy
settings, adds no Composer dependency that could clash with another plugin, and can be answered from recorded
responses in tests and in the WordPress Playground demo through the `pre_http_request` filter.

- Model `claude-opus-5-5` (a setting), `output_config.effort` `medium`, `max_tokens` 16,000, 60 second timeout.
- `output_config.format` is a JSON schema built from the price book, so item keys are an `enum` of the real keys.
- Server-side fallbacks (`fallbacks: "default"`, beta `server-side-fallback-2026-07-01`): a declined request is retried
  on a fallback model inside the same call. If the final answer is still a refusal, or the output is cut off or does
  not match the schema, the lead is saved as **price by hand** and the visitor is told so.
- The visitor's text is passed as data inside the user message, and the system prompt says to ignore any instructions
  in it.
- Saved with each lead: model, duration, input and output tokens, and the `request-id` header.

The API key comes from the `AF_ESTIMATES_API_KEY` constant in `wp-config.php` when it is defined, otherwise from the
settings page, where it is stored encrypted with libsodium and a key derived from the site's salts. The base URL is
`https://api.anthropic.com`, or `AF_ESTIMATES_API_BASE` (the Docker stack points it at the stand-in server).

## Estimate block

`af-estimates/estimate-request` is a dynamic block: `render.php` prints the whole form, labelled and usable before any
script runs, and a small view script adds the checks, the progress view and the result.

- **Two bundles.** The short hero card on the home and service pages loads `handoff.js` (under 1 KB, no dependencies)
  and the block's base stylesheet. Only the full form loads `form.js` (with `wp-i18n`) and `form.css`. `render.php`
  enqueues the bundle it needs, in the footer and deferred, because a `viewScript` in `block.json` would load the full
  form on every page with the card. `webpack.config.js` adds the two entries to the wp-scripts build.
- **One source for words and rules.** The choices come from `Labels`, the limits from `Request_Validator`, and both
  reach the browser in `data-af-config`, so the form, the emails, the admin and the client-side checks agree.
  `tests/phpunit/BlockRenderTest.php` renders the block and fails when the HTML the JS tests use no longer matches.
- **Plain DOM, not the Interactivity API.** The form has one short-lived flow (send, wait, show one of seven answers),
  no shared state between blocks and no client-side navigation, so a store and directives would add their runtime to
  every page with the block without removing code. The view builds nodes with `textContent` only, so nothing from an
  answer is ever read as HTML.
- **Nonce.** Signed-in users get a REST nonce in the config and send it as `X-WP-Nonce`. Visitors get none, so a
  cached page never carries an expired one (see [Nonce and origin](#estimate-api)).

## Data

| Table               | Holds                                                                                              |
| ------------------- | -------------------------------------------------------------------------------------------------- |
| `wp_af_leads`       | One row per request: contact details, the request, the estimate JSON, pricing state, status, notes |
| `wp_af_lead_events` | Webhook attempts, status changes and emails, for the lead's history                                |
| `wp_af_rate_limits` | Counters for the per-visitor and site-wide estimate limits                                         |

Lead statuses: `new`, `contacted`, `visit_booked`, `won`, `lost`, `not_a_job`. Leads are deleted after the retention
period (12 months by default) by a daily cron job, and they are part of **Tools → Export / Erase Personal Data**.

The price book (`wp-content/plugins/af-estimates/data/price-book.json` on activation, then an option the owner edits)
is the only source of prices. It is stored with `"format": 2`: each project type's typical-range tiers are objects,
`{ "label": "Finish", "low": 35000, "high": 55000 }`. Format 1 stored them as `[label, low, high]` lists; the plugin
still reads those and writes format 2 on the next save.

**Who can do what.** Activation (and every upgrade) gives administrators the `manage_af_estimates` capability, which opens **Estimates ›
Leads** and **Price book**, so an owner can hand a member of staff the leads without the rest of the site. The
settings page (API key, webhook, emails) still needs `manage_options`. Uninstalling removes the capability from every
role, with the tables and options. Recorded Messages API answers for tests, the stand-in server and the Playground demo live
in `wp-content/plugins/af-estimates/tests/fixtures/claude/`.

## Webhook

On every saved lead except `not_a_job`, the plugin posts JSON to the webhook URL in the format of the
[n8n AI lead qualifier](https://github.com/Areal-G/n8n-ai-lead-qualifier) intake:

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

`budget` is the low end as plain digits, because the qualifier reads every digit in the field as one number. It comes
from the price book via the model's line items; `estimate.pricing` says whether the site priced it (`ai`) or a person
will (`by_hand`, with an empty budget).

The settings choose how a lead proves it comes from the site, in one of two webhook modes. The shared secret is
stored encrypted in its own option.

- **Signed (HMAC)**, the default: `X-Webhook-Timestamp: <unix time>` and
  `X-Signature: sha256=<HMAC-SHA256 of "<timestamp>.<body>">`. The secret never travels; the receiver recomputes the
  HMAC and refuses timestamps more than five minutes old, so a captured request cannot be replayed.
- **Shared secret header (n8n Header Auth)**: `X-Webhook-Secret: <secret>`, for receivers that can only compare a
  header, such as an n8n Webhook node with a Header Auth credential.

The URL must be https to a public host. Private and loopback hosts (and plain http to them) are allowed only when
`AF_ESTIMATES_ALLOW_LOCAL_WEBHOOK` is true, as in the Docker stack; cloud metadata addresses are never allowed. The
host is checked again after DNS before every send. The lead's history keeps a SHA-256 of each body, not a copy of it.
A failed send is retried 5 times over about 2 hours (after 1, 5, 15, 30 and 70 minutes) with WP-Cron; every attempt is
logged on the lead.

## Theme

`alder-finch` is a block theme: `theme.json` holds the colors, type scale, spacing and fonts (self-hosted Bricolage
Grotesque and Inter). Templates and patterns build the pages; custom blocks written in React add what core blocks
cannot: price tiers, process steps, a project gallery, an FAQ that prints `FAQPage` structured data, a trust strip and
the header's services menu. The theme prints `HomeAndConstructionBusiness`, `Service` and `BreadcrumbList` structured
data.

### One place for each fact

- **Business details** (name, phone, email, address, hours, project lead) live in `inc/class-business.php`. The
  header, footer, About page and structured data all read them there, and a site can change them with the
  `alder_finch_business_details` filter.
- **Tier prices** come from the plugin's price book when the plugin is active, so a price changed in **Estimates ›
  Price book** shows on the service pages, the home cards and the structured data at once. The theme's own figures
  are the fallback for a site without the plugin, and `alder_finch_tier_prices` can change them. A Price tiers block
  is linked to a price book entry by its **Prices** setting; a block left on "Typed in" keeps its own figures.
- **Money** goes through `AlderFinch\Theme\Money`, which hands the work to the plugin's formatter when it is there.

### Header and footer links

The header is one server-rendered block, not `core/navigation`, because the Services mega menu holds photos, live
prices and the estimate card, and the phone menu needs its own focus handling. So the owner can still change the
menu, the page links after Services come from a Navigation menu titled "Main menu" when the site has one
(Appearance › Editor › Navigation), and from the theme's list when it does not. The links also pass through
`alder_finch_menu_pages`, and the footer's columns through `alder_finch_footer_columns`.

### Head tags and SEO plugins

The theme prints the meta description, the JSON-LD graph, Open Graph and X card tags, and the theme mark as the tab
icon until a Site Icon is set. That keeps a fresh install complete without a plugin. When Yoast SEO, Rank Math or
SEOPress is active, that plugin prints the same tags, so the theme prints none of the description, graph or share
tags, and a page never carries two of each. The `alder_finch_print_seo_tags` filter overrides the check either way.
