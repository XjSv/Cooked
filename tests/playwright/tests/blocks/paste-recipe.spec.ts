import type { Page } from '@playwright/test';
import { test, expect } from '../../utils/fixtures';
import { expectAccessible } from '../../utils/a11y';
import { deletePost, wpCliArgs } from '../../utils/wp-cli';

const TITLE = 'E2E Paste Recipe';

const TEXT = `E2E Pasted Soup
A quick soup.
Yield: 2 loaves
Prep time: 10 minutes | Cook time: 1 hr 20 min | Serves 4

Ingredients
2 cups flour
▢ ½ tsp salt & pepper
For the sauce
2 to 3 cloves garlic
2-3 large eggs

Directions
1. Mix everything
until smooth.
2. Bake at 350°F.
For the sauce:
3. Stir.

Notes
Keeps for two days.

Nutrition
120 kcal`;

let ids: number[] = [];

async function openForm(page: Page) {
  await page.goto('/wp-admin/post-new.php');
  await page.waitForFunction(() => (window as any).wp?.data?.select('core/blocks')?.getBlockType('cooked/recipe'));
  await page.evaluate((title) => {
    const { data, blocks } = (window as any).wp;
    data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    data.dispatch('core/preferences').set('core', 'enableChoosePatternModal', false);
    data.dispatch('core/editor').editPost({ title });
    data.dispatch('core/block-editor').insertBlock(blocks.createBlock('cooked/recipe'));
  }, TITLE);
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.getByRole('button', { name: 'Paste a recipe' }).click();
  await expect(canvas.getByLabel('Recipe text')).toBeFocused();

  return canvas;
}

const blockId = (page: Page) =>
  page.evaluate(() => (window as any).wp.data.select('core/block-editor').getBlocks()[0].attributes.id as number | undefined);

test.describe('Paste a recipe as text', () => {
  test.afterEach(() => {
    ids.forEach(deletePost);
    ids = [];
  });

  test('every part lands in its field and is saved with the post', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const canvas = await openForm(page);
    await expectAccessible(page, { include: [['iframe[name="editor-canvas"]', '.cooked-paste-recipe']] });
    await canvas.getByLabel('Recipe text').fill(TEXT);
    await canvas.getByRole('button', { name: 'Create a recipe from this text' }).click();

    await expect(canvas.getByLabel('Recipe title')).toHaveValue('E2E Pasted Soup');
    const recipeId = (await blockId(page)) as number;
    ids.push(await page.evaluate(() => (window as any).wp.data.select('core/editor').getCurrentPostId()), recipeId);

    await expect(canvas.getByLabel('Recipe Excerpt')).toHaveValue('A quick soup.\nYield: 2 loaves');
    await expect(canvas.getByLabel('Prep Time (minutes)')).toHaveValue('10');
    await expect(canvas.getByLabel('Cook Time (minutes)')).toHaveValue('80');
    await expect(canvas.getByLabel('Total Time (minutes)')).toHaveValue('90');
    await expect(canvas.getByLabel('Servings')).toHaveValue('4');

    const warning = canvas.locator('.components-notice').filter({ hasText: 'Ranges are not supported as an amount.' });
    await expect(warning.getByRole('listitem')).toHaveText(['2 to 3 cloves garlic', '2-3 large eggs']);

    await page.getByRole('button', { name: 'Save draft' }).click();
    await expect(page.getByTestId('snackbar').filter({ hasText: /saved/i }).first()).toBeVisible();

    const recipe = JSON.parse(
      wpCliArgs([
        'eval',
        `echo wp_json_encode(array('title' => get_post(${recipeId})->post_title, 'settings' => get_post_meta(${recipeId}, '_recipe_settings', true)));`,
      ])
    );
    expect(recipe.title).toBe('E2E Pasted Soup');
    expect(recipe.settings.notes).toBe('Keeps for two days.\nNutrition\n120 kcal');
    expect(Object.values(recipe.settings.ingredients)).toMatchObject([
      { amount: '2', measurement: 'cup', name: 'flour' },
      { amount: '1/2', measurement: 'tsp' },
      { section_heading_name: 'For the sauce' },
      { amount: '', measurement: '', name: '2 to 3 cloves garlic' },
      { amount: '', measurement: '', name: '2-3 large eggs' },
    ]);
    expect(Object.values(recipe.settings.directions)).toMatchObject([
      { content: 'Mix everything until smooth.' },
      { content: 'Bake at 350°F.' },
      { section_heading_name: 'For the sauce' },
      { content: 'Stir.' },
    ]);
  });

  test('text without ingredients and directions creates nothing and can be corrected', async ({ adminContext }) => {
    const page = await adminContext.newPage();
    const canvas = await openForm(page);
    await canvas.getByLabel('Recipe text').fill('Soup\n2 eggs');
    await canvas.getByRole('button', { name: 'Create a recipe from this text' }).click();

    await expect(canvas.locator('.components-notice').getByText('No ingredients or directions found.')).toBeVisible();
    await expect(canvas.getByLabel('Recipe text')).toHaveValue('Soup\n2 eggs');
    expect(await blockId(page)).toBeUndefined();
  });
});
