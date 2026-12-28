import type { Locator, Page } from '@playwright/test';
import { expectAccessible } from '../../utils/a11y';
import { test, expect } from '../../utils/fixtures';
import { deletePost, getCookedSettings, setCookedSettings } from '../../utils/wp-cli';

// The buttons under a step that turn a time in its text into a timer.

const NEW_RECIPE = '/wp-admin/post-new.php?post_type=cp_recipe';

const step = (page: Page, index = 0): Locator => page.locator('#cooked-directions-builder .cooked-direction-content').nth(index);
const suggestions = (page: Page, index = 0): Locator => step(page, index).locator('.cooked-timer-suggestions button');

async function openDirections(page: Page, visualEditor = true): Promise<void> {
  await page.goto(NEW_RECIPE, { waitUntil: 'networkidle' });
  if (visualEditor) {
    await page.waitForFunction(() => Object.keys(window.tinyMCE.editors).some((id) => /^direction-\d+-content$/.test(id) && window.tinyMCE.get(id)?.initialized));
  }
  await page.locator('#cooked-recipe-tab-directions').click();
}

const visualText = (page: Page, index = 0): Locator => step(page, index).frameLocator('iframe').locator('body');

let originalSettings: Record<string, unknown> = {};

test.beforeAll(() => {
  originalSettings = getCookedSettings();
});

test.afterEach(() => {
  setCookedSettings(originalSettings);
});

for (const layout of ['new', 'classic'] as const) {
  test(`visual editor: adds timers one by one, and undo takes one back (${layout} layout)`, async ({ adminContext }) => {
    setCookedSettings({ ...originalSettings, admin_interface: layout === 'classic' ? ['classic'] : [] });
    const page = await adminContext.newPage();
    await openDirections(page);

    await visualText(page).click();
    await page.keyboard.type('Bake for 25 to 30 minutes, then rest 1 hour 15 minutes.');
    await expect(suggestions(page)).toHaveText(['Add timer: 25 minutes', 'Add timer: 1 hour 15 minutes']);
    await expect(visualText(page)).toHaveText('Bake for 25 to 30 minutes, then rest 1 hour 15 minutes.');

    await suggestions(page).first().click();
    await expect(visualText(page)).toHaveText('Bake for [cooked-timer minutes="25"]25 to 30 minutes[/cooked-timer], then rest 1 hour 15 minutes.');
    await expect(suggestions(page)).toHaveText(['Add timer: 1 hour 15 minutes']);
    await expect(suggestions(page).first()).toBeFocused();

    await page.keyboard.press('Enter');
    await expect(visualText(page)).toContainText('rest [cooked-timer hours="1" minutes="15"]1 hour 15 minutes[/cooked-timer].');
    await expect(suggestions(page)).toHaveCount(0);

    // The focus is back at the end of the text.
    await page.keyboard.type(' Serve.');
    await expect(visualText(page)).toContainText('[/cooked-timer]. Serve.');
    await page.keyboard.press('Control+z');
    await page.keyboard.press('Control+z');
    await expect(visualText(page)).toHaveText('Bake for [cooked-timer minutes="25"]25 to 30 minutes[/cooked-timer], then rest 1 hour 15 minutes.');
    await expect(suggestions(page)).toHaveText(['Add timer: 1 hour 15 minutes']);
  });
}

test('code view and the visual editor give the same suggestions', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  await openDirections(page);
  await step(page).locator('.switch-html').click();

  const textarea = step(page).locator('textarea');
  await textarea.fill('Simmer <strong>45 secs</strong>, <a href="#">10 minutes</a>, [timer minutes=5]5 minutes[/timer].');
  await expect(suggestions(page)).toHaveText(['Add timer: 45 secs']);
  await step(page).locator('.switch-tmce').click();
  await expect(visualText(page)).toBeVisible();
  await expect(suggestions(page)).toHaveText(['Add timer: 45 secs']);

  await step(page).locator('.switch-html').click();
  await suggestions(page).first().click();
  await expect(textarea).toHaveValue(/<strong>\[cooked-timer seconds="45"\]45 secs\[\/cooked-timer\]<\/strong>/);
  await expect(suggestions(page)).toHaveCount(0);
  await expect(textarea).toBeFocused();
});

test('plain textareas: added steps get suggestions, and the saved recipe has a working timer', async ({ adminContext }) => {
  setCookedSettings({ ...originalSettings, recipe_wp_editor_roles: [] });
  const page = await adminContext.newPage();
  await openDirections(page, false);
  await expect(page.locator('#cooked-directions-builder iframe')).toHaveCount(0);

  await page.locator('.cooked-add-direction-button').click();
  await step(page, 0).locator('textarea').fill('Mix for 1½ hours.');
  await step(page, 1).locator('textarea').fill('Wait ½ hour.');
  await expect(suggestions(page, 0)).toHaveText(['Add timer: 1½ hours']);
  await expect(suggestions(page, 1)).toHaveText(['Add timer: ½ hour']);

  await suggestions(page, 1).first().click();
  await expect(step(page, 1).locator('textarea')).toHaveValue('Wait [cooked-timer minutes="30"]½ hour[/cooked-timer].');
  await expect(suggestions(page, 0)).toHaveCount(1);
  await expect(suggestions(page, 1)).toHaveCount(0);

  await page.getByLabel('Recipe title ...').fill(`E2E Timer Suggestions ${Date.now()}`);
  await page.locator('#publish').click();
  await page.waitForURL(/post=\d+&action=edit/);
  const id = page.url().match(/post=(\d+)/)?.[1] || '';

  try {
    // Suggestions show on a saved recipe without editing it.
    await page.locator('#cooked-recipe-tab-directions').click();
    await expect(suggestions(page, 0)).toHaveText(['Add timer: 1½ hours']);
    await expect(suggestions(page, 1)).toHaveCount(0);

    await page.goto(`/?p=${id}`);
    const timer = page.locator('.cooked-recipe-directions .cooked-timer > a').first();
    await expect(timer).toHaveAttribute('data-seconds', '1800');
    await expect(timer).toHaveText('½ hour');
    await timer.click();
    await expect(page.locator('#cooked-timers-wrap')).toContainText('29:');
  } finally {
    deletePost(id);
  }
});

test('bulk-added steps get suggestions', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  await openDirections(page);
  await page.locator('#cooked-recipe-tab-content-directions .cooked-bulk-add-button').click();
  await page.locator('#cooked-bulk-add-textarea').fill('Boil 8 minutes.\nPeel.');
  await page.locator('.cooked-bulk-add-submit').click();
  await expect(page.locator('.cooked-timer-suggestions button')).toHaveText(['Add timer: 8 minutes']);
});

for (const theme of ['light', 'dark'] as const) {
  test(`accessibility (${theme})`, async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await openDirections(page);
    await page.evaluate((dark) => document.body.classList.toggle('cooked-admin-dark', dark), theme === 'dark');
    await visualText(page).click();
    await page.keyboard.type('Bake for 30 minutes.');
    await expect(suggestions(page)).toHaveCount(1);
    await expectAccessible(page, { include: ['.cooked-timer-suggestions'] });
  });
}

test('the timer shortcode is on the Directions tab, not the Layout tab', async ({ adminContext }) => {
  setCookedSettings({ ...originalSettings, admin_interface: [] });
  const page = await adminContext.newPage();
  await openDirections(page, false);

  const timer = page.locator('.cooked-shortcode-item', { hasText: '[cooked-timer' });
  await expect(timer).toHaveCount(1);
  await expect(timer).toBeVisible();
  const [list, steps] = await Promise.all([page.locator('#cooked-recipe-tab-content-directions .cooked-shortcode-list').boundingBox(), page.locator('#cooked-directions-builder').boundingBox()]);
  expect(Math.abs((list?.x ?? 0) - (steps?.x ?? 0))).toBeLessThanOrEqual(2);
  await expectAccessible(page, { include: ['#cooked-recipe-tab-content-directions .cooked-shortcodes-fields'] });

  await page.locator('#cooked-recipe-tab-content').click();
  await expect(timer).toBeHidden();
});
