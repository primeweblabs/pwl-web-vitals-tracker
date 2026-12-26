# PWL Web Vitals Tracker
Contributors: primeweblabs  
Tags: core web vitals, pagespeed insights, web performance, lighthouse, seo  
Requires at least: 6.0  
Tested up to: 7.2  
Requires PHP: 7.4  
Stable tag: 1.0.0  
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html  

Monitor Core Web Vitals, Performance, Accessibility, Best Practices, and SEO in WordPress via Google PageSpeed Insights.

## Description

**A WordPress Core Web Vitals and PageSpeed Monitoring Plugin**

[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B%20(Tested%207.2)-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![Latest Release](https://img.shields.io/github/v/release/primeweblabs/pwl-web-vitals-tracker?label=Release)](https://github.com/primeweblabs/pwl-web-vitals-tracker/releases/latest)

**A WordPress plugin to monitor and track Google Core Web Vitals, PageSpeed scores, Performance, Accessibility, Best Practices, and SEO across posts, pages, custom post types, taxonomies, and external URLs using the Google PageSpeed Insights API.**

Developed by **[Prime Web Labs](https://primeweblabs.com)** · [Download Latest Release](https://github.com/primeweblabs/pwl-web-vitals-tracker/releases/latest)

[Metrics](#supported-core-web-vitals-and-performance-metrics) · [Content Types](#supported-content-types--urls) · [Features](#key-features) · [Screenshots](#screenshots) · [Performance Impact](#performance-impact-backend--frontend) · [Installation](#installation-on-wordpress) · [FAQs](#troubleshooting--faqs)

Whether you need a **WordPress Core Web Vitals plugin**, a **WordPress PageSpeed Insights plugin**, or a complete **WordPress performance monitoring plugin**, **PWL Web Vitals Tracker** brings real-user CrUX data and Lighthouse diagnostics directly into your dashboard—with historical tracking and **CSV export** built in.

### Why Choose PWL Web Vitals Tracker?
- **Zero Public Frontend Overhead:** Never loads CSS, JavaScript, database queries, or external API calls for public visitors.
- **Dedicated Custom Database Tables:** Stores persistent scores and historical check logs in indexed custom tables (`pwl_wvt_results` and `pwl_wvt_history`) with zero `wp_postmeta` bloat and non-autoloaded settings (`autoload = false`).
- **Historical Tracking & CSV Export:** Logs every Mobile and Desktop audit with search, filters, retention pruning, and one-click CSV export.
- **Complete Content & External URL Coverage:** Monitor WordPress content types, archives, and external URLs side by side from one place.

## Supported Core Web Vitals and Performance Metrics

PWL Web Vitals Tracker combines **Field Data (CrUX)** and **Lab Data (Lighthouse)** so you can evaluate both real-world visitor experience and controlled diagnostic runs:

- **Field Data (Chrome User Experience Report / CrUX):** Reflects real-world Chrome user performance over the last 28 days for both **This URL** and **Origin** (with Good / Needs Improvement / Poor distribution bars).
- **Lab Data (Google Lighthouse):** Synthetic tests run in a controlled environment to help you debug bottlenecks, compare changes before/after optimization, and inspect Opportunities and Diagnostics.

### Core Web Vitals & Performance Metrics
- **Largest Contentful Paint (LCP)**
- **Interaction to Next Paint (INP)**
- **Cumulative Layout Shift (CLS)**
- **First Contentful Paint (FCP)**
- **Time to First Byte (TTFB)**
- **Total Blocking Time (TBT)**
- **Speed Index**
- **Time to Interactive (TTI)**

### Lighthouse Audit Categories
- **Performance**
- **Accessibility**
- **Best Practices**
- **SEO**

## Supported Content Types & URLs

Unlike tools limited to basic pages, PWL Web Vitals Tracker supports auditing and tracking across your entire WordPress site and beyond:

- **WordPress Pages**
- **WordPress Posts**
- **Custom Post Types**
- **Categories and Tags**
- **Custom Taxonomies**
- **Homepage**
- **Archive URLs**
- **External Website URLs**

## Requirements

- **WordPress:** 6.0 or higher (Tested up to 7.2)
- **PHP:** 7.4 or higher
- **License:** GPLv2 or later

## How It Works

1. **Authorized On-Demand Checks:** Only logged-in users whose role is enabled in **Role-Based Access Control** can view scores or trigger checks. No background cron jobs or automatic visitor-triggered API requests are made.
2. **PageSpeed Insights API Request:** Clicking **Check** or **Refresh** sends an authenticated request to the Google PageSpeed Insights API v5 (`https://www.googleapis.com/pagespeedonline/v5/runPagespeed`) for `mobile` and/or `desktop` strategies.
3. **Caching & Custom Table Storage:** API responses are optionally cached in WordPress transients for your configured duration. Persistent results and full normalized report summaries are stored in `{$wpdb->prefix}pwl_wvt_results`, while chronological checks are logged in `{$wpdb->prefix}pwl_wvt_history`.
4. **Instant Modal View:** Clicking any cached score badge or **View** button opens the full report modal from saved data without re-querying Google's API.

## Key Features

### Complete PageSpeed Insights Report Modal
- **All 4 Lighthouse Categories:** Performance, Accessibility, Best Practices, and SEO gauges with expandable **Opportunities**, **Diagnostics**, **Passed Audits**, and **Not Applicable / Manual** checks (including resource tables).
- **CrUX Real-User Field Data:** `This URL` and `Origin` field metrics with Good / Needs Improvement / Poor distribution bars.
- **Lab Metrics & Screenshot:** Lighthouse timings, validated page screenshot thumbnail, and analysis environment metadata.
- **Configurable Sections & Copy Summary:** Toggle which Lighthouse categories and report sections are analyzed and displayed, and copy a formatted summary to clipboard.

### Top-Level Admin Menu (`PWL Web Vitals`)
- **Check CWV Score:** Audit your Homepage, archive routes, or any external URL on demand and review the latest 20 checks.
- **Logs:** Full-width, searchable, filterable check history table (by URL/title, device, content type, and status) with pagination, automatic retention pruning, and CSV export.
- **Settings:** Tabbed configuration for **API & General**, **Placements & Buttons**, **History & Logs**, **Report Details**, and **Role-Based Access Control**.
- **About:** Plugin and developer details.

### Flexible Listing, Editor & Frontend Placements
- **List Tables:** Inline Mobile & Desktop score badges (clickable to open the modal), Refresh & View buttons, row actions, last-checked timestamps, and filters (`Good`, `Needs Improvement`, `Poor`, `Not Checked`) with slowest/fastest score sorting.
- **Editor Screens:** Place controls below the URL/Permalink (Classic Editor, Block Editor Document Summary panel, Term Edit form) and/or above the Update/Publish button, plus an optional **Check History Metabox** with AJAX pagination and CSV export.
- **Custom Button Labels:** Leave Check or View labels blank for compact icon-only buttons, or enter custom text.
- **Frontend Admin Bar Quick Check:** Optional admin bar item for authorized logged-in users showing cached Mobile & Desktop scores and opening the report modal directly on the live site.
- **Encrypted API Key Storage:** Encrypts your API key at rest using `libsodium` (with OpenSSL fallback) or supports defining `PWL_WVT_API_KEY` in `wp-config.php`.

## Screenshots

> Add your screenshot images under `docs/screenshots/` in the repository to render them directly on GitHub:

1. **Main Dashboard with Performance Scores** — Inline Mobile & Desktop score badges, filters, and quick actions (`docs/screenshots/dashboard-scores.png`)
2. **Mobile and Desktop Report Modal** — Category gauges, CrUX field distribution bars, lab metrics, and expandable audits (`docs/screenshots/report-modal.png`)
3. **Historical Performance Logs** — Full-width searchable and filterable check history with CSV export (`docs/screenshots/history-logs.png`)
4. **Plugin Settings Screen** — Tabbed configuration for API key, placements, history retention, report sections, and roles (`docs/screenshots/plugin-settings.png`)

## Performance Impact (Backend & Frontend)

- **Zero Public Frontend Overhead:** Public visitors and unauthorized roles never trigger plugin queries, CSS/JS enqueues, or external API requests.
- **Lightweight Frontend Admin Bar:** When enabled for authorized roles, only cached score data for the current page is read; live API checks only run on click.
- **Conditional Admin Assets:** Admin CSS, JavaScript, and Block Editor scripts load only on plugin screens and enabled post/taxonomy listing and editing screens.
- **Scalable Database Design:** Persistent results and check logs live in indexed custom tables (`pwl_wvt_results` and `pwl_wvt_history`), avoiding slow `meta_query` lookups on list table filters and keeping `wp_options` clean (`autoload = false` on plugin settings, with only optional short-lived API response transients when enabled).

## Compatibility with WordPress Core

- **Block Editor (Gutenberg) & Classic Editor:** Works natively in the Block Editor Document Summary panel (`block-editor.js`) and Classic Editor (`edit_form_after_title` / `post_submitbox_misc_actions`).
- **Custom Post Types & Taxonomies:** Supports `post`, `page`, public custom post types, `category`, `post_tag`, and public custom taxonomies.
- **WordPress Timezone, Roles & Settings API:** Respects the configured WordPress timezone for all timestamps/logs and integrates with WordPress user roles.
- **Clean Uninstall:** Deactivating preserves settings and history; deleting the plugin runs `uninstall.php` to drop custom tables and clean up options.

## Installation on WordPress

1. Download the latest release `.zip` from [GitHub Releases](https://github.com/primeweblabs/pwl-web-vitals-tracker/releases/latest) and upload it via **Plugins → Add New → Upload Plugin** (or extract `pwl-web-vitals-tracker` into `/wp-content/plugins/`).
2. Activate **PWL Web Vitals Tracker** through the **Plugins** screen in WordPress.
3. Navigate to **PWL Web Vitals → Settings → API & General** to add your Google PageSpeed Insights API key, select enabled post types/taxonomies, and click **Test API Connection**.

## Developer Reference

### Define API Key in `wp-config.php`
Optionally define your Google PageSpeed Insights API key as a PHP constant instead of saving it in the database:

```php
define( 'PWL_WVT_API_KEY', 'your-google-pagespeed-insights-api-key' );
```

### Target URL Filter
Map local or staging URLs before sending requests to Google PageSpeed Insights:

```php
add_filter( 'pwl_wvt_target_url', function ( $url ) {
    return $url;
} );
```

## External Services

This plugin connects to the **Google PageSpeed Insights API** (`https://www.googleapis.com/pagespeedonline/v5/runPagespeed`) only when an authorized logged-in user explicitly triggers a check or tests the API connection. No requests are made automatically for public visitors.

- **Data sent:** The target public URL, selected strategy (`mobile` or `desktop`), requested Lighthouse `category` parameters, and your API key (if configured).
- **Service provider:** Google LLC
- [Google Terms of Service](https://policies.google.com/terms)
- [Google Privacy Policy](https://policies.google.com/privacy)
- [Google PageSpeed Insights API Documentation](https://developers.google.com/speed/docs/insights/v5/get-started)

## Troubleshooting & FAQs

### Do I need a Google PageSpeed Insights API key? How do I fix `429` rate-limit errors?
- **Root Cause:** Unauthenticated requests share strict per-IP quotas, which can trigger HTTP `429 Too Many Requests` errors when checking multiple URLs.
- **Solution:** Generate a free API key using the [Google PageSpeed Insights API Get Started guide](https://developers.google.com/speed/docs/insights/v5/get-started), and save it under **PWL Web Vitals → Settings → API & General** (or define `PWL_WVT_API_KEY` in `wp-config.php`).

### Why does a draft, private, or local URL fail to check?
- **Root Cause:** Google PageSpeed Insights crawls pages over the public internet and cannot reach unpublished (`draft`, `pending`, `private`), password-protected, or `localhost`/private-network URLs.
- **Solution:** Publish the page or test a publicly accessible URL. For local/staging environments, use the `pwl_wvt_target_url` filter to map to a reachable URL.

### Why do lab metrics (such as TBT or TTFB) differ slightly from `pagespeed.web.dev`?
- **Root Cause:** Lighthouse lab tests run in simulated cloud environments where network conditions, origin server load, and page cache warmth vary between runs.
- **Solution:** Compare trends over time and rely on the **CrUX Field Data** section for real-user performance over the past 28 days.

### Why is CrUX Field Data missing for some URLs?
- **Root Cause:** Google's Chrome User Experience Report only publishes URL-level or Origin-level metrics when a page or domain receives sufficient real-world Chrome traffic over a 28-day window.
- **Solution:** Check the **Origin** tab inside CrUX Field Data if URL-level data is unavailable, or use **Lab Metrics** and **Opportunities** until traffic grows.

### Why are scores, columns, or the Frontend Admin Bar missing for a post type or user?
- **Root Cause:** The post type, taxonomy, placement, or user role is not enabled in Settings.
- **Solution:** Enable the content type under **Settings → API & General**, enable the placement or **Frontend Admin Bar** under **Settings → Placements & Buttons**, and enable the user's role under **Settings → Role-Based Access Control**.

### Why did a check time out or return a connection/firewall error?
- **Root Cause:** If the target URL's server response time (TTFB) or page load is too slow, Google's PageSpeed Insights service itself can time out — meaning the same URL may also fail directly on `pagespeed.web.dev`. Restrictive PHP `max_execution_time` limits or a WAF/CDN rule (such as Cloudflare bot protection) blocking Google's PageSpeed crawler can also cause failures.
- **Solution:** Test the URL directly on [pagespeed.web.dev](https://pagespeed.web.dev/) to confirm whether the issue is at the origin/URL level, warm your page cache and optimize slow TTFB or heavy queries, run **Test API Connection** in Settings, and ensure your CDN/WAF allows PageSpeed Insights requests.

## Repository & Support

- **Support Email:** [help@primeweblabs.com](mailto:help@primeweblabs.com)
- **GitHub Repository:** https://github.com/primeweblabs/pwl-web-vitals-tracker
- **Download Latest Release:** https://github.com/primeweblabs/pwl-web-vitals-tracker/releases/latest
- **Website:** https://primeweblabs.com
