# PWL Core Web Vitals Monitor

Monitor **Core Web Vitals**, **Performance**, **Accessibility**, **Best Practices**, and **SEO** directly inside WordPress using the official **Google PageSpeed Insights API v5** (CrUX field data & Lighthouse diagnostics).

Developed by **[Prime Web Labs](https://primeweblabs.com)**.

## Requirements

- **WordPress:** 6.0 or higher (Tested up to 7.2)
- **PHP:** 7.4 or higher
- **License:** GPLv2 or later

## Introduction

**PWL Core Web Vitals Monitor** integrates Google PageSpeed Insights v5 into your WordPress workflow so editors, developers, and site administrators can audit **LCP**, **INP**, **CLS**, **FCP**, **TTFB**, **Performance**, **Accessibility**, **Best Practices**, and **SEO** directly from post, page, custom post type, and taxonomy screens—without copying URLs into external tools.

Unlike plugins that store large JSON payloads in `wp_postmeta` or `wp_options`, this plugin uses dedicated, indexed custom database tables (`{$wpdb->prefix}pwl_cwv_results` and `{$wpdb->prefix}pwl_cwv_history`) to keep WordPress fast at scale.

## How It Works

1. **Authorized On-Demand Checks:** Only logged-in users whose role is enabled in **Role-Based Access Control** can view scores or trigger checks. No background cron jobs or automatic visitor-triggered API requests are made.
2. **PageSpeed Insights API v5 Request:** Clicking **Check** or **Refresh** sends an authenticated request to `https://www.googleapis.com/pagespeedonline/v5/runPagespeed` for `mobile` and/or `desktop` strategies.
3. **Caching & Custom Table Storage:** API responses are optionally cached in WordPress transients for your configured duration. Latest results and full normalized report summaries are stored in `{$wpdb->prefix}pwl_cwv_results`, and historical checks are logged in `{$wpdb->prefix}pwl_cwv_history`.
4. **Instant Modal View:** Clicking any cached score badge or **View** button opens the full report modal from saved data without re-querying Google's API.

## Key Features

### Complete PageSpeed Insights Report Modal
- **All 4 Lighthouse Categories:** Performance, Accessibility, Best Practices, and SEO gauges with expandable **Opportunities**, **Diagnostics**, **Passed Audits**, and **Not Applicable / Manual** checks (including resource tables).
- **CrUX Real-User Field Data:** `This URL` and `Origin` field metrics with Good / Needs Improvement / Poor distribution bars.
- **Lab Metrics & Screenshot:** Lighthouse timings (`FCP`, `LCP`, `TBT`, `CLS`, `Speed Index`, `TTI`, `TTFB`), validated page screenshot thumbnail, and analysis environment metadata.
- **Configurable Sections & Copy Summary:** Toggle which Lighthouse categories and report sections are analyzed and displayed, and copy a formatted summary to clipboard.

### Top-Level Admin Menu (`PWL Core Web Vitals`)
- **Check CWV Score:** Audit your Homepage or any custom/archive URL on demand and review the latest 20 checks.
- **Logs:** Full-width, searchable, filterable check history table (by URL/title, device, content type, and status) with pagination, automatic retention pruning, and CSV export.
- **Settings:** Tabbed configuration for **API & General**, **Placements & Buttons**, **History & Logs**, **Report Details**, and **Role-Based Access Control**.
- **About:** Plugin and developer details.

### Flexible Listing, Editor & Frontend Placements
- **List Tables:** Inline Mobile & Desktop score badges (clickable to open the modal), Refresh & View buttons, row actions, last-checked timestamps, and filters (`Good`, `Needs Improvement`, `Poor`, `Not Checked`) with slowest/fastest score sorting.
- **Editor Screens:** Place controls below the URL/Permalink (Classic Editor, Block Editor Document Summary panel, Term Edit form) and/or above the Update/Publish button, plus an optional **Check History Metabox** with AJAX pagination and CSV export.
- **Custom Button Labels:** Leave Check or View labels blank for compact icon-only buttons, or enter custom text.
- **Frontend Admin Bar Quick Check:** Optional admin bar item for authorized logged-in users showing cached Mobile & Desktop scores and opening the report modal directly on the live site.
- **Encrypted API Key Storage:** Encrypts your API key at rest using `libsodium` (with OpenSSL fallback) or supports defining `PWL_CWV_API_KEY` in `wp-config.php`.

## Performance Impact (Backend & Frontend)

- **Zero Public Frontend Overhead:** Public visitors and unauthorized roles never trigger plugin queries, CSS/JS enqueues, or external API requests.
- **Lightweight Frontend Admin Bar:** When enabled for authorized roles, only cached score data for the current page is read; live API checks only run on click.
- **Conditional Admin Assets:** Admin CSS, JavaScript, and Block Editor scripts load only on plugin screens and enabled post/taxonomy listing and editing screens.
- **No `wp_postmeta` or `wp_options` Bloat:** Latest results and check logs live in indexed custom tables (`pwl_cwv_results` and `pwl_cwv_history`), avoiding slow `meta_query` lookups on list table filters and keeping `wp_options` clean (`autoload = false` on plugin settings).

## Compatibility with WordPress Core Modules

- **Block Editor (Gutenberg) & Classic Editor:** Works natively in the Block Editor Document Summary panel (`block-editor.js`) and Classic Editor (`edit_form_after_title` / `post_submitbox_misc_actions`).
- **Custom Post Types & Taxonomies:** Supports `post`, `page`, public custom post types, `category`, `post_tag`, and public custom taxonomies.
- **WordPress Timezone, Roles & Settings API:** Respects the configured WordPress timezone for all timestamps/logs and integrates with WordPress user roles.
- **Clean Uninstall:** Deactivating preserves settings and history; deleting the plugin runs `uninstall.php` to drop custom tables and clean up options.

## Installation

1. Download the latest release `.zip` from [GitHub Releases](https://github.com/primeweblabs/pwl-core-web-vitals-monitor/releases/latest) and upload it via **Plugins → Add New → Upload Plugin** (or extract `pwl-core-web-vitals-monitor` into `/wp-content/plugins/`).
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **PWL Core Web Vitals → Settings → API & General** to add your Google PageSpeed Insights API key, select enabled post types/taxonomies, and click **Test API Connection**.

## Developer Filter

Map local or staging URLs before sending requests to Google PageSpeed Insights:

```php
add_filter( 'pwl_cwv_target_url', function ( $url ) {
    return $url;
} );
```

## External Services

This plugin connects to the **Google PageSpeed Insights API v5** (`https://www.googleapis.com/pagespeedonline/v5/runPagespeed`) only when an authorized logged-in user explicitly triggers a check or tests the API connection. No requests are made automatically for public visitors.

- **Data sent:** The target public URL, selected strategy (`mobile` or `desktop`), requested Lighthouse `category` parameters, and your API key (if configured).
- **Service provider:** Google LLC
- [Google Terms of Service](https://policies.google.com/terms)
- [Google Privacy Policy](https://policies.google.com/privacy)
- [Google PageSpeed Insights API Documentation](https://developers.google.com/speed/docs/insights/v5/get-started)

## Troubleshooting & FAQs

### Do I need a Google PageSpeed Insights API key? How do I fix `429` rate-limit errors?
- **Root Cause:** Unauthenticated requests share strict per-IP quotas, which can trigger HTTP `429 Too Many Requests` errors when checking multiple URLs.
- **Solution:** Generate a free API key using the [Google PageSpeed Insights API Get Started guide](https://developers.google.com/speed/docs/insights/v5/get-started), and save it under **PWL Core Web Vitals → Settings → API & General** (or define `PWL_CWV_API_KEY` in `wp-config.php`).

### Why does a draft, private, or local URL fail to check?
- **Root Cause:** Google PageSpeed Insights crawls pages over the public internet and cannot reach unpublished (`draft`, `pending`, `private`), password-protected, or `localhost`/private-network URLs.
- **Solution:** Publish the page or test a publicly accessible URL. For local/staging environments, use the `pwl_cwv_target_url` filter to map to a reachable URL.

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

- **GitHub:** https://github.com/primeweblabs/pwl-core-web-vitals-monitor
- **Download Latest Release:** https://github.com/primeweblabs/pwl-core-web-vitals-monitor/releases/latest
- **Website:** https://primeweblabs.com
