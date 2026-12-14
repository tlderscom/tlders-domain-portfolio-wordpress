# TLDers Domain Portfolio Manager

Keep track of every domain you own, in WordPress: expiry dates pulled from the registries, renewal reminders by email, costs and value, CSV import/export, and a dashboard widget.

**Requires:** [TLDers Core](https://github.com/tlderscom/tlders-core-wordpress) **0.4.0 or newer**.
**Requirements:** WordPress 6.5+, PHP 8.0+.

## Features
- **My Domains** under the TLDers menu (admin only, never public). Each domain has its registrar, registration and expiry dates, auto-renew flag, name servers, status (active, developed, parked, for sale, sold, expired), renewal cost, purchase price and date, estimated value, private notes, and groups.
- **Filled from RDAP:** registrar, dates and name servers come straight from the registry. This happens automatically for new domains, on request ("Fill from RDAP when I save"), as a bulk action, and through a daily background refresh (20 domains per day, each refreshed weekly). Titles are cleaned up automatically, so `https://www.Example.com/` becomes `example.com`.
- **Renewal reminders:** one daily email digest at 60, 30, 7 and 1 days before expiry (configurable). It never sends the same reminder twice, and starts over automatically after you renew. Auto-renew domains are skipped unless you turn that on.
- **Domain list:** shows the soonest expiry first, with days left highlighted, plus registrar, renewal cost, status and value.
- **Dashboard widget:** domains expiring in the next 90 days.
- **Portfolio summary** at **TLDers → Portfolio**: domains held, yearly renewal cost, money invested, estimated value, upcoming expiries, and breakdowns by registrar and extension.
- **Bulk add:** paste a list of domains, one per line.
- **CSV import/export:** columns `domain, registrar, registered, expires, auto_renew, status, renewal_cost, currency, purchase_price, purchase_date, estimated_value, notes`. Exported cells are protected against spreadsheet formula injection.

## Free and Pro
Everything above is free and complete. [TLDers Pro](https://tlders.com/) adds:
- **Registrar sync:** Namecheap, GoDaddy and Cloudflare.
- **Webhook renewal alerts.**
- **Profit and loss report:** with sale price and date.
- **One-click listing** in Domain Marketplace.

**Hooks** (version 0.2.0):
- `tlders_pf_fields` filters the domain fields.
- `tlders_pf_reminders_due` runs with the due reminders.

## Your data
Deleting the plugin keeps domains unless **Delete a TLDers plugin's data when the plugin is deleted** is ticked on the TLDers dashboard. See `uninstall.php`.

## Install
Copy this folder to `wp-content/plugins/tlders-domain-portfolio/` (the folder must be named `tlders-domain-portfolio`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.

Reminders use WP-Cron. On low-traffic sites, set up a real system cron that calls `wp-cron.php` so the reminders go out on time.
