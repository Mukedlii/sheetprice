/**
 * Local HTTP wrapper around the Vercel-style validate handler, so the PHP
 * harness can exercise the real license flow over HTTP.
 *
 * Usage: SHEETPRICE_KEYS='{"SP-TEST-KEY-0001":{"plan":"pro"}}' node tests/service-server.js [port]
 */
'use strict';

const http = require('http');
const handler = require('../service/api/validate.js');

const port = parseInt(process.argv[2] || '18099', 10);

const server = http.createServer((req, res) => {
  let raw = '';
  req.on('data', (chunk) => {
    raw += chunk;
  });
  req.on('end', async () => {
    let body = {};
    if (raw) {
      try {
        body = JSON.parse(raw);
      } catch (err) {
        body = {};
      }
    }
    const mockReq = { method: req.method, body, headers: req.headers };
    const mockRes = {
      statusCode: 200,
      status(code) {
        this.statusCode = code;
        return this;
      },
      json(payload) {
        res.writeHead(this.statusCode, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify(payload));
        return this;
      },
    };
    try {
      await handler(mockReq, mockRes);
    } catch (err) {
      res.writeHead(500, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ valid: false, error: 'server_error' }));
    }
  });
});

server.listen(port, '127.0.0.1', () => {
  console.log('sheetprice license service listening on http://127.0.0.1:' + port);
});
