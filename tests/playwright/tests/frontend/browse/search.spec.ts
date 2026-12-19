import { test, expect } from '@playwright/test';
import { SEED_RECIPES } from '../../../utils/seed';
import { wpCliArgs } from '../../../utils/wp-cli';

test.describe('Search Browse Recipes (anonymous user)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('Search recipes by title (beef)', async ({ page }) => {
    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });

    await expect(page.locator('.cooked-recipe-search:not(.cooked-search-compact)')).toBeDefined();

    await page.fill('.cooked-recipe-search:not(.cooked-search-compact) .cooked-browse-search', 'beef');

    await page.evaluate(() => {
      document.querySelector('.cooked-recipe-search:not(.cooked-search-compact) .cooked-browse-search')!.closest('form')!.dispatchEvent(new Event('submit'));
    });

    await page.waitForURL(/\/browse-recipes\/search\/beef\/sort\/date_desc\/?$/);
    await page.waitForLoadState('networkidle');

    const titles = page.locator('.cooked-recipe').getByRole('link');
    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
    await expect(titles.filter({ hasText: SEED_RECIPES.chicken.title })).toHaveCount(0);
  });

  test('Search recipes by title (chicken)', async ({ page }) => {
    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });

    await expect(page.locator('.cooked-recipe-search:not(.cooked-search-compact)')).toBeDefined();

    await page.fill('.cooked-recipe-search:not(.cooked-search-compact) .cooked-browse-search', 'chicken');

    await page.evaluate(() => {
      document.querySelector('.cooked-recipe-search:not(.cooked-search-compact) .cooked-browse-search')!.closest('form')!.dispatchEvent(new Event('submit'));
    });

    await page.waitForURL(/\/browse-recipes\/search\/chicken\/sort\/date_desc\/?$/);
    await page.waitForLoadState('networkidle');

    const titles = page.locator('.cooked-recipe').getByRole('link');
    await expect(titles.filter({ hasText: SEED_RECIPES.chicken.title })).toBeVisible();
    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);
  });

  test('Search results update while typing', async ({ page }) => {
    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });

    const search = page.locator('.cooked-recipe-search:not(.cooked-search-compact) .cooked-browse-search');
    const titles = page.locator('.cooked-recipe').getByRole('link');

    await search.fill('beef');
    await page.waitForURL(/\/browse-recipes\/search\/beef\/sort\/date_desc\/?$/);

    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
    await expect(titles.filter({ hasText: SEED_RECIPES.chicken.title })).toHaveCount(0);

    await search.fill('');
    await page.waitForURL(/\/browse-recipes\/sort\/date_desc\/?$/);

    // The unfiltered list starts with the newest recipe; the seed recipes may be on a later page.
    const newestUrl = wpCliArgs([
      'post', 'list', '--post_type=cp_recipe', '--post_status=publish', '--orderby=date', '--order=DESC', '--posts_per_page=1', '--field=url',
    ]);
    await expect(page.locator('.cooked-recipe').first().getByRole('link').first()).toHaveAttribute('href', newestUrl);
  });
});
