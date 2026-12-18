# SheetPrice license service

A single Vercel serverless function that validates SheetPrice Pro license
keys for the WordPress plugin.

## Endpoint

- `GET  /api/validate` — health check: `{ ok: true, service: "sheetprice-license", version: "1.0.0" }`
- `POST /api/validate` — body `{ "key": "...", "site": "https://example.com" }`
  - known, unexpired key → `{ "valid": true, "plan": "pro", "expires_at": "2027-06-01" | null }`
  - unknown key → `{ "valid": false, "plan": null }`
  - expired key → `{ "valid": false, "plan": "pro", "expired": true, "expires_at": "..." }`
  - key bound to another site → `{ "valid": false, "plan": "pro", "error": "site_mismatch" }`

## Keys

Keys are held in the `SHEETPRICE_KEYS` environment variable (JSON object):

```json
{
  "SP-7F3K-9Q2M-4X8D": { "plan": "pro", "expires": "2027-06-01", "site": "customer-site.com" },
  "SP-TEST-KEY-0001": { "plan": "pro" }
}
```

- `plan` — always `"pro"` for now.
- `expires` — optional ISO date; omit for non-expiring keys.
- `site` — optional host binding (protocol/`www.`/path are ignored when comparing).

Issue a key by adding an entry and redeploying (or updating the env var in
the Vercel dashboard — env changes apply to new invocations).

## Deploy

This folder is the Vercel project root. Connect the GitHub repo and set the
project's Root Directory to `service/`, or deploy from this folder:

```bash
cd service
vercel deploy --prod
```

Then set `SHEETPRICE_KEYS` in the Vercel project settings and point the
plugin at `https://<your-deployment>/api/validate` (the plugin default is
`https://sheetprice-service.vercel.app/api/validate`; it can be overridden
per site in the plugin settings or with the `SHEETPRICE_SERVICE_URL`
constant in `wp-config.php`).

## Tests

From the repository root:

```bash
node tests/service-test.js        # unit tests of the handler
node tests/service-server.js &    # local HTTP wrapper on :18099 (for the PHP harness)
```
