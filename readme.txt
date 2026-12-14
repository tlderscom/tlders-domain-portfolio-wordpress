=== TLDers Domain Portfolio Manager ===
Contributors: tlders
Tags: domain portfolio, domain management, domain expiry, renewal reminder, domain investing
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: tlders-core
Stable tag: 0.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Keep track of every domain you own: expiry dates from the registries, renewal reminders by email, costs and value, and CSV import and export.

== Description ==

* **My Domains** (admin only): registrar, registration and expiry dates, auto-renew, name servers, status, renewal cost, purchase price and date, estimated value, notes and groups.
* **Filled from RDAP:** registrar, dates and name servers come from the registry, for new domains, on request, in bulk and in a daily background refresh.
* **Renewal reminders:** one daily email at 60, 30, 7 and 1 days before expiry (configurable), never sent twice.
* **Portfolio summary**, a dashboard widget, bulk add, and CSV import and export with protection against spreadsheet formulas.

= TLDers Pro =

Everything above is free and complete. The optional TLDers Pro add-on adds:
* registrar sync for Namecheap, GoDaddy and Cloudflare
* Slack, Discord and webhook renewal alerts
* a profit and loss report with sale price and date
* listing a domain for sale in TLDers Domain Marketplace in one click

= Your data =

Deleting the plugin stops the daily jobs. Your domains and settings are kept unless you tick **Delete a TLDers plugin's data when the plugin is deleted** on the TLDers dashboard first.

= External services =

Domain names in your portfolio are sent to the IANA RDAP bootstrap service (https://data.iana.org, privacy: https://www.icann.org/privacy/policy) and to the registries' RDAP servers to read their registration data. No other data is sent.

== Changelog ==

= 0.2.3 =
* Filter and escape output (WordPress.org plugin review).
* Requires TLDers Core 0.4.0.

= 0.2.2 =
* Deleting the plugin with the data option ticked now removes its categories too.

= 0.2.1 =
* Tested with WordPress 7.1. Code fixes found by Plugin Check.

= 0.2.0 =
* Free vs Pro: Pro feature declarations and hooks for TLDers Pro.
* Requires TLDers Core 0.3.0.

= 0.1.0 =
* First release.
