import type { Locator, Page } from '@playwright/test';
import { expectAccessible } from '../../utils/a11y';
import { test, expect } from '../../utils/fixtures';
import { fullRecipeId } from '../../utils/seed';
import { deletePost, getCookedSettings, setCookedSettings } from '../../utils/wp-cli';

// The Recipe Checklist box in the editor's sidebar and the dots on the tabs, before saving.

const NEW_RECIPE = '/wp-admin/post-new.php?post_type=cp_recipe';

const item = (page: Page, key: string): Locator => page.locator(`.cooked-checklist-item[data-key="${key}"]`);
const dot = (page: Page, tab: string): Locator => page.locator(`#cooked-recipe-tab-${tab} .cooked-tab-dot`);
const goTo = (page: Page, key: string): Promise<void> => item(page, key).getByRole('button').click();

async function typeStep(page: Page, text: string): Promise<void> {
  await page.waitForFunction(() => Object.keys(window.tinyMCE.editors).some((id) => /^direction-\d+-content$/.test(id) && window.tinyMCE.get(id)?.initialized));
  await goTo(page, 'directions');
  await expect(page.locator('#cooked-recipe-tab-content-directions')).toBeVisible();
  await page.keyboard.type(text);
}

for (const layout of ['new', 'classic'] as const) {
  test.describe(`${layout} layout`, () => {
    const timesTab = layout === 'classic' ? 'content' : 'details';
    let originalSettings: Record<string, unknown> = {};

    test.beforeAll(() => {
      originalSettings = getCookedSettings();
      setCookedSettings({ ...originalSettings, admin_interface: layout === 'classic' ? ['classic'] : [] });
    });

    test.afterAll(() => {
      setCookedSettings(originalSettings);
    });

    test('filling the fields clears the items and dots, and emptying them brings both back', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await page.goto(NEW_RECIPE, { waitUntil: 'networkidle' });

      await expect(page.locator('.cooked-checklist-item.is-missing')).toHaveCount(6);
      for (const tab of [timesTab, 'ingredients', 'directions', 'nutrition']) {
        await expect(dot(page, tab)).toBeVisible();
      }
      await expect(page.locator('.cooked-tab-dot')).toHaveCount(4);
      await expect(page.locator('.cooked-checklist-complete')).toBeHidden();

      await goTo(page, 'prep_time');
      await expect(page.locator('#cooked-prep-time')).toBeFocused();
      await page.keyboard.type('10');
      await expect(item(page, 'prep_time')).toHaveClass(/is-done/);
      await expect(item(page, 'cook_time')).toHaveClass(/is-optional/);
      await expect(item(page, 'cook_time')).toContainText('Optional');
      await expect(dot(page, timesTab)).toHaveCount(0);

      await goTo(page, 'ingredients');
      await expect(page.locator('#cooked-ingredients-builder [data-ingredient-part="name"]').first()).toBeFocused();
      await page.keyboard.type('Salt');
      await expect(item(page, 'ingredients')).toHaveClass(/is-done/);
      await expect(dot(page, 'ingredients')).toHaveCount(0);

      await typeStep(page, 'Mix.');
      await expect(item(page, 'directions')).toHaveClass(/is-done/);
      await expect(dot(page, 'directions')).toHaveCount(0);

      await goTo(page, 'calories');
      await expect(page.locator('#calories')).toBeFocused();
      await page.keyboard.type('50');
      await expect(item(page, 'calories')).toHaveClass(/is-done/);
      await expect(page.locator('.cooked-tab-dot')).toHaveCount(0);

      await goTo(page, 'image');
      await expect(page.locator('#set-post-thumbnail')).toBeFocused();
      await page.keyboard.press('Enter');
      await page.getByRole('tab', { name: 'Media Library' }).click();
      await page.locator('.attachment-preview').first().click();
      await page.locator('.media-button-select').first().click();
      await expect(item(page, 'image')).toHaveClass(/is-done/);
      await expect(page.locator('.cooked-checklist-complete')).toBeVisible();

      await page.locator('#remove-post-thumbnail').click();
      await expect(item(page, 'image')).toHaveClass(/is-missing/);
      await expect(page.locator('.cooked-checklist-complete')).toBeHidden();

      await page.locator('#cooked-recipe-tab-ingredients').click();
      await page.locator('#cooked-ingredients-builder .cooked-delete-ingredient').first().click();
      await expect(item(page, 'ingredients')).toHaveClass(/is-missing/);
      await expect(dot(page, 'ingredients')).toBeVisible();
      await goTo(page, 'ingredients');
      await expect(page.locator('#cooked-recipe-tab-content-ingredients .cooked-add-ingredient-button')).toBeFocused();
    });

    test('a complete recipe has no dots, and the dots do not move the tabs', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await page.goto(`/wp-admin/post.php?post=${fullRecipeId()}&action=edit`, { waitUntil: 'networkidle' });
      await expect(page.locator('.cooked-checklist-item.is-done')).toHaveCount(6);
      await expect(page.locator('.cooked-checklist-complete')).toBeVisible();
      await expect(page.locator('.cooked-tab-dot')).toHaveCount(0);

      const widths = () => page.locator('#cooked-recipe-tabs > li').evaluateAll((tabs) => tabs.map((tab) => tab.getBoundingClientRect().width));
      const before = await widths();
      await page.locator('#cooked-recipe-tab-nutrition').click();
      await page.fill('#calories', '');
      await expect(dot(page, 'nutrition')).toBeVisible();
      await expect(page.getByRole('tab', { name: 'Nutrition Needs attention' })).toBeVisible();
      expect(await widths()).toEqual(before);
    });

    test('an incomplete recipe saves, and the box shows its saved state', async ({ adminContext }) => {
      const page = await adminContext.newPage();
      await page.goto(NEW_RECIPE, { waitUntil: 'networkidle' });
      await page.getByLabel('Recipe title ...').fill(`E2E Checklist ${Date.now()}`);
      await goTo(page, 'cook_time');
      await page.keyboard.type('20');
      await page.locator('#publish').click();
      await page.waitForURL(/post=\d+&action=edit/);
      const id = page.url().match(/post=(\d+)/)?.[1] || '';

      try {
        // The state PHP printed, before the script runs.
        const html = await (await page.request.get(`/wp-admin/post.php?post=${id}&action=edit`)).text();
        expect(html).toContain('is-done" data-key="cook_time"');
        expect(html).toContain('is-optional" data-key="prep_time"');
        expect(html).toContain('is-missing" data-key="ingredients"');
      } finally {
        deletePost(id);
      }
    });
  });
}

test('items added in PHP follow their field when they are live', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  await page.goto(NEW_RECIPE, { waitUntil: 'networkidle' });
  await page.evaluate(() => {
    const list = document.querySelector('.cooked-checklist') as HTMLElement;
    for (const [key, live] of [['fixed', ''], ['live', 'missing'], ['optional', 'optional']]) {
      const added = list.children[0].cloneNode(true) as HTMLElement;
      added.dataset.key = key;
      added.dataset.field = 'title';
      if (live) {
        added.dataset.live = live;
      }
      list.append(added);
    }
  });

  const title = page.getByLabel('Recipe title ...');
  await title.fill('Soup');
  await expect(item(page, 'live')).toHaveClass(/is-done/);
  await expect(item(page, 'optional')).toHaveClass(/is-done/);
  await expect(item(page, 'fixed')).toHaveClass(/is-missing/);

  await title.fill(' ');
  await expect(item(page, 'live')).toHaveClass(/is-missing/);
  await expect(item(page, 'optional')).toHaveClass(/is-optional/);
  await expect(item(page, 'optional')).toContainText('Optional');
});

for (const theme of ['light', 'dark'] as const) {
  test(`accessibility (${theme})`, async ({ adminContext }) => {
    const page = await adminContext.newPage();
    await page.goto(NEW_RECIPE, { waitUntil: 'networkidle' });
    await page.evaluate((dark) => document.body.classList.toggle('cooked-admin-dark', dark), theme === 'dark');
    await page.fill('#cooked-prep-time', '10');
    await expect(item(page, 'cook_time')).toHaveClass(/is-optional/);
    await expectAccessible(page, { include: ['#cooked_recipe_checklist', '.cooked-recipe-tabs-bar'] });
  });
}
