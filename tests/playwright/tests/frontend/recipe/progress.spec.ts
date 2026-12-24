import { test, expect, type Locator, type Page } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { fullRecipeId } from '../../../utils/seed';
import { deletePost, getCookedSettings, setCookedSettings, wpCliArgs } from '../../../utils/wp-cli';

// Ticked ingredients and steps are remembered in the browser, per recipe.

test.use({ storageState: { cookies: [], origins: [] } });

let settings: ReturnType<typeof getCookedSettings>;
let recipeId = '';
let otherId = '';
let pageId = '';

test.beforeAll(() => {
  settings = getCookedSettings();
  setCookedSettings({ ...settings, direction_checkboxes: ['enabled'] });

  recipeId = fullRecipeId();
  const full = JSON.parse(wpCliArgs(['post', 'meta', 'get', recipeId, '_recipe_settings', '--format=json']));

  // The same item keys as the full recipe, so only the recipe ID tells them apart.
  otherId = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Progress Recipe', '--porcelain']);
  wpCliArgs(['post', 'meta', 'update', otherId, '_recipe_settings', JSON.stringify({ ...full, content: '[cooked-ingredients][cooked-directions]' }), '--format=json']);
  wpCliArgs(['post', 'meta', 'update', otherId, '_cooked_template', 'custom']);
  pageId = wpCliArgs(['post', 'create', '--post_type=page', '--post_status=publish', '--post_title=E2E Progress', '--porcelain',
    `--post_content=<div id="e2e-one">[cooked-recipe id="${recipeId}"]</div><div id="e2e-two">[cooked-recipe id="${otherId}"]</div>`]);
});

test.afterAll(() => {
  setCookedSettings(settings);
  deletePost(pageId);
  deletePost(otherId);
});

async function openRecipe(page: Page, query = ''): Promise<void> {
  await page.goto(`/?post_type=cp_recipe&p=${recipeId}${query}`, { waitUntil: 'networkidle' });
}

const parts = (scope: Locator) => ({
  flour: scope.getByRole('checkbox', { name: /strong white flour/ }),
  steps: scope.locator('.cooked-direction-number'),
  count: scope.locator('.cooked-directions-done-count'),
  clear: scope.locator('.cooked-progress-clear'),
});

const onPage = (page: Page) => parts(page.locator('body > :not(.cooked-fsm)'));
const inCookMode = (page: Page) => parts(page.locator('.cooked-fsm.cooked-active'));
const stored = (page: Page) => page.evaluate(() => {
  const key = Object.keys(localStorage).find((name) => /^cooked:v1:\d+:progress$/.test(name));
  return key ? { key, value: JSON.parse(localStorage.getItem(key) as string) } : null;
});

test('ticks survive a reload, a servings change and a unit switch', async ({ page }) => {
  await openRecipe(page);
  const recipe = onPage(page);
  await expect(recipe.clear.first()).toBeHidden();
  await recipe.flour.click();
  await recipe.steps.nth(1).click();
  await expect(recipe.count).toHaveText('1');

  for (const query of ['', '&servings=8', '&measurement_system=metric']) {
    await openRecipe(page, query);
    await expect(recipe.flour).toBeChecked();
    await expect(recipe.steps.first()).not.toBeChecked();
    await expect(recipe.steps.nth(1)).toBeChecked();
    await expect(recipe.count).toHaveText('1');
  }

  await recipe.flour.click();
  await recipe.steps.nth(1).click();
  expect(await stored(page)).toBeNull();
});

test('the page and Cook Mode show the same ticks', async ({ page }) => {
  await openRecipe(page);
  const recipe = onPage(page);
  const cookMode = inCookMode(page);
  await recipe.flour.click();

  await page.locator('.cooked-fsm-button').first().click();
  await expect(cookMode.flour).toBeChecked();
  await cookMode.flour.click();
  await cookMode.steps.first().click();
  await expect(cookMode.count).toHaveText('1');
  await page.locator('.cooked-fsm .cooked-close-fsm').click();
  await expect(page.locator('.cooked-fsm')).toHaveCount(0);

  await expect(recipe.flour).not.toBeChecked();
  await expect(recipe.steps.first()).toBeChecked();
  await expect(recipe.count).toHaveText('1');
});

test('Cook Mode, its steps and its timers work with a keyboard', async ({ page }) => {
  // WordPress before 7.1 strips tabindex from the button and from Cook Mode.
  await page.route(/post_type=cp_recipe/, async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, body: (await response.text()).replace(/ tabindex="0"/g, '') });
  });
  await openRecipe(page);
  const button = page.locator('.cooked-fsm-button').first();
  const dialog = page.locator('.cooked-fsm.cooked-active');
  const cookMode = inCookMode(page);
  await expect(button).toHaveAttribute('tabindex', '0');

  await button.focus();
  await page.keyboard.press('Enter');
  await expect(dialog).toBeFocused();
  // The first Tab lands inside Cook Mode, not on the page behind it.
  await page.keyboard.press('Tab');
  await expect(dialog.getByRole('checkbox').first()).toBeFocused();

  const step = cookMode.steps.first();
  await expect(step).toHaveAttribute('aria-checked', 'false');
  await step.focus();
  await page.keyboard.press('Space');
  await expect(step).toBeChecked();
  await expect(step).toBeFocused();

  await dialog.locator('.cooked-timer > a').first().focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#cooked-timers-wrap .cooked-timer-block')).toHaveCount(1);

  await dialog.getByRole('link', { name: 'Close', exact: true }).focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('.cooked-fsm')).toHaveCount(0);
  await expect(button).toBeFocused();

  await page.keyboard.press('Enter');
  await expect(dialog).toBeFocused();
  // Escape also closes it while a running timer has the focus.
  await page.locator('#cooked-timers-wrap .cooked-timer-close').focus();
  await page.keyboard.press('Escape');
  await expect(page.locator('.cooked-fsm')).toHaveCount(0);
  await expect(button).toBeFocused();
});

test('Clear resets ingredients and steps, and keeps keyboard focus', async ({ page }) => {
  await openRecipe(page);
  const recipe = onPage(page);
  await recipe.steps.first().click();
  // Only the list with a tick shows the button.
  await expect(recipe.clear.first()).toBeHidden();
  await expect(recipe.clear.last()).toBeVisible();
  await expect(recipe.clear.last()).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
  await expect(recipe.clear.last()).toHaveCSS('text-decoration-line', 'underline');
  await recipe.flour.click();
  await expect(recipe.clear.first()).toBeVisible();
  await expectAccessible(page, { include: ['.cooked-recipe-ingredients .cooked-progress-clear'] });

  await recipe.clear.first().focus();
  await page.keyboard.press('Enter');
  await expect(recipe.flour).not.toBeChecked();
  await expect(recipe.steps.first()).not.toBeChecked();
  await expect(recipe.count).toHaveText('0');
  await expect(recipe.clear.first()).toBeHidden();
  await expect(recipe.clear.last()).toBeHidden();
  await expect(page.locator('.cooked-ingredient-checkbox').last()).toBeFocused();
  expect(await stored(page)).toBeNull();
});

test('ticks expire 48 hours after the last one', async ({ page }) => {
  await openRecipe(page);
  const recipe = onPage(page);
  await recipe.flour.click();

  const age = (hours: number) => page.evaluate((h) => {
    const key = Object.keys(localStorage).find((name) => name.endsWith(':progress')) as string;
    const value = JSON.parse(localStorage.getItem(key) as string);
    Object.values(value as Record<string, { t: number }>).forEach((entry) => { entry.t = Date.now() - h * 3600 * 1000; });
    localStorage.setItem(key, JSON.stringify(value));
  }, hours);

  await age(47);
  await openRecipe(page);
  await expect(recipe.flour).toBeChecked();

  await age(49);
  await openRecipe(page);
  await expect(recipe.flour).not.toBeChecked();
  expect(await stored(page)).toBeNull();
});

test('two recipes on one page keep their own ticks', async ({ page }) => {
  await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
  const one = parts(page.locator('#e2e-one'));
  const two = parts(page.locator('#e2e-two'));
  await one.flour.click();
  await two.steps.first().click();
  await expect(two.flour).not.toBeChecked();
  await expect(one.steps.first()).not.toBeChecked();

  await page.reload({ waitUntil: 'networkidle' });
  await expect(one.flour).toBeChecked();
  await expect(two.flour).not.toBeChecked();
  await expect(two.steps.first()).toBeChecked();

  await two.clear.last().click();
  await expect(two.steps.first()).not.toBeChecked();
  await expect(one.flour).toBeChecked();
});

test('ticking still works when the browser blocks storage', async ({ page }) => {
  await page.addInitScript(() => {
    Storage.prototype.setItem = () => { throw new Error('blocked'); };
  });
  await openRecipe(page);
  const recipe = onPage(page);
  await recipe.flour.click();
  await recipe.steps.first().click();
  await expect(recipe.flour).toBeChecked();
  await expect(recipe.steps.first()).toBeChecked();
  await recipe.flour.click();
  await expect(recipe.flour).not.toBeChecked();
});

test('the print view shows no ticks and no Clear button', async ({ page }) => {
  await openRecipe(page);
  await onPage(page).flour.click();
  await openRecipe(page, '&print=1');
  await expect(page.locator('.cooked-recipe-ingredients')).toHaveCount(1);
  await expect(page.locator('.cooked-ingredient.cooked-checked')).toHaveCount(0);
  await expect(page.locator('.cooked-progress-clear')).toHaveCount(0);
});
