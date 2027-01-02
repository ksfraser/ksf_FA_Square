const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const {
  DEFAULT_BASE_URL,
  tsId,
  faLogin,
  createStockItem,
  setSalesPrice,
  receiveInventoryAdjustment,
  installCompanyImage,
} = require('../../../ksf_FA_Common/tests/E2E/fa-harness');

const baseURL = process.env.FA_BASE_URL || DEFAULT_BASE_URL;
const companyPath = process.env.FA_COMPANY_PATH || '/home/kevin/Documents/ksf_Infrastructure/FA/ksfii_app/company/0';
const container = process.env.FA_CONTAINER || 'ksfii_app-fa';
const price = process.env.E2E_PRICE || '12.34';
const expectedCents = Math.round(parseFloat(price) * 100);

function verifyInContainer(stockId) {
  const local = path.join(__dirname, 'verify_square_item.php');
  const remote = '/tmp/verify_square_item.php';
  execFileSync('sudo', ['-n', 'podman', 'cp', local, `${container}:${remote}`], { stdio: 'pipe' });
  const out = execFileSync('sudo', ['-n', 'podman', 'exec', container, 'php', remote, '/var/www/html', '0', stockId, 'sandbox'], {
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
    timeout: 60000,
  });
  const line = out.trim().split('\n').filter(Boolean).pop();
  return JSON.parse(line);
}

test.describe('Square export round-trip (create->price->receive->image->export->verify)', () => {
  test('exports a newly created FA item to Square and verifies price/image by Square read-back', async ({ page }) => {
    test.setTimeout(180000);
    const stockId = tsId('SQE2E');
    const description = `Square E2E ${stockId}`;

    await faLogin(page, { baseURL });

    const created = await createStockItem(page, { baseURL, stockId, description, longDescription: description });
    expect(created.ok).toBeTruthy();

    const priced = await setSalesPrice(page, { baseURL, stockId, price, currency: 'CAD', salesType: '1' });
    expect(priced.ok).toBeTruthy();

    const received = await receiveInventoryAdjustment(page, { baseURL, stockId, quantity: '1', stdCost: '1.00', location: 'DEF' });
    // Adjustment may fail if location/reference setup differs; export does not require QOH, but we assert for the requested flow.
    expect(received.ok, `inventory adjustment failed: ${JSON.stringify(received)}`).toBeTruthy();

    const imagePath = installCompanyImage(stockId, description, { companyPath });
    expect(fs.existsSync(imagePath)).toBeTruthy();

    // Export just this stock_id
    await page.goto(baseURL + '/modules/ksf_FA_Square/pages/export.php');
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="stocklike"]', stockId);
    await page.fill('input[name="max_items"]', '1');
    await page.selectOption('select[name="currency"]', 'CAD').catch(() => null);
    await page.selectOption('select[name="only_new"]', '0');
    await page.selectOption('select[name="only_changed"]', '0');
    await page.selectOption('select[name="full_sync"]', '0');
    await page.selectOption('select[name="upload"]', '1');
    await page.selectOption('select[name="force_image_reupload"]', '1');
    await page.selectOption('select[name="cleanup_extra_variations"]', '1');
    await page.click('input[name="pexport"], button[name="pexport"]');
    await page.waitForLoadState('networkidle', { timeout: 120000 });
    const body = await page.textContent('body');
    expect(body).toContain('Export Complete');
    expect(body).not.toContain('FAILED: ' + stockId);
    expect(body).not.toContain('API ERROR: ' + stockId);

    const verified = verifyInContainer(stockId);
    expect(verified.token, `no token row: ${JSON.stringify(verified)}`).toBeTruthy();
    expect(verified.square, `no square object: ${JSON.stringify(verified)}`).toBeTruthy();
    expect(verified.square.name).toContain(stockId);
    expect(Array.isArray(verified.square.variations) && verified.square.variations.length).toBe(1);
    expect(Number(verified.square.variations[0].price_cents)).toBe(expectedCents);
    expect(String(verified.square.variations[0].currency || '').toUpperCase()).toBe('CAD');
    expect(Array.isArray(verified.square.image_ids) && verified.square.image_ids.length).toBeGreaterThan(0);
  });
});
