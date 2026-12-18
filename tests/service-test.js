/**
 * Unit tests for the SheetPrice license validation handler.
 * Usage: node tests/service-test.js
 */
'use strict';

process.env.SHEETPRICE_KEYS = JSON.stringify({
  'SP-TEST-KEY-0001': { plan: 'pro', expires: '2099-01-01' },
  'SP-EXPIRED-0002': { plan: 'pro', expires: '2000-01-01' },
  'SP-BOUND-0003': { plan: 'pro', site: 'customer.example' },
  'SP-FOREVER-0004': { plan: 'pro' },
});

const handler = require('../service/api/validate.js');

let pass = 0;
let fail = 0;

function mockRes() {
  return {
    statusCode: null,
    payload: null,
    status(code) {
      this.statusCode = code;
      return this;
    },
    json(body) {
      this.payload = body;
      return this;
    },
  };
}

async function run(name, req, check) {
  const res = mockRes();
  await handler(req, res);
  try {
    check(res);
    pass++;
    console.log('  PASS  ' + name);
  } catch (err) {
    fail++;
    console.log('  FAIL  ' + name + ' — ' + err.message + ' (got ' + JSON.stringify(res.payload) + ')');
  }
}

function assert(cond, msg) {
  if (!cond) throw new Error(msg);
}

(async () => {
  console.log('License service');

  await run('health check', { method: 'GET' }, (res) => {
    assert(res.statusCode === 200, 'status 200');
    assert(res.payload.ok === true, 'ok flag');
  });

  await run('valid key', { method: 'POST', body: { key: 'SP-TEST-KEY-0001', site: 'https://any.example' } }, (res) => {
    assert(res.payload.valid === true, 'valid');
    assert(res.payload.plan === 'pro', 'plan pro');
    assert(res.payload.expires_at === '2099-01-01', 'expires passed through');
  });

  await run('valid non-expiring key', { method: 'POST', body: { key: 'SP-FOREVER-0004', site: 'https://x.example' } }, (res) => {
    assert(res.payload.valid === true, 'valid');
    assert(res.payload.expires_at === null, 'no expiry');
  });

  await run('wrong key rejected', { method: 'POST', body: { key: 'SP-WRONG-KEY', site: 'https://any.example' } }, (res) => {
    assert(res.payload.valid === false, 'invalid');
  });

  await run('expired key rejected', { method: 'POST', body: { key: 'SP-EXPIRED-0002', site: 'https://any.example' } }, (res) => {
    assert(res.payload.valid === false, 'invalid');
    assert(res.payload.expired === true, 'expired flag');
  });

  await run('site-bound key: matching site ok', { method: 'POST', body: { key: 'SP-BOUND-0003', site: 'https://www.customer.example/menu' } }, (res) => {
    assert(res.payload.valid === true, 'valid');
  });

  await run('site-bound key: other site rejected', { method: 'POST', body: { key: 'SP-BOUND-0003', site: 'https://other.example' } }, (res) => {
    assert(res.payload.valid === false, 'invalid');
    assert(res.payload.error === 'site_mismatch', 'site_mismatch error');
  });

  await run('missing key is a 400', { method: 'POST', body: {} }, (res) => {
    assert(res.statusCode === 400, 'status 400');
    assert(res.payload.valid === false, 'invalid');
  });

  await run('string body is parsed', { method: 'POST', body: JSON.stringify({ key: 'SP-TEST-KEY-0001' }) }, (res) => {
    assert(res.payload.valid === true, 'valid');
  });

  await run('PUT rejected', { method: 'PUT', body: {} }, (res) => {
    assert(res.statusCode === 405, 'status 405');
  });

  console.log('\n' + pass + ' passed, ' + fail + ' failed');
  process.exit(fail > 0 ? 1 : 0);
})();
