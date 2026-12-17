import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { readFile } from 'node:fs/promises';

const baseUrl = process.env.E2E_BASE_URL || 'http://127.0.0.1:8080';
const fixturePath = process.argv[2];
assert.ok(fixturePath, 'Fixture JSON path is required.');
const fixture = JSON.parse(await readFile(fixturePath, 'utf8'));
const browser = await chromium.launch({ headless: true });
const checks = [];

function check(name, condition) {
  assert.ok(condition, name);
  checks.push(name);
  process.stdout.write(`PASS ${name}\n`);
}

async function signIn(page, credentials, role) {
  await page.goto(baseUrl, { waitUntil: 'domcontentloaded' });
  await page.getByRole('button', { name: 'Ingia', exact: true }).first().click();
  await page.locator('#email').fill(credentials.email);
  await page.locator('#password').fill(credentials.password);
  await page.locator('#auth-form button[type="submit"]').click();
  await page.locator('#main-content').waitFor({ state: 'visible', timeout: 10000 });
  const overviewLink = page.locator('#side-nav button[data-tab="overview"]');
  await overviewLink.waitFor({ state: 'attached', timeout: 10000 });
  if (await page.evaluate(() => window.innerWidth < 768) && !(await overviewLink.isVisible())) {
    await page.getByRole('button', { name: 'Menyu' }).click();
  }
  await overviewLink.waitFor({ state: 'visible', timeout: 10000 });
  check(`${role} can sign in and reach the dashboard`, true);
}

async function openMobileNav(page, tab) {
  const link = page.locator('#side-nav button[data-tab="' + tab + '"]');
  if (!(await link.isVisible())) {
    await page.getByRole('button', { name: 'Menyu' }).click();
  }
  await link.waitFor({ state: 'visible', timeout: 10000 });
  await link.click();
}

try {
  const mobile = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1 });
  await mobile.goto(baseUrl, { waitUntil: 'domcontentloaded' });
  await mobile.locator('.landing-hero h1').waitFor();
  const landingOverflow = await mobile.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
  check('landing page renders on a 390px mobile viewport without horizontal overflow', !landingOverflow);

  await mobile.locator('[data-language-choice="en"]').click();
  await mobile.waitForFunction(() => document.documentElement.lang === 'en' &&
    document.querySelector('.landing-hero h1')?.textContent.includes('Lost something?'));
  check('EN language switch translates the landing page into English',
    await mobile.locator('[data-language-choice="en"]').getAttribute('aria-pressed') === 'true');
  await mobile.reload({ waitUntil: 'domcontentloaded' });
  await mobile.waitForFunction(() => document.documentElement.lang === 'en' &&
    document.querySelector('.landing-hero h1')?.textContent.includes('Lost something?'));
  check('English language preference persists after page reload', true);
  await mobile.locator('[data-language-choice="sw"]').click();
  await mobile.waitForFunction(() => document.documentElement.lang === 'sw' &&
    document.querySelector('.landing-hero h1')?.textContent.includes('Kitu kimepotea?'));
  check('KISW language switch restores the Kiswahili landing page',
    await mobile.locator('[data-language-choice="sw"]').getAttribute('aria-pressed') === 'true');

  await mobile.locator('[data-theme-choice="dark"]').click();
  check('landing theme switch changes the document theme', await mobile.locator('body').getAttribute('data-theme') === 'dark');
  await mobile.reload({ waitUntil: 'domcontentloaded' });
  check('selected theme persists after page reload', await mobile.locator('body').getAttribute('data-theme') === 'dark');
  await mobile.locator('[data-theme-choice="campus"]').click();
  check('Campus theme can be selected', await mobile.locator('body').getAttribute('data-theme') === 'campus');

  await signIn(mobile, fixture.lost, 'Student');
  check('Student navigation does not expose Admin-only menus',
    await mobile.getByRole('button', { name: 'Groups za mfumo' }).count() === 0 &&
    await mobile.getByRole('button', { name: 'Usambazaji WhatsApp' }).count() === 0);
  await openMobileNav(mobile, 'reports');
  await mobile.getByRole('heading', { name: 'Ripoti zangu' }).waitFor();
  check('Student navigation opens the reports screen', true);
  await openMobileNav(mobile, 'create');
  await mobile.getByRole('heading', { name: 'Ripoti kitu' }).waitFor();
  check('Student navigation opens the report form', true);

  check('Lost report form requires a private ownership clue and hides found-item custody',
    await mobile.locator('#ownership-clue').isVisible() &&
    await mobile.locator('#ownership-clue').evaluate((element) => element.required) &&
    !(await mobile.locator('#custody-field').isVisible()));
  await mobile.locator('#report-type').selectOption('found');
  check('Found report form requires custody details and hides lost-item ownership clues',
    await mobile.locator('#custody-location').isVisible() &&
    await mobile.locator('#custody-location').evaluate((element) => element.required) &&
    !(await mobile.locator('#ownership-field').isVisible()));
  await mobile.locator('#report-type').selectOption('lost');

  const browserReportName = 'Mobile E2E Lost Item ' + Date.now();
  await mobile.locator('#category-id').selectOption({ index: 1 });
  await mobile.locator('#item-name').fill(browserReportName);
  await mobile.locator('#description').fill('Black scientific calculator with a unique scratch on the upper cover.');
  await mobile.locator('#location').fill('RUCU Main Library');
  await mobile.locator('#ownership-clue').fill('A small handwritten mark beneath the battery cover.');
  const invalidReportFields = await mobile.locator('#report-form').evaluate((form) =>
    [...form.elements].filter((element) => element.willValidate && !element.checkValidity()).map((element) => ({
      id: element.id, name: element.name, value: element.value, required: element.required, type: element.type
    })));
  assert.deepEqual(invalidReportFields, [], 'Student report form has invalid fields: ' + JSON.stringify(invalidReportFields));
  const createReportResponse = mobile.waitForResponse((response) =>
    response.url().endsWith('/api/reports') && response.request().method() === 'POST', { timeout: 15000 });
  const myReportsResponsePromise = mobile.waitForResponse((response) =>
    response.url().endsWith('/api/reports/mine') && response.request().method() === 'GET', { timeout: 20000 });
  await mobile.locator('#report-form button[type="submit"]').click();
  const reportResponse = await createReportResponse;
  const reportPayload = await reportResponse.json();
  assert.equal(reportResponse.status(), 201,
    'Student report submission returned HTTP ' + reportResponse.status() + ': ' +
    (reportPayload.message || JSON.stringify(reportPayload)));
  assert.equal(reportPayload.success, true, 'Student report submission was not accepted: ' + JSON.stringify(reportPayload));
  await mobile.getByRole('heading', { name: 'Ripoti zangu' }).waitFor({ timeout: 15000 });
  const myReportsResponse = await myReportsResponsePromise;
  const myReportsPayload = await myReportsResponse.json();
  assert.ok((myReportsPayload.data?.reports || []).some((report) => report.item_name === browserReportName),
    'Created report was not returned by /api/reports/mine: ' + JSON.stringify(myReportsPayload.data?.reports || []));
  try {
    await mobile.waitForFunction((name) =>
      document.querySelector('#main-content')?.innerText.includes(name), browserReportName, { timeout: 15000 });
  } catch (error) {
    const snapshot = await mobile.locator('#main-content').evaluate((element) => ({
      text: element.innerText,
      html: element.innerHTML.slice(0, 5000),
      resultListPresent: Boolean(element.querySelector('#student-reports-results')),
      cards: element.querySelectorAll('.data-card').length
    }));
    throw new Error('Created report exists in the API but is not rendered in Student UI: ' + JSON.stringify(snapshot));
  }
  check('Student can submit a lost report and see it in their mobile report list',
    await mobile.locator('#main-content').innerText().then((value) => value.includes(browserReportName)));
  await mobile.locator('[data-language-choice="en"]').click();
  await mobile.waitForFunction(() => document.documentElement.lang === 'en');
  check('Switching to English preserves the exact user-submitted item name',
    (await mobile.locator('#main-content').innerText()).includes(browserReportName));
  await mobile.locator('[data-language-choice="sw"]').click();
  await mobile.waitForFunction(() => document.documentElement.lang === 'sw');
  check('Switching back to Kiswahili preserves the exact user-submitted item name',
    (await mobile.locator('#main-content').innerText()).includes(browserReportName));

  const studentScreens = [
    ['matches', 'Vitu vinavyoweza kufanana'],
    ['groups', 'Groups za chuo'],
    ['claims', 'Claims zangu'],
    ['announcements', 'Matangazo ya chuo'],
    ['notifications', 'Taarifa zako'],
  ];
  for (const [tab, title] of studentScreens) {
    await openMobileNav(mobile, tab);
    try {
      await mobile.getByRole('heading', { name: title }).waitFor({ timeout: 10000 });
    } catch (error) {
      const screen = await mobile.locator('#main-content').innerText().catch(() => '(main content unavailable)');
      throw new Error('Student screen "' + tab + '" did not render expected heading "' + title +
        '". Current screen: ' + screen);
    }
    check('Student can open ' + tab + ' screen on mobile', true);
  }
  await openMobileNav(mobile, 'groups');
  const firstStudentGroup = mobile.locator('[data-action="open-platform-group"]').first();
  if (await firstStudentGroup.count()) {
    await firstStudentGroup.click();
    await mobile.locator('.alert-info').waitFor({ state: 'visible' });
    check('Student can open a centralized group feed on mobile', true);
    await mobile.getByRole('button', { name: 'Rudi kwenye groups' }).click();
    await mobile.getByRole('heading', { name: 'Groups za chuo' }).waitFor();
  }

  const dashboardOverflow = await mobile.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
  check('Student dashboard fits a 390px mobile viewport without horizontal overflow', !dashboardOverflow);

  const adminPage = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await signIn(adminPage, fixture.admin, 'Admin');
  check('Admin navigation exposes centralized group management',
    await adminPage.getByRole('button', { name: 'Groups za mfumo' }).count() === 1);
  check('Admin navigation exposes WhatsApp sharing workspace',
    await adminPage.getByRole('button', { name: 'Usambazaji WhatsApp' }).count() === 1);
  await adminPage.getByRole('button', { name: 'Groups za mfumo' }).click();
  await adminPage.getByRole('heading', { name: 'Usimamizi wa Groups za Mfumo' }).waitFor();
  check('Admin can navigate to centralized groups screen', true);

  const browserGroupName = `Browser E2E Group ${Date.now()}`;
  await adminPage.locator('#platform-group-name').fill(browserGroupName);
  await adminPage.locator('[data-action="create-platform-group"]').click();
  await adminPage.getByRole('heading', { name: browserGroupName }).waitFor({ state: 'visible' });
  check('Admin can create a university-wide group through the browser UI', true);

  const browserGroupCard = adminPage.locator('.data-card').filter({ has: adminPage.getByRole('heading', { name: browserGroupName }) });
  await browserGroupCard.locator('[data-action="manage-platform-group-members"]').click();
  await adminPage.getByRole('heading', { name: 'Wanachama: ' + browserGroupName }).waitFor();
  check('Admin can open group membership management from the browser UI', true);

  await adminPage.getByRole('button', { name: 'Rudi kwenye groups' }).click();
  await adminPage.getByRole('heading', { name: 'Usimamizi wa Groups za Mfumo' }).waitFor();
  const removableGroup = adminPage.locator('.data-card').filter({ has: adminPage.getByRole('heading', { name: browserGroupName }) });
  adminPage.once('dialog', (dialog) => dialog.accept());
  await removableGroup.locator('[data-action="delete-platform-group"]').click();
  await adminPage.getByRole('heading', { name: 'Usimamizi wa Groups za Mfumo' }).waitFor();
  await adminPage.waitForFunction((name) =>
    ![...document.querySelectorAll('.data-card h3')].some((heading) => heading.textContent === name), browserGroupName);
  check('Admin can delete a group through the browser UI', true);
  const browserErrors = [];
  adminPage.on('pageerror', (error) => browserErrors.push(error.message));
  adminPage.on('console', (message) => {
    if (message.type() === 'error') browserErrors.push(message.text());
  });
  await adminPage.getByRole('button', { name: 'Mipangilio ya matching' }).click();
  try {
    await adminPage.locator('#matching-settings-form').waitFor({ state: 'visible', timeout: 10000 });
  } catch (error) {
    const screen = await adminPage.locator('#main-content').innerText().catch(() => '(main content unavailable)');
    throw new Error('Matching Engine settings did not load. Screen: ' + screen +
      ' Browser errors: ' + browserErrors.join(' | '));
  }
  check('Admin can open Matching Engine configuration',
    await adminPage.locator('#matching-settings-form').isVisible() &&
    await adminPage.locator('#matching-weight-item_name').inputValue() === '20');

  await adminPage.locator('#matching-minimum-score').fill('31');
  await adminPage.locator('#matching-settings-form button[type="submit"]').click();
  await adminPage.waitForFunction(() =>
    document.querySelector('#matching-minimum-score')?.value === '31');
  await adminPage.getByRole('button', { name: 'Groups za mfumo' }).click();
  await adminPage.getByRole('heading', { name: 'Usimamizi wa Groups za Mfumo' }).waitFor();
  await adminPage.getByRole('button', { name: 'Mipangilio ya matching' }).click();
  await adminPage.locator('#matching-settings-form').waitFor({ state: 'visible' });
  check('Admin can save Matching Engine settings and reload the persisted value',
    await adminPage.locator('#matching-minimum-score').inputValue() === '31');

  await adminPage.locator('[data-theme-choice="dark"]').click();
  check('signed-in Admin can switch theme', await adminPage.locator('body').getAttribute('data-theme') === 'dark');

  const adminMobile = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1 });
  await signIn(adminMobile, fixture.admin, 'Admin mobile');
  const adminMobileLayout = await adminMobile.evaluate(() => ({
    viewport: window.innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    offenders: [...document.querySelectorAll('body *')].map((element) => {
      const rect = element.getBoundingClientRect();
      return { selector: element.tagName.toLowerCase() + (element.id ? '#' + element.id : '') +
        (element.classList?.length ? '.' + [...element.classList].slice(0, 3).join('.') : ''),
        left: Math.round(rect.left), right: Math.round(rect.right), width: Math.round(rect.width) };
    }).filter((item) => item.right > window.innerWidth + 1 || item.left < -1)
      .sort((a, b) => b.right - a.right).slice(0, 8)
  }));
  process.stdout.write('ADMIN MOBILE OVERFLOW DIAGNOSTIC ' + JSON.stringify(adminMobileLayout) + '\\n');
  check('Admin dashboard fits a 390px mobile viewport without horizontal overflow',
    adminMobileLayout.documentWidth <= adminMobileLayout.viewport + 1);
  await openMobileNav(adminMobile, 'matching-settings');
  await adminMobile.locator('#matching-settings-form').waitFor({ state: 'visible' });
  check('Admin can open Matching Engine settings on a mobile viewport', true);

  await openMobileNav(adminMobile, 'groups');
  await adminMobile.getByRole('heading', { name: 'Usimamizi wa Groups za Mfumo' }).waitFor();
  check('Admin group creation form remains usable on a mobile viewport',
    await adminMobile.locator('#platform-group-name').isVisible() &&
    await adminMobile.locator('[data-action="create-platform-group"]').isVisible());
  check('Admin groups screen fits a 390px mobile viewport without horizontal overflow',
    await adminMobile.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

  process.stdout.write(`Browser smoke E2E passed: ${checks.length} checks.\n`);
} finally {
  await browser.close();
}
