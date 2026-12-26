// Editor regression tests run without a server-side account or real quota writes.
// Validate the only allowed metadata. ToolAccessTest exercises the actual grants.
const assert = require('node:assert/strict');

module.exports = function interceptExport(route, origin) {
    const req = route.request();
    if (req.method() !== 'POST' || req.url() !== origin + '/outils/telechargement') return null;
    const body = req.postDataJSON();
    assert.deepEqual(Object.keys(body).sort(), ['fingerprint', 'pages', 'tool']);
    assert.match(body.fingerprint, /^[a-f0-9]{64}$/);
    assert.ok(Number.isInteger(body.pages) && body.pages > 0);
    assert.ok(['pdf-form', 'pdf-editor', 'image-converter', 'image-pdf', 'pdf-image', 'pdf-converter', 'word-image'].includes(body.tool));
    return route.fulfill({json: {status: 'free'}});
};
