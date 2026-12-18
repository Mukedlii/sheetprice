=== SheetPrice — Price List & Menu ===
Contributors: sheetprice
Tags: price list, menu, google sheets, spreadsheet, table, restaurant menu
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn a Google Sheet into a searchable price list or menu on your site. Edit prices in the Sheet — your website follows.

== Description ==

You already keep your prices in a Google Sheet. SheetPrice shows that Sheet on your WordPress site as a clean, searchable, filterable price list or menu — no copy-pasting into WordPress, no web designer for every price change.

**How it works**

1. In Google Sheets, share your price list with "Anyone with the link".
2. Paste the link into SheetPrice (no Google API key, no account connection).
3. Put `[sheetprice id="menu"]` on any page — or use the SheetPrice block in the editor.
4. Click "Refresh now" whenever prices change. Visitors can search and filter by category instantly.

**Free features**

* Unlimited lists (price list, menu, drinks, services…)
* Search box and category filter on the front end
* Table or card layout, responsive, works with any theme
* Data is cached on your site — if Google is unreachable, your visitors still see the last fetched copy
* Shortcode and Gutenberg block

**Pro service (optional, €9/month per site)**

SheetPrice Pro is a hosted service, not locked plugin code: with a license key, your lists sync automatically every hour, and every change is stored in a history with one-click rollback ("yesterday's menu back"). The free plugin stays fully functional without a key — you just refresh manually.

== Installation ==

1. Upload the `sheetprice` folder to `/wp-content/plugins/`, or install the zip via Plugins → Add New → Upload.
2. Activate the plugin.
3. Go to **SheetPrice** in the admin menu, add a list, paste your Google Sheet link (shared with "Anyone with the link").
4. Add `[sheetprice id="your-list-id"]` to a page, or insert the "SheetPrice List" block.

== Frequently Asked Questions ==

= Do I need a Google API key or a Google account connection? =

No. SheetPrice reads the public CSV export of your sheet. The sheet only needs to be shared as "Anyone with the link can view".

= Which columns should my sheet have? =

The first row is treated as column headers. Name one column "Category" (or "Kategória", "Type", "Group"…) and the front end gets a category filter automatically. Everything else is displayed as-is, so prices like "3 200 Ft", "$4.50" or "€12.00" all work.

= What happens if the sheet is deleted or Google is down? =

Your site keeps showing the last successfully fetched copy, and the admin shows the fetch error. Nothing breaks on the front end.

= Is the Pro service required? =

No. The free plugin is complete: connect sheets, refresh manually, display with search and filters. Pro only adds automatic hourly sync and the change history with rollback, which are performed by the hosted service.

= Does SheetPrice work for a restaurant menu? =

Yes — that is one of its main uses. Use the card layout and a Category column (Starters, Mains, Desserts…) and your menu becomes searchable and filterable.

== Screenshots ==

1. A price list on the front end with search and category filter (table layout).
2. The same list in the card layout.
3. The SheetPrice admin page: lists, cache status and "Refresh now".
4. The Pro change history with one-click rollback.

== External services ==

This plugin connects to the following external services:

* **Google Sheets (docs.google.com)** — when you (or the Pro sync) refresh a list, the plugin downloads the public CSV export of the Google Sheet you connected, from `docs.google.com`. This is necessary to display your sheet's data. No data about your site or visitors is sent; the request only identifies the sheet ID you entered. Google's terms: https://policies.google.com/terms — privacy: https://policies.google.com/privacy
* **SheetPrice license service (sheetprice-service.vercel.app)** — only if you enter a Pro license key, the plugin sends the key and your site URL to the license service to validate the key (on save, and at most once every 24 hours afterwards). This is necessary for the Pro automatic sync service to know which sites are subscribed. No visitor data is ever sent. The endpoint URL can be changed in the plugin settings if you run your own license service.

No other external requests are made, and no tracking of any kind is included.

== Changelog ==

= 1.0.0 =
* Initial release: Google Sheet price lists and menus with search, category filter, table/card layouts, shortcode and Gutenberg block, manual refresh, cached fallback.
* Pro service support: license key validation, automatic hourly sync, change history with one-click rollback.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
