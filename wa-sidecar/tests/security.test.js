'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
process.env.WA_SECRET = 'ci-active-secret';
process.env.WA_SECRET_PREVIOUS = 'ci-previous-secret';
const { requireSecret, validateSessionKey } = require('../src/middleware/auth');
const { isDuplicate } = require('../src/utils/messageDedup');

function result() {
    return { code: 200, status(code) { this.code = code; return this; }, json(data) { this.data = data; return this; } };
}

test('secret rotation accepts current and previous, rejects missing/wrong', () => {
    for (const secret of ['ci-active-secret', 'ci-previous-secret']) {
        let allowed = false;
        requireSecret({ headers: { 'x-wa-secret': secret } }, result(), () => { allowed = true; });
        assert.equal(allowed, true);
    }
    const res = result();
    requireSecret({ headers: {}, path: '/', method: 'POST' }, res, () => assert.fail('unauthorised'));
    assert.equal(res.code, 401);
});

test('session paths reject traversal', () => {
    const res = result();
    validateSessionKey({ params: { sessionKey: '../../etc' } }, res, () => assert.fail('unsafe path'));
    assert.equal(res.code, 400);
});

test('dedup is scoped per session and per contact', () => {
    assert.equal(isDuplicate('s1', '628111111111', 'id1', 'data'), false);
    assert.equal(isDuplicate('s1', '628111111111', 'id1', 'data'), true);
    assert.equal(isDuplicate('s2', '628111111111', 'id1', 'data'), false);
    assert.equal(isDuplicate('s1', '628222222222', 'id1', 'data'), false);
});

test('patched archive and WhatsApp packages load successfully', async () => {
    assert.ok(require('whatsapp-web.js').Client);
    assert.ok(require('unzipper').Parse);
    const files = require('archiver-utils').file.expand({ cwd: __dirname }, '*.test.js');
    assert.ok(files.includes('security.test.js'));
    const puppeteer = await import('puppeteer');
    assert.equal(typeof puppeteer.default.launch, 'function');
});
