import { test, expect, type Page } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { fullRecipeId } from '../../../utils/seed';
import { ADMIN_USER } from '../../../utils/users';
import { deletePost, wpCliArgs } from '../../../utils/wp-cli';

// The Modern template: a copy of the seed's full recipe that follows it.

let id = '';

const open = (page: Page, query = '') => page.goto(`/?post_type=cp_recipe&p=${id}${query}`, { waitUntil: 'networkidle' });

test.use({ storageState: { cookies: [], origins: [] } });

test.beforeAll(() => {
  id = wpCliArgs(['post', 'create', '--post_type=cp_recipe', '--post_status=publish', '--post_title=E2E Modern', `--user=${ADMIN_USER.user}`, '--porcelain']);
  wpCliArgs(['eval', `$settings = get_post_meta( ${fullRecipeId()}, '_recipe_settings', true ); unset( $settings['content'] ); $settings['nutrition'] = array_merge( $settings['nutrition'], [ 'calories' => '851', 'protein' => '27.83', 'sodium' => '1352' ] ); update_post_meta( ${id}, '_recipe_settings', wp_slash( $settings ) ); update_post_meta( ${id}, '_cooked_template', 'modern' );`]);
});

test.afterAll(() => deletePost(id));

test('ingredients and directions are side by side where there is room', async ({ page }) => {
  await page.setViewportSize({ width: 1366, height: 700 });
  await open(page);
  // Any theme: enough room for two columns.
  await page.addStyleTag({ content: '.cooked-columns { width: 700px !important; max-width: none !important; }' });
  const columns = page.locator('.cooked-column');
  await expect(columns).toHaveCount(2);
  await expect(columns.nth(0).getByRole('heading', { name: 'Ingredients' })).toBeVisible();
  await expect(columns.nth(1).getByRole('heading', { name: 'Directions' })).toBeVisible();
  const [left, right] = [(await columns.nth(0).boundingBox())!, (await columns.nth(1).boundingBox())!];
  expect(Math.round(left.y)).toBe(Math.round(right.y));
  expect(right.x).toBeGreaterThan(left.x + left.width);
  expect(right.width).toBeGreaterThan(left.width);

  // The ingredients stay in view next to long directions.
  await page.addStyleTag({ content: '.cooked-column:last-child { height: 3000px; }' });
  await columns.nth(1).evaluate((column) => window.scrollTo(0, column.getBoundingClientRect().top + window.scrollY + 1000));
  await expect.poll(async () => Math.round((await columns.nth(0).boundingBox())!.y)).toBe(24);
});

test('on a phone the columns are one below the other', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 800 });
  await open(page);
  const columns = page.locator('.cooked-column');
  const [first, second] = [(await columns.nth(0).boundingBox())!, (await columns.nth(1).boundingBox())!];
  expect(second.y).toBeGreaterThanOrEqual(first.y + first.height);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  await expectAccessible(page, { include: ['.cooked-columns', '.cooked-nutrition-tiles'] });
});

test('nutrition shows key numbers, with the label behind a button', async ({ page }) => {
  await open(page);
  const tiles = page.locator('.cooked-nutrition-tiles');
  await expect(tiles.locator('dl > div', { hasText: 'Calories' })).toContainText('851');
  await expect(tiles.locator('dl > div', { hasText: 'Protein' })).toContainText('28 g');
  await expect(tiles.locator('dl > div', { hasText: 'Sodium' })).toContainText('1,352 mg');
  const label = tiles.locator('.cooked-nutrition-label');
  await expect(label).toBeHidden();
  await tiles.locator('summary').focus();
  await page.keyboard.press('Enter');
  await expect(label).toBeVisible();
  await expect(label).toContainText('27.83');
  await expectAccessible(page, { include: ['.cooked-columns', '.cooked-nutrition-tiles'] });
});

test('Cook Mode and the print view have their own layout', async ({ page }) => {
  await open(page);
  await page.locator('.cooked-fsm-button').first().click();
  await expect(page.locator('.cooked-fsm.cooked-active .cooked-ingredient').first()).toBeVisible();
  await expect(page.locator('.cooked-fsm .cooked-columns')).toHaveCount(0);

  await open(page, '&print=1');
  await expect(page.locator('.cooked-ingredient').first()).toBeVisible();
  await expect(page.locator('.cooked-columns, .cooked-nutrition-tiles')).toHaveCount(0);
});
