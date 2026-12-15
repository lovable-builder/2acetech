# 2acetech: system design

Status: written 15 Dec 2026 from the code at the tip of `add-start-script` (058675b) plus the cleanup commits on `cleanup/2acetech-20261215`. Everything below was read in the code unless marked **unverified**. Production (Hostinger, the live database, the live Supabase project) was not touched or inspected.

## 1. Purpose and audience

2acetech.pl is the **consumer** storefront (B2C, Poland): a WordPress + WooCommerce shop with a custom theme and five small plugins. Its audience is shoppers, not sellers. The B2B fulfilment site 2ace.pl is a separate repo (`2ace-website`) with different messaging; do not mix the two (see `/CLAUDE.md`).

The shop also hosts the **Seller Hub** plugin: the bridge to 2ACE fulfilment. Products created in 2ACE can be published as shop listings, the shop's stock follows 2ACE's, and orders that contain 2ACE products are sent to the 2ACE warehouse. The contract is `docs/bridge/` in the workspace root (`contract.md`, v1.2 approved 11 Dec 2026). Shelfbridge (a separate product by the owner, installed on the live store) is not part of this repo and is not documented here.

## 2. Architecture

```mermaid
flowchart LR
  Shopper -->|HTTPS| WP[WordPress + WooCommerce<br/>theme 2acetech]
  Admin[Shop admin / manager] -->|wp-admin| WP
  subgraph Plugins
    Hub[2ace-seller-hub]
    Pop[2ace-popups]
    Sea[2ace-seasons]
    Cln[2ace-product-cleaner]
    Pe[2ace-photo-editor]
  end
  WP --- Plugins
  Hub -->|Bearer key, JSON| Bridge[(2ACE Bridge API<br/>Supabase Edge Function bridge-api)]
  Cln -->|API key| LLM[DeepSeek or Anthropic API]
  Pe -->|service account JWT| Vertex[Google Vertex AI]
  Pop -->|via Photo Editor credentials| Vertex
  WP -->|wp_mail| Mail[SMTP / host mail]
  WP -.consent-gated.-> Meta[Meta Pixel] 
  WP -.consent-gated.-> Google[Site Kit / Google tags]
```

Runtime stack (from `package.json`, blueprints and plugin headers): WordPress latest, PHP 8.3 in the preview (plugins declare PHP 7.4+), WooCommerce. The repo contains only `wp-content/themes/2acetech` and `wp-content/plugins/2ace-*`; WordPress core, WooCommerce and Site Kit come from the host. There is no build step: PHP, CSS and JS are shipped as written. The only npm dependencies are dev tools for the local preview (`@wp-playground/cli`, `@fontsource-variable/manrope`).

## 3. Directory map

| Path | What it is |
|---|---|
| `wp-content/themes/2acetech/` | The theme. `functions.php` loads every file in `inc/`; `front-page.php` assembles the landing page from `template-parts/`; `woocommerce.php` is the shop wrapper; `template-contact.php` and `template-withdrawal.php` are page templates. Fonts are self-hosted; no third-party script loads without consent. |
| `wp-content/themes/2acetech/inc/` | One concern per file (see 3.1). |
| `wp-content/themes/2acetech/legal/` | Polish HTML texts (regulamin, privacy, cookies, delivery, returns, complaints, seller data). `inc/legal.php` creates missing pages as **drafts** for an administrator to review and publish. |
| `wp-content/themes/2acetech/languages/` | `2acetech.pot`, `pl_PL.po/.mo`. |
| `wp-content/plugins/2ace-seller-hub/` | Bridge client (section 6). |
| `wp-content/plugins/2ace-popups/` | Marketing pop-ups, coupons, leads, stats. |
| `wp-content/plugins/2ace-seasons/` | Seasonal looks (banner strip, colours, effects, mascot). |
| `wp-content/plugins/2ace-product-cleaner/` | Rewrites imported products in Polish with an LLM. |
| `wp-content/plugins/2ace-photo-editor/` | Removes text from product photos with Vertex AI. |
| `legal/` | Working drafts for the lawyer (`OPEN-ITEMS.md` etc.). Not deployed. |
| `brand/` | Original logo source. |
| `docs/` | `launch-checklist.md`, this file. Bridge docs live in the workspace root `docs/bridge/`. |
| `playground/` | Local preview setup (`setup.php`, `sample-products.php`, brand samples) and the regression tests (`test-*.php` with `blueprint.*-test.json`). Not part of the theme. |
| `blueprint*.json` | WordPress Playground blueprints for `npm start`, `start:products`, `start:pl`. |
| `.claude/` | Agent definitions and the `polish-ecommerce-legal-setup` skill (templates, lint scripts). |

### 3.1 Theme `inc/` by concern

- Storefront: `home.php`, `customizer*.php`, `banner.php`, `category-hero.php`, `categories.php`, `mega-menu.php`, `brands.php`, `brand-filter.php`, `shop-filters.php`, `product*.php`, `variable-price.php`, `deal.php`, `woocommerce.php`, `template-tags.php`, `art.php`, `demo-data.php` (demo content until a real product exists).
- Customer-facing compliance: `consent.php` (cookie banner, Consent Mode), `legal.php`, `withdrawal.php` (EU electronic withdrawal function), `shipping-text.php`, `emails.php`, `merchant-data.php` (structured data for Google), `google-signin-consent.php`, `meta-pixel.php`, `seo.php`.
- Forms: `contact.php`, `newsletter.php`, `withdrawal.php`, with the shared `rate-limit.php`.
- Accounts and reviews: `account-switch.php`, `customer-reviews.php`.

## 4. Data model

There is no custom SQL in the theme. State lives in WordPress/WooCommerce tables plus:

| Item | Where | Owner | Notes |
|---|---|---|---|
| `ace_withdrawal` post type | `wp_posts` | theme | One per withdrawal declaration: name, e-mail, order number, note, time. Private, no public UI. Capabilities map to `manage_woocommerce` (since this cleanup). |
| `ace_popup` post type, meta `_acepu` | `wp_posts`, `wp_postmeta` | popups | Pop-up definitions. |
| `{prefix}acepu_stats` | custom table (day, event counters) | popups | Created with `dbDelta` on activation / `acepu_db` version bump. |
| `{prefix}acepu_leads` | custom table | popups | **E-mail leads** with coupon, prize and the consent text shown. Personal data (GDPR). |
| `ace_hub_sellers` | option | hub | List of connected sellers; each API key sealed with libsodium secretbox. Legacy `ace_hub_connection` is migrated on first run. |
| `_ace_hub_conn`, `_ace_hub_sku` | product meta | hub | Which seller and 2ACE SKU a shop product belongs to. |
| `ace_hub_problems`, `ace_hub_last_sync` | options | hub | Operator-visible failures and last cron time. |
| `ace_pe_settings` | option | photo editor | Google service-account JSON (**stored unencrypted**, see risks). |
| `ace_pc_settings` | option | product cleaner | Provider choice and API keys (**unencrypted**). |
| `acepu_settings`, `aceseas_settings` | options | popups, seasons | Admin settings. |
| Theme mods | `theme_mods_2acetech` | theme | Store details, banners, scroll hero, etc. (Customizer). |
| `ace_consent` | browser cookie (180 days) | theme | `version.analytics.marketing`; strictly necessary. |
| Transients `ace_<bucket>_<md5(ip)>`, `acepu_rl_*`, `acepu_spin_*` | `wp_options` | theme, popups | Rate limits (1 h) and one-time spin tokens (3 days). |

There is no RLS in this repo: the shop has no Supabase access. Tenancy is enforced on the 2ACE side, where every Hub key resolves to exactly one organization (contract section 2); that code is in `2ace-website`, not here.

## 5. Entry points and their auth

### 5.1 Public (no login)

| Endpoint | Handler | Protection |
|---|---|---|
| `admin-post.php?action=ace_contact` | `inc/contact.php` | nonce, honeypot, 5 per hour per IP, sanitised fields, header-injection safe (`sanitize_text_field`) |
| `admin-post.php?action=ace_newsletter` | `inc/newsletter.php` | nonce, honeypot, 5 per hour per IP (added in this cleanup) |
| `admin-post.php?action=ace_withdrawal` | `inc/withdrawal.php` | nonce, honeypot, 10 per hour per IP; stores a private post and e-mails consumer and store |
| `POST /wp-json/ace-popups/v1/event` | popups `rest_event` | `permission_callback` is `__return_true` by design; allow-listed event names, only for published pop-ups, 240 per hour per IP |
| `POST /wp-json/ace-popups/v1/spin` | popups `rest_spin` | server draws the prize with `random_int`, 6 per hour per IP, one-time token |
| `POST /wp-json/ace-popups/v1/signup` | popups `rest_signup` | honeypot, e-mail validation, consent flag, 8 per hour per IP, one coupon per e-mail |

The WordPress nonce check on the three `admin-post` forms protects against cross-site posting, not against bots; the honeypot and rate limit do that. Page caches must not cache the form pages' nonce for long (**unverified** on the host).

### 5.2 Admin (nonce and capability on every handler)

All `admin_post_*` and `wp_ajax_*` handlers in the five plugins call `check_admin_referer` / `check_ajax_referer` and `current_user_can` (Hub, Product Cleaner and Photo Editor edits: `manage_woocommerce`; Seasons, Popups and Photo Editor settings: `manage_options`). The Hub menu is WooCommerce > 2ACE Fulfilment.

### 5.3 Outbound calls

| Caller | Target | Credential | Data sent |
|---|---|---|---|
| Seller Hub | `ACE_HUB_API` (default is the 2ACE Supabase Edge Function `bridge-api/v1`; override in `wp-config.php`) | per-seller Bearer key, `Idempotency-Key` on returns | SKUs, stock queries, order lines, shipping address, return lines |
| Product Cleaner | `api.deepseek.com` or `api.anthropic.com` | API key | Product titles, descriptions, attributes |
| Photo Editor / Popups AI | Google OAuth + Vertex AI | service-account JWT | Product photos, prompts |

## 6. Seller Hub flows (plugin 0.7.2)

```mermaid
sequenceDiagram
  participant A as Shop admin
  participant H as Seller Hub (WP)
  participant B as Bridge API (2ACE)
  A->>H: enter pairing code (admin_post ace_hub_pair)
  H->>B: POST /pair (code, seller id)
  B-->>H: API key (once)
  H->>H: seal key (libsodium), store in ace_hub_sellers
  loop every 5 min (WP-Cron ace_hub_cron)
    H->>B: events flush, order retry, order status, GET /stock
    H->>H: set shop stock = 2ACE sellable stock
  end
  Note over H,B: Order: WooCommerce status processing -> split by seller -> POST /orders per seller (external_ref)
  Note over H,B: Cancel / refund -> POST /orders/{ref}/cancel; shipped -> tracking pulled back, order completed when all parts shipped
  Note over H,B: Return: customer declaration -> admin accepts exact lines -> POST /returns (idempotent per withdrawal and seller)
```

- **Order**: `woocommerce_order_status_processing` splits the order by `_ace_hub_conn`. One fulfilment order per seller, keyed by an external reference. Retries are refused unless the Woo order is still `processing`, so a completed order can never create a second fulfilment order.
- **Stock**: the shop quantity is overwritten from 2ACE every 5 minutes; disconnecting a seller sets its products to stock 0.
- **Publishing**: listings 2ACE approved are created as Woo products; a SKU already used by another seller is refused. Edits to commercial fields send a shop event to 2ACE.
- **Return**: a withdrawal declaration is not a return until an administrator accepts it and selects lines and quantities. A failed call leaves it visibly pending.
- **Money**: no payment, commission or payout passes through the bridge.
- Other flows (billing, warehouse stock) are in `2ace-website`; **unverified here**.

## 7. Deployment, backup and rollback

- **Local preview**: `npm install && npm start` (WordPress Playground, port 9400); no PHP, MySQL or Docker needed.
- **Tests**: see section 9.
- **Production**: the launch checklist mentions Hostinger backups, so the host is probably Hostinger (**unverified**); how files reach the server (FTP, Git integration, plugin upload) is **unverified**. Per `/CLAUDE.md`: back up WordPress files and database before any live deploy, work on branches, and never push to `add-start-script`/`main` without the owner's review. The Hub README says plugins are installed by zipping the folder and uploading it.
- **Rollback**: restore the previous theme/plugin folder from the backup; the Hub keeps working state in options, so rolling the plugin back keeps connections, but a downgrade across 0.6 to 0.7 is not supported (0.7 migrates the single seller into a list and deletes `ace_hub_connection`).
- **Backups**: Hostinger backups or a plugin are required by the launch checklist; whether they are configured is **unverified**.

## 8. Configuration (names only, no values)

| Name | Where | Purpose |
|---|---|---|
| `ACE_HUB_SECRET` | `wp-config.php` constant (64 hex) | Key for sealing Hub API keys. If absent, a key derived from the site salts is used, so changing the salts makes stored keys unreadable (re-pair). |
| `ACE_HUB_API` | `wp-config.php` constant | Bridge base URL override. |
| `ACE_META_PIXEL_ID` | `wp-config.php` constant or Customizer | Meta Pixel ID. |
| `ace_pc_settings`, `ace_pe_settings` | options | LLM key, Google service account, entered in wp-admin. |
| Customizer "Store details" | theme mods | Company data, e-mail, phone, social links. |

No `.env` files exist in this repo. No secret is committed (checked file list; no keys, dumps or archives are tracked).

## 9. Tests

Each regression test is a pair: `playground/test-<name>.php` (runs inside WordPress Playground and writes `playground/_<name>-result.json`) and `playground/blueprint.<name>-test.json`. Run one with:

```sh
npx wp-playground-cli run-blueprint --blueprint=./playground/blueprint.<name>-test.json \
  --mount-before-install=./wp-content/themes/2acetech:/wordpress/wp-content/themes/2acetech \
  --mount=./wp-content/plugins:/wordpress/wp-content/plugins \
  --mount=./playground:/playground
```

There is no single runner and no CI. The tests print booleans or `PASS/FAIL` lines into JSON; a failure does not change the exit code, so read the result file. Baseline before this cleanup (47 blueprints): no `FAIL` lines; three assertions already false and left as they are: `brandfilter: hooked after category chips`, `cleaner: settings_page/has_key_notice`, `varprice: html_has_od_and_min` (the last one is likely the English test locale showing "from"; **unverified**).

## 10. Security model

- Server-side secrets: Hub keys sealed with libsodium; Cleaner keys and the Google service account are plain option values (admin-only, but visible in DB dumps and backups).
- All input is read through `wp_unslash` + `sanitize_*`/`absint`; output is escaped; SQL uses `$wpdb->prepare`. No `eval`, no unsanitised `innerHTML` with server data after this cleanup.
- Third-party scripts (Meta Pixel, Site Kit sign-in) are emitted as `type="text/plain"` and started by `consent.js` only after consent.
- The public popups REST routes are open by design and rate limited.
- Rate limits are per `REMOTE_ADDR`; behind a proxy or CDN that is the proxy's address, which makes limits stricter, not weaker.

## 11. Known risks and owner decisions

| # | Severity | Item | Status |
|---|---|---|---|
| 1 | Medium | Cleaner API keys and the Google service-account JSON are stored unencrypted in `wp_options`. Reusing the Hub's sealing approach would fix it, but changes how settings are stored and needs a migration. | Needs owner decision |
| 2 | Medium | `2ace-popups` post type uses default post capabilities, so Editors see the Pop-ups menu (saving is blocked by a `manage_options` check, so content cannot be changed, but it is not a clean boundary). | Needs owner decision (same fix as the withdrawals) |
| 3 | Low | Popups leads (e-mail, consent text) have no retention period or deletion on request beyond per-row delete; the privacy policy must match. | Needs owner/lawyer decision |
| 4 | Low | `inc/merchant-data.php` repeats shipping/returns numbers that also live in the published pages; they can drift apart. | Owner process |
| 5 | Low | Popups AI depends on the Photo Editor plugin's credentials; deactivating the editor disables popup AI. | Documented |
| 6 | Low | The Hub's default `ACE_HUB_API` is a hard-coded production Supabase URL (a public endpoint, not a secret). | Acceptable; override for staging |
| 7 | Info | No CI; tests need a manual run and a manual read of the result files. | Open |
| 8 | Info | The workspace has many untracked files (`playground/_*-result.json`, mascot PNGs) in the owner's main copy; none were touched. | Owner housekeeping |

## 12. Cleanup changelog (branch `cleanup/2acetech-20261215`)

1. Removed `2.png`, `3.png`, `4.png` (2.1 MB of unreferenced source images; still in history).
2. New `inc/rate-limit.php`: contact and withdrawal handlers use one helper (same transient keys and limits); the newsletter form gained a 5-per-hour limit (it could be used to flood the store inbox). Test: `playground/test-ratelimit.php`.
3. `ace_withdrawal` capabilities now map to `manage_woocommerce`; before, any Editor could read and delete consumers' declarations. Test: `playground/test-wdcaps.php` (failed for `editor` before, passes after).
4. Photo Editor admin script shows server error messages with `textContent` instead of `innerHTML`.
5. `docs/launch-checklist.md` section 3 corrected: the theme has its own consent banner; the checklist no longer tells the owner to add a second consent plugin.
6. This document.
