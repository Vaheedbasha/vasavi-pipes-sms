// Shell interaction checks (dev only): sidebar groups, collapse + persistence, drawer, command palette,
// theme switch, account menu, notification bell, wire:navigate. Prints PASS/FAIL per check.
//
//   SMS_EMAIL=... SMS_PASSWORD=... [SMS_EXPECT=admin|operator] node tests/Visual/shell-interactions.mjs
//
// Env: SMS_BASE (local only), SMS_OUT (screenshots, default tests/Visual/output/interactions).
import { chromium } from '@playwright/test';
import { mkdirSync } from 'node:fs';

const base = process.env.SMS_BASE ?? 'http://127.0.0.1:8000';
const out = process.env.SMS_OUT ?? 'tests/Visual/output/interactions';
const email = process.env.SMS_EMAIL;
const password = process.env.SMS_PASSWORD;
const expect = process.env.SMS_EXPECT ?? 'admin';

if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    console.error('Refusing to run against a non-local base URL: ' + base);
    process.exit(2);
}
if (!email || !password) {
    console.error('Set SMS_EMAIL and SMS_PASSWORD (local development credentials).');
    process.exit(2);
}
mkdirSync(out, { recursive: true });

const results = [];
const check = (name, ok, detail = '') => results.push({ check: name, result: ok ? 'PASS' : 'FAIL', detail });

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
await context.addInitScript(() => {
    if (!sessionStorage.getItem('sms-init')) {
        localStorage.setItem('dark-theme', 'light');
        sessionStorage.setItem('sms-init', '1');
    }
});
const page = await context.newPage();
const problems = [];
page.on('console', (m) => m.type() === 'error' && problems.push('console: ' + m.text().slice(0, 200)));
page.on('pageerror', (e) => problems.push('pageerror: ' + e.message.slice(0, 200)));
page.on('response', (r) => r.status() >= 400 && problems.push(`http ${r.status()}: ${r.url()}`));

await page.goto(base + '/app/login');
await page.locator('input[type="email"]').first().fill(email);
await page.locator('input[type="password"]').first().fill(password);
await page.getByRole('button', { name: 'Sign in', exact: true }).click();
await page.waitForURL((u) => !u.pathname.endsWith('/login'));
await page.goto(base + '/app', { waitUntil: 'networkidle' });

const sidebar = page.locator('aside.sms-sidebar');
const width = async () => Math.round((await sidebar.boundingBox()).width);

// 1. Role-appropriate navigation
const navText = (await sidebar.innerText()).replace(/\s+/g, ' ');
check('nav: Dashboard present', navText.includes('Dashboard'));
if (expect === 'admin') {
    check('nav: admin sees Administration', navText.includes('Administration'));
} else {
    check('nav: operator has NO Administration', !navText.includes('Administration'), navText);
}

// 2. Group expand / collapse
const stock = sidebar.getByRole('button', { name: /Stock Management/ });
const before = await stock.getAttribute('aria-expanded');
await stock.click();
await page.waitForTimeout(250);
const after = await stock.getAttribute('aria-expanded');
check('group: toggle changes aria-expanded', before !== after, `${before} -> ${after}`);
await page.screenshot({ path: `${out}/01-group-toggled.png` });

// 3. Collapse to icon rail and persistence across reload
const wide = await width();
await page.getByRole('button', { name: 'Toggle menu' }).click();
await page.waitForTimeout(250);
const narrow = await width();
check('rail: collapses to icon width', narrow < 100 && wide > 200, `${wide}px -> ${narrow}px`);
await page.screenshot({ path: `${out}/02-rail-collapsed.png` });
await page.reload({ waitUntil: 'networkidle' });
check('rail: collapsed state persists after reload', (await width()) < 100);
await page.getByRole('button', { name: 'Toggle menu' }).click();
await page.waitForTimeout(250);
check('rail: expands again', (await width()) > 200);

// 4. Command palette
await page.keyboard.press('Control+k');
await page.waitForTimeout(250);
const paletteInput = page.getByLabel('Search pages');
check('palette: Ctrl+K opens', await paletteInput.isVisible());
await paletteInput.fill('report');
await page.waitForTimeout(250);
await page.screenshot({ path: `${out}/03-palette.png` });
await page.keyboard.press('Escape');
await page.waitForTimeout(250);
check('palette: Esc closes', !(await paletteInput.isVisible()));

// 5. Theme switch + persistence
const isDark = () => page.evaluate(() => document.documentElement.classList.contains('dark'));
const startDark = await isDark();
// TallStackUI's switch is the only header control between the search chip and the bell that is not labelled by us.
const bellBox = await page.getByRole('button', { name: /Notifications/i }).first().boundingBox();
await page.mouse.click(bellBox.x - 28, bellBox.y + bellBox.height / 2);
await page.waitForTimeout(300);
const toggled = (await isDark()) !== startDark;
check('theme: switch toggles dark class', toggled);
await page.screenshot({ path: `${out}/04-theme-toggled.png` });
await page.reload({ waitUntil: 'networkidle' });
check('theme: choice persists after reload', (await isDark()) === !startDark);

// 6. Notification bell
const bell = page.getByRole('button', { name: /Notifications/i }).first();
await bell.click();
await page.waitForTimeout(300);
await page.screenshot({ path: `${out}/05-bell-open.png` });
check('bell: opens a panel', await page.getByText('Notifications', { exact: true }).isVisible());
await page.keyboard.press('Escape');
await page.mouse.click(700, 600);

// 7. Account menu
await page.getByRole('button', { name: 'Account menu' }).click();
await page.waitForTimeout(250);
check('account menu: Change password + Sign out visible', (await page.getByText('Change password').isVisible()) && (await page.getByRole('button', { name: 'Sign out' }).isVisible()));
await page.screenshot({ path: `${out}/06-account-menu.png` });

// 8. wire:navigate (no full reload)
const darkBeforeNav = await isDark();
await page.evaluate(() => (window.__marker = 'alive'));
await page.getByText('Change password').click();
await page.waitForURL('**/app/password');
await page.waitForLoadState('networkidle');
check('navigate: SPA navigation keeps page state', (await page.evaluate(() => window.__marker)) === 'alive');
check('theme: dark/light is kept across wire:navigate', (await isDark()) === darkBeforeNav);
await page.locator('aside a[href$="/app"]').first().click();
await page.waitForURL((u) => u.pathname.replace(/\/$/, '') === '/app');
await page.waitForTimeout(500);
check('theme: still kept after a second wire:navigate', (await isDark()) === darkBeforeNav);
await page.goBack();
await page.waitForURL('**/app/password');
await page.waitForLoadState('networkidle');
check('navigate: voluntary change form shows current password', (await page.getByLabel(/Current password/i).count()) > 0);
await page.screenshot({ path: `${out}/07-change-password.png` });

// 9. Mobile drawer
await page.setViewportSize({ width: 390, height: 844 });
await page.goto(base + '/app', { waitUntil: 'networkidle' });
check('drawer: hidden by default on phone', !(await sidebar.isVisible()) || (await sidebar.boundingBox()).x < 0);
await page.getByRole('button', { name: 'Toggle menu' }).click();
await page.waitForTimeout(300);
await page.screenshot({ path: `${out}/08-drawer-open.png` });
const drawerBox = await sidebar.boundingBox();
check('drawer: slides in on menu tap', drawerBox.x >= 0 && drawerBox.width > 200);
await page.mouse.click(380, 400); // backdrop
await page.waitForTimeout(300);
check('drawer: backdrop tap closes it', (await sidebar.boundingBox()).x < 0);

check('console/network: no errors across the run', problems.length === 0, problems.join(' | '));

console.table(results);
await browser.close();
process.exit(results.some((r) => r.result === 'FAIL') ? 1 : 0);
