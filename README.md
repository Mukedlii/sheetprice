# SheetPrice — Price List & Menu for WordPress

Turn a public Google Sheet into a searchable, filterable price list or menu
on a WordPress site. Edit prices in the Sheet; the website follows.

- **Free plugin** (this repo, `plugin/`): connect a Google Sheet shared with
  "Anyone with the link" — no Google API key, no OAuth. Display it with the
  `[sheetprice id="..."]` shortcode or the Gutenberg block, with live search
  and a category filter, in a table or card layout. Refresh manually in one
  click; data is cached on the site, so visitors always see the last good
  copy even if Google is unreachable.
- **Pro service — €9/month per site** (sold separately via a
  merchant-of-record): automatic hourly sync plus a change history with
  one-click rollback. The Pro layer is a real external service: the plugin
  validates a license key against the hosted license service in `service/`,
  and only then schedules the hourly WP-Cron sync and records snapshots.
  Without a key the plugin stays fully functional in free mode — nothing in
  the free core is locked or crippled.

## Repository layout

```
plugin/    The WordPress plugin (GPL-2.0-or-later). This is the wp.org zip content.
service/   The license validation service (Vercel serverless function).
tests/     PHP unit tests, an integration harness with WP stubs, service tests.
```

## Quick start (site owner)

1. Install and activate the plugin.
2. In Google Sheets: File → Share → "Anyone with the link" for your price sheet.
3. WordPress admin → **SheetPrice** → add a list, paste the sheet link.
4. Put `[sheetprice id="menu"]` on a page (use the ID you chose).

## Development

```bash
php -l plugin/sheetprice.php            # lint all PHP files
php tests/run-tests.php                 # parser / fetcher / renderer unit tests
node tests/service-test.js              # license service unit tests

# Full integration harness (plugin + real license service over HTTP):
SHEETPRICE_KEYS='{"SP-TEST-KEY-0001":{"plan":"pro"}}' node tests/service-server.js 18099 &
php tests/harness.php

php tests/live-fetch.php                # fetches a real public Google Sheet end to end
```

## License service

See `service/README.md`. Keys are issued by editing the `SHEETPRICE_KEYS`
environment variable (JSON) on the deployment; the plugin validates against
`POST /api/validate` and caches the result for 24 hours.

## Launch checklist (not part of this codebase)

- [ ] Submit `plugin/` to wordpress.org (needs a wordpress.org account) and
      pass the manual review.
- [ ] Deploy `service/` to Vercel and set `SHEETPRICE_KEYS`.
- [ ] Create the €9/month Pro product + checkout link with the payment
      provider (merchant-of-record), and a small pricing page.
- [ ] Screenshots for the wp.org listing (placeholders listed in
      `plugin/readme.txt`).

## License

GPL-2.0-or-later — see the plugin header in `plugin/sheetprice.php`.
