import { test, expect } from '@playwright/test';
import { expectAccessible } from '../../../utils/a11y';
import { fullRecipeId } from '../../../utils/seed';
import { deletePost, wpCliArgs } from '../../../utils/wp-cli';

test.describe('Jump to Recipe and print buttons in a post', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  let recipeId = '';
  let postId = '';
  let pagedId = '';

  test.beforeAll(() => {
    recipeId = String(fullRecipeId());
    const story = '<p>A long story before the recipe.</p>'.repeat(60);
    const create = (title: string, content: string) =>
      wpCliArgs(['post', 'create', '--post_type=post', '--post_status=publish', '--post_author=1', `--post_title=${title}`, '--porcelain', `--post_content=${content}`]);

    postId = create('E2E Recipe Buttons', `<p>[cooked-jump-to-recipe] [cooked-print-recipe text="Print it"]</p>${story}[cooked-recipe id="${recipeId}"]`);
    pagedId = create('E2E Recipe Buttons Paged', `<p>[cooked-jump-to-recipe] [cooked-print-recipe]</p><!--nextpage--><p>[cooked-jump-to-recipe]</p>[cooked-recipe id="${recipeId}"]`);
  });

  test.afterAll(() => {
    deletePost(postId);
    deletePost(pagedId);
  });

  test('the jump button moves the page and the keyboard focus to the recipe', async ({ page }) => {
    await page.goto(`/?p=${postId}`);
    const jump = page.getByRole('link', { name: 'Jump to Recipe', exact: true });
    const recipe = page.locator(`#cooked-recipe-embed-${recipeId}`);
    await expect(recipe).not.toBeInViewport();

    await jump.focus();
    await page.keyboard.press('Enter');
    await expect(recipe).toBeInViewport();
    await expect(recipe).toBeFocused();
    expect(new URL(page.url()).hash).toBe(`#cooked-recipe-embed-${recipeId}`);

    await page.keyboard.press('Tab');
    expect(await recipe.evaluate((el) => el !== document.activeElement && el.contains(document.activeElement))).toBe(true);
    await expect(recipe).not.toHaveAttribute('tabindex');
  });

  test('the print button opens the print view of the recipe', async ({ page }) => {
    await page.goto(`/?p=${postId}`);
    const popup = page.waitForEvent('popup');
    await page.getByRole('link', { name: 'Print it', exact: true }).click();
    await expect((await popup).locator('#cooked-print-options')).toBeVisible();
  });

  test('the jump button only shows on the page of the post that has the recipe', async ({ page }) => {
    await page.goto(`/?p=${pagedId}`);
    await expect(page.locator('.cooked-print')).toHaveCount(1);
    await expect(page.locator('.cooked-jump-to-recipe')).toHaveCount(0);

    await page.goto(`/?p=${pagedId}&page=2`);
    await expect(page.locator('.cooked-jump-to-recipe')).toHaveCount(1);
  });

  test('a post with both buttons - no accessibility violations', async ({ page }) => {
    await page.goto(`/?p=${postId}`, { waitUntil: 'networkidle' });
    await expectAccessible(page);
  });
});
