=== Blaze AI Discovery for WooCommerce ===
Contributors: blazecommerce
Tags: ai, seo, schema, woocommerce, chatgpt
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Make your WooCommerce store visible to AI shopping agents like ChatGPT, Google AI Mode, Perplexity, and Copilot.

== Description ==

AI shopping is growing. ChatGPT, Google AI Mode, Microsoft Copilot, and Perplexity are recommending and selling products inside conversations. Stores that are optimised for AI discovery get found. Stores that aren't, don't.

**Blaze AI Discovery for WooCommerce** helps independent store owners stay visible in the age of AI commerce — without giving up the control and ownership that made them choose WooCommerce in the first place.

= What it does =

**Track AI Traffic You Didn't Know You Had**
Most AI-referred visits hide in your analytics as "Direct" traffic. Our tracking detects visits from ChatGPT, Perplexity, Google AI Mode, Copilot, Claude, and Gemini using referrer headers, UTM parameters, and URL text fragments — then traces them all the way through to orders and revenue.

**Score Every Product for AI Readiness**
Each product gets a 0–100 score based on 10 criteria that AI agents use to decide whether to recommend it: title quality, description depth, images, brand, category, attributes, price, identifiers (SKU/GTIN), reviews, and shipping/returns policies. Actionable recommendations tell you exactly what to fix.

**Enhance Schema.org Markup Automatically**
Augments your existing schema (works alongside Yoast SEO, Rank Math, or standalone) with the additional Product properties that AI agents look for: brand, multiple images, GTIN, dimensions, color, material, itemCondition, shipping details, and return policies.

**Generate a ChatGPT Merchant Feed**
Creates a product feed file compatible with OpenAI's merchant specification. Validates every product against requirements and walks you through the submission process at chatgpt.com/merchants.

**Serve an llms.txt File**
Automatically generates and serves an llms.txt file at your site root, helping AI crawlers understand your store's structure, categories, and key pages.

**Audit Your Store's AI Readiness**
Eleven-point diagnostic checks everything that affects AI discoverability: SSL, REST API, existing schema, product data quality, site speed, robots.txt AI crawler rules, AI crawler access, Google for WooCommerce status, and more.

= Key Features =

* AI traffic attribution dashboard with platform breakdown and revenue tracking
* Per-product AI readiness scoring with actionable fix recommendations
* Enhanced Schema.org/JSON-LD that augments Yoast SEO or Rank Math (never duplicates)
* ChatGPT merchant product feed generator with validation
* Google Merchant Center data quality audit
* Automatic llms.txt generation
* Store readiness audit with 11 diagnostic checks
* AI crawler access check — finds out whether ChatGPT, Claude, Perplexity and other AI crawlers can actually reach your store, from your server and from outside your network, and links you to the fix for your CDN/firewall
* AI Visibility — see how often ChatGPT and Google AI mention your store, which pages they cite and who gets named instead (monthly, previous calendar month)
* Order attribution — traces AI-referred visits through to WooCommerce orders
* Zero-config — starts tracking the moment you activate
* Works on cached sites (Kinsta, WP Engine, SiteGround, Cloudways, shared hosting)
* Optional cloud checks — off by default, one click to enable
* Privacy-conscious — the visitor's IP and browser are combined into a salted, irreversible hash, but the referring AI platform, landing page URL, UTM parameters and (for AI crawlers) the raw user-agent string are stored as-is; all of it is deleted after 90 days

= How It Works With Caching =

Unlike server-side-only tracking that fails on cached pages, our tracker uses the same proven architecture as Independent Analytics: a lightweight inline script (delay-loaded via requestIdleCallback for zero performance impact) that sends data to a local REST endpoint. Works perfectly with full-page caching, edge caching, and CDNs.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/blaze-ai-discovery-for-woocommerce/` or install directly through the WordPress plugin screen.
2. Activate the plugin through the Plugins screen.
3. Visit **AI Discovery** in your WordPress admin sidebar — the dashboard starts showing data immediately.

No configuration required. AI traffic tracking begins on activation. Product scoring and store audit run automatically.

== Frequently Asked Questions ==

= Does this slow down my site? =

No. The tracking script is delay-loaded using requestIdleCallback (runs only when the browser is idle) and only fires a network request when an AI referral is detected — which is less than 1% of visits. Schema injection adds under 5ms to page render. Heavy operations like batch scoring run in the background via Action Scheduler.

= Does it work with Yoast SEO or Rank Math? =

Yes. The plugin detects which SEO plugin you're using and augments its schema output using the plugin's own filter hooks. It never creates duplicate schema blocks. Tested with Yoast SEO, Yoast WooCommerce SEO, and Rank Math.

= What AI platforms can it detect? =

ChatGPT (via UTM parameters and referrer), Perplexity (referrer), Google AI Mode/Overviews (URL text fragments), Microsoft Copilot (referrer), Claude (referrer), Gemini (referrer), and Grok (referrer). It also detects AI bot crawlers like GPTBot, PerplexityBot, and ClaudeBot via user-agent matching.

= Can it track AI traffic to specific orders? =

Yes. When a visitor arrives from an AI platform, the plugin sets a first-party cookie. When that visitor completes checkout, the order is tagged with the AI source. The dashboard shows AI-attributed orders and revenue.

= Why does the dashboard say "your actual AI traffic may be higher"? =

Industry benchmarks show approximately 70% of AI-referred traffic arrives without identifiable headers (especially from mobile apps). We detect what we can via referrer headers, UTM parameters, and text fragments, but some AI traffic is fundamentally undetectable with current technology. We believe in being transparent about this.

= What is llms.txt? =

llms.txt is an emerging standard (similar to robots.txt) that helps AI crawlers understand your website. It lists your store name, description, product categories, and key pages in a structured text format served at /llms.txt.

= Can you push the feed to OpenAI for me? =

Not yet. The plugin generates the CSV; you upload it to the SFTP endpoint OpenAI provides once your merchant application is approved. If you are in the merchant programme and want automatic delivery, post on the support forum and we will work with you. The generated feed file is saved under `wp-content/uploads/blazeaid/` and, like the rest of your uploads directory, is publicly readable at that URL — it contains only the same product data already visible on your storefront.

= Does it work on cached sites? =

Yes. The tracking uses client-side JavaScript (like Google Analytics) that works regardless of server-side page caching. Tested on Kinsta, WP Engine, SiteGround, Cloudways, and shared hosting. Tracking signatures embedded in cached pages expire after two full days; if your page cache keeps HTML longer than that, visits from those stale pages are silently skipped. Adjust with the blazeaid_signature_window_days filter.

= Where is the data stored? =

All data is stored locally in your WordPress database. Optional cloud checks send only your store's public URL, one public product URL, your store's domain, country, locale, up to five product category names and version numbers — and only after you enable them. See External Services below for the full list.

== Screenshots ==

1. AI Discovery Dashboard — AI-referred visits, orders and revenue by platform
2. Product AI Readiness — every product scored with actionable recommendations
3. Store Readiness Audit — diagnostic checklist including AI crawler rules
4. ChatGPT Feed — generate, validate and download a spec-compliant CSV feed
5. AI Visibility — monthly ChatGPT and Google AI mentions, cited pages and who gets named instead

== Changelog ==

= 1.1.0 =
* New "AI Visibility" page (AI Discovery → AI Visibility) — monthly report of how often ChatGPT and Google AI mention your store, which of your pages they cite and which domains get named instead (previous calendar month); fetched in the background from api.blazecommerce.io (DataForSEO LLM Mentions data) when cloud checks are on, never on page load
* New "AI Crawler Access" audit row — per-crawler verdicts (GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, PerplexityBot, Google-Extended, bingbot) from robots.txt, your server's bot log and, with cloud checks on, an outside-in probe; dashboard alert when an AI shopping assistant is blocked; "How to fix this" links per blocking layer (Cloudflare, Wordfence, Sucuri, Kinsta, robots.txt)
* Site verification endpoint `/wp-json/blazeaid/v1/ping` (plugin id, version and a random site token only) so the cloud service can confirm the plugin is installed before probing
* Security hardening: ALTCHA bypass restricted to the exact tracking route; tracking beacon signed with an HMAC day bucket; per-visitor write throttles and daily write caps; attribution cookie whitelist with the Secure flag; hidden and password-protected products excluded from the ChatGPT feed
* Retention cleanup and the daily feed refresh are now scheduled on activation and upgrade
* Privacy-policy guide text for the WordPress Privacy Policy screen
* "Re-run Audit" now runs in the background and the page polls for the result, so slow checks no longer hit the PHP time limit
* Robots.txt audit row now uses the same RFC 9309 parser as the crawler-access row
* New filters: blazeaid_audit_checks, blazeaid_fix_urls, blazeaid_cloud_base_url, blazeaid_daily_write_caps, blazeaid_signature_window_days

= 1.0.1 =
* ChatGPT feed now follows the current OpenAI product feed spec: CSV output, item_id, url, target_countries, store_country, is_eligible_search, is_eligible_checkout, variant fields, is_digital, gtin/mpn
* Feed validator updated to the new required fields
* AI crawler detection updated for 2026 user agents (OAI-SearchBot, Claude-SearchBot, Perplexity-User, Meta, Amazon, CCBot, Bytespider) with training/retrieval classification
* Cloud checks (PageSpeed) are now opt-in with a one-click consent screen; readme disclosure corrected
* Added blazeaid_bot_user_agents, blazeaid_bot_classes and blazeaid_feed_entry filters
* Build now ships a Composer-generated autoloader
* Feed falls back to the store name when a product has no brand (filter: blazeaid_feed_default_brand)

= 1.0.0 =
* Initial release
* AI traffic attribution dashboard with multi-platform detection
* Product AI readiness scoring with 10 criteria
* Schema.org enhancement compatible with Yoast SEO and Rank Math
* ChatGPT merchant feed generator with validation
* Google Merchant Center data quality audit
* llms.txt auto-generation
* Store readiness audit with 11 diagnostic checks
* Order attribution through WooCommerce checkout
* Bot crawler detection and logging

== External Services ==

This plugin can connect to Blaze Commerce cloud services. These connections are **off by default** and only run after you click "Enable cloud checks" in the plugin (WP admin → AI Discovery → Store Audit). You can turn them off again at any time from the same screen.

**Blaze Commerce cloud services** (`*.blz.au` and `api.blazecommerce.io`), operated by Blaze Commerce ([https://blazecommerce.io](https://blazecommerce.io), [privacy policy](https://blazecommerce.io/privacy-policy/))

* PageSpeed check — Sends your store's public homepage URL to `https://pagespeed.blz.au/webhook/ps`, which calls Google PageSpeed Insights ([terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy)) and returns Lighthouse scores. Runs when the store audit runs.
* Data sent: your store's public homepage URL only. No customer, order, product or user data.
* Data retained: the proxy stores nothing. The returned score is saved in your own WordPress database as part of the audit results.

* Crawler access check — Sends your store's public URL, one public product URL and the plugin/WordPress/WooCommerce/PHP version numbers to `https://api.blazecommerce.io/v1/crawler-access`, which fetches those public pages with AI crawler user-agents and returns what each crawler saw. Fetches are made through Evomi's proxy network ([terms](https://evomi.com/legal/terms-of-service), [privacy](https://evomi.com/legal/privacy-policy)) so the store is tested from residential and datacenter IP addresses. Before the first probe the service makes a single inbound request to `https://<store>/wp-json/blazeaid/v1/ping` to confirm the plugin is installed; that endpoint returns only the plugin id, version and a random site token (no personal data). Runs when the store audit runs and only after you enable cloud checks.
* Data sent: your store's public URL, one public product URL, and version numbers. No customer, order or user data.
* Data retained: call metadata (site URL, timestamp, response codes) is retained for service operation and abuse prevention; no customer or order data is ever sent. The per-crawler result is saved in your own WordPress database as part of the audit results.

* AI Visibility report — Once a month (on the 2nd at 03:00 UTC, in the background via Action Scheduler) and when you click "Refresh" on the AI Visibility page, sends your store's registrable domain, store country, site locale, up to five product category names and the plugin/WordPress/WooCommerce/PHP version numbers to `https://api.blazecommerce.io/v1/visibility`. The service looks up how often ChatGPT and Google AI mentioned your domain in the previous calendar month, which of your pages they cited and which other domains were named, using DataForSEO's LLM Mentions data ([terms](https://dataforseo.com/terms-of-service), [privacy](https://dataforseo.com/privacy-policy)), and returns a report that the plugin renders on the AI Visibility page. The same inbound `ping` verification described above is made before the first request. Never runs while a page loads, and only after you enable cloud checks.
* Data sent: your store's registrable domain, country, locale, up to five product category names, and version numbers. No customer, order or user data.
* Data retained: call metadata (site URL, timestamp, response codes) is retained for service operation and abuse prevention, and the monthly report is cached by the service per domain and calendar month; no customer or order data is ever sent. The returned report is saved in your own WordPress database and removed when cloud checks are turned off or the plugin is uninstalled.

All other features — attribution, scoring, schema, feed generation, llms.txt, the remaining audit checks — run entirely on your server. If cloud checks are off, no request leaves your site.

== Upgrade Notice ==

= 1.1.0 =
New AI Visibility page (AI Discovery → AI Visibility): with cloud checks on, a monthly report of ChatGPT and Google AI mentions of your store (your domain, country, locale and up to five category names are sent to api.blazecommerce.io). Cloud checks now also test AI crawler access from outside your network (store URL + one product URL sent to api.blazecommerce.io). Retention cleanup now runs: attribution data older than the retention period (90 days by default) is deleted after upgrade.

= 1.0.1 =
Feed format changed to CSV per OpenAI spec — regenerate and re-upload your feed. Cloud checks now require one-click opt-in.

= 1.0.0 =
Initial release. Install to start tracking AI traffic and improving your store's AI discoverability.
