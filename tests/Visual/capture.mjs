// Visual regression harness (dev only). Captures full-page screenshots of the given /app paths at the five
// approved viewports in light and dark, and reports horizontal overflow, console errors and failed requests.
//
//   SMS_EMAIL=... SMS_PASSWORD=... node tests/Visual/capture.mjs /app/style-guide [/app/other ...]
//
// Env: SMS_BASE (default http://127.0.0.1:8000), SMS_OUT (default tests/Visual/output, git-ignored).
// Use LOCAL development credentials only. Never point this at production.
import { chromium } from '@playwright/test';
import { mkdirSync } from 'node:fs';

const base = process.env.SMS_BASE ?? 'http://127.0.0.1:8000';
const out = process.env.SMS_OUT ?? 'tests/Visual/output';
const email = process.env.SMS_EMAIL;
const password = process.env.SMS_PASSWORD;
const guest = process.env.SMS_GUEST === '1'; // capture public pages (e.g. /app/login) without signing in
const paths = process.argv.slice(2);

if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    console.error('Refusing to run against a non-local base URL: ' + base);
    process.exit(2);
}
if ((!guest && (!email || !password)) || paths.length === 0) {
    console.error('Usage: SMS_EMAIL=.. SMS_PASSWORD=.. node tests/Visual/capture.mjs /app/path [...]   (or SMS_GUEST=1 for public pages)');
    process.exit(2);
}

const viewports = [
    ['1440x900', 1440, 900],
    ['1366x768', 1366, 768],
    ['768x1024', 768, 1024],
    ['390x844', 390, 844],
    ['360x800', 360, 800],
];

mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
const results = [];

for (const theme of ['light', 'dark']) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: 'light' });
    await context.addInitScript((t) => localStorage.setItem('dark-theme', t), theme);
    const page = await context.newPage();
    const problems = [];
    page.on('console', (m) => m.type() === 'error' && problems.push('console: ' + m.text().slice(0, 160)));
    page.on('pageerror', (e) => problems.push('pageerror: ' + e.message.slice(0, 160)));
    page.on('response', (r) => r.status() >= 400 && problems.push(`http ${r.status()}: ${r.url()}`));

    if (!guest) {
        await page.goto(base + '/app/login');
        await page.locator('input[type="email"]').first().fill(email);
        await page.locator('input[type="password"]').first().fill(password);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL((u) => !u.pathname.endsWith('/login'));
    }

    for (const path of paths) {
        for (const [label, w, h] of viewports) {
            await page.setViewportSize({ width: w, height: h });
            problems.length = 0;
            await page.goto(base + path, { waitUntil: 'networkidle' });
            await page.waitForTimeout(400);
            // SMS_SCROLL=<px> scrolls the main content area first, to inspect the lower part of a long page.
            if (process.env.SMS_SCROLL) await page.evaluate((y) => { const m = document.querySelector('main'); if (m) m.scrollTop = y; }, Number(process.env.SMS_SCROLL));
            await page.waitForTimeout(150);
            const isDark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            const name = `${path.replace(/\W+/g, '_').replace(/^_|_$/g, '')}__${label}__${theme}.png`;
            // The signed-in shell is exactly one viewport tall (content scrolls inside <main>), so only guest pages need fullPage.
            await page.screenshot({ path: `${out}/${name}`, fullPage: guest });
            results.push({ file: name, themeApplied: isDark ? 'dark' : 'light', overflowPx: overflow, problems: [...problems] });
        }
    }
    await context.close();
}

await browser.close();
console.table(results.map((r) => ({ file: r.file, theme: r.themeApplied, overflowPx: r.overflowPx, problems: r.problems.length })));
for (const r of results.filter((x) => x.problems.length)) console.log(r.file, r.problems);
