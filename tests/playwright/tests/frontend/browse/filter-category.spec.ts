import { test, expect } from '@playwright/test';
import { SEED_CATEGORY, SEED_RECIPES } from '../../../utils/seed';
import { getCookedSettings, setCookedSettings, wpCliArgs } from '../../../utils/wp-cli';

const browseSearch = '.cooked-recipe-search:not(.cooked-search-compact)';
const categoryCheckbox = (slug: string) =>
  `${browseSearch} .cooked-browse-select-block input[name="cooked_category_filter[]"][value="${slug}"]`;
const chip = (name: string) => `.cooked-filter-chips .cooked-filter-chip:has-text("${name}")`;

test.describe('Filter Browse Recipes (anonymous user)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test('Filter recipes by category', async ({ page }) => {
    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });

    await expect(page.locator('.cooked-recipe-search')).toBeDefined();

    await page.click('.cooked-browse-select');
    await expect(page.locator('.cooked-browse-select-block')).toBeVisible();

    // Mark the document so a full page load would lose it.
    await page.evaluate(() => {
      (window as Window & { __cookedFilterPage?: Element }).__cookedFilterPage = document.body;
    });

    await page.check(categoryCheckbox('e2e-bread'));

    await expect(page).toHaveURL(/\/browse-recipes\/recipe-category\/e2e-bread\/sort\/date_desc\/?$/);
    await expect(page.locator(chip('E2E Bread'))).toBeVisible();

    const titles = page.locator('.cooked-recipe').getByRole('link');
    await expect(titles.filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();
    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);

    // The filter updated the grid in place instead of submitting the form.
    const sameDocument = await page.evaluate(
      () => (window as Window & { __cookedFilterPage?: Element }).__cookedFilterPage === document.body
    );
    expect(sameDocument).toBe(true);
  });

  test('Combine categories and remove chips', async ({ page }) => {
    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });
    await page.click('.cooked-browse-select');

    await page.check(categoryCheckbox('e2e-bread'));
    await expect(page).toHaveURL(/\/browse-recipes\/recipe-category\/e2e-bread\/sort\/date_desc\/?$/);

    await page.check(categoryCheckbox('e2e-breakfast'));

    await expect(page).toHaveURL(/\/browse-recipes\/recipe-category\/e2e-bread,e2e-breakfast\/sort\/date_desc\/?$/);
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(2);
    await expect(page.locator(chip('E2E Bread'))).toBeVisible();
    await expect(page.locator(chip('E2E Breakfast'))).toBeVisible();

    const titles = page.locator('.cooked-recipe').getByRole('link');
    await expect(titles.filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();

    // The filter panel overlays the results; close it before reaching the chips.
    await page.keyboard.press('Escape');
    await page.locator(chip('E2E Bread')).click();

    await expect(page).toHaveURL(/\/browse-recipes\/recipe-category\/e2e-breakfast\/sort\/date_desc\/?$/);
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(1);
    await expect(page.locator(chip('E2E Bread'))).toHaveCount(0);
    await expect(page.locator(categoryCheckbox('e2e-bread'))).not.toBeChecked();
    await expect(titles.filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();

    await page.click('.cooked-browse-select');
    await page.click(`${browseSearch} .cooked-filter-all`);

    await expect(page).toHaveURL(/\/browse-recipes\/sort\/date_desc\/?$/);
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(0);
    await expect(page.locator(categoryCheckbox('e2e-breakfast'))).not.toBeChecked();
  });
});

test.describe('Browse page with a default category', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  let settings: Record<string, unknown> = {};

  test.beforeAll(() => {
    settings = getCookedSettings();
    const termId = wpCliArgs(['term', 'get', 'cp_recipe_category', SEED_CATEGORY.slug, '--by=slug', '--field=term_id']);
    setCookedSettings({ ...settings, browse_default_cp_recipe_category: termId });
  });

  test.afterAll(() => {
    setCookedSettings(settings);
  });

  test('Another category replaces the default, which can be turned off', async ({ page }) => {
    const titles = page.locator('.cooked-recipe').getByRole('link');

    await page.goto('/browse-recipes', { waitUntil: 'networkidle' });
    await expect(titles.filter({ hasText: SEED_RECIPES.bread.title })).toBeVisible();
    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toHaveCount(0);
    await expect(page.locator(chip('E2E Bread'))).toBeVisible();
    await expect(page.locator(categoryCheckbox('e2e-bread'))).not.toBeChecked();

    await page.click('.cooked-browse-select');
    await page.check(categoryCheckbox('e2e-breakfast'));
    await expect(page).toHaveURL(/\/browse-recipes\/recipe-category\/e2e-breakfast\/sort\/date_desc\/?$/);
    await expect(page.locator(chip('E2E Breakfast'))).toBeVisible();
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(1);

    await page.keyboard.press('Escape');
    await page.locator(chip('E2E Breakfast')).click();
    await expect(page).toHaveURL(/\/browse-recipes\/sort\/date_desc\/?$/);
    await expect(page.locator(chip('E2E Bread'))).toBeVisible();

    await page.locator(chip('E2E Bread')).click();
    await expect(page).toHaveURL(/\/browse-recipes\/?\?.*cooked_show_all=1/);
    await expect(page.locator('.cooked-filter-chip')).toHaveCount(0);
    await page.fill('.cooked-browse-search', SEED_RECIPES.beef.title);
    await expect(page).toHaveURL(/cooked_show_all=1$/);
    await expect(titles.filter({ hasText: SEED_RECIPES.beef.title })).toBeVisible();
  });
});

test.describe('Shortcode options set to false', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  let pageId = '';

  test.beforeAll(() => {
    pageId = wpCliArgs(['post', 'create', '--post_type=page', '--post_status=publish', '--post_title=E2E Browse Options', '--post_content=[cooked-browse hide_sorting="false" hide_browse="false" compact="false" inline_browse="false"]', '--porcelain']);
  });

  test.afterAll(() => {
    wpCliArgs(['post', 'delete', pageId, '--force']);
  });

  test('The sort menu and browse filters are shown', async ({ page }) => {
    await page.goto(`/?page_id=${pageId}`, { waitUntil: 'networkidle' });
    await expect(page.locator(`${browseSearch} .cooked-browse-select`)).toBeVisible();
    await expect(page.locator(`${browseSearch} .cooked-sortby-wrap`)).toBeVisible();
  });
});
