const { test, expect } = require('@playwright/test');
const { faLogin } = require('./fa-login.helper');

const baseURL = process.env.FA_BASE_URL || 'http://localhost:8080';
const exportUrl = baseURL + '/modules/ksf_FA_Square/pages/export.php';

test.describe('Square Export SQ-003 (idempotent variations, cleanup, photos)', () => {
  test.beforeEach(async ({ page }) => {
    await faLogin(page, baseURL);
  });

  test('export page renders without PHP parse/fatal errors', async ({ page }) => {
    await page.goto(exportUrl);
    await page.waitForLoadState('networkidle');
    const body = await page.textContent('body');
    expect(body).not.toContain('PARSE ERROR');
    expect(body).not.toContain('Fatal error');
    expect(body).not.toContain('Authorization timeout');
    await expect(page.locator('input[name="pexport"], button[name="pexport"]')).toBeVisible();
  });

  test('SQ-003 controls are present and selectable', async ({ page }) => {
    await page.goto(exportUrl);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('select[name="cleanup_extra_variations"]')).toBeVisible();
    await expect(page.locator('select[name="force_image_reupload"]')).toBeVisible();
    await expect(page.locator('select[name="only_changed"]')).toBeVisible();
    await expect(page.locator('select[name="only_new"]')).toBeVisible();
    await expect(page.locator('input[name="max_items"]')).toBeVisible();

    await page.selectOption('select[name="cleanup_extra_variations"]', '1');
    await page.selectOption('select[name="force_image_reupload"]', '1');
    await page.selectOption('select[name="only_changed"]', '1');
    expect(await page.locator('select[name="cleanup_extra_variations"]').inputValue()).toBe('1');
    expect(await page.locator('select[name="force_image_reupload"]').inputValue()).toBe('1');
    expect(await page.locator('select[name="only_changed"]').inputValue()).toBe('1');
  });

  test('environment badge reflects configured Square environment', async ({ page }) => {
    await page.goto(exportUrl);
    await page.waitForLoadState('networkidle');
    const badge = page.locator('.square-env-badge');
    await expect(badge).toBeVisible();
    expect(['SANDBOX', 'LIVE']).toContain((await badge.textContent()).trim());
  });

  test('small idempotent export with variation cleanup completes cleanly', async ({ page }) => {
    await page.goto(exportUrl);
    await page.waitForLoadState('networkidle');
    const bodyBefore = await page.textContent('body');
    test.skip(bodyBefore.includes('Access Token not configured'), 'Square token not configured');

    await page.fill('input[name="max_items"]', '1');
    await page.selectOption('select[name="upload"]', '0');
    await page.selectOption('select[name="cleanup_extra_variations"]', '1');
    await page.selectOption('select[name="only_new"]', '1');
    await page.click('input[name="pexport"], button[name="pexport"]');
    await page.waitForLoadState('networkidle', { timeout: 60000 });

    const body = await page.textContent('body');
    expect(body).not.toContain('PARSE ERROR');
    expect(body).not.toContain('Fatal error');
    expect(body).toContain('Export Complete');
  });
});
