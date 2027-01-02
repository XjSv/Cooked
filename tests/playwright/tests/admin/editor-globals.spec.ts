import { test, expect } from '../../utils/fixtures';

// The editor script keeps its variables to itself, and the functions outside its ready callback
// still work without them.

test('the recipe editor script leaves no $_Cooked globals behind', async ({ adminContext }) => {
  const page = await adminContext.newPage();
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));

  await page.goto('/wp-admin/post-new.php?post_type=cp_recipe', { waitUntil: 'networkidle' });
  const globals = await page.evaluate(() => Object.keys(window).filter((name) => name.startsWith('$_Cooked')));
  expect(globals.filter((name) => name !== '$_CookedConditionalTimeout')).toEqual([]);

  await page.click('#cooked-recipe-tab-ingredients');
  const rows = page.locator('#cooked-ingredients-builder .cooked-ingredient-block');
  const before = await rows.count();
  await page.locator('.cooked-add-ingredient-button').first().click();
  await expect(rows).toHaveCount(before + 1);
  await expect(rows.last().locator('input[data-ingredient-part="name"]')).toHaveAttribute('name', /^_recipe_settings\[ingredients\]/);

  expect(errors).toEqual([]);
});
