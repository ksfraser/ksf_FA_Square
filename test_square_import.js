const { chromium } = require('playwright');

const BASE_URL = 'http://localhost:8090';
const USERNAME = 'opencode';
const PASSWORD = 'opencode';
const COMPANY = '0';

(async () => {
  const browser = await chromium.launch({
    headless: false,
    executablePath: '/usr/bin/chromium-browser',
    args: ['--no-sandbox', '--disable-setuid-sandbox'],
  });

  const page = await browser.newPage();
  page.setDefaultTimeout(30000);

  page.on('console', msg => console.log('[PAGE]', msg.text()));
  page.on('pageerror', err => console.error('[PAGE ERROR]', err.message));

  try {
    // Step 1: Login
    console.log('=== Step 1: Logging into FA ===');
    await page.goto(`${BASE_URL}/`, { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="user_name_entry_field"]', USERNAME);
    await page.fill('input[name="password"]', PASSWORD);
    await page.selectOption('select[name="company_login_name"]', COMPANY);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 15000 }),
      page.click('input[type="submit"], button[type="submit"]'),
    ]);
    console.log('Logged in. URL:', page.url());

    // Step 2: Navigate to Square import page
    console.log('\n=== Step 2: Navigating to Square Import Page ===');
    await page.goto(`${BASE_URL}/modules/ksf_FA_Square/pages/import.php`, { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(3000);
    console.log('Import page URL:', page.url());

    // Check page content
    const pageContent = await page.evaluate(() => document.body.innerText);
    console.log('Page contains "Import Square":', pageContent.includes('Import Square Orders'));
    console.log('Page contains "Access Token not configured":', pageContent.includes('Access Token not configured'));
    console.log('Page contains "Import Staging module is not active":', pageContent.includes('Import Staging module') || pageContent.includes('not active'));

    const stagingCountBefore = await page.evaluate(() => {
      const el = document.querySelector('.status-staged')?.querySelector('div');
      return parseInt(el?.textContent.trim()) || 0;
    });
    console.log('Staged count before import:', stagingCountBefore);

    // Step 3: Set form values
    console.log('\n=== Step 3: Setting import options ===');
    await page.selectOption('select[name="import_mode"]', 'stage');
    console.log('Selected "Stage Only" import mode');

    const now = new Date();
    const startDate = new Date(2026, 0, 1);
    const endDate = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    const startStr = startDate.toISOString().split('T')[0];
    const endStr = endDate.toISOString().split('T')[0];

    await page.fill('input[name="from_date"]', startStr);
    await page.fill('input[name="to_date"]', endStr);
    console.log(`Set date range: ${startStr} to ${endStr}`);

    // Step 4: Submit form with oimport field
    console.log('\n=== Step 4: Running Import ===');
    const submitResult = await page.evaluate(() => {
      const form = document.querySelector('form');
      if (!form) return { error: 'No form found' };

      // Add the oimport field that the page expects
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'oimport';
      input.value = 'Run Import';
      form.appendChild(input);

      form.submit();
      return { submitted: true };
    });
    console.log('Form submit result:', submitResult);

    await page.waitForTimeout(10000);
    await page.waitForTimeout(5000);

    // Step 5: Check results
    console.log('\n=== Step 5: Checking Import Results ===');

    const messages = await page.evaluate(() => {
      const msgs = [];
      document.querySelectorAll('.message, .notification, .error, .alert').forEach(el => {
        msgs.push(el.textContent.trim());
      });
      return msgs;
    });
    console.log('Page messages:', messages);

    const stagingCountAfter = await page.evaluate(() => {
      const el = document.querySelector('.status-staged')?.querySelector('div');
      return parseInt(el?.textContent.trim()) || 0;
    });
    console.log('Staged count after import:', stagingCountAfter);

    const stagedTransactions = await page.evaluate(() => {
      const rows = [];
      document.querySelectorAll('tr').forEach(row => {
        const cells = row.querySelectorAll('td');
        if (cells.length >= 2) {
          const rowText = Array.from(cells).map(c => c.textContent.trim()).filter(Boolean);
          if (rowText.some(t => t && /\d{2}\/\d{2}\/\d{4}/.test(t))) {
            rows.push(rowText);
          }
        }
      });
      return rows;
    });
    console.log('Staged transaction rows:', stagedTransactions.length);
    stagedTransactions.forEach((row, i) => console.log(`  Row ${i+1}:`, row.join(' | ')));

    if (stagingCountAfter > 0) {
      console.log('\n*** SUCCESS: Transactions were staged! ***');
      console.log(`   Staged count: ${stagingCountAfter}`);
    } else if (stagingCountAfter === 0 && stagingCountBefore === 0) {
      console.log('\n*** No transactions were staged. Check Square API configuration. ***');
    } else {
      console.log('\n*** INFO: Staged count unchanged. ***');
    }

    await page.screenshot({ path: '/tmp/opencode/sq_after.png', fullPage: true });

  } catch (err) {
    console.error('ERROR:', err.message);
    await page.screenshot({ path: '/tmp/opencode/sq_error.png', fullPage: true });
  } finally {
    await browser.close();
  }
})();