import { test, expect } from '../../../utils/fixtures';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../../utils/wp-cli';

let settings: Record<string, unknown>;
let recipeId = '';

const RECIPE = {
  cooked_version: '2.0.0',
  content: '[cooked-info left="servings" right="print"][cooked-ingredients]',
  nutrition: { servings: '4' },
  ingredients: {
    11: { amount: '1', measurement: 'lb', name: 'ground beef' },
  },
};

test.beforeAll(() => {
  settings = getCookedSettings();
  const advanced = Array.isArray(settings.advanced) ? settings.advanced : [];
  setCookedSettings({ ...settings, advanced: [...new Set([...advanced, 'enable_measurement_switcher'])] });
  recipeId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Print Units', '--porcelain']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_recipe_settings', JSON.stringify(RECIPE), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', recipeId, '_cooked_template', 'custom']);
});

test.afterAll(() => {
  setCookedSettings(settings);
  deletePost(recipeId);
});

test('the print view keeps the units and servings of the page', async ({ page }) => {
  await page.goto(`/?post_type=cp_recipe&p=${recipeId}&servings=8`, { waitUntil: 'networkidle' });
  await expect(page.locator('.cooked-ingredient').first()).toContainText('2 lbs');

  await page.locator('select.cooked-measurement-system-changer').first().selectOption('metric');
  await page.waitForURL(/measurement_system=metric/);
  const converted = page.locator('.cooked-ingredient .cooked-ing-amount').first();
  await expect(converted).toHaveText('905');

  const popup = page.waitForEvent('popup');
  await page.locator('.cooked-print a').first().click();
  const printView = await popup;
  await expect(printView).toHaveURL(/print=1/);
  await expect(printView.locator('.cooked-ingredient .cooked-ing-amount').first()).toHaveText('905');
});
