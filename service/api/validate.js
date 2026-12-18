/**
 * SheetPrice license validation service (Vercel serverless function).
 *
 * POST /api/validate   { "key": "...", "site": "https://example.com" }
 *   -> 200 { "valid": true,  "plan": "pro", "expires_at": "2027-06-01" }
 *   -> 200 { "valid": false, "plan": null }
 * GET  /api/validate   -> health check { ok: true, service, version }
 *
 * Keys live in the SHEETPRICE_KEYS environment variable as JSON:
 *   {
 *     "SP-XXXX-XXXX": { "plan": "pro", "expires": "2027-06-01", "site": "example.com" },
 *     "SP-YYYY-YYYY": { "plan": "pro" }
 *   }
 * - "expires" is optional (omit for non-expiring keys).
 * - "site" is optional; when present, the key only validates for that host.
 */

'use strict';

const SERVICE_VERSION = '1.0.0';

function loadKeys() {
  try {
    const parsed = JSON.parse(process.env.SHEETPRICE_KEYS || '{}');
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch (err) {
    return {};
  }
}

function safeParseJson(text) {
  try {
    return JSON.parse(text);
  } catch (err) {
    return {};
  }
}

function normalizeSite(site) {
  return String(site || '')
    .trim()
    .toLowerCase()
    .replace(/^https?:\/\//, '')
    .replace(/^www\./, '')
    .replace(/\/.*$/, '');
}

module.exports = async function handler(req, res) {
  if (req.method === 'GET') {
    return res.status(200).json({
      ok: true,
      service: 'sheetprice-license',
      version: SERVICE_VERSION,
    });
  }

  if (req.method !== 'POST') {
    return res.status(405).json({ valid: false, error: 'method_not_allowed' });
  }

  const body =
    typeof req.body === 'string' ? safeParseJson(req.body) : req.body || {};
  const key = String(body.key || '').trim();
  const site = String(body.site || '').trim();

  if (!key) {
    return res.status(400).json({ valid: false, error: 'missing_key' });
  }

  const record = loadKeys()[key];
  if (!record) {
    return res.status(200).json({ valid: false, plan: null });
  }

  const plan = record.plan || 'pro';

  if (record.expires && Date.parse(record.expires) < Date.now()) {
    return res.status(200).json({
      valid: false,
      plan,
      expired: true,
      expires_at: record.expires,
    });
  }

  if (record.site && site && normalizeSite(record.site) !== normalizeSite(site)) {
    return res.status(200).json({ valid: false, plan, error: 'site_mismatch' });
  }

  return res.status(200).json({
    valid: true,
    plan,
    expires_at: record.expires || null,
  });
};
