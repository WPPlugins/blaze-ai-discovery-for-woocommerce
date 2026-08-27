=== Blaze AI Discovery for WooCommerce ===
Contributors: blazecommerce
Tags: ai, seo, schema, woocommerce, chatgpt
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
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
Ten-point diagnostic checks everything that affects AI discoverability: SSL, REST API, existing schema, product data quality, site speed, robots.txt AI crawler rules, Google for WooCommerce status, and more.

= Key Features =

* AI traffic attribution dashboard with platform breakdown and revenue tracking
* Per-product AI readiness scoring with actionable fix recommendations
* Enhanced Schema.org/JSON-LD that augments Yoast SEO or Rank Math (never duplicates)
* ChatGPT merchant product feed generator with validation
* Google Merchant Center data quality audit
* Automatic llms.txt generation
* Store readiness audit with 10 diagnostic checks
* Order attribution — traces AI-referred visits through to WooCommerce orders
* Zero-config — starts tracking the moment you activate
* Works on cached sites (Kinsta, WP Engine, SiteGround, Cloudways, shared hosting)
* Optional cloud checks — off by default, one click to enable
* GDPR-friendly — no PII stored, only irreversible visitor hashes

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

Not yet. The plugin generates the CSV; you upload it to the SFTP endpoint OpenAI provides once your merchant application is approved. If you are in the merchant programme and want automatic delivery, post on the support forum and we will work with you.

= Does it work on cached sites? =

Yes. The tracking uses client-side JavaScript (like Google Analytics) that works regardless of server-side page caching. Tested on Kinsta, WP Engine, SiteGround, Cloudways, and shared hosting.

= Where is the data stored? =

All data is stored locally in your WordPress database. Optional cloud checks send only your store URL, and only after you enable them.

== Screenshots ==

1. AI Discovery Dashboard — AI-referred visits, orders and revenue by platform
2. Product AI Readiness — every product scored with actionable recommendations
3. Store Readiness Audit — diagnostic checklist including AI crawler rules
4. ChatGPT Feed — generate, validate and download a spec-compliant CSV feed

== Changelog ==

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
* Store readiness audit with 10 diagnostic checks
* Order attribution through WooCommerce checkout
* Bot crawler detection and logging

== External Services ==

This plugin can connect to Blaze Commerce cloud services. These connections are **off by default** and only run after you click "Enable cloud checks" in the plugin (WP admin → AI Discovery → Store Audit). You can turn them off again at any time from the same screen.

**Blaze Commerce cloud services** (`*.blz.au`), operated by Blaze Commerce ([https://blazecommerce.io](https://blazecommerce.io), [privacy policy](https://blazecommerce.io/privacy))

* PageSpeed check — Sends your store's public homepage URL to `https://pagespeed.blz.au/webhook/ps`, which calls Google PageSpeed Insights ([terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy)) and returns Lighthouse scores. Runs when the store audit runs.
* Data sent: your store's public homepage URL only. No customer, order, product or user data.
* Data retained: the proxy stores nothing. The returned score is saved in your own WordPress database as part of the audit results.

All other features — attribution, scoring, schema, feed generation, llms.txt, the remaining audit checks — run entirely on your server. If cloud checks are off, no request leaves your site.

== Upgrade Notice ==

= 1.0.1 =
Feed format changed to CSV per OpenAI spec — regenerate and re-upload your feed. Cloud checks now require one-click opt-in.

= 1.0.0 =
Initial release. Install to start tracking AI traffic and improving your store's AI discoverability.
