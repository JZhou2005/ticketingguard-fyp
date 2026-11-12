const path = require('path');
const fs = require('fs');
const { chromium } = require(path.join(process.env.FYP_BROWSER_MODULES, 'playwright'));

let activeBrowser;

(async () => {
    const outputDirectory = path.join(process.cwd(), 'tmp', 'browser-smoke');
    fs.mkdirSync(outputDirectory, { recursive: true });

    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    activeBrowser = browser;
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1 });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });

    await page.goto('http://127.0.0.1:8001/login', { waitUntil: 'networkidle' });
    await page.getByLabel('Email address').fill('user@fyp.test');
    await page.getByLabel('Password').fill('User123!');
    await page.getByRole('button', { name: 'Authenticate securely' }).click();
    await page.waitForLoadState('networkidle');
    await page.getByRole('heading', { name: 'Live Concerts & World Tours' }).waitFor();
    await page.screenshot({ path: path.join(outputDirectory, 'catalog.png'), fullPage: true });

    await page.locator('.event-card-button:not(.disabled)').first().click();
    await page.waitForLoadState('networkidle');
    await page.getByRole('heading', { name: 'Purchase & Ticket Allocation' }).waitFor();
    await page.screenshot({ path: path.join(outputDirectory, 'allocation.png'), fullPage: true });

    await page.getByRole('button', { name: 'Add selection & continue to cart' }).click();
    await page.waitForLoadState('networkidle');
    await page.getByRole('heading', { name: 'Purchase & ticket allocation' }).waitFor();
    await page.getByLabel('FPX Online Banking').check();
    await page.locator('#fpx-payment.active').waitFor();
    await page.screenshot({ path: path.join(outputDirectory, 'checkout.png'), fullPage: true });

    const layout = await page.evaluate(() => ({
        viewport: document.documentElement.clientWidth,
        documentWidth: document.documentElement.scrollWidth,
        paymentVisible: document.querySelector('#fpx-payment')?.classList.contains('active') ?? false,
        cartCount: document.querySelectorAll('.cart-allocation-item').length,
    }));

    await browser.close();
    activeBrowser = null;
    if (layout.documentWidth > layout.viewport + 2) errors.push(`Horizontal overflow: ${layout.documentWidth}px > ${layout.viewport}px`);
    if (!layout.paymentVisible) errors.push('Payment-method switching did not reveal the FPX simulation.');
    if (layout.cartCount < 1) errors.push('The selected ticket did not appear in the cart.');
    console.log(JSON.stringify({ layout, errors, screenshots: outputDirectory }, null, 2));
    if (errors.length) process.exitCode = 1;
})().catch(async error => {
    if (activeBrowser) await activeBrowser.close();
    console.error(error);
    process.exitCode = 1;
});
