// Run against isolated HTML fixtures produced by AvmLettersTest (see docs/AVM_LETTERS.md).
const {chromium} = require('playwright');
const fs = require('fs');
const path = require('path');
const assert = require('node:assert/strict');
const project = path.resolve(__dirname, '../..');
const fixtures = process.env.AVM_LETTER_PREVIEW_DIR;
if (!fixtures) throw new Error('Set AVM_LETTER_PREVIEW_DIR to the generated fixture directory.');
function markup(name) {
    const html = fs.readFileSync(path.join(fixtures, name + '.html'), 'utf8');
    const start = html.indexOf('<div class="avm-letters">');
    const configEnd = html.indexOf('</script>', html.indexOf('id="letter-config"')) + 9;
    return '<!doctype html><html><head><link rel="stylesheet" href="http://localhost/backend/css/avm-letters.css"><link rel="stylesheet" href="http://localhost/vendor/quill/quill.snow.css"></head><body>' + html.slice(start, configEnd) + '<script src="http://localhost/vendor/quill/quill.js"></script><script src="http://localhost/backend/js/avm-letters.js"></script></body></html>';
}
(async () => {
    const browser = await chromium.launch({headless:true, ...(process.env.CHROME_EXECUTABLE ? {executablePath:process.env.CHROME_EXECUTABLE} : {})});
    try {
        const page = await browser.newPage({viewport:{width:1440,height:1100}});
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            const file = path.resolve(project, 'public', '.' + url.pathname);
            if (url.hostname === 'localhost' && file.startsWith(project + '/public/') && fs.existsSync(file) && fs.statSync(file).isFile()) await route.fulfill({path:file});
            else await route.abort();
        });
        await page.setContent(markup('editor'));
        await page.waitForSelector('.ql-editor');
        await page.fill('#recipient', 'The Director\nExample Company\nLagos');
        await page.fill('#subject', 'Live preview test');
        await page.locator('.ql-editor').fill('Dear Sir/Madam,\nThis letter updates while typing.');
        await page.waitForFunction(() => document.querySelector('#letter-preview').textContent.includes('updates while typing')).catch(async error => { console.error({errors, preview:await page.locator('#letter-preview').innerText(), status:await page.locator('#editor-status').innerText()}); throw error; });
        assert.match(await page.locator('#letter-preview').innerText(), /Live preview test/);
        // A single very long paragraph exercises the DOM-range split, not only block pagination.
        const longText = 'Formatted long letter paragraph preserving all words and printable space. '.repeat(210);
        await page.locator('.ql-editor').fill(longText);
        await page.waitForFunction(() => document.querySelectorAll('.avm-letter-page').length > 2);
        const visibleText = await page.locator('#letter-preview').innerText();
        assert.equal((visibleText.match(/Formatted long letter/g) || []).length, 210);
        assert.equal(await page.locator('.paper-content').evaluateAll(nodes => nodes.every(n => n.scrollHeight <= n.clientHeight + 2)), true);
        await page.locator('.ql-editor').fill('Dear Sir/Madam,\nThank you for your continued support.');
        await page.waitForFunction(() => document.querySelectorAll('.avm-letter-page').length === 1);
        const submitted = await page.evaluate(() => {
            const form = document.getElementById('letter-form');
            form.addEventListener('submit', e => e.preventDefault(), {once:true});
            form.dispatchEvent(new Event('submit', {bubbles:true,cancelable:true}));
            return new FormData(form).get('body');
        });
        assert.match(submitted, /Thank you/);
        assert.match(submitted, /<p>/);
        await page.setContent(markup('settings'));
        await page.fill('#company_name', 'Avenue Montaigne Preview');
        await page.fill('#signer_name', 'AVM Manager');
        const image = path.join(project,'public/images/logo/avm-bills-logo.png');
        for (const type of ['letterhead','signature','stamp']) await page.setInputFiles('#' + type + '_file', image);
        await page.waitForFunction(() => document.querySelectorAll('#letter-preview img').length === 3);
        assert.match(await page.locator('#letter-preview').innerText(), /AVM Manager/);
        await page.fill('#top_mm', '65');
        await page.waitForFunction(() => parseFloat(document.querySelector('.paper-content').style.top) > 240);
        // Image load should settle rather than cause an infinite render cycle.
        const firstPage = await page.locator('.avm-letter-page').elementHandle();
        await page.waitForTimeout(500);
        assert.equal(await firstPage.evaluate(el => el.isConnected), true);
        await page.setViewportSize({width:390,height:844});
        assert.equal(await page.locator('#letterhead-form').isVisible(), true);
        assert.equal(await page.locator('.paper-scroll').evaluate(el => el.clientWidth < el.scrollWidth), true);
        assert.deepEqual(errors, []);
        console.log('PASS: typing, rich text submission, long paragraph pagination, all uploads, margins, stable images, mobile preview.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
